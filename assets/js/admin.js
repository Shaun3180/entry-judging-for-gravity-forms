/**
 * Entry Judging for Gravity Forms — admin-wide JS.
 *
 * Currently handles just the "Hide this for a year" dismiss link on the Pro
 * upsell panel (see includes/pro-bridge.php). The nonce is passed via a data
 * attribute on the link, so this file stays static and cacheable. `ajaxurl`
 * is WordPress' own admin-wide global; every wp-admin page defines it.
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
