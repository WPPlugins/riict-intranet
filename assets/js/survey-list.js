/**
 * RIICT Intranet – form list (copy share link).
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
function riictCopyLink(btn, url) {
    navigator.clipboard.writeText(url).then(function() {
        btn.textContent = RIICT_SURVEY_LIST_DATA[0];
        setTimeout(function() { btn.textContent = RIICT_SURVEY_LIST_DATA[1]; }, 2000);
    });
}
