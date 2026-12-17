<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * MENÜ-EINTRAG
 * ================================================================== */

function riict_backend_users_menu() {
    add_submenu_page(
        'edit.php?post_type=riict_document',
        __( 'Manage users', 'riict-intranet' ),
        __( 'User', 'riict-intranet' ),
        'manage_options',
        'riict-benutzer',
        'riict_backend_users_render_page'
    );
}
add_action( 'admin_menu', 'riict_backend_users_menu' );

/* ==================================================================
 * AKTIONEN VERARBEITEN
 * ================================================================== */

function riict_backend_users_process() {
    if ( riict_query_key( 'page' ) !== 'riict-benutzer' ) {
        return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! isset( $_POST['riict_backend_action'] ) ) {
        return;
    }

    check_admin_referer( 'riict_backend_users', 'riict_backend_nonce' );

    $action = sanitize_key( $_POST['riict_backend_action'] );
    $msg    = '';

    // ------------------------------------------
    // BENUTZER ERSTELLEN
    // ------------------------------------------
    if ( $action === 'create_user' ) {
        $username = sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) );
        $email    = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
        $password = isset( $_POST['user_pass'] ) ? $_POST['user_pass'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- passwords are stored unchanged, as WordPress core does.
        $first    = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last     = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $role     = riict_validate_main_role( sanitize_key( $_POST['user_role'] ?? 'subscriber' ) );
        $abts     = isset( $_POST['user_abteilungen'] ) ? array_map( 'sanitize_key', (array) $_POST['user_abteilungen'] ) : array();

        if ( empty( $username ) || empty( $email ) || empty( $password ) ) {
            $msg = 'user_empty';
        } elseif ( username_exists( $username ) ) {
            $msg = 'user_exists';
        } elseif ( email_exists( $email ) ) {
            $msg = 'email_exists';
        } elseif ( strlen( $password ) < 6 ) {
            $msg = 'pw_short';
        } else {
            $user_id = wp_create_user( $username, $password, $email );
            if ( is_wp_error( $user_id ) ) {
                $msg = 'user_error';
            } else {
                wp_update_user( array(
                    'ID'         => $user_id,
                    'first_name' => $first,
                    'last_name'  => $last,
                    'role'       => $role,
                ));
                $user = get_userdata( $user_id );
                foreach ( riict_get_abteilungen() as $abt_key => $abt_name ) {
                    if ( in_array( $abt_key, $abts, true ) ) {
                        $user->add_role( riict_abt_role( $abt_key ) );
                    }
                }
                $msg = 'user_created';
            }
        }
    }

    // ------------------------------------------
    // BENUTZER AKTUALISIEREN
    // ------------------------------------------
    elseif ( $action === 'update_user' ) {
        $user_id  = absint( $_POST['edit_user_id'] ?? 0 );
        $first    = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last     = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $email    = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
        $role     = riict_validate_main_role( sanitize_key( $_POST['user_role'] ?? 'subscriber' ) );
        $abts     = isset( $_POST['user_abteilungen'] ) ? array_map( 'sanitize_key', (array) $_POST['user_abteilungen'] ) : array();
        $new_pass = isset( $_POST['new_password'] ) ? $_POST['new_password'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- passwords are stored unchanged, as WordPress core does.

        if ( ! $user_id || ! get_userdata( $user_id ) ) {
            $msg = 'user_not_found';
        } else {
            $update = array(
                'ID'         => $user_id,
                'first_name' => $first,
                'last_name'  => $last,
                'email'      => $email,
                'role'       => $role,
            );
            if ( ! empty( $new_pass ) ) {
                $update['user_pass'] = $new_pass;
            }
            $result = wp_update_user( $update );
            if ( is_wp_error( $result ) ) {
                $msg = 'user_update_error';
            } else {
                $user = get_userdata( $user_id );
                foreach ( riict_get_abteilungen() as $abt_key => $abt_name ) {
                    if ( in_array( $abt_key, $abts, true ) ) {
                        $user->add_role( riict_abt_role( $abt_key ) );
                    } else {
                        $user->remove_role( riict_abt_role( $abt_key ) );
                    }
                }
                $msg = 'user_updated';
            }
        }
    }

    // ------------------------------------------
    // BENUTZER LÖSCHEN
    // ------------------------------------------
    elseif ( $action === 'delete_user' ) {
        $user_id = absint( $_POST['delete_user_id'] ?? 0 );
        if ( ! $user_id ) {
            $msg = 'user_not_found';
        } elseif ( $user_id === get_current_user_id() ) {
            $msg = 'self_delete';
        } else {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            // Inhalte dem loeschenden Administrator zuweisen, damit
            // Dokumente und Beitraege nicht mit verschwinden
            wp_delete_user( $user_id, get_current_user_id() );
            $msg = 'user_deleted';
        }
    }

    // ------------------------------------------
    // ROLLE LÖSCHEN (nur Abteilungs-Rollen)
    // ------------------------------------------
    elseif ( $action === 'delete_role' ) {
        $role_slug = sanitize_key( $_POST['role_slug'] ?? '' );
        if ( strpos( $role_slug, 'riict_abt_' ) === 0 ) {
            $users_with_role = get_users( array( 'role' => $role_slug ) );
            if ( ! empty( $users_with_role ) ) {
                $msg = 'role_in_use';
            } else {
                remove_role( $role_slug );
                // Auch aus den Einstellungen entfernen
                $abt_key = str_replace( 'riict_abt_', '', $role_slug );
                $abteilungen = riict_get_abteilungen();
                if ( isset( $abteilungen[ $abt_key ] ) ) {
                    unset( $abteilungen[ $abt_key ] );
                    update_option( 'riict_abteilungen', $abteilungen );

                    // Abteilungsseite in den Papierkorb, Ordner archivieren
                    do_action( 'riict_abteilung_deleted', $abt_key );
                }
                $msg = 'role_deleted';
            }
        } else {
            $msg = 'role_protected';
        }
    }

    if ( $msg ) {
        $redirect = admin_url( 'edit.php?post_type=riict_document&page=riict-benutzer&msg=' . $msg );
        $redirect = remove_query_arg( 'edit_user', $redirect );
        wp_safe_redirect( $redirect );
        exit;
    }
}
add_action( 'admin_init', 'riict_backend_users_process' );


/* ==================================================================
 * RENDER: HAUPTSEITE
 * ================================================================== */

function riict_backend_users_render_page() {
    $abteilungen = riict_get_abteilungen();
    $edit_id     = riict_has_query( 'edit_user' ) ? riict_query_int( 'edit_user' ) : 0;

    // Meldungen
    $messages = array(
        'user_created'     => array( 'success', __( 'User has been created.', 'riict-intranet' ) ),
        'user_updated'     => array( 'success', __( 'User has been updated.', 'riict-intranet' ) ),
        'user_deleted'     => array( 'success', __( 'User has been deleted.', 'riict-intranet' ) ),
        'role_deleted'     => array( 'success', __( 'Role has been deleted.', 'riict-intranet' ) ),
        'user_empty'       => array( 'error', __( 'Please enter username, e-mail and password.', 'riict-intranet' ) ),
        'user_exists'      => array( 'error', __( 'This username already exists.', 'riict-intranet' ) ),
        'email_exists'     => array( 'error', __( 'This e-mail address is already in use.', 'riict-intranet' ) ),
        'pw_short'         => array( 'error', __( 'The password must have at least 6 characters.', 'riict-intranet' ) ),
        'user_error'       => array( 'error', __( 'Error while creating the user.', 'riict-intranet' ) ),
        'user_not_found'   => array( 'error', __( 'User not found.', 'riict-intranet' ) ),
        'user_update_error'=> array( 'error', __( 'Error while updating.', 'riict-intranet' ) ),
        'self_delete'      => array( 'error', __( 'You cannot delete your own account.', 'riict-intranet' ) ),
        'role_in_use'      => array( 'error', __( 'This role is still assigned to users. Remove the assignment first.', 'riict-intranet' ) ),
        'role_protected'   => array( 'error', __( 'This role cannot be deleted. Only department roles can be deleted here.', 'riict-intranet' ) ),
    );

    if ( riict_has_query( 'msg' ) && isset( $messages[ riict_query_key( 'msg' ) ] ) ) {
        $m = $messages[ riict_query_key( 'msg' ) ];
        echo '<div class="notice notice-' . esc_attr( $m[0] ) . ' is-dismissible"><p>' . esc_html( $m[1] ) . '</p></div>';
    }

    // Benutzer bearbeiten?
    if ( $edit_id && ( $edit_user = get_userdata( $edit_id ) ) ) {
        riict_backend_render_edit_form( $edit_user, $abteilungen );
        return;
    }

    // Hauptansicht
    $users = get_users( array( 'orderby' => 'registered', 'order' => 'DESC' ) );
    $role_labels = array(
        'administrator' => __( 'Administrator', 'riict-intranet' ),
        'editor'        => __( 'Editor', 'riict-intranet' ),
        'author'        => __( 'Author', 'riict-intranet' ),
        'contributor'   => __( 'Contributor', 'riict-intranet' ),
        'subscriber'    => __( 'Subscriber', 'riict-intranet' ),
    );
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Manage users', 'riict-intranet' ); ?> <span class="riict-bu-count">(<?php echo count( $users ); ?>)</span></h1>

        <!-- ============================================
             NEUER BENUTZER
             ============================================ -->
        <div class="riict-bu-card" style="margin-top:20px;">
            <h2><?php esc_html_e( '➕ Create new user', 'riict-intranet' ); ?></h2>
            <form method="post">
                <input type="hidden" name="riict_backend_action" value="create_user">
                <?php wp_nonce_field( 'riict_backend_users', 'riict_backend_nonce' ); ?>

                <table class="form-table">
                    <tr>
                        <th><label for="bu_login"><?php esc_html_e( 'Username *', 'riict-intranet' ); ?></label></th>
                        <td><input type="text" name="user_login" id="bu_login" class="regular-text" required></td>
                    </tr>
                    <tr>
                        <th><label for="bu_email"><?php esc_html_e( 'E-mail *', 'riict-intranet' ); ?></label></th>
                        <td><input type="email" name="user_email" id="bu_email" class="regular-text" required></td>
                    </tr>
                    <tr>
                        <th><label for="bu_pass"><?php echo wp_kses_post( __( 'Password * <small>(min. 6 characters)</small>', 'riict-intranet' ) ); ?></label></th>
                        <td><input type="password" name="user_pass" id="bu_pass" class="regular-text" required minlength="6"></td>
                    </tr>
                    <tr>
                        <th><label for="bu_first"><?php esc_html_e( 'First name', 'riict-intranet' ); ?></label></th>
                        <td><input type="text" name="first_name" id="bu_first" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="bu_last"><?php esc_html_e( 'Last name', 'riict-intranet' ); ?></label></th>
                        <td><input type="text" name="last_name" id="bu_last" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="bu_role"><?php esc_html_e( 'Role', 'riict-intranet' ); ?></label></th>
                        <td>
                            <select name="user_role" id="bu_role">
                                <?php foreach ( $role_labels as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <?php if ( ! empty( $abteilungen ) ) : ?>
                    <tr>
                        <th><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></th>
                        <td>
                            <?php foreach ( $abteilungen as $key => $name ) : ?>
                                <label style="display:block; margin-bottom:4px;">
                                    <input type="checkbox" name="user_abteilungen[]" value="<?php echo esc_attr( $key ); ?>">
                                    <?php echo esc_html( $name ); ?>
                                </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>

                <?php submit_button( __( 'Create user', 'riict-intranet' ) ); ?>
            </form>
        </div>

        <!-- ============================================
             BENUTZER-LISTE
             ============================================ -->
        <h2 style="margin-top:30px;"><?php esc_html_e( 'All users', 'riict-intranet' ); ?></h2>

        <?php if ( empty( $users ) ) : ?>
            <p><?php esc_html_e( 'No users found.', 'riict-intranet' ); ?></p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:50px;"></th>
                        <th><?php esc_html_e( 'Name', 'riict-intranet' ); ?></th>
                        <th><?php esc_html_e( 'Username', 'riict-intranet' ); ?></th>
                        <th>E-Mail</th>
                        <th><?php esc_html_e( 'Role', 'riict-intranet' ); ?></th>
                        <th><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></th>
                        <th style="width:160px;"><?php esc_html_e( 'Actions', 'riict-intranet' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $users as $u ) :
                        $main_role = riict_get_main_role( $u );
                        $user_abts = riict_get_user_abts( $u );
                        $role_label = $role_labels[ $main_role ] ?? $main_role;
                        $is_self = ( $u->ID === get_current_user_id() );
                    ?>
                        <tr>
                            <td><?php echo get_avatar( $u->ID, 36 ); ?></td>
                            <td>
                                <strong><?php echo esc_html( $u->display_name ); ?></strong>
                                <?php if ( $is_self ) : ?><span class="riict-bu-badge-self"><?php esc_html_e( 'You', 'riict-intranet' ); ?></span><?php endif; ?>
                            </td>
                            <td><code><?php echo esc_html( $u->user_login ); ?></code></td>
                            <td><?php echo esc_html( $u->user_email ); ?></td>
                            <td><span class="riict-bu-badge-role"><?php echo esc_html( $role_label ); ?></span></td>
                            <td>
                                <?php foreach ( $user_abts as $abt_name ) : ?>
                                    <span class="riict-bu-badge-abt"><?php echo esc_html( $abt_name ); ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td>
                                <a href="<?php echo esc_url( add_query_arg( 'edit_user', $u->ID ) ); ?>" class="button button-small"><?php esc_html_e( '✏️ Edit', 'riict-intranet' ); ?></a>
                                <?php if ( ! $is_self ) : ?>
                                <form method="post" style="display:inline;" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( sprintf( /* translators: %s: user's display name */ __( 'Really delete user “%s”?', 'riict-intranet' ), $u->display_name ) ) ); ?>);">
                                    <input type="hidden" name="riict_backend_action" value="delete_user">
                                    <input type="hidden" name="delete_user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                    <?php wp_nonce_field( 'riict_backend_users', 'riict_backend_nonce' ); ?>
                                    <button type="submit" class="button button-small button-link-delete"><?php esc_html_e( '🗑️ Delete', 'riict-intranet' ); ?></button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- ============================================
             ROLLEN VERWALTEN (nur Abteilungs-Rollen)
             ============================================ -->
        <h2 style="margin-top:40px;"><?php esc_html_e( 'Department roles', 'riict-intranet' ); ?></h2>
        <p class="description"><?php esc_html_e( 'Here you can delete department roles that are no longer needed. Standard WordPress roles cannot be deleted here.', 'riict-intranet' ); ?></p>

        <?php
        global $wp_roles;
        if ( ! $wp_roles ) $wp_roles = new WP_Roles();
        $custom_roles = array();
        foreach ( $wp_roles->roles as $slug => $role_info ) {
            if ( strpos( $slug, 'riict_abt_' ) === 0 ) {
                $custom_roles[ $slug ] = $role_info;
            }
        }
        ?>

        <?php if ( empty( $custom_roles ) ) : ?>
            <p><?php esc_html_e( 'No department roles.', 'riict-intranet' ); ?></p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="max-width:700px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Role name', 'riict-intranet' ); ?></th>
                        <th><?php esc_html_e( 'Slug', 'riict-intranet' ); ?></th>
                        <th><?php esc_html_e( 'User', 'riict-intranet' ); ?></th>
                        <th><?php esc_html_e( 'Action', 'riict-intranet' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $custom_roles as $slug => $info ) :
                        $count = count( get_users( array( 'role' => $slug ) ) );
                    ?>
                        <tr>
                            <td><strong><?php echo esc_html( $info['name'] ); ?></strong></td>
                            <td><code><?php echo esc_html( $slug ); ?></code></td>
                            <td><?php echo intval( $count ); ?></td>
                            <td>
                                <?php if ( $count > 0 ) : ?>
                                    <span class="riict-bu-badge-warn"><?php esc_html_e( 'In use', 'riict-intranet' ); ?></span>
                                <?php else : ?>
                                    <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Really delete this role?', 'riict-intranet' ) ) ); ?>);">
                                        <input type="hidden" name="riict_backend_action" value="delete_role">
                                        <input type="hidden" name="role_slug" value="<?php echo esc_attr( $slug ); ?>">
                                        <?php wp_nonce_field( 'riict_backend_users', 'riict_backend_nonce' ); ?>
                                        <button type="submit" class="button button-small"><?php esc_html_e( '🗑️ Delete role', 'riict-intranet' ); ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    </div>

    <?php
}


/* ==================================================================
 * RENDER: BEARBEITEN FORMULAR
 * ================================================================== */

function riict_backend_render_edit_form( $user, $abteilungen ) {
    $role_labels = array(
        'administrator' => __( 'Administrator', 'riict-intranet' ),
        'editor'        => __( 'Editor', 'riict-intranet' ),
        'author'        => __( 'Author', 'riict-intranet' ),
        'contributor'   => __( 'Contributor', 'riict-intranet' ),
        'subscriber'    => __( 'Subscriber', 'riict-intranet' ),
    );

    $main_role = riict_get_main_role( $user );
    $user_abts = array();
    foreach ( $abteilungen as $key => $name ) {
        if ( in_array( riict_abt_role( $key ), (array) $user->roles, true ) ) {
            $user_abts[] = $key;
        }
    }

    $back_url = admin_url( 'edit.php?post_type=riict_document&page=riict-benutzer' );
    ?>
    <div class="wrap">
        <h1>
            <a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action"><?php esc_html_e( '← Back', 'riict-intranet' ); ?></a>
            <?php esc_html_e( 'Edit user:', 'riict-intranet' ); ?> <?php echo esc_html( $user->display_name ); ?>
        </h1>

        <div class="riict-bu-card" style="margin-top:20px; max-width:800px;">
            <form method="post">
                <input type="hidden" name="riict_backend_action" value="update_user">
                <input type="hidden" name="edit_user_id" value="<?php echo esc_attr( $user->ID ); ?>">
                <?php wp_nonce_field( 'riict_backend_users', 'riict_backend_nonce' ); ?>

                <table class="form-table">
                    <tr>
                        <th><label><?php esc_html_e( 'Username', 'riict-intranet' ); ?></label></th>
                        <td>
                            <input type="text" value="<?php echo esc_attr( $user->user_login ); ?>" class="regular-text" disabled>
                            <p class="description"><?php esc_html_e( 'Cannot be changed.', 'riict-intranet' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="be_email">E-Mail</label></th>
                        <td><input type="email" name="user_email" id="be_email" class="regular-text" value="<?php echo esc_attr( $user->user_email ); ?>" required></td>
                    </tr>
                    <tr>
                        <th><label for="be_first"><?php esc_html_e( 'First name', 'riict-intranet' ); ?></label></th>
                        <td><input type="text" name="first_name" id="be_first" class="regular-text" value="<?php echo esc_attr( $user->first_name ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="be_last"><?php esc_html_e( 'Last name', 'riict-intranet' ); ?></label></th>
                        <td><input type="text" name="last_name" id="be_last" class="regular-text" value="<?php echo esc_attr( $user->last_name ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="be_role"><?php esc_html_e( 'Role', 'riict-intranet' ); ?></label></th>
                        <td>
                            <select name="user_role" id="be_role">
                                <?php foreach ( $role_labels as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $main_role, $key ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="be_pass"><?php esc_html_e( 'New password', 'riict-intranet' ); ?></label></th>
                        <td>
                            <input type="password" name="new_password" id="be_pass" class="regular-text" placeholder="<?php esc_attr_e( 'Leave empty = keep', 'riict-intranet' ); ?>" minlength="6">
                            <p class="description"><?php esc_html_e( 'At least 6 characters. Leave empty to keep the current password.', 'riict-intranet' ); ?></p>
                        </td>
                    </tr>
                    <?php if ( ! empty( $abteilungen ) ) : ?>
                    <tr>
                        <th><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></th>
                        <td>
                            <?php foreach ( $abteilungen as $key => $name ) : ?>
                                <label style="display:block; margin-bottom:6px;">
                                    <input type="checkbox" name="user_abteilungen[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $user_abts ) ); ?>>
                                    <?php echo esc_html( $name ); ?>
                                </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>

                <?php submit_button( __( 'Save changes', 'riict-intranet' ) ); ?>
            </form>
        </div>

        <!-- Benutzer-Info -->
        <div class="riict-bu-card" style="margin-top:20px; max-width:800px;">
            <h3><?php esc_html_e( 'User information', 'riict-intranet' ); ?></h3>
            <table class="widefat striped" style="max-width:400px;">
                <tr><td>ID</td><td><strong><?php echo esc_html( $user->ID ); ?></strong></td></tr>
                <tr><td><?php esc_html_e( 'Registered on', 'riict-intranet' ); ?></td><td><?php echo esc_html( $user->user_registered ); ?></td></tr>
                <tr><td><?php esc_html_e( 'Last login', 'riict-intranet' ); ?></td><td><?php echo esc_html( get_user_meta( $user->ID, 'last_login', true ) ?: __( 'Unknown', 'riict-intranet' ) ); ?></td></tr>
                <tr><td><?php esc_html_e( 'Number of posts', 'riict-intranet' ); ?></td><td><?php echo esc_html( count_user_posts( $user->ID, array( 'riict_document', 'riict_news' ) ) ); ?></td></tr>
            </table>
        </div>
    </div>

    <?php
}