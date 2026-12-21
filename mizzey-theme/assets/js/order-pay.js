/* Pay for your order (specs/074, C1-Pay-For-Order): Pay now and Try again answer in place. The terms box says its one
   sentence under itself and takes the focus; the terms popup is sign-up's, fetched on the first press; while the store
   prepares the secure payment page the button waits with the three marks and the choices hold still; a press that
   cannot reach the store keeps everything and says the drawn offline line under the button. Choose another method opens
   the methods in place. Without a script every form posts and the server answers with the same rules. Nothing here ever
   says paid: only the payment page's confirmed answer does. */
const root = document.querySelector('.mizzey-pay[data-pay]');

if (root) {
    const said = (() => { try { return JSON.parse(root.dataset.messages || '{}'); } catch (error) { return {}; } })();
    const payForm = root.querySelector('#mizzey-pay-form');
    const box = () => payForm?.querySelector('input[name="terms"]') ?? null;
    const terms = () => root.querySelector('[data-pay-terms]');
    const recorded = () => terms()?.hasAttribute('data-pay-terms-recorded') ?? false;

    // The terms sentence under the box (C1-Pay-For-Order 2), and gone once the box is ticked.
    const unticked = (text) => {
        const line = root.querySelector('[data-pay-terms-message]');
        if (line) { line.textContent = text; }
        const input = box();
        if (input) { if (text) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); } }
        terms()?.classList.toggle('is-error', Boolean(text));
    };
    root.addEventListener('change', (event) => { if (event.target === box() && box().checked) { unticked(''); } });

    // The sentence the store answered with, over the button the shopper pressed.
    const tell = (form, text) => {
        const line = form.querySelector('[data-pay-said]');
        if (!line) { return; }
        line.textContent = text;
        line.hidden = !text;
    };
    const calm = () => { for (const line of root.querySelectorAll('.mizzey-offline')) { line.remove(); } };
    const unreachable = (after) => {
        const line = root.querySelector('template[data-pay-offline]')?.content.firstElementChild;
        calm();
        if (after && line) { after.after(line.cloneNode(true)); }
    };

    // The terms popup (C1-Terms-Popup): both links and pressing the box open it, and I agree ticks the box. A signed-in
    // shopper whose consent to these versions is recorded ticks the box directly. If the fetch fails, the box and the
    // links work as they do without a script.
    const popup = document.getElementById('mizzey-policies');
    let opened = null;
    let fetching = false;
    for (const link of root.querySelectorAll('a[data-mizzey-policies]')) {
        if (popup) { link.setAttribute('aria-haspopup', 'dialog'); link.setAttribute('aria-controls', 'mizzey-policies'); }
    }
    const style = () => new Promise((resolve) => {
        const url = root.dataset.policiesStyle;
        if (!url || document.querySelector('link[data-policies-style]')) { resolve(); return; }
        const link = Object.assign(document.createElement('link'), { rel: 'stylesheet', href: url });
        link.dataset.policiesStyle = '';
        link.addEventListener('load', resolve);
        link.addEventListener('error', resolve);
        document.head.append(link);
    });

    let paying = false;
    root.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        // While the store prepares the payment page, the choices hold still.
        if (paying && target?.closest('[data-pay-form] input')) { event.preventDefault(); return; }
        const choose = target?.closest('[data-pay-choose]');
        if (choose && !paying) {
            event.preventDefault();
            // A line the hidden frame said (offline, or the store's answer) does not follow to the methods.
            calm();
            const refused = root.querySelector('[data-pay-refused]');
            if (refused) { tell(refused, ''); }
            refused?.setAttribute('hidden', '');
            root.querySelector('[data-pay-payable]')?.removeAttribute('hidden');
            root.dataset.pay = 'payable';
            history.replaceState(history.state, '', choose.href);
            root.querySelector('[data-pay-payable] h1')?.focus();
            return;
        }
        const link = target?.closest('a[data-mizzey-policies]');
        const input = box();
        const pressed = link ? link : target === input && input.checked && !recorded() ? input : null;
        if (!popup || opened || !pressed || (link && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey))) { return; }
        event.preventDefault();
        if (fetching) { return; }
        fetching = true;
        try {
            const [{ policies }] = await Promise.all([import('mizzey-theme/policies'), style()]);
            opened = policies(root, { box: input, pointer: event.detail > 0, direct: recorded() });
            opened?.show(pressed);
        } catch (error) {
            if (link) { window.open(link.href, '_blank', 'noopener'); } else { input.checked = true; input.dispatchEvent(new Event('change', { bubbles: true })); }
        } finally {
            fetching = false;
        }
    });

    // Waiting (C1-Pay-For-Order 3): the form's buttons show the three marks and read as busy. They are never disabled,
    // so the focus stays; aria-disabled says a press does nothing now. The going line names where the shopper is taken.
    const buttons = (form) => [...root.querySelectorAll('[data-pay-submit]')].filter((button) => button.form === form);
    const busy = (form, on) => {
        const marks = root.querySelector('template[data-pay-busy]')?.content.querySelector('.mizzey-button');
        for (const button of buttons(form)) {
            if (on) {
                button.dataset.idle = button.innerHTML;
                const box = getComputedStyle(button.parentElement), own = getComputedStyle(button), width = button.getBoundingClientRect().width, room = button.parentElement.clientWidth - parseFloat(box.paddingInlineStart) - parseFloat(box.paddingInlineEnd) + 0.5;
                // Kept in pixels unless it fits its box only without its margins (WooCommerce's 1em on a full-width button made an
                // Arabic 390 page one pixel wide); then 100% (fix round C5).
                button.style.minInlineSize = width <= room && width + parseFloat(own.marginInlineStart) + parseFloat(own.marginInlineEnd) > room ? '100%' : `${width}px`;
                if (marks) { button.innerHTML = marks.innerHTML; }
                button.setAttribute('aria-busy', 'true');
                button.setAttribute('aria-disabled', 'true');
            } else if (button.dataset.idle !== undefined) {
                button.innerHTML = button.dataset.idle;
                button.style.minInlineSize = '';
                button.removeAttribute('aria-busy');
                button.removeAttribute('aria-disabled');
                delete button.dataset.idle;
            }
        }
        form.classList.toggle('is-paying', on);
        const going = root.querySelector('[data-pay-going]');
        if (going && form === payForm) { going.textContent = on ? going.dataset.text || '' : ''; }
    };

    root.addEventListener('submit', async (event) => {
        const form = event.target instanceof HTMLFormElement && event.target.matches('[data-pay-form]') ? event.target : null;
        if (!form) { return; }
        event.preventDefault();
        if (paying) { return; }
        calm();
        tell(form, '');
        const input = form === payForm ? box() : null;
        if (input && !input.checked) {
            unticked(said.terms || '');
            input.focus();
            return;
        }
        const pressed = event.submitter instanceof HTMLElement && event.submitter.getClientRects().length
            ? event.submitter
            : buttons(form).find((button) => button.getClientRects().length);
        paying = true;
        busy(form, true);
        let answer = null;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            answer = await response.json().catch(() => ({ ok: false, message: said.failed || '' }));
        } catch (error) {
            // No answer at all: the drawn offline line, and the button can be pressed again.
            paying = false;
            busy(form, false);
            unreachable(pressed);
            return;
        }
        if (answer?.ok && answer.url) {
            location.assign(String(answer.url));
            return;
        }
        paying = false;
        busy(form, false);
        const text = String(answer?.message || said.failed || '');
        if (input && text === said.terms) {
            unticked(text);
            input.focus();
            return;
        }
        tell(form, text);
    });

    // Back from the secure payment page can bring this page back from the browser's cache as it was left, waiting:
    // it comes back as it was before the press, Pay now ready again.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) { return; }
        paying = false;
        for (const form of root.querySelectorAll('[data-pay-form]')) { busy(form, false); }
        calm();
    });
}
