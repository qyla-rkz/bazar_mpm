// assets/js/main.js

document.addEventListener('DOMContentLoaded', () => {
    const loginForm = document.getElementById('loginForm');
    
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const btn = loginForm.querySelector('button[type="submit"]');
            const originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Menyemak...';
            
            const formData = new FormData(loginForm);

            // Pastikan log keluar automatik (bila kembali ke halaman login) selesai dahulu
            if (window.__loginPageLogout) {
                try { await window.__loginPageLogout; } catch (_) { }
            }
            
            try {
                const response = await fetch("api/login.php", {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    // Reset tanda peringatan kata laluan supaya dipaparkan sekali untuk sesi log masuk baharu ini
                    sessionStorage.removeItem('pw_reminder_shown');

                    // Simpan data user ke dalam sessionStorage
                    sessionStorage.setItem('user', JSON.stringify(data.data));

                    // Redirect berdasarkan peranan
                    const role = (data.data.role || '').toLowerCase();
                    if (role === 'super admin' || role === 'superadmin') {
                        window.location.href = "superadmin/dashboard.php";
                    } else if (role === 'admin') {
                        window.location.href = "admin/dashboard.php";
                    } else {
                        // Staff ke halaman Papan Pemuka Staf
                        window.location.href = "staff/dashboard.php";
                    }
                } else {
                    alert(data.message || 'Log Masuk gagal.');
                    btn.disabled = false;
                    btn.textContent = 'Log Masuk';
                }
            } catch (error) {
                console.error(error);
                alert('Ralat sistem. Sila pastikan pangkalan data dan pelayan disambung dengan betul.');
                btn.disabled = false;
                btn.textContent = 'Log Masuk';
            }
        });
    }
});
