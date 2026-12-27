( function () {
	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settings = window.wc && window.wc.wcSettings;
	var element = window.wp && window.wp.element;
	if ( ! registry || ! registry.registerPaymentMethod || ! settings || ! element ) {
		return;
	}
	var data = settings.getPaymentMethodData( 'sma_test_gateway', {} ) || {};
	var label = data.title || 'SMA Test Gateway';
	var description = data.description || 'Test-only local gateway. No real payment is processed.';
	registry.registerPaymentMethod( {
		name: 'sma_test_gateway',
		label: label,
		content: element.createElement( 'div', null, description ),
		edit: element.createElement( 'div', null, description ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: label,
		supports: { features: ( data && data.supports ) || [] }
	} );
} )();
