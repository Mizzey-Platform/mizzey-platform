/**
 * ACCT-04: server-rendered answers in place; the same forms work without script. Started and stopped by the page layer
 * (navigation/README.md, "Page scripts"), on a full load and each time the page is reached in place (specs/071 FR-025).
 */
(window.inPlaceNavigation = window.inPlaceNavigation || []).push((navigation) => navigation.register('account-addresses', { selector: '.mizzey-addresses', mount: () => {
    let root = document.querySelector('.mizzey-addresses');
    // A page fetched in place is parsed with scripting off, so its <noscript> holds real controls (see parse).
    root.querySelectorAll('noscript').forEach((fallback) => fallback.remove());
    // Every listener goes, and no late answer is shown, once the page leaves.
    const visit = new AbortController();
    const { signal } = visit;
    let pending = false;
    let pointer = matchMedia('(hover: none)').matches; // A touch screen's first focus is no keyboard's.
    let locationRequest = null;
    let locationReady = Promise.resolve();
    // A part of the page the address points at (#main, the skip link) is the same view.
    const here = () => location.href.split('#')[0];
    let viewURL = here();
    const local = (href) => {
        const target = new URL(href, location.href);
        if (target.origin !== location.origin) { throw new Error('Cross-origin address request'); }
        return target;
    };
    const focus = (el) => el?.focus({ focusVisible: !pointer });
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
        const box = getComputedStyle(button.parentElement), own = getComputedStyle(button), width = button.offsetWidth, room = button.parentElement.clientWidth - parseFloat(box.paddingInlineStart) - parseFloat(box.paddingInlineEnd) + 0.5;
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
        return () => {
            button.replaceChildren(...resting);
            button.removeAttribute('aria-busy');
            button.style.minInlineSize = '';
        };
    };
    let restore = () => {};
    // Back to a page the browser kept while it was leaving for the checkout: the words return and the form can be sent again.
    let shown = () => {};
    addEventListener('pageshow', (event) => { if (event.persisted) { restore(); restore = () => {}; shown(); shown = () => {}; } }, { signal });
    const notices = () => {
        // Fetched markup is not mounted by the Interactivity API. The CSS life animation owns its clock and pauses.
        const life = root.querySelector('.mizzey-notice__life');
        const notice = life?.closest('.mizzey-addresses__notice');
        if (!notice) { return; }
        let ended = false;
        // A save puts the focus on it by itself, and a tap leaves :hover behind: a keyboard's focus holds it, and a
        // pointer only where the device hovers (components.css and account-addresses.css say the same).
        const leave = () => {
            const held = matchMedia('(hover: hover)').matches ? ':hover, :focus-visible, :has(:focus-visible)' : ':focus-visible, :has(:focus-visible)';
            if (!ended || notice.matches(held)) { return; }
            const had = notice.contains(document.activeElement);
            notice.remove();
            const title = had && document.querySelector('.mizzey-account__title');
            if (title) { title.tabIndex = -1; title.focus({ preventScroll: true, focusVisible: !pointer }); }
        };
        life.addEventListener('animationend', () => { ended = true; leave(); }, { once: true });
        // Its life ended while it was held: it leaves when the pointer or the focus goes, once the browser has moved both.
        notice.addEventListener('pointerleave', () => setTimeout(leave));
        notice.addEventListener('focusout', () => setTimeout(leave));
    };
    const close = async (dialog) => {
        if (!dialog?.open) { return; }
        const closed = new Promise((resolve) => dialog.addEventListener('close', resolve, { once: true }));
        const balanced = history.state?.mizzeyOverlay
            ? new Promise((resolve) => addEventListener('popstate', resolve, { once: true })) : Promise.resolve();
        // ui.js owns animated closing, reduced motion, and overlay-motion.js history/drag behavior.
        if (dialog.dispatchEvent(new Event('cancel', { cancelable: true }))) { dialog.close(); }
        await Promise.all([closed, balanced]);
    };
    const place = () => {
        const form = root.querySelector('.mizzey-addresses__form');
        if (form && !('addressState' in form.dataset)) {
            form.dataset.addressState = form.elements.state.value;
            form.dataset.addressCity = form.elements.city.value;
        }
        const villa = root.querySelector('[name="place"]')?.value === 'villa';
        for (const name of ['floor', 'apartment']) {
            const field = root.querySelector(`[data-field="${name}"]`);
            if (!field) { continue; }
            field.hidden = villa;
            field.querySelector('input').disabled = villa;
            field.querySelector('input').required = !villa;
            const optional = field.querySelector('.mizzey-addresses__optional');
            if (optional) { optional.hidden = !villa; }
        }
    };
    const refreshLocations = async (form, changed) => {
        if (pending && !locationRequest) { return; }
        locationRequest?.abort();
        const request = new AbortController();
        locationRequest = request;
        pending = true;
        const payload = new FormData(form);
        const before = form.elements.district?.value;
        payload.set('mizzey_address_refresh', '1');
        if (changed !== 'district') { payload.set('district', ''); }
        if (changed === 'state') { payload.set('city', ''); }
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const answer = await fetch(local(form.action), { method: 'POST', body: payload, credentials: 'same-origin',
                mode: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal });
            const result = await answer.json();
            const next = parse(result.html);
            if (next?.querySelector('.mizzey-addresses__error')) {
                form.elements[changed].value = { state: form.dataset.addressState, city: form.dataset.addressCity }[changed] ?? '';
                form.elements[changed].dispatchEvent(new Event('mizzey-picker-sync'));
                failure(form, next.querySelector('.mizzey-addresses__error').textContent);
                return;
            }
            if (!answer.ok || !next?.querySelector('[data-field="city"]')) { throw new Error('Location choices unavailable'); }
            if (request !== locationRequest) { return; }
            // "My area is not listed" swaps only the district for a typed field.
            for (const name of changed === 'district' ? ['district'] : ['city', 'district']) {
                if (name === changed && changed !== 'district') { continue; }
                // Typed by hand while the new city's list was on its way: it stays.
                if (changed === 'city' && form.elements.district?.matches('[data-picker-typed]') && form.elements.district.value !== before) { continue; }
                root.querySelector(`[data-field="${name}"]`).replaceWith(next.querySelector(`[data-field="${name}"]`));
            }
            if (changed === 'district') { form.elements.district?.focus(); }
            form.dataset.addressState = form.elements.state.value;
            form.dataset.addressCity = form.elements.city.value;
        } catch (error) {
            if (error.name !== 'AbortError' && request === locationRequest) {
                form.elements[changed].value = { state: form.dataset.addressState, city: form.dataset.addressCity }[changed] ?? '';
                form.elements[changed].dispatchEvent(new Event('mizzey-picker-sync'));
                failure(form);
            }
        } finally {
            if (request === locationRequest) {
                locationRequest = null;
                submit.disabled = false;
                form.removeAttribute('aria-busy');
                pending = false;
            }
        }
    };
    const fold = async (element, step = 5) => {
        if (!element || matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
        const tokens = getComputedStyle(document.documentElement);
        const animation = element.animate([
            { blockSize: `${element.getBoundingClientRect().height}px` }, { blockSize: '0' }
        ], { duration: parseFloat(tokens.getPropertyValue(`--mizzey-motion-duration-${step}`)),
            easing: tokens.getPropertyValue('--mizzey-motion-easing-out').trim() });
        element.style.overflow = 'hidden';
        try { await animation.finished; }
        finally { animation.cancel(); element.style.removeProperty('overflow'); }
    };
    // Motion 4.5 (C1-Motion-Moments, address saved), after the form has folded (0 to 450 ms): the list opens a gap
    // where the card belongs (to 900), the card drops into it (to 1,300), the notice arrives (to 1,600), and the
    // "Saved" tick fades 2 seconds later. Reduced motion: simply the final state, the tick kept.
    const SAVED_TICK_HOLD = 2000; // ms, board 4.5: the "Saved" tick fades after 2 seconds.
    const arrive = () => {
        const card = root.querySelector('[data-address-saved]');
        if (!card || matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
        const tokens = getComputedStyle(document.documentElement);
        const time = (step) => parseFloat(tokens.getPropertyValue(`--mizzey-motion-duration-${step}`));
        const easing = tokens.getPropertyValue('--mizzey-motion-easing-out').trim();
        const gap = time(7);
        const drop = time('account-drop');
        card.style.animation = 'none';
        card.animate([
            { blockSize: '0px', overflow: 'hidden', opacity: 0 },
            { blockSize: `${card.getBoundingClientRect().height}px`, overflow: 'hidden', opacity: 0 }
        ], { duration: gap, easing });
        card.animate([
            { opacity: 0, transform: `translateY(calc(${tokens.getPropertyValue('--mizzey-space-4').trim()} * -1))` },
            { opacity: 1, transform: 'none' }
        ], { duration: drop, delay: gap, easing, fill: 'backwards' });
        const notice = root.querySelector('.mizzey-addresses__notice');
        notice?.animate([{ opacity: 0 }, { opacity: 1 }],
            { duration: time('account-card'), delay: gap + drop, easing, fill: 'backwards' });
        // Its life starts once it is fully shown.
        const life = notice?.querySelector('.mizzey-notice__life');
        if (life) { life.style.animationDelay = `${gap + drop + time('account-card')}ms`; }
        const tick = card.querySelector('.mizzey-addresses__saved');
        tick?.animate([{ opacity: 1 }, { opacity: 0 }],
            { duration: time(7), delay: gap + drop + time('account-card') + SAVED_TICK_HOLD, easing, fill: 'forwards' })
            .finished.then(() => { tick.hidden = true; }, () => {});
    };
    const show = (next, title) => {
        root.replaceWith(next);
        root = next;
        if (pointer) { root.dataset.pointer = ''; }
        const heading = document.querySelector('.mizzey-account__title');
        heading.textContent = title || root.dataset.title;
        document.title = root.dataset.documentTitle;
        heading.tabIndex = -1;
        const crumb = document.querySelector('.mizzey-account__crumbs > [aria-current="page"]');
        if (crumb) { crumb.textContent = heading.textContent; }
        place();
        notices();
        arrive();
        // The address pickers draw their text boxes now, so a wrong governorate is focused in its picker.
        window.mizzeyPicker?.scan(root);
        focus(root.querySelector('[aria-invalid="true"]') || root.querySelector('.mizzey-addresses__notice, .mizzey-addresses__error') || heading);
    };
    const parse = (html) => {
        // DOMParser parses with scripting off, so <noscript> holds real controls; this page runs script.
        const next = new DOMParser().parseFromString(html, 'text/html').querySelector('.mizzey-addresses');
        next?.querySelectorAll('noscript').forEach((fallback) => fallback.remove());
        return next;
    };
    const failure = (form, text = root.dataset.failure) => {
        let message = (form || root).querySelector('.mizzey-addresses__request-error');
        if (!message) {
            message = document.createElement('p');
            message.className = 'mizzey-addresses__request-error';
            message.setAttribute('role', 'alert');
            root.prepend(message);
        }
        message.textContent = text;
        message.hidden = false;
        message.tabIndex = -1;
        focus(message);
    };
    const navigate = async (href, push = true, link = null) => {
        if (pending) { return; }
        pending = true;
        // The pressed link waits as pressed until the form is here, and a slow answer shows the store's loading line
        // (specs/071 FR-022, FR-023).
        const html = document.documentElement;
        let drawn = false;
        const line = setTimeout(() => {
            drawn = !html.classList.contains('mizzey-nav');
            html.classList.add('mizzey-nav');
        }, 300);
        link?.setAttribute('aria-busy', 'true');
        try {
            const target = local(href);
            const answer = await fetch(target, { credentials: 'same-origin', mode: 'same-origin', cache: 'no-store', signal });
            const next = parse(await answer.text());
            if (signal.aborted) { return; }
            // Another page answered (the sign-in, once the session has ended): it loads in full, and nothing private stays.
            if (answer.ok && !next) { location.assign(target); return; }
            if (!next) { throw new Error('Address view unavailable'); }
            if (push) { history.pushState({ ...history.state, mizzeyAddresses: true }, '', target); }
            viewURL = here();
            show(next);
        } catch (error) {
            if (!signal.aborted) { failure(); }
        } finally {
            pending = false;
            clearTimeout(line);
            link?.removeAttribute('aria-busy');
            // Only the line drawn here, and not while the page layer is loading and shows it: it ends as every other does
            // (base.css), and a change that starts meanwhile takes it over.
            const ours = () => html.dataset.navigationState !== 'loading';
            if (drawn && ours()) {
                html.classList.add('mizzey-nav-done');
                setTimeout(() => ours() && html.classList.contains('mizzey-nav-done') && html.classList.remove('mizzey-nav', 'mizzey-nav-done'), 450);
            }
        }
    };
    document.addEventListener('pointerdown', () => { pointer = true; root.dataset.pointer = ''; }, { capture: true, signal });
    document.addEventListener('keydown', (event) => {
        // A touch screen's own keyboard, its Go and Enter too, is not keyboard use: only Tab leaves a field by the keys.
        if (matchMedia('(hover: none)').matches && event.key !== 'Tab' && event.target.matches?.('input, select, textarea')) { return; }
        pointer = false;
        delete root.dataset.pointer;
    }, { capture: true, signal });
    // A refused field put right loses its error at once, as the sign-in card's do (account.js); a new one waits for Save.
    const passes = (field) => field.checkValidity() && (!field.required || field.value.trim())
        && (field.name !== 'phone' || /^1[0125]\d{8}$/.test(field.value.replace(/\D/g, '').replace(/^(00)?20|^0/, '')));
    const corrected = ({ target }) => {
        if (!root.contains(target) || !target.name || target.getAttribute('aria-invalid') !== 'true' || !passes(target)) { return; }
        const field = target.closest('.mizzey-field');
        const line = field.querySelector('.mizzey-field__message');
        field.classList.remove('is-error', 'mizzey-field--status');
        field.querySelector('.mizzey-field__status')?.remove();
        target.removeAttribute('aria-invalid');
        if (!line) { return; }
        line.className = 'mizzey-field__helper';
        line.removeAttribute('role');
        line.textContent = line.dataset.helper || '';
    };
    document.addEventListener('input', corrected, { signal });
    document.addEventListener('change', corrected, { signal });
    document.addEventListener('input', (event) => {
        if (root.contains(event.target) && event.target.matches('input[name="city"]')) {
            const district = event.target.form.elements.district;
            if (district instanceof HTMLInputElement) {
                district.disabled = !event.target.value.trim();
                const hint = district.closest('.mizzey-field').querySelector('.mizzey-field__helper');
                if (hint) { hint.textContent = district.disabled ? hint.dataset.parentHint : ''; }
            }
        }
    }, { signal });
    document.addEventListener('change', (event) => {
        if (root.contains(event.target) && event.target.name === 'place') { place(); }
        if (root.contains(event.target) && event.target.matches('select') && ['state', 'city'].includes(event.target.name)) {
            locationReady = refreshLocations(event.target.form, event.target.name);
        }
        if (root.contains(event.target) && event.target.matches('select[name="district"]') && event.target.value === '__unlisted') {
            locationReady = refreshLocations(event.target.form, 'district');
        }
    }, { signal });
    document.addEventListener('click', (event) => {
        const control = event.target.closest('.mizzey-notice__close');
        if (!control || !root.contains(control)) { return; }
        // Also own initial markup, before its mounted Interactivity action can remove just the inner notice.
        event.preventDefault();
        event.stopImmediatePropagation();
        const notice = control.closest('.mizzey-addresses__notice');
        const heldFocus = notice.contains(document.activeElement);
        notice.remove();
        if (heldFocus) { focus(root.querySelector('[data-address-nav]')); }
    }, { capture: true, signal });
    // The section's own link while a form is open: the form is this script's view of the same page, so the page layer
    // takes the list for the page shown and would only scroll. A link in a menu loads the list in full, which closes it.
    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || root.contains(link) || link.href !== local(root.dataset.bookUrl).href || link.href === here()
            || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        event.preventDefault();
        if (link.closest('.mizzey-account-nav')) { navigate(link.href); } else { location.assign(link.href); }
    }, { capture: true, signal });
    document.addEventListener('click', async (event) => {
        const control = event.target.closest('a, button');
        if (!control || !root.contains(control) || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        const dialog = control.closest('dialog');
        if (control.hasAttribute('data-address-close') || (dialog && control.hasAttribute('data-address-keep'))) {
            event.preventDefault();
            await close(dialog);
            return;
        }
        // From a district typed by hand back to the list, opened.
        if (control.hasAttribute('data-address-listed')) {
            event.preventDefault();
            const { form } = control;
            const field = form.elements.district, typed = field.value, box = field.closest('[data-field]');
            field.value = '';
            await (locationReady = refreshLocations(form, 'district'));
            // The list did not come: what was typed stays.
            if (field.isConnected) { field.value = typed; return; }
            window.mizzeyPicker?.scan(root);
            const list = form.elements.district?.closest('[data-field]');
            document.getElementById(`${form.elements.district?.id}-search`)?.dispatchEvent(new Event('mizzey-picker-open'));
            // Closed without a choice (the picker marks one before it closes): the typed district is back as it was.
            list?.querySelector('dialog')?.addEventListener('close', () => {
                if (!list.isConnected || list.querySelector('.is-chosen')) { return; }
                const held = list.contains(document.activeElement);
                field.value = typed;
                list.replaceWith(box);
                if (held) { focus(field); }
            }, { once: true });
            return;
        }
        if (control.hasAttribute('data-address-delete')) {
            event.preventDefault();
            if (pending) { return; }
            const modal = document.getElementById(control.getAttribute('aria-controls'));
            modal.classList.toggle('mizzey-overlay--dialog', matchMedia('(min-width: 1024px)').matches);
            modal.classList.toggle('mizzey-overlay--sheet', !matchMedia('(min-width: 1024px)').matches);
            // focus() on an already focused link retains its old keyboard ring in Chromium.
            if (pointer && control.matches(':focus-visible')) { control.blur(); }
            control.focus({ preventScroll: true, focusVisible: false });
            modal.showModal();
            return;
        }
        if (control.hasAttribute('data-address-nav') || control.hasAttribute('data-address-keep')) {
            event.preventDefault();
            navigate(control.href, true, control);
        }
    }, { signal });
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.matches('[data-address-form]') || !root.contains(form)) { return; }
        event.preventDefault();
        await locationReady;
        if (pending) { return; }
        pending = true;
        const submit = form.querySelector('[type="submit"]');
        const payload = new FormData(form);
        // A second press is ignored (pending) rather than refused by a disabled button, so the focus stays on it.
        restore = waiting(submit);
        form.setAttribute('aria-busy', 'true');
        let leaving = false;
        try {
            const answer = await fetch(local(form.action), { method: 'POST', body: payload, credentials: 'same-origin',
                mode: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            const result = await answer.json();
            if (signal.aborted) { return; }
            // An address opened from the checkout goes back to its Address step once saved.
            // It stays busy while the next page loads, so a second press sends nothing.
            if (result.ok && typeof result.return === 'string') {
                leaving = true;
                shown = () => { form.removeAttribute('aria-busy'); pending = false; };
                location.assign(local(result.return));
                return;
            }
            const next = typeof result.html === 'string' ? parse(result.html) : null;
            if (!next) { throw new Error('Address answer unavailable'); }
            const dialog = form.closest('dialog');
            if (!result.ok && !result.missing && dialog) {
                const message = form.querySelector('.mizzey-addresses__request-error');
                message.textContent = next.querySelector('.mizzey-addresses__error')?.textContent || root.dataset.failure;
                message.hidden = false;
                message.tabIndex = -1;
                focus(message);
                return;
            }
            await close(dialog);
            if (result.ok || result.missing) {
                // Back reopens the form through GET with its saved values; it never repeats the POST.
                const deleting = payload.get('mizzey_address_action') === 'delete';
                const leaving = deleting ? root.querySelector(`[data-address-id="${payload.get('address_id')}"]`) : form;
                await fold(leaving, deleting ? 5 : 7);
                if (signal.aborted) { return; }
                const target = local(result.url);
                history[target.href === here() ? 'replaceState' : 'pushState']({ ...history.state, mizzeyAddresses: true }, '', target);
                viewURL = here();
            }
            show(next, result.title);
            document.title = result.document_title || document.title;
        } catch (error) {
            failure(form);
        } finally {
            if (!leaving) {
                restore();
                restore = () => {};
                form.removeAttribute('aria-busy');
                pending = false;
            }
        }
    }, { signal });
    // A page the store's in-place navigation is bringing (Back to another section) belongs to it: it says so in its own
    // listener, so this one looks after every listener of the event has run, as account.js does.
    addEventListener('popstate', () => setTimeout(() => {
        if (signal.aborted || document.documentElement.dataset.navigationState === 'loading') { return; }
        // overlay-motion owns its own history entries; those keep the same URL.
        if (here() !== viewURL && !root.querySelector('dialog[open]') && !history.state?.mizzeyOverlay) {
            // The entry has the key of the page shown, so the page layer took it for a window's and stopped nothing.
            if (navigation.halt?.()) { location.reload(); } else { navigate(location.href, false); }
        }
    }), { signal });
    place();
    notices();
    focus(root.querySelector('[aria-invalid="true"], .mizzey-addresses__notice'));
    return () => {
        visit.abort();
        locationRequest?.abort();
    };
} }));
