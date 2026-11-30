/*
 * The consent banner (MKT-10): shown until the visitor chooses, reopened from any element with
 * data-mizzey-consent-open. The choice is kept for 180 days and sent to Google's consent mode at once.
 * While it shows, the page's foot keeps room as tall as it reaches (--mizzey-consent-space, footer.css), from the moment
 * it shows: nothing else has to load first.
 * See specs/043-measurement-tools.
 */
(function () {
	var banner = document.getElementById('mizzey-consent');
	if (!banner) {
		return;
	}
	var chosen = /(?:^|; )mizzey_consent=(granted|denied)/.test(document.cookie);
	// Called at once with the banner, and again when its size, the window or the page's bars change.
	function room() {
		var space = banner.hidden ? 0 : Math.ceil(window.innerHeight - banner.getBoundingClientRect().top);
		document.body.style.setProperty('--mizzey-consent-space', Math.max(0, space) + 'px');
	}
	function show() {
		banner.hidden = false;
		room();
	}
	function choose(value) {
		var secure = window.location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = 'mizzey_consent=' + value + '; path=/; max-age=15552000; SameSite=Lax' + secure;
		if (typeof window.gtag === 'function') {
			window.gtag('consent', 'update', {
				ad_storage: value,
				ad_user_data: value,
				ad_personalization: value,
				analytics_storage: value
			});
		}
		// WooCommerce's campaign capture follows the choice at once, without waiting for the next page.
		if (window.wc_order_attribution && typeof window.wc_order_attribution.setOrderTracking === 'function') {
			window.wc_order_attribution.setOrderTracking(value === 'granted');
		}
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({ event: 'mizzey_consent', consent: value });
		banner.hidden = true;
		room();
	}
	banner.querySelector('[data-mizzey-consent="granted"]').addEventListener('click', function () { choose('granted'); });
	banner.querySelector('[data-mizzey-consent="denied"]').addEventListener('click', function () { choose('denied'); });
	document.addEventListener('click', function (e) {
		if (e.target && e.target.closest && e.target.closest('[data-mizzey-consent-open]')) {
			e.preventDefault();
			show();
		}
	});
	if (!chosen) {
		show();
	}
	new window.ResizeObserver(room).observe(banner);
	// The product page's buy bar lifts the banner as it comes up.
	new window.MutationObserver(room).observe(document.body, { attributes: true, attributeFilter: ['class'] });
	window.addEventListener('resize', room, { passive: true });
})();
