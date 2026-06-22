=== Entry Judging for Gravity Forms ===
Contributors: shaun3180
Tags: gravity forms, judging, scoring, contest, blind review
Requires at least: 5.9
Tested up to: 7.0
Requires PHP: 7.0
Stable tag: 0.15.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blind, anonymous judging of Gravity Forms entries — judges score submissions with identifying fields hidden.

== Description ==

Entry Judging for Gravity Forms turns any Gravity Forms form into a fair, anonymous scoring panel — built for photo contests, scholarships, awards, and committee reviews.

Judges see entries with the submitter's identity hidden and assign a numeric score. Each judge's score is recorded separately, so no judge can see or overwrite another's.

**Features**

* Blind review — Name and Email fields are hidden from judges by default.
* Per-judge scoring — every judge saves their own score per entry.
* Judge roles — designate any WordPress user as a judge without granting admin access.
* Form picker — choose which form is being judged (one at a time).
* Configurable score scale — set the min and max of the numeric scale (e.g. 1 to 10).
* Field selection — show judges only the fields that actually need evaluation.

This plugin requires Gravity Forms to be installed and active.

== Installation ==

1. Upload the `entry-judging-for-gravity-forms` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Judging > Settings** to choose the form, score scale, and judge-visible fields.
4. Go to **Judging > Judges** to assign which users can score.
5. Judges score entries under the **Judging** menu.

== Frequently Asked Questions ==

= Does this require Gravity Forms? =

Yes. Gravity Forms must be installed and active.

= Can judges see each other's scores? =

No. Each judge's score is stored independently and is not shown to other judges.

= Can a judge see who submitted an entry? =

Not by default. Name and Email fields are hidden, and you can further restrict which fields judges see in Settings.

== Changelog ==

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
