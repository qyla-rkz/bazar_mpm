<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>eICT Desk - Daftar Akaun</title>
    <link rel="stylesheet" href="assets/css/style.css?v=36">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100vh;
            min-height: 100vh;
            overflow: hidden;
            font-family: 'Outfit', sans-serif;
            background: #f1f5f9;
        }

        .register-viewport-wrapper {
            width: 100%;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
            position: relative;
            overflow: hidden;
        }

        /* Background Imej Login dengan Efek Blur */
        .register-viewport-wrapper::before {
            content: '';
            position: absolute;
            top: -25px;
            left: -25px;
            right: -25px;
            bottom: -25px;
            background: url('assets/images/background-login.jpg?v=6') no-repeat center center / cover;
            filter: blur(12px) brightness(0.9);
            transform: scale(1.06);
            z-index: 0;
        }

        /* Lapisan Overlay Lembut supaya Kad Tampak Jelas & Elegan */
        .register-viewport-wrapper::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.45) 0%, rgba(30, 58, 138, 0.35) 50%, rgba(15, 23, 42, 0.45) 100%);
            z-index: 1;
        }

        /* Landscape Card Layout */
        .register-landscape-card {
            width: 100%;
            max-width: 1040px;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 25px 60px -10px rgba(0, 0, 0, 0.35), 0 0 1px 1px rgba(255, 255, 255, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.4);
            display: flex;
            overflow: hidden;
            position: relative;
            z-index: 2;
        }

        /* Left Column: Branding, Profile Picture, Back link */
        .register-side-panel {
            flex: 0 0 325px;
            width: 325px;
            background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
            border-right: 1px solid #e2e8f0;
            padding: 1.5rem 1.25rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: center;
            text-align: center;
        }

        .side-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-decoration: none;
        }

        .side-brand img {
            height: 48px;
            width: auto;
            margin-bottom: 0.35rem;
            filter: drop-shadow(0 3px 6px rgba(0, 0, 0, 0.06));
        }

        .side-brand-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
            letter-spacing: -0.02em;
        }

        .side-brand-title span {
            color: #dc2626;
        }

        .side-brand-sub {
            font-size: 0.72rem;
            font-weight: 800;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-top: 0.2rem;
        }

        /* Profile Upload Area */
        .profile-upload-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin: 0.5rem 0;
            width: 100%;
        }

        .profile-preview-box {
            width: 135px;
            height: 135px;
            border-radius: 50%;
            border: 2.5px dashed #2563eb;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            background: #ffffff;
            transition: all 0.2s ease;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.1);
        }

        .profile-preview-box:hover {
            border-color: #dc2626;
            transform: scale(1.03);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.18);
        }

        .profile-preview-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            position: absolute;
            top: 0;
            left: 0;
            display: none;
        }

        .upload-icon-label {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            color: #2563eb;
            font-size: 0.8rem;
            font-weight: 700;
            padding: 10px;
            pointer-events: none;
            line-height: 1.25;
        }

        .upload-icon-label svg {
            width: 28px;
            height: 28px;
        }

        .profile-tip {
            font-size: 0.76rem;
            color: #64748b;
            margin-top: 0.55rem;
            line-height: 1.35;
            font-weight: 600;
        }

        .profile-badge {
            display: inline-block;
            background: rgba(37, 99, 235, 0.08);
            color: #2563eb;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
            margin-top: 0.35rem;
        }

        .side-footer-actions {
            width: 100%;
            padding-top: 0.5rem;
            border-top: 1px solid #e2e8f0;
        }

        .login-back-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            text-decoration: none;
            color: #475569;
            font-weight: 700;
            font-size: 0.82rem;
            padding: 0.45rem 1rem;
            border-radius: 10px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            width: 100%;
            transition: all 0.2s ease;
        }

        .login-back-link:hover {
            color: #dc2626;
            border-color: #dc2626;
            background: #fff;
        }

        /* Right Column: Form Grid */
        .register-form-panel {
            flex: 1;
            padding: 1.4rem 1.8rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
        }

        .form-header-area {
            margin-bottom: 0.85rem;
        }

        .form-main-title {
            margin: 0 0 0.15rem 0;
            font-size: 1.45rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.01em;
        }

        .form-main-subtitle {
            margin: 0;
            font-size: 0.82rem;
            color: #64748b;
            font-weight: 500;
        }

        /* 2-Column Grid for Fields */
        .form-grid-layout {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.65rem 0.85rem;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .field-label {
            font-size: 0.74rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 0.25rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .field-label .required-star {
            color: #dc2626;
        }

        .reg-input {
            width: 100%;
            padding: 0.58rem 0.85rem;
            font-size: 0.86rem;
            font-family: inherit;
            color: #0f172a;
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            box-sizing: border-box;
            transition: all 0.2s ease;
            outline: none;
        }

        .reg-input:focus {
            background: #ffffff;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .reg-input::placeholder {
            color: #94a3b8;
            font-size: 0.82rem;
        }

        /* Password Field Wrapper */
        .pw-field-wrap {
            position: relative;
            width: 100%;
        }

        .pw-toggle-btn {
            position: absolute;
            right: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            padding: 0;
            cursor: pointer;
            color: #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pw-toggle-btn svg {
            width: 17px;
            height: 17px;
        }

        .pw-toggle-btn:hover {
            color: #2563eb;
        }

        /* Override Global Password Strength Meter for Ultra-Compact Fit */
        .password-strength-container {
            margin-top: 0.25rem !important;
            padding: 0.35rem 0.6rem !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            background: #f8fafc !important;
        }

        .password-strength-bar {
            height: 4px !important;
            border-radius: 2px !important;
        }

        .password-strength-text {
            font-size: 0.72rem !important;
            font-weight: 600 !important;
        }

        /* Custom Department Dropdown */
        .dept-dropdown-menu {
            display: none;
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            width: 100%;
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
            z-index: 1000;
            max-height: 180px;
            overflow-y: auto;
        }

        .dept-opt {
            padding: 0.55rem 0.85rem;
            cursor: pointer;
            font-size: 0.82rem;
            border-bottom: 1px solid #f1f5f9;
            transition: background 0.15s ease;
            color: #1e293b;
        }

        .dept-opt:hover {
            background-color: #eff6ff !important;
            color: #2563eb !important;
            font-weight: 600;
        }

        /* Submit Button */
        .btn-register-submit {
            margin-top: 0.85rem;
            width: 100%;
            border: none;
            cursor: pointer;
            padding: 0.72rem;
            font-size: 0.92rem;
            font-weight: 700;
            border-radius: 10px;
            color: #ffffff;
            background: linear-gradient(90deg, #dc2626 0%, #2563eb 100%);
            box-shadow: 0 8px 18px -4px rgba(37, 99, 235, 0.35);
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .btn-register-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 22px -4px rgba(37, 99, 235, 0.45);
        }

        .btn-register-submit:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .register-hint {
            text-align: center;
            margin-top: 0.65rem;
            margin-bottom: 0;
            font-size: 0.84rem;
            color: #475569;
        }

        .register-link {
            color: #dc2626;
            font-weight: 800;
            text-decoration: none;
        }

        .register-link:hover {
            text-decoration: underline;
        }

        .copyright-divider {
            margin-top: 0.65rem;
            padding-top: 0.55rem;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 0.73rem;
            color: #64748b;
            line-height: 1.4;
            font-weight: 500;
        }

        /* Responsive Fallback (Only on narrow screens/phones) */
        @media (max-width: 860px) {
            html, body {
                height: auto;
                min-height: 100vh;
                overflow-y: auto;
            }
            .register-viewport-wrapper {
                height: auto;
                min-height: 100vh;
                padding: 1rem 0.5rem;
            }
            .register-landscape-card {
                flex-direction: column;
                max-width: 520px;
            }
            .register-side-panel {
                width: 100%;
                flex: none;
                border-right: none;
                border-bottom: 1px solid #e2e8f0;
                padding: 1.25rem;
            }
            .form-grid-layout {
                grid-template-columns: 1fr;
                gap: 0.6rem;
            }
        }
    </style>
    <script src="assets/js/global.js?v=17"></script>
</head>

<body>

    <div class="register-viewport-wrapper">
        <main class="register-landscape-card fade-in">
            <!-- Left Side Panel (Brand, Profile Upload & Return) -->
            <div class="register-side-panel">
                <a href="login.php" class="side-brand">
                    <img src="assets/images/logo-mpm.png" alt="Logo MPM">
                    <div class="side-brand-title">eICT <span>Desk</span></div>
                    <div class="side-brand-sub">Majlis Perbandaran Muar</div>
                </a>

                <div class="profile-upload-section">
                    <div id="profile_preview_container" class="profile-preview-box" title="Klik untuk muat naik gambar profil formal">
                        <div id="upload_placeholder" class="upload-icon-label">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
                                <circle cx="12" cy="13" r="4"></circle>
                            </svg>
                            <span>Muat Naik Foto Formal</span>
                        </div>
                        <img id="profile_preview_img" src="" alt="Pratonton Gambar">
                    </div>
                    <input type="file" name="profile_picture" id="profile_picture_input" form="registerForm" accept="image/*" required style="display: none;">
                    <div class="profile-tip">Gambar berlatar biru / putih rasmi</div>
                    <div class="profile-badge">Format JPG/PNG • Maks 2MB</div>
                </div>

                <div class="side-footer-actions">
                    <a href="login.php" class="login-back-link">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="19" y1="12" x2="5" y2="12"></line>
                            <polyline points="12 19 5 12 12 5"></polyline>
                        </svg>
                        Kembali ke Log Masuk
                    </a>
                </div>
            </div>

            <!-- Right Side Panel (Landscape 2-Column Form) -->
            <div class="register-form-panel">
                <div class="form-header-area">
                    <h1 class="form-main-title">Daftar Akaun Baharu</h1>
                    <p class="form-main-subtitle">Sila lengkapkan butiran di bawah untuk akses ke sistem perkhidmatan ICT.</p>
                </div>

                <form id="registerForm" enctype="multipart/form-data">
                    <div class="form-grid-layout">
                        <!-- Col 1: Nama Penuh -->
                        <div class="field-group">
                            <label class="field-label" for="reg_full_name">Nama Penuh <span class="required-star">*</span></label>
                            <input type="text" id="reg_full_name" name="full_name" class="reg-input" placeholder="Nama Penuh Mengikut KP" required>
                        </div>

                        <!-- Col 2: ID Staf -->
                        <div class="field-group">
                            <label class="field-label" for="reg_username">ID Staf <span class="required-star">*</span></label>
                            <input type="text" id="reg_username" name="username" class="reg-input" placeholder="Contoh: 50130" required>
                        </div>

                        <!-- Col 3: Jawatan -->
                        <div class="field-group">
                            <label class="field-label" for="reg_jawatan">Jawatan <span class="required-star">*</span></label>
                            <input type="text" id="reg_jawatan" name="jawatan" class="reg-input" placeholder="Cth: Penolong Pegawai IT" required>
                        </div>

                        <!-- Col 4: Jabatan / Unit Custom Select -->
                        <div class="field-group">
                            <label class="field-label">Jabatan / Unit <span class="required-star">*</span></label>
                            <input type="hidden" name="department" id="selected_dept" required>
                            <div id="custom_dept_select" class="reg-input" style="cursor: pointer; display: flex; justify-content: space-between; align-items: center; user-select: none;">
                                <span id="dept_display" style="color: #94a3b8; font-size: 0.82rem;">Pilih Jabatan / Unit</span>
                                <span style="font-size: 0.68rem; color: #64748b;">▼</span>
                            </div>
                            <div id="dept_options" class="dept-dropdown-menu">
                                <div style="padding: 0.6rem 0.85rem; color: #64748b; font-size: 0.82rem;">Memuatkan senarai jabatan...</div>
                            </div>
                        </div>

                        <!-- Col 5: Nombor Telefon -->
                        <div class="field-group">
                            <label class="field-label" for="reg_phone">Nombor Telefon</label>
                            <input type="text" id="reg_phone" name="phone" class="reg-input" placeholder="Contoh: 012-3456789">
                        </div>

                        <!-- Col 6: Sambungan Pejabat -->
                        <div class="field-group">
                            <label class="field-label" for="reg_office">Sambungan Pejabat</label>
                            <input type="text" id="reg_office" name="office" class="reg-input" placeholder="Contoh: Ext 204">
                        </div>

                        <!-- Col 7: Alamat Emel -->
                        <div class="field-group">
                            <label class="field-label" for="reg_email">Alamat Emel</label>
                            <input type="email" id="reg_email" name="email" class="reg-input" placeholder="nama@mpm.gov.my">
                        </div>

                        <!-- Col 8: Kata Laluan -->
                        <div class="field-group">
                            <label class="field-label" for="reg_password">Kata Laluan <span class="required-star">*</span></label>
                            <div class="pw-field-wrap">
                                <input type="password" id="reg_password" name="password" class="reg-input" style="padding-right: 2.2rem;" placeholder="Cipta kata laluan" required>
                                <button type="button" class="pw-toggle-btn" onclick="togglePw('reg_password', this)" aria-label="Tunjukkan kata laluan" aria-pressed="false">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="submit" id="btnRegisterSubmit" class="btn-register-submit">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="8.5" cy="7" r="4"></circle>
                            <line x1="20" y1="8" x2="20" y2="14"></line>
                            <line x1="23" y1="11" x2="17" y2="11"></line>
                        </svg>
                        <span>Daftar Akaun Sekarang</span>
                    </button>

                    <p class="register-hint">
                        Sudah mempunyai akaun? <a href="login.php" class="register-link">Log Masuk</a>
                    </p>

                    <div class="copyright-divider">
                        &copy; 2026 Unit Teknologi Maklumat Majlis Perbandaran Muar.<br>Hak cipta terpelihara.
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script type="module">
        // Custom Dropdown Logic
        const deptSelect = document.getElementById('custom_dept_select');
        const deptOptions = document.getElementById('dept_options');
        const deptDisplay = document.getElementById('dept_display');
        const selectedDeptInput = document.getElementById('selected_dept');

        function escapeHtml(str) {
            if (!str) return '';
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        // Dynamic Department Loading from database
        async function loadActiveDepartments() {
            try {
                const response = await fetch('api/get_departments.php?status=active');
                const res = await response.json();
                if (res.status === 'success' && Array.isArray(res.data) && res.data.length > 0) {
                    deptOptions.innerHTML = res.data.map(d => {
                        const codeText = d.code ? ` (${escapeHtml(d.code)})` : '';
                        return `<div class="dept-opt" data-value="${escapeHtml(d.name)}">${escapeHtml(d.name)}${codeText}</div>`;
                    }).join('');
                } else {
                    deptOptions.innerHTML = '<div style="padding: 0.6rem 0.85rem; color: #64748b; font-size: 0.82rem;">Tiada jabatan aktif dijumpai.</div>';
                }
            } catch (err) {
                console.warn('Gagal memuatkan senarai jabatan dari pelayan:', err);
                deptOptions.innerHTML = '<div style="padding: 0.6rem 0.85rem; color: #dc2626; font-size: 0.82rem;">Gagal memuatkan senarai jabatan.</div>';
            }
        }
        loadActiveDepartments();

        // Profile Picture Preview Logic
        const profilePreviewContainer = document.getElementById('profile_preview_container');
        const profilePictureInput = document.getElementById('profile_picture_input');
        const profilePreviewImg = document.getElementById('profile_preview_img');
        const uploadPlaceholder = document.getElementById('upload_placeholder');

        profilePreviewContainer.addEventListener('click', () => {
            profilePictureInput.click();
        });

        profilePictureInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) {
                if (file.size > 2 * 1024 * 1024) {
                    alert('Saiz gambar profil tidak boleh melebihi 2MB. Sila pilih fail yang lebih kecil.');
                    profilePictureInput.value = '';
                    profilePreviewImg.style.display = 'none';
                    profilePreviewImg.src = '';
                    uploadPlaceholder.style.display = 'flex';
                    profilePreviewContainer.style.borderStyle = 'dashed';
                    return;
                }
                const reader = new FileReader();
                reader.onload = (event) => {
                    profilePreviewImg.src = event.target.result;
                    profilePreviewImg.style.display = 'block';
                    uploadPlaceholder.style.display = 'none';
                    profilePreviewContainer.style.borderStyle = 'solid';
                    profilePreviewContainer.style.borderColor = '#16a34a';
                };
                reader.readAsDataURL(file);
            }
        });

        deptSelect.addEventListener('click', (e) => {
            e.stopPropagation();
            const isVisible = deptOptions.style.display === 'block';
            deptOptions.style.display = isVisible ? 'none' : 'block';
        });

        deptOptions.addEventListener('click', (e) => {
            const opt = e.target.closest('.dept-opt');
            if (opt) {
                const val = opt.getAttribute('data-value');
                selectedDeptInput.value = val;
                deptDisplay.textContent = val;
                deptDisplay.style.color = '#0f172a';
                deptDisplay.style.fontWeight = '600';
                deptOptions.style.display = 'none';
            }
        });

        document.addEventListener('click', () => {
            deptOptions.style.display = 'none';
        });

        document.getElementById('registerForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!selectedDeptInput.value) {
                alert('Sila pilih Jabatan / Unit anda.');
                return;
            }

            if (!profilePictureInput.files || profilePictureInput.files.length === 0) {
                alert('Sila muat naik Gambar Profil Formal anda untuk mendaftar.');
                return;
            }

            if (profilePictureInput.files[0].size > 2 * 1024 * 1024) {
                alert('Saiz gambar profil tidak boleh melebihi 2MB.');
                return;
            }

            const btn = document.getElementById('btnRegisterSubmit');
            const origText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span>Mendaftar Akaun...</span>';

            const formData = new FormData(e.target);
            try {
                const response = await fetch("api/register.php", {
                    method: 'POST',
                    body: formData
                });
                const res = await response.json();
                if (res.status === 'success') {
                    alert('Pendaftaran berjaya! Sila log masuk ke portal.');
                    window.location.href = "login.php";
                } else {
                    alert(res.message || 'Pendaftaran gagal. Sila cuba lagi.');
                    btn.disabled = false;
                    btn.innerHTML = origText;
                }
            } catch (err) {
                console.error(err);
                alert('Ralat sambungan ke pelayan.');
                btn.disabled = false;
                btn.innerHTML = origText;
            }
        });
    </script>
    <script>
        const PW_EYE_OPEN = `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>`;
        const PW_EYE_CLOSED = `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a18.5 18.5 0 0 1 4.22-5.06"></path>
                <path d="M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 7 11 7a18.5 18.5 0 0 1-2.16 3.19"></path>
                <path d="M14.12 14.12A3 3 0 1 1 9.88 9.88"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
            </svg>`;

        function togglePw(id, btn) {
            const input = document.getElementById(id);
            if (input.type === 'password') {
                input.type = 'text';
                btn.innerHTML = PW_EYE_CLOSED;
                btn.setAttribute('aria-label', 'Sembunyikan kata laluan');
                btn.setAttribute('aria-pressed', 'true');
            } else {
                input.type = 'password';
                btn.innerHTML = PW_EYE_OPEN;
                btn.setAttribute('aria-label', 'Tunjukkan kata laluan');
                btn.setAttribute('aria-pressed', 'false');
            }
        }
    </script>
</body>

</html>
