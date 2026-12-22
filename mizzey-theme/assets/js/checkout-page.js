/* The checkout's Address step (specs/074 slice 1): dependent choices, a message per field once it is used, and
   Continue answered in place. No summary box (the owner's ruling of 7 December 2026): on Continue each field in error
   says its one sentence and the first takes the focus. Without script the form posts and the server answers with the
   same rules. */
import { mobile, network, wrong } from 'mizzey-theme/phone';

// FR-016 (C1-Checkout, the offline line): a press that cannot reach the server stays where it is, keeps what was typed and
// says the drawn line 12 under what was pressed; the line goes at the next press. The plain post is only the no-script path.
const calm = () => { for (const line of document.querySelectorAll('.mizzey-checkout .mizzey-offline')) { line.remove(); } };
const unreachable = (after) => {
    const line = document.querySelector('template[data-checkout-offline]')?.content.firstElementChild;
    calm();
    if (after && line) { after.after(line.cloneNode(true)); }
};
const root = document.querySelector('[data-checkout]');
const form = root?.querySelector('[data-checkout-form]');

if (form) {
    const touched = new Set();
    const local = (url) => new URL(url, location.href).toString();
    const villa = () => form.elements.place?.value === 'villa';
    const office = () => form.elements.place?.value === 'office';
    const control = (name) => (name === 'building' && villa() ? form.elements.villa : form.elements[name]);
    // A field, or the group of a choice (the kind of place, the saved addresses), which carries the message.
    const node = (name) => {
        const input = control(name);
        return input instanceof HTMLElement ? input : document.getElementById(`mizzey-checkout-${name.replace('_', '-')}`);
    };

    // The alerts an error takes, as the server draws them: 24 inside a typed box at its end, 20 before the sentence.
    const icons = form.querySelector('[data-checkout-icons]')?.content;
    const show = (name, message) => {
        const input = node(name);
        if (input instanceof HTMLElement) { mark(input, message); }
    };
    // One field in the house error style, as field() draws it (the discount code uses it too), or back to rest.
    const mark = (input, message) => {
        const field = input.closest('.mizzey-field') ?? input;
        const line = document.getElementById(`${input.id}-message`);
        field.classList.toggle('is-error', Boolean(message));
        if (message) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); }
        const box = input.tagName === 'INPUT' && !input.getAttribute('role') ? input.closest('.mizzey-field__box') : null;
        if (box && icons) {
            box.querySelector('.mizzey-field__status')?.remove();
            if (message) { box.insertBefore(icons.querySelector('.mizzey-field__status').cloneNode(true), box.querySelector('.mizzey-field__line')); }
            field.classList.toggle('mizzey-field--status', Boolean(message));
        }
        if (line) {
            line.dataset.hint ??= line.textContent;
            if (message) {
                const words = document.createElement('span');
                words.className = 'mizzey-field__message-text';
                words.textContent = message;
                line.replaceChildren(...(icons ? [icons.querySelector('.mizzey-field__message-icon').cloneNode(true)] : []), words);
            } else {
                line.textContent = line.dataset.hint;
            }
            line.className = message || !line.dataset.hint ? 'mizzey-field__message' : 'mizzey-field__helper';
        }
    };

    const rules = {
        full_name: (v) => v.trim() !== '',
        state: (v) => v !== '',
        place: (v) => v !== '',
        city: (v) => v !== '',
        district: (v) => v.trim() !== '',
        address_1: (v) => v.trim() !== '',
        building: () => (control('building')?.value ?? '').trim() !== '',
        floor: (v) => villa() || v.trim() !== '',
        apartment: (v) => villa() || v.trim() !== '',
        phone: (v) => mobile(v),
        email: (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()),
    };
    const messages = JSON.parse(root.dataset.messages || '{}');
    const check = (name) => {
        const input = node(name);
        if (!input || input.disabled || input.closest('[hidden]')) { return true; }
        const ok = rules[name](control(name)?.value ?? '');
        let message = messages[name];
        if (name === 'building' && villa()) { message = messages.villa; }
        if (name === 'apartment' && office()) { message = messages.office; }
        if (name === 'phone' && network(control(name)?.value ?? '')) { message = messages.phoneNetwork; }
        show(name, ok ? '' : message);
        return ok;
    };

    // No message while typing for the first time; on leaving, and from then on as it is corrected.
    form.addEventListener('focusout', (event) => {
        const name = event.target.name === 'villa' ? 'building' : event.target.name;
        if (name in rules && event.target.value !== '') { touched.add(name); check(name); }
    });
    form.addEventListener('input', (event) => {
        const name = event.target.name === 'villa' ? 'building' : event.target.name;
        // A mobile number that can no longer be right (a landline, a wrong network, a digit too many) says so at once.
        if (name === 'phone' && wrong(event.target.value)) { touched.add(name); }
        if (touched.has(name)) { check(name); }
    });

    // The district is address-picker.js's search box over the city's districts (and compounds). "My area is not
    // listed" ends the list and always shows: chosen, the district is typed and kept as typed.
    const district = (() => {
        const input = form.elements.district;
        const list = document.getElementById('mizzey-checkout-district-list');
        // "Not listed" is the box under the field: ticked when chosen from the list, shown only then (the stylesheet).
        const unlisted = form.elements.district_unlisted;
        const line = document.getElementById('mizzey-checkout-district-message');
        const status = form.querySelector('[data-checkout-district-status]');
        unlisted?.closest('.mizzey-checkout__unlisted')?.removeAttribute('hidden');
        const typing = (yes) => {
            if (unlisted) { unlisted.checked = yes; }
            input?.toggleAttribute('data-picker-typed', yes);
            if (status) { status.textContent = ''; }
            if (!line) { return; }
            const error = line.classList.contains('mizzey-field__message') && line.textContent !== '' && line.textContent !== line.dataset.hint;
            line.dataset.hint = yes ? line.dataset.unlistedHint ?? '' : '';
            if (error) { return; }
            line.textContent = line.dataset.hint;
            line.className = line.dataset.hint ? 'mizzey-field__helper' : 'mizzey-field__message';
        };
        const fill = (entries, search = {}) => {
            const item = (value, label, id) => {
                const option = document.createElement('li');
                option.className = 'mizzey-picker__option';
                option.id = id;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.dataset.value = value;
                option.dataset.label = label;
                if (search[value]) { option.dataset.search = search[value]; }
                option.textContent = label;
                return option;
            };
            const items = Object.entries(entries).map(([value, label], at) => item(value, label, `${list.id}-${at}`));
            if (items.length && line?.dataset.unlistedLabel) {
                const last = item('__unlisted', line.dataset.unlistedLabel, `${list.id}-unlisted`);
                last.classList.add('mizzey-picker__option--unlisted');
                last.dataset.unlisted = '';
                items.push(last);
            }
            list.replaceChildren(...items);
            typing(false);
            input.disabled = list.children.length === 0;
        };
        if (!input || !list) { return { fill: () => {} }; }
        input.addEventListener('mizzey-picker-choose', (event) => {
            // "My area is not listed" answers a district error: the shopper now types it, under the typing hint.
            if (event.detail.unlisted) { show('district', ''); }
            typing(event.detail.unlisted);
            if (event.detail.unlisted) {
                // The typed words stay as the district, the caret after them; the status line says what changed.
                input.focus();
                input.setSelectionRange(input.value.length, input.value.length);
                if (status) { requestAnimationFrame(() => { status.textContent = line?.dataset.unlistedHint ?? ''; }); }
            }
            if (!event.detail.unlisted && touched.has('district')) { check('district'); }
        });
        // Unticked, the district is chosen from the list again: the whole list opens on the field.
        unlisted?.addEventListener('change', () => {
            typing(unlisted.checked);
            if (unlisted.checked) { return; }
            input.focus();
            input.select();
            input.dispatchEvent(new Event('mizzey-picker-open'));
        });
        return { fill };
    })();

    // The Woo block keeps the rest of the steps; it reads the cart again and holds the address just written. A
    // request of its own sent before Continue can save the older session last, so the address comes from our answer
    // and the block sends it back to the server itself (it pushes what differs from what it last sent).
    // The parts the server draws again after a cart write: the summary, the bar, the disclosure, the Shipping step.
    // A chosen method keeps its radio group (and the focus in it): only the prices, the times and the free-delivery
    // line are taken from the answer, unless the methods themselves changed.
    const kept = (step, html) => {
        const fresh = document.createElement('template');
        fresh.innerHTML = html;
        const next = fresh.content.querySelector('[data-checkout-shipping]');
        const rates = (scope) => [...scope.querySelectorAll('input[name="rate"]')].map((input) => input.value).join('|');
        if (!next || !rates(step) || rates(step) !== rates(next)) { return false; }
        for (const card of next.querySelectorAll('.mizzey-checkout__method')) {
            const value = card.querySelector('input[name="rate"]').value;
            const mine = [...step.querySelectorAll('input[name="rate"]')].find((input) => input.value === value)?.closest('.mizzey-checkout__method');
            if (!mine) { continue; }
            mine.dataset.checkoutLine = card.dataset.checkoutLine ?? '';
            for (const part of ['.mizzey-checkout__method-text', '.mizzey-checkout__method-price']) {
                const to = mine.querySelector(part);
                const from = card.querySelector(part);
                if (to && from) { to.innerHTML = from.innerHTML; }
            }
        }
        const free = step.querySelector('.mizzey-checkout__free');
        const line = next.querySelector('.mizzey-checkout__free');
        if (free && line) { free.replaceWith(line); } else if (free) { free.remove(); } else if (line) { step.querySelector('.mizzey-checkout__methods')?.after(line); }
        return true;
    };
    const parts = (data, keep = false) => {
        const html = data?.mizzey_checkout;
        if (!html) { return; }
        for (const name of ['summary', 'bar', 'disclosure']) {
            const host = root.querySelector(`[data-checkout-part="${name}"]`);
            if (host && typeof html[name] === 'string') { host.innerHTML = html[name]; }
        }
        const step = root.querySelector('[data-checkout-shipping]');
        if (step && typeof html.shipping === 'string' && !(keep && kept(step, html.shipping))) {
            const shown = !step.hidden;
            step.outerHTML = html.shipping;
            root.querySelector('[data-checkout-shipping]').hidden = !shown;
        }
        // The Payment step too while it is closed: cash on delivery depends on the phone and email just saved.
        const pay = root.querySelector('[data-checkout-payment]');
        if (html.payment && pay?.hidden) { pay.outerHTML = html.payment; }
        root.querySelector('[data-checkout-disclosure]')?.setAttribute('aria-expanded', String(root.classList.contains('is-summary-open')));
        if (root.dataset.step) { ready(); }
    };
    let latest = 0;
    // One cart write through the Store API, its answer applied only if no later one was sent meanwhile.
    const write = async (path, data, keep = false) => {
        const mine = ++latest;
        const answer = await fetch(local(`${root.dataset.cart}${path}`), {
            method: path ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
            headers: { 'Content-Type': 'application/json', Nonce: root.dataset.storeNonce, 'X-Mizzey-Checkout': '1' },
            body: path ? JSON.stringify(data) : undefined,
        });
        root.dataset.storeNonce = answer.headers.get('Nonce') ?? root.dataset.storeNonce;
        const body = await answer.json().catch(() => ({}));
        if (mine !== latest) { return { ok: answer.ok, status: answer.status, body, stale: true }; }
        if (answer.ok) {
            parts(body, keep);
            window.wp?.data?.dispatch?.('wc/store/cart')?.receiveCart?.(body);
        }
        return { ok: answer.ok, status: answer.status, body };
    };
    const reload = async (customer) => {
        try {
            const answer = await write('', null);
            if (answer.ok) { window.wp?.data?.dispatch?.('wc/store/cart')?.receiveCart?.({ ...answer.body, ...customer }); return; }
        } catch { /* fall through to the store's own reload */ }
        window.wp?.data?.dispatch?.('wc/store/cart')?.invalidateResolutionForStore?.();
    };

    // "Choose a governorate first." and "Choose a city first." stay only while the field waits for its parent.
    const hint = (name, waiting) => {
        const line = document.getElementById(`mizzey-checkout-${name}-message`);
        if (!line) { return; }
        const error = line.classList.contains('mizzey-field__message') && line.textContent !== '' && line.textContent !== line.dataset.hint;
        line.dataset.hint = waiting ? (name === 'district' ? line.dataset.parentHint : messages.cityHint) ?? '' : '';
        if (error) { return; }
        line.textContent = line.dataset.hint;
        line.className = line.dataset.hint ? 'mizzey-field__helper' : 'mizzey-field__message';
    };

    const refresh = async (changed) => {
        const body = new FormData(form);
        body.set('mizzey_checkout_refresh', '1');
        if (changed === 'state') { body.set('city', ''); }
        const answer = await fetch(local(form.action), { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!answer.ok) { return; }
        const lists = await answer.json();
        if (changed === 'state') {
            const city = form.elements.city;
            city.length = 1;
            for (const [value, label] of Object.entries(lists.city)) {
                const option = new Option(label, value);
                if (lists.search?.city?.[value]) { option.dataset.search = lists.search.city[value]; }
                city.add(option);
            }
            city.disabled = city.length < 2;
            hint('city', city.disabled);
        }
        district.fill(lists.district, lists.search?.district);
        hint('district', form.elements.district.disabled);
    };

    form.addEventListener('change', (event) => {
        const { name } = event.target;
        if (name === 'state' || name === 'city') {
            // A new governorate clears the city and the district; a new city clears the district.
            if (name === 'state') {
                form.elements.city.value = '';
                form.elements.city.dispatchEvent(new Event('mizzey-picker-sync'));
            }
            form.elements.district.value = '';
            // The picker's text box has no name, so its choice is checked here, as leaving a select was.
            touched.add(name);
            check(name);
            refresh(name);
        }
        if (name === 'place') {
            show('place', '');
            form.querySelector('[data-checkout-flat]').hidden = villa();
            form.querySelector('[data-checkout-villa]').hidden = !villa();
            const label = form.querySelector('label[for="mizzey-checkout-apartment"]');
            if (label) { label.textContent = office() ? messages.officeLabel : messages.apartmentLabel; }
            if (touched.has('apartment')) { check('apartment'); }
        }
        if (name === 'address_id') {
            show('address_id', '');
            const fresh = event.target.value === 'new';
            form.querySelector('[data-checkout-fields]').hidden = !fresh;
            for (const card of form.querySelectorAll('.mizzey-checkout__saved')) {
                card.classList.toggle('is-selected', card.contains(event.target));
            }
        }
    });

    const alert = form.querySelector('[data-checkout-alert]');
    // The alert holds only what belongs to no field (an expired session, too many tries), as the server words it.
    const notice = (text) => {
        alert.querySelector('[data-checkout-alert-text]').textContent = text;
        alert.hidden = false;
        alert.focus();
    };
    // The first field in error, in the page's order, takes the focus: a screen reader hears its label and its sentence.
    // A group (the saved addresses, the kind of place) gives it to its chosen or first choice.
    const first = () => {
        const field = [...form.querySelectorAll('[aria-invalid="true"]')].find((node) => !node.closest('[hidden]'));
        if (!field) { return false; }
        // A governorate or city select under its picker is reached through the picker's search box.
        const picked = field.matches('select') ? document.getElementById(`${field.id}-search`) : null;
        const target = picked ?? (field.matches('input, select, textarea') ? field : field.querySelector('input:checked') ?? field.querySelector('input'));
        (target ?? field).focus();
        return true;
    };

    // The step's four states, as the server draws them for ?step=address, shipping, payment and review.
    const section = root.querySelector('[data-checkout-address]');
    const order = ['address', 'shipping', 'payment', 'review'];
    const state = (step) => {
        const at = order.indexOf(step);
        const done = at > 0;
        root.dataset.step = step;
        for (const steps of root.querySelectorAll('[data-checkout-steps]')) { steps.hidden = steps.dataset.checkoutSteps !== step; }
        section.classList.toggle('is-done', done);
        section.querySelector('[data-checkout-open]').hidden = done;
        section.querySelector('[data-checkout-done]').hidden = !done;
        const shipping = root.querySelector('[data-checkout-shipping]');
        if (shipping) { shipping.hidden = step !== 'shipping'; }
        for (const name of ['payment', 'review']) {
            const open = root.querySelector(`[data-checkout-${name}]`);
            if (open) { open.hidden = step !== name; }
        }
        for (const row of root.querySelectorAll('[data-checkout-done-step]')) { row.hidden = at <= order.indexOf(row.dataset.checkoutDoneStep); }
        for (const closed of root.querySelectorAll('[data-checkout-closed]')) { closed.hidden = at >= order.indexOf(closed.dataset.checkoutClosed); }
        ready();
    };
    // Place order answers only on Review; before, it waits with the sentence that says why.
    const ready = () => {
        const on = root.dataset.step === 'review';
        for (const button of root.querySelectorAll('[data-checkout-place]')) {
            if (button.matches('[aria-busy="true"]')) { continue; }
            button.disabled = !on;
            // The "Finish the steps" sentence describes the button only while it is shown, whichever way the page was drawn.
            const wait = button.dataset.checkoutWait;
            if (on || !wait) { button.removeAttribute('aria-describedby'); } else { button.setAttribute('aria-describedby', wait); }
        }
        for (const wait of root.querySelectorAll('.mizzey-checkout__wait, .mizzey-checkout-bar__wait')) { wait.hidden = on; }
        // The phone's Review card holds the summary under its title (ckp-2); the disclosure, opened, shows it above the steps.
        const host = root.querySelector('[data-checkout-part="summary"]');
        const review = root.querySelector('[data-checkout-review]');
        if (!host || !review) { return; }
        const inside = on && phone.matches && !root.classList.contains('is-summary-open');
        review.classList.toggle('is-summary-in', inside);
        // Between the code and the sums sits the note, in the order it reads (ckp-2); off the phone it goes back above the terms.
        const note = root.querySelector('[data-checkout-note]');
        if (inside) {
            if (host.previousElementSibling !== review.firstElementChild) { review.firstElementChild.after(host); }
            if (note) { host.querySelector('.mizzey-cart__sums')?.before(note); }
        } else {
            if (host.parentNode === review) { root.querySelector('.mizzey-checkout__main').after(host); }
            if (note) { root.querySelector('[data-checkout-terms]')?.before(note); }
        }
    };
    const phone = matchMedia('(max-width: 1023.98px)');
    phone.addEventListener('change', ready);
    // The Address step stays complete once the server has it, even while Change has it open again.
    let complete = section.classList.contains('is-done');
    const asked = () => {
        const step = new URL(location.href).searchParams.get('step');
        return order.slice(1).includes(step) && complete ? step : 'address';
    };
    // The step that opened in place takes the focus on its heading, so a screen reader hears where it is.
    const heading = (step) => document.getElementById(step === 'address' ? 'mizzey-checkout-address' : `mizzey-checkout-${step}-title`)?.focus({ preventScroll: true });
    const go = (step, url) => {
        history.pushState({ step }, '', url);
        state(step);
        root.querySelector(`[data-checkout-${step}]`)?.scrollIntoView({ block: 'start' });
        heading(step);
    };
    // What changed without moving the focus, read out once: the code and the total it leaves.
    const announce = (text) => {
        const live = root.querySelector('[data-checkout-live]');
        const total = root.querySelector('[data-checkout-part="summary"] .mizzey-cart__sum--total');
        const sum = total ? [...total.children].map((part) => part.textContent.trim()).join(' ') : '';
        if (live) { live.textContent = [text, sum].filter(Boolean).join(' '); }
    };
    root.addEventListener('click', (event) => {
        const change = event.target instanceof Element ? event.target.closest('[data-checkout-change-step], [data-checkout-problem-method]') : null;
        if (!change) { return; }
        event.preventDefault();
        go(change.dataset.checkoutChangeStep ?? 'payment', change.href);
        root.querySelector(`[data-checkout-${root.dataset.step}] input:not([type="hidden"]):not(:disabled)`)?.focus();
    });
    root.querySelector('[data-checkout-change]')?.addEventListener('click', (event) => {
        event.preventDefault();
        history.pushState({ step: 'address' }, '', event.currentTarget.href);
        state('address');
        form.querySelector('input:not([type="hidden"]), select')?.focus();
    });

    // A message above the step for a refused write, read out once.
    const say = (host, text) => {
        let line = host.querySelector('[data-checkout-said]');
        if (!line) {
            line = document.createElement('p');
            line.className = 'mizzey-checkout__said';
            line.setAttribute('role', 'alert');
            line.dataset.checkoutSaid = '';
            host.prepend(line);
        }
        line.textContent = text;
        line.hidden = !text;
    };
    const why = (answer) => (answer.status === 429 ? messages.wait : answer.body?.message || messages.failed);

    // A button while its form waits for the server (C1-Sign-Up-Flow "au-register, ready, then waiting";
    // C1-Account-Motion-Additions 5.4): only a button that names its busy word (the step buttons, fix round C4) has its
    // words give way to the i-dot loader alone, named by that word, and it keeps its width. It is never disabled, so
    // the focus stays on it; aria-disabled says a press does nothing now.
    const resting = new Map();
    const held = (button) => resting.has(button);
    const hold = (button, word = button?.dataset.mizzeyBusy) => {
        if (!button || !word || held(button)) { return; }
        const loader = root.querySelector('[data-checkout-loader]')?.content.querySelector('.mizzey-loader')?.cloneNode(true);
        resting.set(button, [...button.childNodes]);
        const box = getComputedStyle(button.parentElement), own = getComputedStyle(button), width = button.getBoundingClientRect().width, room = button.parentElement.clientWidth - parseFloat(box.paddingInlineStart) - parseFloat(box.paddingInlineEnd) + 0.5;
        // Kept in pixels unless it fits its box only without its margins (WooCommerce's 1em on a full-width button made an
        // Arabic 390 page one pixel wide); then 100% (fix round C5).
        button.style.minInlineSize = width <= room && width + parseFloat(own.marginInlineStart) + parseFloat(own.marginInlineEnd) > room ? '100%' : `${width}px`;
        if (loader) {
            loader.setAttribute('aria-label', word);
            button.replaceChildren(loader);
        }
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
    };
    const release = (button) => {
        if (!held(button)) { return; }
        button.replaceChildren(...resting.get(button));
        resting.delete(button);
        button.removeAttribute('aria-busy');
        button.removeAttribute('aria-disabled');
        button.style.minInlineSize = '';
    };
    // The code's sentence goes as soon as the shopper types again.
    root.addEventListener('input', (event) => {
        const input = event.target;
        if (input instanceof HTMLInputElement && input.name === 'coupon_code' && input.getAttribute('aria-invalid') === 'true') { mark(input, ''); }
    });

    // Choosing a method answers in place: the server works out delivery and every total again.
    root.addEventListener('change', async (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.name !== 'rate' || !input.closest('[data-checkout-shipping]')) { return; }
        try {
            const answer = await write('/select-shipping-rate', { package_id: 0, rate_id: input.value }, true);
            if (!answer.ok && !answer.stale) { say(root.querySelector('[data-checkout-shipping]'), why(answer)); }
        } catch { unreachable(input.closest('[role="radiogroup"]') ?? input.closest('.mizzey-checkout__method')); }
    });

    // Continue to payment: the method, checked by the server, then the Payment step in place.
    root.addEventListener('submit', async (event) => {
        const step = event.target;
        if (!(step instanceof HTMLFormElement)) { return; }
        if (step.matches('[data-checkout-shipping-form]')) {
            event.preventDefault();
            const button = step.querySelector('[data-checkout-to-payment]');
            if (held(button)) { return; }
            hold(button);
            calm();
            try {
                const answer = await fetch(local(step.action), { method: 'POST', body: new FormData(step), credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
                const body = await answer.json();
                if (answer.ok && body.ok) {
                    const card = step.querySelector('input[name="rate"]:checked')?.closest('.mizzey-checkout__method');
                    const line = root.querySelector('[data-checkout-done-line="shipping"]');
                    if (card && line) { line.textContent = card.dataset.checkoutLine ?? ''; }
                    go('payment', body.url);
                    await reload({});
                    return;
                }
                say(root.querySelector('[data-checkout-shipping]'), answer.status === 429 ? messages.wait : body.message || messages.failed);
            } catch {
                unreachable(button);
            } finally {
                release(button);
            }
            return;
        }
        // Continue to review: the method, checked by the server, then the Review step in place.
        if (step.matches('[data-checkout-payment-form]')) {
            event.preventDefault();
            const button = step.querySelector('[data-checkout-to-review]');
            if (held(button)) { return; }
            hold(button);
            calm();
            try {
                const answer = await fetch(local(step.action), { method: 'POST', body: new FormData(step), credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
                const body = await answer.json();
                if (answer.ok && body.ok) {
                    const line = root.querySelector('[data-checkout-done-line="payment"]');
                    const name = step.querySelector('input[name="method"]:checked')?.closest('.mizzey-checkout__method')?.querySelector('.mizzey-checkout__method-name');
                    if (line && name) { line.textContent = name.textContent; }
                    root.dataset.method = body.method;
                    go('review', body.url);
                    return;
                }
                // No delivery option chosen: the Shipping step opens and says it there, as the page without script does.
                if (body.state === 'shipping') {
                    const url = new URL(location.href);
                    url.searchParams.set('step', 'shipping');
                    go('shipping', url.toString());
                    say(root.querySelector('[data-checkout-shipping]'), body.message || messages.failed);
                    return;
                }
                say(root.querySelector('[data-checkout-payment]'), answer.status === 429 ? messages.wait : body.message || messages.failed);
            } catch {
                unreachable(button);
            } finally {
                release(button);
            }
            return;
        }
        // The discount code, in place: 072's limits and sentences answer, the summary is drawn again.
        if (step.matches('.mizzey-cart__code-form') && step.closest('[data-checkout-part="summary"]')) {
            event.preventDefault();
            const field = step.querySelector('input[name="coupon_code"]');
            const apply = step.querySelector('.mizzey-cart__code-apply');
            if (held(apply)) { return; }
            const code = field?.value.trim() ?? '';
            // An empty code is refused here, under the field, and nothing is sent (the form is novalidate, so the
            // browser's own bubble never shows); without a script the server says the same sentence.
            if (!code) {
                if (field) { mark(field, messages.code); field.focus(); }
                return;
            }
            if (field) { mark(field, ''); }
            hold(apply, messages.applying);
            calm();
            try {
                const answer = await write('/apply-coupon', { code });
                if (answer.ok && !answer.stale) {
                    root.querySelector('[data-checkout-part="summary"] .mizzey-cart__code-chip')?.focus();
                    announce(messages.applied);
                }
                if (!answer.ok && !answer.stale) { say(step, why(answer)); field?.focus(); }
            } catch { unreachable(step); } finally { release(apply); }
        }
    });

    root.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const toggle = target?.closest('[data-checkout-part="summary"] .mizzey-cart__code-toggle');
        if (toggle) {
            const box = document.getElementById(toggle.getAttribute('aria-controls'));
            toggle.hidden = true;
            if (box) { box.hidden = false; box.querySelector('input[name="coupon_code"]')?.focus(); }
            return;
        }
        const remove = target?.closest('[data-checkout-part="summary"] .mizzey-cart__code-remove');
        if (remove) {
            event.preventDefault();
            try {
                const answer = await write('/remove-coupon', { code: remove.dataset.code });
                if (answer.ok && !answer.stale) {
                    const summary = root.querySelector('[data-checkout-part="summary"]');
                    (summary.querySelector('.mizzey-cart__code-toggle:not([hidden])') ?? summary.querySelector('input[name="coupon_code"]') ?? summary.querySelector('.mizzey-cart__code-chip'))?.focus();
                    announce(messages.codeRemoved);
                }
                if (!answer.ok && !answer.stale) { say(root.querySelector('[data-checkout-part="summary"] .mizzey-checkout__summary'), why(answer)); }
            } catch { unreachable(remove.parentElement); }
            return;
        }
        // The phone's disclosure opens and closes the summary in place.
        const disclosure = target?.closest('[data-checkout-disclosure]');
        if (disclosure) {
            const open = root.classList.toggle('is-summary-open');
            disclosure.setAttribute('aria-expanded', String(open));
            ready();
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('[data-checkout-continue]');
        if (held(button)) { return; }
        hold(button);
        calm();
        try {
            const answer = await fetch(local(form.action), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            const body = await answer.json();
            if (body.ok) {
                alert.hidden = true;
                complete = true;
                history.pushState({ step: 'shipping' }, '', body.url);
                section.querySelector('[data-checkout-done-line]').textContent = body.line ?? '';
                // The steps after Address read the customer again, now holding this address, so the Shipping step
                // opens with the methods for it rather than the empty step drawn before the address.
                await reload(body.customer ?? {});
                state('shipping');
                heading('shipping');
                return;
            }
            const names = Object.keys(body.errors ?? {});
            alert.hidden = true;
            for (const name of names) { touched.add(name); show(name, body.errors[name]); }
            if (!first()) { notice(body.message); }
        } catch {
            unreachable(button);
        } finally {
            release(button);
        }
    });

    // The recovery frame above the steps: its title, its sentence and the way on (the cart, or another method).
    const problem = (frame) => {
        const box = root.querySelector('[data-checkout-problem]');
        if (!box) { return; }
        box.querySelector('[data-checkout-problem-title]').textContent = frame?.title ?? '';
        box.querySelector('[data-checkout-problem-body]').textContent = frame?.text ?? '';
        box.querySelector('[data-checkout-problem-cart]').hidden = !['item_unavailable', 'quantity_unavailable', 'cannot_validate'].includes(frame?.state);
        box.querySelector('[data-checkout-problem-method]')?.toggleAttribute('hidden', !['provider_unavailable', 'timeout'].includes(frame?.state));
        box.hidden = !frame;
        if (frame) { box.scrollIntoView({ block: 'center' }); box.focus({ preventScroll: true }); }
    };
    const terms = () => root.querySelector('[data-checkout-terms] input[type="checkbox"]');
    const unticked = (text) => {
        const line = root.querySelector('[data-checkout-terms-message]');
        const box = terms();
        if (line) { line.textContent = text; }
        if (box) { if (text) { box.setAttribute('aria-invalid', 'true'); } else { box.removeAttribute('aria-invalid'); } }
        root.querySelector('[data-checkout-terms]')?.classList.toggle('is-error', Boolean(text));
    };
    root.addEventListener('change', (event) => { if (event.target === terms() && terms().checked) { unticked(''); } });
    // The terms popup is sign-up's (C1-Terms-Popup, the owner's ruling of 20 December 2026): both links and pressing the
    // box open it, and I agree ticks the box. Its module and stylesheet are fetched on the first press, so they are in
    // no page load; from then on the module answers. A signed-in shopper whose consent to these versions is recorded
    // ticks the box directly; the links still open the popup. If the fetch fails, the box and links work as without script.
    const popup = document.getElementById('mizzey-policies');
    const recorded = () => root.querySelector('[data-checkout-terms]')?.hasAttribute('data-checkout-terms-recorded') ?? false;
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
    root.addEventListener('click', async (event) => {
        const link = event.target.closest?.('a[data-mizzey-policies]');
        const box = terms();
        const pressed = link ? link : event.target === box && box.checked && !recorded() ? box : null;
        if (!popup || opened || !pressed || (link && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey))) { return; }
        event.preventDefault();
        if (fetching) { return; }
        fetching = true;
        try {
            const [{ policies }] = await Promise.all([import('mizzey-theme/policies'), style()]);
            opened = policies(root, { box, pointer: event.detail > 0, direct: recorded() });
            opened?.show(pressed);
        } catch (error) {
            if (link) { window.open(link.href, '_blank', 'noopener'); } else { box.checked = true; box.dispatchEvent(new Event('change', { bubbles: true })); }
        } finally {
            fetching = false;
        }
    });
    // The invisible bot check's module (spec 070) comes on a guest's first focus or press here, not with the page;
    // Place order waits for it ten seconds at most (turnstile.js's WAIT), then goes and the server decides.
    const slot = root.querySelector('[data-mizzey-turnstile]');
    const robot = () => Promise.race([import('mizzey-site/turnstile'), new Promise((go) => { setTimeout(go, 10000); })]).catch(() => {});
    if (slot) { for (const type of ['focusin', 'pointerdown']) { root.addEventListener(type, robot, { once: true }); } }
    // Placing: both Place order buttons wait with the three marks, read as busy, and cannot be pressed twice.
    // The button stays the same element and is never disabled while it waits, so the focus stays on it (a disabled
    // button drops the focus); aria-disabled says it cannot be pressed, and the click handler refuses a second press.
    const busy = (on) => {
        const marks = root.querySelector('[data-checkout-busy]')?.content.querySelector('.mizzey-button');
        for (const button of root.querySelectorAll('[data-checkout-place]')) {
            if (on) {
                button.dataset.idle = button.innerHTML;
                if (marks) { button.innerHTML = marks.innerHTML; }
                button.setAttribute('aria-busy', 'true');
                button.setAttribute('aria-disabled', 'true');
            } else if (button.dataset.idle) {
                button.innerHTML = button.dataset.idle;
                button.removeAttribute('aria-busy');
                button.removeAttribute('aria-disabled');
                delete button.dataset.idle;
            }
        }
        if (!on) { ready(); }
    };
    let placing = false;
    // A Place order answer lost on the way (S12): until the store says whether the order was made, every next step asks it
    // first, so a cash order whose answer was lost goes to its page and is never placed twice.
    let lost = false;
    // The order this session's cart was placed as: its page, '' when none was made, null when the store did not answer.
    const placedOrder = () => fetch(local(root.dataset.placed), { credentials: 'same-origin', cache: 'no-store' })
        .then((a) => (a.ok ? a.json() : Promise.reject(new Error(String(a.status)))))
        .then((b) => String(b.url ?? ''))
        .catch(() => null);
    // The line under the Place order the shopper sees (the summary's, or the phone's bar).
    const offline = () => unreachable([...root.querySelectorAll('[data-checkout-place]')].find((button) => button.getClientRects().length));
    window.addEventListener('online', async () => {
        if (!lost || placing) { return; }
        const url = await placedOrder();
        if (url && !placing) { placing = true; location.assign(url); }
    });
    root.querySelector('[data-checkout-place-form]')?.addEventListener('submit', (event) => event.preventDefault());
    // Place order, in place: the Store API checkout with the address the server holds, the method and the terms.
    // The server checks every step again and works out the amount; the page only shows what it answers.
    root.addEventListener('click', async (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-checkout-place]') : null;
        if (!button) { return; }
        // With a script Place order never posts the Review form (the no-script path); it answers in place.
        event.preventDefault();
        if (root.dataset.step !== 'review') { return; }
        if (placing) { return; }
        if (!terms()?.checked) {
            unticked(messages.terms);
            terms()?.focus();
            return;
        }
        placing = true;
        problem(null);
        calm();
        busy(true);
        let leaving = false;
        try {
            if (lost) {
                const url = await placedOrder();
                if (url) { leaving = true; location.assign(url); return; }
                if (url === null) { offline(); return; }
                lost = false;
            }
            // The addresses the server holds, read without drawing the summary again: the waiting button stays as it is.
            const held = await fetch(local(root.dataset.cart), { credentials: 'same-origin', cache: 'no-store', headers: { Nonce: root.dataset.storeNonce, 'X-Mizzey-Checkout': '1' } });
            root.dataset.storeNonce = held.headers.get('Nonce') ?? root.dataset.storeNonce;
            const cart = { body: await held.json() };
            // A guest's invisible bot check (spec 070): its token, or '' when Cloudflare's script did not load; the server
            // refuses an empty token while it can reach Cloudflare, and lets the order through when it cannot.
            const bot = slot && await robot();
            const challenge = await bot?.token(slot) ?? '';
            bot?.reset(slot);
            const answer = await fetch(local(root.dataset.cart.replace(/\/cart\/?$/, '/checkout')), {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: { 'Content-Type': 'application/json', Nonce: root.dataset.storeNonce, 'X-Mizzey-Checkout': '1' },
                body: JSON.stringify({
                    // The method Review shows, as the server keeps it (data-method).
                    billing_address: cart.body.billing_address, shipping_address: cart.body.shipping_address,
                    payment_method: root.dataset.method, payment_data: [{ key: 'mizzey_terms', value: 'yes' }, { key: 'mizzey_turnstile', value: challenge }],
                    // The Review step's order note; the server cleans it, caps it and puts it on the order once.
                    customer_note: document.getElementById('mizzey-checkout-note')?.value ?? '',
                }),
            });
            root.dataset.storeNonce = answer.headers.get('Nonce') ?? root.dataset.storeNonce;
            const body = await answer.json().catch(() => ({}));
            const frame = body.mizzey_checkout ?? {};
            if (answer.ok) {
                const url = frame.url || body.payment_result?.redirect_url || '';
                if (frame.state === 'handoff' && url) {
                    const handoff = root.querySelector('[data-checkout-handoff]');
                    handoff.querySelector('[data-checkout-handoff-order]').textContent = frame.order ? messages.saved.replace('%s', `#${frame.order}`) : '';
                    root.classList.add('is-handoff');
                    handoff.hidden = false;
                    handoff.focus?.();
                }
                // The one real navigation: to the secure payment page, or to the order received page.
                leaving = Boolean(url);
                if (url) { location.assign(url); }
                return;
            }
            if (frame.state === 'busy' || body.code === 'woocommerce_rest_cart_empty') {
                // Another tab is placing this cart, or an order already emptied it: that order, if made, is the way on.
                const url = await placedOrder();
                if (url) { leaving = true; location.assign(url); return; }
            }
            parts(body);
            if (frame.state === 'busy') {
                problem({ state: 'server_error', title: frame.title ?? '', text: frame.text || messages.failed });
                return;
            }
            if (frame.state === 'terms') { unticked(frame.text); terms()?.focus(); return; }
            if (['address', 'shipping', 'payment'].includes(frame.state)) {
                go(frame.state, `?step=${frame.state}`);
                say(root.querySelector(frame.state === 'address' ? '[data-checkout-address]' : `[data-checkout-${frame.state}]`) ?? root, frame.text);
                return;
            }
            if (frame.state === 'limited') { problem({ state: 'limited', title: '', text: frame.text || messages.wait }); return; }
            problem(frame.state ? frame : { state: 'server_error', title: '', text: body.message || messages.failed });
        } catch {
            // A lost answer: the order, if it was made; otherwise the page stays and says the connection was lost.
            lost = true;
            const url = await placedOrder();
            if (url) { leaving = true; location.assign(url); return; }
            offline();
        } finally {
            placing = leaving;
            if (!leaving) { busy(false); }
        }
    });

    // Back returns to the Address step as it was left, without sending it again. The steps' own history entries come
    // as mizzey:checkout-step (the page takes them before the interactivity router, which would reload the page).
    window.addEventListener('popstate', () => { state(asked()); });
    // Back from the secure payment page can bring this page back from the browser's cache as it was left, placing:
    // it comes back as Review, Place order ready again.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) { return; }
        placing = false;
        busy(false);
        for (const button of [...resting.keys()]) { release(button); }
        root.classList.remove('is-handoff');
        const handoff = root.querySelector('[data-checkout-handoff]');
        if (handoff) { handoff.hidden = true; }
        state(asked());
    });
    // The order note grows with what is typed, from its three drawn rows.
    root.addEventListener('input', (event) => {
        const note = event.target;
        if (!(note instanceof HTMLTextAreaElement) || note.name !== 'note') { return; }
        note.style.blockSize = '';
        if (note.scrollHeight > note.clientHeight) { note.style.blockSize = `${note.scrollHeight + note.offsetHeight - note.clientHeight}px`; }
    });
    window.addEventListener('mizzey:checkout-step', () => { state(asked()); });
    ready();
}

// The card return page: Check again asks in place, showing Confirming your payment while it waits; Try again and
// Pay now open a new payment page for the same order. Without script both are plain requests.
const back = document.querySelector('[data-return]');
if (back) {
    back.addEventListener('click', async (event) => {
        const check = event.target instanceof Element ? event.target.closest('[data-return-check]') : null;
        if (!check) { return; }
        event.preventDefault();
        const frame = back.querySelector('[data-return-frame]');
        const verifying = back.querySelector('[data-return-verifying]');
        calm();
        frame.hidden = true;
        verifying.hidden = false;
        verifying.querySelector('h1')?.focus();
        try {
            // Marked in place: a paid answer leaves the first view and the purchase to the page it then opens.
            const answer = await fetch(check.href, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Mizzey-In-Place': '1' } });
            const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
            const fresh = page.querySelector('[data-return]');
            if (!fresh) { location.assign(check.href); return; }
            // Still not paid: the newest frame, in place. Paid: the order received page, the one real navigation.
            back.dataset.return = fresh.dataset.return;
            // The frame drawn again does not shake again.
            back.dataset.again = 1;
            back.innerHTML = fresh.innerHTML;
            back.querySelector('[data-return-frame] h1')?.focus();
        } catch {
            frame.hidden = false;
            verifying.hidden = true;
            unreachable(check);
        }
    });
    back.addEventListener('submit', async (event) => {
        const retry = event.target;
        if (!(retry instanceof HTMLFormElement) || !retry.matches('[data-return-retry]')) { return; }
        event.preventDefault();
        const button = retry.querySelector('button');
        if (button.disabled) { return; }
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        let answer;
        calm();
        try {
            answer = await fetch(retry.action, { method: 'POST', body: new FormData(retry), credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
        } catch {
            // No answer at all: the drawn offline line, and the button can be pressed again.
            unreachable(button);
            button.disabled = false;
            button.removeAttribute('aria-busy');
            return;
        }
        // The server answered: a refusal (the limit, the stock, an expired page) is said here, never posted a second time.
        const body = await answer.json().catch(() => ({}));
        if (body.ok && body.url) { location.assign(body.url); return; }
        const said = back.querySelector('[data-return-said]');
        if (said) {
            said.textContent = body.message || retry.dataset.failed || '';
            said.hidden = false;
        }
        button.disabled = false;
        button.removeAttribute('aria-busy');
    });
}
