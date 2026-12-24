=== Entry Judging for Gravity Forms ===
Contributors: shaun3180
Tags: gravity forms, judging, scoring, contest, blind review
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blind, anonymous judging of Gravity Forms entries — identifying fields hidden, per-judge scores, and results locked until every judge finishes.

== Description ==

Entry Judging for Gravity Forms turns any Gravity Forms form into a fair, blind judging workflow. Designate judges, hide the fields that reveal who submitted an entry, and let each judge score independently. Results stay locked until every judge has finished, so no one is influenced by scores already in.

Built for photo contests, scholarships, awards, grant panels, hiring shortlists, and any panel review that needs to stay impartial.

**Everything in this plugin is free and fully functional.** There is no trial, no locked feature, and no license key.

= Core features =

* **Blind review** — Name, Email, Phone, Address, and Website fields are hidden from judges by default, so scoring stays anonymous. File-upload filenames are masked too. You choose exactly which fields judges see.
* **Per-judge scoring** — each judge saves their own numeric score per entry; scores never overwrite one another. Scores autosave as they are entered.
* **Judge roles** — designate any WordPress user as a judge without giving them administrator access. Administrators always have access.
* **Form picker** — choose which Gravity Forms form is being judged.
* **Configurable score scale** — set the minimum and maximum of the numeric scale (for example 1–10).
* **Field selection** — pick which fields judges see, so a long form can show only the few that need evaluation.
* **Reveal lock** — results stay hidden until every assigned judge has scored every entry, which keeps judging fair.
* **Ranked results** — entries are ranked by average score, with a per-judge score breakdown, and a completion tracker showing which judges are done.
* **Admin override** — force-reveal results early (and re-lock them) when a judge cannot finish.
* **Close entries for judging** — freeze the entry pool once judging is under way, so a late submission can't silently re-lock a finished round.
* **Progress at a glance** — a live "X of Y scored" indicator and progress bar, a "Show unscored only" filter, and a "Jump to next unscored" button make large entry pools fast to work through.
* **One entry at a time** — an optional card-stack view shows a single entry at once with Prev/Next navigation and keyboard shortcuts (arrows to move, Enter to score and advance), for judges who prefer to focus on one submission at a time.
* **Recusal for conflicts of interest** — a judge who knows an entrant can mark "Abstain (conflict of interest)" instead of guessing or blocking the reveal. It counts as complete for that judge and is excluded from that entry's average.
* **Reset for a new contest** — reuse the same form next round: save the current rankings to the Archive screen with one click, then clear every judge's scores so the form is ready to judge again. Entries themselves are never touched.

= Requires Gravity Forms =

This plugin extends [Gravity Forms](https://www.gravityforms.com/) and requires it to be installed and active. Gravity Forms is a commercial plugin and is not included.

= Premium add-on =

A separate premium add-on, **Entry Judging for Gravity Forms Pro**, adds capabilities for larger contests: judging multiple forms with a per-judge form switcher, a weighted rubric builder, qualitative per-entry feedback, automated judge reminder emails, and CSV/XLSX results export. The Pro add-on is a separate product and is not required — the plugin here is complete on its own. Details: https://addasitebuilders.com/entry-judging-for-gravity-forms/

== Installation ==

1. Ensure [Gravity Forms](https://www.gravityforms.com/) is installed and active.
2. Upload the `entry-judging-for-gravity-forms` folder to `/wp-content/plugins/`, or install through **Plugins → Add New**.
3. Activate **Entry Judging for Gravity Forms** through the **Plugins** menu.
4. Go to **Judging → Settings**, choose the form to judge, set the score scale, and select which fields judges see.
5. Go to **Judging → Judges** to designate which users can score.
6. Judges score entries under the **Judging** menu. View rankings under **Judging → Results** once judging is complete.

== Frequently Asked Questions ==

= Does this require Gravity Forms? =

Yes. It reads and scores Gravity Forms entries, so Gravity Forms must be installed and active. The plugin shows a notice and stays inactive if Gravity Forms is not present.

= How is judging kept anonymous? =

Name, Email, Phone, Address, and Website field types are hidden from judges by default, and file-upload filenames are masked (shown as "Uploaded file 1" rather than the original filename) since a name embedded in a filename can be just as identifying. Plain text fields can't be auto-detected the same way — if a form asks "Your name" as a generic text field, the Settings screen flags it with a warning so you know to leave it unchecked. You can refine exactly which fields judges see in Settings, so only the content that needs evaluating is shown.

= How are scores stored? =

Each judge's score for an entry is stored separately, keyed to their user account, so judges never overwrite one another. Scores are saved against the Gravity Forms entry.

= When do results become visible? =

Results are locked until every assigned judge has scored every entry. An administrator can override the lock to reveal results early, and can re-lock them at any time.

= Can a judge score entries without a full admin account? =

Yes. Assigning a user as a judge grants only access to the Judging screen — not administrator access.

= Whose scores count toward the results? =

Once you've assigned judges, only their scores count toward averages and rankings by default. An option lets you also include scores left by administrators or by users who are no longer assigned. Before any judges are assigned, every score counts automatically — handy if you (the admin) are judging solo — and it switches to the safer "assigned judges only" behavior the moment you assign a real panel.

= Can I reuse the same form for next year's contest? =

Yes. Use "Reset for a new contest" at the bottom of the Settings screen. It saves the current final rankings to the Archive screen, then clears every judge's scores for that form so it's ready to judge again — entries, judges, and your form/field settings are all left as they are.

== Screenshots ==

1. The Judging screen: entries shown with identifying fields hidden and a score input per entry.
2. Settings: choose the form, set the score scale, and pick which fields judges can see.
3. Judges: designate which WordPress users may score.
4. Results: ranked entries with per-judge completion tracking and the reveal lock.
5. Archive: saved rankings from past contest rounds, after resetting a form for reuse.

== Changelog ==

= 1.7.2 =
* Links to uploaded files on the Judging screen are now Gravity Forms download links instead of the file's direct address. Judges can open files on sites that restrict downloads or store uploads privately, and the address of the uploads folder is no longer shown. No change to scores, settings, or how judges use the screen.

= 1.7.1 =
* Confirm compatibility with WordPress 7.1. No functional changes.

= 1.7.0 =
* Add "Reset for a new contest" to the Settings screen: saves a snapshot of the current final rankings to a new Archive screen, then clears every judge's scores for the active form so it's ready to reuse for a new round. Entries, judges, and form/field settings are left untouched.
* Add a new Archive screen listing every saved round's rankings (rank, entry, average, judges scored), each individually deletable.

= 1.6.0 =
* Blind mode now hides Phone, Address, and Website fields by default alongside Name and Email, closing several ways an entrant's identity could previously reach judges unblocked.
* File-upload fields now show judges a generic label (e.g. "Uploaded file 1 (.jpg)") instead of the original filename, since a filename like a person's name is itself identifying.
* The Settings screen now flags plain text/textarea fields whose label suggests identifying content (e.g. "Your Name", "Company"), since Gravity Forms gives those no reliable type to auto-hide by — this is a warning to review, not an automatic hide, so it never silently removes a field you intended judges to see.

= 1.5.1 =
* Scores now count automatically before any judges are assigned, so a solo admin judging their own contest sees results without needing to enable "Also count scores from unassigned users and administrators" first. The moment a real judge is assigned, counting reverts to the safer "assigned judges only" default. No change for sites that already have judges assigned.

= 1.5.0 =
* Move all JavaScript out of inline `<script>` tags and into properly registered, versioned files (`wp_enqueue_script()`), loaded only on the Judging and Settings screens rather than admin-wide. No functional changes for judges or administrators.

= 1.4.0 =
* Add "Abstain (conflict of interest)" to the Judging screen: a judge who knows an entrant can recuse themselves from that one entry instead of guessing or leaving it unscored. A recusal counts as complete toward that judge's progress (so it doesn't block the reveal lock) but is excluded from that entry's average.
* The Results screen now shows how many judges recused from an entry alongside its score count, so a lower judge count isn't mistaken for an unfinished judge.

= 1.3.0 =
* Add an optional "One entry at a time" card-stack view to the Judging screen: a single entry is shown at once with Prev/Next buttons and a position indicator, instead of the full scrolling list.
* Add keyboard shortcuts for stack view: left/right arrows (or N/P) to move between entries, Enter to jump into the score field and, from the score field, to save and advance, and U to toggle "Show unscored only".
* The view choice is remembered per browser, the same way "Show unscored only" already is, and has no effect on scoring, saved data, or Results.

= 1.2.0 =
* Add a live "X of Y scored" progress indicator and bar to the Judging screen.
* Add a "Show unscored only" filter (remembered per browser) so a judge can hide entries they've already scored.
* Add a "Jump to next unscored" button that scrolls straight to the next entry that still needs a score and focuses its score field.
* Entry cards now update their scored state instantly on autosave, without a page reload.

= 1.1.0 =
* Add "Close entries for judging" on the Judging screen: freezes the entry pool as of the moment you close it, so submissions that arrive afterward are excluded from judging, completion counts and Results instead of silently re-locking a finished round. Reopen at any time; closing resets automatically when you switch to a different form.

= 1.0.0 =
* Initial WordPress.org release.
* Blind judging with configurable judge-visible fields (Name and Email hidden by default).
* Per-judge scoring with autosave and a configurable score scale.
* Judge role assignment without administrator access.
* Reveal lock with completion tracking, ranked results, and an admin force-reveal/re-lock override.

== Upgrade Notice ==

= 1.7.2 =
Judges now open uploaded files through Gravity Forms download links, which also work when uploads are stored privately. Safe to update.

= 1.7.1 =
Confirms compatibility with WordPress 7.1. No functional changes. Safe to update.

= 1.7.0 =
Adds "Reset for a new contest" (Settings) and a new Archive screen for saved rankings from past rounds. Purely additive — nothing changes for existing scores or settings until you use it. Safe to update.

= 1.6.0 =
Phone, Address, and Website are now hidden from judges by default too (previously just Name and Email). Only affects sites with no saved field selection in Settings. If judges relied on seeing those fields, review and re-check them after updating.

= 1.5.1 =
Solo admin judging without a separate judge account? Your scores now count by default until you assign a real judge panel. Safe to update; no effect once judges are assigned.

= 1.5.0 =
Internal fix: JavaScript now loads via wp_enqueue_script() instead of inline <script> tags, addressing a WordPress.org plugin review requirement. No visible changes. Safe to update.

= 1.4.0 =
Adds "Abstain (conflict of interest)" so a judge can recuse from a single entry instead of guessing or leaving it unscored. No settings changes required. Safe to update.

= 1.3.0 =
Adds an optional "One entry at a time" card-stack view with Prev/Next navigation and keyboard shortcuts to the Judging screen. Purely a display option judges can toggle on; no settings changes required. Safe to update.

= 1.2.0 =
Adds a progress indicator, an unscored-only filter, and a jump-to-next-unscored button to the Judging screen. No settings changes required. Safe to update.

= 1.1.0 =
Adds "Close entries for judging" so late submissions can't silently re-lock a finished round. No action required to upgrade.

= 1.0.0 =
Initial WordPress.org release.