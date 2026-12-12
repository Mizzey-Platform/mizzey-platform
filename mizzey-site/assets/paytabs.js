( function ( wc, el ) {
    const name = 'mizzey_paytabs';
    const data = wc.wcSettings.getPaymentMethodData( name, {} );
    if ( ! data.title ) {
        return;
    }
    const description = el( 'p', null, data.description );
    wc.wcBlocksRegistry.registerPaymentMethod( {
        name,
        label: data.title,
        ariaLabel: data.title,
        content: description,
        edit: description,
        canMakePayment: ( { cartTotals } ) => cartTotals.currency_code === 'EGP',
        supports: { features: [ 'products' ] },
    } );
} )( window.wc, window.wp.element.createElement );
