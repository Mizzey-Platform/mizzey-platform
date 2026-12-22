/* The console warning (specs/085): a "Stop!" and one sentence, and the site credit when it is live. A script module
   (mizzey-site/console) the theme's ui.js imports in a timer after the page's load event, so it runs after the page's
   own work; its words are the page's script module data, given by MizzeySite\Security\ConsoleNotice. It never
   throws and writes nothing but its flag. */
try {
	const w = window, c = w.console, d = JSON.parse(document.getElementById('wp-script-module-data-mizzey-site/console').textContent);
	if (d && d[0] && !w.mizzeyConsole && c && typeof c.log == 'function') {
		w.mizzeyConsole = 1;
		c.log('%c%s', 'color:#FF6A4A;background:#263B73;font:bold 40px sans-serif;padding:4px 12px', d[0]);
		c.log('%c%s', 'font-size:16px', d[1]);
		if (d[2]) c.log('%s', d[2]);
	}
} catch (e) {}
