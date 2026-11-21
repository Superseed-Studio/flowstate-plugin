/* Registers the Form Tester test payment method with the WooCommerce Checkout block. */
( function () {
	var wc = window.wc || {};
	var el = window.wp && window.wp.element;
	if ( ! wc.wcBlocksRegistry || ! el ) {
		return;
	}

	var settings = ( wc.wcSettings && wc.wcSettings.getSetting( 'formtester_data', {} ) ) || {};
	var label = settings.title || 'Test payment';

	function Content() {
		return el.createElement( 'div', null, settings.description || '' );
	}

	wc.wcBlocksRegistry.registerPaymentMethod( {
		name: 'formtester',
		label: el.createElement( 'span', null, label ),
		ariaLabel: label,
		content: el.createElement( Content ),
		edit: el.createElement( Content ),
		canMakePayment: function () {
			return true;
		},
		supports: { features: settings.supports || [ 'products' ] },
	} );
} )();
