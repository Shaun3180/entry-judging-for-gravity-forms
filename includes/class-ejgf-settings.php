<?php
/**
 * EJGF_Settings
 *
 * The Settings screen: the form picker, score scale, "scores counted" option,
 * and the judge-visible field selector (with live AJAX loading). Data getters
 * for these values live in includes/functions.php as the public API; this class
 * owns the screen and its save/AJAX handlers.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Settings {

	public function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_save_settings' ) );
		add_action( 'wp_ajax_ejgf_form_fields', array( $this, 'ajax_form_fields' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_fields_script' ) );
	}

	// ── Save handler ──────────────────────────────────────────────────────────

	public function maybe_save_settings(): void {
		if ( ! isset( $_POST['ejgf_save_settings'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any processing.
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'ejgf_settings', 'ejgf_settings_nonce' );

		$prev    = ejgf_get_settings();
		$form_id = isset( $_POST['ejgf_form_id'] ) ? absint( wp_unslash( $_POST['ejgf_form_id'] ) ) : 0;

		$min = isset( $_POST['ejgf_score_min'] ) ? absint( wp_unslash( $_POST['ejgf_score_min'] ) ) : 1;
		$max = isset( $_POST['ejgf_score_max'] ) ? absint( wp_unslash( $_POST['ejgf_score_max'] ) ) : 10;
		$min = max( 0, min( $min, 1000 ) );
		$max = max( $min + 1, min( $max, 1000 ) ); // max must exceed min

		// Validate the posted field whitelist against the selected form's real field
		// IDs. This keeps the save correct whether the checkboxes were rendered for
		// this form (live JS update) or still belong to a previously selected form
		// (no-JS form switch) — any stale IDs are simply dropped.
		$raw    = ( isset( $_POST['ejgf_visible_fields'] ) && is_array( $_POST['ejgf_visible_fields'] ) ) ? array_map( 'absint', wp_unslash( $_POST['ejgf_visible_fields'] ) ) : array();
		$posted = array_map( 'strval', $raw );

		$valid_ids = array();
		if ( $form_id && class_exists( 'GFAPI' ) ) {
			$form = GFAPI::get_form( $form_id );
			if ( $form && ! empty( $form['fields'] ) ) {
				foreach ( $form['fields'] as $field ) {
					if ( ! empty( $field->displayOnly ) ) {
						continue;
					}
					$valid_ids[] = (string) $field->id;
				}
			}
		}
		$visible = array_values( array_intersect( $posted, $valid_ids ) );

		$include_unassigned = ! empty( $_POST['ejgf_include_unassigned'] );

		// Preserve the manual reveal override and the closed-entries cutoff across
		// normal saves, but reset both when the form changes (a new contest
		// starts open and locked).
		$force_reveal      = ! empty( $prev['force_reveal'] );
		$entries_closed_at = (int) $prev['entries_closed_at'];
		if ( $form_id !== (int) $prev['form_id'] ) {
			$force_reveal      = false;
			$entries_closed_at = 0;
		}

		update_option(
			EJGF_OPTION,
			array(
				'form_id'            => $form_id,
				'score_min'          => $min,
				'score_max'          => $max,
				'visible_fields'     => $visible,
				'force_reveal'       => $force_reveal,
				'include_unassigned' => $include_unassigned,
				'entries_closed_at'  => $entries_closed_at,
			)
		);

		/**
		 * Fires after the judging settings are saved. Add-ons can persist their own
		 * per-form settings here (the nonce has already been verified).
		 *
		 * @param int $form_id The saved form ID.
		 */
		do_action( 'ejgf_settings_saved', $form_id );

		$args = array( 'page' => EJGF_MENU_SLUG . '-settings', 'settings_saved' => '1' );
		// Only warn about a reset when a no-JS form switch left nothing valid.
		if ( $form_id !== (int) $prev['form_id'] && empty( $visible ) ) {
			$args['form_changed'] = '1';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	// ── Settings page ─────────────────────────────────────────────────────────

	/** Open a titled settings card (a white bordered panel). */
	private function card_open( $title ): void {
		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:2px 20px 16px;margin:0 0 18px;max-width:840px;">';
		if ( '' !== $title ) {
			echo '<h2 style="font-size:14px;margin:14px 0 12px;padding-bottom:10px;border-bottom:1px solid #f0f0f1;">' . esc_html( $title ) . '</h2>';
		}
	}

	private function card_close(): void {
		echo '</div>';
	}

	/**
	 * Enqueue the live field-loading script on the Settings page only.
	 *
	 * The behavior itself lives in assets/js/settings-fields.js; the nonce and
	 * translated strings are passed in via wp_localize_script() instead of an
	 * inline <script> block.
	 */
	public function enqueue_fields_script(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check to decide whether to enqueue this page's script; no data is processed.
		if ( EJGF_MENU_SLUG . '-settings' !== $page ) {
			return;
		}

		wp_enqueue_script(
			'ejgf-settings-fields',
			EJGF_PLUGIN_URL . 'assets/js/settings-fields.js',
			array(),
			EJGF_VERSION,
			true
		);

		wp_localize_script(
			'ejgf-settings-fields',
			'EJGF_SettingsFields',
			array(
				'nonce'       => wp_create_nonce( 'ejgf_settings_fields' ),
				'loadingText' => esc_html__( 'Loading fields…', 'entry-judging-for-gravity-forms' ),
				'errorText'   => esc_html__( 'Could not load fields.', 'entry-judging-for-gravity-forms' ),
			)
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Judging Settings', 'entry-judging-for-gravity-forms' ) . '</h1>';

		if ( ! class_exists( 'GFAPI' ) ) {
			echo '<div class="notice notice-error"><p>' .
				esc_html__( 'Gravity Forms must be active to configure judging.', 'entry-judging-for-gravity-forms' ) .
				'</p></div></div>';
			return;
		}

		if ( isset( $_GET['settings_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag used only to display an admin notice; no data is processed.
			echo '<div class="notice notice-success is-dismissible"><p>' .
				esc_html__( 'Settings saved.', 'entry-judging-for-gravity-forms' ) . '</p></div>';
		}
		if ( isset( $_GET['form_changed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag used only to display an admin notice; no data is processed.
			echo '<div class="notice notice-warning is-dismissible"><p>' .
				esc_html__( 'Form changed. Judge-visible fields were reset to the default (all fields except Name and Email). Review and save the selection below.', 'entry-judging-for-gravity-forms' ) .
				'</p></div>';
		}

		$settings   = ejgf_get_settings();
		$forms      = GFAPI::get_forms( true ); // active forms only
		$current_id = (int) $settings['form_id'];

		echo '<form method="post">';
		wp_nonce_field( 'ejgf_settings', 'ejgf_settings_nonce' );
		$this->card_open( __( 'Form & scoring', 'entry-judging-for-gravity-forms' ) );
		echo '<table class="form-table" role="presentation"><tbody>';

		// Form picker.
		echo '<tr><th scope="row"><label for="ejgf_form_id">' . esc_html__( 'Form to judge', 'entry-judging-for-gravity-forms' ) . '</label></th><td>';
		if ( empty( $forms ) ) {
			echo '<p>' . esc_html__( 'No active Gravity Forms forms found. Create a form first.', 'entry-judging-for-gravity-forms' ) . '</p>';
		} else {
			echo '<select name="ejgf_form_id" id="ejgf_form_id">';
			echo '<option value="0">' . esc_html__( '— Select a form —', 'entry-judging-for-gravity-forms' ) . '</option>';
			foreach ( $forms as $f ) {
				printf(
					'<option value="%1$d" %2$s>%3$s</option>',
					(int) $f['id'],
					selected( $current_id, (int) $f['id'], false ),
					esc_html( $f['title'] )
				);
			}
			echo '</select>';
			echo '<p class="description">' . esc_html__( 'One form is judged at a time. Changing this reloads the field list below; save to apply.', 'entry-judging-for-gravity-forms' ) . '</p>';
		}
		echo '</td></tr>';

		// Score scale.
		echo '<tr><th scope="row">' . esc_html__( 'Score scale', 'entry-judging-for-gravity-forms' ) . '</th><td>';
		echo '<label>' . esc_html__( 'Min', 'entry-judging-for-gravity-forms' ) . ' <input type="number" name="ejgf_score_min" value="' . esc_attr( $settings['score_min'] ) . '" style="width:80px;" /></label> ';
		echo '&nbsp;<label>' . esc_html__( 'Max', 'entry-judging-for-gravity-forms' ) . ' <input type="number" name="ejgf_score_max" value="' . esc_attr( $settings['score_max'] ) . '" style="width:80px;" /></label>';
		echo '<p class="description">' . esc_html__( 'The numeric range each judge can assign per entry (e.g. 1 to 10). Max must be greater than Min.', 'entry-judging-for-gravity-forms' ) . '</p>';
		echo '</td></tr>';

		// Whose scores count toward results.
		echo '<tr><th scope="row">' . esc_html__( 'Scores counted', 'entry-judging-for-gravity-forms' ) . '</th><td>';
		echo '<label><input type="checkbox" name="ejgf_include_unassigned" value="1" ' . checked( ! empty( $settings['include_unassigned'] ), true, false ) . ' /> ' .
			esc_html__( 'Also count scores from unassigned users and administrators', 'entry-judging-for-gravity-forms' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'By default only currently-assigned judges\' scores count toward averages, rankings and export. Enable this to also include scores left by people who are no longer assigned or by admins trying out the judging screen.', 'entry-judging-for-gravity-forms' ) . '</p>';
		echo '</td></tr>';

		// Field selection. The list loads live (via AJAX) when the form changes;
		// this is the initial server-rendered state for the saved form.
		$empty_msg = esc_html__( 'Choose a form above to pick which of its fields judges can see.', 'entry-judging-for-gravity-forms' );
		echo '<tr><th scope="row">' . esc_html__( 'Fields shown to judges', 'entry-judging-for-gravity-forms' ) . '</th><td>';
		echo '<div id="ejgf-fields-wrap" data-empty="' . esc_attr( $empty_msg ) . '">';
		if ( $current_id ) {
			$form = GFAPI::get_form( $current_id );
			if ( empty( $form ) ) {
				echo '<p>' . esc_html__( 'The selected form could not be loaded.', 'entry-judging-for-gravity-forms' ) . '</p>';
			} else {
				echo ejgf_field_checkboxes_html( $form, ejgf_visible_field_ids( $form ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped internally.
			}
		} else {
			echo '<p class="description">' . $empty_msg . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped above.
		}
		echo '</div>';
		echo '</td></tr>';

		echo '</tbody></table>';
		$this->card_close();

		/**
		 * Fires inside the settings form, before the save button. Add-ons can render
		 * extra per-form sections here for the selected form.
		 *
		 * @param int $current_id The selected form ID.
		 */
		do_action( 'ejgf_settings_form', $current_id );

		echo '<p><button type="submit" name="ejgf_save_settings" value="1" class="button button-primary">' .
			esc_html__( 'Save settings', 'entry-judging-for-gravity-forms' ) . '</button></p>';
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Register and enqueue the Settings screen's live field-loader script.
	 *
	 * Hooked only for this screen's load-{hook} action (see
	 * EJGF_Admin::admin_menu()), so it never loads on other admin pages.
	 * The script itself is a plain static asset; the nonce and translated
	 * strings it needs are passed in via wp_localize_script().
	 */
	public function enqueue_assets(): void {
		wp_enqueue_script(
			'ejgf-settings',
			plugins_url( 'assets/js/settings.js', EJGF_PLUGIN_FILE ),
			array(),
			EJGF_VERSION,
			true
		);
		wp_localize_script(
			'ejgf-settings',
			'EJGFSettingsData',
			array(
				'nonce' => wp_create_nonce( 'ejgf_settings_fields' ),
				'i18n'  => array(
					'loading' => esc_html__( 'Loading fields…', 'entry-judging-for-gravity-forms' ),
					'error'   => esc_html__( 'Could not load fields.', 'entry-judging-for-gravity-forms' ),
				),
			)
		);
	}

	// ── AJAX ──────────────────────────────────────────────────────────────────

	/**
	 * AJAX: return the field-checkbox markup for a chosen form.
	 */
	public function ajax_form_fields(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'ejgf_settings_fields', 'nonce' );

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		if ( ! $form_id || ! class_exists( 'GFAPI' ) ) {
			wp_send_json_success( array( 'html' => '' ) );
		}

		$form = GFAPI::get_form( $form_id );
		if ( empty( $form ) ) {
			wp_send_json_success( array( 'html' => '<p>' . esc_html__( 'The selected form could not be loaded.', 'entry-judging-for-gravity-forms' ) . '</p>' ) );
		}

		// Re-selecting the saved form restores its stored selection; any other form
		// defaults to all non-identifying fields.
		$checked = ( $form_id === ejgf_get_form_id() )
			? ejgf_visible_field_ids( $form )
			: ejgf_default_visible_for_form( $form );

		wp_send_json_success( array( 'html' => ejgf_field_checkboxes_html( $form, $checked ) ) );
	}
}
