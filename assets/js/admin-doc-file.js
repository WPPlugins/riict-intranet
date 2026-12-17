/**
 * RIICT Intranet – media library button of the document meta box.
 *
 * Enqueued by riict_enqueue_script(); texts and settings come from PHP
 * (wp_add_inline_script, see includes/assets.php).
 */
jQuery(document).ready(function($) {
    $('#upload_riict_doc_button').on('click', function(e) {
        e.preventDefault();
        var uploader = wp.media({
            title: RIICT_DOCFILE_DATA[0],
            button: { text: RIICT_DOCFILE_DATA[1] },
            multiple: false
        }).on('select', function() {
            var attachment = uploader.state().get('selection').first().toJSON();
            $('#riict_doc_file_url').val(attachment.url);
        }).open();
    });
});
