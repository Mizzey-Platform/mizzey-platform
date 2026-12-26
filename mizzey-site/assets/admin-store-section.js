/**
 * The store's settings pages (specs/092): the save row that stays at the bottom of the screen is as tall as its answer
 * makes it. Its height is given to the sheet, which keeps a focused field clear of it.
 */
(function () {
	'use strict';

	var row = document.querySelector('.mizzey-settings__form > .mizzey-settings__save');
	if (!row || !window.ResizeObserver) {
		return;
	}
	new ResizeObserver(function () {
		document.documentElement.style.setProperty('--mizzey-save-row', Math.ceil(row.getBoundingClientRect().height) + 'px');
	}).observe(row, { box: 'border-box' });

	// Safari takes a field behind the row for one in view, and leaves it there. A box pressed with the mouse is not
	// moved from under the press.
	row.parentNode.addEventListener('focusin', function (event) {
		if (!row.contains(event.target) && event.target.matches('input:focus-visible, select:focus-visible, textarea:focus-visible')) {
			event.target.scrollIntoView({ block: 'nearest' });
		}
	});
})();
