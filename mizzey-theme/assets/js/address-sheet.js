/**
 * The address picker's sheet on a phone (address-picker.js), above the phone's keyboard and in one place while the
 * shopper types. The picker imports this file each time its sheet opens, so it is in no page's load; without it the
 * sheet works as it is. It may come after the sheet has opened, or after typing began: it reads what is there.
 */
const leaving = new WeakMap();
const AWAY = 'mizzey-visually-hidden';

export const stand = ( popup ) => {
	leaving.get( popup )?.();
	if ( ! popup.open ) { return; }
	const panel = popup.firstElementChild;
	const list = popup.querySelector( 'ul' );
	const none = popup.querySelector( '[data-none]' );
	const head = popup.querySelector( '.mizzey-overlay__header' );

	// A phone's keyboard covers the page without making it smaller (iOS): the sheet stands on it, in what is left to
	// see, and takes all of that but 8 at each end (the notch's own room, where that is more). A zoomed page is not a
	// keyboard, nor is the browser's own bar.
	const fit = () => {
		const { height, offsetTop, scale } = visualViewport;
		const all = popup.offsetHeight;
		const up = all - height * scale > 120;
		popup.style.paddingBlock = up ? `${ offsetTop }px ${ all - height - offsetTop }px` : '';
		panel.style.maxBlockSize = up ? 'calc(100% - max(8px, env(safe-area-inset-top)))' : '';
		panel.style.paddingBlockEnd = up ? '8px' : '';
		return up;
	};

	// The sheet keeps the height it has with the whole list, so what is typed never moves the search. The list is made
	// whole for the measure, whatever is typed by now, and put back before anything is drawn. Where the keyboard leaves
	// it less than two rows, the title goes out of sight (it still names the dialog).
	const hold = () => {
		const at = list.scrollTop;
		const typed = list.classList.contains( 'is-typed' );
		const away = [ ...list.children ].filter( ( item ) => item.hidden );
		const whole = ( yes ) => {
			for ( const item of away ) { item.hidden = ! yes; }
			none.hidden = yes;
			list.classList.toggle( 'is-typed', typed && ! yes );
		};
		const up = fit();
		panel.style.blockSize = '';
		head.classList.remove( AWAY );
		whole( true );
		head.classList.toggle( AWAY, up && list.clientHeight < Math.min( list.scrollHeight, 2 * list.firstElementChild?.offsetHeight ) );
		const tall = panel.offsetHeight + list.scrollHeight - list.clientHeight;
		whole( false );
		panel.style.blockSize = `${ tall }px`;
		list.scrollTop = at;
	};

	// Nothing stays for the next opening, a turned phone or a desk's width.
	const over = new AbortController();
	const { signal } = over;
	const rows = new MutationObserver( hold );
	const leave = () => {
		over.abort();
		rows.disconnect();
		leaving.delete( popup );
		panel.style.blockSize = panel.style.maxBlockSize = panel.style.paddingBlockEnd = popup.style.paddingBlock = '';
		head.classList.remove( AWAY );
	};
	leaving.set( popup, leave );
	popup.addEventListener( 'close', () => popup.open || leave(), { signal } );
	// What is found starts from the first name again, wherever the list stood.
	popup.querySelector( 'input' ).addEventListener( 'input', () => { list.scrollTop = 0; }, { signal } );
	// A phone turned while the sheet is open has other lines, so another height.
	visualViewport.addEventListener( 'resize', hold, { signal } );
	visualViewport.addEventListener( 'scroll', fit, { signal } );
	rows.observe( list, { childList: true } );
	hold();
};
