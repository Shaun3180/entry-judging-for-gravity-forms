# Entry Judging for Gravity Forms

Blind, anonymous judging of [Gravity Forms](https://www.gravityforms.com/) entries. Designated judges score submissions with identifying fields hidden, and each judge's score is stored independently — built for photo contests, scholarships, awards, and any panel review that needs to stay fair.

> **Status:** v1.0.0, preparing for WordPress.org submission.

## Features

- **Blind review** — Name, Email, Phone, Address, and Website fields are hidden from judges by default, and file-upload filenames are masked, so scoring stays anonymous.
- **Per-judge scoring** — each judge saves their own numeric score per entry; scores never overwrite one another.
- **Judge roles** — designate any WordPress user as a judge from the admin, without giving them administrator access. Administrators always have access.
- **Form picker** — choose which Gravity Forms form is being judged (one form at a time).
- **Configurable score scale** — set the min/max of the numeric scale (e.g. 1–10).
- **Field selection** — pick exactly which fields judges see, so a form with a dozen questions can show only the 3–4 that actually need evaluation.

## Requirements

- WordPress
- [Gravity Forms](https://www.gravityforms.com/) (active)
- PHP 7.0+

## Installation

1. Copy the `entry-judging-for-gravity-forms` folder into `wp-content/plugins/`.
2. Activate **Entry Judging for Gravity Forms** in **Plugins**.
3. Go to **Judging → Settings**, choose the form to judge, set the score scale, and select which fields judges see.
4. Go to **Judging → Judges** to designate which users can score.
5. Judges score entries under the **Judging** menu.

## Results

- **Reveal lock** — results stay hidden until every assigned judge has scored every entry.
- **Ranked results** — entries ranked by average score, with a per-judge score breakdown.
- **Admin override** — force-reveal (and re-lock) results before all judges finish.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
