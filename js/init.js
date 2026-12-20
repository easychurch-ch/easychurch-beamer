/* Laeuft synchron im <head>, damit Theme und Layout ohne Flackern gesetzt sind. */
(function () {
    var d = document.documentElement;
    function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    var theme = get('pf-theme');
    var layout = get('pf-layout');
    if (theme !== 'light' && theme !== 'dark') {
        theme = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    if (layout !== 'mobile' && layout !== 'desktop') {
        layout = matchMedia('(min-width: 1024px)').matches ? 'desktop' : 'mobile';
    }
    d.setAttribute('data-theme', theme);
    d.setAttribute('data-bs-theme', theme);
    d.setAttribute('data-layout', layout);
})();
