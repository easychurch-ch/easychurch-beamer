/* Umschalter fuer Layout (Mobile/Desktop) und Design (Hell/Dunkel). */
(function () {
    'use strict';
    var d = document.documentElement;
    var mqDark = matchMedia('(prefers-color-scheme: dark)');
    var mqWide = matchMedia('(min-width: 1024px)');

    function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* privater Modus */ } }
    function del(k) { try { localStorage.removeItem(k); } catch (e) { /* privater Modus */ } }

    var autoTheme = function () { return mqDark.matches ? 'dark' : 'light'; };
    var autoLayout = function () { return mqWide.matches ? 'desktop' : 'mobile'; };

    var layoutBtn = document.getElementById('toggle-layout');
    var themeBtn = document.getElementById('toggle-theme');

    function setTheme(v) { d.setAttribute('data-theme', v); d.setAttribute('data-bs-theme', v); }

    function labels() {
        var lt = d.getAttribute('data-layout') === 'desktop'
            ? 'Mobile-Ansicht (kompakt) verwenden'
            : 'Desktop-Ansicht mit Seitenleiste verwenden';
        var tt = d.getAttribute('data-theme') === 'dark' ? 'Helles Design verwenden' : 'Dunkles Design verwenden';
        if (layoutBtn) { layoutBtn.setAttribute('data-tip', lt); layoutBtn.setAttribute('aria-label', lt); }
        if (themeBtn) { themeBtn.setAttribute('data-tip', tt); themeBtn.setAttribute('aria-label', tt); }
    }

    if (layoutBtn) layoutBtn.addEventListener('click', function () {
        var next = d.getAttribute('data-layout') === 'desktop' ? 'mobile' : 'desktop';
        d.setAttribute('data-layout', next);
        if (next === autoLayout()) { del('pf-layout'); } else { set('pf-layout', next); }
        labels();
    });
    if (themeBtn) themeBtn.addEventListener('click', function () {
        var next = d.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        setTheme(next);
        if (next === autoTheme()) { del('pf-theme'); } else { set('pf-theme', next); }
        labels();
    });

    // Automatik folgt dem System, solange nichts gewaehlt wurde
    mqDark.addEventListener('change', function () { if (!get('pf-theme')) { setTheme(autoTheme()); labels(); } });
    mqWide.addEventListener('change', function () { if (!get('pf-layout')) { d.setAttribute('data-layout', autoLayout()); labels(); } });
    labels();
})();
