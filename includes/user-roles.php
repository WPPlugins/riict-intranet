<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * ABTEILUNGEN IM BENUTZERPROFIL
 * ================================================================== */

/**
 * Nur Administratoren dürfen Abteilungen zuweisen. Vorher konnte jeder
 * Benutzer sich im eigenen Profil (wp-admin/profile.php) selbst in
 * beliebige Abteilungen eintragen und damit auf deren Ablage zugreifen.
 */
function riict_can_assign_abteilungen() {
    return current_user_can( 'promote_users' ) || current_user_can( 'manage_options' );
}

function riict_user_abteilungen_field( $user ) {
    $abteilungen = riict_get_abteilungen();
    $can_edit    = riict_can_assign_abteilungen();
    ?>
    <h3><?php esc_html_e( 'RIICT Intranet – Departments', 'riict-intranet' ); ?></h3>
    <table class="form-table">
        <tr>
            <th><label><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></label></th>
            <td>
                <?php if ( empty( $abteilungen ) ) : ?>
                    <p class="description"><?php echo wp_kses_post( __( 'No departments yet. Go to <strong>RIICT Intranet → Settings</strong>.', 'riict-intranet' ) ); ?></p>
                <?php else : ?>
                    <?php foreach ( $abteilungen as $key => $name ) : ?>
                        <label style="display:block; margin-bottom:6px;">
                            <input type="checkbox" name="riict_user_abteilungen[]" value="<?php echo esc_attr( $key ); ?>"
                                <?php checked( in_array( riict_abt_role( $key ), (array) $user->roles, true ) ); ?>
                                <?php disabled( ! $can_edit ); ?> />
                            <?php echo esc_html( $name ); ?>
                        </label>
                    <?php endforeach; ?>
                    <p class="description"><?php esc_html_e( 'Departments are assigned as additional roles. The main role is kept.', 'riict-intranet' ); ?></p>
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <?php
}
add_action( 'show_user_profile', 'riict_user_abteilungen_field' );
add_action( 'edit_user_profile', 'riict_user_abteilungen_field' );


function riict_save_user_abteilungen( $user_id ) {
    if ( ! current_user_can( 'edit_user', $user_id ) || ! riict_can_assign_abteilungen() ) {
        return;
    }
    // Nonce of the WordPress profile form (user-edit.php / profile.php).
    if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $user_id ) ) {
        return;
    }

    $abteilungen = riict_get_abteilungen();
    $user = get_userdata( $user_id );
    if ( ! $user ) {
        return;
    }

    $chosen = array();
    if ( isset( $_POST['riict_user_abteilungen'] ) && is_array( $_POST['riict_user_abteilungen'] ) ) {
        $chosen = array_map( 'sanitize_key', wp_unslash( $_POST['riict_user_abteilungen'] ) );
    }

    foreach ( $abteilungen as $key => $name ) {
        $role = riict_abt_role( $key );
        if ( in_array( $key, $chosen, true ) ) {
            $user->add_role( $role );
        } else {
            $user->remove_role( $role );
        }
    }
}
add_action( 'personal_options_update', 'riict_save_user_abteilungen' );
add_action( 'edit_user_profile_update', 'riict_save_user_abteilungen' );
// edit_user() resets the roles to the main role afterwards – apply the departments again.
add_action( 'profile_update', 'riict_save_user_abteilungen', 20 );