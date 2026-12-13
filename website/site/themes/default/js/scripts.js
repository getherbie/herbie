// theme toggle (light / dark)
var themeToggles = document.querySelectorAll('[data-theme-toggle]');

function updateThemeToggles() {
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    var label = isDark ? 'Switch to light mode' : 'Switch to dark mode';
    themeToggles.forEach(function (button) {
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        button.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    });
}

themeToggles.forEach(function (button) {
    button.addEventListener('click', function () {
        var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('herbie-theme', next);
        updateThemeToggles();
    });
});

updateThemeToggles();

// header: lift it with a shadow once the content has clearly scrolled underneath
(function () {
    var header = document.querySelector('.header');
    if (!header) {
        return;
    }

    // the shadow waits until scrolling has really started, not at the first pixel
    var THRESHOLD = 32;

    function update() {
        header.classList.toggle('is-scrolled', window.scrollY > THRESHOLD);
    }

    window.addEventListener('scroll', update, { passive: true });

    // a reload can start already scrolled
    update();
})();

// mobile navigation overlay
(function () {
    var nav = document.getElementById('mobile-nav');
    var trigger = document.getElementById('menuLink');
    if (!nav || !trigger) {
        return;
    }
    var closeButton = nav.querySelector('.mobile-nav-close');

    function open() {
        nav.classList.add('is-open');
        nav.setAttribute('aria-hidden', 'false');
        document.body.classList.add('mobile-nav-locked');
        if (closeButton) {
            closeButton.focus();
        }
    }

    function close() {
        nav.classList.remove('is-open');
        nav.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('mobile-nav-locked');
        trigger.focus();
    }

    trigger.addEventListener('click', function (e) {
        e.preventDefault();
        open();
    });

    if (closeButton) {
        closeButton.addEventListener('click', close);
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && nav.classList.contains('is-open')) {
            close();
        }
    });

    // a link inside the overlay navigates normally; no need to keep the overlay open
})();

// open all external links with new tab
let links = document.links;
for(let i = 0; i < links.length; i++) {
    if (links[i].hostname != window.location.hostname) {
        links[i].target = '_blank';
    }
}

// screenshot gallery (admin docs): main image with prev/next, no autoplay
(function () {
    var gallery = document.querySelector('[data-gallery]');
    if (!gallery) return;

    var slides = Array.prototype.slice.call(gallery.querySelectorAll('.admin-gallery-slide'));
    var caption = gallery.querySelector('.admin-gallery-caption');
    var prev = gallery.querySelector('.admin-gallery-prev');
    var next = gallery.querySelector('.admin-gallery-next');
    if (!slides.length) return;

    var index = 0;

    function show(i) {
        index = (i + slides.length) % slides.length;
        slides.forEach(function (slide, j) {
            slide.classList.toggle('is-active', j === index);
        });
        if (caption) {
            caption.textContent = slides[index].getAttribute('data-caption') || '';
        }
    }

    if (prev) prev.addEventListener('click', function () { show(index - 1); });
    if (next) next.addEventListener('click', function () { show(index + 1); });

    show(0);
})();

// doc sidebar menu: toggle submenus (current trail starts open via .active)
document.querySelectorAll('.sidebar .menu li').forEach(function (item) {
    var submenu = item.querySelector(':scope > ul');
    if (!submenu) return;

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'menu-toggle';
    toggle.innerHTML = '&#8250;';
    toggle.setAttribute('aria-label', 'Toggle submenu');
    toggle.setAttribute('aria-expanded', item.classList.contains('active') ? 'true' : 'false');
    item.insertBefore(toggle, item.firstChild);

    toggle.addEventListener('click', function () {
        var open = item.classList.contains('is-open')
            || (item.classList.contains('active') && !item.classList.contains('is-closed'));
        if (open) {
            item.classList.remove('is-open');
            item.classList.add('is-closed');
            toggle.setAttribute('aria-expanded', 'false');
        } else {
            item.classList.remove('is-closed');
            item.classList.add('is-open');
            toggle.setAttribute('aria-expanded', 'true');
        }
    });
});

// demo dropdown: click to toggle, click outside or Escape to close
document.querySelectorAll('.hero-demo-group').forEach(function (group) {
    var trigger = group.querySelector('.hero-button-demo');
    var menu = group.querySelector('.hero-demo-menu');
    if (!trigger || !menu) return;

    function close() {
        group.classList.remove('is-open');
        trigger.setAttribute('aria-expanded', 'false');
    }

    trigger.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        var open = !group.classList.contains('is-open');
        group.classList.toggle('is-open', open);
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.addEventListener('click', function (event) {
        if (!group.contains(event.target)) close();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') close();
    });
});

