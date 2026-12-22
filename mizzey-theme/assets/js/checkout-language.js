/* The language link at checkout (specs/074 FR-018): opening the checkout in the other language is a full page load, so
   what the open step holds and the server does not have yet (typed fields, a picked option, the order note) is kept in
   this tab for that one load and shown again there, once. checkout-page.js imports this file when the link is pointed
   at, focused or pressed, and on arrival only when a kept copy waits, so it is in no page's load.

   Only the fields named here are kept: never a password, a card field, a hidden field, a nonce, a one-time code, the
   discount code or the terms tick, which is given again in the language it is read in. The copy goes with the first
   checkout that opens, whether it is used or not: it is shown for fifteen minutes, on the same step, in the language
   that was asked for, and to the same shopper (data-shopper, the session's keyed mark). Where the browser refuses
   storage the link works as a plain link. */
const KEY = 'mizzeyCheckoutLanguage';
const LIFE = 15 * 60 * 1000;
const TEXT = ['full_name', 'address_1', 'building', 'floor', 'apartment', 'villa', 'landmark', 'phone', 'email'];
const PICKED = { address: ['address_id', 'place'], shipping: ['rate'], payment: ['method'] };

const language = (code) => String(code).slice(0, 2).toLowerCase();
const all = (root, name) => [...root.querySelectorAll(`[name="${name}"]`)];
const options = (root) => [...root.querySelectorAll('#mizzey-checkout-district-list [data-value]:not([data-unlisted])')];

export const keep = (root, link) => {
    const { step, shopper } = root.dataset;
    // The other language opens on the step shown here, also after a step that opened in place.
    const url = new URL(link.href);
    if (step === 'address') { url.searchParams.delete('step'); } else { url.searchParams.set('step', step); }
    link.href = url;
    const values = {};
    const hold = (name) => { const [input] = all(root, name); if (input) { values[name] = input.value; } };
    for (const name of PICKED[step] ?? []) {
        const input = all(root, name).find((one) => one.checked);
        if (input) { values[name] = input.value; }
    }
    if (step === 'address') {
        for (const name of [...TEXT, 'state', 'city', 'district']) { hold(name); }
        values.unlisted = Boolean(all(root, 'district_unlisted')[0]?.checked);
        // A district of the list goes by its code, so the other language shows its own name.
        values.code = values.unlisted ? undefined : options(root).find((item) => item.textContent === values.district)?.dataset.value;
    }
    hold('note');
    try {
        sessionStorage.setItem(KEY, JSON.stringify({ at: Date.now(), step, shopper, to: language(link.hreflang), values }));
    } catch { /* Refused or full: the link is a plain link. */ }
};

// A field the shopper has already touched here is left as it is.
const type = (input, value) => {
    const plain = (text) => text.replace(/\s/g, '');
    if (!input || value === undefined || input.value === value || plain(input.value) !== plain(input.defaultValue) || input === document.activeElement) { return; }
    input.value = value;
    if (input.dataset.mizzeyPhoneWas !== undefined) { input.dataset.mizzeyPhoneWas = value; }
    // The note grows to its words; the address fields hear nothing, so no message shows before the shopper is there.
    if (input.name === 'note') { input.dispatchEvent(new Event('input', { bubbles: true })); }
};
const has = (select, value) => Boolean(value) && [...select.options].some((option) => option.value === value);
const changed = (input) => input.dispatchEvent(new Event('change', { bubbles: true }));
// Its picker shows it; the page's own answer to a choice (a message, a list asked for) is for the shopper's.
const put = (select, value) => { select.value = value; select.dispatchEvent(new Event('mizzey-picker-sync')); };

// The option the server drew, still picked: no choice was made here while this file was on its way.
const drawn = (select) => select.selectedOptions[0] === ([...select.options].find((option) => option.defaultSelected) ?? select.options[0]);

// The governorate, the city and the district. A list is asked for only when the choice before it is not the one the
// server drew, and one answer brings both (`refresh`, checkout-page.js); it always ends, also when no list came, which
// it says in the field. A shopper who chooses meanwhile is left alone, and that choice ends the wait at once.
const places = async (root, values, refresh) => {
    const [state] = all(root, 'state');
    const [city] = all(root, 'city');
    const [district] = all(root, 'district');
    if (!state || !city || !district) { return; }
    if (!drawn(state) || !drawn(city) || district.value !== district.defaultValue) { return; }
    // A choice this page does not offer is not made: it would only raise its message.
    const moved = state.value !== values.state;
    if (moved || city.value !== values.city) {
        if (!has(...(moved ? [state, values.state] : [city, values.city]))) { return; }
        district.value = '';
        if (moved) { put(state, values.state); put(city, ''); } else { put(city, values.city); }
        const own = new Promise((done) => { for (const select of [state, city]) { select.addEventListener('change', done, { once: true }); } });
        if (await Promise.race([refresh(moved ? 'city' : 'district', values.city), own])) { return; }
        if (!values.city || state.value !== values.state || city.value !== values.city || district.value) { return; }
    }
    if (values.unlisted) {
        const [box] = all(root, 'district_unlisted');
        if (box && !box.checked) { box.checked = true; changed(box); }
        district.value = values.district;
        return;
    }
    const item = options(root).find((one) => one.dataset.value === values.code);
    if (!item) { district.value = values.district; return; }
    if (item.textContent !== district.value) { item.click(); }
};

export const restore = async (root, refresh) => {
    let copy;
    try {
        copy = JSON.parse(sessionStorage.getItem(KEY));
        sessionStorage.removeItem(KEY);
    } catch { return; }
    const { step, shopper } = root.dataset;
    const age = Date.now() - copy?.at;
    if (!(age >= 0 && age < LIFE) || copy.step !== step || !shopper || copy.shopper !== shopper || copy.to !== language(document.documentElement.lang)) { return; }
    const { values } = copy;
    for (const name of PICKED[step] ?? []) {
        const group = all(root, name);
        const input = group.find((one) => one.value === values[name]);
        // A choice the shopper made while this file was on its way stays.
        if (input && group.every((one) => one.checked === one.defaultChecked) && !input.checked && !input.disabled) { input.checked = true; changed(input); }
    }
    for (const name of [...TEXT, 'note']) { type(all(root, name)[0], values[name]); }
    if (step !== 'address') { return; }
    // The pickers answer once their own script has run: it is deferred, so before DOMContentLoaded, not the pictures' load.
    if (!window.mizzeyPicker && document.readyState !== 'complete') {
        await new Promise((resolve) => { for (const name of ['DOMContentLoaded', 'load']) { addEventListener(name, resolve, { once: true }); } });
    }
    await places(root, values, refresh);
    // Continue may have gone and been refused before a late list came: a field filled since is checked as on leaving it.
    for (const input of root.querySelectorAll('[name="city"][aria-invalid], [name="district"][aria-invalid]')) { input.dispatchEvent(new Event('focusout', { bubbles: true })); }
};
