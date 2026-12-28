(function () {
    'use strict';

    var savedTheme = localStorage.getItem('cityfix-theme');
    var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    var currentTheme = savedTheme === 'light' || savedTheme === 'dark'
        ? savedTheme
        : (prefersDark ? 'dark' : 'light');

    function applyTheme(theme) {
        currentTheme = theme;
        document.documentElement.setAttribute('data-theme', theme);
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            var nextTheme = theme === 'dark' ? 'light' : 'dark';
            var label = nextTheme === 'dark' ? 'Mode sombre' : 'Mode clair';
            var actionLabel = nextTheme === 'dark' ? 'Activer le mode sombre' : 'Activer le mode clair';
            button.setAttribute('aria-label', actionLabel);
            button.setAttribute('title', actionLabel);
            button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');

            var visibleLabel = button.querySelector('[data-theme-label]');
            if (visibleLabel) {
                visibleLabel.textContent = label;
            }
            button.querySelectorAll('[data-theme-icon]').forEach(function (icon) {
                icon.hidden = icon.getAttribute('data-theme-icon') !== nextThemeIcon(theme);
            });
        });
    }

    function nextThemeIcon(theme) {
        return theme === 'dark' ? 'sun' : 'moon';
    }

    document.documentElement.setAttribute('data-theme', currentTheme);
    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(currentTheme);
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var nextTheme = currentTheme === 'dark' ? 'light' : 'dark';
                localStorage.setItem('cityfix-theme', nextTheme);
                applyTheme(nextTheme);
            });
        });
    });
})();
