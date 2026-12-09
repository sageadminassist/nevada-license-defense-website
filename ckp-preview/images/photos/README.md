# Page Photos

These are the photo slots used across the marketing pages. The `.svg` files here
are **branded placeholders** — replace them with real photos when ready.

## How to swap a placeholder for a real photo

1. Drop your image file into this folder (`apps/web/public/images/photos/`).
2. Open `apps/web/src/lib/images.ts` and point the matching key at your file.
   That manifest is the **only** place paths live — components read from it.
3. Optimize before committing: compress and prefer `.webp` or a compressed
   `.jpg`. Aim for **< ~300 KB** each. (The existing `backdrop.jpg` is 5.5 MB and
   should be re-compressed.)

You don't need to keep the `.svg` extension — if you add `craig-perry.jpg`, just
set `craigPerry: "/images/photos/craig-perry.jpg"` in the manifest.

## Slots

| Manifest key         | Used on              | File now                  | Notes                                   |
|----------------------|----------------------|---------------------------|-----------------------------------------|
| `heroHome`           | Home header          | `backdrop.jpg`            | shared by all page headers currently    |
| `heroNurse`          | Nurse License hero   | `backdrop.jpg`            | swap for a distinct per-page hero        |
| `heroMedical`        | Medical License hero | `backdrop.jpg`            | swap for a distinct per-page hero        |
| `heroSpeaking`       | Speaking hero        | `backdrop.jpg`            | swap for a distinct per-page hero        |
| `heroContact`        | Contact hero         | `backdrop.jpg`            | swap for a distinct per-page hero        |
| `craigPerryHome`     | Home "About Craig"   | `craig-home.jpg`          | office portrait                          |
| `craigPerrySpeaking` | Speaking "About Craig"| `craig-speaking.jpg`     | at the podium                            |
| `craigPerryContact`  | Contact page         | `craig-perry-contact.jpg` | studio sweater shot                      |
| `sectionNurse`       | Nurse page section   | `craig-nurse-meeting.jpg` | Craig meeting a nurse                    |
| `sectionMedical`     | Medical page section | `craig-courtroom.jpg`     | Craig in a Nevada courtroom              |

The unused `hero-*.svg` files are placeholders kept for the per-page hero slots.

Alt text for each image lives in the component that renders it; update it there
if the new photo's subject differs from the placeholder.
