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

    const show = (name, message) => {
        const input = control(name);
        if (!(input instanceof HTMLElement)) { return; }
        const field = input.closest('.mizzey-field');
        const line = document.getElementById(`${input.id}-message`);
        field?.classList.toggle('is-error', Boolean(message));
        input.toggleAttribute('aria-invalid', Boolean(message));
        if (line) {
            line.dataset.hint ??= line.textContent;
            line.textContent = message || line.dataset.hint;
            line.className = message ? 'mizzey-field__message' : 'mizzey-field__helper';
        }
    };

    const rules = {
        full_name: (v) => v.trim() !== '',
        state: (v) => v !== '',
        city: (v) => v !== '',
        district: (v) => v.trim() !== '',
        address_1: (v) => v.trim() !== '',
        building: () => (control('building')?.value ?? '').trim() !== '',
        floor: (v) => villa() || v.trim() !== '',
        apartment: (v) => villa() || v.trim() !== '',
        phone: (v) => /^\d{10}$/.test(v.replace(/\s+/g, '')),
        email: (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()),
    };
    const messages = JSON.parse(root.dataset.messages || '{}');
    const check = (name) => {
        const input = control(name);
        if (!input || input.disabled || input.closest('[hidden]')) { return true; }
        const ok = rules[name](input.value ?? '');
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
    const district = (() => {
        const input = form.elements.district;
        const popup = form.querySelector('[data-checkout-popup]');
        const list = popup?.querySelector('[role="listbox"]');
        let active = -1;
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
                item.hidden = typed !== '' && !item.dataset.label.toLocaleLowerCase().includes(typed.toLocaleLowerCase());
                paint(item, typed);
            }
            move(-1);
        };
        const choose = (item) => {
            input.value = item.dataset.label ?? item.textContent;
            open(false);
            if (touched.has('district')) { check('district'); }
        };
        const fill = (entries) => {
            list.replaceChildren(...Object.entries(entries).map(([value, label], at) => {
                const item = document.createElement('li');
                item.className = 'mizzey-checkout__option';
                item.id = `${list.id}-${at}`;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', 'false');
                item.dataset.value = value;
                item.dataset.label = label;
                item.textContent = label;
                return item;
            }));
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
            const answer = await fetch(local('/wp-json/wc/store/v1/cart'), { credentials: 'same-origin', cache: 'no-store' });
            if (answer.ok && typeof store.receiveCart === 'function') { store.receiveCart({ ...(await answer.json()), ...customer }); return; }
        } catch { /* fall through to the store's own reload */ }
        store.invalidateResolutionForStore?.();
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
        }
        district.fill(lists.district);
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
            form.querySelector('[data-checkout-flat]').hidden = villa();
            form.querySelector('[data-checkout-villa]').hidden = !villa();
            const label = form.querySelector('label[for="mizzey-checkout-apartment"]');
            if (label) { label.textContent = office() ? messages.officeLabel : messages.apartmentLabel; }
            if (touched.has('apartment')) { check('apartment'); }
        }
        if (name === 'address_id') {
            const fresh = event.target.value === 'new';
            form.querySelector('[data-checkout-fields]').hidden = !fresh;
            for (const card of form.querySelectorAll('.mizzey-checkout__saved')) {
                card.classList.toggle('is-selected', card.contains(event.target));
            }
        }
    });

    const alert = form.querySelector('[data-checkout-alert]');
    const summary = (text, names) => {
        const line = alert.querySelector('[data-checkout-alert-text]');
        line.replaceChildren(text);
        for (const name of names) {
            const input = control(name);
            if (input?.id) {
                const link = document.createElement('a');
                link.href = `#${input.id}`;
                link.className = 'mizzey-checkout__alert-link';
                link.textContent = form.querySelector(`label[for="${input.id}"]`)?.textContent ?? name;
                link.addEventListener('click', (event) => { event.preventDefault(); input.focus(); });
                line.append(' ', link);
            }
        }
        alert.hidden = false;
        alert.focus();
    };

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
                form.closest('section').querySelector('.mizzey-checkout__number')?.classList.add('is-done');
                form.hidden = true;
                root.querySelector('.mizzey-checkout__rest').hidden = false;
                for (const closed of root.querySelectorAll('[data-checkout-closed]')) { closed.hidden = true; }
                // The steps after Address read the customer again, now holding this address.
                await reload(body.customer ?? {});
                return;
            }
            const names = Object.keys(body.errors ?? {});
            for (const name of names) { touched.add(name); show(name, body.errors[name]); }
            summary(body.summary || body.message, names);
        } catch {
            form.submit();
        } finally {
            button.disabled = false;
        }
    });

    // Back returns to the Address step as it was left, without sending it again.
    window.addEventListener('popstate', () => {
        const shipping = new URL(location.href).searchParams.get('step') === 'shipping';
        form.hidden = shipping;
        root.querySelector('.mizzey-checkout__rest').hidden = !shipping;
        for (const closed of root.querySelectorAll('[data-checkout-closed]')) { closed.hidden = shipping; }
    });
}
