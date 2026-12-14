/**
 * Rides admin: safe image URL for the media preview (CodeQL 23).
 * Returns a normalized http(s) URL, or '' for anything else. Never builds HTML.
 */
(function (root, factory) {
	var api = factory();
	if (typeof module === 'object' && module.exports) {
		module.exports = api;
	} else {
		root.ridesMediaUrl = api;
	}
})(typeof self !== 'undefined' ? self : this, function () {
	function safeMediaUrl(value) {
		if (typeof value !== 'string') {
			return '';
		}
		var raw = value.trim();
		if (!/^https?:\/\//i.test(raw)) {
			return '';
		}
		var u;
		try {
			u = new URL(raw);
		} catch (e) {
			return '';
		}
		if ((u.protocol !== 'http:' && u.protocol !== 'https:') || !u.hostname) {
			return '';
		}
		return u.href;
	}
	return { safeMediaUrl: safeMediaUrl };
});
