/* The console warning (specs/085): a "Stop!" and one sentence, and the site credit when it is live. Printed inline
   by MizzeySite\Security\ConsoleNotice, once per document; it never throws and writes nothing but its flag. */
(function (w, d) {
	try {
		var c = w.console;
		if (w.mizzeyConsole || !c || typeof c.log != 'function') return;
		w.mizzeyConsole = 1;
		setTimeout(function () {
			try {
				c.log('%c%s', 'color:__ACCENT__;background:__GROUND__;font:bold 40px sans-serif;padding:4px 12px', d[0]);
				c.log('%c%s', 'font-size:16px', d[1]);
				if (d[2]) c.log('%s', d[2]);
			} catch (e) {}
		}, 0);
	} catch (e) {}
})(window, __DATA__);
