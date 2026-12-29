<?php
if (!defined('PENIAGA_NOTIF_WIDGET_LOADED')) {
    define('PENIAGA_NOTIF_WIDGET_LOADED', true);

    $_nwPeniagaId = (int)($_SESSION['peniaga_id'] ?? 0);
    $_nwEmail     = trim((string)($_SESSION['user_emel'] ?? ($userEmail ?? '')));
    $_nwUsername  = trim((string)($_SESSION['peniaga_username'] ?? ($peniagaUsername ?? '')));
    $_nwUnread    = 0;

    if (isset($conn) && ($conn instanceof mysqli) && function_exists('getPeniagaUnreadNotificationCount')) {
        $_nwUnread = getPeniagaUnreadNotificationCount($conn, $_nwPeniagaId, $_nwEmail, $_nwUsername);
    }
?>
<style>
/* =========================================================
   NOTIFIKASI DALAM SISTEM PENIAGA (BELL + DROPDOWN + MODAL)
========================================================= */
.notif-wrapper {
    position: relative;
    flex-shrink: 0;
    font-family: 'Outfit', sans-serif;
}

.notif-bell-btn {
    position: relative;
    width: 38px;
    height: 38px;
    border-radius: 9999px;
    border: 1px solid #e2e8f0;
    background: #f1f5f9;
    color: #334155;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.12rem;
    cursor: pointer;
    transition: all 0.2s ease;
    padding: 0;
}

.notif-bell-btn:hover,
.notif-bell-btn.active {
    background: #e6f4f2;
    border-color: #99f6e4;
    color: #00897b;
}

.notif-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    min-width: 19px;
    height: 19px;
    padding: 0 5px;
    border-radius: 9999px;
    background: #ef4444;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 800;
    line-height: 19px;
    text-align: center;
    border: 2px solid #ffffff;
    box-shadow: 0 2px 6px rgba(239, 68, 68, 0.35);
    display: inline-block;
}

.notif-badge.is-hidden {
    display: none;
}

.notif-dropdown {
    position: absolute;
    right: 0;
    top: calc(100% + 10px);
    width: 370px;
    max-width: calc(100vw - 1.5rem);
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);
    display: none;
    z-index: 1060;
    overflow: hidden;
    animation: notifFadeIn 0.16s ease-out;
    box-sizing: border-box;
}

.notif-dropdown.show {
    display: block;
}

@keyframes notifFadeIn {
    from { opacity: 0; transform: translateY(-6px); }
    to { opacity: 1; transform: translateY(0); }
}

.notif-dropdown-header {
    padding: 13px 16px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    background: #f8fafc;
}

.notif-dropdown-title {
    font-size: 0.94rem;
    font-weight: 800;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 6px;
}

.notif-mark-all-btn {
    background: transparent;
    border: none;
    color: #00897b;
    font-size: 0.76rem;
    font-weight: 700;
    cursor: pointer;
    padding: 4px 8px;
    border-radius: 6px;
    transition: background 0.15s ease;
    font-family: 'Outfit', sans-serif;
}

.notif-mark-all-btn:hover {
    background: #e6f4f2;
    color: #00695c;
}

.notif-list-scroll {
    max-height: 380px;
    overflow-y: auto;
}

.notif-item {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 12px 16px;
    border-bottom: 1px solid #f1f5f9;
    cursor: pointer;
    transition: background 0.15s ease;
    text-align: left;
    width: 100%;
    background: #ffffff;
    border-left: none;
    border-right: none;
    border-top: none;
    font-family: 'Outfit', sans-serif;
    box-sizing: border-box;
}

.notif-item:hover {
    background: #f8fafc;
}

.notif-item.unread {
    background: #f0fdfa;
}

.notif-item.unread:hover {
    background: #e6f7f5;
}

.notif-icon-box {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    flex-shrink: 0;
    margin-top: 2px;
}

.notif-icon-lulus { background: #dcfce7; color: #15803d; }
.notif-icon-tolak { background: #fee2e2; color: #b91c1c; }
.notif-icon-kemaskini { background: #fef3c7; color: #b45309; }
.notif-icon-undi { background: #d1fae5; color: #047857; }
.notif-icon-disemak { background: #e0e7ff; color: #4338ca; }
.notif-icon-dihantar { background: #dbeafe; color: #1d4ed8; }
.notif-icon-umum { background: #ccfbf1; color: #0f766e; }

.notif-item-body {
    flex: 1;
    min-width: 0;
}

.notif-item-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    margin-bottom: 3px;
}

.notif-item-title {
    font-size: 0.83rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.3;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.notif-unread-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #00897b;
    flex-shrink: 0;
}

.notif-item-desc {
    font-size: 0.77rem;
    color: #475569;
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    margin-bottom: 5px;
}

.notif-item-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 0.7rem;
    color: #64748b;
}

.notif-email-tag {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    background: #f1f5f9;
    color: #475569;
    padding: 1px 6px;
    border-radius: 9999px;
    font-weight: 600;
}

.notif-empty-state {
    padding: 32px 20px;
    text-align: center;
    color: #64748b;
    font-size: 0.84rem;
}

.notif-empty-state i {
    font-size: 2rem;
    color: #cbd5e1;
    display: block;
    margin-bottom: 8px;
}

.notif-dropdown-footer {
    padding: 10px 14px;
    border-top: 1px solid #f1f5f9;
    text-align: center;
    background: #f8fafc;
}

.notif-dropdown-footer a {
    font-size: 0.82rem;
    font-weight: 700;
    color: #00897b;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.notif-dropdown-footer a:hover {
    color: #00695c;
    text-decoration: underline;
}

/* Modal Butiran Notifikasi */
.notif-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(2px);
    z-index: 2050;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
    box-sizing: border-box;
    font-family: 'Outfit', sans-serif;
}

.notif-modal-backdrop.show {
    display: flex;
}

.notif-modal-card {
    background: #ffffff;
    border-radius: 18px;
    width: 100%;
    max-width: 640px;
    max-height: 88vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
    animation: notifFadeIn 0.18s ease-out;
}

.notif-modal-head {
    padding: 16px 20px;
    background: linear-gradient(135deg, #00897b 0%, #00695c 100%);
    color: #ffffff;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.notif-modal-head h4 {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    line-height: 1.35;
}

.notif-modal-sub {
    font-size: 0.78rem;
    opacity: 0.9;
    margin-top: 4px;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.notif-modal-close {
    background: rgba(255, 255, 255, 0.18);
    border: none;
    color: #ffffff;
    width: 32px;
    height: 32px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 1rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.notif-modal-close:hover {
    background: rgba(255, 255, 255, 0.3);
}

.notif-modal-body {
    padding: 20px;
    overflow-y: auto;
    color: #334155;
    font-size: 0.9rem;
    line-height: 1.6;
}

.notif-modal-foot {
    padding: 12px 20px;
    border-top: 1px solid #e2e8f0;
    background: #f8fafc;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}

.notif-modal-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 9px;
    font-size: 0.84rem;
    font-weight: 700;
    text-decoration: none;
    border: none;
    cursor: pointer;
    font-family: 'Outfit', sans-serif;
}

.notif-modal-btn-primary {
    background: #00897b;
    color: #ffffff;
}

.notif-modal-btn-primary:hover {
    background: #00695c;
    color: #ffffff;
}

.notif-modal-btn-secondary {
    background: #e2e8f0;
    color: #334155;
}

.notif-modal-btn-secondary:hover {
    background: #cbd5e1;
}

@media (max-width: 640px) {
    .notif-dropdown {
        position: fixed;
        top: 58px;
        right: 10px;
        left: 10px;
        width: auto;
        max-width: none;
    }
}
</style>

<div class="notif-wrapper" id="peniagaNotifWrapper">
    <button type="button" class="notif-bell-btn" id="peniagaNotifBtn" aria-label="Notifikasi" aria-expanded="false" onclick="togglePeniagaNotifDropdown(event)">
        <i class="bi bi-bell-fill"></i>
        <span class="notif-badge <?= $_nwUnread > 0 ? '' : 'is-hidden' ?>" id="peniagaNotifBadge"><?= $_nwUnread > 99 ? '99+' : (int)$_nwUnread ?></span>
    </button>

    <div class="notif-dropdown" id="peniagaNotifDropdown">
        <div class="notif-dropdown-header">
            <span class="notif-dropdown-title">
                <i class="bi bi-bell text-success"></i> Notifikasi Sistem
            </span>
            <button type="button" class="notif-mark-all-btn" id="peniagaNotifMarkAll" onclick="markAllPeniagaNotifRead(event)">
                Tanda semua dibaca
            </button>
        </div>
        <div class="notif-list-scroll" id="peniagaNotifList">
            <div class="notif-empty-state">Memuatkan notifikasi...</div>
        </div>
        <div class="notif-dropdown-footer">
            <a href="notifikasi.php">
                Lihat Semua Notifikasi <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>
</div>

<!-- Modal Paparan Penuh Notifikasi -->
<div class="notif-modal-backdrop" id="peniagaNotifModal" onclick="if(event.target === this) closePeniagaNotifModal();">
    <div class="notif-modal-card" role="dialog" aria-modal="true" aria-labelledby="peniagaNotifModalTitle">
        <div class="notif-modal-head">
            <div>
                <h4 id="peniagaNotifModalTitle">Butiran Notifikasi</h4>
                <div class="notif-modal-sub" id="peniagaNotifModalMeta"></div>
            </div>
            <button type="button" class="notif-modal-close" aria-label="Tutup" onclick="closePeniagaNotifModal()">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="notif-modal-body" id="peniagaNotifModalBody">
            Memuatkan kandungan...
        </div>
        <div class="notif-modal-foot">
            <a href="notifikasi.php" class="notif-modal-btn notif-modal-btn-secondary">
                <i class="bi bi-list-ul"></i> Semua Notifikasi
            </a>
            <div style="display:flex; gap:8px; align-items:center;">
                <a href="sejarah.php" class="notif-modal-btn notif-modal-btn-primary" id="peniagaNotifModalAction" style="display:none;">
                    <i class="bi bi-box-arrow-up-right"></i> Buka Halaman Berkaitan
                </a>
                <button type="button" class="notif-modal-btn notif-modal-btn-secondary" onclick="closePeniagaNotifModal()">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    if (window.__peniagaNotifInit) return;
    window.__peniagaNotifInit = true;

    const API_URL = '../api/peniaga_notifikasi.php';

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getJenisMeta(jenis) {
        const j = String(jenis || '').toLowerCase();
        if (j.includes('lulus')) return { cls: 'notif-icon-lulus', icon: 'bi-check-circle-fill' };
        if (j.includes('tolak')) return { cls: 'notif-icon-tolak', icon: 'bi-x-circle-fill' };
        if (j.includes('perlu kemaskini')) return { cls: 'notif-icon-kemaskini', icon: 'bi-exclamation-triangle-fill' };
        if (j.includes('peringatan')) return { cls: 'notif-icon-kemaskini', icon: 'bi-megaphone-fill' };
        if (j.includes('undi')) return { cls: 'notif-icon-undi', icon: 'bi-calendar2-event-fill' };
        if (j.includes('disemak')) return { cls: 'notif-icon-disemak', icon: 'bi-clipboard-check-fill' };
        if (j.includes('dihantar')) return { cls: 'notif-icon-dihantar', icon: 'bi-send-check-fill' };
        return { cls: 'notif-icon-umum', icon: 'bi-info-circle-fill' };
    }

    function updateBadge(count) {
        const badge = document.getElementById('peniagaNotifBadge');
        if (!badge) return;
        const n = parseInt(count || 0, 10);
        if (n > 0) {
            badge.textContent = n > 99 ? '99+' : String(n);
            badge.classList.remove('is-hidden');
        } else {
            badge.textContent = '0';
            badge.classList.add('is-hidden');
        }
    }

    async function fetchNotifList() {
        const listEl = document.getElementById('peniagaNotifList');
        if (!listEl) return;
        try {
            const res = await fetch(API_URL + '?action=list&limit=8', { credentials: 'same-origin' });
            const data = await res.json();
            if (!data || !data.ok) {
                listEl.innerHTML = '<div class="notif-empty-state"><i class="bi bi-bell-slash"></i>Gagal memuatkan notifikasi.</div>';
                return;
            }
            updateBadge(data.unread_count);
            const items = data.items || [];
            if (items.length === 0) {
                listEl.innerHTML = '<div class="notif-empty-state"><i class="bi bi-bell-slash"></i>Tiada notifikasi setakat ini.<br><small>Notifikasi automatik permohonan &amp; e-mel akan dipaparkan di sini.</small></div>';
                return;
            }
            listEl.innerHTML = items.map(function(it) {
                const meta = getJenisMeta(it.jenis);
                const unreadCls = it.dibaca ? '' : 'unread';
                const dotHtml = it.dibaca ? '' : '<span class="notif-unread-dot" title="Belum dibaca"></span>';
                const emailTag = it.emel_dihantar ? '<span class="notif-email-tag"><i class="bi bi-envelope-check"></i> E-mel dihantar</span>' : '';
                return '<button type="button" class="notif-item ' + unreadCls + '" onclick="openPeniagaNotifDetail(' + it.id + ')">'
                    + '<div class="notif-icon-box ' + meta.cls + '"><i class="bi ' + meta.icon + '"></i></div>'
                    + '<div class="notif-item-body">'
                    +   '<div class="notif-item-top"><span class="notif-item-title">' + escapeHtml(it.tajuk) + '</span>' + dotHtml + '</div>'
                    +   (it.ringkasan ? '<div class="notif-item-desc">' + escapeHtml(it.ringkasan) + '</div>' : '')
                    +   '<div class="notif-item-meta"><span><i class="bi bi-clock"></i> ' + escapeHtml(it.masa_relatif || it.tarikh_papar) + '</span>' + emailTag + '</div>'
                    + '</div>'
                    + '</button>';
            }).join('');
        } catch (err) {
            listEl.innerHTML = '<div class="notif-empty-state"><i class="bi bi-wifi-off"></i>Tidak dapat menyambung ke pelayan.</div>';
        }
    }

    window.togglePeniagaNotifDropdown = function(event) {
        if (event) event.stopPropagation();
        const profileMenu = document.getElementById('peniagaDropdownMenu');
        if (profileMenu) profileMenu.classList.remove('show');
        if (typeof closeMobileNav === 'function') closeMobileNav();

        const dd = document.getElementById('peniagaNotifDropdown');
        const btn = document.getElementById('peniagaNotifBtn');
        if (!dd || !btn) return;
        const isOpen = dd.classList.toggle('show');
        btn.classList.toggle('active', isOpen);
        btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (isOpen) {
            fetchNotifList();
        }
    };

    window.openPeniagaNotifDetail = async function(id) {
        const dd = document.getElementById('peniagaNotifDropdown');
        const btn = document.getElementById('peniagaNotifBtn');
        if (dd) dd.classList.remove('show');
        if (btn) {
            btn.classList.remove('active');
            btn.setAttribute('aria-expanded', 'false');
        }

        const modal = document.getElementById('peniagaNotifModal');
        const titleEl = document.getElementById('peniagaNotifModalTitle');
        const metaEl = document.getElementById('peniagaNotifModalMeta');
        const bodyEl = document.getElementById('peniagaNotifModalBody');
        const actionEl = document.getElementById('peniagaNotifModalAction');
        if (!modal) return;

        titleEl.textContent = 'Memuatkan Notifikasi...';
        metaEl.innerHTML = '';
        bodyEl.innerHTML = '<div style="text-align:center; padding:30px; color:#64748b;">Memuatkan butiran notifikasi...</div>';
        if (actionEl) actionEl.style.display = 'none';
        modal.classList.add('show');

        try {
            const res = await fetch(API_URL + '?action=detail&id=' + encodeURIComponent(id), { credentials: 'same-origin' });
            const data = await res.json();
            if (!data || !data.ok || !data.item) {
                bodyEl.innerHTML = '<div style="color:#b91c1c;">Notifikasi tidak dijumpai.</div>';
                return;
            }
            updateBadge(data.unread_count);
            const it = data.item;
            titleEl.textContent = it.tajuk || 'Notifikasi Sistem';
            let metaParts = ['<span><i class="bi bi-calendar3"></i> ' + escapeHtml(it.tarikh_papar) + '</span>'];
            if (it.no_rujukan) metaParts.push('<span><i class="bi bi-hash"></i> ' + escapeHtml(it.no_rujukan) + '</span>');
            if (it.emel_dihantar) metaParts.push('<span><i class="bi bi-envelope-check"></i> Salinan e-mel telah dihantar</span>');
            metaEl.innerHTML = metaParts.join('');

            if (it.kandungan_html) {
                bodyEl.innerHTML = it.kandungan_html;
            } else {
                bodyEl.innerHTML = '<p>' + escapeHtml(it.ringkasan || 'Tiada butiran tambahan.') + '</p>';
            }

            if (actionEl && it.pautan) {
                actionEl.href = it.pautan;
                actionEl.style.display = 'inline-flex';
                if (it.pautan.indexOf('kemaskini.php') !== -1) {
                    actionEl.innerHTML = '<i class="bi bi-pencil-square"></i> Kemas Kini Permohonan';
                } else {
                    actionEl.innerHTML = '<i class="bi bi-clock-history"></i> Lihat Sejarah Permohonan';
                }
            }
        } catch (err) {
            bodyEl.innerHTML = '<div style="color:#b91c1c;">Gagal memuatkan butiran notifikasi.</div>';
        }
    };

    window.closePeniagaNotifModal = function() {
        const modal = document.getElementById('peniagaNotifModal');
        if (modal) modal.classList.remove('show');
    };

    window.markAllPeniagaNotifRead = async function(event) {
        if (event) event.stopPropagation();
        try {
            const fd = new FormData();
            fd.append('action', 'mark_all_read');
            const res = await fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();
            if (data && data.ok) {
                updateBadge(0);
                fetchNotifList();
            }
        } catch (err) {}
    };

    document.addEventListener('click', function(e) {
        const wrap = document.getElementById('peniagaNotifWrapper');
        const dd = document.getElementById('peniagaNotifDropdown');
        const btn = document.getElementById('peniagaNotifBtn');
        if (dd && dd.classList.contains('show') && wrap && !wrap.contains(e.target)) {
            dd.classList.remove('show');
            if (btn) {
                btn.classList.remove('active');
                btn.setAttribute('aria-expanded', 'false');
            }
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            window.closePeniagaNotifModal();
        }
    });

    // Semak jumlah notifikasi belum dibaca setiap 60 saat apabila tab aktif
    setInterval(function() {
        if (document.hidden) return;
        fetch(API_URL + '?action=list&limit=1', { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) { if (d && d.ok) updateBadge(d.unread_count); })
            .catch(function() {});
    }, 60000);
})();
</script>
<?php
}
