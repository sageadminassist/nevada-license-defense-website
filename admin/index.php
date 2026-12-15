<?php
/*
 * Nevada License Defense admin: analytics + leads inbox.
 * One front controller: /admin/?p=dashboard|leads|lead|pages|sources|devices|events|faq|search|people|settings
 * Each person has their own account (email + password). Owners add people with a one-time setup link.
 */
define('NLD_ADMIN', 1);
require __DIR__ . '/inc/core.php';
require __DIR__ . '/inc/pages.php';

if (!nld_db()) {
  page_head('Setup needed', 'auth');
  echo '<div class="authbox"><h1>Storage is not ready</h1><p>The admin could not open its private database.</p><ul>'
    . '<li>PHP SQLite extension (pdo_sqlite): <b>' . (extension_loaded('pdo_sqlite') ? 'available' : 'MISSING. Turn it on in Hostinger: Advanced, PHP Configuration, PHP Extensions.') . '</b></li>'
    . '<li>Private folder: <code>' . h(nld_private_dir()) . '</code> is <b>' . (is_dir(nld_private_dir()) ? (is_writable(nld_private_dir()) ? 'writable' : 'NOT writable') : 'missing and could not be created. Create it in the Hostinger File Manager, next to public_html.') . '</b></li>'
    . '<li>PHP version: ' . h(PHP_VERSION) . ' (8.0 or newer needed)</li></ul></div>';
  page_foot();
  exit;
}

admin_session_start();
$p = (string) ($_GET['p'] ?? 'dashboard');
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

// Recovery: an empty file named reset-admin.txt in the private folder signs everyone out and
// reopens the "create the owner account" screen once. Other people's accounts are kept.
$resetFile = nld_private_dir() . '/reset-admin.txt';
if (is_file($resetFile)) {
  nld_set_setting('admin_hash', null);
  nld_set_setting('admin_recover', '1');
  nld_db()->exec("UPDATE users SET pwv = hex(randomblob(8))");
  @unlink($resetFile);
  $_SESSION = [];
  admin_user(true);
}

$mark = '<p class="mark">Nevada License Defense</p>';
$errBox = function ($e) { return $e ? '<p class="err" role="alert">' . h($e) . '</p>' : ''; };
$newPw = '<label>New password<input type="password" name="pw" required minlength="' . ADMIN_MIN_PASSWORD . '" autocomplete="new-password"></label>'
  . '<label>Type it again<input type="password" name="pw2" required minlength="' . ADMIN_MIN_PASSWORD . '" autocomplete="new-password"></label>';

/* ---------- one-time setup link: a person chooses their own password ---------- */
$inv = (string) ($_GET['invite'] ?? '');
if ($inv !== '') {
  $rows = preg_match('/^[a-f0-9]{64}$/', $inv) ? q_all('SELECT id, name, email FROM users WHERE invite = ? AND invite_exp > ?', [hash('sha256', $inv), time()]) : [];
  if (!$rows) {
    http_response_code(404);
    page_head('Link not valid', 'auth');
    echo '<div class="authbox">' . $mark . '<h1>This setup link no longer works</h1><p>Setup links work once and expire after 7 days. Ask an owner of this admin to send you a new one.</p><p><a href="./">Go to sign in</a></p></div>';
    page_foot();
    exit;
  }
  $u = $rows[0];
  $err = '';
  if ($isPost) {
    csrf_check();
    $err = password_problem((string) ($_POST['pw'] ?? ''), (string) ($_POST['pw2'] ?? ''));
    if (!$err) {
      admin_set_user_password($u['id'], (string) $_POST['pw']);
      admin_sign_in($u['id']);
      $_SESSION['flash'] = 'Welcome, ' . $u['name'] . '. Your password is set. Next time, sign in with ' . $u['email'] . '.';
      redirect('./?p=dashboard');
    }
  }
  page_head('Choose your password', 'auth');
  echo '<form class="authbox" method="post" action="./?invite=' . h($inv) . '" autocomplete="off">' . $mark . '<h1>Welcome, ' . h($u['name']) . '</h1>'
    . '<p>Choose a password for your account (<b>' . h($u['email']) . '</b>). Use at least ' . ADMIN_MIN_PASSWORD . ' characters and save it in your password manager.</p>'
    . $errBox($err) . csrf_field() . $newPw . '<button class="btn">Save password and sign in</button></form>';
  page_foot();
  exit;
}

/* ---------- first run: create the first owner account ---------- */
$recover = nld_setting('admin_recover') === '1';
if ($recover || (int) q_val('SELECT COUNT(*) FROM users') === 0) {
  // A shared password from before accounts existed: prove you know it, and it becomes your own.
  $legacy = $recover ? null : nld_setting('admin_hash');
  $err = '';
  $locked = $legacy && admin_locked();
  $name = trim(preg_replace('/\s+/', ' ', mb_substr((string) ($_POST['name'] ?? ''), 0, 80)));
  $email = strtolower(trim(mb_substr((string) ($_POST['email'] ?? ''), 0, 160)));
  if ($isPost && !$locked) {
    csrf_check();
    $err = person_problem($name, $email);
    if (!$err && $legacy) {
      $ok = password_verify((string) ($_POST['pw'] ?? ''), (string) $legacy);
      admin_note_attempt($ok);
      if (!$ok) { usleep(400000); $locked = admin_locked(); $err = 'That password is not correct.'; }
    } elseif (!$err) {
      $err = password_problem((string) ($_POST['pw'] ?? ''), (string) ($_POST['pw2'] ?? ''));
    }
    if (!$err) {
      $hash = $legacy ?: password_hash((string) $_POST['pw'], PASSWORD_DEFAULT);
      $pwv = bin2hex(random_bytes(8));
      $had = (int) q_val('SELECT id FROM users WHERE email = ?', [$email]);
      if ($had) nld_db()->prepare("UPDATE users SET name = ?, role = 'owner', hash = ?, pwv = ?, invite = '', invite_exp = 0 WHERE id = ?")->execute([$name, $hash, $pwv, $had]);
      else nld_db()->prepare("INSERT INTO users (name, email, role, hash, pwv, created) VALUES (?,?,'owner',?,?,?)")->execute([$name, $email, $hash, $pwv, time()]);
      $uid = (int) q_val('SELECT id FROM users WHERE email = ?', [$email]);
      nld_set_setting('admin_hash', null);
      nld_set_setting('admin_pw_version', null);
      nld_set_setting('admin_recover', null);
      admin_sign_in($uid);
      @mail('info@nevadalicensedefense.com', 'Website admin owner account was created',
        "An owner account for nevadalicensedefense.com/admin was just created (" . date('M j, Y g:i a T') . ").\n\nIf this was not you, reset it right away: in the Hostinger File Manager, create an empty file named reset-admin.txt inside the nld-private folder (next to public_html), then open /admin and create the owner account again.\n",
        "From: Nevada License Defense Website <info@nevadalicensedefense.com>\r\nContent-Type: text/plain; charset=UTF-8", '-finfo@nevadalicensedefense.com');
      $_SESSION['flash'] = $legacy
        ? 'Your account is ready. From now on, sign in with your email and the same password. Add everyone else below.'
        : 'Your account is ready and you are signed in. Add everyone else below.';
      redirect('?p=people');
    }
  }
  if ($locked) { http_response_code(429); $err = 'Too many wrong passwords. Sign-in is paused for 15 minutes.'; }
  $who = '<label>Your name<input type="text" name="name" required maxlength="80" value="' . h($name) . '" autocomplete="name" autofocus></label>'
    . '<label>Your email<input type="email" name="email" required maxlength="160" value="' . h($email) . '" autocomplete="username"></label>';
  page_head('Set up', 'auth');
  echo '<form class="authbox" method="post" action="./" autocomplete="off">' . $mark;
  if ($legacy) {
    echo '<h1>Set up your own sign-in</h1><p>Everyone now has their own account instead of one shared password. Enter your name and email, then the admin password you have been using. It becomes your own, and you can then add the others.</p>'
      . $errBox($err) . csrf_field() . $who . '<label>Current admin password<input type="password" name="pw" required autocomplete="current-password"></label>'
      . '<button class="btn"' . ($locked ? ' disabled' : '') . '>Create my account</button>';
  } else {
    echo '<h1>Create the owner account</h1><p>This screen appears only while no owner account exists. Choose a long password (at least ' . ADMIN_MIN_PASSWORD . ' characters) and save it in your password manager.</p>'
      . $errBox($err) . csrf_field() . $who . $newPw . '<button class="btn">Create account</button>';
  }
  echo '</form>';
  page_foot();
  exit;
}

/* ---------- sign out ---------- */
if ($p === 'logout' && $isPost) {
  csrf_check();
  $_SESSION = [];
  session_destroy();
  setcookie('nld_admin', '', ['expires' => 1, 'path' => '/admin', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
  redirect('./');
}

/* ---------- sign in ---------- */
if (!admin_logged_in()) {
  $err = '';
  $locked = admin_locked();
  $email = strtolower(trim(mb_substr((string) ($_POST['email'] ?? ''), 0, 160)));
  if ($isPost && !$locked) {
    csrf_check();
    $uid = admin_check_login($email, (string) ($_POST['pw'] ?? ''));
    admin_note_attempt($uid > 0);
    if ($uid) {
      admin_sign_in($uid);
      redirect('?p=dashboard');
    }
    usleep(400000);
    $locked = admin_locked();
    $err = 'That email and password do not match.';
  }
  if ($locked) { http_response_code(429); $err = 'Too many wrong passwords. Sign-in is paused for 15 minutes.'; }
  $off = $locked ? ' disabled' : '';
  page_head('Sign in', 'auth');
  echo '<form class="authbox" method="post" action="./">' . $mark . '<h1>Admin sign in</h1>' . $errBox($err) . csrf_field()
    . '<label>Email<input type="email" name="email" required maxlength="160" value="' . h($email) . '" autocomplete="username" autofocus' . $off . '></label>'
    . '<label>Password<input type="password" name="pw" required autocomplete="current-password"' . $off . '></label>'
    . '<button class="btn"' . $off . '>Sign in</button>'
    . '<p class="small">Forgot your password? Ask an owner of this admin for a new setup link.</p></form>';
  page_foot();
  exit;
}

/* ---------- signed in ---------- */
if (!isset(ADMIN_NAV[$p]) && $p !== 'lead') $p = 'dashboard';
if (in_array($p, ADMIN_OWNER_ONLY, true) && !admin_is_owner()) {
  if ($isPost) { http_response_code(400); exit('This form expired. Go back, reload the page and try again.'); }
  $p = 'dashboard';
}
$r = admin_range();
if ($isPost) {
  csrf_check();
  handle_post($p);          // always redirects
}
if ($p === 'leads' && isset($_GET['export'])) export_leads($r);
if (random_int(1, 20) === 1) nld_purge();

$fn = 'page_' . $p;
$fn($r);
