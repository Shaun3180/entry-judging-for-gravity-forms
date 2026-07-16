<?php
/**
 * EJGF_Archive
 *
 * The Archive screen: a read-only list of the lightweight ranking snapshots
 * saved each time "Reset for a new contest" runs (see
 * EJGF_Settings::maybe_reset_for_new_contest() and
 * ejgf_reset_for_new_contest() in includes/functions.php). Snapshots keep
 * rank, entry ID, average, judges-scored count, and recusal count — no
 * individual judge scores and no entry field data, so this screen never
 * touches judging blindness.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Archive {

	public function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_delete_archive' ) );
	}

	// ── Archive page ──────────────────────────────────────────────────────────

	public function render_archive_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Archive', 'entry-judging-for-gravity-forms' ) . '</h1>';

		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
			echo '<div class="notice notice-success is-dismissible"><p>' .
				esc_html__( 'Archived round deleted.', 'entry-judging-for-gravity-forms' ) .
				'</p></div>';
		}

		$archives = ejgf_get_archives();

		if ( empty( $archives ) ) {
			echo '<p>' . esc_html__( 'No archived rounds yet. A snapshot is saved automatically each time you use "Reset for a new contest" on the Settings screen.', 'entry-judging-for-gravity-forms' ) . '</p>';
			$settings_url = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-settings' );
			echo '<p><a href="' . esc_url( $settings_url ) . '" class="button">' . esc_html__( 'Go to Settings', 'entry-judging-for-gravity-forms' ) . '</a></p>';
			echo '</div>';
			return;
		}

		echo '<p class="description" style="max-width:720px;">' .
			esc_html__( 'Each card below is a read-only snapshot of final rankings from a past round: rank, entry, average score, and how many judges scored it. Individual judge scores and entry field data are not kept.', 'entry-judging-for-gravity-forms' ) .
			'</p>';

		foreach ( $archives as $archive ) {
			$this->render_archive_card( $archive );
		}

		echo '</div>';
	}

	/**
	 * Render one snapshot as a card with its ranking table and a delete action.
	 *
	 * @param array $archive Snapshot, as built by ejgf_reset_for_new_contest().
	 */
	private function render_archive_card( array $archive ): void {
		$archive_id  = isset( $archive['id'] ) ? (string) $archive['id'] : '';
		$form_title  = isset( $archive['form_title'] ) ? (string) $archive['form_title'] : '';
		$archived_at = isset( $archive['archived_at'] ) ? (int) $archive['archived_at'] : 0;
		$judge_count = isset( $archive['judge_count'] ) ? (int) $archive['judge_count'] : 0;
		$rows        = isset( $archive['rows'] ) && is_array( $archive['rows'] ) ? $archive['rows'] : array();

		$when = $archived_at
			? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $archived_at )
			: '';

		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:2px 20px 16px;margin:0 0 18px;max-width:900px;">';
		echo '<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:10px;margin:14px 0 4px;">';
		echo '<h2 style="font-size:14px;margin:0;">' . esc_html( '' !== $form_title ? $form_title : __( '(untitled form)', 'entry-judging-for-gravity-forms' ) ) . '</h2>';
		if ( '' !== $when ) {
			echo '<span style="color:#646970;font-size:12px;">' . esc_html( $when ) . '</span>';
		}
		echo '</div>';

		echo '<p style="color:#646970;font-size:12px;margin-top:0;">' . esc_html(
			sprintf(
				/* translators: 1: number of entries in this snapshot, 2: number of judges assigned at reset time */
				_n( '%1$d entry &middot; %2$d judge assigned at the time', '%1$d entries &middot; %2$d judges assigned at the time', $judge_count, 'entry-judging-for-gravity-forms' ),
				count( $rows ),
				$judge_count
			)
		) . '</p>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No entries were scored in this round.', 'entry-judging-for-gravity-forms' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:700px;"><thead><tr>';
			echo '<th style="width:60px;">' . esc_html__( 'Rank', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '<th>' . esc_html__( 'Entry', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '<th style="width:120px;">' . esc_html__( 'Average', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '<th style="width:140px;">' . esc_html__( 'Judges scored', 'entry-judging-for-gravity-forms' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $rows as $row ) {
				$rank  = isset( $row['rank'] ) ? $row['rank'] : null;
				$avg   = isset( $row['avg'] ) ? $row['avg'] : null;
				$count = isset( $row['count'] ) ? (int) $row['count'] : 0;
				$abst  = isset( $row['abstain_count'] ) ? (int) $row['abstain_count'] : 0;
				$eid   = isset( $row['entry_id'] ) ? (int) $row['entry_id'] : 0;

				$rank_cell = null !== $rank ? esc_html( (string) $rank ) : '&mdash;';
				$avg_cell  = null !== $avg ? esc_html( number_format( (float) $avg, 2 ) ) : '&mdash;';
				/* translators: %d: Gravity Forms entry ID. */
				$entry_label = sprintf( __( 'Entry #%d', 'entry-judging-for-gravity-forms' ), $eid );

				$scored_cell = esc_html( (string) $count );
				if ( $abst > 0 ) {
					$scored_cell .= ' <span style="color:#8c8f94;font-size:12px;">' . esc_html(
						sprintf(
							/* translators: %d: number of judges who had recused themselves (conflict of interest) from this entry. */
							_n( '(%d judge recused)', '(%d judges recused)', $abst, 'entry-judging-for-gravity-forms' ),
							$abst
						)
					) . '</span>';
				}

				echo '<tr>';
				echo '<td>' . wp_kses_post( $rank_cell ) . '</td>';
				echo '<td>' . esc_html( $entry_label ) . '</td>';
				echo '<td>' . wp_kses_post( $avg_cell ) . '</td>';
				echo '<td>' . wp_kses_post( $scored_cell ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		if ( '' !== $archive_id ) {
			echo '<form method="post" class="ejgf-confirm-submit" data-confirm="' .
				esc_attr__( 'Delete this archived round? This cannot be undone.', 'entry-judging-for-gravity-forms' ) .
				'" style="margin-top:12px;">';
			wp_nonce_field( 'ejgf_delete_archive_' . $archive_id, 'ejgf_archive_nonce' );
			echo '<input type="hidden" name="ejgf_delete_archive" value="' . esc_attr( $archive_id ) . '" />';
			echo '<button type="submit" class="button button-link-delete">' . esc_html__( 'Delete snapshot', 'entry-judging-for-gravity-forms' ) . '</button>';
			echo '</form>';
		}

		echo '</div>';
	}

	// ── Delete handler ───────────────────────────────────────────────────────

	public function maybe_delete_archive(): void {
		if ( ! isset( $_POST['ejgf_delete_archive'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any processing.
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$archive_id = sanitize_text_field( wp_unslash( $_POST['ejgf_delete_archive'] ) );
		check_admin_referer( 'ejgf_delete_archive_' . $archive_id, 'ejgf_archive_nonce' );

		ejgf_delete_archive( $archive_id );

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => EJGF_MENU_SLUG . '-archive', 'deleted' => '1' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
