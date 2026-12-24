(function () {
    document.documentElement.classList.add('js');
    let theme = null;
    try {
        theme = localStorage.getItem('herbie-admin-theme');
    } catch (error) {
        // Storage can be unavailable; fall back to the system theme below.
    }
    if (theme !== 'dark' && theme !== 'light') {
        theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    document.documentElement.setAttribute('data-bs-theme', theme);
})();
