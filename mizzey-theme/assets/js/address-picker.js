/**
 * The address picker (owner ruling, 14 December 2026): the governorate, the city and the district are one search box
 * over a list, in the combobox pattern (a text box, its listbox, the arrow keys, Enter, Escape). Type to narrow, by
 * the English or the Arabic name; the typed part shows regular and the rest bold; the chosen one is marked.
 *
 * Two kinds share it. A `select[data-picker]` stays the form's field and its no-script fallback: the picker draws a
 * text box before it, hides it, and writes the choice back with a change event, so the page's own handlers (the
 * reset of the city and the district, the refresh of their lists) work as they did. An `input[data-picker]` (the
 * checkout's district, typed without script) keeps its own list; the page hears `mizzey-picker-choose`.
 */
(() => {
    // Search ignores case, accents and the Arabic letter forms a shopper may type either way (alef, ta marbuta, ya).
    const fold = (text) => String(text ?? '').normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u065f\u0670]/g, '')
        .replace(/[\u0622\u0623\u0625]/g, '\u0627').replace(/\u0629/g, '\u0647').replace(/\u0649/g, '\u064a')
        .toLocaleLowerCase().trim();

    const picker = (input, handlers = {}) => {
        const box = input.closest('.mizzey-picker');
        const popup = box?.querySelector('.mizzey-picker__popup');
        const list = popup?.querySelector('[role="listbox"]');
        if (!list || input.dataset.pickerReady) { return; }
        input.dataset.pickerReady = '1';
        let active = -1;
        const all = () => [...list.querySelectorAll('[role="option"]')];
        const options = () => all().filter((item) => !item.hidden);
        const label = (item) => (item.dataset.label ??= item.textContent);
        const chosen = () => all().find((item) => item.classList.contains('is-chosen'));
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
        const open = (yes) => {
            popup.hidden = !yes;
            input.setAttribute('aria-expanded', String(yes));
            if (!yes) { move(-1); return; }
            // Opened on a choice, the whole list shows with the choice under the arrow keys.
            const at = options().indexOf(chosen());
            if (at >= 0) { move(at); }
        };
        const paint = (item, typed) => {
            const name = label(item);
            // An Arabic name shows whole: a regular mark inside the bold name breaks the joining of its letters
            // (WebKit draws them apart), so the typed-part weight of the board is kept for Latin names only, by the
            // owner's rule that Arabic is drawn for sense. The match itself is unchanged.
            if (/[\u0600-\u06ff]/.test(name)) { item.replaceChildren(name); return; }
            const at = typed === '' ? -1 : name.toLocaleLowerCase().indexOf(typed.toLocaleLowerCase());
            if (at < 0) { item.replaceChildren(name); return; }
            const mark = document.createElement('mark');
            mark.textContent = name.slice(at, at + typed.length);
            item.replaceChildren(name.slice(0, at), mark, name.slice(at + typed.length));
        };
        const filter = (whole) => {
            const current = chosen();
            const typed = whole || (current && label(current) === input.value) ? '' : input.value.trim();
            const folded = fold(typed);
            for (const item of all()) {
                const unlisted = 'unlisted' in item.dataset;
                item.hidden = !unlisted && folded !== '' && !fold(`${label(item)} ${item.dataset.search ?? ''}`).includes(folded);
                paint(item, unlisted ? '' : typed);
            }
            list.classList.toggle('is-typed', folded !== '');
            move(-1);
        };
        const choose = (item) => {
            const unlisted = 'unlisted' in item.dataset;
            if (!unlisted || handlers.keep) {
                for (const other of all()) { other.classList.toggle('is-chosen', other === item); }
            }
            if (!unlisted || handlers.keep) { input.value = label(item); }
            open(false);
            if (unlisted) { input.focus(); }
            handlers.choose?.(item);
            input.dispatchEvent(new CustomEvent('mizzey-picker-choose', { bubbles: true, detail: { value: item.dataset.value ?? '', unlisted } }));
        };
        // A district typed by hand ("My area is not listed", data-picker-typed) is a plain text box: no list opens.
        const typed = () => input.hasAttribute('data-picker-typed');
        input.addEventListener('input', () => { if (typed()) { return; } filter(false); open(options().length > 0); });
        // The page asks for the whole list again (the shopper unticked "not listed").
        input.addEventListener('mizzey-picker-open', () => { filter(true); open(options().length > 0); });
        input.addEventListener('click', () => {
            if (typed() || input.getAttribute('aria-expanded') === 'true') { return; }
            filter(false);
            open(options().length > 0);
        });
        input.addEventListener('keydown', (event) => {
            if (typed()) { return; }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const step = event.key === 'ArrowDown' ? 1 : -1;
                if (popup.hidden) {
                    filter(false);
                    open(options().length > 0);
                    // Opened on a choice, the choice is active; with none, the first (ArrowDown) or the last (ArrowUp).
                    if (active >= 0 || popup.hidden) { return; }
                }
                const items = options();
                const from = active < 0 && step < 0 ? 0 : active;
                move(items.length ? (from + step + items.length) % items.length : -1);
            } else if (event.key === 'Enter' && !popup.hidden && options()[active]) {
                event.preventDefault();
                choose(options()[active]);
            } else if (event.key === 'Enter' && handlers.leave && (!popup.hidden || handlers.stale?.())) {
                // Typed words and nothing active: Enter settles them as leaving the box does (an exact name is the
                // choice, anything else goes back to it) and does not send the form with the old choice.
                event.preventDefault();
                open(false);
                handlers.leave();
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
        input.addEventListener('blur', () => { open(false); handlers.leave?.(); });
        return { all, label, chosen, choose, filter, open, options };
    };

    // A select's picker: the text box takes the label, the list follows the select's options (a refresh that writes
    // new options is read again), and a choice goes back into the select with the change the page listens for.
    const enhance = (select) => {
        const box = select.closest('.mizzey-picker');
        const frame = select.parentElement;
        if (!box || select.dataset.pickerReady || !frame) { return; }
        select.dataset.pickerReady = '1';
        const input = document.createElement('input');
        input.type = 'text';
        input.className = `${select.className} mizzey-picker__control`.trim();
        input.id = `${select.id}-search`;
        input.autocomplete = 'off';
        const labels = [...document.querySelectorAll(`label[for="${CSS.escape(select.id)}"]`)];
        for (const [name, value] of Object.entries({ role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': `${select.id}-list` })) { input.setAttribute(name, value); }
        const popup = document.createElement('div');
        popup.className = 'mizzey-picker__popup';
        popup.hidden = true;
        const list = document.createElement('ul');
        list.className = 'mizzey-picker__options';
        list.id = `${select.id}-list`;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', labels[0]?.textContent.trim() ?? '');
        popup.append(list);
        for (const item of labels) { item.htmlFor = input.id; }
        frame.insertBefore(input, select);
        frame.append(popup);
        const focused = document.activeElement === select;
        select.classList.add('mizzey-picker__native');
        select.tabIndex = -1;
        let ui;
        const shown = () => (select.value === '' ? '' : select.selectedOptions[0]?.text ?? '');
        // typing: the select changed under a shopper typing in the box (a list that arrived mid-typing, a mark of
        // error), so the typed words and the open list stay.
        const sync = (typing = false) => {
            const items = [...select.options].filter((option) => option.value !== '').map((option, at) => {
                const item = document.createElement('li');
                item.className = 'mizzey-picker__option';
                item.id = `${list.id}-${at}`;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', 'false');
                item.dataset.value = option.value;
                item.dataset.label = option.text;
                if (option.dataset.search) { item.dataset.search = option.dataset.search; }
                if (option.value === '__unlisted') { item.dataset.unlisted = ''; item.classList.add('mizzey-picker__option--unlisted'); }
                item.classList.toggle('is-chosen', option.selected);
                item.textContent = option.text;
                return item;
            });
            list.replaceChildren(...items);
            const empty = [...select.options].find((option) => option.value === '');
            input.placeholder = empty?.text ?? '';
            input.disabled = select.disabled;
            for (const name of ['aria-invalid', 'aria-describedby']) {
                if (select.hasAttribute(name)) { input.setAttribute(name, select.getAttribute(name)); } else { input.removeAttribute(name); }
            }
            if (select.required) { input.setAttribute('aria-required', 'true'); } else { input.removeAttribute('aria-required'); }
            if (typing && ui) {
                const expanded = input.getAttribute('aria-expanded') === 'true';
                ui.filter(false);
                // Open, or typed words that found nothing in the old list: the new list shows what they match.
                if (expanded || input.value !== shown()) { ui.open(ui.options().length > 0); }
                return;
            }
            input.value = shown();
            if (input.getAttribute('aria-expanded') === 'true') { input.setAttribute('aria-expanded', 'false'); popup.hidden = true; }
        };
        const write = (value) => {
            if (select.value === value) { sync(); return; }
            select.value = value;
            sync();
            select.dispatchEvent(new Event('change', { bubbles: true }));
        };
        sync();
        ui = picker(input, {
            keep: true,
            choose: (item) => write(item.dataset.value ?? ''),
            stale: () => input.value !== shown(),
            // Left with words that name a choice exactly, that is the choice; anything else goes back to the choice.
            leave: () => {
                const typed = fold(input.value);
                if (typed === '') { write(''); return; }
                const match = [...list.children].find((item) => fold(item.dataset.label) === typed || (item.dataset.search ?? '').split('|').some((name) => fold(name) === typed));
                if (match && match.dataset.value !== select.value) { write(match.dataset.value); return; }
                input.value = shown();
            },
        });
        new MutationObserver(() => sync(document.activeElement === input)).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'required', 'aria-invalid', 'aria-describedby'] });
        // Something else that sets the select (the browser's autofill, a script) is shown too; sync sends no event.
        for (const name of ['mizzey-picker-sync', 'change', 'input']) { select.addEventListener(name, () => sync()); }
        if (focused) { input.focus(); }
    };

    const scan = (root = document) => {
        for (const select of root.querySelectorAll('select[data-picker]')) { enhance(select); }
        for (const input of root.querySelectorAll('input[data-picker]')) { picker(input); }
    };
    window.mizzeyPicker = { scan, fold };
    scan();
    // The account's form draws the city and the district again when the governorate or the city changes.
    new MutationObserver((records) => {
        if (records.some((record) => [...record.addedNodes].some((node) => node.nodeType === 1))) { scan(); }
    }).observe(document.body, { childList: true, subtree: true });
})();
