/**
 * Entry Judging for Gravity Forms — admin-wide JS.
 *
 * Handles the "Hide this for a year" dismiss link on the Pro upsell panel
 * (see includes/pro-bridge.php), and a generic confirm-before-submit guard
 * for destructive forms (reset-for-a-new-contest, delete archived round —
 * see includes/class-ejgf-archive.php). Config (nonces, confirm text) is
 * passed via data attributes so this file stays static and cacheable.
 * `ajaxurl` is WordPress' own admin-wide global; every wp-admin page defines it.
 */
( function () {
	'use strict';
	var dismiss = document.getElementById( 'ejgf-pro-dismiss' );
	if ( ! dismiss ) {
		return;
	}
	dismiss.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		var panel = document.getElementById( 'ejgf-pro-panel' );
		if ( panel ) {
			panel.style.display = 'none';
		}
		var body = new URLSearchParams();
		body.append( 'action', 'ejgf_dismiss_pro_panel' );
		body.append( 'nonce', dismiss.getAttribute( 'data-nonce' ) );
		fetch( ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} );
	} );
} )();
( function () {
	'use strict';
	// A native browser confirm() dialog in front of any form carrying this
	// class — e.g. "Reset for a new contest" and "Delete this archived round".
	// Purely an extra guard: each of those forms also has its own required
	// checkbox or is otherwise safe to submit without JS, so nothing here is
	// load-bearing for the action itself to work.
	var forms = document.querySelectorAll( '.ejgf-confirm-submit' );
	if ( ! forms.length ) {
		return;
	}
	Array.prototype.forEach.call( forms, function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			var msg = form.getAttribute( 'data-confirm' );
			if ( msg && ! window.confirm( msg ) ) {
				e.preventDefault();
			}
		} );
	} );
} )();
