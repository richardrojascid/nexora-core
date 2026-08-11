(function () {
    'use strict';

    var statusEl = document.getElementById('pmStatus');
    var gridEl = document.getElementById('pmGrid');
    var navEl = document.getElementById('pmNav');
    var topBtn = document.getElementById('pmTop');
    var welcomeEl = document.getElementById('pmWelcome');
    var welcomeEnterBtn = document.getElementById('pmWelcomeEnter');
    var shellEl = document.getElementById('pmShell');
    var categories = [];
    var activeSectionId = null;
    var scrollingProgrammatic = false;
    var scrollTimer = null;
    var observer = null;
    var welcomeDismissed = false;
    var fallbackLogo =
        (document.body && document.body.getAttribute('data-pm-fallback')) ||
        (typeof window.PM_FALLBACK_LOGO === 'string' && window.PM_FALLBACK_LOGO) ||
        '/assets/images/fuente-cabrina-logo.svg';

    function formatPrice(value) {
        var n = Number(value);
        if (!isFinite(n)) return '';
        return '$' + n.toLocaleString('es-CL');
    }

    function formatItemPrice(item) {
        var simple = formatPrice(item.price);
        if (item.price_double != null && item.price_double !== '') {
            return simple + ' / ' + formatPrice(item.price_double);
        }
        return simple;
    }

    function escapeHtml(text) {
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /** Slug estable para id de sección (anchors). */
    function categorySlug(name) {
        var map = {
            Á: 'A', À: 'A', Ä: 'A', Â: 'A', É: 'E', È: 'E', Ë: 'E', Ê: 'E',
            Í: 'I', Ì: 'I', Ï: 'I', Î: 'I', Ó: 'O', Ò: 'O', Ö: 'O', Ô: 'O',
            Ú: 'U', Ù: 'U', Ü: 'U', Û: 'U', Ñ: 'N', Ç: 'C',
            á: 'a', à: 'a', ä: 'a', â: 'a', é: 'e', è: 'e', ë: 'e', ê: 'e',
            í: 'i', ì: 'i', ï: 'i', î: 'i', ó: 'o', ò: 'o', ö: 'o', ô: 'o',
            ú: 'u', ù: 'u', ü: 'u', û: 'u', ñ: 'n', ç: 'c',
            '&': ' ',
        };
        var s = String(name || '');
        s = s.replace(/[ÁÀÄÂÉÈËÊÍÌÏÎÓÒÖÔÚÙÜÛÑÇáàäâéèëêíìïîóòöôúùüûñç&]/g, function (ch) {
            return map[ch] || ch;
        });
        s = s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        return s || 'categoria';
    }

    function uniqueSectionId(name, used) {
        var base = categorySlug(name);
        var id = base;
        var n = 2;
        while (used[id]) {
            id = base + '-' + n;
            n += 1;
        }
        used[id] = true;
        return id;
    }

    function renderBadges(badges) {
        if (!badges || !badges.length) return '';
        return (
            '<div class="pm-badges">' +
            badges
                .map(function (b) {
                    var slug = escapeHtml(b.slug || '');
                    var label = escapeHtml(b.label || '');
                    return '<span class="pm-badge badge-' + slug + '">' + label + '</span>';
                })
                .join('') +
            '</div>'
        );
    }

    var imageRenderIndex = 0;

    function markMediaReady(img) {
        if (!img) return;
        img.classList.add('is-loaded');
        var media = img.closest('.pm-card-media');
        if (media) {
            media.classList.add('is-ready');
        }
    }

    function onImageLoaded(img) {
        markMediaReady(img);
    }

    function onImageError(img) {
        if (!img) return;
        // Evitar loop infinito error → fallback → error
        if (img.dataset.fallbackApplied === '1') {
            markMediaReady(img);
            return;
        }
        img.dataset.fallbackApplied = '1';
        img.classList.add('is-fallback');
        img.alt = 'Fuente Cabrina';
        img.src = fallbackLogo;
        // Si el logo ya está en caché, load puede no volver a dispararse
        if (img.complete) {
            if (img.naturalWidth > 0) {
                markMediaReady(img);
            } else {
                markMediaReady(img);
            }
        }
    }

    /**
     * CSP (script-src 'self') bloquea onload/onerror inline.
     * Registrar listeners en JS + comprobar img.complete (caché / race).
     */
    function bindProductImage(img) {
        if (!img || img.dataset.pmBound === '1') return;
        img.dataset.pmBound = '1';

        img.addEventListener('load', function () {
            onImageLoaded(img);
        });
        img.addEventListener('error', function () {
            onImageError(img);
        });

        if (img.complete) {
            if (img.naturalWidth > 0) {
                onImageLoaded(img);
            } else {
                // complete pero sin píxeles ⇒ recurso roto / vacío
                onImageError(img);
            }
        }
    }

    function bindAllProductImages(root) {
        if (!root) return;
        // No enlazar diferidas (data-pm-src) hasta activarlas tras ENTRAR
        root.querySelectorAll('.pm-card-img:not([data-pm-src])').forEach(bindProductImage);
    }

    /**
     * Activa fotos diferidas (lazy real): evita descargar todo el catálogo
     * mientras la portada está visible.
     */
    function activateDeferredImages(root) {
        if (!root) return;
        root.querySelectorAll('img.pm-card-img[data-pm-src]').forEach(function (img) {
            var real = img.getAttribute('data-pm-src');
            if (!real) return;
            img.removeAttribute('data-pm-src');
            img.loading = 'lazy';
            img.decoding = 'async';
            img.src = real;
            bindProductImage(img);
        });
    }

    function renderCards(items) {
        if (!items.length) {
            return '<p class="pm-empty">No hay productos en esta categoría.</p>';
        }
        return items
            .map(function (item) {
                var desc = item.description
                    ? '<p class="pm-desc">' + escapeHtml(item.description) + '</p>'
                    : '';
                var src = item.image_url || fallbackLogo;
                var isFallback = !!item.image_fallback || src === fallbackLogo;
                var idx = imageRenderIndex;
                imageRenderIndex += 1;
                // Primeras 4 above-the-fold: eager; resto diferido hasta ENTRAR + lazy
                var eager = idx < 4;
                var imgClass =
                    'pm-card-img' +
                    (isFallback ? ' is-fallback is-loaded' : '');
                var mediaClass = 'pm-card-media' + (isFallback ? ' is-ready' : '');
                var loadingAttr = eager ? 'eager' : 'lazy';
                var priorityAttr = eager ? ' fetchpriority="high"' : '';
                var srcAttr;
                if (eager || isFallback) {
                    srcAttr = ' src="' + escapeHtml(src) + '"';
                } else {
                    // Sin src de producto durante la portada (no descarga masiva)
                    srcAttr = ' data-pm-src="' + escapeHtml(src) + '"';
                }
                return (
                    '<article class="pm-card">' +
                    '<div class="' +
                    mediaClass +
                    '">' +
                    '<img class="' +
                    imgClass +
                    '"' +
                    srcAttr +
                    ' alt="' +
                    escapeHtml(item.name || '') +
                    '" loading="' +
                    loadingAttr +
                    '" decoding="async"' +
                    priorityAttr +
                    '>' +
                    '</div>' +
                    '<div class="pm-card-body">' +
                    '<div class="pm-card-header">' +
                    '<h3 class="pm-card-title">' +
                    escapeHtml(item.name) +
                    '</h3>' +
                    renderBadges(item.badges) +
                    '</div>' +
                    desc +
                    '<p class="pm-price">' +
                    escapeHtml(formatItemPrice(item)) +
                    '</p>' +
                    '</div>' +
                    '</article>'
                );
            })
            .join('');
    }

    function renderCategory(cat, usedIds) {
        var sectionId = uniqueSectionId(cat.name, usedIds);
        cat._sectionId = sectionId;
        return (
            '<section class="pm-category-section" id="' +
            escapeHtml(sectionId) +
            '" data-category-id="' +
            escapeHtml(String(cat.id)) +
            '">' +
            '<h2 class="pm-category-title">' +
            escapeHtml(cat.name) +
            '</h2>' +
            '<div class="pm-cards">' +
            renderCards(cat.items || []) +
            '</div>' +
            '</section>'
        );
    }

    function setActiveNav(sectionId) {
        if (activeSectionId === sectionId) return;
        activeSectionId = sectionId;
        var buttons = navEl.querySelectorAll('.pm-nav-btn');
        buttons.forEach(function (btn) {
            var active = btn.dataset.target === sectionId;
            btn.classList.toggle('is-active', active);
            if (active) {
                btn.setAttribute('aria-current', 'true');
                // Mantener el pill activo visible en scroll horizontal
                try {
                    btn.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
                } catch (e) {
                    /* ignore */
                }
            } else {
                btn.removeAttribute('aria-current');
            }
        });
    }

    function scrollToSection(sectionId) {
        var el = document.getElementById(sectionId);
        if (!el) return;
        scrollingProgrammatic = true;
        setActiveNav(sectionId);
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (scrollTimer) clearTimeout(scrollTimer);
        scrollTimer = setTimeout(function () {
            scrollingProgrammatic = false;
        }, 900);
    }

    function renderNav() {
        if (!categories.length) {
            navEl.hidden = true;
            return;
        }
        navEl.hidden = false;
        navEl.innerHTML = categories
            .map(function (cat) {
                var id = cat._sectionId || categorySlug(cat.name);
                return (
                    '<button type="button" class="pm-nav-btn" data-target="' +
                    escapeHtml(id) +
                    '">' +
                    escapeHtml(cat.name) +
                    '</button>'
                );
            })
            .join('');

        navEl.addEventListener('click', function (ev) {
            var btn = ev.target.closest('.pm-nav-btn');
            if (!btn) return;
            scrollToSection(btn.dataset.target);
        });
    }

    function setupObserver() {
        if (observer) {
            observer.disconnect();
        }
        var sections = gridEl.querySelectorAll('.pm-category-section');
        if (!sections.length || typeof IntersectionObserver === 'undefined') {
            return;
        }
        observer = new IntersectionObserver(
            function (entries) {
                if (scrollingProgrammatic) return;
                var visible = entries
                    .filter(function (e) {
                        return e.isIntersecting;
                    })
                    .sort(function (a, b) {
                        return b.intersectionRatio - a.intersectionRatio;
                    });
                if (visible.length && visible[0].target && visible[0].target.id) {
                    setActiveNav(visible[0].target.id);
                }
            },
            {
                root: null,
                // Compensa header + nav sticky
                rootMargin: '-130px 0px -55% 0px',
                threshold: [0.1, 0.25, 0.5],
            }
        );
        sections.forEach(function (section) {
            observer.observe(section);
        });
        if (sections[0] && sections[0].id) {
            setActiveNav(sections[0].id);
        }
    }

    function setupTopButton() {
        if (!topBtn) return;
        var onScroll = function () {
            var y = window.scrollY || document.documentElement.scrollTop || 0;
            topBtn.hidden = y < 420;
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        topBtn.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        onScroll();
    }

    function showError(message) {
        statusEl.textContent = message;
        statusEl.classList.add('is-error');
        statusEl.hidden = false;
        gridEl.hidden = true;
        navEl.hidden = true;
    }

    function loadMenu() {
        fetch('/api/public-menu.php', {
            method: 'GET',
            credentials: 'omit',
            headers: { Accept: 'application/json' },
        })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('menu_unavailable');
                }
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.success || !Array.isArray(data.categories)) {
                    throw new Error('menu_invalid');
                }
                if (data.fallback_logo) {
                    fallbackLogo = data.fallback_logo;
                }
                // Solo categorías con al menos un producto (todas visibles en una carta larga)
                categories = data.categories.filter(function (c) {
                    return c && Array.isArray(c.items);
                });
                if (data.app) {
                    var title = document.querySelector('.pm-title');
                    if (title) title.textContent = data.app;
                    document.title = data.app + ' — Carta';
                }
                var usedIds = {};
                imageRenderIndex = 0;
                gridEl.innerHTML = categories
                    .map(function (cat) {
                        return renderCategory(cat, usedIds);
                    })
                    .join('');
                renderNav();
                statusEl.hidden = true;
                gridEl.hidden = false;
                setupObserver();
                bindAllProductImages(gridEl);
                // Si la portada ya no está, activar diferidas de inmediato
                if (welcomeDismissed || !welcomeEl) {
                    activateDeferredImages(gridEl);
                }
            })
            .catch(function () {
                showError('No se pudo cargar la carta. Intenta más tarde.');
            });
    }

    function dismissWelcome() {
        if (welcomeDismissed) return;
        welcomeDismissed = true;

        // Activar fotos diferidas al entrar (lazy nativo + bind/complete)
        activateDeferredImages(gridEl);

        if (!welcomeEl) {
            document.body.classList.remove('is-welcome');
            if (shellEl) shellEl.removeAttribute('aria-hidden');
            return;
        }

        welcomeEl.classList.add('is-leaving');
        welcomeEl.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('is-welcome');
        if (shellEl) shellEl.removeAttribute('aria-hidden');

        var removeMs = 340;
        window.setTimeout(function () {
            if (welcomeEl && welcomeEl.parentNode) {
                welcomeEl.parentNode.removeChild(welcomeEl);
            }
            welcomeEl = null;
            // No atrapar foco: mover a navegación o título de la carta
            var focusTarget =
                (navEl && navEl.querySelector('.pm-nav-btn')) ||
                document.querySelector('.pm-title') ||
                (shellEl && shellEl.querySelector('h1'));
            if (focusTarget && typeof focusTarget.focus === 'function') {
                try {
                    focusTarget.focus({ preventScroll: true });
                } catch (e) {
                    focusTarget.focus();
                }
            }
        }, removeMs);
    }

    function applyWelcomeBackground() {
        // CSP style-src 'self' bloquea style="" inline; CSSOM sí está permitido
        var bgUrl =
            (document.body && document.body.getAttribute('data-pm-welcome-bg')) || '';
        if (!bgUrl) return;
        var value = "url('" + bgUrl.replace(/'/g, '%27') + "')";
        document.documentElement.style.setProperty('--pm-welcome-image', value);
        document.body.style.setProperty('--pm-welcome-image', value);
    }

    function setupWelcome() {
        applyWelcomeBackground();
        if (!welcomeEl || !welcomeEnterBtn) {
            // Sin portada: mostrar shell de inmediato
            document.body.classList.remove('is-welcome');
            if (shellEl) shellEl.removeAttribute('aria-hidden');
            return;
        }
        welcomeEnterBtn.addEventListener('click', dismissWelcome);
        // Foco inicial en ENTRAR (teclado / accesibilidad)
        window.setTimeout(function () {
            if (!welcomeDismissed && welcomeEnterBtn) {
                try {
                    welcomeEnterBtn.focus({ preventScroll: true });
                } catch (e) {
                    welcomeEnterBtn.focus();
                }
            }
        }, 0);
    }

    setupTopButton();
    setupWelcome();
    // Precargar carta detrás de la portada (API + primeras imágenes)
    loadMenu();
})();
