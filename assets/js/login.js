/**
 * RIICT Intranet – login page (show/hide password).
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
document.addEventListener('DOMContentLoaded', function() {
    var toggleBtn = document.querySelector('.riict-login-toggle-pw');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            var pw = document.getElementById('riict_password');
            var eye = this.querySelector('.riict-pw-eye');
            if (pw.type === 'password') {
                pw.type = 'text';
                eye.textContent = '🙈';
            } else {
                pw.type = 'password';
                eye.textContent = '👁️';
            }
        });
    }
});
