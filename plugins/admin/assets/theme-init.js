(function () {
    document.documentElement.classList.add('js');
    try {
        var theme = localStorage.getItem('herbie-admin-theme');
        if (theme === 'dark' || theme === 'light') {
            document.documentElement.setAttribute('data-bs-theme', theme);
        }
    } catch (error) {
        // Storage can be unavailable; the default theme stays active.
    }
})();
