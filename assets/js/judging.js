/**
 * Entry Judging for Gravity Forms — Judging screen.
 *
 * Two independent pieces, loaded together on the Judging screen:
 *
 *  1. Autosave — one score field (+ its abstain checkbox) per entry card.
 *  2. Progress bar / "show unscored only" filter / "jump to next unscored" /
 *     "one entry at a time" stack view with Prev-Next navigation and
 *     keyboard shortcuts.
 *
 * Configuration (the autosave nonce, the total entry count, and translated
 * strings) is provided by PHP via wp_localize_script() as the `ejgfJudging`
 * global — see EJGF_Judging::render_page() and EJGF_Admin::enqueue_assets().
 * `ajaxurl` is WordPress' own admin-wide global; every wp-admin page defines
 * it, so it doesn't need to be localized here.
 */

// ── Autosave: score field + abstain checkbox ──────────────────────────────

( function () {
	'use strict';

	var cfg     = window.ejgfJudging || {};
	var strings = cfg.strings || {};

	function setStatus( el, msg, color ) {
		if ( el ) { el.textContent = msg; el.style.color = color; }
	}

	document.querySelectorAll( 'input[name="ejgf_score"]' ).forEach( function ( scoreInput ) {
		var form = scoreInput.closest( 'form' );
		if ( ! form ) { return; }
		var hidden    = form.querySelector( 'input[name="ejgf_entry_id"]' );
		var abstainCb = form.querySelector( 'input[name="ejgf_abstain"]' );
		var status    = form.querySelector( '.ejgf-autosave-status' );
		var stat0     = form.querySelector( '.ejgf-scored-static' );
		if ( ! hidden ) { return; }

		function autosave() {
			if ( stat0 ) { stat0.style.display = 'none'; }
			setStatus( status, strings.saving, '#646970' );
			var body = new URLSearchParams();
			body.append( 'action', 'ejgf_autosave_score' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'entry_id', hidden.value );
			body.append( 'score', scoreInput.value );
			body.append( 'abstain', ( abstainCb && abstainCb.checked ) ? '1' : '0' );
			fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					var ok = !! ( res && res.success );
					setStatus( status, ok ? ( '✓ ' + strings.saved ) : strings.error, ok ? '#00a32a' : '#b32d2e' );
					if ( ok ) {
						// Let the progress/filter script below update the count, bar,
						// and this card's state live.
						document.dispatchEvent( new CustomEvent( 'ejgf:scoreChanged', {
							detail: {
								entryId: hidden.value,
								scored: ! ( res.data && res.data.cleared ),
								abstained: !! ( res.data && res.data.abstained )
							}
						} ) );
					}
				} )
				.catch( function () { setStatus( status, strings.error, '#b32d2e' ); } );
		}

		scoreInput.addEventListener( 'change', autosave );

		if ( abstainCb ) {
			abstainCb.addEventListener( 'change', function () {
				// A recusal replaces whatever score was entered; re-checking "in"
				// clears the field so the judge enters a fresh score rather than
				// silently resubmitting a stale one.
				scoreInput.disabled = abstainCb.checked;
				if ( abstainCb.checked ) { scoreInput.value = ''; }
				autosave();
			} );
		}
	} );
} )();

// ── Progress bar, filter, jump-to-unscored, and stack (one-at-a-time) view ──

( function () {
	'use strict';

	var cfg     = window.ejgfJudging || {};
	var strings = cfg.strings || {};
	var total   = parseInt( cfg.total, 10 ) || 0;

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
	// existing cards; currentCard (an element, not an index) is what's shown
	// when it's on. Tracking the element itself — rather than a numeric
	// position — keeps it valid across filter changes and score updates
	// without extra bookkeeping.
	var stackMode   = false;
	var currentCard = null;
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

	// Cards the "show unscored only" filter allows, in DOM order — the pool
	// both list mode and stack mode navigate/display within.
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
	// filter change, mode switch, navigation, or score update so list mode
	// and stack mode never fight over a card's display style.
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
			card.classList.toggle( 'ejgf-card--abstained', !! e.detail.abstained );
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
			var pool    = visiblePool();
			var fromIdx = stackMode ? Math.max( 0, pool.indexOf( currentCard ) ) : -1;
			// In stack mode, search forward from the current card (wrapping
			// around) so "jump" always means "the next one", not "the first
			// one" if that happens to be the card already on screen.
			var ordered = ( fromIdx > -1 ) ? pool.slice( fromIdx + 1 ).concat( pool.slice( 0, fromIdx + 1 ) ) : pool;
			var next    = ordered.filter( function ( c ) { return c.classList.contains( 'ejgf-card--unscored' ); } )[ 0 ];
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

	// Keyboard shortcuts only act in stack mode, and never hijack typing in
	// the score field or any other input an add-on might render (e.g. a
	// feedback textarea from ejgf_entry_card_footer / ejgf_score_ui).
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! stackMode || e.altKey || e.ctrlKey || e.metaKey ) { return; }

		var target           = e.target;
		var tag              = target && target.tagName;
		var isScoreInput     = ( tag === 'INPUT' && target.name === 'ejgf_score' );
		var isOtherEditable  = ( tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || ( target && target.isContentEditable ) ) && ! isScoreInput;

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
