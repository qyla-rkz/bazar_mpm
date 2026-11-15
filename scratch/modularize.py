import re

# 1. Update admin/dashboard.php
with open('admin/dashboard.php', 'r', encoding='utf-8') as f:
    admin_dash = f.read()

admin_dash = admin_dash.replace("require_once 'config.php';", "require_once __DIR__ . '/../api/config.php';")
admin_dash = admin_dash.replace("header('Location: a_login.php');", "header('Location: ../login.php');")
admin_dash = admin_dash.replace('"logo1.webp"', '"../assets/images/logo1.webp"')
admin_dash = admin_dash.replace('"logo.png"', '"../assets/images/logo.png"')
admin_dash = admin_dash.replace('"logo2.webp"', '"../assets/images/logo2.webp"')
admin_dash = admin_dash.replace('a.dashboard.php?page=a.kemaskini', 'dashboard.php?page=kemaskini')
admin_dash = admin_dash.replace('a.dashboard.php', 'dashboard.php')
admin_dash = admin_dash.replace("include 'a.kemaskini.php';", "include 'kemaskini.php';")
admin_dash = admin_dash.replace("include 'a.kemaskini_detail.php';", "include 'kemaskini_detail.php';")
admin_dash = admin_dash.replace('href="a.logout.php"', 'href="logout.php"')

# Remove tambah admin from admin dashboard sidebar
admin_dash = re.sub(r'<!--\s*Tambah Admin\s*-->\s*<a href="dashboard\.php\?page=tambah_admin".*?</a>', '', admin_dash, flags=re.DOTALL)
# Also remove tambah_admin branch from switch
admin_dash = re.sub(r'\}\s*elseif\s*\(\$page\s*==\s*\'tambah_admin\'\)\s*\{\s*include\s*\'tambah_admin\.php\';', '', admin_dash)

with open('admin/dashboard.php', 'w', encoding='utf-8') as f:
    f.write(admin_dash)
print("admin/dashboard.php updated.")

# 2. Update superadmin/dashboard.php
with open('superadmin/dashboard.php', 'r', encoding='utf-8') as f:
    sa_dash = f.read()

sa_dash = sa_dash.replace("require_once 'config.php';", "require_once __DIR__ . '/../api/config.php';")
sa_dash = sa_dash.replace("header('Location: a_login.php');", "header('Location: ../login.php');")
sa_dash = sa_dash.replace('"logo1.webp"', '"../assets/images/logo1.webp"')
sa_dash = sa_dash.replace('"logo.png"', '"../assets/images/logo.png"')
sa_dash = sa_dash.replace('"logo2.webp"', '"../assets/images/logo2.webp"')
sa_dash = sa_dash.replace('a.dashboard.php?page=a.kemaskini', 'dashboard.php?page=kemaskini')
sa_dash = sa_dash.replace('a.dashboard.php?page=tambah_admin', 'dashboard.php?page=users')
sa_dash = sa_dash.replace('<span>Tambah Admin</span>', '<span>Pengurusan Admin</span>')
sa_dash = sa_dash.replace('a.dashboard.php', 'dashboard.php')
sa_dash = sa_dash.replace("include 'a.kemaskini.php';", "include 'kemaskini.php';")
sa_dash = sa_dash.replace("include 'a.kemaskini_detail.php';", "include 'kemaskini_detail.php';")
sa_dash = sa_dash.replace("include 'tambah_admin.php';", "include 'users.php';")
sa_dash = sa_dash.replace('$page == \'tambah_admin\'', "($page == 'tambah_admin' || $page == 'users')")
sa_dash = sa_dash.replace('href="a.logout.php"', 'href="logout.php"')

# Add Settings link in superadmin sidebar before Profil
settings_nav = """
                <!-- Tetapan Sistem -->
                <a href="settings.php" class="sidebar-link">
                    <i class="bi bi-gear"></i>
                    <span>Tetapan Sistem</span>
                </a>
"""
if 'Tetapan Sistem' not in sa_dash:
    sa_dash = sa_dash.replace('<!-- Profil -->', settings_nav + '\n                <!-- Profil -->')

with open('superadmin/dashboard.php', 'w', encoding='utf-8') as f:
    f.write(sa_dash)
print("superadmin/dashboard.php updated.")

# 3. Update all files in admin and superadmin to use api/config.php and assets/images
import glob, os

def update_folder_files(folder):
    for filepath in glob.glob(f'{folder}/*.php'):
        with open(filepath, 'r', encoding='utf-8', errors='ignore') as f:
            txt = f.read()
        
        orig = txt
        txt = txt.replace("require_once 'config.php';", "require_once __DIR__ . '/../api/config.php';")
        txt = txt.replace("require_once __DIR__ . '/config.php';", "require_once __DIR__ . '/../api/config.php';")
        txt = txt.replace("require_once __DIR__ . '/vendor/autoload.php';", "require_once __DIR__ . '/../vendor/autoload.php';")
        txt = txt.replace("require __DIR__ . '/vendor/autoload.php';", "require __DIR__ . '/../vendor/autoload.php';")
        txt = txt.replace("require_once 'vendor/autoload.php';", "require_once __DIR__ . '/../vendor/autoload.php';")
        txt = txt.replace("header('Location: a_login.php');", "header('Location: ../login.php');")
        txt = txt.replace("header('Location: ../login.php');", "header('Location: ../login.php');")
        txt = txt.replace("'a.dashboard.php", "'dashboard.php")
        txt = txt.replace('"a.dashboard.php', '"dashboard.php')
        txt = txt.replace("a.dashboard.php", "dashboard.php")
        txt = txt.replace("'a.logout.php'", "'logout.php'")
        txt = txt.replace('"a.logout.php"', '"logout.php"')
        txt = txt.replace("a.logout.php", "logout.php")
        
        # Images
        txt = txt.replace("'logo.png'", "'../assets/images/logo.png'")
        txt = txt.replace('"logo.png"', '"../assets/images/logo.png"')
        txt = txt.replace("'logo1.webp'", "'../assets/images/logo1.webp'")
        txt = txt.replace('"logo1.webp"', '"../assets/images/logo1.webp"')
        txt = txt.replace("'logo2.webp'", "'../assets/images/logo2.webp'")
        txt = txt.replace('"logo2.webp"', '"../assets/images/logo2.webp"')
        txt = txt.replace("'ISO.png'", "'../assets/images/ISO.png'")
        txt = txt.replace('"ISO.png"', '"../assets/images/ISO.png"')
        txt = txt.replace("'ISO1.png'", "'../assets/images/ISO1.png'")
        txt = txt.replace('"ISO1.png"', '"../assets/images/ISO1.png"')
        
        if txt != orig:
            with open(filepath, 'w', encoding='utf-8') as f:
                f.write(txt)
            print(f"Updated {filepath}")

update_folder_files('admin')
update_folder_files('superadmin')
update_folder_files('staff')

print("All folder updates complete!")

