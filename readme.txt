=== Entry Judging for Gravity Forms ===
Contributors: shaun3180
Tags: gravity forms, judging, scoring, contest, blind review
Requires at least: 5.9
Tested up to: 7.0
Requires PHP: 7.0
Stable tag: 0.16.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blind, anonymous judging of Gravity Forms entries — judges score submissions with identifying fields hidden.

== Description ==

Entry Judging for Gravity Forms turns any Gravity Forms form into a fair, anonymous scoring panel — built for photo contests, scholarships, awards, grant reviews, and committee voting.

Judges see each entry with the submitter's identity hidden and assign a numeric score. Every judge's score is stored separately, so no one can see or overwrite another judge's scores. Results stay hidden until the whole panel has finished, then entries are ranked by their average — keeping the process transparent and fair.

**How it works**

1. An administrator picks the form to judge, sets the score scale, and chooses which fields judges see (Settings).
2. The administrator designates judges — any WordPress user can be a judge, with no administrator access required (Judges).
3. Judges open the Judging screen and score each entry. Scores save automatically.
4. Once every assigned judge has scored every entry, results unlock and entries are ranked on the Results screen.

**Features**

* Blind review — Name and Email fields are hidden from judges by default, and you control exactly which fields are shown.
* Per-judge scoring on a configurable numeric scale (e.g. 1–10), saved automatically as judges work.
* Judge roles — designate judges by capability; they never need administrator access.
* Locked results — rankings stay hidden until all judges finish, with an admin override to reveal early and re-lock.
* Ranked results table with average scores, each judge's score, and a visual bar.
* One form at a time (judge multiple forms with the Pro add-on).

This plugin requires Gravity Forms to be installed and active.

**Pro add-on**

A separate Pro add-on builds on the free plugin with qualitative feedback (per-entry comments), unlimited forms, a weighted rubric builder, automated judge reminder emails, and CSV/XLSX export.

== Installation ==

1. Upload the `entry-judging-for-gravity-forms` folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Judging → Settings** and choose the form to judge, the score scale, and which fields judges can see.
4. Go to **Judging → Judges** and assign which WordPress users may score.
5. Judges score entries under the **Judging** menu. When everyone finishes, view rankings under **Judging → Results**.

Each admin screen also has a **Help** tab (top-right) with tips for that screen.

== Frequently Asked Questions ==

= Does this require Gravity Forms? =

Yes. Gravity Forms must be installed and active.

= How do judges get access? =

On the Judges screen, check any WordPress user to make them a judge. They get access to the Judging screen only — no administrator access is needed. Administrators always have access. Create a WordPress user account for each judge first if they do not already have one.

= Can judges see each other's scores? =

No. Each judge's score is stored independently and is never shown to other judges.

= Can a judge see who submitted an entry? =

Not by default. Name and Email fields are hidden, and you choose exactly which fields judges see in Settings.

= When do results appear? =

Results stay locked until every assigned judge has scored every entry, which keeps judging fair. If a judge cannot finish, an administrator can reveal results early from the Results screen (and re-lock at any time).

= Can I use a scoring rubric or judge more than one form? =

The free plugin scores a single form with one numeric score per entry. The Pro add-on adds a weighted rubric builder, unlimited forms, per-entry comments, reminder emails, and CSV/XLSX export.

== Changelog ==

= 0.16.0 =
* Added contextual Help tabs to the Judging, Judges, Results, and Settings screens.
* Added a "Getting started" panel on the Judging screen (shown until a form is selected) and a hint when no judges are assigned yet.

= 0.15.0 =
* Settings page sections are now organized into cards for a cleaner layout.

= 0.14.0 =
* Added `ejgf_settings_form` and `ejgf_settings_saved` hooks so add-ons can add (and save) their own sections on the Settings page.

= 0.13.0 =
* Added `ejgf_results_columns` / `ejgf_results_cell` filters so add-ons can add columns to the Results table.

= 0.12.0 =
* Added `ejgf_use_default_score_ui` filter and `ejgf_score_ui` action so add-ons can replace the single-score input (e.g. a rubric).

= 0.11.0 =
* Added `ejgf_score_min` / `ejgf_score_max` filters (with the active form ID) so add-ons can set a per-form score scale.

= 0.10.0 =
* Scores now autosave the moment a judge leaves the field (with a "Saved" indicator), so nothing is lost if you forget to click Save. The Save button remains as a fallback.

= 0.9.0 =
* Added `ejgf_active_form_id` filter and `ejgf_judging_top` / `ejgf_results_top` action hooks so add-ons can support multiple forms.

= 0.8.0 =
* Added an `ejgf_entry_card_footer` action hook so add-ons can extend the judging screen.

= 0.7.2 =
* Resolved Plugin Check findings: added translators comments, tightened input sanitizing, and removed the discouraged textdomain loader.
* Shortened the readme short description.

= 0.7.1 =
* Hardening: consistent input unslashing/sanitizing and output escaping throughout.
* Internationalization: load text domain on init, add Domain Path and a translation template (.pot).
* Added "Requires at least" and "Requires PHP" headers.

= 0.7.0 =
* Results table now shows a lightweight average-score bar per entry (no external libraries).

= 0.6.0 =
* Results stay locked until every assigned judge has scored every entry, with a per-judge progress view.
* Added an admin force-reveal override (and re-lock) for results.

= 0.5.0 =
* Added an admin-only Results page: entries ranked by average score, with judge count, individual scores, and a link to each full entry.

= 0.4.0 =
* Settings: the judge-visible field list now loads live when you pick a form (no save-first step).
* Field selection is validated against the chosen form's real fields on save.

= 0.3.0 =
* Added Settings page: form picker, configurable score scale, and judge-visible field selection.

= 0.2.0 =
* Added judge capability and a Judges assignment screen.
* Renamed plugin to Entry Judging for Gravity Forms.

= 0.1.0 =
* Initial blind scoring screen (single numeric score per judge per entry).
