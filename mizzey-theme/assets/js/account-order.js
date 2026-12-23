/** ac-order-detail 4.10: clipboard, one-second tick and Copied tooltip. No script leaves selectable text. */
const mount = () => {
    const copy = document.querySelector( '[data-mizzey-copy-order]' );
    const announcement = document.querySelector( '[data-mizzey-copy-announcement]' );
    if ( ! copy || ! announcement || ! window.isSecureContext || ! navigator.clipboard?.writeText ) {
        return undefined;
    }
    copy.hidden = false;
    let reset = 0;
    copy.addEventListener( 'click', async () => {
        try {
            await navigator.clipboard.writeText( copy.dataset.mizzeyCopyOrder );
        } catch {
            // A refused browser permission leaves the original selectable number, with no false success message.
            return;
        }
        clearTimeout( reset );
        copy.classList.add( 'is-copied' );
        const note = copy.querySelector( '.mizzey-order__copied' );
        note.hidden = false;
        announcement.textContent = note.textContent;
        const duration = getComputedStyle( copy ).getPropertyValue( '--mizzey-motion-life-order-copy' ).trim();
        reset = setTimeout( () => {
            copy.classList.remove( 'is-copied' );
            note.hidden = true;
            announcement.textContent = '';
        }, parseFloat( duration ) * ( duration.endsWith( 'ms' ) ? 1 : 1000 ) );
    } );
    return () => clearTimeout( reset );
};
( window.inPlaceNavigation = window.inPlaceNavigation || [] ).push( ( navigation ) => navigation.register( 'account-order', { selector: '[data-mizzey-copy-order]', mount } ) );
