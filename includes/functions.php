<?php
/**
 * Public helper functions and extension-point API.
 *
 * These global functions are the plugin's documented, stable surface: the Pro
 * add-on and third-party integrations call them by name, and several apply
 * filters that add-ons hook. The class-based internals below delegate to these
 * (or vice versa) so the public API never changes shape.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Settings
 *
 * Stored as a single option array so we add fields later without new options.
 *   form_id        int      selected Gravity Forms form (0 = none chosen yet)
 *   score_min      int      bottom of the score scale
 *   score_max      int      top of the score scale
 *   visible_fields string[] field IDs judges may see (empty = auto default:
 *                           every input field except Name/Email types)
 *   entries_closed_at int   GMT timestamp the entry pool was frozen at, or 0
 *                           if entries are still open (see ejgf_get_all_entries())
 * ---------------------------------------------------------------------- */
function ejgf_default_settings() {
	return array(
		'form_id'        => 0,
		'score_min'      => 1,
		'score_max'      => 10,
		'visible_fields' => array(),
		'force_reveal'   => false,
		// When false, only currently-assigned judges' scores count toward
		// averages, results and export. When true, scores left by unassigned
		// users or administrators are counted too.
		'include_unassigned' => false,
		// 0 = entries stay open (new submissions are picked up automatically).
		// Non-zero = a GMT timestamp; entries submitted after it are excluded
		// from judging/completion/results so a late submission can't silently
		// re-lock a finished round. Set via EJGF_Judging::maybe_toggle_close_entries().
		'entries_closed_at' => 0,
		// When true (default), each judge sees entries in their own stable,
		// pseudo-random order on the Judging screen — see
		// ejgf_order_entries_for_judge(). Mitigates order/serial-position bias.
		'randomize_order' => true,
	);
}

function ejgf_get_settings() {
	$saved = get_option( EJGF_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, ejgf_default_settings() );
}

function ejgf_get_form_id() {
	/**
	 * Filter the active form being judged.
	 *
	 * Add-ons (e.g. multi-form support) can override the single configured form
	 * at runtime — for example, based on a per-user "active form" selection.
	 *
	 * @param int $form_id The configured form ID.
	 */
	return (int) apply_filters( 'ejgf_active_form_id', (int) ejgf_get_settings()['form_id'] );
}

/**
 * GMT timestamp the entry pool was frozen at, or 0 if entries are open.
 *
 * @return int
 */
function ejgf_entries_closed_at() {
	return (int) ejgf_get_settings()['entries_closed_at'];
}

/**
 * How many entries have arrived after the close-entries cutoff (0 if entries
 * are open, or there's no form/Gravity Forms). Used to tell an admin how many
 * late submissions are currently sitting outside the judged set.
 *
 * @param int $form_id Form ID.
 * @return int
 */
function ejgf_late_entry_count( $form_id ) {
	$closed_at = ejgf_entries_closed_at();
	if ( ! $closed_at || ! $form_id || ! class_exists( 'GFAPI' ) ) {
		return 0;
	}
	$count = GFAPI::count_entries(
		$form_id,
		array(
			'status'     => 'active',
			'start_date' => gmdate( 'Y-m-d H:i:s', $closed_at + 1 ),
		)
	);
	return is_wp_error( $count ) ? 0 : (int) $count;
}

function ejgf_get_score_min() {
	/**
	 * Filter the minimum score for the active form.
	 *
	 * @param int $min     Configured minimum.
	 * @param int $form_id Active form ID.
	 */
	return (int) apply_filters( 'ejgf_score_min', (int) ejgf_get_settings()['score_min'], ejgf_get_form_id() );
}

function ejgf_get_score_max() {
	/**
	 * Filter the maximum score for the active form.
	 *
	 * @param int $max     Configured maximum.
	 * @param int $form_id Active form ID.
	 */
	return (int) apply_filters( 'ejgf_score_max', (int) ejgf_get_settings()['score_max'], ejgf_get_form_id() );
}

/**
 * Gravity Forms field types blind mode hides by default.
 *
 * These are types whose value is *structurally* identifying no matter what
 * the form author labels them — unlike a generic 'text' field, a 'phone' or
 * 'address' field reliably holds a phone number or mailing address every
 * time. 'website' is included because a personal/portfolio URL is routinely
 * as identifying as a name in a judged-entry context (an entrant's own
 * site). This is the single source of truth for the default; every place
 * that needs it (the judging screen and the settings checkboxes) reads from
 * here so they can't drift out of sync with each other.
 *
 * This can't catch a plain 'text' field labeled "Your name" — Gravity Forms
 * gives that no structural signal, only a label, which is why the settings
 * screen separately *warns* (rather than auto-hides) text fields whose label
 * looks identifying. See ejgf_field_label_suggests_identity().
 *
 * @return string[] Gravity Forms field type slugs.
 */
function ejgf_identity_field_types() {
	/**
	 * Filter which Gravity Forms field types are treated as identifying and
	 * hidden from judges by default.
	 *
	 * @param string[] $types Field type slugs.
	 */
	return apply_filters( 'ejgf_identity_field_types', array( 'name', 'email', 'phone', 'address', 'website' ) );
}

/**
 * Heuristic: does a freeform text field's label suggest it holds identifying
 * information, even though its Gravity Forms field type isn't one of the
 * types ejgf_identity_field_types() already hides automatically?
 *
 * This intentionally only ever powers a *warning* in the settings UI — it
 * never removes a field from the visible list on its own. A false positive
 * there just costs an admin a glance; auto-hiding on a label guess could
 * instead silently break judging (e.g. a "Company Name" field an admin
 * deliberately wants judges to see). Admins stay in control of the final
 * visible-field list.
 *
 * @param object $field Gravity Forms field object.
 * @return bool
 */
function ejgf_field_label_suggests_identity( $field ) {
	// Only plain free-text fields need this: every other type either has a
	// reliable structural signal already (handled by
	// ejgf_identity_field_types()) or isn't the kind of field an entrant
	// types their own identifying details into.
	if ( ! in_array( $field->type, array( 'text', 'textarea' ), true ) ) {
		return false;
	}

	$haystack = trim( $field->label . ' ' . $field->adminLabel );
	if ( '' === $haystack ) {
		return false;
	}

	/**
	 * Filter the pattern used to flag freeform text fields whose label
	 * suggests identifying content (e.g. "Your name", "Company", "Contact").
	 *
	 * @param string $pattern PCRE pattern, including delimiters.
	 */
	$pattern = apply_filters(
		'ejgf_identity_label_pattern',
		'/\b(name|address|phone|e-?mail|company|employer|organi[sz]ation|school|studio|team\s*members?|contact|social(\s*media)?|handle|username|instagram|twitter|facebook|linkedin|website|url)\b/i'
	);

	return (bool) preg_match( $pattern, $haystack );
}

/**
 * Effective list of field IDs (as strings) shown to judges for a given form.
 *
 * When the admin has saved an explicit whitelist we use it; otherwise we fall
 * back to a sensible default: every input field except the identifying types
 * in ejgf_identity_field_types(), which keeps blind review working out of
 * the box.
 */
function ejgf_visible_field_ids( $form ) {
	$settings   = ejgf_get_settings();
	$configured = array_filter( array_map( 'strval', (array) $settings['visible_fields'] ), 'strlen' );

	if ( ! empty( $configured ) ) {
		$visible = array_values( $configured );
	} else {
		$blind_types = ejgf_identity_field_types();
		$visible     = array();
		foreach ( $form['fields'] as $field ) {
			if ( ! empty( $field->displayOnly ) ) {
				continue;
			}
			if ( in_array( $field->type, $blind_types, true ) ) {
				continue;
			}
			$visible[] = (string) $field->id;
		}
	}

	/**
	 * Filter the list of field IDs shown to judges.
	 *
	 * @param string[] $visible Field IDs as strings.
	 * @param array    $form    Gravity Forms form object.
	 */
	return apply_filters( 'ejgf_visible_field_ids', $visible, $form );
}

/**
 * Whether the current user may score entries.
 */
function ejgf_current_user_can_judge() {
	return current_user_can( EJGF_JUDGE_CAP ) || current_user_can( 'manage_options' );
}

/**
 * Field IDs (strings) that are checked by default for a form: every input
 * field except the identifying types in ejgf_identity_field_types().
 */
function ejgf_default_visible_for_form( $form ) {
	$out = array();
	if ( empty( $form['fields'] ) ) {
		return $out;
	}
	$blind_types = ejgf_identity_field_types();
	foreach ( $form['fields'] as $field ) {
		if ( ! empty( $field->displayOnly ) ) {
			continue;
		}
		if ( in_array( $field->type, $blind_types, true ) ) {
			continue;
		}
		$out[] = (string) $field->id;
	}
	return $out;
}

/**
 * Build the field-checkbox markup for a form. Shared by the settings page and
 * the AJAX endpoint so server-rendered and live-loaded markup stay identical.
 *
 * @param array    $form        Gravity Forms form object.
 * @param string[] $checked_ids Field IDs that should be checked.
 * @return string HTML.
 */
function ejgf_field_checkboxes_html( $form, $checked_ids ) {
	$checked_ids = array_map( 'strval', (array) $checked_ids );
	$shown       = false;
	ob_start();
	echo '<fieldset>';
	foreach ( $form['fields'] as $field ) {
		if ( ! empty( $field->displayOnly ) ) {
			continue; // skip section breaks, HTML blocks, page breaks
		}
		$shown              = true;
		$is_checked         = in_array( (string) $field->id, $checked_ids, true );
		$is_id              = in_array( $field->type, ejgf_identity_field_types(), true );
		$maybe_identifying  = ! $is_id && ejgf_field_label_suggests_identity( $field );
		/* translators: %d: Gravity Forms field ID. */
		$label      = '' !== trim( (string) $field->label ) ? $field->label : sprintf( __( 'Field %d', 'entry-judging-for-gravity-forms' ), $field->id );
		?>
		<label style="display:block;margin-bottom:6px;">
			<input type="checkbox" name="ejgf_visible_fields[]" value="<?php echo esc_attr( $field->id ); ?>" <?php checked( $is_checked ); ?> />
			<?php echo esc_html( $label ); ?>
			<span style="color:#646970;">(<?php echo esc_html( $field->type ); ?>)</span>
			<?php if ( $is_id ) : ?>
				<span style="color:#b32d2e;font-size:12px;">&mdash; <?php esc_html_e( 'identifying field; leave unchecked to keep judging blind', 'entry-judging-for-gravity-forms' ); ?></span>
			<?php elseif ( $maybe_identifying ) : ?>
				<span style="color:#9a6300;font-size:12px;">&mdash; <?php esc_html_e( 'this label suggests it may contain identifying info -- Gravity Forms text fields can\'t be auto-hidden, so double-check before leaving it checked', 'entry-judging-for-gravity-forms' ); ?></span>
			<?php elseif ( 'fileupload' === $field->type ) : ?>
				<span style="color:#9a6300;font-size:12px;">&mdash; <?php esc_html_e( 'file names are masked to judges, but review uploaded content for anything else identifying', 'entry-judging-for-gravity-forms' ); ?></span>
			<?php endif; ?>
		</label>
		<?php
	}
	echo '</fieldset>';
	if ( ! $shown ) {
		echo '<p>' . esc_html__( 'This form has no scorable fields.', 'entry-judging-for-gravity-forms' ) . '</p>';
	} else {
		echo '<p class="description">' . esc_html__( 'Check only the fields judges need to evaluate. Everything else stays hidden.', 'entry-judging-for-gravity-forms' ) . '</p>';
	}
	return ob_get_clean();
}

/**
 * Judge-facing display value for a field's entry data.
 *
 * Delegates to Gravity Forms' own rendering for every type except file
 * uploads. Gravity Forms' default file-upload rendering shows the original
 * uploaded filename as the visible link text (e.g.
 * "shaun-geisert-headshot.jpg") — a common way identity leaks through blind
 * review even though "fileupload" isn't in ejgf_identity_field_types() (the
 * file's *contents* are usually exactly what a judge needs to see). This
 * keeps the file itself viewable/downloadable but replaces the filename
 * judges see with a generic, numbered label instead.
 *
 * The link is a Gravity Forms download link, the same kind its own entry
 * screens use, rather than the file's direct address in the uploads folder.
 * That keeps the address of the uploads folder hidden, respects any download
 * permissions the site has added, and works when files are stored somewhere
 * a web address can't reach.
 *
 * Caveat: this only masks the displayed *label*. Gravity Forms preserves the
 * original filename in the link itself, so a judge who inspects the
 * link target (view source, hover, right-click "copy link") rather than
 * reading its text could still see it. Fully closing that gap means renaming
 * the file at upload time (e.g. hooking `gform_upload_path`), which is a
 * bigger change than a display-layer fix — worth doing, but flagged here
 * rather than silently assumed to be covered.
 *
 * @param object $field    Gravity Forms field object.
 * @param mixed  $value    Raw entry value for the field, as returned by
 *                          GFFormsModel::get_lead_field_value().
 * @param int    $entry_id Entry the value belongs to.
 * @return string HTML.
 */
function ejgf_display_field_value( $field, $value, $entry_id = 0 ) {
	if ( 'fileupload' !== $field->type ) {
		return $field->get_value_entry_detail( $value, '', false, 'html' );
	}

	$value = (string) $value;
	$urls  = json_decode( $value, true );
	if ( ! is_array( $urls ) ) {
		$urls = ( '' !== trim( $value ) ) ? array( $value ) : array();
	}

	if ( empty( $urls ) ) {
		return '';
	}

	$links = array();
	foreach ( array_values( $urls ) as $i => $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			continue;
		}
		$ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$label = $ext
			/* translators: 1: file number (1-indexed), 2: file extension, no leading dot. */
			? sprintf( __( 'Uploaded file %1$d (.%2$s)', 'entry-judging-for-gravity-forms' ), $i + 1, $ext )
			/* translators: %d: file number (1-indexed). */
			: sprintf( __( 'Uploaded file %d', 'entry-judging-for-gravity-forms' ), $i + 1 );

		$href    = method_exists( $field, 'get_download_url' ) ? $field->get_download_url( $url, false, $entry_id ) : $url;
		$links[] = '<a href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
	}

	if ( empty( $links ) ) {
		return '';
	}

	return implode( '<br />', $links );
}

/**
 * Collect every stored score for a form, keyed by entry ID.
 *
 * One query against the Gravity Forms entry-meta table picks up all judges'
 * scores regardless of who they are. Entries a judge recused themselves from
 * (EJGF_ABSTAIN_VALUE) are excluded here — see ejgf_get_entry_abstain_counts()
 * to find out how many judges recused from a given entry.
 *
 * @param int $form_id Form ID.
 * @return array<int,int[]> entry_id => list of integer scores.
 */
function ejgf_get_entry_scores( $form_id ) {
	global $wpdb;
	$scores = array();
	if ( ! $form_id ) {
		return $scores;
	}

	$table = method_exists( 'GFFormsModel', 'get_entry_meta_table_name' )
		? GFFormsModel::get_entry_meta_table_name()
		: $wpdb->prefix . 'gf_entry_meta';

	$like = $wpdb->esc_like( EJGF_META_PREFIX ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- aggregating scores across all judges; table name comes from the GF API.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT entry_id, meta_key, meta_value FROM {$table} WHERE form_id = %d AND meta_key LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from GF API, values are prepared.
			$form_id,
			$like
		)
	);

	// Only scores from counted scorers (assigned judges, unless the admin has
	// opted to include everyone) contribute to averages and rankings.
	$counted    = ejgf_counted_scorer_map();
	$prefix_len = strlen( EJGF_META_PREFIX );

	if ( $rows ) {
		foreach ( $rows as $row ) {
			if ( null === $row->meta_value || '' === $row->meta_value ) {
				continue;
			}
			if ( EJGF_ABSTAIN_VALUE === $row->meta_value ) {
				continue; // Recusal: complete for the judge, excluded from this entry's average.
			}
			$uid = (int) substr( $row->meta_key, $prefix_len );
			if ( null !== $counted && ! isset( $counted[ $uid ] ) ) {
				continue;
			}
			$scores[ (int) $row->entry_id ][] = (int) $row->meta_value;
		}
	}

	return $scores;
}

/**
 * How many counted scorers have recused themselves (conflict of interest) from
 * each entry.
 *
 * A recusal is a deliberate, valid outcome for a judge/entry pair: it counts as
 * complete toward that judge's progress (ejgf_judge_scored_counts() only checks
 * that the stored meta value is non-empty, so it doesn't need to know about
 * recusals specifically), but it must never be treated as a score — this is why
 * ejgf_get_entry_scores() skips EJGF_ABSTAIN_VALUE rows entirely. This helper
 * exists so the Results screen can show *why* an entry has fewer scores than
 * the judge roster, instead of that looking like an incomplete judge.
 *
 * @param int $form_id Form ID.
 * @return array<int,int> entry_id => number of counted judges who recused.
 */
function ejgf_get_entry_abstain_counts( $form_id ) {
	global $wpdb;
	$out = array();
	if ( ! $form_id ) {
		return $out;
	}

	$table = method_exists( 'GFFormsModel', 'get_entry_meta_table_name' )
		? GFFormsModel::get_entry_meta_table_name()
		: $wpdb->prefix . 'gf_entry_meta';

	$like = $wpdb->esc_like( EJGF_META_PREFIX ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- per-entry recusal counts; table name comes from the GF API.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT entry_id, meta_key FROM {$table} WHERE form_id = %d AND meta_key LIKE %s AND meta_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from GF API, values are prepared.
			$form_id,
			$like,
			EJGF_ABSTAIN_VALUE
		)
	);

	$counted    = ejgf_counted_scorer_map();
	$prefix_len = strlen( EJGF_META_PREFIX );

	if ( $rows ) {
		foreach ( $rows as $row ) {
			$uid = (int) substr( $row->meta_key, $prefix_len );
			if ( null !== $counted && ! isset( $counted[ $uid ] ) ) {
				continue;
			}
			$eid         = (int) $row->entry_id;
			$out[ $eid ] = isset( $out[ $eid ] ) ? $out[ $eid ] + 1 : 1;
		}
	}

	return $out;
}

/**
 * Dependency-free horizontal bar showing an average within the score scale.
 *
 * @param float $avg Average score.
 * @param int   $min Scale minimum.
 * @param int   $max Scale maximum.
 * @return string HTML.
 */
function ejgf_score_bar_html( $avg, $min, $max ) {
	$range = $max - $min;
	$frac  = ( $range > 0 ) ? ( $avg - $min ) / $range : 0;
	$frac  = max( 0, min( 1, $frac ) );
	$pct   = (int) round( $frac * 100 );

	$out  = '<div style="background:#f0f0f1;border-radius:3px;height:8px;width:100%;max-width:150px;overflow:hidden;margin-top:4px;">';
	$out .= '<div style="background:#2271b1;height:8px;width:' . $pct . '%;"></div>';
	$out .= '</div>';
	return $out;
}

/**
 * Render the Judging screen's progress bar and its "show unscored only" /
 * "jump to next unscored" controls.
 *
 * Purely presentational: the live counting, filtering and scrolling behavior
 * are wired up by EJGF_Judging::print_progress_script(), which reads the
 * ejgf-card--scored / ejgf-card--unscored classes this markup's companion
 * cards carry (see EJGF_Judging::render_entry()).
 *
 * @param int $scored Entries the current judge has already scored.
 * @param int $total  Total entries in the judged pool.
 * @return string HTML.
 */
function ejgf_judging_progress_html( $scored, $total ) {
	$pct = $total > 0 ? (int) round( $scored / $total * 100 ) : 0;

	ob_start();
	?>
	<div class="ejgf-progress" style="max-width:780px;margin:0 0 18px;padding:14px 18px;background:#fff;border:1px solid #c3c4c7;border-radius:6px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px;">
		<div>
			<strong id="ejgf-progress-count" aria-live="polite">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: entries this judge has scored so far, 2: total entries in the judged pool. */
						__( '%1$d of %2$d scored', 'entry-judging-for-gravity-forms' ),
						$scored,
						$total
					)
				);
				?>
			</strong>
			<div style="background:#f0f0f1;border-radius:3px;height:8px;width:220px;max-width:100%;overflow:hidden;margin-top:6px;">
				<div id="ejgf-progress-bar-fill" style="background:#2271b1;height:8px;width:<?php echo esc_attr( $pct ); ?>%;"></div>
			</div>
		</div>
		<div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
			<label style="display:flex;align-items:center;gap:6px;font-weight:600;white-space:nowrap;">
				<input type="checkbox" id="ejgf-toggle-unscored" />
				<?php esc_html_e( 'Show unscored only', 'entry-judging-for-gravity-forms' ); ?>
			</label>
			<button type="button" id="ejgf-jump-unscored" class="button">
				<?php esc_html_e( 'Jump to next unscored', 'entry-judging-for-gravity-forms' ); ?>
			</button>
			<label style="display:flex;align-items:center;gap:6px;font-weight:600;white-space:nowrap;border-left:1px solid #dcdcde;padding-left:16px;">
				<input type="checkbox" id="ejgf-toggle-stack" />
				<?php esc_html_e( 'One entry at a time', 'entry-judging-for-gravity-forms' ); ?>
			</label>
		</div>
	</div>

	<?php
	/**
	 * Prev/next bar for "one entry at a time" mode. Hidden by default; shown by
	 * EJGF_Judging::print_progress_script() when stack mode is active (a purely
	 * client-side, per-browser preference — nothing here is stored server-side).
	 * Sticky within the wp-admin viewport so it stays reachable while a judge
	 * scrolls a long entry.
	 */
	?>
	<div id="ejgf-stack-nav" style="display:none;position:sticky;top:32px;z-index:10;max-width:780px;margin:0 0 18px;padding:10px 18px;background:#fff;border:1px solid #c3c4c7;border-radius:6px;align-items:center;justify-content:space-between;gap:14px;box-shadow:0 1px 2px rgba(0,0,0,.04);">
		<button type="button" id="ejgf-stack-prev" class="button">&larr; <?php esc_html_e( 'Previous', 'entry-judging-for-gravity-forms' ); ?></button>
		<span id="ejgf-stack-position" style="font-weight:600;color:#1d2327;white-space:nowrap;"></span>
		<button type="button" id="ejgf-stack-next" class="button"><?php esc_html_e( 'Next', 'entry-judging-for-gravity-forms' ); ?> &rarr;</button>
		<span style="color:#646970;font-size:12px;white-space:nowrap;">
			<?php esc_html_e( 'Keyboard: arrows to move, Enter to score and advance, U for unscored-only', 'entry-judging-for-gravity-forms' ); ?>
		</span>
	</div>
	<?php
	return ob_get_clean();
}

if ( ! function_exists( 'ejgf_get_all_entries' ) ) {
	/**
	 * Fetch ALL entries for a form by looping through pages.
	 *
	 * GFAPI::get_entries() caps a single call at its page_size, so a fixed
	 * page_size silently drops entries once a contest grows past it. This helper
	 * pages through every entry so judging, results, reminders and export all see
	 * the complete set. Uses a consistent page size everywhere.
	 *
	 * Entries are restricted to active status (trashed and spam entries are
	 * excluded) unless the caller explicitly overrides 'status' in $search.
	 *
	 * Once an admin closes entries for judging (ejgf_entries_closed_at()), the
	 * pool is additionally capped to entries created at or before that moment,
	 * unless the caller explicitly passes its own 'end_date'. This is what
	 * keeps the judged set stable: without it, a submission that arrives after
	 * a panel finishes scoring would flip every judge back to "incomplete" and
	 * silently re-lock Results.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $search  Optional GFAPI search criteria.
	 * @return array Entries (empty array on error or none found).
	 */
	function ejgf_get_all_entries( $form_id, $search = array() ) {
		if ( ! isset( $search['status'] ) ) {
			$search['status'] = 'active';
		}

		if ( ! isset( $search['end_date'] ) ) {
			$closed_at = ejgf_entries_closed_at();
			if ( $closed_at ) {
				$search['end_date'] = gmdate( 'Y-m-d H:i:s', $closed_at );
			}
		}

		$all       = array();
		$page_size = 200;
		$offset    = 0;

		do {
			$batch = GFAPI::get_entries(
				$form_id,
				$search,
				null,
				array(
					'offset'    => $offset,
					'page_size' => $page_size,
				)
			);

			if ( is_wp_error( $batch ) || empty( $batch ) ) {
				break;
			}

			$all     = array_merge( $all, $batch );
			$fetched = count( $batch );
			$offset += $fetched;
		} while ( $fetched === $page_size );

		return $all;
	}
}

if ( ! function_exists( 'ejgf_order_entries_for_judge' ) ) {
	/**
	 * Order entries for a specific judge, mitigating order/serial-position bias.
	 *
	 * When enabled (the 'randomize_order' setting, on by default), each judge
	 * sees entries in their own stable, pseudo-random order instead of every
	 * judge seeing the same fixed (e.g. submission-date) order. The order is
	 * derived from a hash of the judge's user ID and each entry ID rather than
	 * stored anywhere: it survives page reloads and new sessions with no extra
	 * rows, and it doesn't require re-randomizing (and thus disorienting a
	 * judge mid-round) when new entries are added to the pool — each entry's
	 * position is independent of the others.
	 *
	 * Only affects display order on the Judging screen. Scores are always
	 * keyed by entry ID, so this has no effect on saving, aggregation,
	 * ranking, or export.
	 *
	 * @param array $entries Entries as returned by ejgf_get_all_entries().
	 * @param int   $user_id The judge's user ID. Defaults to the current user.
	 * @return array Entries, possibly reordered.
	 */
	function ejgf_order_entries_for_judge( $entries, $user_id = 0 ) {
		$settings = ejgf_get_settings();
		if ( empty( $settings['randomize_order'] ) ) {
			return $entries;
		}

		$user_id = $user_id ? (int) $user_id : get_current_user_id();

		/**
		 * Filter whether entries are randomized for this judge/request.
		 *
		 * @param bool $randomize Whether to randomize. Default true (setting is on).
		 * @param int  $user_id   The judge's user ID.
		 */
		if ( ! apply_filters( 'ejgf_randomize_entry_order', true, $user_id ) ) {
			return $entries;
		}

		usort(
			$entries,
			static function ( $a, $b ) use ( $user_id ) {
				return strcmp( md5( $user_id . ':' . $a['id'] ), md5( $user_id . ':' . $b['id'] ) );
			}
		);

		return $entries;
	}
}

/**
 * Assigned judges = non-administrator users who hold the judge capability.
 *
 * @return WP_User[]
 */
function ejgf_get_assigned_judges() {
	$judges = array();
	foreach ( ejgf_candidate_users() as $candidate ) {
		$user = new WP_User( $candidate->ID );
		if ( $user->has_cap( EJGF_JUDGE_CAP ) ) {
			$judges[] = $candidate;
		}
	}
	return $judges;
}

/**
 * Non-administrator users who are eligible to be judges.
 *
 * @return WP_User[]
 */
function ejgf_candidate_users() {
	return get_users(
		array(
			'orderby'      => 'display_name',
			'order'        => 'ASC',
			'role__not_in' => array( 'administrator' ),
		)
	);
}

/**
 * User IDs whose scores are counted toward averages, results and export.
 *
 * The rule: only currently-assigned judges count, with two ways to widen that:
 *
 * 1. Explicit opt-in via the 'include_unassigned' setting.
 * 2. Automatically, when no judges are assigned at all. With an empty roster
 *    there's no panel left to protect from stray scores, and it's the common
 *    case of a solo admin judging their own contest without setting up a
 *    separate judge account — so scores count instead of silently vanishing.
 *    The moment a real judge is assigned, this reverts to the safe
 *    "only assigned judges count" behavior automatically.
 *
 * This is the single source of truth used by aggregation (ejgf_get_entry_scores)
 * and export (ejgfpro_user_scores) so a removed judge's or an admin's scores
 * can never silently pollute a real panel's results.
 *
 * @return int[]|null Map-friendly list of user IDs to count, or null to count
 *                    everyone (no filtering).
 */
function ejgf_counted_scorer_ids() {
	$settings = ejgf_get_settings();
	$judges   = ejgf_get_assigned_judges();

	if ( ! empty( $settings['include_unassigned'] ) || empty( $judges ) ) {
		$ids = null; // Count everyone: explicit opt-in, or no panel to protect yet.
	} else {
		$ids = array();
		foreach ( $judges as $judge ) {
			$ids[] = (int) $judge->ID;
		}
	}

	/**
	 * Filter which user IDs' scores are counted toward results.
	 *
	 * Return an array of user IDs to restrict counting to that set, or null to
	 * count every stored score regardless of who left it.
	 *
	 * @param int[]|null $ids Counted user IDs, or null for "count everyone".
	 */
	return apply_filters( 'ejgf_counted_scorer_ids', $ids );
}

/**
 * Lookup map (user_id => true) of counted scorers, or null to count everyone.
 *
 * @return array<int,bool>|null
 */
function ejgf_counted_scorer_map() {
	$ids = ejgf_counted_scorer_ids();
	if ( null === $ids ) {
		return null;
	}
	return array_flip( array_map( 'intval', (array) $ids ) );
}

/**
 * How many of the given entries each user has scored.
 *
 * @param int   $form_id   Form ID.
 * @param int[] $entry_ids Entry IDs that count toward completion.
 * @return array<int,int> user_id => number of those entries scored.
 */
function ejgf_judge_scored_counts( $form_id, $entry_ids ) {
	global $wpdb;
	$counts = array();
	if ( ! $form_id || empty( $entry_ids ) ) {
		return $counts;
	}

	$table = method_exists( 'GFFormsModel', 'get_entry_meta_table_name' )
		? GFFormsModel::get_entry_meta_table_name()
		: $wpdb->prefix . 'gf_entry_meta';

	$like = $wpdb->esc_like( EJGF_META_PREFIX ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- per-judge completion counts; table name comes from the GF API.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT entry_id, meta_key FROM {$table} WHERE form_id = %d AND meta_key LIKE %s AND meta_value <> ''", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from GF API, values are prepared.
			$form_id,
			$like
		)
	);

	$valid = array_flip( array_map( 'intval', $entry_ids ) );
	$seen  = array(); // user_id => array( entry_id => true )
	if ( $rows ) {
		$prefix_len = strlen( EJGF_META_PREFIX );
		foreach ( $rows as $row ) {
			$eid = (int) $row->entry_id;
			if ( ! isset( $valid[ $eid ] ) ) {
				continue;
			}
			$uid = (int) substr( $row->meta_key, $prefix_len );
			if ( $uid > 0 ) {
				$seen[ $uid ][ $eid ] = true;
			}
		}
	}

	foreach ( $seen as $uid => $set ) {
		$counts[ $uid ] = count( $set );
	}
	return $counts;
}

/* -------------------------------------------------------------------------
 * Ranking / Archive
 *
 * ejgf_build_ranked_results() is the single ranking implementation shared by
 * the Results screen (live) and the Archive snapshot taken on reset — so a
 * rank saved to Archive always matches what Results showed at that moment.
 *
 * Archives are stored as a single option: a list of lightweight snapshots
 * (rank, entry ID, average, judges-scored count, recusal count). No
 * individual judge scores and no entry field data are kept — see the Archive
 * screen's help tab.
 * ---------------------------------------------------------------------- */

/**
 * Rank a form's entries by average score.
 *
 * Standard competition ranking: tied averages share a rank, and the next
 * distinct rank skips ahead accordingly (e.g. 1, 2, 2, 4). Entries with no
 * counted scores yet sort last with a null rank.
 *
 * @param int   $form_id Form ID.
 * @param array $entries Entries as returned by ejgf_get_all_entries().
 * @return array<int,array{entry_id:int,scores:int[],count:int,abstain_count:int,avg:float|null,rank:int|null}>
 *               Rows sorted best-to-worst.
 */
function ejgf_build_ranked_results( $form_id, $entries ) {
	$scores_by_entry = ejgf_get_entry_scores( $form_id );
	$abstain_counts  = ejgf_get_entry_abstain_counts( $form_id );

	$rows = array();
	foreach ( $entries as $entry ) {
		$entry_id = (int) $entry['id'];
		$scores   = isset( $scores_by_entry[ $entry_id ] ) ? $scores_by_entry[ $entry_id ] : array();
		$count    = count( $scores );

		$rows[] = array(
			'entry_id'      => $entry_id,
			'scores'        => $scores,
			'count'         => $count,
			'abstain_count' => isset( $abstain_counts[ $entry_id ] ) ? $abstain_counts[ $entry_id ] : 0,
			'avg'           => $count ? array_sum( $scores ) / $count : null,
			'rank'          => null,
		);
	}

	// Highest average first; unscored entries last; entry ID breaks ties so
	// the order is stable across reloads.
	usort(
		$rows,
		static function ( $a, $b ) {
			if ( null === $a['avg'] && null === $b['avg'] ) {
				return $a['entry_id'] <=> $b['entry_id'];
			}
			if ( null === $a['avg'] ) {
				return 1;
			}
			if ( null === $b['avg'] ) {
				return -1;
			}
			if ( $a['avg'] === $b['avg'] ) {
				return $a['entry_id'] <=> $b['entry_id'];
			}
			return ( $a['avg'] < $b['avg'] ) ? 1 : -1;
		}
	);

	$rank     = 0;
	$position = 0;
	$prev_avg = null;
	foreach ( $rows as &$row ) {
		++$position;
		if ( null === $row['avg'] ) {
			continue; // Leave rank null for unscored entries.
		}
		if ( null === $prev_avg || $row['avg'] !== $prev_avg ) {
			$rank = $position;
		}
		$row['rank'] = $rank;
		$prev_avg    = $row['avg'];
	}
	unset( $row );

	return $rows;
}

/**
 * All saved Archive snapshots, newest first.
 *
 * @return array<int,array{id:string,form_id:int,form_title:string,archived_at:int,score_min:int,score_max:int,judge_count:int,rows:array}>
 */
function ejgf_get_archives() {
	$archives = get_option( EJGF_ARCHIVE_OPTION, array() );
	return is_array( $archives ) ? $archives : array();
}

/**
 * A single Archive snapshot by ID.
 *
 * @param string $archive_id Snapshot ID.
 * @return array|null
 */
function ejgf_get_archive( $archive_id ) {
	foreach ( ejgf_get_archives() as $archive ) {
		if ( isset( $archive['id'] ) && $archive['id'] === $archive_id ) {
			return $archive;
		}
	}
	return null;
}

/**
 * Prepend a snapshot to the stored Archive list.
 *
 * @param array $archive Snapshot, as built by ejgf_reset_for_new_contest().
 */
function ejgf_save_archive( array $archive ) {
	$archives = ejgf_get_archives();
	array_unshift( $archives, $archive );
	update_option( EJGF_ARCHIVE_OPTION, $archives, false );
}

/**
 * Delete a single Archive snapshot.
 *
 * @param string $archive_id Snapshot ID.
 */
function ejgf_delete_archive( $archive_id ) {
	$archives = array_values(
		array_filter(
			ejgf_get_archives(),
			static function ( $archive ) use ( $archive_id ) {
				return ! isset( $archive['id'] ) || $archive['id'] !== $archive_id;
			}
		)
	);
	update_option( EJGF_ARCHIVE_OPTION, $archives, false );
}

/**
 * Delete every stored score (and abstain marker) for a form, across every
 * judge. Used only by ejgf_reset_for_new_contest() — judge assignments and
 * entries themselves are never touched here.
 *
 * @param int $form_id Form ID.
 * @return int Number of meta rows deleted.
 */
function ejgf_clear_scores( $form_id ) {
	global $wpdb;
	$form_id = (int) $form_id;
	if ( ! $form_id ) {
		return 0;
	}

	$table = method_exists( 'GFFormsModel', 'get_entry_meta_table_name' )
		? GFFormsModel::get_entry_meta_table_name()
		: $wpdb->prefix . 'gf_entry_meta';

	$like = $wpdb->esc_like( EJGF_META_PREFIX ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- clearing every judge's scores on an explicit admin "reset for a new contest" action; table name comes from the GF API, same pattern as the reads in ejgf_get_entry_scores().
	$deleted = $wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$table} WHERE form_id = %d AND meta_key LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from GF API, values are prepared.
			$form_id,
			$like
		)
	);

	return false === $deleted ? 0 : (int) $deleted;
}

/**
 * Reset a form for a new round: snapshot the current final rankings to the
 * Archive, then clear every judge's scores so the form is ready to reuse.
 *
 * Judge assignments are left in place (the same panel often judges again),
 * and entries themselves are never touched. The manual reveal override and
 * the closed-entries cutoff are cleared too, so the new round starts open
 * and locked — the same reset a form switch already does in
 * EJGF_Settings::maybe_save_settings().
 *
 * @param int $form_id Form ID.
 * @return string|WP_Error New archive snapshot's ID, or a WP_Error if there
 *                         was nothing to reset.
 */
function ejgf_reset_for_new_contest( $form_id ) {
	$form_id = (int) $form_id;
	if ( ! $form_id || ! class_exists( 'GFAPI' ) ) {
		return new WP_Error( 'ejgf_no_form', __( 'No form is selected.', 'entry-judging-for-gravity-forms' ) );
	}

	$form = GFAPI::get_form( $form_id );
	if ( empty( $form ) ) {
		return new WP_Error( 'ejgf_form_not_found', __( 'The selected form could not be loaded.', 'entry-judging-for-gravity-forms' ) );
	}

	$entries = ejgf_get_all_entries( $form_id );
	$rows    = ejgf_build_ranked_results( $form_id, $entries );

	// Strip individual judge scores before storing — the snapshot keeps only
	// enough to look up who placed where in a past round.
	$snapshot_rows = array();
	foreach ( $rows as $row ) {
		$snapshot_rows[] = array(
			'rank'          => $row['rank'],
			'entry_id'      => $row['entry_id'],
			'avg'           => $row['avg'],
			'count'         => $row['count'],
			'abstain_count' => $row['abstain_count'],
		);
	}

	$archive = array(
		'id'          => wp_generate_uuid4(),
		'form_id'     => $form_id,
		'form_title'  => $form['title'],
		'archived_at' => time(),
		'score_min'   => ejgf_get_score_min(),
		'score_max'   => ejgf_get_score_max(),
		'judge_count' => count( ejgf_get_assigned_judges() ),
		'rows'        => $snapshot_rows,
	);

	ejgf_save_archive( $archive );
	ejgf_clear_scores( $form_id );

	$settings                      = ejgf_get_settings();
	$settings['force_reveal']      = false;
	$settings['entries_closed_at'] = 0;
	update_option( EJGF_OPTION, $settings );

	/**
	 * Fires after a contest has been reset for reuse: the snapshot is saved,
	 * scores are cleared, and judges are left assigned.
	 *
	 * @param int    $form_id    The form that was reset.
	 * @param string $archive_id The new snapshot's ID.
	 */
	do_action( 'ejgf_contest_reset', $form_id, $archive['id'] );

	return $archive['id'];
}

/* -------------------------------------------------------------------------
 * Activation / uninstall / dependency
 *
 * Kept as simple global callbacks: register_activation_hook() and
 * register_uninstall_hook() are finicky with object methods, so the destructive
 * paths stay functional and obvious.
 * ---------------------------------------------------------------------- */

function ejgf_activate() {
	$role = get_role( 'administrator' );
	if ( $role && ! $role->has_cap( EJGF_JUDGE_CAP ) ) {
		$role->add_cap( EJGF_JUDGE_CAP );
	}
}

function ejgf_uninstall() {
	$role = get_role( 'administrator' );
	if ( $role ) {
		$role->remove_cap( EJGF_JUDGE_CAP );
	}
	$judges = get_users(
		array(
			'capability' => EJGF_JUDGE_CAP,
			'fields'     => array( 'ID' ),
		)
	);
	foreach ( $judges as $judge ) {
		$user = new WP_User( $judge->ID );
		$user->remove_cap( EJGF_JUDGE_CAP );
	}

	delete_option( EJGF_OPTION );
}

/**
 * Bail gracefully if Gravity Forms isn't active.
 */
function ejgf_check_dependency() {
	if ( ! class_exists( 'GFAPI' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Entry Judging for Gravity Forms requires Gravity Forms to be active.', 'entry-judging-for-gravity-forms' );
			echo '</p></div>';
		} );
	}
}
