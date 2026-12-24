<?php
/**
 * EJGF_Judging
 *
 * The Judging screen judges actually score on: the blind per-entry cards, the
 * single-score input, the Post/Redirect/Get save handler, and the AJAX autosave
 * that persists a score the moment it changes.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Judging {

	public function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
		add_action( 'admin_init', array( $this, 'maybe_toggle_close_entries' ) );
		add_action( 'wp_ajax_ejgf_autosave_score', array( $this, 'ajax_autosave_score' ) );
	}

	// ── Score save (Post/Redirect/Get so a refresh won't resubmit) ──────────────

	public function maybe_save(): void {
		if ( ! isset( $_POST['ejgf_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any processing.
			return;
		}
		if ( ! ejgf_current_user_can_judge() ) {
			return;
		}
		check_admin_referer( 'ejgf_score', 'ejgf_nonce' );

		$form_id  = ejgf_get_form_id();
		$entry_id = isset( $_POST['ejgf_entry_id'] ) ? absint( wp_unslash( $_POST['ejgf_entry_id'] ) ) : 0;
		$user_id  = get_current_user_id();
		$meta_key = EJGF_META_PREFIX . $user_id;
		$abstain  = ! empty( $_POST['ejgf_abstain'] );
		$raw      = isset( $_POST['ejgf_score'] ) ? sanitize_text_field( wp_unslash( $_POST['ejgf_score'] ) ) : '';

		// The entry must exist and belong to the form currently being judged, so a
		// judge cannot attach score meta to arbitrary entries of other forms.
		$entry = ( $entry_id && class_exists( 'GFAPI' ) ) ? GFAPI::get_entry( $entry_id ) : null;
		if ( $entry_id && ! is_wp_error( $entry ) && $entry && (int) rgar( $entry, 'form_id' ) === $form_id ) {
			if ( $abstain ) {
				// Recusal (conflict of interest): complete for this judge, but
				// excluded from the entry's average — see ejgf_get_entry_scores().
				// Takes priority over whatever the score field happened to hold.
				gform_update_meta( $entry_id, $meta_key, EJGF_ABSTAIN_VALUE, $form_id );
			} elseif ( '' === $raw ) {
				gform_delete_meta( $entry_id, $meta_key ); // blank = unscored
			} else {
				$score = (int) $raw;
				$score = max( ejgf_get_score_min(), min( ejgf_get_score_max(), $score ) );
				gform_update_meta( $entry_id, $meta_key, $score, $form_id );
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => EJGF_MENU_SLUG, 'saved' => '1' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	// ── Close entries for judging ────────────────────────────────────────────────

	/**
	 * Freeze (or reopen) the entry pool judges score against.
	 *
	 * Closing snapshots "now" as a cutoff in the entries_closed_at setting.
	 * ejgf_get_all_entries() then excludes anything submitted after it, which
	 * keeps the judged set — and therefore completion counts and Results —
	 * stable once a panel starts finishing up.
	 */
	public function maybe_toggle_close_entries(): void {
		if ( ! isset( $_POST['ejgf_toggle_close_entries'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any processing.
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'ejgf_close_entries', 'ejgf_close_entries_nonce' );

		$closing                       = ( '1' === sanitize_text_field( wp_unslash( $_POST['ejgf_toggle_close_entries'] ) ) );
		$settings                      = ejgf_get_settings();
		$settings['entries_closed_at'] = $closing ? time() : 0;
		update_option( EJGF_OPTION, $settings );

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => EJGF_MENU_SLUG, 'entries_closed' => $closing ? '1' : '0' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	// ── AJAX autosave ───────────────────────────────────────────────────────────

	/**
	 * AJAX: autosave a single score (so nothing is lost without clicking Save).
	 */
	public function ajax_autosave_score(): void {
		if ( ! ejgf_current_user_can_judge() ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'ejgf_autosave', 'nonce' );

		$entry_id = isset( $_POST['entry_id'] ) ? absint( wp_unslash( $_POST['entry_id'] ) ) : 0;
		$abstain  = isset( $_POST['abstain'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['abstain'] ) );
		$raw      = isset( $_POST['score'] ) ? sanitize_text_field( wp_unslash( $_POST['score'] ) ) : '';
		if ( ! $entry_id || ! class_exists( 'GFAPI' ) ) {
			wp_send_json_error( array( 'message' => 'invalid' ) );
		}

		// The entry must belong to the form currently being judged.
		$form_id = ejgf_get_form_id();
		$entry   = GFAPI::get_entry( $entry_id );
		if ( is_wp_error( $entry ) || (int) rgar( $entry, 'form_id' ) !== $form_id ) {
			wp_send_json_error( array( 'message' => 'mismatch' ) );
		}

		$meta_key = EJGF_META_PREFIX . get_current_user_id();

		if ( $abstain ) {
			// Recusal (conflict of interest): complete for this judge, but
			// excluded from the entry's average — see ejgf_get_entry_scores().
			gform_update_meta( $entry_id, $meta_key, EJGF_ABSTAIN_VALUE, $form_id );
			wp_send_json_success( array( 'abstained' => true ) );
		}

		if ( '' === $raw ) {
			gform_delete_meta( $entry_id, $meta_key );
			wp_send_json_success( array( 'cleared' => true ) );
		}

		$score = max( ejgf_get_score_min(), min( ejgf_get_score_max(), (int) $raw ) );
		gform_update_meta( $entry_id, $meta_key, $score, $form_id );
		wp_send_json_success( array( 'value' => $score ) );
	}

	// ── Entry card ──────────────────────────────────────────────────────────────

	/**
	 * Render a single entry: blind view + score input.
	 */
	public function render_entry( $form, $entry, $current_score ): void {
		$visible      = array_map( 'strval', ejgf_visible_field_ids( $form ) );
		$min          = ejgf_get_score_min();
		$max          = ejgf_get_score_max();
		$is_abstained = ( EJGF_ABSTAIN_VALUE === $current_score );
		$is_scored    = ( '' !== $current_score ); // scored or recused both count as "done" for this judge
		$card_class   = 'ejgf-card ' . ( $is_scored ? 'ejgf-card--scored' : 'ejgf-card--unscored' );
		$card_style   = 'border:1px solid #c3c4c7;border-radius:6px;padding:16px 20px;margin:0 0 18px;background:#fff;max-width:780px;';
		if ( $is_abstained ) {
			$card_class .= ' ejgf-card--abstained';
			$card_style .= 'border-left:4px solid #dba617;';
		}
		?>
		<div class="<?php echo esc_attr( $card_class ); ?>" data-ejgf-entry-id="<?php echo esc_attr( $entry['id'] ); ?>" style="<?php echo esc_attr( $card_style ); ?>">
			<div style="color:#646970;font-size:12px;margin-bottom:10px;">
				<?php /* translators: %d: entry ID. */ echo esc_html( sprintf( __( 'Entry #%d', 'entry-judging-for-gravity-forms' ), $entry['id'] ) ); ?>
			</div>

			<?php
			foreach ( $form['fields'] as $field ) {
				if ( ! empty( $field->displayOnly ) ) {
					continue; // section breaks, HTML blocks, page breaks
				}
				if ( ! in_array( (string) $field->id, $visible, true ) ) {
					continue; // not in the judge-visible whitelist
				}

				$value   = GFFormsModel::get_lead_field_value( $entry, $field );
				$display = ejgf_display_field_value( $field, $value, (int) $entry['id'] );

				if ( '' === $display || null === $display ) {
					$display = '<em style="color:#a7aaad;">' . esc_html__( '(blank)', 'entry-judging-for-gravity-forms' ) . '</em>';
				}
				?>
				<div style="margin-bottom:12px;">
					<div style="font-weight:600;margin-bottom:2px;"><?php echo esc_html( $field->label ); ?></div>
					<div><?php echo wp_kses_post( $display ); ?></div>
				</div>
				<?php
			}
			?>

			<?php if ( apply_filters( 'ejgf_use_default_score_ui', true, $form, $entry ) ) : ?>
			<form method="post" style="margin-top:14px;border-top:1px solid #f0f0f1;padding-top:14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
				<?php wp_nonce_field( 'ejgf_score', 'ejgf_nonce' ); ?>
				<input type="hidden" name="ejgf_entry_id" value="<?php echo esc_attr( $entry['id'] ); ?>" />

				<label for="ejgf_score_<?php echo esc_attr( $entry['id'] ); ?>" style="font-weight:600;">
					<?php /* translators: 1: minimum score, 2: maximum score. */ echo esc_html( sprintf( __( 'Score (%1$d&ndash;%2$d):', 'entry-judging-for-gravity-forms' ), $min, $max ) ); ?>
				</label>

				<input
					type="number"
					id="ejgf_score_<?php echo esc_attr( $entry['id'] ); ?>"
					name="ejgf_score"
					min="<?php echo esc_attr( $min ); ?>"
					max="<?php echo esc_attr( $max ); ?>"
					step="1"
					value="<?php echo esc_attr( $is_abstained ? '' : $current_score ); ?>"
					style="width:80px;"
					<?php disabled( $is_abstained ); ?>
				/>

				<label style="display:flex;align-items:center;gap:6px;font-weight:600;white-space:nowrap;color:#8c4b00;">
					<input type="checkbox" name="ejgf_abstain" value="1" <?php checked( $is_abstained ); ?> />
					<?php esc_html_e( 'Abstain (conflict of interest)', 'entry-judging-for-gravity-forms' ); ?>
				</label>

				<button type="submit" name="ejgf_save" value="1" class="button button-primary">
					<?php esc_html_e( 'Save score', 'entry-judging-for-gravity-forms' ); ?>
				</button>

				<span class="ejgf-autosave-status" style="font-size:12px;color:#646970;"></span>

				<?php if ( $is_abstained ) : ?>
					<span class="ejgf-scored-static" style="color:#8c4b00;font-size:12px;">&#8863; <?php esc_html_e( 'Recused', 'entry-judging-for-gravity-forms' ); ?></span>
				<?php elseif ( '' !== $current_score ) : ?>
					<span class="ejgf-scored-static" style="color:#00a32a;font-size:12px;">&#10003; <?php esc_html_e( 'scored', 'entry-judging-for-gravity-forms' ); ?></span>
				<?php endif; ?>
			</form>
			<?php else : ?>
				<?php
				/**
				 * Render an alternative per-entry scoring UI in place of the default
				 * single-score input — used by the Pro rubric builder.
				 *
				 * @param array  $form          Gravity Forms form object.
				 * @param array  $entry         Gravity Forms entry.
				 * @param string $current_score The judge's current stored score.
				 */
				do_action( 'ejgf_score_ui', $form, $entry, $current_score );
				?>
			<?php endif; ?>

			<?php
			/**
			 * Fires inside an entry card, after the score form.
			 *
			 * Add-ons can render extra per-entry controls here (for example,
			 * qualitative feedback). It runs for any user who can judge.
			 *
			 * @param array $form  Gravity Forms form object.
			 * @param array $entry Gravity Forms entry.
			 */
			do_action( 'ejgf_entry_card_footer', $form, $entry );
			?>
		</div>
		<?php
	}

	// ── Judging page ──────────────────────────────────────────────────────────

	/**
	 * Admin-only status + control for freezing the entry pool. Shown above the
	 * entry cards so it's visible in the same place judges are scoring.
	 *
	 * @param int $form_id Active form ID.
	 */
	private function render_close_entries_control( $form_id ): void {
		$closed_at = ejgf_entries_closed_at();

		echo '<div class="notice notice-info inline" style="margin:0 0 14px;max-width:780px;"><p>';

		if ( $closed_at ) {
			$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $closed_at );
			echo esc_html(
				sprintf(
					/* translators: %s: date/time entries were closed. */
					__( 'Entries closed as of %s. The judged set is frozen, so new submissions won\'t reopen a finished round.', 'entry-judging-for-gravity-forms' ),
					$when
				)
			);

			$late = ejgf_late_entry_count( $form_id );
			if ( $late > 0 ) {
				echo ' ' . esc_html(
					sprintf(
						/* translators: %d: number of entries submitted after entries were closed. */
						_n( '%d entry has arrived since and is excluded from this round.', '%d entries have arrived since and are excluded from this round.', $late, 'entry-judging-for-gravity-forms' ),
						$late
					)
				);
			}

			echo '</p><form method="post" style="margin-top:8px;">';
			wp_nonce_field( 'ejgf_close_entries', 'ejgf_close_entries_nonce' );
			echo '<input type="hidden" name="ejgf_toggle_close_entries" value="0" />';
			echo '<button type="submit" class="button button-small">' . esc_html__( 'Reopen entries', 'entry-judging-for-gravity-forms' ) . '</button>';
			echo '</form>';
		} else {
			esc_html_e( 'Entries are open — new submissions are picked up automatically until you close them.', 'entry-judging-for-gravity-forms' );
			echo '</p><form method="post" style="margin-top:8px;">';
			wp_nonce_field( 'ejgf_close_entries', 'ejgf_close_entries_nonce' );
			echo '<input type="hidden" name="ejgf_toggle_close_entries" value="1" />';
			echo '<button type="submit" class="button button-small">' . esc_html__( 'Close entries for judging', 'entry-judging-for-gravity-forms' ) . '</button>';
			echo '</form>';
			echo '<p class="description" style="margin-top:6px;">' . esc_html__( 'Close entries once judging is under way to stop a late submission from silently re-locking Results.', 'entry-judging-for-gravity-forms' ) . '</p>';
		}

		echo '</div>';
	}

	public function render_page(): void {
		if ( ! ejgf_current_user_can_judge() ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Judging', 'entry-judging-for-gravity-forms' ) . '</h1>';

		/** Fires near the top of the Judging page; add-ons can render a form switcher. */
		do_action( 'ejgf_judging_top' );

		$form_id       = ejgf_get_form_id();
		$can_configure = current_user_can( 'manage_options' );

		if ( ! $form_id ) {
			if ( $can_configure ) {
				ejgf()->admin->render_getting_started();
			} else {
				echo '<div class="notice notice-warning"><p>';
				esc_html_e( 'Judging has not been set up yet. Please check back once an administrator selects a form.', 'entry-judging-for-gravity-forms' );
				echo '</p></div>';
			}
			echo '</div>';
			return;
		}

		$form = GFAPI::get_form( $form_id );
		if ( empty( $form ) ) {
			echo '<div class="notice notice-error"><p>' .
				/* translators: %d: Gravity Forms form ID. */
				esc_html( sprintf( __( 'Form #%d not found.', 'entry-judging-for-gravity-forms' ), $form_id ) ) .
				'</p></div></div>';
			return;
		}

		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag used only to display an admin notice; no data is processed.
			echo '<div class="notice notice-success is-dismissible"><p>' .
				esc_html__( 'Score saved.', 'entry-judging-for-gravity-forms' ) . '</p></div>';
		}
		if ( isset( $_GET['entries_closed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag used only to display an admin notice; no data is processed.
			$closed_flag = sanitize_text_field( wp_unslash( $_GET['entries_closed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag used only to display an admin notice; no data is processed.
			$msg         = ( '1' === $closed_flag )
				? __( 'Entries closed. New submissions will not be included in this judging round.', 'entry-judging-for-gravity-forms' )
				: __( 'Entries reopened. New submissions will be included again.', 'entry-judging-for-gravity-forms' );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}

		echo '<p style="color:#646970;">' .
			/* translators: %s: form title. */
			esc_html( sprintf( __( 'Scoring: %s. Submitter and nominee identities are hidden.', 'entry-judging-for-gravity-forms' ), $form['title'] ) ) .
			'</p>';

		if ( $can_configure ) {
			$this->render_close_entries_control( $form_id );
		}

		if ( $can_configure && empty( ejgf_get_assigned_judges() ) ) {
			$judges_url = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-judges' );
			echo '<div class="notice notice-warning inline" style="margin:0 0 14px;max-width:780px;"><p>' .
				wp_kses_post(
					sprintf(
						/* translators: %s: Judges page URL */
						__( 'No judges are assigned yet. <a href="%s">Assign judges</a> so results can unlock once they finish.', 'entry-judging-for-gravity-forms' ),
						esc_url( $judges_url )
					)
				) . '</p></div>';
		}

		$entries = ejgf_get_all_entries( $form_id );

		// Each judge sees their own stable, pseudo-random order (mitigates order
		// bias); a no-op when the 'randomize_order' setting is off. Display
		// order only — scores are always keyed by entry ID.
		$entries = ejgf_order_entries_for_judge( $entries );

		if ( empty( $entries ) ) {
			echo '<p>' . esc_html__( 'No entries to score yet.', 'entry-judging-for-gravity-forms' ) . '</p></div>';
			return;
		}

		$user_id  = get_current_user_id();
		$meta_key = EJGF_META_PREFIX . $user_id;

		// Look up each entry's current score once, so the progress count above
		// the list and the card render below it agree and don't double-query.
		$current_scores = array();
		foreach ( $entries as $entry ) {
			$stored                         = gform_get_meta( $entry['id'], $meta_key );
			$current_scores[ $entry['id'] ] = ( false === $stored || null === $stored ) ? '' : (string) $stored;
		}
		$scored_count = count(
			array_filter(
				$current_scores,
				static function ( $score ) {
					return '' !== $score;
				}
			)
		);

		echo ejgf_judging_progress_html( $scored_count, count( $entries ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built entirely from esc_html()/esc_attr() internally.

		foreach ( $entries as $entry ) {
			$this->render_entry( $form, $entry, $current_scores[ $entry['id'] ] );
		}

		// The 'ejgf-judging' handle is enqueued (statically — no src changes) by
		// EJGF_Admin::enqueue_assets() on admin_enqueue_scripts, which fires before
		// this page callback runs. Attaching data via wp_localize_script() here,
		// once we know the entry count, works the same as doing it up front — the
		// data is only actually needed later, when the script prints in the footer.
		if ( wp_script_is( 'ejgf-judging', 'registered' ) ) {
			wp_localize_script(
				'ejgf-judging',
				'ejgfJudging',
				array(
					'total'   => count( $entries ),
					'nonce'   => wp_create_nonce( 'ejgf_autosave' ),
					'strings' => array(
						'saving'  => __( 'Saving…', 'entry-judging-for-gravity-forms' ),
						'saved'   => __( 'Saved', 'entry-judging-for-gravity-forms' ),
						'error'   => __( 'Not saved — check connection', 'entry-judging-for-gravity-forms' ),
						'of'      => __( 'of', 'entry-judging-for-gravity-forms' ),
						'scored'  => __( 'scored', 'entry-judging-for-gravity-forms' ),
						'allDone' => __( 'All entries scored', 'entry-judging-for-gravity-forms' ),
					),
				)
			);
		}

		echo '</div>';
	}
}
