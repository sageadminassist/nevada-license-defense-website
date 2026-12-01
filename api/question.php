<?php
// Chat questions the assistant could not answer. Three small actions, all JSON POST:
//   new   - save the question to the leads inbox and email the office (used when the AI is off)
//   email - the visitor adds their email address to a forwarded question
//   poll  - the visitor's open chat window asks whether the office has replied
// A question is only reachable with the ticket (id + token) that was handed to that visitor's browser.
require __DIR__ . '/inc/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function out($code, array $body) {
  http_response_code($code);
  echo json_encode($body);
  exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['ok' => false, 'error' => 'method']);
if (!nld_same_origin()) out(403, ['ok' => false, 'error' => 'forbidden']);
if (nld_is_bot($_SERVER['HTTP_USER_AGENT'] ?? '')) out(403, ['ok' => false, 'error' => 'forbidden']);

$d = json_decode((string) file_get_contents('php://input', false, null, 0, 6000), true);
if (!is_array($d)) out(400, ['ok' => false, 'error' => 'bad_request']);
$action = is_string($d['action'] ?? null) ? $d['action'] : '';
$str = function ($k, $max) use ($d) { return mb_substr(is_string($d[$k] ?? null) ? trim($d[$k]) : '', 0, $max); };

$db = nld_db();
if (!$db) out(503, ['ok' => false, 'error' => 'storage']);

$rlDir = nld_private_dir() . '/ask-limits';
if (!is_dir($rlDir)) @mkdir($rlDir, 0700, true);

if ($action === 'new') {
  // Honeypot: bots fill it, people never see it. Pretend nothing happened.
  if ($str('website', 200) !== '') out(200, ['ok' => true]);
  $question = $str('question', 400);
  if ($question === '') out(422, ['ok' => false, 'error' => 'empty']);
  if (!nld_hits_ok($rlDir . '/q-' . md5(nld_ip()), 3600, 3)) out(429, ['ok' => false, 'error' => 'rate']);
  $ticket = nld_forward_question($question, $str('page', 300), $str('sid', 32));
  if (!$ticket) out(500, ['ok' => false, 'error' => 'save']);
  out(200, ['ok' => true, 'ticket' => $ticket]);
}

// The other two actions need a valid ticket.
$id = (int) ($d['id'] ?? 0);
$token = is_string($d['token'] ?? null) ? $d['token'] : '';
if ($id < 1 || !hash_equals(nld_question_token($id), $token)) out(403, ['ok' => false, 'error' => 'ticket']);
$st = $db->prepare("SELECT * FROM leads WHERE id = ? AND kind = 'question'");
$st->execute([$id]);
$lead = $st->fetch();
if (!$lead) out(404, ['ok' => false, 'error' => 'gone']);

if ($action === 'email') {
  $email = trim(preg_replace('/[\r\n\t\0]+/', ' ', $str('email', 160)));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n,;]/', $email)) out(422, ['ok' => false, 'error' => 'email']);
  if (!nld_hits_ok($rlDir . '/qe-' . md5(nld_ip()), 3600, 6)) out(429, ['ok' => false, 'error' => 'rate']);
  $db->prepare('UPDATE leads SET email = ?, chat_seen = ? WHERE id = ?')->execute([$email, time(), $id]);
  nld_mail_office("Visitor left an email for website question #$id",
    "The visitor who asked this question in the Ask a Question assistant left an email address for a reply.\n\n"
    . "Email: $email\n\nQuestion:\n" . $lead['message'] . "\n\n"
    . "Reply to this message to answer them directly, or answer from the admin inbox:\n"
    . nld_admin_lead_link($id) . "\n", $email);
  out(200, ['ok' => true]);
}

if ($action === 'poll') {
  // Replies are only handed to the chat for a day after the question was asked.
  if ((int) $lead['ts'] < time() - 86400) out(200, ['ok' => true, 'replies' => [], 'closed' => true]);
  $db->prepare('UPDATE leads SET chat_seen = ? WHERE id = ?')->execute([time(), $id]);
  $st = $db->prepare("SELECT id, body FROM lead_replies WHERE lead_id = ? AND id > ? AND via IN ('chat', 'both') ORDER BY id LIMIT 10");
  $st->execute([$id, max(0, (int) ($d['after'] ?? 0))]);
  $replies = [];
  foreach ($st->fetchAll() as $r) $replies[] = ['id' => (int) $r['id'], 'text' => mb_substr((string) $r['body'], 0, 4000)];
  out(200, ['ok' => true, 'replies' => $replies]);
}

out(400, ['ok' => false, 'error' => 'action']);
