<?php
/**
 * Plugin Name: Entry Judging for Gravity Forms
 * Description: Blind, anonymous judging of Gravity Forms entries. Designated judges score submissions with identifying fields hidden, and each judge's score is stored independently.
 * Version:     1.0.0
 * Author:      Add-A-Site Apps
 * Author URI:  https://addasitebuilders.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: entry-judging-for-gravity-forms
 * Requires at least: 5.9
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Config
 * ---------------------------------------------------------------------- */
define( 'EJGF_META_PREFIX', '_ejgf_score_' );
define( 'EJGF_JUDGE_CAP', 'ejgf_judge' );    // capability that grants access to the scoring screen
define( 'EJGF_MENU_SLUG', 'entry-judging' );
define( 'EJGF_OPTION', 'ejgf_settings' );

// Translations are loaded automatically by WordPress.org for hosted plugins
// (since WP 4.6), so no manual textdomain loading is needed here.

/* -------------------------------------------------------------------------
 * Settings
 *
 * Stored as a single option array so we add fields later without new options.
 *   form_id        int      selected Gravity Forms form (0 = none chosen yet)
 *   score_min      int      bottom of the score scale
 *   score_max      int      top of the score scale
 *   visible_fields string[] field IDs judges may see (empty = auto default:
 *                           every input field except Name/Email types)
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
 * Effective list of field IDs (as strings) shown to judges for a given form.
 *
 * When the admin has saved an explicit whitelist we use it; otherwise we fall
 * back to a sensible default: every input field except Name and Email types,
 * which keeps blind review working out of the box.
 */
function ejgf_visible_field_ids( $form ) {
	$settings   = ejgf_get_settings();
	$configured = array_filter( array_map( 'strval', (array) $settings['visible_fields'] ), 'strlen' );

	if ( ! empty( $configured ) ) {
		$visible = array_values( $configured );
	} else {
		$blind_types = array( 'name', 'email' );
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

/* -------------------------------------------------------------------------
 * Activation / uninstall: manage the judge capability and stored settings.
 * ---------------------------------------------------------------------- */
register_activation_hook( __FILE__, 'ejgf_activate' );
function ejgf_activate() {
	$role = get_role( 'administrator' );
	if ( $role && ! $role->has_cap( EJGF_JUDGE_CAP ) ) {
		$role->add_cap( EJGF_JUDGE_CAP );
	}
}

register_uninstall_hook( __FILE__, 'ejgf_uninstall' );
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
 * Whether the current user may score entries.
 */
function ejgf_current_user_can_judge() {
	return current_user_can( EJGF_JUDGE_CAP ) || current_user_can( 'manage_options' );
}

/* -------------------------------------------------------------------------
 * Bail gracefully if Gravity Forms isn't active
 * ---------------------------------------------------------------------- */
add_action( 'admin_init', 'ejgf_check_dependency' );
function ejgf_check_dependency() {
	if ( ! class_exists( 'GFAPI' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Entry Judging for Gravity Forms requires Gravity Forms to be active.', 'entry-judging-for-gravity-forms' );
			echo '</p></div>';
		} );
	}
}

/* -------------------------------------------------------------------------
 * Admin menu
 * ---------------------------------------------------------------------- */
add_action( 'admin_menu', 'ejgf_admin_menu' );
function ejgf_admin_menu() {
	$hook_judging = add_menu_page(
		__( 'Judging', 'entry-judging-for-gravity-forms' ),
		__( 'Judging', 'entry-judging-for-gravity-forms' ),
		EJGF_JUDGE_CAP,              // judges + admins (admins hold this cap via their role)
		EJGF_MENU_SLUG,
		'ejgf_render_page',
		'dashicons-awards',
		30
	);

	$hook_judges = add_submenu_page(
		EJGF_MENU_SLUG,
		__( 'Judges', 'entry-judging-for-gravity-forms' ),
		__( 'Judges', 'entry-judging-for-gravity-forms' ),
		'manage_options',
		EJGF_MENU_SLUG . '-judges',
		'ejgf_render_judges_page'
	);

	$hook_results = add_submenu_page(
		EJGF_MENU_SLUG,
		__( 'Results', 'entry-judging-for-gravity-forms' ),
		__( 'Results', 'entry-judging-for-gravity-forms' ),
		'manage_options',
		EJGF_MENU_SLUG . '-results',
		'ejgf_render_results_page'
	);

	$hook_settings = add_submenu_page(
		EJGF_MENU_SLUG,
		__( 'Settings', 'entry-judging-for-gravity-forms' ),
		__( 'Settings', 'entry-judging-for-gravity-forms' ),
		'manage_options',
		EJGF_MENU_SLUG . '-settings',
		'ejgf_render_settings_page'
	);

	add_action( 'load-' . $hook_judging, 'ejgf_help_judging' );
	add_action( 'load-' . $hook_judges, 'ejgf_help_judges' );
	add_action( 'load-' . $hook_results, 'ejgf_help_results' );
	add_action( 'load-' . $hook_settings, 'ejgf_help_settings' );
}

/* -------------------------------------------------------------------------
 * Contextual Help tabs
 * ---------------------------------------------------------------------- */
function ejgf_help_add( $tab ) {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	$screen->add_help_tab( $tab );
	$screen->set_help_sidebar(
		'<p><strong>' . esc_html__( 'Entry Judging for Gravity Forms', 'entry-judging-for-gravity-forms' ) . '</strong></p>'
		. '<p>' . esc_html__( 'Blind, fair judging of Gravity Forms entries.', 'entry-judging-for-gravity-forms' ) . '</p>'
	);
}

function ejgf_help_judging() {
	ejgf_help_add(
		array(
			'id'      => 'ejgf_help_judging',
			'title'   => __( 'How judging works', 'entry-judging-for-gravity-forms' ),
			'content' =>
				'<p>' . esc_html__( 'This screen lists the entries for the selected form with identifying fields hidden. Each judge enters a score per entry, and scores save automatically.', 'entry-judging-for-gravity-forms' ) . '</p>'
				. '<ol>'
				. '<li>' . esc_html__( 'An administrator chooses the form, score scale, and judge-visible fields in Settings.', 'entry-judging-for-gravity-forms' ) . '</li>'
				. '<li>' . esc_html__( 'Administrators designate judges on the Judges screen.', 'entry-judging-for-gravity-forms' ) . '</li>'
				. '<li>' . esc_html__( 'Judges score every entry on this screen.', 'entry-judging-for-gravity-forms' ) . '</li>'
				. '<li>' . esc_html__( 'Results stay hidden until all judges finish, then rankings appear on the Results screen.', 'entry-judging-for-gravity-forms' ) . '</li>'
				. '</ol>',
		)
	);
}

function ejgf_help_judges() {
	ejgf_help_add(
		array(
			'id'      => 'ejgf_help_judges',
			'title'   => __( 'Assigning judges', 'entry-judging-for-gravity-forms' ),
			'content' =>
				'<p>' . esc_html__( 'Check any WordPress user to make them a judge. Judges get access to the Judging screen only — they do not need administrator access.', 'entry-judging-for-gravity-forms' ) . '</p>'
				. '<p>' . esc_html__( 'Administrators always have access and are not listed here. Create a WordPress user account for each judge first if they do not already have one.', 'entry-judging-for-gravity-forms' ) . '</p>',
		)
	);
}

function ejgf_help_results() {
	ejgf_help_add(
		array(
			'id'      => 'ejgf_help_results',
			'title'   => __( 'Results & the reveal lock', 'entry-judging-for-gravity-forms' ),
			'content' =>
				'<p>' . esc_html__( 'Entries are ranked by their average score. Results stay hidden until every assigned judge has scored every entry, which keeps judging fair.', 'entry-judging-for-gravity-forms' ) . '</p>'
				. '<p>' . esc_html__( 'If a judge cannot finish, use "Reveal results now" to override the lock. You can re-lock at any time.', 'entry-judging-for-gravity-forms' ) . '</p>',
		)
	);
}

function ejgf_help_settings() {
	ejgf_help_add(
		array(
			'id'      => 'ejgf_help_settings',
			'title'   => __( 'Settings', 'entry-judging-for-gravity-forms' ),
			'content' =>
				'<p>' . esc_html__( 'Choose the form to judge, set the score scale, and pick which fields judges can see. Name and Email fields are hidden by default to keep judging blind.', 'entry-judging-for-gravity-forms' ) . '</p>'
				. '<p>' . esc_html__( 'After changing the form, review the field selection below it and save.', 'entry-judging-for-gravity-forms' ) . '</p>',
		)
	);
}

/** Getting-started panel shown on the Judging screen before a form is chosen. */
function ejgf_render_getting_started() {
	$settings_url = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-settings' );
	$judges_url   = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-judges' );
	$results_url  = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-results' );

	echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:4px 24px 20px;margin:14px 0;max-width:720px;">';
	echo '<h2>' . esc_html__( 'Getting started', 'entry-judging-for-gravity-forms' ) . '</h2>';
	echo '<p>' . esc_html__( 'Set up blind, fair judging in four steps:', 'entry-judging-for-gravity-forms' ) . '</p>';
	echo '<ol style="line-height:1.9;max-width:620px;">';
	/* translators: %s: Settings page URL */
	echo '<li>' . wp_kses_post( sprintf( __( '<a href="%s">Choose the form to judge</a> and set the score scale.', 'entry-judging-for-gravity-forms' ), esc_url( $settings_url ) ) ) . '</li>';
	/* translators: %s: Settings page URL */
	echo '<li>' . wp_kses_post( sprintf( __( '<a href="%s">Pick which fields judges can see</a> — Name and Email are hidden by default.', 'entry-judging-for-gravity-forms' ), esc_url( $settings_url ) ) ) . '</li>';
	/* translators: %s: Judges page URL */
	echo '<li>' . wp_kses_post( sprintf( __( '<a href="%s">Assign your judges</a>.', 'entry-judging-for-gravity-forms' ), esc_url( $judges_url ) ) ) . '</li>';
	/* translators: %s: Results page URL */
	echo '<li>' . wp_kses_post( sprintf( __( 'Judges score entries on this screen; <a href="%s">results</a> unlock once everyone finishes.', 'entry-judging-for-gravity-forms' ), esc_url( $results_url ) ) ) . '</li>';
	echo '</ol>';
	echo '<p><a href="' . esc_url( $settings_url ) . '" class="button button-primary">' . esc_html__( 'Start in Settings', 'entry-judging-for-gravity-forms' ) . '</a></p>';
	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Settings page
 * ---------------------------------------------------------------------- */
add_action( 'admin_init', 'ejgf_maybe_save_settings' );
function ejgf_maybe_save_settings() {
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

	// Preserve the manual reveal override across normal saves, but re-lock when
	// the form changes (a new contest starts locked).
	$force_reveal = ! empty( $prev['force_reveal'] );
	if ( $form_id !== (int) $prev['form_id'] ) {
		$force_reveal = false;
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

/** Open a titled settings card (a white bordered panel). */
function ejgf_settings_card_open( $title ) {
	echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:2px 20px 16px;margin:0 0 18px;max-width:840px;">';
	if ( '' !== $title ) {
		echo '<h2 style="font-size:14px;margin:14px 0 12px;padding-bottom:10px;border-bottom:1px solid #f0f0f1;">' . esc_html( $title ) . '</h2>';
	}
}

function ejgf_settings_card_close() {
	echo '</div>';
}

function ejgf_render_settings_page() {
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
	ejgf_settings_card_open( __( 'Form & scoring', 'entry-judging-for-gravity-forms' ) );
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
	ejgf_settings_card_close();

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

	// Live field loading when the form picker changes.
	$loading_txt = esc_html__( 'Loading fields…', 'entry-judging-for-gravity-forms' );
	$error_txt   = esc_html__( 'Could not load fields.', 'entry-judging-for-gravity-forms' );
	?>
	<script>
	( function () {
		var sel  = document.getElementById( 'ejgf_form_id' );
		var wrap = document.getElementById( 'ejgf-fields-wrap' );
		if ( ! sel || ! wrap ) {
			return;
		}
		var nonce = <?php echo wp_json_encode( wp_create_nonce( 'ejgf_settings_fields' ) ); ?>;
		sel.addEventListener( 'change', function () {
			var fid = sel.value;
			if ( ! fid || '0' === fid ) {
				wrap.innerHTML = '<p class="description">' + wrap.getAttribute( 'data-empty' ) + '</p>';
				return;
			}
			wrap.innerHTML = '<p class="description"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span>' + <?php echo wp_json_encode( $loading_txt ); ?> + '</p>';
			var body = new URLSearchParams();
			body.append( 'action', 'ejgf_form_fields' );
			body.append( 'nonce', nonce );
			body.append( 'form_id', fid );
			fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					wrap.innerHTML = ( res && res.success ) ? res.data.html : '<p class="description">' + <?php echo wp_json_encode( $error_txt ); ?> + '</p>';
				} )
				.catch( function () {
					wrap.innerHTML = '<p class="description">' + <?php echo wp_json_encode( $error_txt ); ?> + '</p>';
				} );
		} );
	} )();
	</script>
	<?php
	echo '</div>';
}

/**
 * Field IDs (strings) that are checked by default for a form: every input field
 * except Name and Email types.
 */
function ejgf_default_visible_for_form( $form ) {
	$out = array();
	if ( empty( $form['fields'] ) ) {
		return $out;
	}
	foreach ( $form['fields'] as $field ) {
		if ( ! empty( $field->displayOnly ) ) {
			continue;
		}
		if ( in_array( $field->type, array( 'name', 'email' ), true ) ) {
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
		$shown      = true;
		$is_checked = in_array( (string) $field->id, $checked_ids, true );
		$is_id      = in_array( $field->type, array( 'name', 'email' ), true );
		/* translators: %d: Gravity Forms field ID. */
		$label      = '' !== trim( (string) $field->label ) ? $field->label : sprintf( __( 'Field %d', 'entry-judging-for-gravity-forms' ), $field->id );
		?>
		<label style="display:block;margin-bottom:6px;">
			<input type="checkbox" name="ejgf_visible_fields[]" value="<?php echo esc_attr( $field->id ); ?>" <?php checked( $is_checked ); ?> />
			<?php echo esc_html( $label ); ?>
			<span style="color:#646970;">(<?php echo esc_html( $field->type ); ?>)</span>
			<?php if ( $is_id ) : ?>
				<span style="color:#b32d2e;font-size:12px;">&mdash; <?php esc_html_e( 'identifying field; leave unchecked to keep judging blind', 'entry-judging-for-gravity-forms' ); ?></span>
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
 * AJAX: return the field-checkbox markup for a chosen form.
 */
add_action( 'wp_ajax_ejgf_form_fields', 'ejgf_ajax_form_fields' );
function ejgf_ajax_form_fields() {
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

/* -------------------------------------------------------------------------
 * Results (aggregation + ranked table) — admin only
 * ---------------------------------------------------------------------- */

/**
 * Collect every stored score for a form, keyed by entry ID.
 *
 * One query against the Gravity Forms entry-meta table picks up all judges'
 * scores regardless of who they are.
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

function ejgf_render_results_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Results', 'entry-judging-for-gravity-forms' ) . '</h1>';

	/** Fires near the top of the Results page; add-ons can render a form switcher. */
	do_action( 'ejgf_results_top' );

	if ( ! class_exists( 'GFAPI' ) ) {
		echo '<div class="notice notice-error"><p>' .
			esc_html__( 'Gravity Forms must be active to view results.', 'entry-judging-for-gravity-forms' ) .
			'</p></div></div>';
		return;
	}

	$form_id = ejgf_get_form_id();
	if ( ! $form_id ) {
		$settings_url = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-settings' );
		echo '<div class="notice notice-warning"><p>' .
			wp_kses_post(
				sprintf(
					/* translators: %s: settings page URL */
					__( 'No form has been selected yet. <a href="%s">Choose one in Settings</a>.', 'entry-judging-for-gravity-forms' ),
					esc_url( $settings_url )
				)
			) . '</p></div></div>';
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

	if ( isset( $_GET['revealed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
		$revealed_flag = sanitize_text_field( wp_unslash( $_GET['revealed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
		$msg           = ( '1' === $revealed_flag )
			? __( 'Results revealed.', 'entry-judging-for-gravity-forms' )
			: __( 'Results re-locked.', 'entry-judging-for-gravity-forms' );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	$entries = ejgf_get_all_entries( $form_id );

	$entry_ids = array();
	foreach ( $entries as $entry ) {
		$entry_ids[] = (int) $entry['id'];
	}
	$total_entries = count( $entry_ids );

	echo '<p style="color:#646970;">' .
		/* translators: %s: form title. */
		esc_html( sprintf( __( 'Results for: %s', 'entry-judging-for-gravity-forms' ), $form['title'] ) ) .
		'</p>';

	if ( 0 === $total_entries ) {
		echo '<p>' . esc_html__( 'No entries yet.', 'entry-judging-for-gravity-forms' ) . '</p></div>';
		return;
	}

	// Completion status across the assigned judge panel.
	$judges = ejgf_get_assigned_judges();
	$roster = count( $judges );
	$counts = ejgf_judge_scored_counts( $form_id, $entry_ids );

	$judges_done = 0;
	$progress    = array();
	foreach ( $judges as $judge ) {
		$c    = isset( $counts[ $judge->ID ] ) ? $counts[ $judge->ID ] : 0;
		$done = ( $c >= $total_entries );
		if ( $done ) {
			$judges_done++;
		}
		$progress[] = array(
			'name'  => $judge->display_name,
			'login' => $judge->user_login,
			'count' => $c,
			'done'  => $done,
		);
	}

	$panel_complete = ( $roster > 0 && $judges_done === $roster );
	$settings       = ejgf_get_settings();
	$force_reveal   = ! empty( $settings['force_reveal'] );
	$show_results   = ( $panel_complete || $force_reveal );

	$reveal_nonce = wp_nonce_field( 'ejgf_reveal', 'ejgf_reveal_nonce', true, false );

	// ---- Locked state: show progress, offer an override, and stop. ----
	if ( ! $show_results ) {
		echo '<div class="notice notice-warning inline" style="margin:12px 0;max-width:780px;"><p>' .
			esc_html__( 'Results are locked until every assigned judge has scored every entry.', 'entry-judging-for-gravity-forms' ) .
			'</p></div>';

		if ( 0 === $roster ) {
			$judges_url = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-judges' );
			echo '<p>' . wp_kses_post(
				sprintf(
					/* translators: %s: judges page URL */
					__( 'No judges are assigned yet. <a href="%s">Assign judges</a>, or reveal results anyway below.', 'entry-judging-for-gravity-forms' ),
					esc_url( $judges_url )
				)
			) . '</p>';
		} else {
			echo '<p style="color:#646970;">' . esc_html(
				sprintf(
					/* translators: 1: judges complete, 2: total judges, 3: entries */
					__( '%1$d of %2$d judges have scored all %3$d entries.', 'entry-judging-for-gravity-forms' ),
					$judges_done,
					$roster,
					$total_entries
				)
			) . '</p>';

			echo '<table class="widefat striped" style="max-width:620px;margin-top:8px;"><thead><tr>';
			echo '<th>' . esc_html__( 'Judge', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '<th style="width:140px;">' . esc_html__( 'Scored', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '<th style="width:110px;">' . esc_html__( 'Status', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $progress as $p ) {
				echo '<tr>';
				echo '<td><strong>' . esc_html( $p['name'] ) . '</strong><br /><span style="color:#646970;">' . esc_html( $p['login'] ) . '</span></td>';
				/* translators: 1: entries this judge has scored, 2: total entries. */
				echo '<td>' . esc_html( sprintf( __( '%1$d of %2$d', 'entry-judging-for-gravity-forms' ), $p['count'], $total_entries ) ) . '</td>';
				echo '<td>' . ( $p['done']
					? '<span style="color:#00a32a;">&#10003; ' . esc_html__( 'Done', 'entry-judging-for-gravity-forms' ) . '</span>'
					: '<span style="color:#646970;">' . esc_html__( 'In progress', 'entry-judging-for-gravity-forms' ) . '</span>' ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}

		echo '<form method="post" style="margin-top:16px;">';
		echo $reveal_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field markup.
		echo '<input type="hidden" name="ejgf_toggle_reveal" value="1" />';
		echo '<button type="submit" class="button">' . esc_html__( 'Reveal results now (override)', 'entry-judging-for-gravity-forms' ) . '</button>';
		echo ' <span class="description">' . esc_html__( 'Shows rankings before all judges have finished.', 'entry-judging-for-gravity-forms' ) . '</span>';
		echo '</form>';
		echo '</div>';
		return;
	}

	// ---- Revealed state: banner + re-lock option, then the ranked table. ----
	if ( $force_reveal && ! $panel_complete ) {
		echo '<div class="notice notice-warning inline" style="margin:12px 0;max-width:780px;"><p>' .
			esc_html__( 'Results were revealed manually before all judges finished.', 'entry-judging-for-gravity-forms' ) .
			'</p><form method="post" style="margin:0;">';
		echo $reveal_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field markup.
		echo '<input type="hidden" name="ejgf_toggle_reveal" value="0" />';
		echo '<button type="submit" class="button button-small">' . esc_html__( 'Re-lock results', 'entry-judging-for-gravity-forms' ) . '</button>';
		echo '</form></div>';
	} elseif ( $panel_complete ) {
		echo '<div class="notice notice-success inline" style="margin:12px 0;max-width:780px;"><p>' .
			esc_html__( 'All assigned judges have completed scoring.', 'entry-judging-for-gravity-forms' ) .
			'</p></div>';
	}

	$scores_by_entry = ejgf_get_entry_scores( $form_id );

	$rows = array();
	foreach ( $entries as $entry ) {
		$eid    = (int) $entry['id'];
		$scores = isset( $scores_by_entry[ $eid ] ) ? $scores_by_entry[ $eid ] : array();
		$count  = count( $scores );
		$rows[] = array(
			'entry_id' => $eid,
			'count'    => $count,
			'avg'      => $count ? array_sum( $scores ) / $count : null,
			'scores'   => $scores,
		);
	}

	// Scored entries first (highest average first), unscored at the bottom.
	usort(
		$rows,
		function ( $a, $b ) {
			$a_has = ( null !== $a['avg'] );
			$b_has = ( null !== $b['avg'] );
			if ( $a_has !== $b_has ) {
				return $a_has ? -1 : 1;
			}
			if ( $a_has && $a['avg'] !== $b['avg'] ) {
				return ( $a['avg'] < $b['avg'] ) ? 1 : -1;
			}
			if ( $a['count'] !== $b['count'] ) {
				return ( $a['count'] < $b['count'] ) ? 1 : -1;
			}
			return $b['entry_id'] - $a['entry_id'];
		}
	);

	$score_min = ejgf_get_score_min();
	$score_max = ejgf_get_score_max();

	/**
	 * Filter extra Results columns. Add-ons return an array of [ column_id => label ];
	 * each cell is filled via the ejgf_results_cell filter.
	 *
	 * @param array $columns
	 */
	$extra_cols = (array) apply_filters( 'ejgf_results_columns', array() );
	$table_max  = empty( $extra_cols ) ? '900px' : '1200px';

	echo '<table class="widefat striped" style="max-width:' . esc_attr( $table_max ) . ';margin-top:12px;">';
	echo '<thead><tr>';
	echo '<th style="width:60px;">' . esc_html__( 'Rank', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '<th>' . esc_html__( 'Entry', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '<th style="width:180px;">' . esc_html__( 'Average', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '<th style="width:120px;">' . esc_html__( 'Judges scored', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '<th>' . esc_html__( 'Scores', 'entry-judging-for-gravity-forms' ) . '</th>';
	foreach ( $extra_cols as $col_label ) {
		echo '<th>' . esc_html( $col_label ) . '</th>';
	}
	echo '</tr></thead><tbody>';

	$position = 0;
	$rank     = 0;
	$prev_avg = null;
	foreach ( $rows as $r ) {
		$position++;

		if ( null !== $r['avg'] ) {
			if ( null === $prev_avg || $r['avg'] !== $prev_avg ) {
				$rank     = $position; // competition ranking (ties share a rank)
				$prev_avg = $r['avg'];
			}
			$rank_cell = esc_html( (string) $rank );
			$avg_cell  = '<strong>' . esc_html( number_format( $r['avg'], 2 ) ) . '</strong>' . ejgf_score_bar_html( $r['avg'], $score_min, $score_max );
		} else {
			$rank_cell = '&mdash;';
			$avg_cell  = '&mdash;';
		}

		$entry_url      = admin_url( 'admin.php?page=gf_entries&view=entry&id=' . $form_id . '&lid=' . $r['entry_id'] );
		$scores_cell    = $r['count'] ? esc_html( implode( ', ', array_map( 'intval', $r['scores'] ) ) ) : '&mdash;';
		/* translators: %d: entry ID. */
		$entry_label    = sprintf( __( 'Entry #%d', 'entry-judging-for-gravity-forms' ), $r['entry_id'] );

		echo '<tr>';
		echo '<td>' . wp_kses_post( $rank_cell ) . '</td>';
		echo '<td><a href="' . esc_url( $entry_url ) . '">' . esc_html( $entry_label ) . '</a></td>';
		echo '<td>' . wp_kses_post( $avg_cell ) . '</td>';
		echo '<td>' . esc_html( (string) $r['count'] ) . '</td>';
		echo '<td>' . wp_kses_post( $scores_cell ) . '</td>';
		foreach ( $extra_cols as $col_id => $col_label ) {
			/**
			 * Filter the HTML for an add-on Results cell.
			 *
			 * @param string $html
			 * @param string $col_id   Column identifier.
			 * @param int    $entry_id Entry ID for this row.
			 */
			$cell = apply_filters( 'ejgf_results_cell', '', $col_id, $r['entry_id'] );
			echo '<td>' . wp_kses_post( $cell ) . '</td>';
		}
		echo '</tr>';
	}

	echo '</tbody></table>';
	echo '</div>';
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
	 * @param int   $form_id Form ID.
	 * @param array $search  Optional GFAPI search criteria.
	 * @return array Entries (empty array on error or none found).
	 */
	function ejgf_get_all_entries( $form_id, $search = array() ) {
		if ( ! isset( $search['status'] ) ) {
			$search['status'] = 'active';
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
 * User IDs whose scores are counted toward averages, results and export.
 *
 * The rule: only currently-assigned judges count. Admins can opt in to also
 * counting scores from unassigned users and administrators via the
 * 'include_unassigned' setting. This is the single source of truth used by
 * aggregation (ejgf_get_entry_scores) and export (ejgfpro_user_scores) so a
 * removed judge's or an admin's scores can never silently pollute results.
 *
 * @return int[]|null Map-friendly list of user IDs to count, or null to count
 *                    everyone (no filtering).
 */
function ejgf_counted_scorer_ids() {
	$settings = ejgf_get_settings();

	if ( ! empty( $settings['include_unassigned'] ) ) {
		$ids = null; // Count everyone.
	} else {
		$ids = array();
		foreach ( ejgf_get_assigned_judges() as $judge ) {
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

/**
 * Toggle the manual reveal override (admin only).
 */
add_action( 'admin_init', 'ejgf_maybe_toggle_reveal' );
function ejgf_maybe_toggle_reveal() {
	if ( ! isset( $_POST['ejgf_toggle_reveal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any processing.
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'ejgf_reveal', 'ejgf_reveal_nonce' );

	$reveal                   = ( '1' === sanitize_text_field( wp_unslash( $_POST['ejgf_toggle_reveal'] ) ) );
	$settings                 = ejgf_get_settings();
	$settings['force_reveal'] = $reveal;
	update_option( EJGF_OPTION, $settings );

	wp_safe_redirect(
		add_query_arg(
			array( 'page' => EJGF_MENU_SLUG . '-results', 'revealed' => $reveal ? '1' : '0' ),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

/* -------------------------------------------------------------------------
 * Judge assignment
 * ---------------------------------------------------------------------- */
function ejgf_candidate_users() {
	return get_users(
		array(
			'orderby'      => 'display_name',
			'order'        => 'ASC',
			'role__not_in' => array( 'administrator' ),
		)
	);
}

add_action( 'admin_init', 'ejgf_maybe_save_judges' );
function ejgf_maybe_save_judges() {
	if ( ! isset( $_POST['ejgf_save_judges'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any processing.
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'ejgf_judges', 'ejgf_judges_nonce' );

	$checked = ( isset( $_POST['ejgf_judges'] ) && is_array( $_POST['ejgf_judges'] ) )
		? array_map( 'absint', wp_unslash( $_POST['ejgf_judges'] ) )
		: array();

	foreach ( ejgf_candidate_users() as $candidate ) {
		$user     = new WP_User( $candidate->ID );
		$is_judge = $user->has_cap( EJGF_JUDGE_CAP );
		$want     = in_array( $candidate->ID, $checked, true );

		if ( $want && ! $is_judge ) {
			$user->add_cap( EJGF_JUDGE_CAP );
		} elseif ( ! $want && $is_judge ) {
			$user->remove_cap( EJGF_JUDGE_CAP );
		}
	}

	wp_safe_redirect(
		add_query_arg(
			array( 'page' => EJGF_MENU_SLUG . '-judges', 'judges_saved' => '1' ),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

function ejgf_render_judges_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Judges', 'entry-judging-for-gravity-forms' ) . '</h1>';

	if ( isset( $_GET['judges_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag used only to display an admin notice; no data is processed.
		echo '<div class="notice notice-success is-dismissible"><p>' .
			esc_html__( 'Judges updated.', 'entry-judging-for-gravity-forms' ) . '</p></div>';
	}

	echo '<p style="color:#646970;max-width:780px;">' .
		esc_html__( 'Select which users can score entries on the Judging screen. Administrators always have access and are not listed here.', 'entry-judging-for-gravity-forms' ) .
		'</p>';

	$candidates = ejgf_candidate_users();

	if ( empty( $candidates ) ) {
		echo '<p>' .
			esc_html__( 'No non-administrator users found. Create a WordPress user account for each judge first, then return here to assign them.', 'entry-judging-for-gravity-forms' ) .
			'</p></div>';
		return;
	}

	echo '<form method="post">';
	wp_nonce_field( 'ejgf_judges', 'ejgf_judges_nonce' );

	echo '<table class="widefat striped" style="max-width:780px;margin-top:12px;">';
	echo '<thead><tr>';
	echo '<td style="width:40px;"></td>';
	echo '<th>' . esc_html__( 'User', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '<th>' . esc_html__( 'Email', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '<th>' . esc_html__( 'Role', 'entry-judging-for-gravity-forms' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $candidates as $candidate ) {
		$user     = new WP_User( $candidate->ID );
		$is_judge = $user->has_cap( EJGF_JUDGE_CAP );
		$roles    = ! empty( $candidate->roles ) ? implode( ', ', $candidate->roles ) : '&mdash;';
		?>
		<tr>
			<td>
				<input
					type="checkbox"
					id="ejgf_judge_<?php echo esc_attr( $candidate->ID ); ?>"
					name="ejgf_judges[]"
					value="<?php echo esc_attr( $candidate->ID ); ?>"
					<?php checked( $is_judge ); ?>
				/>
			</td>
			<td>
				<label for="ejgf_judge_<?php echo esc_attr( $candidate->ID ); ?>">
					<strong><?php echo esc_html( $candidate->display_name ); ?></strong><br />
					<span style="color:#646970;"><?php echo esc_html( $candidate->user_login ); ?></span>
				</label>
			</td>
			<td><?php echo esc_html( $candidate->user_email ); ?></td>
			<td><?php echo esc_html( $roles ); ?></td>
		</tr>
		<?php
	}

	echo '</tbody></table>';
	echo '<p style="margin-top:14px;"><button type="submit" name="ejgf_save_judges" value="1" class="button button-primary">' .
		esc_html__( 'Save judges', 'entry-judging-for-gravity-forms' ) . '</button></p>';
	echo '</form>';
	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Score save handler (Post/Redirect/Get so a refresh won't resubmit)
 * ---------------------------------------------------------------------- */
add_action( 'admin_init', 'ejgf_maybe_save' );
function ejgf_maybe_save() {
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

/* -------------------------------------------------------------------------
 * AJAX: autosave a single score (so nothing is lost without clicking Save)
 * ---------------------------------------------------------------------- */
add_action( 'wp_ajax_ejgf_autosave_score', 'ejgf_ajax_autosave_score' );
function ejgf_ajax_autosave_score() {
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
function ejgf_print_autosave_script() {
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

/* -------------------------------------------------------------------------
 * Render a single entry: blind view + score input
 * ---------------------------------------------------------------------- */
function ejgf_render_entry( $form, $entry, $current_score ) {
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

/* -------------------------------------------------------------------------
 * Render the Judging page
 * ---------------------------------------------------------------------- */
function ejgf_render_page() {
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
			ejgf_render_getting_started();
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
		ejgf_render_entry( $form, $entry, $current_score );
	}

	ejgf_print_autosave_script();

	echo '</div>';
}
