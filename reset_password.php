<!DOCTYPE html>
<html lang="ms">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tetapan Semula Kata Laluan | SMART BAZAR@MUAR</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            padding: 0;
            font-family: 'Outfit', sans-serif;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .input-wrap {
            position: relative;
        }

        .toggle-pw {
            position: absolute;
            right: 0.85rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1.1rem;
            color: #64748b;
            padding: 0;
            display: flex;
            align-items: center;
        }

        .alert-box {
            padding: 0.85rem 1rem;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 1.1rem;
            display: none;
            text-align: center;
            line-height: 1.45;
        }

        .alert-error {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .alert-success {
            background: #f0fdf4;
            color: #16a34a;
            border: 1px solid #bbf7d0;
        }

        .btn-teal {
            width: 100%;
            padding: 0.85rem 1.25rem;
            background: #00897b;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 137, 123, 0.25);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-teal:hover {
            background: #00796b;
            transform: translateY(-1px);
        }

        .btn-teal:disabled {
            background: #94a3b8;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .auth-label {
            display: block;
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 0.4rem;
        }

        .auth-input {
            width: 100%;
            padding: 0.8rem 1rem;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.9rem;
            box-sizing: border-box;
            outline: none;
            transition: border-color 0.2s;
            font-family: inherit;
        }

        .auth-input:focus {
            border-color: #00897b;
            box-shadow: 0 0 0 3px rgba(0, 137, 123, 0.15);
        }

        /* Sembunyikan ikon mata bawaan pelayar (Microsoft Edge & IE) */
        input[type="password"]::-ms-reveal,
        input[type="password"]::-ms-clear {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        .pw-label-row {
            display: flex;
            align-items: center;
            position: relative;
            margin-bottom: 0.4rem;
        }

        /* Info Badge Icon */
        .info-badge-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 0.75rem;
            cursor: pointer;
            margin-left: 6px;
            transition: all 0.2s;
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .info-badge-btn:hover {
            background: #0284c7;
            color: #ffffff;
        }

        /* Floating Requirements Popover Card */
        .pw-requirements-popover {
            position: absolute;
            bottom: calc(100% + 12px);
            left: 0;
            background: #ffffff;
            border-radius: 14px;
            padding: 14px 18px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12), 0 2px 6px rgba(15, 23, 42, 0.04);
            border: 1px solid #e2e8f0;
            z-index: 100;
            width: 320px;
            max-width: calc(100vw - 48px);
            box-sizing: border-box;
            display: none;
            animation: popoverFadeIn 0.2s ease-out;
        }

        .info-badge-btn:hover ~ .pw-requirements-popover,
        .pw-requirements-popover:hover,
        .pw-requirements-popover.show {
            display: block !important;
        }

        .pw-requirements-popover::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 145px;
            border-width: 8px 8px 0 8px;
            border-style: solid;
            border-color: #ffffff transparent transparent transparent;
        }

        .pw-requirements-popover::before {
            content: '';
            position: absolute;
            top: 100%;
            left: 144px;
            border-width: 9px 9px 0 9px;
            border-style: solid;
            border-color: #cbd5e1 transparent transparent transparent;
        }

        @keyframes popoverFadeIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .pw-req-title {
            font-weight: 700;
            font-size: 0.88rem;
            color: #0f172a;
            margin-bottom: 10px;
        }

        .pw-req-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .pw-req-item {
            font-size: 0.82rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 8px;
            line-height: 1.25;
            transition: color 0.2s;
        }

        .pw-req-item .req-icon {
            width: 18px;
            height: 18px;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            flex-shrink: 0;
            background: #e2e8f0;
            color: #94a3b8;
            transition: all 0.2s;
        }

        .pw-req-item.valid {
            color: #0f172a;
            font-weight: 500;
        }

        .pw-req-item.valid .req-icon {
            background: #10b981;
            color: #ffffff;
        }

        /* Password Strength Meter */
        .pw-strength-track {
            height: 6px;
            border-radius: 9999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-top: 10px;
            margin-bottom: 6px;
        }

        .pw-strength-bar {
            height: 100%;
            width: 0%;
            transition: width 0.3s ease, background-color 0.3s ease;
            border-radius: 9999px;
        }

        .pw-strength-label {
            font-size: 0.82rem;
            color: #64748b;
            font-weight: 500;
        }

        .match-feedback {
            font-size: 0.8rem;
            margin-top: 6px;
            min-height: 18px;
            font-weight: 600;
        }
    </style>
</head>

<body>

    <!-- Header Navbar -->
    <header style="padding: 1.2rem 2rem; display: flex; align-items: center; justify-content: space-between; background: #ffffff; border-bottom: 1px solid #e2e8f0;">
        <a href="index.php" style="text-decoration: none; display: flex; align-items: center; gap: 10px;">
            <img src="assets/images/logo.png" alt="MPM Logo" style="height: 42px; width: auto;" onerror="this.src='logo.png'">
            <div>
                <span style="font-size: 1.15rem; font-weight: 800; color: #0f172a; letter-spacing: -0.3px;">SMART BAZAR<span style="color: #00897b;">@MUAR</span></span>
                <div style="font-size: 0.72rem; color: #64748b; font-weight: 600;">Majlis Perbandaran Muar</div>
            </div>
        </a>
        <div>
            <a href="login_peniaga.php" style="font-size: 0.85rem; color: #00897b; text-decoration: none; font-weight: 700;">
                <i class="bi bi-box-arrow-in-right me-1"></i> Log Masuk
            </a>
        </div>
    </header>

    <!-- Main Container -->
    <main style="display: flex; align-items: center; justify-content: center; padding: 2.5rem 1rem; flex: 1;">
        <div style="padding: 2.5rem 2.2rem; width: 100%; max-width: 440px; background: #ffffff; border-radius: 18px; box-shadow: 0 10px 30px rgba(0,0,0,0.06); border: 1px solid #e2e8f0; box-sizing: border-box;">

            <!-- Header Icon & Title -->
            <div style="text-align: center; margin-bottom: 1.6rem;">
                <div style="width: 58px; height: 58px; border-radius: 50%; background: #e6f4f2; color: #00897b; font-size: 1.6rem; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.8rem auto;">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <h2 id="pageTitle" style="margin: 0 0 0.35rem 0; font-size: 1.45rem; font-weight: 800; color: #0f172a;">Tetapan Semula Kata Laluan</h2>
                <p id="pageSubtitle" style="color: #64748b; font-size: 0.86rem; margin: 0; line-height: 1.45;">
                    Sila masukkan maklumat akaun anda di bawah.
                </p>
            </div>

            <!-- Alerts -->
            <div id="alertError" class="alert-box alert-error"></div>
            <div id="alertSuccess" class="alert-box alert-success"></div>

            <!-- 1. BORANG PERMOHONAN TETAPAN SEMULA (JIKA TIADA TOKEN) -->
            <form id="requestForm" style="display: none;">
                <div style="margin-bottom: 1.25rem;">
                    <label class="auth-label" for="requestEmail">E-mel atau Username Akaun</label>
                    <input type="text" id="requestEmail" class="auth-input" placeholder="cth: peniaga@gmail.com atau peniaga1" required>
                    <div style="font-size: 0.74rem; color: #64748b; margin-top: 0.35rem;">
                        Pautan tetapan semula akan dihantar terus ke alamat e-mel berdaftar anda.
                    </div>
                </div>

                <button type="submit" id="requestBtn" class="btn-teal">
                    <i class="bi bi-send-fill"></i> Hantar Pautan Tetapan Semula
                </button>

                <div style="text-align: center; margin-top: 1.4rem; padding-top: 1rem; border-top: 1px solid #f1f5f9; font-size: 0.82rem;">
                    <a href="login_peniaga.php" style="color: #00897b; text-decoration: none; font-weight: 700;">
                        <i class="bi bi-arrow-left"></i> Kembali ke Log Masuk Peniaga
                    </a>
                </div>
            </form>

            <!-- 2. BORANG TUKAR KATA LALUAN (JIKA ADA TOKEN SAH) -->
            <form id="resetForm" style="display: none;">
                <div style="margin-bottom: 1.1rem;">
                    <div class="pw-label-row">
                        <label class="auth-label" style="margin-bottom: 0;" for="new_password">Kata Laluan Baharu <span style="color: #dc2626;">*</span></label>
                        <button type="button" class="info-badge-btn" id="pwInfoBtn" onclick="toggleRequirementsPopover(event)" title="Syarat Kata Laluan">
                            <i class="bi bi-info"></i>
                        </button>

                        <!-- Floating Requirements Popover -->
                        <div class="pw-requirements-popover" id="pwRequirementsPopover">
                            <div class="pw-req-title">Syarat Kata Laluan:</div>
                            <ul class="pw-req-list">
                                <li class="pw-req-item" id="req-length">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Sekurang-kurangnya 8 aksara</span>
                                </li>
                                <li class="pw-req-item" id="req-case">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Mengandungi huruf besar &amp; kecil</span>
                                </li>
                                <li class="pw-req-item" id="req-number">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Mengandungi sekurang-kurangnya 1 nombor</span>
                                </li>
                                <li class="pw-req-item" id="req-symbol">
                                    <span class="req-icon"><i class="bi bi-check-lg"></i></span>
                                    <span>Mengandungi 1 simbol khas (e.g. @, #, $, !)</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="input-wrap">
                        <input type="password" id="new_password" class="auth-input" style="padding-right: 2.6rem;" placeholder="Min 8 aksara" required minlength="8" autocomplete="new-password">
                        <button type="button" class="toggle-pw" onclick="togglePw('new_password', this)" title="Papar/Sembunyi Kata Laluan">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>

                    <!-- Password Strength Meter -->
                    <div class="pw-strength-track">
                        <div class="pw-strength-bar" id="strengthBar"></div>
                    </div>
                    <div class="pw-strength-label" id="strengthText">
                        Kekuatan Kata Laluan: <span style="color: #94a3b8;">Belum diisi</span>
                    </div>
                </div>

                <div style="margin-bottom: 1.4rem;">
                    <label class="auth-label" for="confirm_password">Sahkan Kata Laluan Baharu <span style="color: #dc2626;">*</span></label>
                    <div class="input-wrap">
                        <input type="password" id="confirm_password" class="auth-input" style="padding-right: 2.6rem;" placeholder="Ulang kata laluan baharu" required minlength="8" autocomplete="new-password">
                        <button type="button" class="toggle-pw" onclick="togglePw('confirm_password', this)" title="Papar/Sembunyi Kata Laluan">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div id="matchFeedback" class="match-feedback"></div>
                </div>

                <button type="submit" id="submitBtn" class="btn-teal">
                    <i class="bi bi-check2-circle"></i> Sahkan Kata Laluan Baharu
                </button>
            </form>

            <!-- 3. KEADAAN TOKEN TIDAK SAH / TAMAT TEMPOH -->
            <div id="invalidToken" style="display: none; text-align: center; padding: 1rem 0;">
                <div style="font-size: 2.4rem; color: #ef4444; margin-bottom: 0.6rem;">
                    <i class="bi bi-exclamation-octagon-fill"></i>
                </div>
                <h4 style="color: #0f172a; font-weight: 800; margin: 0 0 0.4rem 0;">Pautan Tidak Sah atau Tamat Tempoh</h4>
                <p style="color: #64748b; font-size: 0.85rem; margin-bottom: 1.4rem; line-height: 1.5;">
                    Pautan tetapan semula ini tidak sah atau telah tamat tempoh keselamatan (1 jam). Sila mohon semula pautan baharu.
                </p>
                <button type="button" onclick="showRequestMode()" class="btn-teal" style="margin-bottom: 0.75rem;">
                    <i class="bi bi-arrow-repeat"></i> Mohon Pautan Baharu
                </button>
                <div>
                    <a href="login_peniaga.php" style="color: #64748b; font-size: 0.82rem; text-decoration: underline;">
                        Kembali ke Log Masuk
                    </a>
                </div>
            </div>

            <!-- Loading State -->
            <div id="loadingState" style="text-align: center; padding: 1.5rem 0;">
                <div style="font-size: 1.8rem; color: #00897b; margin-bottom: 0.6rem;">
                    <i class="bi bi-hourglass-split"></i>
                </div>
                <p style="color: #64748b; font-size: 0.88rem; margin: 0;">Memeriksa status pautan keselamatan...</p>
            </div>

        </div>
    </main>

    <!-- Footer -->
    <footer style="text-align: center; padding: 1.2rem; font-size: 0.78rem; color: #64748b; border-top: 1px solid #e2e8f0; background: #ffffff;">
        &copy; <?= date('Y') ?> Majlis Perbandaran Muar. Hak Cipta Terpelihara.
    </footer>

    <script>
        const params = new URLSearchParams(window.location.search);
        const token = params.get('token');

        window.addEventListener('DOMContentLoaded', () => {
            const loading = document.getElementById('loadingState');
            if (loading) loading.style.display = 'none';

            if (!token || token.length !== 64) {
                // Tiada token - paparkan borang permohonan pautan
                showRequestMode();
            } else {
                // Ada token - paparkan borang masukkan kata laluan baharu
                showResetMode();
            }
        });

        function showRequestMode() {
            document.getElementById('pageTitle').textContent = 'Lupa Kata Laluan?';
            document.getElementById('pageSubtitle').textContent = 'Masukkan alamat e-mel atau username akaun anda untuk menerima pautan tetapan semula.';
            document.getElementById('invalidToken').style.display = 'none';
            document.getElementById('resetForm').style.display = 'none';
            document.getElementById('requestForm').style.display = 'block';
            hideAlerts();
        }

        function showResetMode() {
            document.getElementById('pageTitle').textContent = 'Kata Laluan Baharu';
            document.getElementById('pageSubtitle').textContent = 'Masukkan kata laluan baharu anda di bawah untuk mengemaskini akaun.';
            document.getElementById('requestForm').style.display = 'none';
            document.getElementById('invalidToken').style.display = 'none';
            document.getElementById('resetForm').style.display = 'block';
            hideAlerts();
        }

        function showInvalid() {
            document.getElementById('pageTitle').textContent = 'Pautan Tamat Tempoh';
            document.getElementById('pageSubtitle').textContent = 'Sila mohon semula pautan tetapan semula kata laluan baharu.';
            document.getElementById('requestForm').style.display = 'none';
            document.getElementById('resetForm').style.display = 'none';
            document.getElementById('invalidToken').style.display = 'block';
            hideAlerts();
        }

        function togglePw(id, btn) {
            const input = document.getElementById(id);
            const icon = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'bi bi-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'bi bi-eye';
            }
        }

        // Popover toggle & interactive 4-requirement password validator
        function toggleRequirementsPopover(e) {
            if (e) e.stopPropagation();
            const pop = document.getElementById('pwRequirementsPopover');
            if (pop) pop.classList.toggle('show');
        }

        const newPasswordInput = document.getElementById('new_password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const pwInfoBtn = document.getElementById('pwInfoBtn');
        const popover = document.getElementById('pwRequirementsPopover');

        if (pwInfoBtn) {
            pwInfoBtn.addEventListener('mouseenter', function() {
                if (popover) popover.classList.add('show');
            });
            pwInfoBtn.addEventListener('mouseleave', function() {
                setTimeout(function() {
                    if (popover && !popover.matches(':hover') && document.activeElement !== newPasswordInput) {
                        popover.classList.remove('show');
                    }
                }, 100);
            });
        }

        if (popover) {
            popover.addEventListener('mouseenter', function() {
                popover.classList.add('show');
            });
            popover.addEventListener('mouseleave', function() {
                if (document.activeElement !== newPasswordInput) {
                    popover.classList.remove('show');
                }
            });
        }

        function updateReqItem(elementId, isValid) {
            const el = document.getElementById(elementId);
            if (!el) return;
            if (isValid) {
                el.classList.add('valid');
            } else {
                el.classList.remove('valid');
            }
        }

        function checkPasswordMatch() {
            if (!newPasswordInput || !confirmPasswordInput) return;
            const p1 = newPasswordInput.value;
            const p2 = confirmPasswordInput.value;
            const feedback = document.getElementById('matchFeedback');
            if (!feedback) return;

            if (p2.length === 0) {
                feedback.innerHTML = '';
                return;
            }
            if (p1 === p2) {
                feedback.innerHTML = '<span style="color: #16a34a;"><i class="bi bi-check-circle me-1"></i> Kata laluan sepadan</span>';
            } else {
                feedback.innerHTML = '<span style="color: #dc2626;"><i class="bi bi-x-circle me-1"></i> Kata laluan tidak sepadan</span>';
            }
        }

        if (newPasswordInput) {
            newPasswordInput.addEventListener('focus', function() {
                if (popover) popover.classList.add('show');
            });

            newPasswordInput.addEventListener('blur', function() {
                setTimeout(function() {
                    if (popover && !popover.matches(':hover') && (!pwInfoBtn || !pwInfoBtn.matches(':hover'))) {
                        popover.classList.remove('show');
                    }
                }, 150);
            });

            newPasswordInput.addEventListener('input', function() {
                const val = this.value;
                const reqLength = val.length >= 8;
                const reqCase = /[A-Z]/.test(val) && /[a-z]/.test(val);
                const reqNumber = /[0-9]/.test(val);
                const reqSymbol = /[^A-Za-z0-9]/.test(val);

                updateReqItem('req-length', reqLength);
                updateReqItem('req-case', reqCase);
                updateReqItem('req-number', reqNumber);
                updateReqItem('req-symbol', reqSymbol);

                let score = 0;
                if (reqLength) score++;
                if (reqCase) score++;
                if (reqNumber) score++;
                if (reqSymbol) score++;

                const bar = document.getElementById('strengthBar');
                const text = document.getElementById('strengthText');

                if (val.length === 0) {
                    bar.style.width = '0%';
                    bar.style.backgroundColor = '#e2e8f0';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color: #94a3b8;">Belum diisi</span>';
                } else if (score <= 1) {
                    bar.style.width = '25%';
                    bar.style.backgroundColor = '#ef4444';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ef4444; font-weight:700;">Sangat Lemah</span>';
                } else if (score === 2) {
                    bar.style.width = '50%';
                    bar.style.backgroundColor = '#f97316';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#f97316; font-weight:700;">Lemah</span>';
                } else if (score === 3) {
                    bar.style.width = '75%';
                    bar.style.backgroundColor = '#eab308';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#ca8a04; font-weight:700;">Sederhana</span>';
                } else {
                    bar.style.width = '100%';
                    bar.style.backgroundColor = '#10b981';
                    text.innerHTML = 'Kekuatan Kata Laluan: <span style="color:#10b981; font-weight:700;">Kuat</span>';
                }

                checkPasswordMatch();
            });
        }

        if (confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        }

        document.addEventListener('click', function(e) {
            if (popover && popover.classList.contains('show')) {
                if (newPasswordInput && !newPasswordInput.contains(e.target) && !popover.contains(e.target) && (!pwInfoBtn || !pwInfoBtn.contains(e.target))) {
                    popover.classList.remove('show');
                }
            }
        });

        // 1. Submit Request Form (Permohonan Pautan E-mel)
        document.getElementById('requestForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const email = document.getElementById('requestEmail').value.trim();
            const btn = document.getElementById('requestBtn');

            hideAlerts();

            if (!email) {
                showError('Sila masukkan alamat e-mel atau username anda.');
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Menghantar e-mel...';

            const formData = new FormData();
            formData.append('email', email);

            try {
                const res = await fetch("api/forgot_password.php", {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();

                if (data.status === 'success') {
                    let htmlMsg = data.message;
                    if (data.reset_link) {
                        htmlMsg += '<div style="margin-top:14px;"><a href="' + data.reset_link + '" class="btn-teal" style="text-decoration:none; display:inline-flex; width:100%; justify-content:center; padding:10px 14px; font-size:0.86rem;"><i class="bi bi-key-fill me-1"></i> Klik Di Sini Untuk Terus Tukar Kata Laluan &raquo;</a></div>';
                    }
                    showSuccess(htmlMsg);
                    document.getElementById('requestForm').reset();
                } else {
                    showError(data.message || 'Ralat memproses permohonan.');
                }
            } catch (err) {
                showError('Ralat sambungan ke pelayan. Sila cuba sebentar lagi.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-send-fill"></i> Hantar Pautan Tetapan Semula';
            }
        });

        // 2. Submit Reset Form (Tetapkan Kata Laluan Baharu)
        document.getElementById('resetForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const pw = document.getElementById('new_password').value;
            const cpw = document.getElementById('confirm_password').value;
            const btn = document.getElementById('submitBtn');

            hideAlerts();

            const reqLength = pw.length >= 8;
            const reqCase = /[A-Z]/.test(pw) && /[a-z]/.test(pw);
            const reqNumber = /[0-9]/.test(pw);
            const reqSymbol = /[^A-Za-z0-9]/.test(pw);

            if (!reqLength || !reqCase || !reqNumber || !reqSymbol) {
                if (popover) popover.classList.add('show');
                showError('Sila pastikan kata laluan baharu anda memenuhi semua 4 syarat keselamatan yang ditetapkan.');
                if (newPasswordInput) newPasswordInput.focus();
                return;
            }
            if (pw !== cpw) {
                showError('Kata laluan baharu dan pengesahan kata laluan tidak sepadan. Sila semak semula.');
                if (confirmPasswordInput) confirmPasswordInput.focus();
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Mengemaskini...';

            const formData = new FormData();
            formData.append('token', token);
            formData.append('password', pw);
            formData.append('confirm_password', cpw);

            try {
                const res = await fetch("api/reset_password.php", {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();

                if (data.status === 'success') {
                    document.getElementById('resetForm').style.display = 'none';
                    showSuccess(data.message + ' Mengalihkan anda ke laman log masuk...');
                    const redirectUrl = data.redirect || 'login_peniaga.php';
                    setTimeout(() => window.location.href = redirectUrl, 2500);
                } else {
                    showError(data.message || 'Ralat tidak diketahui.');
                    if (data.message.includes('tidak sah') || data.message.includes('tamat tempoh')) {
                        setTimeout(showInvalid, 1800);
                    }
                }
            } catch (err) {
                showError('Ralat sambungan ke pelayan. Sila cuba lagi.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-check2-circle"></i> Sahkan Kata Laluan Baharu';
            }
        });

        function showError(msg) {
            const el = document.getElementById('alertError');
            el.innerHTML = '<i class="bi bi-exclamation-circle-fill me-1"></i> ' + msg;
            el.style.display = 'block';
        }

        function showSuccess(msg) {
            const el = document.getElementById('alertSuccess');
            el.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> ' + msg;
            el.style.display = 'block';
        }

        function hideAlerts() {
            document.getElementById('alertError').style.display = 'none';
            document.getElementById('alertSuccess').style.display = 'none';
        }
    </script>

</body>

</html>
