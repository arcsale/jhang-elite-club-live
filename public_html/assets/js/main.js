/**
 * Jhang Elite Club — Front-end behaviour.
 *
 * - Hero slider: only the backgrounds fade every 2 seconds; the
 *   headline and button stay fixed. Gold arrows and dots change
 *   the background and reset the timer.
 * - Mobile drawer: right-side slide-in menu.
 * - Membership card flip: click the card or the Flip Card button.
 * - Featured vendors pager: 4 at a time, Next/Back arrows.
 * - Photo preview for file inputs with a data-preview attribute.
 * - Confirm dialogs for links/buttons with a data-confirm attribute.
 * - Admin tables: each cell gets a data-label from its column
 *   header so tables stack into labelled rows on phone widths.
 */
(function () {
    'use strict';

    // ---- Hero slider: backgrounds only, auto-change every 2 seconds ----
    var slider = document.querySelector('.hero-slider');
    if (slider) {
        var slides = slider.querySelectorAll('.hero-slide');
        var dotsWrap = slider.querySelector('.hero-dots');
        var prevBtn = slider.querySelector('.hero-prev');
        var nextBtn = slider.querySelector('.hero-next');
        var current = 0;
        var timer = null;

        var dots = [];
        if (dotsWrap && slides.length > 1) {
            slides.forEach(function (_, i) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.setAttribute('aria-label', 'Go to background ' + (i + 1));
                if (i === 0) btn.classList.add('active');
                btn.addEventListener('click', function () { showSlide(i); restartTimer(); });
                dotsWrap.appendChild(btn);
                dots.push(btn);
            });
        }

        function showSlide(index) {
            slides[current].classList.remove('active');
            if (dots[current]) dots[current].classList.remove('active');
            current = index;
            slides[current].classList.add('active');
            if (dots[current]) dots[current].classList.add('active');
        }

        function restartTimer() {
            if (timer) clearInterval(timer);
            if (slides.length > 1) {
                timer = setInterval(function () {
                    showSlide((current + 1) % slides.length);
                }, 2000);
            }
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                showSlide((current - 1 + slides.length) % slides.length);
                restartTimer();
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                showSlide((current + 1) % slides.length);
                restartTimer();
            });
        }

        restartTimer();
    }

    // ---- Mobile drawer: right-side slide-in ----
    var drawer = document.getElementById('mobileDrawer');
    var backdrop = document.getElementById('drawerBackdrop');
    var openBtn = document.getElementById('drawerOpenBtn');
    var closeBtn = document.getElementById('drawerCloseBtn');

    function openDrawer() {
        if (!drawer) return;
        drawer.classList.add('open');
        drawer.setAttribute('aria-hidden', 'false');
        if (backdrop) {
            backdrop.hidden = false;
            requestAnimationFrame(function () { backdrop.classList.add('open'); });
        }
        document.body.classList.add('drawer-open');
        if (openBtn) openBtn.setAttribute('aria-expanded', 'true');
    }

    function closeDrawer() {
        if (!drawer) return;
        drawer.classList.remove('open');
        drawer.setAttribute('aria-hidden', 'true');
        if (backdrop) {
            backdrop.classList.remove('open');
            setTimeout(function () { backdrop.hidden = true; }, 300);
        }
        document.body.classList.remove('drawer-open');
        if (openBtn) openBtn.setAttribute('aria-expanded', 'false');
    }

    if (openBtn) openBtn.addEventListener('click', openDrawer);
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (backdrop) backdrop.addEventListener('click', closeDrawer);
    if (drawer) {
        drawer.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closeDrawer);
        });
        // Swipe right to close.
        var touchX = null;
        drawer.addEventListener('touchstart', function (e) {
            touchX = e.touches[0].clientX;
        }, { passive: true });
        drawer.addEventListener('touchend', function (e) {
            if (touchX === null) return;
            var dx = e.changedTouches[0].clientX - touchX;
            if (dx > 60) closeDrawer();
            touchX = null;
        }, { passive: true });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeDrawer();
    });

    // ---- Membership card flip ----
    document.querySelectorAll('[data-flip-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var card = document.getElementById(btn.getAttribute('data-flip-target'));
            if (card) card.classList.toggle('flipped');
        });
    });
    document.querySelectorAll('.jec-flip-card').forEach(function (card) {
        card.addEventListener('click', function () { card.classList.toggle('flipped'); });
        card.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                card.classList.toggle('flipped');
            }
        });
    });

    // ---- Featured vendors pager: 4 at a time ----
    var pager = document.querySelector('.featured-pager');
    if (pager) {
        var pages = document.querySelectorAll('.featured-page');
        var label = document.getElementById('featuredPageNow');
        var prev = pager.querySelector('.featured-prev');
        var next = pager.querySelector('.featured-next');
        var pageNow = 0;

        function showPage(index) {
            pages[pageNow].classList.remove('active');
            pageNow = index;
            pages[pageNow].classList.add('active');
            if (label) label.textContent = String(pageNow + 1);
            if (prev) prev.disabled = pageNow === 0;
            if (next) next.disabled = pageNow === pages.length - 1;
        }

        if (prev) prev.addEventListener('click', function () {
            if (pageNow > 0) showPage(pageNow - 1);
        });
        if (next) next.addEventListener('click', function () {
            if (pageNow < pages.length - 1) showPage(pageNow + 1);
        });
        showPage(0);
    }

    // ---- Navbar shrink on scroll ----
    var navbar = document.getElementById('mainNavbar');
    if (navbar) {
        var onScroll = function () {
            navbar.classList.toggle('shrink', window.scrollY > 40);
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    // ---- Photo preview: <input type="file" data-preview="#imgId"> ----
    document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
        input.addEventListener('change', function () {
            var target = document.querySelector(input.getAttribute('data-preview'));
            if (!target) return;
            var file = input.files && input.files[0];
            if (!file) {
                target.removeAttribute('src');
                target.style.display = 'none';
                return;
            }
            var reader = new FileReader();
            reader.onload = function (e) {
                target.src = e.target.result;
                target.style.display = 'block';
            };
            reader.readAsDataURL(file);
        });
    });

    // ---- Confirm dialogs: <a data-confirm="Are you sure?"> ----
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (event) {
            if (!window.confirm(el.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    // ---- Admin tables: label each cell from its column header ----
    document.querySelectorAll('.admin-content .table-responsive table').forEach(function (table) {
        var headers = [];
        table.querySelectorAll('thead th').forEach(function (th) {
            headers.push(th.textContent.trim());
        });
        if (headers.length === 0) return;
        table.querySelectorAll('tbody tr').forEach(function (row) {
            row.querySelectorAll('td').forEach(function (td, i) {
                if (headers[i]) td.setAttribute('data-label', headers[i]);
            });
        });
    });
})();
