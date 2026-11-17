/**
 * Sistem Bazar Ramadan MPM - Global Core Features Script
 * Handles:
 * 1. Premium Dark Theme Switcher & Persistence
 * 2. Inactivity Session Auto-Logout (15 mins)
 * 3. Dynamic Password Strength Meter
 */

// ─────────────────────────────────────────────────────────────
// Navigation Guard — validates against PHP server session
// This fires early to protect portal pages but uses the real
// server session (not just sessionStorage) so that F5 / refresh
// does NOT kick the user out.
// ─────────────────────────────────────────────────────────────
window.escapeHtml = function (str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
};

(function () {
    const path = window.location.pathname;
    const inSubdir = path.includes('/staff/') || path.includes('/admin/') || path.includes('/superadmin/');
    const isPortalPage = path.endsWith('portal.php');
    const isWelcomePage = path.endsWith('/') || path === '/';
    const isGuestPage = !inSubdir && !isPortalPage;

    function hidePortalUntilAuth() {
        document.documentElement.style.visibility = 'hidden';
        setTimeout(restorePortalVisibility, 1500);
    }

    function restorePortalVisibility() {
        document.documentElement.style.visibility = '';
    }

    if (inSubdir) {
        // ── Portal page: hide stale content and check server session ──
        if (sessionStorage.getItem('pending_inactivity_logout') === 'true') {
            sessionStorage.clear();
            fetch("../api/logout.php", { cache: 'no-store' }).catch(() => { });
            window.location.replace('../login.php');
            return;
        }

        const hasLocalSession = !!sessionStorage.getItem('user');
        if (!hasLocalSession) {
            hidePortalUntilAuth();
        }
        const apiPath = '../api/check_session.php';

        fetch(apiPath, { cache: 'no-store', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.status === 'success') {
                    // Valid session — sync sessionStorage so page code has user data
                    const existing = sessionStorage.getItem('user');
                    if (!existing) {
                        // Restore sessionStorage from server session (handles refresh / new tab)
                        sessionStorage.setItem('user', JSON.stringify(result.data));
                    }

                    // Role-based subdirectory access guard
                    const role = (result.data.role || '').toLowerCase();
                    const isSuper = role === 'super admin' || role === 'superadmin';
                    const isAdmin = role === 'admin';

                    if (path.includes('/superadmin/') && !isSuper) {
                        
                        window.location.replace(isAdmin ? '../admin/dashboard.php' : '../staff/dashboard.php');
                        return;
                    }
                    if (path.includes('/admin/') && !isAdmin && !isSuper) {
                        window.location.replace('../staff/dashboard.php');
                        return;
                    }

                    restorePortalVisibility();
                } else if (result.status === 'maintenance') {
                    // Mod penyelenggaraan aktif: alihkan Staf & Admin ke laman makluman penyelenggaraan
                    sessionStorage.clear();
                    window.location.replace('../maintenance.php');
                } else {
                    // No server session — clear any stale client data and redirect
                    sessionStorage.clear();
                    window.location.replace('../login.php');
                }
            })
            .catch(function () {
                // Network error: if no sessionStorage either, play it safe and redirect
                if (!sessionStorage.getItem('user')) {
                    window.location.replace('../login.php');
                } else {
                    restorePortalVisibility();
                }
            });

    } else if (isPortalPage) {
        // ── portal.php: untuk Staff sahaja. Admin/Super Admin redirect ke dashboard ──
        if (sessionStorage.getItem('pending_inactivity_logout') === 'true') {
            sessionStorage.clear();
            fetch("./api/logout.php", { cache: 'no-store' }).catch(() => {});
            window.location.replace('login.php');
            return;
        }
        fetch("./api/check_session.php", { cache: 'no-store', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.status === 'maintenance') {
                    sessionStorage.clear();
                    window.location.replace('maintenance.php');
                } else if (result.status !== 'success') {
                    sessionStorage.clear();
                    window.location.replace('login.php');
                } else {
                    // Sync sessionStorage
                    if (!sessionStorage.getItem('user')) {
                        sessionStorage.setItem('user', JSON.stringify(result.data));
                    }
                    // Redirect admin terus ke dashboard — portal hanya untuk staff
                    const role = (result.data.role || '').toLowerCase();
                    if (role === 'super admin' || role === 'superadmin') {
                        window.location.replace('superadmin/dashboard.php');
                    } else if (role === 'admin') {
                        window.location.replace('admin/dashboard.php');
                    }
                }
            })
            .catch(function () {
                if (!sessionStorage.getItem('user')) {
                    window.location.replace('login.php');
                }
            });

    } else if (!isWelcomePage && isGuestPage && !path.endsWith('login.php')) {
        // NOTA: login.php dikecualikan — halaman login sentiasa log keluar
        // pengguna (lihat skrip dalam login.php), bukan redirect ke dashboard.
        // ── Guest auth page (login, register, select-portal) ──
        // If sessionStorage says logged in, verify with server then redirect to dashboard
        const userStr = sessionStorage.getItem('user');
        if (userStr) {
            fetch("./api/check_session.php", { cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (result) {
                    if (result.status === 'success') {
                        const role = (result.data.role || '').toLowerCase();
                        if (role === 'staff') {
                            window.location.replace('staff/dashboard.php');
                        } else if (role === 'super admin' || role === 'superadmin') {
                            window.location.replace('superadmin/dashboard.php');
                        } else if (role === 'admin') {
                            window.location.replace('admin/dashboard.php');
                        }
                    } else {
                        // Server session expired — clear stale sessionStorage
                        sessionStorage.clear();
                    }
                })
                .catch(function () { /* network error, stay on page */ });
        }
    }
})();

// Handle back-forward cache (bfcache): re-check auth when browser restores a cached page
window.addEventListener('pageshow', function (event) {
    const path = window.location.pathname;
    const inSubdir = path.includes('/staff/') || path.includes('/admin/') || path.includes('/superadmin/');
    if (inSubdir) {
        document.documentElement.style.visibility = 'hidden';
        fetch("../api/check_session.php", { cache: 'no-store', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.status !== 'success') {
                    sessionStorage.clear();
                    window.location.replace('../login.php');
                } else {
                    // Refresh sessionStorage in case it was stale
                    sessionStorage.setItem('user', JSON.stringify(result.data));
                    document.documentElement.style.visibility = '';
                }
            })
            .catch(function () {
                // On network error, restore visibility only if we still have a cached session
                if (sessionStorage.getItem('user')) {
                    document.documentElement.style.visibility = '';
                } else {
                    window.location.replace('../login.php');
                }
            });
    }
});


// ─────────────────────────────────────────────────────────────
// Tab-Close Auto Logout removed because it interferes with F5 page reloads.
// Session cookies naturally expire when the browser is closed.
// ─────────────────────────────────────────────────────────────

// Inactivity Session Logic
let inactivityTimeout;
let warningTimeout;
const INACTIVE_LIMIT = 14 * 60 * 1000; // 14 minutes before warning
const COUNTDOWN_LIMIT = 60 * 1000;     // 60 seconds warning countdown
let countdownInterval;

function initInactivityTimer() {
    // Only apply inactivity timer on logged-in portal pages
    const isPortalPage = window.location.pathname.includes('/staff/') ||
        window.location.pathname.includes('/admin/') ||
        window.location.pathname.includes('/superadmin/');
    if (!isPortalPage) return;

    // Reset timer on user interactions
    const events = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart'];
    events.forEach(event => {
        document.addEventListener(event, resetInactivityTimer, true);
    });

    startInactivityTimer();
}

function startInactivityTimer() {
    clearTimeout(inactivityTimeout);
    clearTimeout(warningTimeout);
    clearInterval(countdownInterval);

    inactivityTimeout = setTimeout(showInactivityWarning, INACTIVE_LIMIT);
}

function resetInactivityTimer() {
    // If the inactivity modal is visible, do not reset automatically from subtle mousemove
    const warningModal = document.getElementById('inactivity-modal');
    if (warningModal && warningModal.style.display === 'flex') return;

    startInactivityTimer();
}

function showInactivityWarning() {
    sessionStorage.setItem('pending_inactivity_logout', 'true');

    // If modal already exists, don't recreate
    if (document.getElementById('inactivity-modal')) {
        document.getElementById('inactivity-modal').style.display = 'flex';
        startCountdown(60);
        return;
    }

    const modalHtml = `
        <div id="inactivity-modal" class="modal" style="display: flex; align-items: center; justify-content: center; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(8px); z-index: 99999;">
            <div class="modal-content" style="max-width: 420px; width: 90%; text-align: center; padding: 2.5rem; border-radius: 24px; background: var(--bg-card, #ffffff); border: 1px solid var(--border, #e2e8f0); box-shadow: var(--shadow, 0 20px 60px rgba(0, 0, 0, 0.2)); color: var(--text-main, #24324b);">
                <div style="font-size: 3.5rem; margin-bottom: 1.5rem; filter: drop-shadow(0 0 10px rgba(245, 158, 11, 0.4));">⚠️</div>
                <h2 style="font-size: 1.5rem; font-weight: 700; margin-bottom: 1rem; color: var(--text-main, #24324b);">Sesi Anda Hampir Tamat</h2>
                <p style="color: var(--text-muted, #66768c); font-size: 0.95rem; margin-bottom: 2rem; line-height: 1.6;">
                    Sistem mengesan tiada aktiviti daripada anda. Sesi anda akan ditamatkan secara automatik dalam masa 
                    <span id="inactivity-countdown" style="font-weight: 700; color: var(--danger, #dc2626); font-size: 1.25rem; display: inline-block; min-width: 2ch;">60</span> saat demi keselamatan.
                </p>
                <div style="display: flex; gap: 1rem; justify-content: center;">
                    <button id="inactivity-keep-alive" class="btn btn-primary" style="padding: 0.85rem 1.8rem; font-weight: 700; width: 100%; border-radius: 12px; cursor: pointer; background: linear-gradient(135deg, #dc2626, #2563eb); color: #ffffff; border: none; font-size: 0.95rem; font-family: inherit; transition: all 0.2s ease; box-shadow: 0 8px 20px rgba(37, 99, 235, 0.25);" onmouseover="this.style.opacity='0.9'; this.style.transform='translateY(-1px)';" onmouseout="this.style.opacity='1'; this.style.transform='translateY(0)';">
                        Kekal Log Masuk
                    </button>
                </div>
            </div>
        </div>
    `;

    document.body.insertAdjacentHTML('beforeend', modalHtml);

    // Wire up keep alive button
    document.getElementById('inactivity-keep-alive').addEventListener('click', () => {
        sessionStorage.removeItem('pending_inactivity_logout');
        hideInactivityModal();
        startInactivityTimer();
    });

    startCountdown(60);
}

function startCountdown(seconds) {
    let currentSeconds = seconds;
    const countdownEl = document.getElementById('inactivity-countdown');

    clearInterval(countdownInterval);
    countdownInterval = setInterval(() => {
        currentSeconds--;
        if (countdownEl) countdownEl.textContent = currentSeconds;

        if (currentSeconds <= 0) {
            clearInterval(countdownInterval);
            triggerGlobalLogout();
        }
    }, 1000);
}

function hideInactivityModal() {
    const modal = document.getElementById('inactivity-modal');
    if (modal) {
        modal.style.display = 'none';
    }
    clearInterval(countdownInterval);
}

async function triggerGlobalLogout() {
    const inSubdir = window.location.pathname.includes('/staff/') ||
        window.location.pathname.includes('/admin/') ||
        window.location.pathname.includes('/superadmin/');
    const apiPath = inSubdir ? '../api/logout.php' : './api/logout.php';
    const loginPath = inSubdir ? '../login.php' : './login.php';

    try {
        await fetch(apiPath);
    } catch (err) {
        console.error('Logout error:', err);
    }
    sessionStorage.clear();

    // Replace current history entry with login, then push a clean entry
    // to remove any forward history that may still point back to the portal.
    window.location.replace(loginPath);
}

// Expose logout handlers globally so that they can be invoked from any page
window.handleLogout = triggerGlobalLogout;
window.logout = triggerGlobalLogout;


// Premium Dark Theme Switcher & Persistence (Disabled)
function setupThemeToggle() {
    sessionStorage.removeItem('theme');
    document.body.classList.remove('dark-theme');
}

// Password Strength Meter Implementation
function setupPasswordStrength() {
    // Do not show password strength meter on the login page
    if (document.getElementById('loginForm')) return;

    const passwordInput = document.querySelector('input[type="password"][name="password"], input[type="password"]#new_password, input[type="password"][name="new_password"]');
    if (!passwordInput) return;

    // Create the strength container
    const container = document.createElement('div');
    container.className = 'password-strength-container';
    container.innerHTML = `
        <div class="password-strength-bar">
            <div id="password-strength-fill" class="password-strength-fill"></div>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.25rem;">
            <span id="password-strength-text" class="password-strength-text">Kekuatan Kata Laluan: Belum diisi</span>
        </div>
    `;

    // Insert after the password field's positioning wrapper (if one exists),
    // NOT directly after the input itself. Pages that add a show/hide
    // toggle wrap the input in a `.pw-field-wrap` element with
    // `position: relative` so the toggle button can be vertically centered
    // on the input's own height. If the strength meter were inserted
    // *inside* that wrapper (as a sibling of the input), the wrapper would
    // grow taller with the meter/checklist, and the centered toggle button
    // would be dragged down with it — making the icon appear to float over
    // the requirements list instead of staying pinned to the input box.
    // Inserting after the wrapper itself (as a sibling within the outer
    // .auth-form-group / .form-group) keeps the wrapper's height fixed to
    // just the input, so the icon stays put regardless of the meter below.
    const pwHost = passwordInput.closest('.pw-field-wrap') || passwordInput;
    pwHost.parentNode.insertBefore(container, pwHost.nextSibling);

    // Listen for input events
    passwordInput.addEventListener('input', () => {
        const val = passwordInput.value;

        const hasLength = val.length >= 8;
        const hasCase = /[a-z]/.test(val) && /[A-Z]/.test(val);
        const hasNumber = /\d/.test(val);
        const hasSpecial = /[^A-Za-z0-9]/.test(val);

        // Calculate score
        let score = 0;
        if (val.length > 0) {
            if (hasLength) score += 1;
            if (hasCase) score += 1;
            if (hasNumber) score += 1;
            if (hasSpecial) score += 1;
            if (val.length >= 12 && score === 4) score += 1; // Bonus score for length
        }

        // Update bar and text
        const fill = document.getElementById('password-strength-fill');
        const txt = document.getElementById('password-strength-text');

        if (val.length === 0) {
            fill.style.width = '0';
            fill.style.backgroundColor = 'transparent';
            txt.textContent = 'Kekuatan Kata Laluan: Belum diisi';
            txt.style.color = 'var(--text-muted)';
        } else if (score <= 1) {
            fill.style.width = '25%';
            fill.style.backgroundColor = 'var(--danger)';
            txt.textContent = 'Kekuatan Kata Laluan: Lemah 🔴';
            txt.style.color = 'var(--danger)';
        } else if (score <= 3) {
            fill.style.width = '60%';
            fill.style.backgroundColor = 'var(--warning)';
            txt.textContent = 'Kekuatan Kata Laluan: Sederhana 🟡';
            txt.style.color = 'var(--warning)';
        } else if (score === 4) {
            fill.style.width = '85%';
            fill.style.backgroundColor = '#22c55e'; // emerald green
            txt.textContent = 'Kekuatan Kata Laluan: Kuat 🟢';
            txt.style.color = '#22c55e';
        } else {
            fill.style.width = '100%';
            fill.style.backgroundColor = 'var(--success)';
            txt.textContent = 'Kekuatan Kata Laluan: Sangat Kuat 🔥';
            txt.style.color = 'var(--success)';
        }
    });
}

function setupStaffSidebarProfile() {
    const isStaffPage = window.location.pathname.includes('/staff/');
    const isAdminPage = window.location.pathname.includes('/admin/');
    const isSuperAdminPage = window.location.pathname.includes('/superadmin/');
    const isPortalPage = isStaffPage || isAdminPage || isSuperAdminPage;
    if (!isPortalPage) return;

    const sidebar = document.querySelector('.sidebar');
    if (!sidebar) return;

    const logoArea = sidebar.querySelector('.logo-area');
    if (!logoArea) return;

    // Get user info from sessionStorage first (instant render)
    const userStr = sessionStorage.getItem('user');
    let staffName = 'Pengguna';
    let profilePic = '';
    if (userStr) {
        try {
            const user = JSON.parse(userStr);
            if (user) {
                if (user.full_name) staffName = user.full_name;
                else if (user.name) staffName = user.name;
                if (user.profile_picture) profilePic = user.profile_picture;
            }
        } catch (e) { }
    }

    // Helper to build avatar HTML
    function avatarHtml(pic, prefix) {
        if (pic) return `<img src="${prefix}${pic}" style="width:100%;height:100%;object-fit:cover;">`;
        return `<span style="font-size:2rem;">👤</span>`;
    }

    // 1. Sidebar Profile Section (Size: 80px)
    let userProfileEl = sidebar.querySelector('.user-profile');
    if (userProfileEl) {
        let avatarContainer = userProfileEl.querySelector('.sidebar-avatar-container');
        if (!avatarContainer) {
            // Get existing name element or dean element
            const existingNameEl = userProfileEl.querySelector('#sidebarStaffName, #sidebarAdminName, #sidebarSuperadminName');
            const nameHtml = existingNameEl ? existingNameEl.outerHTML : `<p style="font-weight: 700; color: var(--primary); font-size: 0.95rem; line-height: 1.2;">${staffName}</p>`;
            const deanHtml = '';

            userProfileEl.style.display = 'flex';
            userProfileEl.style.alignItems = 'center';
            userProfileEl.style.gap = '1rem';
            userProfileEl.style.paddingBottom = '1rem';
            userProfileEl.style.borderBottom = '1px solid var(--border)';
            userProfileEl.style.marginTop = '-1rem';
            userProfileEl.style.marginBottom = '-1rem';

            userProfileEl.innerHTML = `
                <div class="sidebar-avatar-container" style="width: 80px; height: 80px; border-radius: 50%; border: 2.5px solid var(--primary); overflow: hidden; display: flex; justify-content: center; align-items: center; background: #e2e8f0; flex-shrink: 0; box-shadow: 0 4px 10px rgba(0,0,0,0.15);">
                    ${avatarHtml(profilePic, '../')}
                </div>
                <div style="display: flex; flex-direction: column; justify-content: center;">
                    <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0 0 0.15rem 0; padding: 0;">Selamat kembali,</p>
                    ${nameHtml}
                    ${deanHtml}
                </div>
            `;
        } else {
            avatarContainer.style.width = '80px';
            avatarContainer.style.height = '80px';
            avatarContainer.style.border = '2.5px solid var(--primary)';
            avatarContainer.innerHTML = avatarHtml(profilePic, '../');
        }
    } else {
        const profileHtml = `
            <div class="user-profile" style="margin-top: -1rem; margin-bottom: -1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 1rem;">
                <div class="sidebar-avatar-container" style="width: 80px; height: 80px; border-radius: 50%; border: 2.5px solid var(--primary); overflow: hidden; display: flex; justify-content: center; align-items: center; background: #e2e8f0; flex-shrink: 0; box-shadow: 0 4px 10px rgba(0,0,0,0.15);">
                    ${avatarHtml(profilePic, '../')}
                </div>
                <div style="display: flex; flex-direction: column; justify-content: center;">
                    <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0 0 0.15rem 0; padding: 0;">Selamat kembali,</p>
                    <p id="sidebarStaffName" style="font-weight: 700; color: var(--primary); font-size: 0.95rem; line-height: 1.2;">${staffName}</p>
                </div>
            </div>
        `;
        logoArea.insertAdjacentHTML('afterend', profileHtml);
    }

    // 2. Header Profile Section (Size: 70px, top right next to date)
    const currentDateEl = document.getElementById('current-date') || document.getElementById('adminDate') || document.getElementById('superadminDate');
    if (currentDateEl) {
        let picContainer = document.getElementById('header-profile-pic-container');
        if (!picContainer) {
            const parent = currentDateEl.parentNode;
            const container = document.createElement('div');
            container.style.cssText = 'display:flex;align-items:center;gap:1.25rem;';
            parent.insertBefore(container, currentDateEl);
            container.appendChild(currentDateEl);

            picContainer = document.createElement('div');
            picContainer.id = 'header-profile-pic-container';
            picContainer.style.cssText = 'width:70px;height:70px;border-radius:50%;border:2.5px solid var(--primary);overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.15);display:flex;justify-content:center;align-items:center;background:#e2e8f0;flex-shrink:0;';

            if (isStaffPage || isAdminPage || isSuperAdminPage) {
                picContainer.style.cursor = 'pointer';
                picContainer.title = 'Profil Saya';
                picContainer.onclick = () => { window.location.href = "profile.php"; };
            }
            container.appendChild(picContainer);
        }
        picContainer.innerHTML = avatarHtml(profilePic, '../');
    }

    // 3. Fetch FRESH profile from API to update picture (solves stale sessionStorage issue)
    fetch("../api/staff/staff_get_profile.php")
        .then(r => r.json())
        .then(result => {
            if (result.status !== 'success') return;
            const freshName = result.data.full_name || staffName;
            const freshPic = result.data.profile_picture || '';

            // Update sidebar name
            const nameEl = document.getElementById('sidebarStaffName') || document.getElementById('sidebarAdminName') || document.getElementById('sidebarSuperadminName');
            if (nameEl) nameEl.textContent = freshName;

            // Update sidebar avatar
            const avatarEl = document.querySelector('.sidebar-avatar-container');
            if (avatarEl) avatarEl.innerHTML = avatarHtml(freshPic, '../');

            // Update header avatar
            const headerPic = document.getElementById('header-profile-pic-container');
            if (headerPic) headerPic.innerHTML = avatarHtml(freshPic, '../');

            // Sync sessionStorage
            try {
                const stored = JSON.parse(sessionStorage.getItem('user') || '{}');
                stored.full_name = freshName;
                stored.profile_picture = freshPic;
                sessionStorage.setItem('user', JSON.stringify(stored));
            } catch (e) { }
        })
        .catch(e => console.error('Profile fetch error:', e));
}

function setupFormAccessibility() {
    const controls = document.querySelectorAll('input, select, textarea');
    const usedIds = new Set(Array.from(document.querySelectorAll('[id]')).map(element => element.id));

    controls.forEach(control => {
        if (!control.hasAttribute('autocomplete')) {
            const fieldName = `${control.name || ''} ${control.id || ''}`.toLowerCase();
            let autocomplete = 'off';

            if (control.type === 'password') {
                autocomplete = /current|old/.test(fieldName) ? 'current-password' : 'new-password';
            } else if (control.type === 'email' || /email/.test(fieldName)) {
                autocomplete = 'email';
            } else if (/username|staff_id|user/.test(fieldName)) {
                autocomplete = 'username';
            } else if (/full_name|nama|name/.test(fieldName)) {
                autocomplete = 'name';
            } else if (/phone|telefon|tel/.test(fieldName)) {
                autocomplete = 'tel';
            } else if (control.type === 'file' || control.type === 'hidden' || control.type === 'search') {
                autocomplete = 'off';
            }

            control.setAttribute('autocomplete', autocomplete);
        }
    });

    document.querySelectorAll('label').forEach(label => {
        if (label.htmlFor && document.getElementById(label.htmlFor)) return;

        let control = label.querySelector('input, select, textarea');
        if (!control && label.parentElement) {
            const parentControls = Array.from(label.parentElement.querySelectorAll('input, select, textarea'))
                .filter(element => element.type !== 'hidden');
            control = parentControls[0] || null;
        }
        if (!control) {
            const text = document.createElement('span');
            text.innerHTML = label.innerHTML;
            text.className = label.className;
            text.style.cssText = label.style.cssText;
            label.replaceWith(text);
            return;
        }

        if (!control.id) {
            const baseId = (control.name || 'field').replace(/[^a-zA-Z0-9_-]/g, '_');
            let generatedId = baseId;
            let suffix = 2;
            while (usedIds.has(generatedId)) generatedId = `${baseId}_${suffix++}`;
            control.id = generatedId;
            usedIds.add(generatedId);
        }
        label.setAttribute('for', control.id);
    });
}

// Initialise everything when DOM is ready

function setupSidebarActiveLink() {
    const navLinks = document.querySelectorAll('.sidebar .nav-links a.nav-link');
    if (!navLinks || navLinks.length === 0) return;

    const rawPath = window.location.pathname;
    let fileName = rawPath.substring(rawPath.lastIndexOf('/') + 1).split('?')[0].split('#')[0].toLowerCase();
    if (!fileName || fileName === '') {
        fileName = 'dashboard.php';
    }

    let hasMatch = false;
    navLinks.forEach(link => {
        const href = (link.getAttribute('href') || '').trim();
        if (!href || href.startsWith('javascript:') || href.startsWith('#')) return;

        const linkFile = href.substring(href.lastIndexOf('/') + 1).split('?')[0].split('#')[0].toLowerCase();
        if (linkFile === fileName) {
            link.classList.add('active');
            hasMatch = true;
        } else {
            link.classList.remove('active');
        }
    });

    if (!hasMatch) {
        navLinks.forEach(link => {
            const href = (link.getAttribute('href') || '').trim();
            if (!href || href.startsWith('javascript:') || href.startsWith('#')) return;
            const linkFile = href.substring(href.lastIndexOf('/') + 1).split('?')[0].split('#')[0].toLowerCase();
            if (linkFile && fileName.includes(linkFile.replace('.php', ''))) {
                link.classList.add('active');
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    setupSidebarActiveLink();
    setupFormAccessibility();
    setupThemeToggle();
    initInactivityTimer();
    setupPasswordStrength();
    setupStaffSidebarProfile();

    const formObserver = new MutationObserver(() => setupFormAccessibility());
    formObserver.observe(document.body, { childList: true, subtree: true });
});
