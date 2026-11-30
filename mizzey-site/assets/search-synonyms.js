/* WooCommerce > Search synonyms (specs/058, AC-9): finds a group in the list and goes to its line, and asks before
   unsaved changes to the list are left behind. Without it the screen still saves. */
( () => {
	const find = document.getElementById( 'mizzey-synonyms-find' );
	const list = document.getElementById( 'mizzey-synonyms-list' );
	const found = document.getElementById( 'mizzey-synonyms-found' );
	const count = document.getElementById( 'mizzey-synonyms-count' );
	const form = document.getElementById( 'mizzey-synonyms' );
	if ( ! find || ! list || ! found || ! count || ! form ) {
		return;
	}
	const SHOWN = 20;
	const plain = ( text ) => text.toLowerCase().replace( /[ً-ٰٟـ]/g, '' ).replace( /[أإآٱ]/g, 'ا' ).replace( /ة/g, 'ه' ).replace( /ى/g, 'ي' ).replace( /ؤ/g, 'و' ).replace( /ئ/g, 'ي' );
	const show = () => {
		const wanted = plain( find.value.trim() );
		found.replaceChildren();
		if ( '' === wanted ) {
			count.textContent = '';
			return;
		}
		let at = 0;
		let all = 0;
		list.value.split( '\n' ).forEach( ( line, i ) => {
			const start = at;
			at += line.length + 1;
			if ( ! plain( line ).includes( wanted ) ) {
				return;
			}
			all++;
			if ( all > SHOWN ) {
				return;
			}
			const go = document.createElement( 'button' );
			go.type = 'button';
			go.className = 'button-link';
			const words = document.createElement( 'bdi' );
			words.textContent = line.slice( 0, 160 );
			go.append( `${ i + 1 }. `, words );
			go.addEventListener( 'click', () => {
				list.focus();
				list.setSelectionRange( start, start );
				const row = list.scrollHeight / Math.max( 1, list.value.split( '\n' ).length );
				list.scrollTop = Math.max( 0, row * ( i - 3 ) );
				list.setSelectionRange( start, start + line.length );
			} );
			const item = document.createElement( 'li' );
			item.append( go );
			found.append( item );
		} );
		count.textContent = count.dataset.found.replace( '%d', String( all ) );
	};
	find.addEventListener( 'input', show );
	list.addEventListener( 'change', show );
	const loaded = list.value;
	let saving = false;
	form.addEventListener( 'submit', () => {
		saving = true;
	} );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( ! saving && list.value !== loaded ) {
			e.preventDefault();
		}
	} );
} )();
