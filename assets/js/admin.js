/**
 * Panel administración — Fuente Cabrina (shell SaaS)
 */
(() => {
    const $ = (sel) => document.querySelector(sel);
    const $$ = (sel) => Array.from(document.querySelectorAll(sel));

    let categories = [];
    let selectedCategoryId = null;
    let menuStatusFilter = 'all'; // all | active | inactive
    let inventoryCache = [];
    let csrf = window.APP_CSRF || '';
    let invUnits = {};
    let themeDraft = null;
    let themeSavedSnapshot = null;
    let confirmResolver = null;
    let currentTab = 'dashboard';

    const PANEL_META = {
        dashboard: { title: 'Dashboard', subtitle: 'Resumen del local' },
        menu: { title: 'Carta / Productos', subtitle: 'Mantenedor de categorías y productos' },
        users: {
            title: window.APP_IS_ADMIN ? 'Usuarios' : 'Equipo',
            subtitle: window.APP_IS_ADMIN ? 'Gestión de cuentas del sistema' : 'Meseras y cajeras del local',
        },
        inventory: { title: 'Inventario', subtitle: 'Control de stock y movimientos' },
        stats: { title: 'Estadísticas', subtitle: 'Ventas, productos y tendencias' },
        theme: { title: 'Apariencia', subtitle: 'Tema y colores del POS' },
        system: { title: 'Sistema', subtitle: 'Configuración técnica' },
        account: { title: 'Mi cuenta', subtitle: 'Perfil y contraseña' },
    };

    const fetchOpts = { credentials: 'same-origin', headers: { 'Content-Type': 'application/json' } };

    async function api(action, data = {}) {
        const res = await fetch('../api/admin.php', {
            method: 'POST', ...fetchOpts,
            body: JSON.stringify({ action, _csrf: csrf, ...data }),
        });
        if (res.status === 401) { location.href = '../login.php'; return null; }
        const json = await res.json().catch(() => ({}));
        if (json.csrf) csrf = json.csrf;
        if (!json.success) throw new Error(json.error || 'Error');
        return json;
    }

    /** Upload multipart (fotos). No usa JSON body. */
    async function apiUpload(action, fields = {}, file = null) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('_csrf', csrf);
        Object.keys(fields).forEach((k) => {
            if (fields[k] !== undefined && fields[k] !== null) fd.append(k, String(fields[k]));
        });
        if (file) fd.append('file', file, file.name || 'photo.jpg');
        const res = await fetch('../api/admin.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: fd,
        });
        if (res.status === 401) { location.href = '../login.php'; return null; }
        if (res.status === 403) throw new Error('No tienes permiso para esta acción.');
        const json = await res.json().catch(() => ({}));
        if (json.csrf) csrf = json.csrf;
        if (!json.success) throw new Error(json.error || 'Error');
        return json;
    }

    let bulkPhotoTargets = [];

    async function post(url, data = {}) {
        const res = await fetch(url, {
            method: 'POST', ...fetchOpts,
            body: JSON.stringify({ _csrf: csrf, ...data }),
        });
        if (res.status === 401) { location.href = '../login.php'; return null; }
        const json = await res.json().catch(() => ({}));
        if (json.csrf) csrf = json.csrf;
        if (!json.success) throw new Error(json.error || 'Error');
        return json;
    }

    function money(n) { return '$' + Math.round(Number(n || 0)).toLocaleString('es-CL'); }
    function escapeHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
    function toast(msg, type = 'success') {
        const el = document.createElement('div');
        el.className = `toast ${type} show`;
        el.textContent = msg;
        document.body.appendChild(el);
        setTimeout(() => el.remove(), 2800);
    }

    function fmtDate(value) {
        if (!value) return '—';
        try {
            const d = new Date(value);
            if (Number.isNaN(d.getTime())) return String(value);
            return d.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' });
        } catch {
            return String(value);
        }
    }

    function roleLabel(r) {
        if (r === 'mesera' || r === 'cajera') return 'Mesera/Cajera';
        if (r === 'supervisora') return 'Supervisora';
        if (r === 'admin') return 'Admin';
        return r || '—';
    }

    /** Helpers centralizados de <dialog> — evita overlays residuales */
    function getDialog(elOrSel) {
        if (!elOrSel) return null;
        if (typeof elOrSel === 'string') return document.querySelector(elOrSel);
        return elOrSel;
    }

    function cleanupModals() {
        $$('dialog.admin-modal, dialog.modal').forEach((d) => {
            if (!d.open) {
                d.removeAttribute('open');
                d.style.removeProperty('display');
            }
            if (!d.open) setModalBusy(d, false);
        });
        document.body.classList.remove('modal-open');
        // El shell admin maneja su propio overflow; no dejar overflow residual de modales.
        document.body.style.removeProperty('overflow');
        document.documentElement.style.removeProperty('overflow');
    }

    function openModal(elOrSel) {
        const dialog = getDialog(elOrSel);
        if (!dialog || typeof dialog.showModal !== 'function') return;
        cleanupModals();
        if (!dialog.open) dialog.showModal();
        setModalBusy(dialog, false);
    }

    function closeModal(elOrSel) {
        const dialog = getDialog(elOrSel);
        if (!dialog) return;
        setModalBusy(dialog, false);
        if (dialog.open && typeof dialog.close === 'function') {
            dialog.close();
        }
        dialog.removeAttribute('open');
        cleanupModals();
    }

    function setModalBusy(elOrSel, busy) {
        const dialog = getDialog(elOrSel);
        if (!dialog) return;
        dialog.dataset.busy = busy ? '1' : '0';
        const submitBtn = dialog.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = !!busy;
            if (busy) {
                if (!submitBtn.dataset.label) submitBtn.dataset.label = submitBtn.textContent || 'Guardar';
                submitBtn.textContent = 'Guardando...';
            } else if (submitBtn.dataset.label) {
                submitBtn.textContent = submitBtn.dataset.label;
            }
        }
        dialog.querySelectorAll('[data-close], button[type="button"]').forEach((btn) => {
            if (btn.id === 'confirmOk') return;
            if (btn.type === 'submit') return;
            // Mantener X/Cancelar usables salvo durante busy de guardado
            if (btn.matches('[data-close]') || /cancelar|cerrar/i.test(btn.textContent || '')) {
                btn.disabled = !!busy;
            }
        });
    }

    function askConfirm(message, title = 'Confirmar') {
        return new Promise((resolve) => {
            confirmResolver = resolve;
            $('#confirmTitle').textContent = title;
            $('#confirmMessage').textContent = message;
            openModal('#confirmModal');
        });
    }

    $('#confirmOk')?.addEventListener('click', () => {
        closeModal('#confirmModal');
        const r = confirmResolver;
        confirmResolver = null;
        if (r) r(true);
    });
    $('#confirmModal')?.addEventListener('close', () => {
        cleanupModals();
        if (confirmResolver) {
            const r = confirmResolver;
            confirmResolver = null;
            r(false);
        }
    });

    // ---- Shell: sidebar / nav ----
    const appEl = $('#adminApp');
    const SIDEBAR_KEY = 'fc_admin_sidebar_collapsed';

    function applyCollapsed(collapsed) {
        appEl?.classList.toggle('sidebar-collapsed', !!collapsed);
        try { localStorage.setItem(SIDEBAR_KEY, collapsed ? '1' : '0'); } catch { /* ignore */ }
    }

    try {
        if (localStorage.getItem(SIDEBAR_KEY) === '1') applyCollapsed(true);
    } catch { /* ignore */ }

    $('#btnCollapseSidebar')?.addEventListener('click', () => {
        applyCollapsed(!appEl.classList.contains('sidebar-collapsed'));
    });

    function openMobileSidebar() {
        appEl?.classList.add('sidebar-open');
        const ov = $('#sidebarOverlay');
        if (ov) ov.hidden = false;
    }
    function closeMobileSidebar() {
        appEl?.classList.remove('sidebar-open');
        const ov = $('#sidebarOverlay');
        if (ov) ov.hidden = true;
    }
    $('#btnOpenSidebar')?.addEventListener('click', openMobileSidebar);
    $('#sidebarOverlay')?.addEventListener('click', closeMobileSidebar);

    function switchTab(tab) {
        if (!PANEL_META[tab]) return;
        currentTab = tab;
        $$('.nav-item[data-tab]').forEach((b) => b.classList.toggle('active', b.dataset.tab === tab));
        $$('.admin-panel').forEach((p) => { p.hidden = p.dataset.panel !== tab; });
        const meta = PANEL_META[tab];
        if ($('#topbarTitle')) $('#topbarTitle').textContent = meta.title;
        if ($('#topbarSubtitle')) $('#topbarSubtitle').textContent = meta.subtitle;
        closeMobileSidebar();
        $('#adminContent')?.scrollTo({ top: 0 });

        if (tab === 'dashboard') loadDashboard();
        if (tab === 'menu') loadMenu();
        if (tab === 'users') loadUsers($('#teamSearch')?.value || '');
        if (tab === 'inventory') loadInventory();
        if (tab === 'stats') loadStats();
        if (tab === 'theme') openThemePanel();
    }

    $$('.nav-item[data-tab]').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });
    $$('[data-goto]').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.goto));
    });

    document.querySelectorAll('[data-close]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const dialog = btn.closest('dialog');
            if (dialog?.dataset.busy === '1') return;
            closeModal(dialog);
        });
    });

    // Click en backdrop (fuera del contenido) cierra si no hay guardado en curso.
    $$('dialog.admin-modal, dialog.modal').forEach((dialog) => {
        dialog.addEventListener('click', (e) => {
            if (e.target !== dialog) return;
            if (dialog.dataset.busy === '1') return;
            closeModal(dialog);
        });
        dialog.addEventListener('cancel', (e) => {
            // Escape
            if (dialog.dataset.busy === '1') {
                e.preventDefault();
                return;
            }
            // permitir close nativo; limpiar residuos
            setTimeout(cleanupModals, 0);
        });
        dialog.addEventListener('close', () => cleanupModals());
    });

    // ---- Charts helpers ----
    function drawDonut(canvas, items) {
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const total = items.reduce((s, i) => s + Number(i.total_qty || i.units || i.value || 0), 0) || 1;
        let a = -Math.PI / 2;
        const colors = ['#1a1a1a', '#5c564e', '#8a8175', '#b7aa98', '#d9d0c2', '#6b6560', '#333', '#999', '#444', '#bbb'];
        const cx = canvas.width / 2;
        const cy = canvas.height / 2;
        items.forEach((it, idx) => {
            const v = Number(it.total_qty || it.units || it.value || 0) / total;
            const b = a + v * Math.PI * 2;
            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.arc(cx, cy, Math.min(cx, cy) * 0.72, a, b);
            ctx.closePath();
            ctx.fillStyle = colors[idx % colors.length];
            ctx.fill();
            a = b;
        });
        ctx.beginPath();
        ctx.fillStyle = '#fff';
        ctx.arc(cx, cy, Math.min(cx, cy) * 0.38, 0, Math.PI * 2);
        ctx.fill();
    }

    function drawBars(canvas, items) {
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const list = items.slice(0, 10);
        const max = Math.max(...list.map((i) => Number(i.total_qty || i.units || 0)), 1);
        const gap = 8;
        const w = Math.max(12, (canvas.width - 40) / Math.max(list.length, 1) - gap);
        list.forEach((it, i) => {
            const h = (Number(it.total_qty || it.units || 0) / max) * (canvas.height - 40);
            ctx.fillStyle = '#1a1a1a';
            ctx.fillRect(24 + i * (w + gap), canvas.height - 20 - h, w, h);
        });
    }

    function drawLine(canvas, points) {
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        if (!points.length) {
            ctx.fillStyle = '#6b6560';
            ctx.font = '13px sans-serif';
            ctx.fillText('Sin datos en el período', 24, canvas.height / 2);
            return;
        }
        const max = Math.max(...points.map((p) => Number(p.t || p.total || p.revenue || 0)), 1);
        ctx.strokeStyle = '#e6e0d6';
        ctx.beginPath();
        ctx.moveTo(24, 16);
        ctx.lineTo(24, canvas.height - 24);
        ctx.lineTo(canvas.width - 16, canvas.height - 24);
        ctx.stroke();
        ctx.strokeStyle = '#1a1a1a';
        ctx.lineWidth = 2;
        ctx.beginPath();
        points.forEach((p, i) => {
            const x = 30 + (i * (canvas.width - 60)) / Math.max(points.length - 1, 1);
            const y = canvas.height - 30 - (Number(p.t || p.total || p.revenue || 0) / max) * (canvas.height - 60);
            if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
        });
        ctx.stroke();
    }

    // ---- Dashboard ----
    function printerStatusLabel() {
        try {
            const raw = localStorage.getItem('artemisa_comanda_settings');
            if (!raw) return 'No configurada en este dispositivo';
            const s = JSON.parse(raw) || {};
            if (s.printerName) return `${s.printerMode || 'bluetooth'}: ${s.printerName}`;
            if (s.printerMode) return `Modo ${s.printerMode} · sin nombre`;
            return 'No configurada en este dispositivo';
        } catch {
            return 'No disponible';
        }
    }

    async function loadDashboard() {
        const today = new Date().toISOString().slice(0, 10);
        const kpis = $('#dashKpis');
        if (kpis) kpis.innerHTML = '<div class="kpi"><span>Cargando…</span><strong>—</strong></div>';

        let summary = null;
        let alerts = [];
        let users = [];
        try {
            if (window.APP_CAN?.stats) {
                const data = await post('../api/stats.php', { action: 'summary', from: today, to: today });
                summary = data.summary;
            }
        } catch (err) {
            toast(err.message || 'Error stats', 'error');
        }
        try {
            if (window.APP_CAN?.inventory) {
                const inv = await post('../api/inventory.php', { action: 'list' });
                alerts = inv.alerts || [];
            }
        } catch { /* ignore */ }
        try {
            const u = await api('list_users');
            users = (u.users || []).filter((x) => !!x.active);
        } catch { /* ignore */ }

        const top = summary?.top_product;
        const topName = top && typeof top === 'object' ? (top.item_name || '—') : (top || '—');
        if (kpis) {
            kpis.innerHTML = `
                <div class="kpi"><span>Ventas del día</span><strong>${money(summary?.grand_total || 0)}</strong></div>
                <div class="kpi"><span>Pedidos del día</span><strong>${summary?.orders_count ?? '—'}</strong></div>
                <div class="kpi"><span>Ticket promedio</span><strong>${money(summary?.avg_ticket || 0)}</strong></div>
                <div class="kpi"><span>Producto más vendido</span><strong>${escapeHtml(topName)}</strong></div>
                <div class="kpi"><span>Alertas de stock</span><strong>${alerts.length}</strong></div>
                <div class="kpi"><span>Usuarios activos</span><strong>${users.length}</strong></div>
                <div class="kpi"><span>Impresora (este equipo)</span><strong style="font-size:0.95rem">${escapeHtml(printerStatusLabel())}</strong></div>
            `;
        }

        drawLine($('#dashChartLine'), summary?.daily || []);
        const rank = $('#dashRanking');
        if (rank) {
            const products = summary?.top10 || summary?.top_products || [];
            rank.innerHTML = products.length
                ? products.slice(0, 8).map((p, i) => `
                    <li><span>${i + 1}. ${escapeHtml(p.item_name || p.name || '')}</span>
                    <strong>${p.units ?? p.total_qty ?? 0}</strong></li>`).join('')
                : '<li><span>Sin ventas hoy</span><strong>—</strong></li>';
        }
    }

    $('#btnRefreshDashboard')?.addEventListener('click', loadDashboard);

    // ---- Menú ----
    async function loadMenu() {
        const data = await api('get_menu');
        if (!data) return;
        categories = data.categories || [];
        if (data.cafe_name && $('#adminCafeName')) $('#adminCafeName').value = data.cafe_name;
        if (!selectedCategoryId && categories.length) selectedCategoryId = categories[0].id;
        if (selectedCategoryId && !categories.find((c) => c.id === selectedCategoryId)) {
            selectedCategoryId = categories[0]?.id || null;
        }
        renderMenuCats();
        renderMenuTable();
    }

    function renderMenuCats() {
        const box = $('#menuCats');
        if (!box) return;
        if (!categories.length) {
            box.innerHTML = '<p class="empty-state">Sin categorías</p>';
            return;
        }
        box.innerHTML = categories.map((cat) => {
            const inactive = !cat.active;
            const unpublished = !cat.published;
            const flags = [
                inactive ? 'DESACTIVADA' : '',
                !inactive && unpublished ? 'oculta QR' : '',
            ].filter(Boolean).join(' · ');
            return `
            <button type="button" class="cat-chip ${cat.id === selectedCategoryId ? 'active' : ''} ${inactive ? 'is-inactive' : ''}" data-cat-id="${cat.id}">
                ${escapeHtml(cat.name)}
                <small>${(cat.items || []).length} prod.${flags ? ' · ' + flags : ''}</small>
            </button>`;
        }).join('') + `
            <button type="button" class="cat-chip" id="btnEditSelectedCat" title="Editar categoría seleccionada">Editar categoría</button>
        `;
        box.querySelectorAll('[data-cat-id]').forEach((b) => b.addEventListener('click', () => {
            selectedCategoryId = +b.dataset.catId;
            renderMenuCats();
            renderMenuTable();
        }));
        $('#btnEditSelectedCat')?.addEventListener('click', () => {
            if (selectedCategoryId) openCat(selectedCategoryId);
        });
    }

    function thumbHtml(item) {
        const src = item.image_url || '/assets/images/fuente-cabrina-logo.svg';
        const fb = item.image_fallback ? ' is-fallback' : '';
        return `<img class="menu-thumb${fb}" src="${escapeHtml(src)}" alt="" width="48" height="48" loading="lazy" decoding="async">`;
    }

    function renderMenuTable() {
        const body = $('#menuTableBody');
        const meta = $('#menuMeta');
        if (!body) return;
        const cat = categories.find((c) => c.id === selectedCategoryId);
        const q = ($('#menuSearch')?.value || '').trim().toLowerCase();
        let items = cat?.items || [];
        if (menuStatusFilter === 'active') {
            items = items.filter((i) => !!i.active);
        } else if (menuStatusFilter === 'inactive') {
            items = items.filter((i) => !i.active);
        }
        if (q) {
            items = items.filter((i) =>
                String(i.name || '').toLowerCase().includes(q)
                || String(i.badge || '').toLowerCase().includes(q)
                || String(i.description || '').toLowerCase().includes(q));
        }
        if (meta) meta.textContent = cat ? `${cat.name} · ${items.length} productos` : 'Selecciona una categoría';
        if (!cat) {
            body.innerHTML = '<tr><td colspan="7" class="empty-state">Selecciona una categoría</td></tr>';
            return;
        }
        if (!items.length) {
            body.innerHTML = '<tr><td colspan="7" class="empty-state">Sin productos en esta vista</td></tr>';
            return;
        }
        body.innerHTML = items.map((item) => {
            const active = !!item.active;
            const published = item.published === undefined ? true : !!item.published;
            const desc = item.description
                ? `<div class="row-desc">${escapeHtml(item.description)}</div>`
                : '';
            return `
            <tr class="${active ? '' : 'inactive'}">
                <td class="col-thumb">${thumbHtml(item)}</td>
                <td>
                    <strong>${escapeHtml(item.public_name || item.name)}</strong>
                    ${item.public_name && item.public_name !== item.name
                        ? `<div class="row-meta">POS: ${escapeHtml(item.name)}</div>`
                        : ''}
                    ${active ? '' : '<div class="row-flag">DESACTIVADO</div>'}
                    ${desc}
                    <div class="row-meta">${escapeHtml(cat.public_name || cat.name)}</div>
                </td>
                <td>${money(item.price)}${item.price_double ? ' / ' + money(item.price_double) : ''}</td>
                <td><span class="status-pill ${active ? 'ok' : 'off'}">${active ? 'Activo' : 'Desactivado'}</span></td>
                <td>
                    <button type="button" class="btn btn-sm ${published ? 'btn-primary' : 'btn-secondary'}" data-pub-item="${item.id}" data-published="${published ? '1' : '0'}" title="Publicado en Carta QR">
                        ${published ? 'Publicado ON' : 'Publicado OFF'}
                    </button>
                </td>
                <td>${item.sort_order ?? 0}</td>
                <td class="row-actions">
                    <button type="button" class="btn btn-secondary btn-sm" data-edit-item="${item.id}">Editar</button>
                    <label class="btn btn-secondary btn-sm" for="photo-file-${item.id}">Cambiar foto</label>
                    <input type="file" id="photo-file-${item.id}" class="sr-only" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" data-photo-item="${item.id}">
                    <button type="button" class="btn btn-secondary btn-sm" data-clear-photo="${item.id}">Quitar foto</button>
                </td>
            </tr>`;
        }).join('');

        body.querySelectorAll('[data-edit-item]').forEach((b) => b.addEventListener('click', () => {
            const item = findItem(+b.dataset.editItem);
            if (item) openItem(selectedCategoryId, item);
        }));
        body.querySelectorAll('[data-pub-item]').forEach((b) => b.addEventListener('click', async () => {
            const id = +b.dataset.pubItem;
            const item = findItem(id);
            if (!item) return;
            const next = b.dataset.published !== '1';
            await api('save_item', {
                item: {
                    id: item.id,
                    category_id: item.category_id,
                    name: item.name,
                    description: item.description || '',
                    price: item.price,
                    price_double: item.price_double,
                    sort_order: item.sort_order || 0,
                    badge: item.badge || null,
                    active: !!item.active,
                    published: next,
                },
            });
            toast(next ? 'Publicado en Carta QR' : 'Oculto en Carta QR');
            await refreshMenuKeepContext();
        }));
        body.querySelectorAll('input[data-photo-item]').forEach((inp) => {
            inp.addEventListener('change', async () => {
                const id = +inp.dataset.photoItem;
                const file = inp.files && inp.files[0];
                if (!file) return;
                try {
                    await apiUpload('set_item_image', { id }, file);
                    toast('Foto actualizada');
                    await refreshMenuKeepContext();
                } catch (err) {
                    toast(err.message || 'No se pudo subir', 'error');
                } finally {
                    inp.value = '';
                }
            });
        });
        body.querySelectorAll('[data-clear-photo]').forEach((b) => b.addEventListener('click', async () => {
            const id = +b.dataset.clearPhoto;
            if (!(await askConfirm('¿Quitar la foto? El producto no se elimina; la Carta mostrará el logo.', 'Quitar foto'))) return;
            await api('clear_item_image', { id });
            toast('Foto quitada');
            await refreshMenuKeepContext();
        }));
    }

    function findItem(id) {
        for (const c of categories) {
            const i = (c.items || []).find((x) => x.id === id);
            if (i) return i;
        }
        return null;
    }

    function openCat(id = null) {
        const cat = id ? categories.find((c) => c.id === id) : null;
        $('#categoryModalTitle').textContent = cat ? 'Editar categoría' : 'Nueva categoría';
        $('#categoryId').value = cat?.id || '';
        $('#categoryName').value = cat?.name || '';
        $('#categoryOrder').value = cat?.sort_order ?? 0;
        $('#categoryActive').checked = cat ? !!cat.active : true;
        $('#categoryPublished').checked = cat ? (cat.published === undefined ? true : !!cat.published) : true;
        openModal('#categoryModal');
        $('#categoryName')?.focus();
    }

    function updateItemPhotoPreview(item) {
        const img = $('#itemPhotoPreview');
        const label = $('#itemPhotoFallbackLabel');
        if (!img) return;
        if (item?.image_url && !item.image_fallback) {
            img.src = item.image_url;
            img.hidden = false;
            if (label) label.textContent = item.image_key ? 'Foto asignada' : 'Foto (legacy)';
            return;
        }
        img.hidden = true;
        img.removeAttribute('src');
        if (label) label.textContent = 'Sin foto → logo Fuente Cabrina';
    }

    function openItem(categoryId, item = null) {
        $('#itemModalTitle').textContent = item ? 'Editar producto' : 'Nuevo producto';
        $('#itemId').value = item?.id || '';
        $('#itemCategoryId').value = categoryId;
        $('#itemName').value = item?.name || '';
        $('#itemDescription').value = item?.description || '';
        $('#itemPrice').value = item?.price ?? '';
        $('#itemPriceDouble').value = item?.price_double ?? '';
        $('#itemOrder').value = item?.sort_order ?? 0;
        $('#itemBadge').value = item?.badge || (Array.isArray(item?.badges) ? (item.badges[0]?.label || item.badges[0]) : '') || '';
        $('#itemActive').checked = item ? !!item.active : true;
        $('#itemPublished').checked = item ? (item.published === undefined ? true : !!item.published) : true;
        const file = $('#itemPhotoFile');
        if (file) file.value = '';
        updateItemPhotoPreview(item);
        openModal('#itemModal');
        $('#itemName')?.focus();
    }

    $('#btnNewCategory')?.addEventListener('click', () => openCat());
    $('#btnNewProduct')?.addEventListener('click', () => {
        if (!selectedCategoryId) {
            toast('Crea o selecciona una categoría primero', 'error');
            return;
        }
        openItem(selectedCategoryId);
    });
    $('#menuSearch')?.addEventListener('input', renderMenuTable);
    $('#menuStatusFilter')?.addEventListener('click', (ev) => {
        const btn = ev.target.closest('[data-status]');
        if (!btn) return;
        menuStatusFilter = btn.dataset.status || 'all';
        $('#menuStatusFilter').querySelectorAll('.filter-chip').forEach((c) => {
            c.classList.toggle('is-active', c.dataset.status === menuStatusFilter);
        });
        renderMenuTable();
    });

    $('#btnClearItemPhoto')?.addEventListener('click', async () => {
        const id = parseInt($('#itemId')?.value || '0', 10);
        if (!id) {
            toast('Guarda el producto antes de quitar la foto', 'error');
            return;
        }
        if (!(await askConfirm('¿Quitar la foto de este producto? No se elimina el producto.', 'Quitar foto'))) return;
        await api('clear_item_image', { id });
        updateItemPhotoPreview({ image_fallback: true });
        toast('Foto quitada (fallback logo)');
        await refreshMenuKeepContext();
    });

    $('#itemPhotoFile')?.addEventListener('change', async (ev) => {
        const id = parseInt($('#itemId')?.value || '0', 10);
        const file = ev.target.files && ev.target.files[0];
        if (!file) return;
        if (!id) {
            toast('Guarda el producto antes de cambiar la foto', 'error');
            ev.target.value = '';
            return;
        }
        try {
            const data = await apiUpload('set_item_image', { id }, file);
            updateItemPhotoPreview({
                image_url: data.image_url,
                image_fallback: data.image_fallback,
                image_key: data.image_key,
            });
            toast('Foto actualizada');
            await refreshMenuKeepContext();
        } catch (err) {
            toast(err.message || 'No se pudo subir la foto', 'error');
        } finally {
            ev.target.value = '';
        }
    });

    function renderBulkPhotosTable() {
        const body = $('#bulkPhotosBody');
        if (!body) return;
        if (!bulkPhotoTargets.length) {
            body.innerHTML = '<tr><td colspan="4" class="empty-state">Cargando lista…</td></tr>';
            return;
        }
        body.innerHTML = bulkPhotoTargets.map((t, idx) => {
            const id = t.id || '';
            const missing = !t.found;
            const thumb = {
                image_url: t.image_url,
                image_fallback: t.image_fallback,
            };
            return `
            <tr data-bulk-id="${id}" data-bulk-idx="${idx}">
                <td>
                    <strong>${escapeHtml(t.commercial)}</strong>
                    ${missing
                        ? '<div class="row-flag">ID no encontrado — no crear duplicado</div>'
                        : `<div class="row-meta">POS #${id}: ${escapeHtml(t.pos_name || '')} · ${escapeHtml(t.category_pos || '')}</div>`}
                </td>
                <td class="col-thumb">${missing ? '—' : thumbHtml(thumb)}</td>
                <td>
                    <input type="file" class="bulk-file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" ${missing ? 'disabled' : ''} data-bulk-idx="${idx}">
                </td>
                <td class="bulk-status" data-bulk-status="${idx}">Pendiente</td>
            </tr>`;
        }).join('');
    }

    async function loadBulkPhotoTargets() {
        if (!window.APP_IS_ADMIN) return;
        const data = await api('get_bulk_photo_targets');
        bulkPhotoTargets = data.targets || [];
        renderBulkPhotosTable();
    }

    $('#btnBulkPhotos')?.addEventListener('click', async () => {
        const panel = $('#bulkPhotosPanel');
        if (!panel) return;
        panel.hidden = !panel.hidden;
        if (!panel.hidden) {
            try {
                await loadBulkPhotoTargets();
            } catch (err) {
                toast(err.message || 'No se pudo cargar la lista', 'error');
            }
        }
    });

    $('#btnBulkUpload')?.addEventListener('click', async () => {
        if (!window.APP_IS_ADMIN) {
            toast('Solo ADMIN puede usar la carga inicial', 'error');
            return;
        }
        const rows = $$('#bulkPhotosBody tr');
        let ok = 0;
        let fail = 0;
        for (const row of rows) {
            const id = parseInt(row.dataset.bulkId || '0', 10);
            const idx = row.dataset.bulkIdx;
            const statusEl = row.querySelector(`[data-bulk-status="${idx}"]`);
            const fileInput = row.querySelector('.bulk-file');
            const file = fileInput?.files?.[0];
            if (!id) {
                if (statusEl) statusEl.textContent = 'Omitido';
                continue;
            }
            if (!file) {
                if (statusEl) statusEl.textContent = 'Sin archivo';
                continue;
            }
            if (statusEl) {
                statusEl.textContent = 'Procesando...';
                statusEl.classList.remove('ok', 'err');
            }
            try {
                // Asociación por ID (no por nombre de archivo ni string)
                await apiUpload('set_item_image', { id }, file);
                if (statusEl) {
                    statusEl.textContent = 'OK';
                    statusEl.classList.add('ok');
                }
                ok += 1;
            } catch (err) {
                if (statusEl) {
                    statusEl.textContent = 'Error: ' + (err.message || 'falló');
                    statusEl.classList.add('err');
                }
                fail += 1;
            }
        }
        toast(`Carga terminada: ${ok} OK, ${fail} error(es)`);
        await refreshMenuKeepContext();
        await loadBulkPhotoTargets();
    });

    async function refreshMenuKeepContext() {
        const scrollY = $('#adminContent')?.scrollTop || 0;
        const keepCat = selectedCategoryId;
        await loadMenu();
        if (keepCat) selectedCategoryId = keepCat;
        renderMenuCats();
        renderMenuTable();
        if ($('#adminContent')) $('#adminContent').scrollTop = scrollY;
    }

    $('#categoryForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const dialog = $('#categoryModal');
        if (dialog?.dataset.busy === '1') return;
        const name = $('#categoryName').value.trim();
        if (!name) {
            toast('El nombre es obligatorio', 'error');
            $('#categoryName')?.focus();
            return;
        }
        setModalBusy(dialog, true);
        try {
            const data = await api('save_category', {
                category: {
                    id: $('#categoryId').value || null,
                    name,
                    sort_order: parseInt($('#categoryOrder').value, 10) || 0,
                    active: $('#categoryActive').checked,
                    published: $('#categoryPublished').checked,
                },
            });
            closeModal(dialog);
            toast('Cambios guardados');
            if (data?.id) selectedCategoryId = data.id;
            await refreshMenuKeepContext();
        } catch (err) {
            setModalBusy(dialog, false);
            toast(err.message || 'No se pudo guardar', 'error');
        }
    });

    $('#itemForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const dialog = $('#itemModal');
        if (dialog?.dataset.busy === '1') return;
        const name = $('#itemName').value.trim();
        const priceRaw = $('#itemPrice').value;
        const price = parseFloat(priceRaw);
        if (!name) {
            toast('El nombre es obligatorio', 'error');
            $('#itemName')?.focus();
            return;
        }
        if (priceRaw === '' || Number.isNaN(price) || price < 0) {
            toast('Precio inválido', 'error');
            $('#itemPrice')?.focus();
            return;
        }
        setModalBusy(dialog, true);
        try {
            await api('save_item', {
                item: {
                    id: $('#itemId').value || null,
                    category_id: parseInt($('#itemCategoryId').value, 10),
                    name,
                    description: $('#itemDescription').value.trim(),
                    price,
                    price_double: $('#itemPriceDouble').value !== '' ? parseFloat($('#itemPriceDouble').value) : null,
                    sort_order: parseInt($('#itemOrder').value, 10) || 0,
                    badge: $('#itemBadge').value.trim() || null,
                    active: $('#itemActive').checked,
                    published: $('#itemPublished').checked,
                    ingredients: [],
                    extras: [],
                },
            });
            closeModal(dialog);
            toast('Cambios guardados');
            await refreshMenuKeepContext();
        } catch (err) {
            setModalBusy(dialog, false);
            toast(err.message || 'No se pudo guardar', 'error');
        }
    });

    // ---- Equipo / Usuarios ----
    async function loadUsers(query = '') {
        const body = $('#usersList');
        if (!body) return;
        try {
            const data = await api('list_users', query ? { q: query } : {});
            const team = data.users || [];
            if (!team.length) {
                body.innerHTML = '<tr><td colspan="6" class="empty-state">Sin integrantes</td></tr>';
                return;
            }
            body.innerHTML = team.map((u) => {
                // Solo mostrar si existe campo real de último acceso (no inventar con updated_at).
                const last = u.last_login || u.last_access || null;
                return `
                <tr class="${u.active ? '' : 'inactive'}">
                    <td><strong>${escapeHtml(u.display_name || u.name)}</strong></td>
                    <td>${escapeHtml(u.username || '')}</td>
                    <td>${escapeHtml(roleLabel(u.role))}</td>
                    <td><span class="status-pill ${u.active ? 'ok' : 'off'}">${u.active ? 'Activa' : 'Inactiva'}</span></td>
                    <td>${last ? escapeHtml(fmtDate(last)) : '—'}</td>
                    <td class="row-actions">
                        ${(window.APP_IS_ADMIN || u.role === 'mesera' || u.role === 'cajera') ? `
                            <button type="button" class="btn btn-secondary btn-sm" data-edit-user="${u.id}">Editar</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-reset-pass="${u.id}">Resetear contraseña</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-toggle-user="${u.id}" data-active="${u.active ? 0 : 1}">${u.active ? 'Desactivar' : 'Activar'}</button>
                            ${window.APP_IS_ADMIN ? `<button type="button" class="btn btn-danger btn-sm" data-del-user="${u.id}">Eliminar</button>` : ''}
                        ` : '—'}
                    </td>
                </tr>`;
            }).join('');

            body.querySelectorAll('[data-del-user]').forEach((b) => b.addEventListener('click', async () => {
                if (!(await askConfirm('¿Eliminar? Si tiene actividad se desactivará.', 'Eliminar usuario'))) return;
                const res = await api('delete_user', { id: +b.dataset.delUser });
                toast(res.message || (res.deactivated ? 'Desactivada' : 'Eliminada'));
                loadUsers($('#teamSearch')?.value || '');
            }));
            body.querySelectorAll('[data-toggle-user]').forEach((b) => b.addEventListener('click', async () => {
                await api('set_user_active', { id: +b.dataset.toggleUser, active: +b.dataset.active === 1 });
                toast('Estado actualizado');
                loadUsers($('#teamSearch')?.value || '');
            }));
            body.querySelectorAll('[data-reset-pass]').forEach((b) => b.addEventListener('click', () => {
                const u = team.find((x) => String(x.id) === String(b.dataset.resetPass));
                $('#resetPassUserId').value = b.dataset.resetPass;
                $('#resetPassLabel').textContent = u ? `Usuario: ${u.username}` : '';
                $('#resetPassValue').value = '';
                $('#resetPassConfirm').value = '';
                openModal('#resetPassModal');
            }));
            body.querySelectorAll('[data-edit-user]').forEach((b) => b.addEventListener('click', () => {
                const u = team.find((x) => String(x.id) === String(b.dataset.editUser));
                if (!u) return;
                $('#userModalTitle').textContent = 'Editar integrante';
                $('#userEditId').value = u.id;
                $('#userUsername').value = u.username || '';
                $('#userDisplayName').value = u.display_name || u.name || '';
                if ($('#userRole') && $('#userRole').tagName === 'SELECT') {
                    $('#userRole').value = u.role === 'cajera' ? 'mesera' : (u.role || 'mesera');
                }
                $('#userPassword').value = '';
                $('#userPassword').required = false;
                $('#userPasswordHint').textContent = 'Deja la contraseña vacía para no cambiarla aquí (usa Resetear).';
                openModal('#userModal');
            }));
        } catch (err) {
            body.innerHTML = `<tr><td colspan="6" class="empty-state">${escapeHtml(err.message)}</td></tr>`;
        }
    }

    $('#btnTeamSearch')?.addEventListener('click', () => loadUsers($('#teamSearch')?.value || ''));
    $('#teamSearch')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); loadUsers($('#teamSearch').value || ''); }
    });

    $('#btnNewUser')?.addEventListener('click', () => {
        $('#userModalTitle').textContent = window.APP_IS_ADMIN ? 'Nuevo usuario' : 'Nueva Mesera/Cajera';
        $('#userEditId').value = '';
        $('#userUsername').value = '';
        $('#userDisplayName').value = '';
        $('#userPassword').value = '';
        $('#userPassword').required = true;
        $('#userPasswordHint').textContent = 'Mín. 8 caracteres, letras y números. No PIN corto.';
        if ($('#userRole') && !window.APP_IS_ADMIN) $('#userRole').value = 'mesera';
        openModal('#userModal');
    });

    $('#userForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = $('#userEditId').value;
        const role = window.APP_IS_ADMIN ? ($('#userRole')?.value || 'mesera') : 'mesera';
        if (editId) {
            await api('update_user', {
                id: +editId,
                username: $('#userUsername').value.trim(),
                display_name: $('#userDisplayName').value.trim(),
                role,
            });
            if ($('#userPassword').value) {
                await api('change_user_password', { id: +editId, password: $('#userPassword').value });
            }
            toast('Actualizado');
        } else {
            await api('create_user', {
                username: $('#userUsername').value.trim(),
                display_name: $('#userDisplayName').value.trim(),
                role,
                password: $('#userPassword').value,
            });
            toast('Creado');
        }
        closeModal('#userModal');
        loadUsers($('#teamSearch')?.value || '');
    });

    $('#resetPassForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const a = $('#resetPassValue').value;
        const b = $('#resetPassConfirm').value;
        if (a !== b) { toast('Las contraseñas no coinciden', 'error'); return; }
        await api('change_user_password', { id: +$('#resetPassUserId').value, password: a });
        closeModal('#resetPassModal');
        toast('Contraseña restablecida');
    });

    $('#ownProfileForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        await api('update_own_profile', { display_name: $('#ownDisplayName').value.trim() });
        toast('Nombre actualizado');
    });
    $('#passwordForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        await api('change_own_password', {
            current_password: $('#currentPassword').value,
            new_password: $('#newPassword').value,
        });
        $('#currentPassword').value = '';
        $('#newPassword').value = '';
        toast('Contraseña actualizada');
    });

    // ---- Inventario ----
    function fillMoveSelect(preferredId = null) {
        const sel = $('#moveItemSelect');
        if (!sel) return;
        sel.innerHTML = inventoryCache.map((i) =>
            `<option value="${i.id}">${escapeHtml(i.name)} (${i.quantity} ${escapeHtml(i.unit)})</option>`
        ).join('');
        if (preferredId) sel.value = String(preferredId);
        $('#moveItemId').value = sel.value || '';
        const item = inventoryCache.find((x) => String(x.id) === String(sel.value));
        $('#moveItemLabel').textContent = item ? `Stock actual: ${item.quantity} ${item.unit}` : '';
    }

    function openMoveModal(type = 'entrada', itemId = null) {
        if (!inventoryCache.length) {
            toast('No hay ítems de inventario', 'error');
            return;
        }
        $('#moveType').value = type;
        $('#moveModalTitle').textContent = type === 'entrada' ? 'Entrada de stock' : (type === 'salida' ? 'Salida de stock' : 'Ajuste de stock');
        fillMoveSelect(itemId);
        $('#moveQty').value = '';
        $('#moveNote').value = '';
        openModal('#inventoryMoveModal');
    }

    $('#moveItemSelect')?.addEventListener('change', () => {
        $('#moveItemId').value = $('#moveItemSelect').value;
        const item = inventoryCache.find((x) => String(x.id) === String($('#moveItemSelect').value));
        $('#moveItemLabel').textContent = item ? `Stock actual: ${item.quantity} ${item.unit}` : '';
    });

    async function loadInventory() {
        if (!window.APP_CAN?.inventory) return;
        const data = await post('../api/inventory.php', { action: 'list' });
        invUnits = data.units || {};
        inventoryCache = data.items || [];
        const alerts = data.alerts || [];
        const alertEl = $('#inventoryAlerts');
        if (alertEl) {
            if (alerts.length) {
                alertEl.hidden = false;
                alertEl.textContent = `Stock bajo: ${alerts.map((a) => a.name).join(', ')}`;
            } else {
                alertEl.hidden = true;
                alertEl.textContent = '';
            }
        }

        const low = inventoryCache.filter((i) => Number(i.quantity) <= Number(i.min_stock)).length;
        const stockSum = inventoryCache.reduce((s, i) => s + Number(i.quantity || 0), 0);
        const movesToday = Number(data.moves_today || 0);
        const kpis = $('#inventoryKpis');
        if (kpis) {
            kpis.innerHTML = `
                <div class="kpi"><span>Stock total</span><strong>${stockSum}</strong></div>
                <div class="kpi"><span>Bajo stock</span><strong>${low}</strong></div>
                <div class="kpi"><span>Movimientos hoy</span><strong>${movesToday}</strong></div>
            `;
        }

        const body = $('#inventoryList');
        if (!body) return;
        if (!inventoryCache.length) {
            body.innerHTML = '<tr><td colspan="7" class="empty-state">Sin ítems</td></tr>';
            return;
        }
        body.innerHTML = inventoryCache.map((i) => {
            const lowStock = Number(i.quantity) <= Number(i.min_stock);
            return `
            <tr>
                <td><strong>${escapeHtml(i.name)}</strong></td>
                <td>${escapeHtml(i.control_type)}</td>
                <td>${escapeHtml(i.unit)}</td>
                <td>${i.quantity}</td>
                <td>${i.min_stock}</td>
                <td>
                    <span class="status-pill ${!i.active ? 'off' : (lowStock ? 'warn' : 'ok')}">
                        ${!i.active ? 'Inactivo' : (lowStock ? 'Bajo stock' : 'OK')}
                    </span>
                </td>
                <td class="row-actions">
                    <button type="button" class="btn btn-secondary btn-sm" data-inv-edit="${i.id}">Editar</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-inv-move="${i.id}">Movimiento</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-inv-hist="${i.id}">Historial</button>
                    <button type="button" class="btn btn-danger btn-sm" data-inv-del="${i.id}">Eliminar</button>
                </td>
            </tr>`;
        }).join('');

        body.querySelectorAll('[data-inv-edit]').forEach((b) => b.addEventListener('click', () => {
            openInv(inventoryCache.find((x) => x.id === +b.dataset.invEdit));
        }));
        body.querySelectorAll('[data-inv-move]').forEach((b) => b.addEventListener('click', () => openMoveModal('entrada', +b.dataset.invMove)));
        body.querySelectorAll('[data-inv-hist]').forEach((b) => b.addEventListener('click', async () => {
            const h = await post('../api/inventory.php', { action: 'history', id: +b.dataset.invHist });
            $('#inventoryHistory').innerHTML = `<div class="table-wrap"><table class="data-table"><thead><tr><th>Fecha</th><th>Tipo</th><th>Cant</th><th>Antes</th><th>Después</th><th>Usuario</th><th>Nota</th></tr></thead><tbody>
                ${(h.history || []).map((r) => `<tr>
                    <td>${escapeHtml(r.created_at)}</td><td>${escapeHtml(r.type)}</td><td>${r.quantity}</td>
                    <td>${r.stock_before ?? '—'}</td><td>${r.stock_after ?? '—'}</td>
                    <td>${escapeHtml(r.user_name || '')}</td><td>${escapeHtml(r.note || '')}</td>
                </tr>`).join('') || '<tr><td colspan="7" class="empty-state">Sin movimientos</td></tr>'}
            </tbody></table></div>`;
            openModal('#inventoryHistoryModal');
        }));
        body.querySelectorAll('[data-inv-del]').forEach((b) => b.addEventListener('click', async () => {
            if (!(await askConfirm('¿Eliminar este ítem de inventario?', 'Eliminar'))) return;
            await post('../api/inventory.php', { action: 'delete', id: +b.dataset.invDel });
            toast('Eliminado');
            loadInventory();
        }));
        fillUnits($('#invControlType')?.value || 'cantidad');
    }

    function fillUnits(type) {
        const sel = $('#invUnit');
        if (!sel) return;
        const list = invUnits[type] || ['unidad'];
        sel.innerHTML = list.map((u) => `<option value="${u}">${u}</option>`).join('');
    }

    function openInv(item = null) {
        $('#inventoryModalTitle').textContent = item ? 'Editar ítem' : 'Nuevo ítem';
        $('#invId').value = item?.id || '';
        $('#invName').value = item?.name || '';
        $('#invControlType').value = item?.control_type || 'cantidad';
        fillUnits($('#invControlType').value);
        $('#invUnit').value = item?.unit || 'unidad';
        $('#invQty').value = item?.quantity ?? 0;
        $('#invMin').value = item?.min_stock ?? 0;
        $('#invActive').checked = item ? !!item.active : true;
        $('#invQty').disabled = !!item;
        openModal('#inventoryModal');
    }

    $('#btnNewInventory')?.addEventListener('click', () => openInv());
    $('#btnInvEntrada')?.addEventListener('click', () => openMoveModal('entrada'));
    $('#btnInvSalida')?.addEventListener('click', () => openMoveModal('salida'));
    $('#btnInvAjuste')?.addEventListener('click', () => openMoveModal('ajuste'));
    $('#invControlType')?.addEventListener('change', () => fillUnits($('#invControlType').value));

    $('#inventoryForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = $('#invId').value;
        if (id) {
            await post('../api/inventory.php', {
                action: 'update',
                id: +id,
                name: $('#invName').value.trim(),
                control_type: $('#invControlType').value,
                unit: $('#invUnit').value,
                min_stock: parseFloat($('#invMin').value) || 0,
                active: $('#invActive').checked,
            });
        } else {
            await post('../api/inventory.php', {
                action: 'create',
                name: $('#invName').value.trim(),
                control_type: $('#invControlType').value,
                unit: $('#invUnit').value,
                quantity: parseFloat($('#invQty').value) || 0,
                min_stock: parseFloat($('#invMin').value) || 0,
            });
        }
        closeModal('#inventoryModal');
        toast('Inventario guardado');
        loadInventory();
    });

    $('#inventoryMoveForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = +($('#moveItemSelect')?.value || $('#moveItemId').value);
        await post('../api/inventory.php', {
            action: 'move',
            id,
            type: $('#moveType').value,
            quantity: parseFloat($('#moveQty').value) || 0,
            note: $('#moveNote').value.trim(),
        });
        closeModal('#inventoryMoveModal');
        toast('Movimiento registrado');
        loadInventory();
    });

    // ---- Stats ----
    const CHART_COLORS = ['#1a1a1a', '#5c564e', '#8a8175', '#b7aa98', '#8B7355', '#6b6560', '#333333', '#999999', '#444444', '#c4a882', '#d9d0c2'];

    function rangeDates(whichtype) {
        const to = new Date();
        const from = new Date();
        if (whichtype === 'today') { /* same day */ }
        else if (whichtype === 'week') from.setDate(to.getDate() - 6);
        else if (whichtype === 'month') from.setDate(1);
        else if (whichtype === 'year') { from.setMonth(0); from.setDate(1); }
        const fmt = (d) => d.toISOString().slice(0, 10);
        $('#statsFrom').value = fmt(from);
        $('#statsTo').value = fmt(to);
        $$('[data-range]').forEach((b) => b.classList.toggle('active', b.dataset.range === whichtype));
    }

    document.querySelectorAll('[data-range]').forEach((b) => b.addEventListener('click', () => {
        rangeDates(b.dataset.range);
        loadStats();
    }));

    function fmtDay(d) {
        if (!d) return '—';
        if (typeof d === 'string') return d;
        return d.d || d.date || '—';
    }

    function renderHBarProducts(products) {
        const box = $('#chartBarsHtml');
        if (!box) return;
        if (!products.length) {
            box.innerHTML = '<p class="empty-state">Sin productos en el período</p>';
            return;
        }
        const maxUnits = Math.max(...products.map((p) => Number(p.units || p.total_qty || 0)), 1);
        box.innerHTML = products.slice(0, 10).map((p, i) => {
            const units = Number(p.units || p.total_qty || 0);
            const revenue = Number(p.revenue || p.total_amount || 0);
            const pct = Math.max(4, (units / maxUnits) * 100);
            return `<div class="hbar-row" title="${escapeHtml(p.item_name || '')}: ${units} u · ${money(revenue)}">
                <div class="hbar-name">${i + 1}. ${escapeHtml(p.item_name || '')}</div>
                <div class="hbar-track"><div class="hbar-fill" style="width:${pct}%;background:${CHART_COLORS[i % CHART_COLORS.length]}"></div></div>
                <div class="hbar-meta">${units} u · ${money(revenue)}</div>
            </div>`;
        }).join('');
    }

    function renderDonutWithLegend(canvas, products) {
        const legend = $('#chartDonutLegend');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const top = products.slice(0, 5);
        const rest = products.slice(5);
        const restRevenue = rest.reduce((s, p) => s + Number(p.revenue || p.total_amount || 0), 0);
        const slices = top.map((p, i) => ({
            name: p.item_name || 'Producto',
            value: Number(p.revenue || p.total_amount || 0),
            units: Number(p.units || p.total_qty || 0),
            color: CHART_COLORS[i % CHART_COLORS.length],
        }));
        if (restRevenue > 0) {
            slices.push({
                name: 'Otros',
                value: restRevenue,
                units: rest.reduce((s, p) => s + Number(p.units || p.total_qty || 0), 0),
                color: CHART_COLORS[5],
            });
        }
        const total = slices.reduce((s, x) => s + x.value, 0) || 1;
        let a = -Math.PI / 2;
        const cx = canvas.width / 2;
        const cy = canvas.height / 2;
        const r = Math.min(cx, cy) * 0.78;
        slices.forEach((slice) => {
            const b = a + (slice.value / total) * Math.PI * 2;
            ctx.beginPath();
            ctx.moveTo(cx, cy);
            ctx.arc(cx, cy, r, a, b);
            ctx.closePath();
            ctx.fillStyle = slice.color;
            ctx.fill();
            a = b;
        });
        ctx.beginPath();
        ctx.fillStyle = '#fff';
        ctx.arc(cx, cy, r * 0.48, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = '#1a1a1a';
        ctx.font = 'bold 12px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(money(total), cx, cy - 2);
        ctx.font = '11px sans-serif';
        ctx.fillStyle = '#6b6560';
        ctx.fillText('total', cx, cy + 14);

        if (legend) {
            legend.innerHTML = slices.map((s) => {
                const pct = ((s.value / total) * 100).toFixed(1);
                return `<li><span class="swatch" style="background:${s.color}"></span>
                    <span><strong>${escapeHtml(s.name)}</strong> · ${pct}% · ${money(s.value)} · ${s.units} u</span></li>`;
            }).join('');
        }
    }

    function renderLineWithTips(canvas, points) {
        const tip = $('#chartLineTip');
        const legend = $('#chartLineLegend');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        if (!points.length) {
            ctx.fillStyle = '#6b6560';
            ctx.font = '13px sans-serif';
            ctx.fillText('Sin ventas en el período', 24, canvas.height / 2);
            if (legend) legend.innerHTML = '';
            return;
        }
        const padL = 54;
        const padR = 16;
        const padT = 16;
        const padB = 36;
        const max = Math.max(...points.map((p) => Number(p.revenue || p.t || 0)), 1);
        const plotW = canvas.width - padL - padR;
        const plotH = canvas.height - padT - padB;

        ctx.strokeStyle = '#e6e0d6';
        ctx.fillStyle = '#6b6560';
        ctx.font = '11px sans-serif';
        ctx.beginPath();
        ctx.moveTo(padL, padT);
        ctx.lineTo(padL, padT + plotH);
        ctx.lineTo(padL + plotW, padT + plotH);
        ctx.stroke();
        ctx.fillText(money(max), 4, padT + 10);
        ctx.fillText('$0', 18, padT + plotH);

        const coords = points.map((p, i) => {
            const x = padL + (i * plotW) / Math.max(points.length - 1, 1);
            const y = padT + plotH - (Number(p.revenue || p.t || 0) / max) * plotH;
            return { x, y, p };
        });

        ctx.strokeStyle = '#1a1a1a';
        ctx.lineWidth = 2;
        ctx.beginPath();
        coords.forEach((c, i) => { if (i === 0) ctx.moveTo(c.x, c.y); else ctx.lineTo(c.x, c.y); });
        ctx.stroke();
        coords.forEach((c) => {
            ctx.beginPath();
            ctx.fillStyle = '#1a1a1a';
            ctx.arc(c.x, c.y, 3.5, 0, Math.PI * 2);
            ctx.fill();
            if (points.length <= 10 || coords.indexOf(c) % Math.ceil(points.length / 8) === 0) {
                ctx.fillStyle = '#6b6560';
                ctx.font = '10px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(String(c.p.d || c.p.date || '').slice(5), c.x, padT + plotH + 16);
            }
        });

        if (legend) {
            legend.innerHTML = `<li><span class="swatch" style="background:#1a1a1a"></span>
                <span>Línea negra = monto vendido diario · puntos = días con ventas</span></li>`;
        }

        canvas.onmousemove = (ev) => {
            if (!tip) return;
            const rect = canvas.getBoundingClientRect();
            const mx = (ev.clientX - rect.left) * (canvas.width / rect.width);
            let nearest = coords[0];
            let best = Infinity;
            coords.forEach((c) => {
                const d = Math.abs(c.x - mx);
                if (d < best) { best = d; nearest = c; }
            });
            if (best > 28) { tip.hidden = true; return; }
            const rev = Number(nearest.p.revenue || nearest.p.t || 0);
            const orders = Number(nearest.p.orders || nearest.p.c || 0);
            tip.hidden = false;
            tip.textContent = `${nearest.p.d || nearest.p.date}: ${money(rev)} · ${orders} venta(s)`;
            tip.style.left = `${(nearest.x / canvas.width) * 100}%`;
            tip.style.top = `${(nearest.y / canvas.height) * 100}%`;
        };
        canvas.onmouseleave = () => { if (tip) tip.hidden = true; };
    }

    async function loadPeriodTiles() {
        if (!window.APP_CAN?.stats || !$('#statsPeriodKpis')) return;
        const today = new Date();
        const fmt = (d) => d.toISOString().slice(0, 10);
        const ranges = {
            day: [fmt(today), fmt(today)],
            week: [(() => { const f = new Date(today); f.setDate(f.getDate() - 6); return fmt(f); })(), fmt(today)],
            month: [(() => { const f = new Date(today.getFullYear(), today.getMonth(), 1); return fmt(f); })(), fmt(today)],
            year: [(() => { const f = new Date(today.getFullYear(), 0, 1); return fmt(f); })(), fmt(today)],
        };
        const results = {};
        for (const [key, [from, to]] of Object.entries(ranges)) {
            try {
                const data = await post('../api/stats.php', { action: 'summary', from, to });
                results[key] = data.summary?.grand_total || 0;
            } catch {
                results[key] = 0;
            }
        }
        $('#statsPeriodKpis').innerHTML = `
            <div class="kpi"><span>Venta día</span><strong>${money(results.day)}</strong></div>
            <div class="kpi"><span>Semana</span><strong>${money(results.week)}</strong></div>
            <div class="kpi"><span>Mes</span><strong>${money(results.month)}</strong></div>
            <div class="kpi"><span>Año</span><strong>${money(results.year)}</strong></div>
        `;
    }

    async function loadStats() {
        if (!window.APP_CAN?.stats) return;
        const from = $('#statsFrom')?.value;
        const to = $('#statsTo')?.value;
        if ($('#statsPeriodLabel')) {
            $('#statsPeriodLabel').textContent = `Período seleccionado: ${from} → ${to}`;
        }
        const data = await post('../api/stats.php', { action: 'summary', from, to });
        const s = data.summary;
        const products = s.top10 || s.top_products || [];
        const top = s.top_product && typeof s.top_product === 'object' ? s.top_product : products[0];
        const topName = top?.item_name || '—';
        const topUnits = top ? Number(top.units || top.total_qty || 0) : 0;

        await loadPeriodTiles();

        $('#statsKpis').innerHTML = `
            <div class="kpi"><span>Venta total</span><strong>${money(s.grand_total)}</strong></div>
            <div class="kpi"><span>Cantidad de ventas</span><strong>${s.orders_count ?? 0}</strong></div>
            <div class="kpi"><span>Ticket promedio</span><strong>${money(s.avg_ticket ?? 0)}</strong></div>
            <div class="kpi"><span>Producto más vendido</span><strong>${escapeHtml(topName)}<br><small style="font-weight:500;color:#6b6560">${topUnits} unidades</small></strong></div>
            <div class="kpi"><span>Mejor día</span><strong>${escapeHtml(fmtDay(s.best_day))}<br><small style="font-weight:500;color:#6b6560">${money(s.best_day?.revenue || s.best_day?.t || 0)}</small></strong></div>
            <div class="kpi"><span>Peor día con actividad</span><strong>${escapeHtml(fmtDay(s.worst_day))}<br><small style="font-weight:500;color:#6b6560">${money(s.worst_day?.revenue || s.worst_day?.t || 0)}</small></strong></div>
        `;

        const hasData = !!s.has_data || Number(s.orders_count || 0) > 0;
        if ($('#statsEmpty')) $('#statsEmpty').hidden = hasData;
        if ($('#statsChartsWrap')) $('#statsChartsWrap').hidden = !hasData;
        if (!hasData) {
            $('#statsPanel').textContent = 'No hay ventas registradas para este período.';
            return;
        }

        renderLineWithTips($('#chartLine'), s.daily || []);
        renderHBarProducts(products);
        renderDonutWithLegend($('#chartDonut'), products);
        $('#statsRanking').innerHTML = (s.daily || [])
            .slice().sort((a, b) => Number(b.revenue || b.t || 0) - Number(a.revenue || a.t || 0))
            .slice(0, 10)
            .map((d) => `<li><span>${escapeHtml(d.d || d.date)} — ${money(d.revenue || d.t || 0)} — ${d.orders || d.c || 0} ventas</span></li>`).join('')
            || '<li>Sin datos</li>';
        $('#statsPanel').textContent = `Precios históricos de order_items · ${s.active_days || 0} día(s) con actividad · TZ ${s.timezone || ''}`;
    }

    $('#btnLoadStats')?.addEventListener('click', loadStats);
    $('#btnStatsExcel')?.addEventListener('click', () => {
        const from = $('#statsFrom').value;
        const to = $('#statsTo').value;
        location.href = `../api/stats.php?format=xlsx&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`;
    });

    // ---- Theme (panel) ----
    const colorKeys = [
        ['bg', 'Fondo'], ['header', 'Header'], ['categories', 'Categorías'],
        ['buttons', 'Botones'], ['text', 'Texto'], ['accent', 'Acento'], ['badges', 'Badges'],
    ];

    function contrastText(hex) {
        const h = String(hex || '').replace('#', '');
        if (h.length !== 6) return '#FFFFFF';
        const r = parseInt(h.slice(0, 2), 16);
        const g = parseInt(h.slice(2, 4), 16);
        const b = parseInt(h.slice(4, 6), 16);
        const luma = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        return luma > 0.62 ? '#1A1A1A' : '#FFFFFF';
    }

    function applyThemeToDocument(theme) {
        if (!theme?.colors) return;
        const c = theme.colors;
        const mode = theme.mode || 'light';
        const surface = mode === 'dark' ? '#1E1E1E' : '#FFFFFF';
        const surface2 = mode === 'dark' ? '#2A2A2A' : '#F5F5F5';
        const muted = mode === 'dark' ? '#A8A29A' : '#6B6560';
        const border = mode === 'dark' ? 'rgba(255,255,255,0.14)' : 'rgba(0,0,0,0.14)';
        const buttonText = contrastText(c.buttons);
        const buttonHoverBg = c.header;
        const buttonHoverText = contrastText(buttonHoverBg);
        const secondaryHoverBg = mode === 'dark' ? '#3A3A3A' : '#E8E4DC';
        const secondaryHoverText = contrastText(secondaryHoverBg);
        const dangerBg = '#C62828';
        const dangerHoverBg = '#9A1F1F';
        const vars = {
            '--theme-bg': c.bg,
            '--theme-surface': surface,
            '--theme-header': c.header,
            '--theme-category': c.categories,
            '--theme-button': c.buttons,
            '--theme-button-text': buttonText,
            '--theme-button-hover': buttonHoverBg,
            '--theme-button-hover-text': buttonHoverText,
            '--theme-button-active': buttonHoverBg,
            '--theme-button-active-text': buttonHoverText,
            '--theme-button-secondary': surface2,
            '--theme-button-secondary-text': c.text,
            '--theme-button-secondary-hover': secondaryHoverBg,
            '--theme-button-secondary-hover-text': secondaryHoverText,
            '--theme-button-danger': dangerBg,
            '--theme-button-danger-text': contrastText(dangerBg),
            '--theme-button-danger-hover': dangerHoverBg,
            '--theme-button-danger-hover-text': contrastText(dangerHoverBg),
            '--theme-text': c.text,
            '--theme-text-muted': muted,
            '--theme-accent': c.accent,
            '--theme-badge': c.badges,
            '--theme-border': border,
            '--color-bg': c.bg,
            '--color-surface': surface,
            '--color-surface-2': surface2,
            '--color-primary': c.buttons,
            '--color-primary-dark': c.header,
            '--color-accent': c.accent,
            '--color-text': c.text,
            '--color-text-muted': muted,
            '--color-border': border,
            '--color-logo-navy': c.header,
            '--color-danger': dangerBg,
        };
        const root = document.documentElement;
        root.setAttribute('data-theme', mode);
        document.body.setAttribute('data-theme', mode);
        Object.entries(vars).forEach(([k, v]) => {
            if (v) root.style.setProperty(k, v);
        });
        let tag = document.getElementById('nexora-theme-vars');
        if (!tag) {
            tag = document.createElement('style');
            tag.id = 'nexora-theme-vars';
            document.head.appendChild(tag);
        }
        tag.textContent = `:root, html[data-theme="${mode}"], body[data-theme="${mode}"]{${Object.entries(vars).map(([k, v]) => `${k}:${v}`).join(';')}}`
            + `html[data-theme="${mode}"] body,body[data-theme="${mode}"]{background:var(--theme-bg);color:var(--theme-text);}`;
    }

    function syncModeSeg(mode) {
        $$('#themeModeSeg .seg-btn').forEach((b) => b.classList.toggle('active', b.dataset.mode === mode));
        if ($('#themeMode')) $('#themeMode').value = mode;
    }

    function renderThemeFields(theme) {
        const box = $('#themeColors');
        if (!box) return;
        const colors = theme.colors || {};
        box.innerHTML = colorKeys.map(([k, label]) => `
            <div class="form-group">
                <label>${label}</label>
                <input type="color" data-color="${k}" value="${colors[k] || '#111111'}" aria-label="${label}">
            </div>`).join('');
        box.querySelectorAll('input[type=color]').forEach((inp) => {
            inp.addEventListener('input', () => {
                themeDraft.colors[inp.dataset.color] = inp.value.toUpperCase();
                previewTheme(themeDraft);
            });
        });
        syncModeSeg(theme.mode || 'light');
        previewTheme(theme);
    }

    function previewTheme(theme) {
        if (!theme?.colors) return;
        applyThemeToDocument(theme);
        const p = $('#themePreview');
        if (!p) return;
        const c = theme.colors;
        p.style.background = c.bg || '#faf8f4';
        p.style.color = c.text || '#111';
        p.querySelector('.tp-header').style.background = c.header || '#fff';
        p.querySelector('.tp-header').style.color = contrastText(c.header || '#fff');
        p.querySelectorAll('.tp-cat').forEach((el) => {
            el.style.background = c.categories || '#eee';
            el.style.color = c.text || '#111';
        });
        p.querySelectorAll('.tp-btn').forEach((btn) => {
            btn.style.background = c.buttons || '#111';
            btn.style.color = contrastText(c.buttons || '#111');
        });
        p.querySelectorAll('.tp-badge').forEach((badge) => {
            badge.style.background = c.badges || c.accent || '#111';
            badge.style.color = contrastText(c.badges || c.accent || '#111');
        });
    }

    async function openThemePanel() {
        if (!window.APP_CAN?.theme) return;
        const data = await post('../api/theme.php', { action: 'get' });
        themeDraft = JSON.parse(JSON.stringify(data.theme));
        themeSavedSnapshot = JSON.parse(JSON.stringify(data.theme));
        renderThemeFields(themeDraft);
    }

    $$('#themeModeSeg .seg-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!themeDraft) return;
            themeDraft.mode = btn.dataset.mode;
            syncModeSeg(themeDraft.mode);
            const data = await post('../api/theme.php', { action: 'get' });
            const defaults = data.defaults?.[themeDraft.mode];
            if (defaults) themeDraft.colors = { ...defaults };
            renderThemeFields(themeDraft);
        });
    });

    $('#themeForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!themeDraft) return;
        const data = await post('../api/theme.php', { action: 'save', theme: themeDraft });
        themeDraft = data.theme || themeDraft;
        themeSavedSnapshot = JSON.parse(JSON.stringify(themeDraft));
        applyThemeToDocument(themeDraft);
        toast('Cambios guardados');
    });
    $('#btnThemeRestore')?.addEventListener('click', async () => {
        if (!(await askConfirm('¿Restaurar la paleta por defecto de Fuente Cabrina?', 'Restaurar apariencia'))) return;
        const mode = themeDraft?.mode || $('#themeMode')?.value || 'light';
        const data = await post('../api/theme.php', { action: 'restore', mode });
        themeDraft = data.theme;
        themeSavedSnapshot = JSON.parse(JSON.stringify(themeDraft));
        renderThemeFields(themeDraft);
        applyThemeToDocument(themeDraft);
        toast('Apariencia restaurada');
    });
    $('#btnThemeCancel')?.addEventListener('click', () => {
        if (themeSavedSnapshot) {
            themeDraft = JSON.parse(JSON.stringify(themeSavedSnapshot));
            renderThemeFields(themeDraft);
            applyThemeToDocument(themeDraft);
            toast('Cambios descartados');
        }
    });

    // ---- System ----
    $('#settingsForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        await api('change_cafe_name', { cafe_name: $('#adminCafeName').value.trim() });
        toast('Nombre actualizado');
    });
    $('#reportSettingsForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        await api('save_report_settings', {
            report_email: $('#reportEmail').value.trim(),
            tip_percent: parseFloat($('#tipPercentSetting').value) || 10,
        });
        toast('Config guardada');
    });
    $('#btnReseed')?.addEventListener('click', async () => {
        if (!(await askConfirm(
            '¿Restaurar configuración de fábrica? Actualiza nombres, descripciones, precios, orden y publicación. NO elimina productos históricos ni ventas.',
            'Restaurar carta'
        ))) return;
        await api('reseed_menu');
        toast('Carta restaurada');
        if (currentTab === 'menu') loadMenu();
    });

    // Boot
    switchTab('dashboard');
})();
