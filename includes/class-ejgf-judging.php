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
						.then( function ( res ) {
							var ok = !! ( res && res.success );
							setStatus( status, ok ? ( '✓ ' + t.saved ) : t.error, ok ? '#00a32a' : '#b32d2e' );
							if ( ok ) {
								// Let the progress/filter script (see print_progress_script())
								// update the count, bar, and this card's state live.
								document.dispatchEvent( new CustomEvent( 'ejgf:scoreChanged', {
									detail: { entryId: hidden.value, scored: ! ( res.data && res.data.cleared ) }
								} ) );
							}
						} )
						.catch( function () { setStatus( status, t.error, '#b32d2e' ); } );
				} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Print the script driving the progress bar, the "show unscored only"
	 * filter, "jump to next unscored", and the "one entry at a time" stack
	 * view with Prev/Next navigation and keyboard shortcuts (markup from
	 * ejgf_judging_progress_html()).
	 *
	 * Reads/writes the ejgf-card--scored / ejgf-card--unscored classes that
	 * render_entry() sets on each card, and listens for the ejgf:scoreChanged
	 * event dispatched by the autosave script (and, for add-ons that render
	 * their own scoring UI via the ejgf_score_ui action, whatever dispatches
	 * that event on their behalf) so everything updates without a reload.
	 *
	 * Stack mode is a client-side, per-browser preference (localStorage) —
	 * nothing about it is stored server-side or changes what render_entry()
	 * outputs; it only changes which already-rendered cards are visible.
	 *
	 * @param int $total Total entries in the judged pool.
	 */
	public function print_progress_script( int $total ): void {
		?>
		<script>
		( function () {
			var total   = <?php echo (int) $total; ?>;
			var strings = {
				of:      <?php echo wp_json_encode( __( 'of', 'entry-judging-for-gravity-forms' ) ); ?>,
				scored:  <?php echo wp_json_encode( __( 'scored', 'entry-judging-for-gravity-forms' ) ); ?>,
				allDone: <?php echo wp_json_encode( __( 'All entries scored', 'entry-judging-for-gravity-forms' ) ); ?>
			};

			var cards       = Array.prototype.slice.call( document.querySelectorAll( '.ejgf-card' ) );
			var countEl     = document.getElementById( 'ejgf-progress-count' );
			var barEl       = document.getElementById( 'ejgf-progress-bar-fill' );
			var toggle      = document.getElementById( 'ejgf-toggle-unscored' );
			var jumpBtn     = document.getElementById( 'ejgf-jump-unscored' );
			var stackToggle = document.getElementById( 'ejgf-toggle-stack' );
			var stackNav    = document.getElementById( 'ejgf-stack-nav' );
			var stackPrev   = document.getElementById( 'ejgf-stack-prev' );
			var stackNext   = document.getElementById( 'ejgf-stack-next' );
			var stackPos    = document.getElementById( 'ejgf-stack-position' );

			// Stack mode is purely a display preference layered on top of the
			// existing cards; currentCard (an element, not an index) is what's
			// shown when it's on. Tracking the element itself — rather than a
			// numeric position — keeps it valid across filter changes and score
			// updates without extra bookkeeping.
			var stackMode    = false;
			var currentCard  = null;
			try {
				stackMode = ( window.localStorage.getItem( 'ejgf_view_mode' ) === 'stack' );
			} catch ( err ) {}

			function scoredCount() {
				return cards.filter( function ( c ) { return c.classList.contains( 'ejgf-card--scored' ); } ).length;
			}

			function updateProgress() {
				var scored = scoredCount();
				if ( countEl ) {
					countEl.textContent = scored + ' ' + strings.of + ' ' + total + ' ' + strings.scored;
				}
				if ( barEl ) {
					barEl.style.width = ( total ? Math.round( ( scored / total ) * 100 ) : 0 ) + '%';
				}
			}

			// Cards the "show unscored only" filter allows, in DOM order —
			// the pool both list mode and stack mode navigate/display within.
			function visiblePool() {
				var hideScored = !! ( toggle && toggle.checked );
				return cards.filter( function ( c ) {
					return ! ( hideScored && c.classList.contains( 'ejgf-card--scored' ) );
				} );
			}

			function updateStackNav( pool ) {
				if ( ! stackNav ) { return; }
				stackNav.style.display = stackMode ? 'flex' : 'none';
				if ( ! stackMode ) { return; }
				var idx = pool.indexOf( currentCard );
				if ( stackPos ) {
					stackPos.textContent = pool.length ? ( ( idx + 1 ) + ' ' + strings.of + ' ' + pool.length ) : strings.allDone;
				}
				if ( stackPrev ) { stackPrev.disabled = ( idx <= 0 ); }
				if ( stackNext ) { stackNext.disabled = ( idx === -1 || idx >= pool.length - 1 ); }
			}

			// Single source of truth for what's visible: recomputed after every
			// filter change, mode switch, navigation, or score update so list
			// mode and stack mode never fight over a card's display style.
			function renderView() {
				var pool = visiblePool();
				if ( stackMode ) {
					if ( ! currentCard || pool.indexOf( currentCard ) === -1 ) {
						currentCard = pool[ 0 ] || null;
					}
					cards.forEach( function ( c ) {
						c.style.display = ( c === currentCard ) ? '' : 'none';
					} );
				} else {
					cards.forEach( function ( c ) {
						c.style.display = ( pool.indexOf( c ) !== -1 ) ? '' : 'none';
					} );
				}
				updateStackNav( pool );
			}

			function goTo( card ) {
				if ( ! card ) { return; }
				currentCard = card;
				renderView();
				card.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}

			function goNext() {
				var pool = visiblePool();
				var idx  = pool.indexOf( currentCard );
				if ( idx === -1 ) { goTo( pool[ 0 ] ); return; }
				if ( idx < pool.length - 1 ) { goTo( pool[ idx + 1 ] ); }
			}

			function goPrev() {
				var pool = visiblePool();
				var idx  = pool.indexOf( currentCard );
				if ( idx > 0 ) { goTo( pool[ idx - 1 ] ); }
			}

			document.addEventListener( 'ejgf:scoreChanged', function ( e ) {
				var card = document.querySelector( '.ejgf-card[data-ejgf-entry-id="' + e.detail.entryId + '"]' );
				if ( card ) {
					card.classList.toggle( 'ejgf-card--scored', e.detail.scored );
					card.classList.toggle( 'ejgf-card--unscored', ! e.detail.scored );
				}
				updateProgress();
				renderView();
			} );

			if ( toggle ) {
				// localStorage may be unavailable (private browsing, locked-down
				// environments); the filter still works for the session either way.
				try {
					toggle.checked = ( window.localStorage.getItem( 'ejgf_hide_scored' ) === '1' );
				} catch ( err ) {}
				toggle.addEventListener( 'change', function () {
					try {
						window.localStorage.setItem( 'ejgf_hide_scored', toggle.checked ? '1' : '0' );
					} catch ( err ) {}
					renderView();
				} );
			}

			if ( jumpBtn ) {
				jumpBtn.addEventListener( 'click', function () {
					var pool     = visiblePool();
					var fromIdx  = stackMode ? Math.max( 0, pool.indexOf( currentCard ) ) : -1;
					// In stack mode, search forward from the current card (wrapping
					// around) so "jump" always means "the next one", not "the first
					// one" if that happens to be the card already on screen.
					var ordered  = ( fromIdx > -1 ) ? pool.slice( fromIdx + 1 ).concat( pool.slice( 0, fromIdx + 1 ) ) : pool;
					var next     = ordered.filter( function ( c ) { return c.classList.contains( 'ejgf-card--unscored' ); } )[ 0 ];
					if ( ! next ) {
						var original = jumpBtn.textContent;
						jumpBtn.textContent = strings.allDone;
						setTimeout( function () { jumpBtn.textContent = original; }, 1800 );
						return;
					}
					if ( stackMode ) {
						goTo( next );
					} else {
						next.scrollIntoView( { behavior: 'smooth', block: 'center' } );
					}
					var input = next.querySelector( 'input[name="ejgf_score"]' );
					if ( input ) { input.focus(); }
				} );
			}

			if ( stackToggle ) {
				stackToggle.checked = stackMode;
				stackToggle.addEventListener( 'change', function () {
					stackMode = stackToggle.checked;
					try {
						window.localStorage.setItem( 'ejgf_view_mode', stackMode ? 'stack' : 'list' );
					} catch ( err ) {}
					renderView();
					if ( stackMode && currentCard ) {
						currentCard.scrollIntoView( { behavior: 'smooth', block: 'start' } );
					}
				} );
			}

			if ( stackPrev ) { stackPrev.addEventListener( 'click', goPrev ); }
			if ( stackNext ) { stackNext.addEventListener( 'click', goNext ); }

			// Keyboard shortcuts only act in stack mode, and never hijack typing
			// in the score field or any other input an add-on might render (e.g.
			// a feedback textarea from ejgf_entry_card_footer / ejgf_score_ui).
			document.addEventListener( 'keydown', function ( e ) {
				if ( ! stackMode || e.altKey || e.ctrlKey || e.metaKey ) { return; }

				var target        = e.target;
				var tag           = target && target.tagName;
				var isScoreInput  = ( tag === 'INPUT' && target.name === 'ejgf_score' );
				var isOtherEditable = ( tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || ( target && target.isContentEditable ) ) && ! isScoreInput;

				if ( isOtherEditable ) { return; }

				if ( isScoreInput ) {
					if ( 'Enter' === e.key ) {
						e.preventDefault();
						target.blur(); // Triggers the existing 'change' listener → autosave.
						goNext();
					}
					return; // Leave arrow keys/digits to normal editing while a score field is focused.
				}

				switch ( e.key ) {
					case 'ArrowRight':
					case 'n':
					case 'N':
						e.preventDefault();
						goNext();
						break;
					case 'ArrowLeft':
					case 'p':
					case 'P':
						e.preventDefault();
						goPrev();
						break;
					case 'u':
					case 'U':
						if ( toggle ) {
							toggle.checked = ! toggle.checked;
							toggle.dispatchEvent( new Event( 'change' ) );
						}
						break;
					case 'Enter':
						e.preventDefault();
						var input = currentCard && currentCard.querySelector( 'input[name="ejgf_score"]' );
						if ( input ) {
							input.focus();
							if ( input.select ) { input.select(); }
						}
						break;
					default:
						return;
				}
			} );

			if ( stackMode && ! currentCard ) {
				currentCard = visiblePool()[ 0 ] || null;
			}
			updateProgress();
			renderView();
		} )();
		</script>
		<?php
	}

	// ── Entry card ──────────────────────────────────────────────────────────────

	/**
	 * Render a single entry: blind view + score input.
	 */
	public function render_entry( $form, $entry, $current_score ): void {
		$visible    = array_map( 'strval', ejgf_visible_field_ids( $form ) );
		$min        = ejgf_get_score_min();
		$max        = ejgf_get_score_max();
		$is_scored  = ( '' !== $current_score );
		$card_class = 'ejgf-card ' . ( $is_scored ? 'ejgf-card--scored' : 'ejgf-card--unscored' );
		?>
		<div class="<?php echo esc_attr( $card_class ); ?>" data-ejgf-entry-id="<?php echo esc_attr( $entry['id'] ); ?>" style="border:1px solid #c3c4c7;border-radius:6px;padding:16px 20px;margin:0 0 18px;background:#fff;max-width:780px;">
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

		$this->print_autosave_script();
		$this->print_progress_script( count( $entries ) );

		echo '</div>';
	}
}
