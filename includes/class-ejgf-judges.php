<?php
/**
 * EJGF_Judges
 *
 * The Judges screen: assign the judge capability to non-administrator users.
 * The roster query helpers (ejgf_candidate_users, ejgf_get_assigned_judges,
 * ejgf_counted_scorer_*) live in includes/functions.php as the public API.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Judges {

	public function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_save_judges' ) );
	}

	// ── Save handler ──────────────────────────────────────────────────────────

	public function maybe_save_judges(): void {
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

		/**
		 * Fires after the judges roster is saved, with the full list of now-assigned
		 * judge user IDs. Add-ons can use this to react to newly-added judges (the
		 * nonce and capability check have already passed).
		 *
		 * @param int[] $checked User IDs now checked as judges.
		 */
		do_action( 'ejgf_judges_saved', $checked );

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => EJGF_MENU_SLUG . '-judges', 'judges_saved' => '1' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	// ── Judges page ───────────────────────────────────────────────────────────

	public function render_judges_page(): void {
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

		echo '<table class="widefat striped" style="max-width:780px;margin:12px 0 18px;">';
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

		/**
		 * Fires inside the judges form, after the roster table and before the
		 * submit button. Add-ons can render their own fields here — they'll be
		 * submitted (and available in $_POST) alongside the judges checkboxes.
		 */
		do_action( 'ejgf_judges_form_extra' );

		echo '<p style="margin-top:14px;"><button type="submit" name="ejgf_save_judges" value="1" class="button button-primary">' .
			esc_html__( 'Save judges', 'entry-judging-for-gravity-forms' ) . '</button></p>';
		echo '</form>';
		echo '</div>';
	}
}
