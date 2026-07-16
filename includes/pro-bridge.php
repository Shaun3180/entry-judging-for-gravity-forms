<?php
/**
 * Pro bridge.
 *
 * The free plugin contains NO licensing logic and no Pro feature code. This file
 * is the thin seam between free and the optional paid add-on:
 *
 *   - ejgf_pro_active()  — is the Pro add-on installed and active?
 *   - ejgf_upgrade_url() — where "Get Pro" buttons point.
 *   - ejgf_pro_badge()   — the small PRO badge markup.
 *   - a single, dismissible upsell panel rendered on the Settings screen.
 *
 * Everything on the free screens is real and unrestricted. The upsell panel is
 * purely informational and disappears entirely once the add-on is active.
 *
 * Mirrors includes/pro-bridge.php in our other free plugins (e.g. Auto Archive
 * for Gravity Forms) so the pattern stays consistent across the product line.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the paid add-on is active. The add-on defines EJGFPRO_VERSION when
 * it boots, so a simple constant check is the entire integration contract.
 *
 * @return bool
 */
function ejgf_pro_active(): bool {
	return defined( 'EJGFPRO_VERSION' );
}

/**
 * Marketing / info URL for the Pro add-on. Filterable so the add-on can
 * repoint it at a checkout/account page once Freemius is configured.
 *
 * @return string
 */
function ejgf_upgrade_url(): string {
	return (string) apply_filters(
		'ejgf_upgrade_url',
		'https://addasitebuilders.com/entry-judging-for-gravity-forms/'
	);
}

/**
 * Small "PRO" badge used to label optional add-on features in the upsell.
 *
 * @return string
 */
function ejgf_pro_badge(): string {
	return '<span class="ejgf-pro-badge">PRO</span>';
}

/**
 * The Pro feature list shown in the upsell panel.
 *
 * @return array<int,array{title:string,body:string}>
 */
function ejgf_pro_features(): array {
	return array(
		array(
			'title' => __( 'Judge multiple forms', 'entry-judging-for-gravity-forms' ),
			'body'  => __( 'Enable more than one form for judging, with a per-judge form switcher. Each form keeps its own field selection and score scale.', 'entry-judging-for-gravity-forms' ),
		),
		array(
			'title' => __( 'Weighted rubric builder', 'entry-judging-for-gravity-forms' ),
			'body'  => __( 'Define multiple scoring criteria per form, each with its own scale and weight. A normalized weighted total feeds results, ranking, and the reveal lock automatically.', 'entry-judging-for-gravity-forms' ),
		),
		array(
			'title' => __( 'Qualitative feedback', 'entry-judging-for-gravity-forms' ),
			'body'  => __( 'Judges leave a written comment per entry, autosaved as they type. Admins review every comment on a dedicated page and inline on Results.', 'entry-judging-for-gravity-forms' ),
		),
		array(
			'title' => __( 'Automated judge reminders', 'entry-judging-for-gravity-forms' ),
			'body'  => __( 'Set a deadline per form and reminder days beforehand — a daily task emails only the judges who are behind.', 'entry-judging-for-gravity-forms' ),
		),
		array(
			'title' => __( 'Results export', 'entry-judging-for-gravity-forms' ),
			'body'  => __( 'Export the current results as CSV or XLSX: rank, entry, average, every judge\'s score, and comments in one matrix.', 'entry-judging-for-gravity-forms' ),
		),
		array(
			'title' => __( 'New-judge notifications', 'entry-judging-for-gravity-forms' ),
			'body'  => __( 'Newly assigned judges get an automatic email with a link straight to the judging screen.', 'entry-judging-for-gravity-forms' ),
		),
	);
}

/**
 * Whether the current user dismissed the upsell panel within the last year.
 *
 * @return bool
 */
function ejgf_pro_panel_dismissed(): bool {
	$until = (int) get_user_meta( get_current_user_id(), 'ejgf_pro_panel_dismissed', true );
	return $until > time();
}

/**
 * Render the collapsible, dismissible Pro upsell panel.
 *
 * Hooked to ejgf_settings_after (fires after the Settings form closes, so
 * nothing here submits with it). Shown only on free installs — hidden
 * automatically once the add-on is active — and only to users who could act
 * on it. It gates, disables and unlocks nothing on the free screens.
 *
 * The dismiss interaction is handled by admin.js (ejgf-admin handle), with
 * the nonce and AJAX URL passed via data attributes to avoid inline scripts.
 *
 * @param int $current_id The selected form ID (unused; kept so the hook
 *                         signature matches ejgf_settings_form).
 */
function ejgf_render_pro_panel( $current_id = 0 ): void {
	if ( ejgf_pro_active() || ! current_user_can( 'manage_options' ) || ejgf_pro_panel_dismissed() ) {
		return;
	}

	$pro_url = ejgf_upgrade_url();
	$nonce   = wp_create_nonce( 'ejgf_dismiss_pro_panel' );
	?>
	<details id="ejgf-pro-panel" open class="ejgf-pro-panel">
		<summary>
			<?php esc_html_e( 'Entry Judging Pro — see what the optional add-on adds', 'entry-judging-for-gravity-forms' ); ?>
		</summary>
		<div class="ejgf-pro-panel-body">
			<p class="description">
				<?php esc_html_e( 'Everything on this screen is free and unrestricted. The optional Pro add-on is a separate plugin that adds the extras below — nothing here is locked or disabled.', 'entry-judging-for-gravity-forms' ); ?>
			</p>
			<div class="ejgf-pro-grid">
				<?php foreach ( ejgf_pro_features() as $feature ) : ?>
					<div class="ejgf-pro-card">
						<h4>
							<?php echo esc_html( $feature['title'] ); ?>
							<?php echo wp_kses_post( ejgf_pro_badge() ); ?>
						</h4>
						<p><?php echo esc_html( $feature['body'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
			<p>
				<a href="<?php echo esc_url( $pro_url ); ?>" class="button button-primary" target="_blank" rel="noopener">
					<?php esc_html_e( 'Get Entry Judging Pro', 'entry-judging-for-gravity-forms' ); ?>
				</a>
				<a href="#"
					id="ejgf-pro-dismiss"
					class="ejgf-pro-dismiss"
					data-nonce="<?php echo esc_attr( $nonce ); ?>">
					<?php esc_html_e( 'Hide this for a year', 'entry-judging-for-gravity-forms' ); ?>
				</a>
			</p>
		</div>
	</details>
	<?php
}
add_action( 'ejgf_settings_after', 'ejgf_render_pro_panel' );

/**
 * AJAX: remember that the current user hid the upsell panel for a year.
 */
function ejgf_ajax_dismiss_pro_panel(): void {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'ejgf_dismiss_pro_panel' ) || ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error();
	}
	update_user_meta( get_current_user_id(), 'ejgf_pro_panel_dismissed', time() + YEAR_IN_SECONDS );
	wp_send_json_success();
}
add_action( 'wp_ajax_ejgf_dismiss_pro_panel', 'ejgf_ajax_dismiss_pro_panel' );
