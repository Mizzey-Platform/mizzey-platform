/**
 * The address picker (owner ruling, 14 December 2026; C1 rows 7 and 8): the governorate, the city and the district are
 * one field over a searched list. The field opens it (a press, Enter, Space, an arrow, or a letter, which starts the
 * search); the list is under the field on a desk and a bottom sheet under 1024. The search in it is the combobox: type
 * to narrow, by the English or the Arabic name, the arrow keys, Enter, Escape.
 *
 * The server prints the list's frame (address_picker_popup() in inc/components.php). A `select[data-picker]` stays the
 * form's field and its no-script fallback: the picker draws its field before it, hides it, and writes the choice back
 * with a change event, so the page's own handlers work as they did. An `input[data-picker]` (the checkout's district,
 * typed without script) has its options printed; the page hears `mizzey-picker-choose`.
 */
(() => {
    // Search ignores case, accents and the Arabic letter forms a shopper may type either way (alef, ta marbuta, ya).
    const fold = (text) => String(text ?? '').normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u065f\u0670]/g, '')
        .replace(/[\u0622\u0623\u0625]/g, '\u0627').replace(/\u0629/g, '\u0647').replace(/\u0649/g, '\u064a')
        .toLocaleLowerCase().trim();

    const attribute = (node, name, value) => { if (value) { node.setAttribute(name, value); } else { node.removeAttribute(name); } };
    const desk = matchMedia('(min-width: 1024px)');

    // One row of a list, for a select's own list and for the checkout's district.
    const row = (list, at, value, label, search) => {
        const item = document.createElement('li');
        item.className = 'mizzey-picker__option';
        item.id = `${list.id}-${at}`;
        item.setAttribute('role', 'option');
        item.dataset.value = value;
        item.dataset.search = search ?? '';
        if (value === '__unlisted') { item.dataset.unlisted = ''; item.classList.add('mizzey-picker__option--unlisted'); }
        item.textContent = label;
        return item;
    };

    const picker = (input, write) => {
        const box = input.closest('.mizzey-picker');
        const popup = box?.querySelector('dialog');
        if (!popup || input.dataset.pickerReady) { return; }
        input.dataset.pickerReady = '1';
        const list = popup.querySelector('ul');
        const search = popup.querySelector('input');
        const none = popup.querySelector('[data-none]');
        let active = -1;
        const all = () => [...list.children];
        const chosen = () => list.querySelector('.is-chosen');
        const options = () => all().filter((item) => !item.hidden);
        const label = (item) => (item.dataset.label ??= item.textContent);
        const named = (item) => fold(`${label(item)}|${item.dataset.search ?? ''}`);
        const move = (index) => {
            const items = options();
            items.forEach((item, at) => item.setAttribute('aria-selected', String(at === index)));
            active = index;
            search.setAttribute('aria-activedescendant', items[index]?.id ?? '');
            items[index]?.scrollIntoView({ block: 'nearest' });
        };
        const paint = (item, typed) => {
            const name = label(item);
            // An Arabic name shows whole: a regular mark inside the bold name breaks the joining of its letters
            // (WebKit draws them apart), so the typed-part weight of the board is kept for Latin names only, by the
            // owner's rule that Arabic is drawn for sense. The match itself is unchanged.
            const at = typed === '' || /[\u0600-\u06ff]/.test(name) ? -1 : name.toLocaleLowerCase().indexOf(typed.toLocaleLowerCase());
            if (at < 0) { item.replaceChildren(name); return; }
            // One box for the row, whose parts would else stand its gap apart, not a word space.
            const words = document.createElement('span');
            const mark = document.createElement('mark');
            mark.append(name.slice(at, at + typed.length));
            words.append(name.slice(0, at), mark, name.slice(at + typed.length));
            item.replaceChildren(words);
        };
        const filter = () => {
            const typed = search.value.trim();
            let found;
            for (const item of all()) {
                const unlisted = 'unlisted' in item.dataset;
                item.hidden = !unlisted && !named(item).includes(fold(typed));
                if (!unlisted && !item.hidden) { found = true; }
                paint(item, unlisted ? '' : typed);
            }
            none.textContent = found ? '' : none.dataset.none;
            list.classList.toggle('is-typed', typed !== '');
            move(-1);
        };
        const open = () => {
            if (input.disabled || popup.open) { return; }
            search.value = '';
            filter();
            popup.className = `mizzey-picker__popup${desk.matches ? '' : ' mizzey-overlay mizzey-overlay--sheet'}`;
            input.setAttribute('aria-expanded', 'true');
            // The dialog gives the focus back to what held it: the field, which a tap in Safari may not have focused.
            input.focus();
            if (desk.matches) {
                popup.show();
                search.focus();
                // Opened on a choice, the choice is under the arrow keys.
                move(options().indexOf(chosen()));
            } else {
                popup.showModal();
                // Not the search: no keyboard rises over the sheet until the shopper wants it.
                popup.firstElementChild.focus();
                chosen()?.scrollIntoView({ block: 'nearest' });
                // The sheet above the phone's keyboard, in one place while it is typed in. It works without, too.
                import('mizzey-theme/address-sheet').then(({ stand }) => stand(popup), () => {});
            }
        };
        // ui.js answers a cancel of the sheet with its way out; the list on a desk just closes.
        const close = () => {
            if (popup.open && popup.dispatchEvent(new Event('cancel', { cancelable: true }))) { popup.close(); }
            input.setAttribute('aria-expanded', 'false');
        };
        const choose = (item) => {
            const unlisted = 'unlisted' in item.dataset;
            if (!unlisted || write) {
                chosen()?.classList.remove('is-chosen');
                item.classList.add('is-chosen');
            }
            input.value = unlisted ? search.value.trim() : label(item);
            const tell = () => {
                const value = item.dataset.value ?? '';
                write?.(value);
                input.dispatchEvent(new CustomEvent('mizzey-picker-choose', { bubbles: true, detail: { value, unlisted } }));
            };
            close();
            // The account draws a typed district in this field's place: the sheet leaves first.
            if (unlisted && write && popup.open) { popup.addEventListener('close', tell, { once: true }); } else { tell(); }
        };
        // A district typed by hand ("My area is not listed", data-picker-typed) is a plain text box: no list opens.
        const typed = () => input.hasAttribute('data-picker-typed');
        const mode = () => {
            input.readOnly = !typed();
            input.placeholder = (typed() ? input.dataset.type : input.dataset.choose) ?? input.placeholder;
            const says = { role: 'combobox', 'aria-haspopup': 'dialog', 'aria-controls': popup.id, 'aria-expanded': String(popup.open) };
            for (const name in says) { attribute(input, name, typed() ? '' : says[name]); }
        };
        mode();
        new MutationObserver(mode).observe(input, { attributeFilter: ['data-picker-typed'] });
        box.querySelector('.mizzey-picker__back')?.addEventListener('click', () => box.querySelector('[type="checkbox"]')?.click());
        // The page asks for the whole list again (the shopper went back to it from a typed district).
        input.addEventListener('mizzey-picker-open', open);
        // A press on the field while its list is open closes it, and does not blur the search first.
        input.addEventListener('mousedown', (event) => { if (popup.open) { event.preventDefault(); } });
        input.addEventListener('click', () => { if (popup.open) { close(); } else if (!typed()) { open(); } });
        input.addEventListener('keydown', (event) => {
            const { key } = event;
            if (typed() || event.ctrlKey || event.metaKey || event.altKey || (key.length > 1 && !/^(Enter|Arrow(Up|Down))$/.test(key))) { return; }
            open();
            // A letter goes on into the search, which has the focus now.
            if (key.length > 1 || key === ' ') { event.preventDefault(); } else { search.focus(); }
        });
        search.addEventListener('input', filter);
        // The search is the picker's own: the form hears nothing from it.
        for (const name of ['input', 'change']) { popup.addEventListener(name, (event) => event.stopPropagation()); }
        popup.addEventListener('keydown', (event) => {
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (step) {
                search.focus();
                const items = options();
                move((Math.max(active, step < 0 ? 0 : -1) + step + items.length) % items.length);
            } else if (event.key === 'Enter' && event.target === search) {
                const words = fold(search.value);
                const item = options()[active] ?? all().find((one) => words && named(one).split('|').includes(words));
                if (item) { choose(item); }
            } else if (event.key === 'Escape') { close(); } else { return; }
            event.preventDefault();
        });
        // A press on an option must not blur the search first.
        popup.addEventListener('mousedown', (event) => { if (event.target !== search) { event.preventDefault(); } });
        popup.addEventListener('click', (event) => {
            const item = event.target.closest('[role="option"]');
            if (item) { choose(item); } else if (event.target.closest('button') || (event.target === popup && !desk.matches)) { close(); }
        });
        popup.addEventListener('focusout', (event) => { if (popup.open && !popup.matches(':modal') && !popup.contains(event.relatedTarget)) { close(); } });
        popup.addEventListener('close', mode);
        // A list that arrives while the shopper searches is narrowed by the same words, and stays open.
        new MutationObserver(filter).observe(list, { childList: true });
    };

    // A select's picker: its field takes the label, the list follows the select's options (a refresh that writes new
    // options is read again), and a choice goes back into the select with the change the page listens for.
    const enhance = (select) => {
        const list = document.getElementById(`${select.id}-list`);
        if (!list || select.dataset.pickerReady) { return; }
        select.dataset.pickerReady = '1';
        const input = document.createElement('input');
        input.type = 'text';
        input.className = `${select.className} mizzey-picker__control`;
        input.id = `${select.id}-search`;
        input.autocomplete = 'off';
        for (const item of select.labels) { item.htmlFor = input.id; }
        const focused = document.activeElement === select;
        select.before(input);
        select.classList.add('mizzey-picker__native');
        select.tabIndex = -1;
        const sync = () => {
            const options = [...select.options];
            list.replaceChildren(...options.filter((option) => option.value !== '').map((option, at) => {
                const item = row(list, at, option.value, option.text, option.dataset.search);
                item.classList.toggle('is-chosen', option.selected);
                return item;
            }));
            input.placeholder = options.find((option) => option.value === '')?.text ?? '';
            input.disabled = select.disabled;
            input.value = select.value === '' ? '' : select.selectedOptions[0]?.text ?? '';
            for (const name of ['aria-invalid', 'aria-describedby']) { attribute(input, name, select.getAttribute(name)); }
            attribute(input, 'aria-required', select.required ? 'true' : '');
        };
        sync();
        picker(input, (value) => {
            if (select.value === value) { return; }
            select.value = value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        new MutationObserver(sync).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'required', 'aria-invalid', 'aria-describedby'] });
        // Something else that sets the select (the browser's autofill, a script) is shown too; sync sends no event.
        for (const name of ['mizzey-picker-sync', 'change', 'input']) { select.addEventListener(name, sync); }
        if (focused) { input.focus(); }
    };

    const scan = (root = document) => {
        for (const select of root.querySelectorAll('select[data-picker]')) { enhance(select); }
        for (const input of root.querySelectorAll('input[data-picker]')) { picker(input); }
    };
    window.mizzeyPicker = { scan, fold, row };
    scan();
    // The account's form draws the city and the district again when the governorate or the city changes.
    new MutationObserver(() => scan()).observe(document.body, { childList: true, subtree: true });
})();
