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
		$raw      = isset( $_POST['ejgf_score'] ) ? sanitize_text_field( wp_unslash( $_POST['ejgf_score'] ) ) : '';

		// The entry must exist and belong to the form currently being judged, so a
		// judge cannot attach score meta to arbitrary entries of other forms.
		$entry = ( $entry_id && class_exists( 'GFAPI' ) ) ? GFAPI::get_entry( $entry_id ) : null;
		if ( $entry_id && ! is_wp_error( $entry ) && $entry && (int) rgar( $entry, 'form_id' ) === $form_id ) {
			if ( '' === $raw ) {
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
		if ( '' === $raw ) {
			gform_delete_meta( $entry_id, $meta_key );
			wp_send_json_success( array( 'cleared' => true ) );
		}

		$score = max( ejgf_get_score_min(), min( ejgf_get_score_max(), (int) $raw ) );
		gform_update_meta( $entry_id, $meta_key, $score, $form_id );
		wp_send_json_success( array( 'value' => $score ) );
	}

	/**
	 * Print the autosave script on the Judging page (also used by add-ons via the
	 * ejgf_autosave_config filter so they can reuse the same nonce/strings).
	 */
	public function print_autosave_script(): void {
		?>
		<script>
		( function () {
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce   = <?php echo wp_json_encode( wp_create_nonce( 'ejgf_autosave' ) ); ?>;
			var t = {
				saving: <?php echo wp_json_encode( esc_html__( 'Saving…', 'entry-judging-for-gravity-forms' ) ); ?>,
				saved:  <?php echo wp_json_encode( esc_html__( 'Saved', 'entry-judging-for-gravity-forms' ) ); ?>,
				error:  <?php echo wp_json_encode( esc_html__( 'Not saved — check connection', 'entry-judging-for-gravity-forms' ) ); ?>
			};
			function setStatus( el, msg, color ) {
				if ( el ) { el.textContent = msg; el.style.color = color; }
			}
			document.querySelectorAll( 'input[name="ejgf_score"]' ).forEach( function ( inp ) {
				var form    = inp.closest( 'form' );
				if ( ! form ) { return; }
				var hidden  = form.querySelector( 'input[name="ejgf_entry_id"]' );
				var status  = form.querySelector( '.ejgf-autosave-status' );
				var stat0   = form.querySelector( '.ejgf-scored-static' );
				if ( ! hidden ) { return; }
				inp.addEventListener( 'change', function () {
					if ( stat0 ) { stat0.style.display = 'none'; }
					setStatus( status, t.saving, '#646970' );
					var body = new URLSearchParams();
					body.append( 'action', 'ejgf_autosave_score' );
					body.append( 'nonce', nonce );
					body.append( 'entry_id', hidden.value );
					body.append( 'score', inp.value );
					fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
						.then( function ( r ) { return r.json(); } )
						.then( function ( res ) { setStatus( status, res && res.success ? ( '✓ ' + t.saved ) : t.error, res && res.success ? '#00a32a' : '#b32d2e' ); } )
						.catch( function () { setStatus( status, t.error, '#b32d2e' ); } );
				} );
			} );
		} )();
		</script>
		<?php
	}

	// ── Entry card ──────────────────────────────────────────────────────────────

	/**
	 * Render a single entry: blind view + score input.
	 */
	public function render_entry( $form, $entry, $current_score ): void {
		$visible = array_map( 'strval', ejgf_visible_field_ids( $form ) );
		$min     = ejgf_get_score_min();
		$max     = ejgf_get_score_max();
		?>
		<div class="ejgf-card" style="border:1px solid #c3c4c7;border-radius:6px;padding:16px 20px;margin:0 0 18px;background:#fff;max-width:780px;">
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
				$display = $field->get_value_entry_detail( $value, '', false, 'html' );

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
			<form method="post" style="margin-top:14px;border-top:1px solid #f0f0f1;padding-top:14px;display:flex;align-items:center;gap:10px;">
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
					value="<?php echo esc_attr( $current_score ); ?>"
					style="width:80px;"
				/>

				<button type="submit" name="ejgf_save" value="1" class="button button-primary">
					<?php esc_html_e( 'Save score', 'entry-judging-for-gravity-forms' ); ?>
				</button>

				<span class="ejgf-autosave-status" style="font-size:12px;color:#646970;"></span>

				<?php if ( '' !== $current_score ) : ?>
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

		echo '<p style="color:#646970;">' .
			/* translators: %s: form title. */
			esc_html( sprintf( __( 'Scoring: %s. Submitter and nominee identities are hidden.', 'entry-judging-for-gravity-forms' ), $form['title'] ) ) .
			'</p>';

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

		if ( empty( $entries ) ) {
			echo '<p>' . esc_html__( 'No entries to score yet.', 'entry-judging-for-gravity-forms' ) . '</p></div>';
			return;
		}

		$user_id  = get_current_user_id();
		$meta_key = EJGF_META_PREFIX . $user_id;

		foreach ( $entries as $entry ) {
			$stored        = gform_get_meta( $entry['id'], $meta_key );
			$current_score = ( false === $stored || null === $stored ) ? '' : (string) $stored;
			$this->render_entry( $form, $entry, $current_score );
		}

		$this->print_autosave_script();

		echo '</div>';
	}
}
