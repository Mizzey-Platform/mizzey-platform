/* The phone field with the +20 box (the owner's ruling of 14 December 2026): it takes only an Egyptian mobile number,
   the national number without its leading 0, ten digits starting 10, 11, 12 or 15, grouped 2-4-4 as the shopper types
   (10 1699 9700). Corrected as typed and on paste: separators go, Arabic-Indic digits read as digits, a leading +20,
   0020 or 20 goes (a national number never starts with 2), then a leading 0, so the field cannot hold +20 again. The
   caret stays where the shopper is. One hook for every such field, input[data-mizzey-phone]; the server applies the
   same rule (CustomerKey::phone), so without script the form still posts and is corrected there. A typed digit past
   the tenth is not taken; a pasted or autofilled number too long is kept whole, so its error shows instead of a cut
   number that reads as right. No maxlength, which would cut a +20 number before it could be corrected. The listeners
   capture, so a form's own checks read the corrected number. The form shows the error: `mobile` is the rule, `wrong`
   says a number can no longer be right while it is typed (a landline, a wrong network, a digit too many). */
const SELECTOR = 'input[data-mizzey-phone]';
const LENGTH = 10;

const western = (text) => text
    .replace(/[\u0660-\u0669]/g, (c) => String(c.charCodeAt(0) - 0x0660))
    .replace(/[\u06f0-\u06f9]/g, (c) => String(c.charCodeAt(0) - 0x06f0));

// The national digits, and how many typed digits were dropped from the front (the country code, the leading 0).
export const correct = (raw) => {
    const typed = western(raw).replace(/\D/g, '');
    let digits = typed;
    if (digits.startsWith('0020')) { digits = digits.slice(4); } else if (digits.startsWith('20')) { digits = digits.slice(2); }
    digits = digits.replace(/^0+/, '');
    return { digits, front: typed.length - digits.length };
};

// The server's rule (CustomerKey::phone): an Egyptian mobile, 10, 11, 12 or 15 and eight digits after +20.
const NETWORK = /^1[0125]/;
export const mobile = (raw) => /^1[0125]\d{8}$/.test(correct(raw).digits) && !/[^\d\s\-().+\u00a0\u200e\u200f\u061c\u202a-\u202e\u2066-\u2069\u0660-\u0669\u06f0-\u06f9]/.test(raw);

// Not a mobile network: a landline (02 and the rest) or a prefix that is not 10, 11, 12 or 15; it has its own sentence.
export const network = (raw) => {
    const { digits } = correct(raw);
    return (digits.length >= 2 && !NETWORK.test(digits)) || (digits.length === 1 && digits !== '1' && digits !== '2');
};

// Typed so far and already not a mobile: a wrong network as soon as it shows (a lone 2 may still begin 20 or 0020),
// or more than ten digits.
export const wrong = (raw) => correct(raw).digits.length > LENGTH || network(raw);

export const group = (digits) => [digits.slice(0, 2), digits.slice(2, 6), digits.slice(6)].filter(Boolean).join(' ');

// Where the caret goes after the k-th national digit, the group spaces counted.
const at = (k) => k + (k > 2 ? 1 : 0) + (k > 6 ? 1 : 0);

const apply = (input, raw, caret) => {
    const { digits, front } = correct(raw);
    const before = western(raw.slice(0, caret)).replace(/\D/g, '').length;
    const value = group(digits);
    const position = at(Math.min(Math.max(before - front, 0), digits.length));
    if (input.value !== value) { input.value = value; }
    if (document.activeElement === input) { input.setSelectionRange(position, position); }
};

document.addEventListener('input', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(SELECTOR)) { return; }
    let raw = input.value;
    let caret = input.selectionStart ?? raw.length;
    // A typed digit past the tenth is not taken, as a full box would not take it.
    const was = input.dataset.mizzeyPhoneWas ?? '';
    if (event.inputType === 'insertText' && correct(was).digits.length >= LENGTH && correct(raw).digits.length > correct(was).digits.length) {
        input.value = was;
        const back = Math.max(caret - (event.data?.length ?? 1), 0);
        if (document.activeElement === input) { input.setSelectionRange(back, back); }
        return;
    }
    // Backspace over a group space takes the digit before it, as the shopper meant.
    if (event.inputType === 'deleteContentBackward' && group(correct(raw).digits) === input.dataset.mizzeyPhoneWas && caret > 0) {
        raw = raw.slice(0, caret - 1) + raw.slice(caret);
        caret -= 1;
    }
    apply(input, raw, caret);
    input.dataset.mizzeyPhoneWas = input.value;
}, true);

document.addEventListener('paste', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(SELECTOR) || !event.clipboardData) { return; }
    event.preventDefault();
    const text = event.clipboardData.getData('text') || '';
    const start = input.selectionStart ?? input.value.length;
    const end = input.selectionEnd ?? start;
    // A whole number pasted replaces what was there (one too long is kept whole, to be corrected); a part goes where
    // the caret is.
    const whole = correct(text).digits.length >= LENGTH;
    const raw = whole ? text : input.value.slice(0, start) + text + input.value.slice(end);
    apply(input, raw, whole ? raw.length : start + text.length);
    input.dataset.mizzeyPhoneWas = input.value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
}, true);

// A saved number shows in the field's form when the form is opened (the server draws it so too).
const tidy = () => document.querySelectorAll(SELECTOR).forEach((input) => {
    apply(input, input.value, input.value.length);
    input.dataset.mizzeyPhoneWas = input.value;
});
if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', tidy); } else { tidy(); }
