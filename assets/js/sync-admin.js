/**
 * RIICT Intranet – synchronisation settings (generate key).
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
function riictSyncKey() {
    var c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789', a = new Uint32Array(48), s = '';
    window.crypto.getRandomValues(a);
    for (var i = 0; i < a.length; i++) s += c[a[i] % c.length];
    document.getElementById('sync_key').value = s;
}
