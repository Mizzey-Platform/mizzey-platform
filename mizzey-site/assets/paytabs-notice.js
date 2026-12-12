( function () {
    const form = document.getElementById( 'mizzey-paytabs-notice' );
    if ( ! form ) {
        return;
    }
    form.addEventListener( 'submit', async ( event ) => {
        event.preventDefault();
        const button = form.querySelector( 'button' );
        button.disabled = true;
        try {
            const reply = await fetch( window.ajaxurl, { method: 'POST', body: new FormData( form ) } );
            if ( reply.ok && ( await reply.json() ).success ) {
                form.closest( '.notice' ).remove();
            }
        } finally {
            button.disabled = false;
        }
    } );
} )();
