(function () {
    'use strict';

    function getTheme() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    }

    function setTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try {
            localStorage.setItem('reelzy_theme', theme);
        } catch (e) {}
        document.dispatchEvent(new CustomEvent('reelzy:themechange', { detail: { theme: theme } }));
    }

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-theme-toggle]');
        if (!btn) return;
        setTheme(getTheme() === 'dark' ? 'light' : 'dark');
    });
})();
