<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfigurasi Sistem &amp; .env - eICT Desk</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=20">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <script src="../assets/js/global.js?v=20"></script>
    <style>
        .settings-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            padding: 2rem;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.03);
            border: 1px solid rgba(226, 232, 240, 0.8);
            margin-bottom: 1.75rem;
            transition: var(--transition);
        }

        body.dark-theme .settings-card {
            background: #1e293b !important;
            border-color: #334155 !important;
        }

        .settings-card:hover {
            box-shadow: 0 15px 35px rgba(79, 70, 229, 0.06);
            border-color: rgba(79, 70, 229, 0.2);
        }

        .card-header-styled {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.25rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #e2e8f0;
        }

        body.dark-theme .card-header-styled {
            border-bottom-color: #334155;
        }

        .card-header-styled h3 {
            margin: 0;
            color: var(--text-main);
            font-size: 1.15rem;
            display: flex;
            align-items: center;
            gap: 0.65rem;
        }

        .card-header-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: rgba(79, 70, 229, 0.1);
            color: var(--primary);
        }

        .card-header-icon svg {
            width: 18px;
            height: 18px;
            stroke-width: 2;
        }

        .badge-env {
            background: #e0e7ff;
            color: #4338ca;
            padding: 0.25rem 0.65rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .form-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.25rem;
        }

        @media (max-width: 768px) {
            .form-grid-2 {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            margin-bottom: 1.25rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.45rem;
            font-weight: 600;
            color: #475569;
            font-size: 0.88rem;
        }

        body.dark-theme .form-group label {
            color: #cbd5e1;
        }

        .form-group .form-help {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-top: 0.35rem;
        }

        .input-with-action {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        .input-with-action .form-control {
            padding-right: 3.25rem !important;
        }

        .form-control {
            width: 100%;
            padding: 0.85rem 1.15rem;
            border: 2px solid #f1f5f9;
            background: #f8fafc;
            border-radius: 12px;
            font-size: 0.95rem;
            color: var(--text-main);
            transition: var(--transition);
            outline: none;
            box-sizing: border-box;
            font-family: inherit;
        }

        body.dark-theme .form-control {
            background: #0f172a;
            border-color: #334155;
            color: #f8fafc;
        }

        .form-control:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1);
        }

        body.dark-theme .form-control:focus {
            background: #0f172a;
        }

        .toggle-pwd-btn {
            position: absolute;
            right: 10px;
            background: transparent;
            border: none;
            cursor: pointer;
            color: #94a3b8;
            padding: 6px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .toggle-pwd-btn:hover {
            color: var(--primary);
            background: rgba(79, 70, 229, 0.08);
        }

        .toggle-pwd-btn svg {
            width: 19px;
            height: 19px;
            display: block;
        }

        .cta-btn {
            background: var(--primary);
            color: #fff;
            padding: 0.9rem 2.25rem;
            border: none;
            border-radius: 14px;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: var(--transition);
            box-shadow: 0 8px 20px rgba(79, 70, 229, 0.2);
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
        }

        .cta-btn svg {
            width: 18px;
            height: 18px;
        }

        .cta-btn:hover:not(:disabled) {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 12px 25px rgba(79, 70, 229, 0.3);
        }

        .cta-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .btn-secondary {
            background: #e2e8f0;
            color: #334155;
            padding: 0.6rem 1.15rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
        }

        .btn-secondary svg {
            width: 15px;
            height: 15px;
        }

        .btn-secondary:hover {
            background: #cbd5e1;
        }

        body.dark-theme .btn-secondary {
            background: #334155;
            color: #e2e8f0;
        }

        /* Direct ENV Code Editor */
        .env-code-editor {
            width: 100%;
            height: 260px;
            font-family: 'JetBrains Mono', Consolas, Monaco, monospace;
            font-size: 0.88rem;
            background: #0f172a;
            color: #38bdf8;
            padding: 1rem 1.25rem;
            border-radius: 14px;
            border: 1px solid #334155;
            resize: vertical;
            line-height: 1.6;
            outline: none;
            box-sizing: border-box;
            tab-size: 4;
        }

        .env-code-editor:focus {
            box-shadow: 0 0 0 4px rgba(56, 189, 248, 0.2);
            border-color: #38bdf8;
        }

        .alert-toast {
            position: fixed;
            top: 25px;
            right: 25px;
            padding: 1rem 1.5rem;
            border-radius: 14px;
            color: #fff;
            font-weight: 600;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            z-index: 9999;
            transform: translateY(-50px);
            opacity: 0;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-toast.show {
            transform: translateY(0);
            opacity: 1;
        }

        .alert-toast.success { background: #10b981; }
        .alert-toast.error { background: #ef4444; }
    </style>
</head>

<body class="dashboard-body">
    <div id="toastNotification" class="alert-toast"></div>

    <div class="app-container">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="logo-area">
                <img src="../assets/images/logo-mpm.png" alt="MPM Logo" class="logo-image">
                <h2>eICT Desk</h2>
            </div>
            <div class="user-profile"
                style="margin-top: -1rem; margin-bottom: -1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.25rem;">Selamat kembali,</p>
                <p id="sidebarSuperadminName" style="font-weight: 700; color: var(--primary); font-size: 1rem;">Super Admin</p>
            </div>
            <nav class="nav-links">
                <a href="dashboard.php" class="nav-link">📊 Papan Pemuka</a>
                <a href="profile.php" class="nav-link">👤 Profil Saya</a>
                <a href="reports.php" class="nav-link">📝 Kelulusan Laporan</a>
                <a href="history_reports.php" class="nav-link">📜 Sejarah Laporan</a>
                <a href="users.php" class="nav-link">👤 Pengguna</a>
                <a href="departments.php" class="nav-link">🏢 Pengurusan Jabatan</a>
                <a href="inventory.php" class="nav-link">🖥️ Inventori Aset</a>
                <a href="staff_assets.php" class="nav-link">👥 Aset Staf</a>
                <a href="disposed_assets.php" class="nav-link">🗑️ Aset Lupus</a>
                <a href="audit_logs.php" class="nav-link">📜 Jejak Audit</a>
                <a href="settings.php" class="nav-link active">⚙️ Tetapan Sistem</a>
            </nav>
            <div style="margin-top: auto;">
                <a href="javascript:void(0)" onclick="handleLogout()" class="nav-link" style="color: var(--danger);">🚪 Log Keluar</a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; border-bottom: 1px solid rgba(0,0,0,0.05); padding-bottom: 1rem;">
                <div>
                    <p style="color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem;">Super Admin Portal</p>
                    <h2 style="font-size: 1.8rem; color: var(--text-main);">Konfigurasi Sistem &amp; Fail .env</h2>
                </div>
                <div id="superadminDate" style="background: rgba(255,255,255,0.9); padding: 0.6rem 1.25rem; border-radius: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); font-weight: 600; color: var(--text-main); backdrop-filter: blur(10px); font-size: 0.9rem;">
                    <!-- Tarikh -->
                </div>
            </header>

            <section style="max-width: 850px;">
                <form id="settingsForm">
                    <!-- 1. Tetapan Am -->
                    <div class="settings-card">
                        <div class="card-header-styled">
                            <h3>
                                <span class="card-header-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="4" y1="21" x2="4" y2="14"></line>
                                        <line x1="4" y1="10" x2="4" y2="3"></line>
                                        <line x1="12" y1="21" x2="12" y2="12"></line>
                                        <line x1="12" y1="8" x2="12" y2="3"></line>
                                        <line x1="20" y1="21" x2="20" y2="16"></line>
                                        <line x1="20" y1="12" x2="20" y2="3"></line>
                                        <line x1="1" y1="14" x2="7" y2="14"></line>
                                        <line x1="9" y1="8" x2="15" y2="8"></line>
                                        <line x1="17" y1="16" x2="23" y2="16"></line>
                                    </svg>
                                </span>
                                Tetapan Am Sistem
                            </h3>
                            <span class="badge-env" style="background: #f1f5f9; color: #475569;">Pangkalan Data</span>
                        </div>
                        <div class="form-group">
                            <label for="maintenance_mode">Mod Penyelenggaraan (Maintenance Mode)</label>
                            <select id="maintenance_mode" name="maintenance_mode" class="form-control" style="font-weight: 600;">
                                <option value="0">🟢 Tidak Aktif (Off) — Sistem dibuka kepada SEMUA pengguna (Staf &amp; Admin)</option>
                                <option value="1">🔴 Aktif (On) — Tutup sistem untuk Staf &amp; Admin (HANYA Super Admin dibenarkan masuk)</option>
                            </select>
                            <small style="display: block; margin-top: 0.5rem; font-size: 0.82rem; color: var(--text-muted); line-height: 1.4;">
                                ℹ️ Apabila mod ini <strong>Aktif</strong>, semua akaun <strong>Staf</strong> dan <strong>Admin</strong> akan disekat serta-merta dan tidak dibenarkan log masuk. Sesi aktif mereka akan ditamatkan secara automatik. Hanya akaun <strong>Super Admin</strong> sahaja yang boleh mengakses sistem untuk tugas konfigurasi/penyelenggaraan.
                            </small>
                        </div>
                        <div style="display: flex; justify-content: flex-end; margin-top: 1rem;">
                            <button type="submit" class="cta-btn" id="saveBtn">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                    <polyline points="7 3 7 8 15 8"></polyline>
                                </svg>
                                Simpan
                            </button>
                        </div>
                    </div>
                </form>

                <!-- 5. Direct .env Editor -->
                <div class="settings-card" style="border-top: 3px solid #0284c7;">
                    <div class="card-header-styled">
                        <div>
                            <h3 style="color: #0284c7;">
                                <span class="card-header-icon" style="background: rgba(2, 132, 199, 0.1); color: #0284c7;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="4 17 10 11 4 5"></polyline>
                                        <line x1="12" y1="19" x2="20" y2="19"></line>
                                    </svg>
                                </span>
                                Editor Terus Fail (.env)
                            </h3>
                            <div class="form-help" style="margin-top: 0.2rem;">Sunting kod fail <code>.env</code> secara manual jika diperlukan.</div>
                        </div>
                        <button type="button" class="btn-secondary" onclick="reloadEnvContent()">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="23 4 23 10 17 10"></polyline>
                                <polyline points="1 20 1 14 7 14"></polyline>
                                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                            </svg>
                            Muat Semula .env
                        </button>
                    </div>

                    <div class="form-group">
                        <textarea id="rawEnvEditor" class="env-code-editor" spellcheck="false"></textarea>
                    </div>

                    <div style="display: flex; gap: 1rem; align-items: center; justify-content: space-between; flex-wrap: wrap;">
                        <button type="button" class="cta-btn" id="saveRawEnvBtn" onclick="saveRawEnv()" style="background: #0284c7;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                <polyline points="7 3 7 8 15 8"></polyline>
                            </svg>
                            Simpan Terus ke Fail .env
                        </button>
                        <span style="font-size: 0.8rem; color: var(--text-muted);">
                            Salinan sandaran (.env.bak) akan dicipta secara automatik semasa penyimpanan.
                        </span>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script>
        // SVG Icon Markup for Eye Toggle
        const ICON_EYE_OPEN = `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>`;
        const ICON_EYE_CLOSED = `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a18.5 18.5 0 0 1 4.22-5.06"></path>
                <path d="M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 7 11 7a18.5 18.5 0 0 1-2.16 3.19"></path>
                <path d="M14.12 14.12A3 3 0 1 1 9.88 9.88"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
            </svg>`;

        document.addEventListener('DOMContentLoaded', () => {
            const userStr = sessionStorage.getItem('user');
            if (!userStr) {
                window.location.replace('../login.php');
                return;
            }
            const user = JSON.parse(userStr);
            if (user.role !== 'Super Admin' && user.role !== 'superadmin') {
                alert('Akses Ditolak. Anda bukan Super Admin.');
                window.location.replace('../login.php');
                return;
            }

            // Set date and name
            const opts = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
            document.getElementById('superadminDate').textContent = new Date().toLocaleDateString('ms-MY', opts);
            if (user && user.full_name) {
                document.getElementById('sidebarSuperadminName').textContent = user.full_name;
            }

            fetchSettings();

            document.getElementById('settingsForm').addEventListener('submit', async (e) => {
                e.preventDefault();
                await saveSettings();
            });
        });

        function showToast(message, type = 'success') {
            const toast = document.getElementById('toastNotification');
            toast.textContent = message;
            toast.className = `alert-toast ${type} show`;
            setTimeout(() => {
                toast.className = 'alert-toast';
            }, 4000);
        }

        function togglePasswordVisibility(inputId, btn) {
            const input = document.getElementById(inputId);
            if (!input) return;
            if (input.type === 'password') {
                input.type = 'text';
                btn.innerHTML = ICON_EYE_CLOSED;
                btn.setAttribute('aria-label', 'Sembunyikan kata laluan');
            } else {
                input.type = 'password';
                btn.innerHTML = ICON_EYE_OPEN;
                btn.setAttribute('aria-label', 'Tunjukkan kata laluan');
            }
        }

        async function fetchSettings() {
            try {
                const res = await fetch("../api/superadmin/settings.php");
                const data = await res.json();

                if (data.status === 'success') {
                    const s = data.data.settings;
                    if (s.maintenance_mode !== undefined) document.getElementById('maintenance_mode').value = s.maintenance_mode;

                    // Raw .env
                    if (data.data.raw_env !== undefined) {
                        document.getElementById('rawEnvEditor').value = data.data.raw_env;
                    }
                }
            } catch (e) {
                console.error(e);
                showToast('Gagal memuatkan tetapan.', 'error');
            }
        }

        async function reloadEnvContent() {
            await fetchSettings();
            showToast('Kandungan fail .env telah dimuat semula.');
        }

        async function saveSettings() {
            const btn = document.getElementById('saveBtn');
            const originalHTML = btn.innerHTML;
            btn.innerHTML = `
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="spin-icon">
                    <line x1="12" y1="2" x2="12" y2="6"></line>
                    <line x1="12" y1="18" x2="12" y2="22"></line>
                    <line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line>
                    <line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line>
                    <line x1="2" y1="12" x2="6" y2="12"></line>
                    <line x1="18" y1="12" x2="22" y2="12"></line>
                    <line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line>
                    <line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line>
                </svg> Menyimpan...`;
            btn.disabled = true;

            // Tetapan Am Sistem sahaja (Mod Penyelenggaraan).
            // Konfigurasi .env (APP_URL, SMTP, DB) diurus melalui Editor Terus Fail (.env).
            const payload = {
                action: 'save_general',
                maintenance_mode: document.getElementById('maintenance_mode').value
            };

            try {
                const res = await fetch("../api/superadmin/settings.php", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                if (data.status === 'success') {
                    showToast(data.message || 'Tetapan am sistem berjaya disimpan!');
                    await fetchSettings();
                } else {
                    showToast('Ralat: ' + data.message, 'error');
                }
            } catch (e) {
                console.error(e);
                showToast('Gagal menyimpan tetapan.', 'error');
            } finally {
                btn.innerHTML = originalHTML;
                btn.disabled = false;
            }
        }

        async function saveRawEnv() {
            const btn = document.getElementById('saveRawEnvBtn');
            const originalHTML = btn.innerHTML;
            const content = document.getElementById('rawEnvEditor').value;

            if (!confirm('Adakah anda pasti mahu menyimpan fail .env ini? Pastikan tiada ralat sintaks.')) {
                return;
            }

            btn.innerHTML = `
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="spin-icon">
                    <line x1="12" y1="2" x2="12" y2="6"></line>
                    <line x1="12" y1="18" x2="12" y2="22"></line>
                </svg> Menyimpan fail .env...`;
            btn.disabled = true;

            try {
                const res = await fetch("../api/superadmin/settings.php", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'save_raw_env',
                        raw_env: content
                    })
                });
                const data = await res.json();

                if (data.status === 'success') {
                    showToast(data.message || 'Fail .env berjaya disimpan!');
                    await fetchSettings();
                } else {
                    showToast('Ralat: ' + data.message, 'error');
                }
            } catch (e) {
                console.error(e);
                showToast('Gagal menyimpan fail .env.', 'error');
            } finally {
                btn.innerHTML = originalHTML;
                btn.disabled = false;
            }
        }
    </script>
</body>

</html>
