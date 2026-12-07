<?php
/**
 * TETAPAN SISTEM & KONFIGURASI .ENV (SUPER ADMIN)
 * Sama seperti eict_desk/superadmin bahagian tetapan sistem.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentRole = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
if ($currentRole !== 'Super Admin' && !empty($_SESSION['user_id'])) {
    $cStmt = $conn->prepare("SELECT peranan FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    if ($cStmt) {
        $cStmt->bind_param("i", $_SESSION['user_id']);
        $cStmt->execute();
        $cRes = $cStmt->get_result();
        if ($cRow = $cRes->fetch_assoc()) {
            $currentRole = $cRow['peranan'];
            $_SESSION['user_peranan'] = $currentRole;
            $_SESSION['peranan'] = $currentRole;
        }
        $cStmt->close();
    }
}
if ($currentRole !== 'Super Admin') {
    echo '<div class="alert alert-danger m-4">Akses tidak dibenarkan. Halaman ini hanya untuk Super Admin.</div>';
    return;
}
?>

<style>
    .tetapan-page-wrap {
        padding: 5px 0 35px;
        max-width: 950px;
    }

    .tetapan-heading {
        margin-bottom: 25px;
    }

    .tetapan-heading h2 {
        font-size: 24px;
        font-weight: 800;
        color: #164e47;
        margin: 0;
    }

    .tetapan-heading p {
        margin: 5px 0 0;
        color: #6b7d79;
        font-size: 14px;
    }

    .settings-card {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 18px;
        padding: 26px;
        box-shadow: 0 4px 18px rgba(38, 59, 58, 0.04);
        margin-bottom: 25px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .settings-card:hover {
        border-color: #b9d4d0;
        box-shadow: 0 8px 24px rgba(38, 59, 58, 0.08);
    }

    .card-header-styled {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 1px solid #eef2f1;
        flex-wrap: wrap;
        gap: 12px;
    }

    .card-header-styled h3 {
        margin: 0;
        color: #164e47;
        font-size: 17px;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .card-header-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: rgba(47, 129, 120, 0.12);
        color: #2F8178;
        font-size: 18px;
    }

    .badge-env {
        background: #e0f2fe;
        color: #0369a1;
        padding: 4px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.3px;
    }

    .form-group-item {
        margin-bottom: 18px;
    }

    .form-group-item label {
        display: block;
        margin-bottom: 8px;
        font-weight: 700;
        color: #374151;
        font-size: 14px;
    }

    .form-control-custom {
        width: 100%;
        padding: 11px 14px;
        border: 1px solid #dce6e4;
        background: #fbfdfc;
        border-radius: 10px;
        font-size: 14px;
        color: #263b3a;
        box-sizing: border-box;
        transition: 0.2s ease;
    }

    .form-control-custom:focus {
        border-color: #2F8178;
        background: #ffffff;
        outline: none;
        box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.12);
    }

    .help-desc {
        display: block;
        margin-top: 8px;
        font-size: 13px;
        color: #6b7d79;
        line-height: 1.5;
    }

    .btn-teal-save {
        background: #2F8178;
        color: #ffffff;
        border: none;
        padding: 10px 22px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 14px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        transition: 0.2s ease;
    }

    .btn-teal-save:hover {
        background: #256a62;
        color: #ffffff;
    }

    .btn-outline-reload {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #475569;
        padding: 8px 14px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        transition: 0.2s ease;
    }

    .btn-outline-reload:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
    }

    .env-code-editor {
        width: 100%;
        height: 280px;
        font-family: 'JetBrains Mono', Consolas, Monaco, monospace;
        font-size: 13.5px;
        background: #0f172a;
        color: #38bdf8;
        padding: 16px;
        border-radius: 12px;
        border: 1px solid #334155;
        resize: vertical;
        line-height: 1.6;
        outline: none;
        box-sizing: border-box;
        tab-size: 4;
    }

    .env-code-editor:focus {
        border-color: #38bdf8;
        box-shadow: 0 0 0 4px rgba(56, 189, 248, 0.15);
    }

    .toast-alert-styled {
        position: fixed;
        top: 25px;
        right: 25px;
        padding: 14px 22px;
        border-radius: 12px;
        color: #fff;
        font-weight: 600;
        box-shadow: 0 10px 30px rgba(0,0,0,0.18);
        z-index: 9999;
        transform: translateY(-50px);
        opacity: 0;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 14px;
    }

    .toast-alert-styled.show {
        transform: translateY(0);
        opacity: 1;
    }

    .toast-alert-styled.success { background: #10b981; }
    .toast-alert-styled.error { background: #ef4444; }
</style>

<div class="tetapan-page-wrap">

    <div id="toastAlert" class="toast-alert-styled"></div>

    <div class="tetapan-heading">
        <h2>Tetapan Sistem &amp; Fail .env</h2>
        <p>Konfigurasi status penyelenggaraan dan parameter persekitaran SMART BAZAR@MUAR.</p>
    </div>

    <!-- 1. TETAPAN AM SISTEM -->
    <div class="settings-card">
        <div class="card-header-styled">
            <h3>
                <span class="card-header-icon">
                    <i class="bi bi-sliders2"></i>
                </span>
                Tetapan Am Sistem
            </h3>
            <span class="badge-env" style="background: #eef2f6; color: #475569;">
                <i class="bi bi-database me-1"></i> Pangkalan Data
            </span>
        </div>

        <form id="generalSettingsForm">
            <div class="form-group-item">
                <label for="maintenance_mode">Mod Penyelenggaraan (Maintenance Mode)</label>
                <select id="maintenance_mode" name="maintenance_mode" class="form-control-custom" style="font-weight: 600;">
                    <option value="0">🟢 Tidak Aktif (Off) — Sistem dibuka kepada SEMUA pengguna (Peniaga &amp; Admin)</option>
                    <option value="1">🔴 Aktif (On) — Tutup sistem untuk Peniaga &amp; Admin (HANYA Super Admin dibenarkan)</option>
                </select>
                <small class="help-desc">
                    <i class="bi bi-info-circle me-1"></i> Apabila mod ini <strong>Aktif</strong>, peniaga dan admin biasa akan diarahkan ke paparan <em>Mod Penyelenggaraan</em> dan sesi aktif mereka akan disekat. Hanya akaun <strong>Super Admin</strong> dibenarkan mengakses sistem untuk tujuan konfigurasi dan pengemaskinian.
                </small>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <button type="submit" class="btn-teal-save" id="saveGeneralBtn">
                    <i class="bi bi-check2-circle"></i> Simpan Tetapan Am
                </button>
            </div>
        </form>
    </div>

    <!-- 2. KAWALAN TARIKH & MASA TUTUP PERMOHONAN / KEMAS KINI -->
    <div class="settings-card" style="border-top: 4px solid #00897b;">
        <div class="card-header-styled">
            <div>
                <h3 style="color: #00695c;">
                    <span class="card-header-icon" style="background: rgba(0, 137, 123, 0.12); color: #00897b;">
                        <i class="bi bi-calendar-event"></i>
                    </span>
                    Kawalan Tarikh &amp; Masa Tutup Kemas Kini Maklumat
                </h3>
                <small class="text-muted" style="font-size: 12.5px; margin-top: 3px; display: block;">
                    Kawal tarikh dan masa tutup permohonan. Tarikh ini dipaparkan secara langsung pada notis permohonan peniaga: <em>"sehingga tarikh tutup pada [tarikh] [masa]"</em> dan sistem akan mengunci kemas kini secara automatik selepas tempoh ini berakhir.
                </small>
            </div>
            <span class="badge-env" style="background: #e6f4f2; color: #00897b;">
                <i class="bi bi-clock-history me-1"></i> Buka / Kemas Kini
            </span>
        </div>

        <form id="tarikhSettingsForm">
            <div class="row g-3">
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #374151;">Tahun Permohonan</label>
                    <input type="number" id="tarikh_tahun" name="tahun" class="form-control-custom" min="2020" max="2050" required>
                </div>
                <div class="col-md-5 col-sm-6">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #374151;">Status Permohonan</label>
                    <select id="tarikh_status" name="status" class="form-control-custom" style="font-weight: 600;">
                        <option value="Aktif">🟢 Aktif (Dibuka untuk Permohonan &amp; Kemas Kini)</option>
                        <option value="Tidak Aktif">🔴 Ditutup / Tidak Aktif</option>
                    </select>
                </div>
                <div class="col-md-4 col-sm-12">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #374151;">Catatan Hebahan</label>
                    <input type="text" id="tarikh_catatan" name="catatan" class="form-control-custom" placeholder="Contoh: Permohonan Bazar Ramadan 2026">
                </div>

                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #374151;">Tarikh Buka</label>
                    <input type="date" id="tarikh_mula" name="tarikh_mula" class="form-control-custom" required>
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #374151;">Masa Buka</label>
                    <input type="time" id="masa_mula" name="masa_mula" class="form-control-custom" required>
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #dc2626;"><i class="bi bi-clock-fill text-danger me-1"></i> Tarikh Tutup (Kemas Kini)</label>
                    <input type="date" id="tarikh_tutup" name="tarikh_tutup" class="form-control-custom" style="border-color: #fca5a5; font-weight: 700;" required>
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #dc2626;"><i class="bi bi-alarm-fill text-danger me-1"></i> Masa Tutup</label>
                    <input type="time" id="masa_tutup" name="masa_tutup" class="form-control-custom" style="border-color: #fca5a5; font-weight: 700;" required>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top flex-wrap gap-2">
                <span class="text-muted small">
                    <i class="bi bi-info-circle me-1 text-primary"></i> Perubahan tarikh tutup ini juga boleh dikawal di menu <a href="dashboard.php?page=petak" class="text-decoration-none fw-semibold">Pengurusan Petak</a>.
                </span>
                <button type="submit" class="btn-teal-save" id="saveTarikhBtn" style="background: #00897b;">
                    <i class="bi bi-calendar-check-fill"></i> Simpan Tarikh &amp; Masa Tutup
                </button>
            </div>
        </form>
    </div>

    <!-- 3. EDITOR TERUS FAIL (.ENV) -->
    <div class="settings-card" style="border-top: 4px solid #0284c7;">
        <div class="card-header-styled">
            <div>
                <h3 style="color: #0369a1;">
                    <span class="card-header-icon" style="background: rgba(2, 132, 199, 0.1); color: #0284c7;">
                        <i class="bi bi-terminal"></i>
                    </span>
                    Editor Terus Fail (.env)
                </h3>
                <small class="text-muted" style="font-size: 12px; margin-top: 3px; display: block;">
                    Sunting pemboleh ubah fail <code>.env</code> (Database, Mail/SMTP, URL Aplikasi) secara langsung.
                </small>
            </div>

            <button type="button" class="btn-outline-reload" onclick="reloadEnv()">
                <i class="bi bi-arrow-clockwise"></i> Muat Semula .env
            </button>
        </div>

        <div class="form-group-item">
            <textarea id="rawEnvEditor" class="env-code-editor" spellcheck="false" placeholder="Memuatkan fail .env..."></textarea>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <button type="button" class="btn-teal-save" id="saveEnvBtn" onclick="saveRawEnv()" style="background: #0284c7;">
                <i class="bi bi-floppy"></i> Simpan Terus ke Fail .env
            </button>
            <span style="font-size: 12px; color: #6b7d79;">
                <i class="bi bi-shield-check me-1"></i> Salinan sandaran (<code>.env.bak</code>) dicipta automatik sebelum fail disimpan.
            </span>
        </div>
    </div>

</div>

<script>
function showNotification(message, type = 'success') {
    const toast = document.getElementById('toastAlert');
    toast.textContent = message;
    toast.className = `toast-alert-styled ${type} show`;
    setTimeout(() => {
        toast.className = 'toast-alert-styled';
    }, 4500);
}

// Muat data tetapan semasa
async function loadSettings() {
    try {
        const res = await fetch('../api/superadmin/settings.php');
        const json = await res.json();

        if (json.status === 'success') {
            const s = json.data.settings;
            if (s.maintenance_mode !== undefined) {
                document.getElementById('maintenance_mode').value = s.maintenance_mode;
            }
            if (json.data.tarikh_permohonan) {
                const tp = json.data.tarikh_permohonan;
                if (document.getElementById('tarikh_tahun')) document.getElementById('tarikh_tahun').value = tp.tahun || new Date().getFullYear();
                if (document.getElementById('tarikh_mula')) document.getElementById('tarikh_mula').value = tp.tarikh_mula || '';
                if (document.getElementById('masa_mula')) document.getElementById('masa_mula').value = (tp.masa_mula || '08:00').substring(0, 5);
                if (document.getElementById('tarikh_tutup')) document.getElementById('tarikh_tutup').value = tp.tarikh_tutup || '';
                if (document.getElementById('masa_tutup')) document.getElementById('masa_tutup').value = (tp.masa_tutup || '17:00').substring(0, 5);
                if (document.getElementById('tarikh_status')) document.getElementById('tarikh_status').value = tp.status || 'Aktif';
                if (document.getElementById('tarikh_catatan')) document.getElementById('tarikh_catatan').value = tp.catatan || '';
            }
            if (json.data.raw_env !== undefined) {
                document.getElementById('rawEnvEditor').value = json.data.raw_env;
            }
        } else {
            showNotification(json.message || 'Gagal memuatkan tetapan.', 'error');
        }
    } catch (e) {
        console.error(e);
        showNotification('Ralat memuatkan tetapan sistem.', 'error');
    }
}

async function reloadEnv() {
    await loadSettings();
    showNotification('Kandungan fail .env telah dimuat semula dari pelayan.');
}

// Simpan Tetapan Am (Mod Penyelenggaraan)
document.getElementById('generalSettingsForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('saveGeneralBtn');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Menyimpan...';
    btn.disabled = true;

    const payload = {
        action: 'save_general',
        maintenance_mode: document.getElementById('maintenance_mode').value
    };

    try {
        const res = await fetch('../api/superadmin/settings.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message, 'success');
        } else {
            showNotification(data.message || 'Ralat menyimpan tetapan.', 'error');
        }
    } catch (err) {
        showNotification('Ralat sambungan pelayan.', 'error');
    } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
});

// Simpan Tetapan Tarikh & Masa Tutup Kemas Kini
document.getElementById('tarikhSettingsForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('saveTarikhBtn');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Menyimpan Tarikh...';
    btn.disabled = true;

    const payload = {
        action: 'save_tarikh_permohonan',
        tahun: document.getElementById('tarikh_tahun').value,
        tarikh_mula: document.getElementById('tarikh_mula').value,
        masa_mula: document.getElementById('masa_mula').value,
        tarikh_tutup: document.getElementById('tarikh_tutup').value,
        masa_tutup: document.getElementById('masa_tutup').value,
        status: document.getElementById('tarikh_status').value,
        catatan: document.getElementById('tarikh_catatan').value
    };

    try {
        const res = await fetch('../api/superadmin/settings.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message, 'success');
        } else {
            showNotification(data.message || 'Ralat menyimpan tarikh.', 'error');
        }
    } catch (err) {
        showNotification('Ralat sambungan pelayan.', 'error');
    } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
});

// Simpan fail .env
async function saveRawEnv() {
    const btn = document.getElementById('saveEnvBtn');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Menyimpan .env...';
    btn.disabled = true;

    const raw = document.getElementById('rawEnvEditor').value;
    const payload = {
        action: 'save_raw_env',
        raw_env: raw
    };

    try {
        const res = await fetch('../api/superadmin/settings.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message, 'success');
        } else {
            showNotification(data.message || 'Gagal menyimpan .env', 'error');
        }
    } catch (err) {
        showNotification('Ralat rangkaian pelayan.', 'error');
    } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
}

// Jalankan semasa halaman dimuat
document.addEventListener('DOMContentLoaded', loadSettings);
</script>
