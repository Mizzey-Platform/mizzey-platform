/** 069 slice 5: one POST path, enhanced in place. No credentials or order state enter history or storage. */
const root = document.querySelector('[data-mizzey-tracking]');
if (root) {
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
    root.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-mizzey-tracking-form]');
        if (!form || !window.fetch) return;
        event.preventDefault();
        if (pending) return;
        const url = new URL(form.action, location.href);
        if (url.origin !== location.origin) return;
        pending = true;
        live.textContent = '';
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        const controller = new AbortController();
        // A lost connection must also release the form and leave its values available for retry.
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(url, {
                method: 'POST', body: new FormData(form), mode: 'same-origin', credentials: 'same-origin',
                cache: 'no-store', redirect: 'error', signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Mizzey-Tracking': '1' },
            });
            if (!response.ok) throw new Error('Tracking request refused');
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
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    });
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
