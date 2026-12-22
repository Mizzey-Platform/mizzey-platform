/** 069 slice 5: one POST path, enhanced in place. No credentials or order state enter history or storage. */
// The bot check (specs/070, FR-001): its module is imported on the first focus or press in a form that carries its slot,
// never with the page. A form sent before the module is here waits for it, then is sent as the shopper sent it; if it
// cannot be fetched, or is not here in ten seconds (turnstile.js's WAIT), the form goes as it is and the server decides. The same lines stand in account.js,
// account-tracking.js and the review form's entry.js. The form is told of the wait (mizzey-hold: its button waits, or it
// stops the send) and of a send the browser's own checks then stop (mizzey-free), as turnstile.js does.
let botReady = false;
const botTell = ( form, name, submitter ) => form.dispatchEvent( new CustomEvent( name, { bubbles: true, cancelable: true, detail: { submitter } } ) );
const botCheck = ( event ) => {
	const form = event.target.closest?.( 'form' );
	const slot = form?.querySelector( '[data-mizzey-turnstile]' );
	if ( botReady || ! slot ) {
		return;
	}
	const check = import( 'mizzey-site/turnstile' ).then( ( bot ) => {
		botReady = true;
		bot.start( slot );
	}, () => {} );
	if ( event.type !== 'submit' ) {
		return;
	}
	event.preventDefault();
	event.stopImmediatePropagation();
	const { submitter } = event;
	if ( form.dataset.mizzeyBotWait || ! botTell( form, 'mizzey-hold', submitter ) ) {
		return;
	}
	form.dataset.mizzeyBotWait = '1';
	form.setAttribute( 'aria-busy', 'true' );
	Promise.race( [ check, new Promise( ( go ) => { setTimeout( go, 10000 ); } ) ] ).then( () => {
		const here = botReady;
		delete form.dataset.mizzeyBotWait;
		form.removeAttribute( 'aria-busy' );
		botReady = true;
		form.requestSubmit( submitter );
		botReady = here;
		if ( ! form.noValidate && form.matches( ':invalid' ) ) {
			botTell( form, 'mizzey-free', submitter );
		}
	} );
};
for ( const type of [ 'focusin', 'pointerdown', 'submit' ] ) {
	document.addEventListener( type, botCheck, true );
}

const root = document.querySelector('[data-mizzey-tracking]');
if (root) {
    // The drawn waiting state (C1-Account-Motion-Additions 5.4, as account.js's waiting()): the words give way to the
    // i-dot loader alone, named by the button's data-mizzey-busy word, and the button keeps its width. Gives back the
    // function that puts the words back.
    const idot = () => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        for (const [name, value] of [['class', 'mizzey-loader__dot'], ['viewBox', '680 406.75 73.5 63.25'], ['fill', 'currentColor'], ['focusable', 'false'], ['aria-hidden', 'true']]) {
            svg.setAttribute(name, value);
        }
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'M692.62,406.81h48.33c8.47,0,14.5,8.22,11.96,16.3l-11.92,38c-1.64,5.23-6.49,8.79-11.97,8.79h-24.75c-5.52,0-10.38-3.6-12-8.87l-11.65-38C678.15,414.97,684.18,406.81,692.62,406.81Z');
        svg.append(path);
        return svg;
    };
    const waiting = (button) => {
        if (!button || button.dataset.mizzeyBusy === undefined || button.getAttribute('aria-busy') === 'true') { return () => {}; }
        const resting = [...button.childNodes];
        const box = getComputedStyle(button.parentElement), own = getComputedStyle(button), width = button.getBoundingClientRect().width, room = button.parentElement.clientWidth - parseFloat(box.paddingInlineStart) - parseFloat(box.paddingInlineEnd) + 0.5;
        // Kept in pixels unless it fits its box only without its margins (WooCommerce's 1em on a full-width button made an
        // Arabic 390 page one pixel wide); then 100% (fix round C5).
        button.style.minInlineSize = width <= room && width + parseFloat(own.marginInlineStart) + parseFloat(own.marginInlineEnd) > room ? '100%' : `${width}px`;
        const loader = document.createElement('span');
        loader.className = 'mizzey-loader';
        loader.setAttribute('role', 'img');
        loader.setAttribute('aria-label', button.dataset.mizzeyBusy);
        loader.append(idot(), idot(), idot());
        button.replaceChildren(loader);
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
        return () => {
            button.replaceChildren(...resting);
            button.removeAttribute('aria-busy');
            button.removeAttribute('aria-disabled');
            button.style.minInlineSize = '';
        };
    };
    root.addEventListener('pointerdown', () => root.setAttribute('data-mizzey-tracking-pointer', ''));
    root.addEventListener('keydown', (event) => {
        if (!event.metaKey && !event.ctrlKey && !event.altKey) root.removeAttribute('data-mizzey-tracking-pointer');
    });
    const area = root.querySelector('[data-mizzey-tracking-result]');
    const live = root.querySelector('[data-mizzey-tracking-announcement]');
    const emptyForm = root.querySelector('[data-mizzey-tracking-empty]');
    let pending = false;
    const restoreFocus = !!area.querySelector('[aria-invalid="true"], [data-mizzey-tracking-focus]');
    const focusAnswer = () => {
        const target = area.querySelector('[aria-invalid="true"]') || area.querySelector('[data-mizzey-tracking-focus]');
        target?.focus();
    };
    if (restoreFocus) focusAnswer();
    // The bot check holds the send (specs/070, FR-001): the button waits from the press, and the send goes on with it.
    let early = null;
    const stopped = () => { early?.(); early = null; };
    root.addEventListener('mizzey-hold', (event) => {
        const form = event.target.closest('[data-mizzey-tracking-form]');
        if (pending) { event.preventDefault(); return; }
        // An empty or mistyped field needs no bot check: the server marks it before it asks for one.
        if (form?.matches(':invalid') && window.fetch) { event.preventDefault(); stopped(); send(form); return; }
        if (form && window.fetch) { early = early || waiting(form.querySelector('[type="submit"]')); }
    });
    root.addEventListener('mizzey-free', stopped);
    root.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-mizzey-tracking-form]');
        if (!form || !window.fetch) return;
        event.preventDefault();
        send(form);
    });
    const send = async (form) => {
        if (pending) return;
        const url = new URL(form.action, location.href);
        if (url.origin !== location.origin) { stopped(); return; }
        pending = true;
        live.textContent = '';
        // A second press is ignored (pending) rather than refused by a disabled button, so the focus stays on it.
        const restore = early || waiting(form.querySelector('[type="submit"]'));
        early = null;
        const controller = new AbortController();
        // A lost connection must also release the form and leave its values available for retry.
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(url, {
                method: 'POST', body: new FormData(form), mode: 'same-origin', credentials: 'same-origin',
                cache: 'no-store', redirect: 'error', signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Mizzey-Tracking': '1' },
            });
            if (!response.ok && response.status !== 429) throw new Error('Tracking request refused');
            const answer = await response.json();
            if (typeof answer.html !== 'string' || typeof answer.announcement !== 'string') throw new Error('Invalid tracking answer');
            area.innerHTML = answer.html;
            focusAnswer();
            live.textContent = answer.announcement;
        } catch {
            const slot = area.querySelector('[data-mizzey-tracking-notice]');
            slot.replaceChildren(root.querySelector('[data-mizzey-tracking-offline]').content.cloneNode(true));
            slot.querySelector('[data-mizzey-tracking-focus]').focus();
            live.textContent = slot.querySelector('strong').textContent;
        } finally {
            clearTimeout(timeout);
            pending = false;
            restore();
        }
    };
    root.addEventListener('click', (event) => {
        const another = event.target.closest('[data-mizzey-track-another]');
        if (!another || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        area.replaceChildren(emptyForm.content.cloneNode(true));
        area.querySelector('#mizzey-track-number')?.focus();
        live.textContent = '';
    });
    // Browsers may retain a no-store document in back/forward memory. Do not restore its private answer.
    window.addEventListener('pageshow', (event) => { if (event.persisted) location.replace(location.pathname); });
}
