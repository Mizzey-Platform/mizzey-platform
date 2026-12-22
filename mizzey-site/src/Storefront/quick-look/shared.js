/**
 * What the side panel (look.js) and the popup (popup.js) share (spec 075, the owner's rulings of 21 Dec 2026): the
 * mouse's last place, a press made while a look is on its way out, and the wait for the history's step back.
 * Imported by both; loaded with the first look opened, never by a page with cards on its own.
 */
import { settled } from 'mizzey-theme/overlay-motion';

// Where the mouse last was: a look closing under a mouse at rest gives no pointerover, so the card under it is told
// again, and its control is pressable without a move (the owner's report of 21 Dec 2026). Here, not in open.js, which
// every page loads within its budget.
let at;
document.addEventListener( 'pointermove', ( e ) => ( at = e ), true );
document.addEventListener( 'close', () => 'mouse' === at?.pointerType && document.elementFromPoint( at.x, at.y )?.dispatchEvent( new PointerEvent( 'pointerover', { bubbles: true, pointerType: 'mouse' } ) ), true );

/**
 * A press outside the window closes it. A press while it is on its way out (the owner's report of 21 Dec 2026) was
 * lost: the way out ends now, through the theme's own end, and a press on a card's shown control opens that card once
 * the look closed. The control's place is checked only while it is shown, so a press there opens nothing in the few
 * cases it is not: on touch before the page is idle, for the popup under 1024 or without hover, or on a card not yet
 * taken by the page's script.
 */
export function outside( dialog, panel, shut, reopen ) {
	let pressed = false;
	dialog.addEventListener( 'pointerdown', ( e ) => ( pressed = e.target === dialog ) );
	dialog.addEventListener( 'click', ( e ) => {
		if ( e.target !== dialog || ! pressed ) {
			return;
		}
		if ( ! dialog.classList.contains( 'is-closing' ) ) {
			// The second click of a double click that opened the look lands on the scrim: it closes nothing.
			return e.detail > 1 ? undefined : shut();
		}
		const again = () => {
			const card = ! dialog.open && document.elementFromPoint( e.clientX, e.clientY )?.closest( '.mizzey-card[data-product-id]' );
			const r = card && card.querySelector( '.mizzey-look-open.is-shown' )?.getBoundingClientRect();
			if ( r && e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom ) {
				reopen( card );
			}
		};
		dialog.addEventListener( 'close', again, { once: true } );
		panel.dispatchEvent( new AnimationEvent( 'animationend' ) );
	} );
}

/**
 * A look just closed has asked the history for its step back (mizzey-theme/overlay-motion); opened before that step
 * lands, the step would close the new one. This is done once the step has landed, or after 600 ms at the most.
 */
let stepped = null;
export function landed() {
	return ( stepped ||= Promise.race( [ settled(), new Promise( ( done ) => setTimeout( done, 600 ) ) ] ).then( () => ( stepped = null ) ) );
}
