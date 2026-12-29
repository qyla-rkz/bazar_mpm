<?php
require_once __DIR__ . '/../api/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (isset($_SESSION['peniaga_id'])) {
    enforceSessionTimeout(330, '../login_peniaga.php?timeout=1');
}

$userName = $_SESSION['peniaga_nama'] ?? ($_SESSION['user_nama'] ?? 'Peniaga MPM');
$userEmail = $_SESSION['user_emel'] ?? '';
$userPic = '';
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

$resolveHeaderPic = function($pic) {
    if (empty($pic)) return '';
    return secureDocumentUrl((string)$pic, '../');
};

// Dapatkan gambar profil terkini (gambar_pemohon)
if (isset($conn) && $conn) {
    $pId = (int)($_SESSION['peniaga_id'] ?? 0);
    $pEmail = $_SESSION['user_emel'] ?? null;
    if ($pId || $pEmail) {
        $stmt = $conn->prepare("SELECT gambar_pemohon FROM peniaga WHERE id_peniaga = ? OR email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("is", $pId, $pEmail);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                if (!empty($row['gambar_pemohon'])) {
                    $userPic = $resolveHeaderPic($row['gambar_pemohon']);
                    $_SESSION['peniaga_gambar_pemohon'] = $row['gambar_pemohon'];
                }
            }
            $stmt->close();
        }
    }
}
if (empty($userPic) && !empty($_SESSION['peniaga_gambar_pemohon'])) {
    $userPic = $resolveHeaderPic($_SESSION['peniaga_gambar_pemohon']);
}
?>
<?php if (isset($_SESSION['peniaga_id'])) { renderTabSessionGuard('logout.php'); } ?>
<!-- Google Font: Outfit & Bootstrap Icons -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
/* =========================================================
   TOP NAVBAR (SEBIJI 100% SEPERTI DI DASHBOARD.PHP TENTANG)
========================================================= */
html, body {
    overflow-x: hidden;
    scrollbar-width: none; /* Firefox */
    -ms-overflow-style: none; /* IE / Edge */
}

html::-webkit-scrollbar,
body::-webkit-scrollbar {
    display: none; /* Chrome, Safari, Edge */
    width: 0;
    height: 0;
}

.staff-navbar {
    background: #ffffff;
    border-bottom: 1px solid #e2e8f0;
    padding: 0.45rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 1000;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
    gap: 12px;
    box-sizing: border-box;
    width: 100%;
    max-width: 100%;
    font-family: 'Outfit', sans-serif;
}

.staff-brand {
    display: flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    color: #0f172a;
    flex-shrink: 0;
    font-family: 'Outfit', sans-serif;
}

.staff-brand-logos {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}

.staff-brand-logos img {
    height: 30px !important;
    width: auto !important;
    object-fit: contain !important;
    vertical-align: middle !important;
}

.staff-brand-logos img.logo-mpm {
    height: 34px !important;
}

.staff-brand-text {
    display: flex !important;
    flex-direction: column !important;
    justify-content: center !important;
    white-space: nowrap !important;
    font-family: 'Outfit', sans-serif !important;
}

.staff-brand-text h2 {
    font-size: 0.96rem !important;
    font-weight: 800 !important;
    margin: 0 !important;
    padding: 0 !important;
    color: #0f172a !important;
    letter-spacing: -0.2px !important;
    font-family: 'Outfit', sans-serif !important;
    line-height: 1.2 !important;
}

.staff-brand-text span {
    font-size: 0.67rem !important;
    color: #64748b !important;
    font-family: 'Outfit', sans-serif !important;
    line-height: 1.2 !important;
    margin-top: 1px !important;
    display: block !important;
}

.dashboard-nav-links {
    display: flex;
    align-items: center;
    gap: 2px;
    margin: 0;
    padding: 0;
    list-style: none;
    flex-shrink: 1;
    flex-wrap: nowrap;
    font-family: 'Outfit', sans-serif;
}

.dash-nav-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 9px;
    border-radius: 8px;
    font-size: 0.79rem;
    font-weight: 600;
    color: #475569;
    text-decoration: none;
    background: transparent;
    border: 1px solid transparent;
    cursor: pointer;
    transition: all 0.2s;
    white-space: nowrap;
    font-family: 'Outfit', sans-serif;
}

.dash-nav-link:hover {
    color: #00897b;
    background: #f0fdf4;
}

.dash-nav-link.active:not(.dash-nav-link-cta) {
    color: #00897b;
    background: #e6f4f2;
    font-weight: 700;
}

.dash-nav-link-cta {
    background: #00897b;
    color: #ffffff !important;
    font-weight: 700;
    padding: 5px 11px;
    font-size: 0.79rem;
    border-radius: 8px;
    text-decoration: none;
}

.dash-nav-link-cta:hover {
    background: #007267;
    color: #ffffff !important;
    box-shadow: 0 2px 8px rgba(0, 137, 123, 0.3);
}

/* Profile Dropdown Box */
.user-dropdown-wrapper {
    position: relative;
    flex-shrink: 0;
    font-family: 'Outfit', sans-serif;
}

.user-chip-btn {
    display: flex;
    align-items: center;
    gap: 7px;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    padding: 3px 9px 3px 4px;
    border-radius: 9999px;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: 'Outfit', sans-serif;
}

.user-chip-btn:hover {
    background: #e2e8f0;
    border-color: #cbd5e1;
}

.user-avatar-img {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #00897b;
    flex-shrink: 0;
}

.user-chip-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #00897b;
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.88rem;
    flex-shrink: 0;
}

.user-chip-details {
    text-align: left;
    line-height: 1.15;
    display: flex;
    flex-direction: column;
    font-family: 'Outfit', sans-serif;
}

.user-chip-name {
    font-size: 0.79rem;
    font-weight: 700;
    color: #0f172a;
    max-width: 100px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    display: block;
}

.user-chip-role {
    font-size: 0.66rem;
    color: #00897b;
    font-weight: 600;
    white-space: nowrap;
    display: block;
}

@media (max-width: 1280px) {
    .staff-navbar {
        padding: 0.4rem 0.85rem;
        gap: 8px;
    }
    .staff-brand-text span {
        display: none !important;
    }
    .dash-nav-link {
        padding: 5px 6px;
        font-size: 0.76rem;
        gap: 3px;
    }
    .dash-nav-link-cta {
        padding: 5px 9px;
        font-size: 0.76rem;
    }
    .user-chip-name {
        max-width: 75px;
    }
}

.navbar-right-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.mobile-nav-toggle {
    display: none;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #0f172a;
    font-size: 1.35rem;
    cursor: pointer;
    transition: all 0.2s ease;
    padding: 0;
    flex-shrink: 0;
}

.mobile-nav-toggle:hover,
.mobile-nav-toggle.active {
    background: #e6f4f2;
    border-color: #99f6e4;
    color: #00897b;
}

@media (max-width: 1100px) {
    .staff-navbar {
        padding: 0.5rem 0.9rem;
        flex-wrap: nowrap;
    }
    .mobile-nav-toggle {
        display: inline-flex;
    }
    .dashboard-nav-links {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        box-shadow: 0 14px 28px rgba(15, 23, 42, 0.12);
        flex-direction: column;
        align-items: stretch;
        gap: 4px;
        padding: 0.75rem 1rem 1rem 1rem;
        z-index: 999;
        max-height: calc(100vh - 64px);
        overflow-y: auto;
    }
    .dashboard-nav-links.mobile-open {
        display: flex;
        animation: fadeInMenu 0.16s ease-out;
    }
    .dashboard-nav-links li {
        width: 100%;
    }
    .dash-nav-link {
        width: 100%;
        padding: 10px 14px;
        font-size: 0.92rem;
        gap: 10px;
        border-radius: 10px;
        justify-content: flex-start;
        box-sizing: border-box;
    }
}

@media (max-width: 640px) {
    .staff-navbar {
        padding: 0.45rem 0.7rem;
        gap: 6px;
    }
    .staff-brand {
        gap: 6px;
        min-width: 0;
    }
    .staff-brand-logos {
        gap: 4px !important;
    }
    .staff-brand-logos img {
        height: 23px !important;
    }
    .staff-brand-logos img.logo-mpm {
        height: 26px !important;
    }
    .staff-brand-text h2 {
        font-size: 0.84rem !important;
    }
    .user-chip-btn {
        padding: 3px;
        gap: 0;
    }
    .user-chip-details,
    .user-chip-btn .bi-chevron-down {
        display: none !important;
    }
    .peniaga-dropdown-menu {
        width: min(260px, calc(100vw - 1.4rem));
        right: 0;
    }
}

.peniaga-dropdown-menu {
    position: absolute;
    right: 0;
    top: calc(100% + 8px);
    width: 260px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    padding: 8px 0;
    display: none;
    z-index: 1050;
    font-family: 'Outfit', sans-serif !important;
    animation: fadeInMenu 0.15s ease-out;
    box-sizing: border-box;
}

.peniaga-dropdown-menu.show {
    display: block;
}

@keyframes fadeInMenu {
    from { opacity: 0; transform: translateY(-6px); }
    to { opacity: 1; transform: translateY(0); }
}

.peniaga-menu-header {
    padding: 10px 16px;
    font-family: 'Outfit', sans-serif !important;
}

.peniaga-menu-header .peniaga-name {
    font-weight: 700;
    color: #1e293b;
    font-size: 1.05rem;
    font-family: 'Outfit', sans-serif !important;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.3;
}

.peniaga-menu-header .peniaga-email {
    color: #64748b;
    font-size: 0.86rem;
    font-family: 'Outfit', sans-serif !important;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-top: 2px;
}

.peniaga-dropdown-menu .dropdown-divider {
    height: 1px;
    margin: 6px 0;
    background-color: #f1f5f9;
    border: none;
    border-top: 1px solid #f1f5f9;
}

.peniaga-dropdown-menu .dropdown-item {
    padding: 9px 16px;
    font-size: 0.90rem;
    font-weight: 500;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    transition: background 0.15s ease, color 0.15s ease;
    font-family: 'Outfit', sans-serif !important;
    background: transparent;
    border: none;
    width: 100%;
    box-sizing: border-box;
}

.peniaga-dropdown-menu .dropdown-item:hover {
    background: #f1f5f9;
    color: #0f172a;
}

.peniaga-dropdown-menu .dropdown-item i {
    font-size: 1.15rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    flex-shrink: 0;
}

.peniaga-dropdown-menu .dropdown-item.item-papan i {
    color: #198754 !important;
}

.peniaga-dropdown-menu .dropdown-item.item-profil i {
    color: #0d6efd !important;
}

.peniaga-dropdown-menu .dropdown-item.item-logout {
    color: #dc3545 !important;
}

.peniaga-dropdown-menu .dropdown-item.item-logout i {
    color: #dc3545 !important;
}

.peniaga-dropdown-menu .dropdown-item.item-logout:hover {
    background: #fef2f2;
    color: #b91c1c !important;
}
</style>

<header class="staff-navbar">
    <a href="dashboard.php" class="staff-brand">
        <div class="staff-brand-logos" style="display:flex; align-items:center; gap:6px;">
            <img src="../assets/images/logo1.webp" alt="Jata Negara" style="height:30px; width:auto; object-fit:contain;">
            <img src="../assets/images/logo.png" alt="Logo MPM" class="logo-mpm" style="height:34px; width:auto; object-fit:contain;" onerror="this.src='../logo.png'">
            <img src="../assets/images/logo2.webp" alt="Jata Johor" style="height:30px; width:auto; object-fit:contain;">
        </div>
        <div class="staff-brand-text">
            <h2>SMART BAZAR@MUAR</h2>
            <span>Portal Peniaga - Majlis Perbandaran Muar</span>
        </div>
    </a>

    <!-- Menu Navigasi Lengkap -->
    <ul class="dashboard-nav-links" id="dashboardNavLinks">
        <li>
            <a href="dashboard.php#ringkasan" class="dash-nav-link <?= ($currentPage === 'dashboard.php') ? 'active' : '' ?>">
                <i class="bi bi-grid-fill"></i> Ringkasan
            </a>
        </li>
        <li>
            <a href="dashboard.php#maklumat" class="dash-nav-link">
                <i class="bi bi-megaphone"></i> Maklumat Terkini
            </a>
        </li>
        <li>
            <a href="dashboard.php#tentang" class="dash-nav-link">
                <i class="bi bi-info-circle"></i> Tentang
            </a>
        </li>
        <li>
            <a href="dashboard.php#lokasi" class="dash-nav-link">
                <i class="bi bi-geo-alt"></i> Lokasi
            </a>
        </li>
        <li>
            <a href="dashboard.php#syarat" class="dash-nav-link <?= ($currentPage === 'syarat.php') ? 'active' : '' ?>">
                <i class="bi bi-journal-text"></i> Syarat
            </a>
        </li>
        <li>
            <a href="sejarah.php" class="dash-nav-link <?= ($currentPage === 'sejarah.php') ? 'active' : '' ?>">
                <i class="bi bi-clock-history"></i> Sejarah Permohonan
            </a>
        </li>
        <li>
            <a href="permohonan.php" class="dash-nav-link <?= ($currentPage === 'permohonan.php') ? 'active' : '' ?>">
                <i class="bi bi-pencil-square"></i> Permohonan
            </a>
        </li>
    </ul>

    <!-- Notification Bell + Profile Chip with Box Dropdown + Mobile Menu Toggle -->
    <div class="navbar-right-controls">
    <?php include __DIR__ . '/notifikasi_widget.php'; ?>
    <div class="user-dropdown-wrapper">
        <button class="user-chip-btn" id="userMenuBtn" type="button" onclick="togglePeniagaDropdown(event)">
            <?php if (!empty($userPic)): ?>
                <img src="<?= htmlspecialchars($userPic) ?>" alt="Avatar" class="user-avatar-img" referrerpolicy="no-referrer" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                <div class="user-chip-avatar" style="display: none;"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
            <?php else: ?>
                <div class="user-chip-avatar"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></div>
            <?php endif; ?>
            <div class="user-chip-details">
                <span class="user-chip-name"><?= htmlspecialchars($userName) ?></span>
                <span class="user-chip-role">Peniaga MPM</span>
            </div>
            <i class="bi bi-chevron-down ms-1" style="font-size:0.8rem; color:#64748b;"></i>
        </button>

        <!-- Dropdown Menu Box -->
        <div class="peniaga-dropdown-menu" id="peniagaDropdownMenu">
            <div class="peniaga-menu-header">
                <div class="peniaga-name"><?= htmlspecialchars($userName) ?></div>
                <div class="peniaga-email"><?= htmlspecialchars($userEmail) ?></div>
            </div>
            <div class="dropdown-divider"></div>
            <a href="dashboard.php" class="dropdown-item item-papan">
                <i class="bi bi-speedometer2"></i>
                <span>Papan Pemuka</span>
            </a>
            <a href="profil.php" class="dropdown-item item-profil">
                <i class="bi bi-person-circle"></i>
                <span>Profil Saya</span>
            </a>
            <a href="notifikasi.php" class="dropdown-item">
                <i class="bi bi-bell-fill" style="color:#00897b;"></i>
                <span>Notifikasi</span>
            </a>
            <div class="dropdown-divider"></div>
            <a href="logout.php" class="dropdown-item item-logout" onclick="return confirm('Adakah anda pasti mahu log keluar?');">
                <i class="bi bi-box-arrow-right"></i>
                <span>Log Keluar</span>
            </a>
        </div>
    </div>
    <button class="mobile-nav-toggle" id="mobileNavToggle" type="button" aria-label="Buka menu navigasi" aria-expanded="false" onclick="toggleMobileNav(event)">
        <i class="bi bi-list"></i>
    </button>
    </div>
</header>

<script>
function closeMobileNav() {
    const nav = document.getElementById('dashboardNavLinks');
    const toggleBtn = document.getElementById('mobileNavToggle');
    if (nav) nav.classList.remove('mobile-open');
    if (toggleBtn) {
        toggleBtn.classList.remove('active');
        toggleBtn.setAttribute('aria-expanded', 'false');
        const icon = toggleBtn.querySelector('i');
        if (icon) icon.className = 'bi bi-list';
    }
}
function toggleMobileNav(event) {
    if (event) event.stopPropagation();
    const profileMenu = document.getElementById('peniagaDropdownMenu');
    if (profileMenu) profileMenu.classList.remove('show');
    const nav = document.getElementById('dashboardNavLinks');
    const toggleBtn = document.getElementById('mobileNavToggle');
    if (!nav || !toggleBtn) return;
    const isOpen = nav.classList.toggle('mobile-open');
    toggleBtn.classList.toggle('active', isOpen);
    toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    const icon = toggleBtn.querySelector('i');
    if (icon) icon.className = isOpen ? 'bi bi-x-lg' : 'bi bi-list';
}
function togglePeniagaDropdown(event) {
    if (event) event.stopPropagation();
    closeMobileNav();
    const menu = document.getElementById('peniagaDropdownMenu');
    if (menu) {
        menu.classList.toggle('show');
    }
}
document.addEventListener('click', function(e) {
    const menu = document.getElementById('peniagaDropdownMenu');
    const btn = document.getElementById('userMenuBtn');
    if (menu && menu.classList.contains('show')) {
        if (!menu.contains(e.target) && (!btn || !btn.contains(e.target))) {
            menu.classList.remove('show');
        }
    }
    const nav = document.getElementById('dashboardNavLinks');
    const toggleBtn = document.getElementById('mobileNavToggle');
    if (nav && nav.classList.contains('mobile-open')) {
        if (!nav.contains(e.target) && (!toggleBtn || !toggleBtn.contains(e.target))) {
            closeMobileNav();
        }
    }
});
</script>
