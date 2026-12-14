// Back and Forward between the checkout steps stay in place. The WordPress interactivity router reloads the page for
// a history entry it did not make, so this plain script, which runs while the page is read and ahead of every module,
// takes the steps' own entries first and hands them to checkout-page.js as one event.
addEventListener('popstate', (event) => {
    if (event.state && typeof event.state === 'object' && 'step' in event.state) {
        event.stopImmediatePropagation();
        dispatchEvent(new CustomEvent('mizzey:checkout-step'));
    }
}, true);
