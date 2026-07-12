<?php
/**
 * EJGF_Results
 *
 * The Results screen: judge-completion tracking, the reveal lock (and its manual
 * override), and the ranked results table. Score aggregation and the score-bar
 * helper live in includes/functions.php.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Results {

	public function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_toggle_reveal' ) );
	}

	// ── Results page ──────────────────────────────────────────────────────────

	public function render_results_page(): void {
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

		$closed_at = ejgf_entries_closed_at();
		if ( $closed_at ) {
			$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $closed_at );
			echo '<p style="color:#646970;font-size:12px;">' . esc_html(
				sprintf(
					/* translators: %s: date/time entries were closed. */
					__( 'Entries closed as of %s — judging a fixed set. Manage this on the Judging screen.', 'entry-judging-for-gravity-forms' ),
					$when
				)
			) . '</p>';
		}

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
				echo '<p class="description" style="max-width:620px;">' . esc_html__( 'A judge\'s count includes any entries marked "Abstain (conflict of interest)" — a recusal is complete for that judge, just excluded from that entry\'s average.', 'entry-judging-for-gravity-forms' ) . '</p>';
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

		$scores_by_entry   = ejgf_get_entry_scores( $form_id );
		$abstains_by_entry = ejgf_get_entry_abstain_counts( $form_id );

		$rows = array();
		foreach ( $entries as $entry ) {
			$eid    = (int) $entry['id'];
			$scores = isset( $scores_by_entry[ $eid ] ) ? $scores_by_entry[ $eid ] : array();
			$count  = count( $scores );
			$rows[] = array(
				'entry_id'      => $eid,
				'count'         => $count,
				'avg'           => $count ? array_sum( $scores ) / $count : null,
				'scores'        => $scores,
				'abstain_count' => isset( $abstains_by_entry[ $eid ] ) ? $abstains_by_entry[ $eid ] : 0,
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

			$scored_cell = esc_html( (string) $r['count'] );
			if ( $r['abstain_count'] > 0 ) {
				$scored_cell .= ' <span style="color:#8c8f94;font-size:12px;">' . esc_html(
					sprintf(
						/* translators: %d: number of judges who recused themselves from this entry (conflict of interest). */
						_n( '(%d judge recused)', '(%d judges recused)', $r['abstain_count'], 'entry-judging-for-gravity-forms' ),
						$r['abstain_count']
					)
				) . '</span>';
			}

			echo '<tr>';
			echo '<td>' . wp_kses_post( $rank_cell ) . '</td>';
			echo '<td><a href="' . esc_url( $entry_url ) . '">' . esc_html( $entry_label ) . '</a></td>';
			echo '<td>' . wp_kses_post( $avg_cell ) . '</td>';
			echo '<td>' . wp_kses_post( $scored_cell ) . '</td>';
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

	// ── Reveal override ─────────────────────────────────────────────────────────

	/**
	 * Toggle the manual reveal override (admin only).
	 */
	public function maybe_toggle_reveal(): void {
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
}
