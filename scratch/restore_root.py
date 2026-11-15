import os

def process_file(src, dst, replacements):
    with open(src, 'r', encoding='utf-8', errors='ignore') as f:
        content = f.read()
    for old, new in replacements:
        content = content.replace(old, new)
    with open(dst, 'w', encoding='utf-8') as f:
        f.write(content)
    print(f"Created/Updated {dst}")

# 1. header.php in root
header_replacements = [
    ("require_once 'config.php';", "require_once __DIR__ . '/api/config.php';"),
    ('src="logo1.webp"', 'src="assets/images/logo1.webp"'),
    ('src="logo.png"', 'src="assets/images/logo.png"'),
    ('src="logo2.webp"', 'src="assets/images/logo2.webp"'),
    ('href="google_login.php"', 'href="login.php"'),
    ("window.location.href = 'logout.php';", "window.location.href = 'api/logout.php';"),
    ("$isLoggedIn = isset($_SESSION['google_email']);", """$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
$userDisplayName = $_SESSION['google_name'] ?? ($_SESSION['user_nama'] ?? 'User');
$userDisplayPic = $_SESSION['google_picture'] ?? '';
$userDisplayEmail = $_SESSION['google_email'] ?? ($_SESSION['user_emel'] ?? '');

if (isset($_SESSION['user_peranan'])) {
    $dashboardLink = ($_SESSION['user_peranan'] === 'Super Admin') ? "superadmin/dashboard.php" : "admin/dashboard.php";
    $permohonanLink = $dashboardLink;
    $kemaskiniLink = $dashboardLink;
} elseif ($isLoggedIn) {
    $dashboardLink = "staff/dashboard.php";
    $permohonanLink = "staff/permohonan.php";
    $kemaskiniLink = "staff/kemaskini.php";
} else {
    $dashboardLink = "login.php";
    $permohonanLink = "login.php";
    $kemaskiniLink = "login.php";
}"""),
    ("htmlspecialchars($_SESSION['google_name'] ?? 'User')", "htmlspecialchars($userDisplayName)"),
    ("htmlspecialchars($_SESSION['google_email'])", "htmlspecialchars($userDisplayEmail)"),
    ("$_SESSION['google_name'] ?? 'U'", "$userDisplayName"),
]
process_file('scratch/backup_root/header.php', 'header.php', header_replacements)

# 2. footer.php in root
footer_replacements = [
    ('src="logo.png"', 'src="assets/images/logo.png"'),
    ('src="iso.png"', 'src="assets/images/ISO.png"'),
    ('src="iso1.png"', 'src="assets/images/ISO1.png"'),
    ('src="ISO.png"', 'src="assets/images/ISO.png"'),
    ('src="ISO1.png"', 'src="assets/images/ISO1.png"'),
]
process_file('scratch/backup_root/footer.php', 'footer.php', footer_replacements)

# 3. index.php in root
index_replacements = [
    ("require_once 'config.php';", "require_once __DIR__ . '/api/config.php';"),
    ('url("hero.jpg")', 'url("assets/images/hero.jpg")'),
    ('url("tentang.jpg")', 'url("assets/images/tentang.jpg")'),
    ('url("location.jpg")', 'url("assets/images/location.jpg")'),
    ("""if (isset($_SESSION['google_email'])) {
    $loginText = "Dashboard";
    $loginLink = "index.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "google_login.php";
}""", """$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
if (isset($_SESSION['user_peranan'])) {
    $loginText = "Dashboard";
    $loginLink = ($_SESSION['user_peranan'] === 'Super Admin') ? "superadmin/dashboard.php" : "admin/dashboard.php";
    $permohonanLink = $loginLink;
} elseif ($isLoggedIn) {
    $loginText = "Dashboard";
    $loginLink = "staff/dashboard.php";
    $permohonanLink = "staff/permohonan.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login.php";
    $permohonanLink = "login.php";
}"""),
]
process_file('scratch/backup_root/index.php', 'index.php', index_replacements)

# 4. lokasi.php in root
lokasi_replacements = [
    ("require_once 'config.php';", "require_once __DIR__ . '/api/config.php';"),
    ('href="google_login.php"', 'href="login.php"'),
    ("""if (isset($_SESSION['google_email'])) {
    $loginText = "Dashboard";
    $loginLink = "index.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "google_login.php";
}""", """$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
if (isset($_SESSION['user_peranan'])) {
    $loginText = "Dashboard";
    $loginLink = ($_SESSION['user_peranan'] === 'Super Admin') ? "superadmin/dashboard.php" : "admin/dashboard.php";
} elseif ($isLoggedIn) {
    $loginText = "Dashboard";
    $loginLink = "staff/dashboard.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login.php";
}"""),
]
process_file('scratch/backup_root/lokasi.php', 'lokasi.php', lokasi_replacements)

# 5. syarat.php in root
syarat_replacements = [
    ("require_once 'config.php';", "require_once __DIR__ . '/api/config.php';"),
    ('href="google_login.php"', 'href="login.php"'),
    ("""if (isset($_SESSION['google_email'])) {
    $loginText = "Dashboard";
    $loginLink = "index.php";
    $permohonanLink = "permohonan.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "google_login.php";
    $permohonanLink = "google_login.php";
}""", """$isLoggedIn = isset($_SESSION['google_email']) || isset($_SESSION['user_id']);
if (isset($_SESSION['user_peranan'])) {
    $loginText = "Dashboard";
    $loginLink = ($_SESSION['user_peranan'] === 'Super Admin') ? "superadmin/dashboard.php" : "admin/dashboard.php";
    $permohonanLink = $loginLink;
} elseif ($isLoggedIn) {
    $loginText = "Dashboard";
    $loginLink = "staff/dashboard.php";
    $permohonanLink = "staff/permohonan.php";
} else {
    $loginText = "Log Masuk";
    $loginLink = "login.php";
    $permohonanLink = "login.php";
}"""),
]
process_file('scratch/backup_root/syarat.php', 'syarat.php', syarat_replacements)

# 6. staff/header.php and staff/footer.php wrappers
with open('staff/header.php', 'w', encoding='utf-8') as f:
    f.write("<?php include __DIR__ . '/../header.php'; ?>\\n")
print("Created staff/header.php")

with open('staff/footer.php', 'w', encoding='utf-8') as f:
    f.write("<?php include __DIR__ . '/../footer.php'; ?>\\n")
print("Created staff/footer.php")
