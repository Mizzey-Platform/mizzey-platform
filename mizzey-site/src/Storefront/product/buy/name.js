/* "Show full name" is shown only when its three lines really cut the name, which only the page laid out can tell. Printed
   inline by MizzeySite\Storefront\ProductBuy right after the button, so it is asked before the first paint and nothing
   moves; view.js asks again when the fonts arrive and the name's room changes. */
(function (button) {
	var name = button.previousElementSibling;
	button.hidden = name.scrollHeight <= name.clientHeight + 1;
})(document.currentScript.previousElementSibling);
