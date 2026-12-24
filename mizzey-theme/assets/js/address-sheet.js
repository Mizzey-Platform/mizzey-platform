/**
 * The address picker's sheet on a phone (address-picker.js), above the phone's keyboard and in one place while the
 * shopper types. The picker imports this file each time its sheet opens, so it is in no page's load; without it the
 * sheet works as it is. It may come after the sheet has opened, or after typing began: it reads what is there.
 */
const leaving = new WeakMap();

export const stand = ( popup ) => {
	leaving.get( popup )?.();
	if ( ! popup.open ) { return; }
	const panel = popup.firstElementChild;
	const list = popup.querySelector( 'ul' );
	const none = popup.querySelector( '[data-none]' );

	// The sheet keeps the height it has with the whole list, so what is typed never moves the search. The list is made
	// whole for the measure, whatever is typed by now, and put back before anything is drawn.
	const hold = () => {
		const at = list.scrollTop;
		const typed = list.classList.contains( 'is-typed' );
		const away = [ ...list.children ].filter( ( item ) => item.hidden );
		const whole = ( yes ) => {
			for ( const item of away ) { item.hidden = ! yes; }
			none.hidden = yes;
			list.classList.toggle( 'is-typed', typed && ! yes );
		};
		panel.style.blockSize = '';
		whole( true );
		const tall = panel.offsetHeight + list.scrollHeight - list.clientHeight;
		whole( false );
		panel.style.blockSize = `${ tall }px`;
		list.scrollTop = at;
	};

	// A phone's keyboard covers the page without making it smaller (iOS): the sheet stands on it, in what is left to
	// see. A zoomed page is not a keyboard, nor is the browser's own bar.
	const fit = () => {
		const { height, offsetTop, scale } = visualViewport;
		const all = popup.offsetHeight;
		popup.style.paddingBlock = all - height * scale > 120 ? `${ offsetTop }px ${ all - height - offsetTop }px` : '';
	};

	// Nothing stays for the next opening, a turned phone or a desk's width.
	const over = new AbortController();
	const { signal } = over;
	const rows = new MutationObserver( hold );
	const leave = () => {
		over.abort();
		rows.disconnect();
		leaving.delete( popup );
		panel.style.blockSize = popup.style.paddingBlock = '';
	};
	leaving.set( popup, leave );
	popup.addEventListener( 'close', () => popup.open || leave(), { signal } );
	// What is found starts from the first name again, wherever the list stood.
	popup.querySelector( 'input' ).addEventListener( 'input', () => { list.scrollTop = 0; }, { signal } );
	// A phone turned while the sheet is open has other lines, so another height.
	visualViewport.addEventListener( 'resize', () => { hold(); fit(); }, { signal } );
	visualViewport.addEventListener( 'scroll', fit, { signal } );
	rows.observe( list, { childList: true } );
	hold();
	fit();
};
