/* The checkout's Address step (specs/074 slice 1): dependent choices, a message per field once it is used, one alert
   naming every problem on Continue, and Continue answered in place. Without script the form posts and the server
   answers with the same rules. */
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
        if (!(input instanceof HTMLElement)) { return; }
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

    // The server's mobile rule (CustomerKey::phone): ten digits after +20, or eleven with the leading 0, +20 or 0020
    // before it, in Western or Arabic-Indic digits.
    const mobile = (typed) => {
        let digits = typed
            .replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x0660))
            .replace(/[\u06f0-\u06f9]/g, (c) => String(c.charCodeAt(0) - 0x06f0))
            .replace(/[\s\-().\u00a0\u200e\u200f\u061c\u202a-\u202e\u2066-\u2069]/g, '');
        if (digits.startsWith('+20')) { digits = `0${digits.slice(3)}`; } else if (digits.startsWith('0020')) { digits = `0${digits.slice(4)}`; } else if (/^201[0125]\d{8}$/.test(digits)) { digits = `0${digits.slice(2)}`; }
        return /^01[0125]\d{8}$/.test(digits) || /^01[0125]\d{8}$/.test(`0${digits}`);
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
        if (touched.has(name)) { check(name); }
    });

    // The district is a search box over the city's districts (and compounds): type to narrow, arrows to move,
    // Enter to choose, Escape to close. The list shows what was typed in regular weight and the rest in bold.
    // "My area is not listed" ends the list and always shows: chosen, the district is typed and kept as typed.
    const district = (() => {
        const input = form.elements.district;
        const popup = form.querySelector('[data-checkout-popup]');
        const list = popup?.querySelector('[role="listbox"]');
        const unlisted = form.querySelector('[data-checkout-unlisted]');
        const line = document.getElementById('mizzey-checkout-district-message');
        let active = -1;
        const typing = (yes) => {
            if (unlisted) { unlisted.value = yes ? '1' : ''; }
            if (!line) { return; }
            const error = line.classList.contains('mizzey-field__message') && line.textContent !== '' && line.textContent !== line.dataset.hint;
            line.dataset.hint = yes ? line.dataset.unlistedHint ?? '' : '';
            if (error) { return; }
            line.textContent = line.dataset.hint;
            line.className = line.dataset.hint ? 'mizzey-field__helper' : 'mizzey-field__message';
        };
        const options = () => [...list.querySelectorAll('[role="option"]')].filter((item) => !item.hidden);
        const open = (yes) => {
            popup.hidden = !yes;
            input.setAttribute('aria-expanded', String(yes));
            if (!yes) { move(-1); }
        };
        const move = (index) => {
            const items = options();
            items.forEach((item, at) => item.setAttribute('aria-selected', String(at === index)));
            active = index;
            if (items[index]) {
                input.setAttribute('aria-activedescendant', items[index].id);
                items[index].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };
        const paint = (item, typed) => {
            const name = item.dataset.label;
            const at = typed === '' ? -1 : name.toLocaleLowerCase().indexOf(typed.toLocaleLowerCase());
            if (at < 0) { item.replaceChildren(name); return; }
            const mark = document.createElement('mark');
            mark.textContent = name.slice(at, at + typed.length);
            item.replaceChildren(name.slice(0, at), mark, name.slice(at + typed.length));
        };
        const filter = () => {
            const typed = input.value.trim();
            for (const item of list.querySelectorAll('[role="option"]')) {
                item.dataset.label ??= item.textContent;
                if ('unlisted' in item.dataset) { continue; }
                item.hidden = typed !== '' && !item.dataset.label.toLocaleLowerCase().includes(typed.toLocaleLowerCase());
                paint(item, typed);
            }
            move(-1);
        };
        const choose = (item) => {
            if ('unlisted' in item.dataset) {
                // Whatever was typed stays: it is the district, as the shopper wrote it.
                typing(true);
                open(false);
                input.focus();
                return;
            }
            typing(false);
            input.value = item.dataset.label ?? item.textContent;
            open(false);
            if (touched.has('district')) { check('district'); }
        };
        const fill = (entries) => {
            const item = (value, label, id) => {
                const option = document.createElement('li');
                option.className = 'mizzey-checkout__option';
                option.id = id;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.dataset.value = value;
                option.dataset.label = label;
                option.textContent = label;
                return option;
            };
            const items = Object.entries(entries).map(([value, label], at) => item(value, label, `${list.id}-${at}`));
            if (items.length && line?.dataset.unlistedLabel) {
                const last = item('__unlisted', line.dataset.unlistedLabel, `${list.id}-unlisted`);
                last.classList.add('mizzey-checkout__option--unlisted');
                last.dataset.unlisted = '';
                items.push(last);
            }
            list.replaceChildren(...items);
            typing(false);
            input.disabled = list.children.length === 0;
            open(false);
        };
        if (!input || !list) { return { fill: () => {} }; }
        input.addEventListener('input', () => { filter(); open(options().length > 0); });
        input.addEventListener('click', () => { filter(); open(options().length > 0); });
        input.addEventListener('keydown', (event) => {
            const items = options();
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (popup.hidden) { filter(); open(items.length > 0); }
                const step = event.key === 'ArrowDown' ? 1 : -1;
                move(items.length ? (active + step + items.length) % items.length : -1);
            } else if (event.key === 'Enter' && !popup.hidden && items[active]) {
                event.preventDefault();
                choose(items[active]);
            } else if (event.key === 'Escape' && !popup.hidden) {
                event.preventDefault();
                open(false);
            }
        });
        // A press on an option must not blur the box first.
        list.addEventListener('mousedown', (event) => event.preventDefault());
        list.addEventListener('click', (event) => {
            const item = event.target.closest('[role="option"]');
            if (item) { choose(item); }
        });
        input.addEventListener('blur', () => open(false));
        return { fill };
    })();

    // The Woo block keeps the rest of the steps; it reads the cart again and holds the address just written. A
    // request of its own sent before Continue can save the older session last, so the address comes from our answer
    // and the block sends it back to the server itself (it pushes what differs from what it last sent).
    const reload = async (customer) => {
        const store = window.wp?.data?.dispatch?.('wc/store/cart');
        if (!store) { return; }
        try {
            const answer = await fetch(local(root.dataset.cart), { credentials: 'same-origin', cache: 'no-store' });
            if (answer.ok && typeof store.receiveCart === 'function') { store.receiveCart({ ...(await answer.json()), ...customer }); return; }
        } catch { /* fall through to the store's own reload */ }
        store.invalidateResolutionForStore?.();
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
            for (const [value, label] of Object.entries(lists.city)) { city.add(new Option(label, value)); }
            city.disabled = city.length < 2;
            hint('city', city.disabled);
        }
        district.fill(lists.district);
        hint('district', form.elements.district.disabled);
    };

    form.addEventListener('change', (event) => {
        const { name } = event.target;
        if (name === 'state' || name === 'city') {
            // A new governorate clears the city and the district; a new city clears the district.
            if (name === 'state') { form.elements.city.value = ''; }
            form.elements.district.value = '';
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
    // The alert is the board's one sentence, as the server words it for the no-script page too.
    const summary = (text) => {
        alert.querySelector('[data-checkout-alert-text]').textContent = text;
        alert.hidden = false;
        alert.focus();
    };

    // The step's two states, as the server draws them for ?step=address and ?step=shipping.
    const section = root.querySelector('[data-checkout-address]');
    const state = (shipping) => {
        for (const steps of root.querySelectorAll('[data-checkout-steps]')) { steps.hidden = (steps.dataset.checkoutSteps === 'shipping') !== shipping; }
        section.classList.toggle('is-done', shipping);
        section.querySelector('[data-checkout-open]').hidden = shipping;
        section.querySelector('[data-checkout-done]').hidden = !shipping;
        root.querySelector('.mizzey-checkout__rest').hidden = !shipping;
        for (const closed of root.querySelectorAll('[data-checkout-closed]')) { closed.hidden = shipping; }
    };
    root.querySelector('[data-checkout-change]')?.addEventListener('click', (event) => {
        event.preventDefault();
        history.pushState({ step: 'address' }, '', event.currentTarget.href);
        state(false);
        form.querySelector('input:not([type="hidden"]), select')?.focus();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('[data-checkout-continue]');
        button.disabled = true;
        try {
            const answer = await fetch(local(form.action), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            const body = await answer.json();
            if (body.ok) {
                alert.hidden = true;
                history.pushState({ step: 'shipping' }, '', body.url);
                section.querySelector('[data-checkout-done-line]').textContent = body.line ?? '';
                state(true);
                // The steps after Address read the customer again, now holding this address.
                await reload(body.customer ?? {});
                return;
            }
            const names = Object.keys(body.errors ?? {});
            for (const name of names) { touched.add(name); show(name, body.errors[name]); }
            summary(body.summary || body.message);
        } catch {
            form.submit();
        } finally {
            button.disabled = false;
        }
    });

    // Back returns to the Address step as it was left, without sending it again.
    window.addEventListener('popstate', () => {
        state(new URL(location.href).searchParams.get('step') === 'shipping');
    });
}
