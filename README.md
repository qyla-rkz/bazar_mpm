# 🕌 Sistem Pengurusan Permohonan Bazar Ramadan MPM

Sistem web bersepadu bagi menguruskan permohonan petak Bazar Ramadan di bawah pentadbiran **Majlis Perbandaran Muar (MPM)**. Sistem ini distrukturkan secara modular untuk menyokong tiga peranan utama: **Pemohon / Staf**, **Admin**, dan **Super Admin**.

---

## ✨ Fungsi Utama Mengikut Peranan

### 1. 👤 Pemohon / Staf (`staff/`)
- Log masuk selamat melalui Google OAuth atau akaun berdaftar.
- Mengisi dan menghantar borang permohonan petak bazar berserta muat naik dokumen (SSM, Suntikan Tifoid, Sijil Pengendali Makanan, Kad Pengenalan).
- Semak status permohonan (Menunggu Semakan, Perlu Kemaskini, Diluluskan, Ditolak).
- Kemaskini maklumat atau dokumen permohonan jika diminta oleh pentadbir.
- Papan pemuka pemohon untuk melihat ringkasan status permohonan semasa.

### 2. 🛡️ Pentadbir / Admin (`admin/`)
- Log masuk pentadbir menggunakan ID Staf dan Kata Laluan.
- Papan pemuka statistik permohonan tahun semasa.
- Semakan dan kelulusan permohonan bazar berserta tapisan status kesihatan & dokumen.
- Pengurusan kemaskini permohonan.
- Pengurusan petak dan lokasi bazar tahunan.
- Pengurusan maklumat terkini dan hebahan awam.
- Penjanaan dan cetakan laporan permohonan mengikut lokasi & kategori.
- Profil pentadbir.

### 3. 👑 Pentadbir Utama / Super Admin (`superadmin/`)
- Kawalan penuh ke atas keseluruhan sistem bazar.
- Papan pemuka statistik menyeluruh.
- **Pengurusan Akaun Admin (`users.php`)**: Menambah akaun admin baharu, mengaktifkan/menyahaktifkan akaun, menetapkan peranan, dan menghantar emel makluman.
- Pengurusan semua permohonan, petak, lokasi, dan maklumat hebahan.
- **Tetapan Sistem & Mod Penyelenggaraan (`settings.php`)**: Mengaktifkan atau mematikan mod penyelenggaraan sistem.

---

## 📁 Struktur Projek

```text
bazar_mpm/
├── .git/                  # Repositori versi Git
├── admin/                 # Halaman dan dashboard untuk Admin
├── api/                   # API PHP untuk autentikasi, status, dan endpoints
│   ├── admin/             # API khusus Admin
│   ├── staff/             # API khusus Pemohon / Staf
│   └── superadmin/        # API khusus Super Admin
├── assets/                # Aset statik (CSS, JS, dan imej)
│   ├── css/               # Fail helaian gaya CSS
│   ├── images/            # Imej UI, logo, dan latar belakang
│   └── js/                # Skrip JavaScript
├── phpmailer/             # Perpustakaan PHPMailer bagi notifikasi emel
├── scratch/               # Fail sementara dan skrip ujian
├── staff/                 # Halaman dan papan pemuka untuk Pemohon / Staf
│   └── includes/          # Komponen boleh guna semula (header & footer)
├── superadmin/            # Halaman dan papan pemuka untuk Pentadbir Utama
├── uploads/               # Simpanan fail muat naik
│   ├── permohonan/        # Dokumen PDF / sokongan pemohon
│   └── maklumat/          # Gambar hebahan dan maklumat
├── .env                   # Konfigurasi pangkalan data, SMTP, dan Google OAuth
├── .gitignore             # Fail pengecualian penjejakan Git
├── .htaccess              # Kawalan keselamatan pelayan web & sekatan fail sensitif
├── bazar_mpm.sql          # Skema struktur dan data pangkalan data
├── login.php              # Halaman log masuk bersepadu (Pemohon / Admin / Super Admin)
├── maintenance.php        # Halaman paparan mod penyelenggaraan
├── portal.php             # Gerbang pintar penghalaan pengguna
├── README.md              # Dokumentasi lengkap sistem
├── register.php           # Halaman pendaftaran akaun
└── reset_password.php     # Halaman tetapan semula kata laluan dengan OTP
```

---

## 🛠️ Keperluan & Pemasangan

1. **Keperluan Pelayan:**
   - PHP 8.0 atau lebih tinggi dengan modul `mysqli` dan `pdo_mysql`.
   - Web Server (Apache / Nginx) contohnya melalui XAMPP atau Laragon.
   - Pangkalan Data MySQL / MariaDB.

2. **Langkah Pemasangan:**
   - Letakkan folder `bazar_mpm` ke dalam direktori web (cth: `C:\laragon\www\bazar_mpm` atau `C:\xampp\htdocs\bazar_mpm`).
   - Import fail `bazar_mpm.sql` ke dalam perisian phpMyAdmin / MySQL.
   - Sesuaikan konfigurasi pangkalan data dan SMTP pada fail `.env`.
   - Buka pelayar web dan layari `http://localhost/bazar_mpm/`.

