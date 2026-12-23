/**
 * The order received page (specs/074 slice 4). Copy order number (FR-011): the displayed number only, the tick and a
 * polite "Copied" for 1,100 ms, then reset; a refused clipboard keeps the number selectable and never says Copied. The
 * revisit gate and the account offer answer in place: the form posts to the same address and the page's own answer
 * replaces the frame, its heading taking the focus. Without script the same forms post and the page draws the answer.
 */
import { reveal, strength } from 'mizzey-theme/password-meter';

const LIFE = 1100;
let reset = 0;
// Back to a page the browser kept while it was leaving: the words return and the form can be sent again.
let restore = () => {};
addEventListener( 'pageshow', ( event ) => {
    if ( event.persisted ) {
        restore();
        restore = () => {};
    }
} );

const root = () => document.querySelector( '[data-received]' );

function copy( button ) {
    const number = root()?.querySelector( '[data-received-number]' );
    const status = root()?.querySelector( '[data-received-copied]' );
    if ( ! number || ! status ) {
        return;
    }
    const said = ( text ) => {
        clearTimeout( reset );
        status.textContent = text;
        reset = setTimeout( () => {
            button.classList.remove( 'is-copied' );
            status.textContent = '';
        }, LIFE );
    };
    const write = navigator.clipboard?.writeText
        ? navigator.clipboard.writeText( number.dataset.receivedNumber )
        : Promise.reject( new Error( 'no clipboard' ) );
    write.then( () => {
        button.classList.add( 'is-copied' );
        said( button.dataset.copied );
    }, () => {
        // Never a false success: the number stays selectable and the page says so.
        button.classList.remove( 'is-copied' );
        said( button.dataset.copyFailed );
    } );
}

// The pressed control says it waits: the page's own i-dot loader in the button's kept width (the page draws it in a
// template), a quieter look on the No thanks link. Gives back the function that puts the words back.
function waiting( form, control ) {
    if ( ! control ) {
        return () => {};
    }
    const resting = [ ...control.childNodes ];
    const loader = control.classList.contains( 'mizzey-button' ) && form.querySelector( '[data-received-busy]' );
    if ( loader ) {
        // Its own width, not the smaller one it is drawn at while it is pressed.
        control.style.minInlineSize = `${ control.offsetWidth }px`;
        control.replaceChildren( loader.content.cloneNode( true ) );
    }
    control.setAttribute( 'aria-busy', 'true' );
    control.setAttribute( 'aria-disabled', 'true' );
    return () => {
        control.replaceChildren( ...resting );
        control.removeAttribute( 'aria-busy' );
        control.removeAttribute( 'aria-disabled' );
        control.style.minInlineSize = '';
    };
}

async function send( form, submitter ) {
    // One request at a time: a second tap while the first is answered sends nothing.
    if ( form.hasAttribute( 'aria-busy' ) ) {
        return;
    }
    const data = new FormData( form );
    if ( submitter?.name ) {
        data.append( submitter.name, submitter.value );
    }
    form.setAttribute( 'aria-busy', 'true' );
    const rested = waiting( form, submitter );
    const offline = form.querySelector( '[data-received-offline]' );
    const said = offline?.querySelector( '.mizzey-offline__text' );
    if ( offline ) {
        offline.hidden = true;
        said.textContent = '';
    }
    let response;
    try {
        // Marked in place: the answer neither spends the first view nor counts the purchase.
        response = await fetch( form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Mizzey-In-Place': '1' } } );
    } catch {
        // Mizzey could not be reached (C1-Notices): said under the button, the form kept as typed, nothing posted.
        form.removeAttribute( 'aria-busy' );
        rested();
        if ( offline ) {
            said.textContent = offline.dataset.receivedOffline;
            offline.hidden = false;
            return;
        }
        form.removeAttribute( 'data-received-form' );
        form.requestSubmit( submitter );
        return;
    }
    try {
        const page = new DOMParser().parseFromString( await response.text(), 'text/html' );
        const next = page.querySelector( '[data-received]' );
        if ( ! next ) {
            // Answered, but by another page (an unpaid card order's return page after the gate): show it by its address,
            // never by posting the form a second time.
            restore = () => {
                form.removeAttribute( 'aria-busy' );
                rested();
            };
            window.location.assign( form.action );
            return;
        }
        // The gate's answer may be the order's first full view: its purchase comes with it, pushed once.
        for ( const script of page.querySelectorAll( 'script:not([src])' ) ) {
            // The list is one JSON object; WordPress may add a source comment after it.
            const list = /^\s*window\.mizzeyEvents=(\{.*\});/s.exec( script.textContent );
            if ( list ) {
                try {
                    window.mizzeyEventsArrived?.( JSON.parse( list[ 1 ] ).events );
                } catch {
                    // A malformed list is not pushed.
                }
            }
        }
        // The answer may be the full order (the gate passed): its first visit motion is not shown again.
        next.classList.remove( 'is-first' );
        root().replaceWith( document.importNode( next, true ) );
        shown();
        // The offer's answer takes the focus, not the page heading above it; the gate's answer starts at its heading.
        const offer = form.hasAttribute( 'data-received-offer-form' ) ? root().querySelector( '[data-received-offer] [data-received-focus]' ) : null;
        const focus = offer || root().querySelector( '[data-received-focus]' );
        const field = root().querySelector( '[aria-invalid="true"]' );
        const target = field || focus;
        target?.focus( { preventScroll: true } );
        target?.scrollIntoView( { block: 'nearest' } );
    } catch {
        rested();
        // The page could not answer in place: the plain post gives the same answer.
        form.removeAttribute( 'data-received-form' );
        form.requestSubmit( submitter );
    }
}

document.addEventListener( 'click', ( event ) => {
    const button = event.target.closest( '[data-received-copy]' );
    if ( button ) {
        copy( button );
        return;
    }
    const open = event.target.closest( '[data-received-open]' );
    if ( open ) {
        event.preventDefault();
        const offer = open.closest( '[data-received-offer]' );
        offer.querySelector( '.mizzey-received__offer-head' ).hidden = true;
        const form = offer.querySelector( '[data-received-offer-form]' );
        form.hidden = false;
        offer.classList.add( 'is-open' );
        const title = form.querySelector( '.mizzey-received__offer-title' );
        title.focus();
    }
} );

document.addEventListener( 'submit', ( event ) => {
    const form = event.target.closest( '[data-received-form]' );
    if ( ! form ) {
        return;
    }
    event.preventDefault();
    send( form, event.submitter );
} );

// Typing again clears the password's error, as on Create an account: the icon and the red go, the error line gives way
// to the helper, and the meter shows again (it hides while aria-invalid is "true").
document.addEventListener( 'input', ( event ) => {
    const input = event.target;
    if ( ! ( input instanceof HTMLInputElement ) || 'mizzey-received-password' !== input.id || 'true' !== input.getAttribute( 'aria-invalid' ) ) {
        return;
    }
    const field = input.closest( '.mizzey-field' );
    field?.classList.remove( 'is-error', 'mizzey-field--status' );
    field?.querySelector( '.mizzey-field__status' )?.remove();
    const line = document.getElementById( 'mizzey-received-password-message' );
    if ( line ) {
        line.className = 'mizzey-field__helper';
        line.textContent = input.closest( '[data-received-offer-form]' )?.dataset.helper || '';
    }
    input.setAttribute( 'aria-invalid', 'false' );
} );

// The copy button needs the script; it shows only where it runs. The account offer's password gets the shared Show
// and live meter of Create an account (password-meter.js), again after an answer drawn in place.
function shown() {
    for ( const button of document.querySelectorAll( '[data-received-copy]' ) ) {
        button.hidden = false;
    }
    const form = root()?.querySelector( '[data-received-offer-form]' );
    if ( form ) {
        let messages = {};
        try {
            messages = JSON.parse( form.dataset.messages || '{}' );
        } catch {
            // Without its words the meter still draws its segments.
        }
        reveal( form );
        form.querySelectorAll( '[data-mizzey-strength]' ).forEach( ( box ) => strength( box, messages ) );
    }
}
shown();
