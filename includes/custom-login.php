<?php
if ( ! defined( 'ABSPATH' ) ) exit;


/* ==================================================================
 * COOKIE-TEST
 *
 * WordPress prüft beim Login, ob der Browser Cookies annimmt. Der
 * dafür nötige TEST_COOKIE wird normalerweise von wp-login.php beim
 * Anzeigen des Formulars gesetzt. Da wp-login.php hier durch die
 * eigene Login-Seite ersetzt wird, fehlte dieses Cookie beim ersten
 * Versuch - Ergebnis: "Cookies sind gesperrt oder werden von deinem
 * Browser nicht unterstützt". Beim zweiten Versuch war das Cookie
 * dann gesetzt und der Login lief durch.
 *
 * Wir setzen das Cookie deshalb selbst, sobald die Login-Seite
 * ausgeliefert wird.
 * ================================================================== */

function riict_set_test_cookie() {
    if ( headers_sent() ) {
        return;
    }
    if ( isset( $_COOKIE[ TEST_COOKIE ] ) ) {
        return;
    }

    setcookie( TEST_COOKIE, 'WP Cookie check', 0, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), false );
    if ( SITECOOKIEPATH !== COOKIEPATH ) {
        setcookie( TEST_COOKIE, 'WP Cookie check', 0, SITECOOKIEPATH, COOKIE_DOMAIN, is_ssl(), false );
    }
    $_COOKIE[ TEST_COOKIE ] = 'WP Cookie check';
}

/**
 * Auf der Login-Seite: Cookie setzen und Caching verhindern.
 * Gecachte Login-Seiten sind die zweite häufige Ursache für
 * Cookie- und Nonce-Fehler.
 */
function riict_login_page_prepare() {
    if ( ! riict_is_login_page() ) {
        return;
    }

    riict_set_test_cookie();

    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by caching plugins.
    }
    nocache_headers();
}
add_action( 'template_redirect', 'riict_login_page_prepare', 0 );


/* ==================================================================
 * LOGIN VERARBEITEN
 *
 * Muss VOR der Ausgabe laufen. Früher wurde wp_signon() direkt im
 * Shortcode aufgerufen – zu diesem Zeitpunkt sind die HTTP-Header
 * bereits gesendet und die Weiterleitung nach erfolgreichem Login
 * schlug fehl ("headers already sent").
 * ================================================================== */

function riict_process_login() {
    if ( ! isset( $_POST['riict_login_action'], $_POST['riict_login_nonce'] ) || is_user_logged_in() ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_login_nonce'] ) ), 'riict_login' ) ) {
        $GLOBALS['riict_login_error'] = __( 'The login form has expired. Please try again.', 'riict-intranet' );
        return;
    }
    if ( 'login' !== sanitize_key( $_POST['riict_login_action'] ) ) {
        return;
    }

    $creds = array(
        'user_login'    => isset( $_POST['riict_username'] ) ? sanitize_user( wp_unslash( $_POST['riict_username'] ) ) : '',
        // Passwords are passed on unchanged, exactly like wp-login.php does.
        'user_password' => isset( $_POST['riict_password'] ) ? $_POST['riict_password'] : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password, must not be altered.
        'remember'      => ! empty( $_POST['riict_remember'] ),
    );
    $GLOBALS['riict_login_user'] = $creds['user_login'];

    if ( empty( $creds['user_login'] ) || empty( $creds['user_password'] ) ) {
        $GLOBALS['riict_login_error'] = __( 'Please enter username and password.', 'riict-intranet' );
        return;
    }

    // Cookie-Test: wurde beim Anzeigen des Formulars gesetzt
    if ( ! isset( $_COOKIE[ TEST_COOKIE ] ) ) {
        $GLOBALS['riict_login_error'] = __( 'Your browser does not accept cookies. Please allow cookies for this site.', 'riict-intranet' );
        return;
    }

    // Login-Schutz (2FA): verlangen, BEVOR Cookies gesetzt werden
    if ( function_exists( 'riict_2fa_user_enabled' ) ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- already sanitized above ($creds).
        $probe = is_email( $creds['user_login'] ) ? get_user_by( 'email', $creds['user_login'] ) : get_user_by( 'login', $creds['user_login'] );
        if ( $probe && riict_2fa_user_enabled( $probe->ID ) && ! riict_2fa_trusted_device_active( $probe->ID ) ) {
            $auth = wp_authenticate( $creds['user_login'], $creds['user_password'] );
            if ( ! is_wp_error( $auth ) ) {
                $redir2 = ! empty( $_POST['riict_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['riict_redirect'] ) ) : riict_dashboard_url();
                $GLOBALS['riict_login_2fa'] = array(
                    'user'    => (int) $auth->ID,
                    'remember' => $creds['remember'],
                    'redirect' => wp_validate_redirect( $redir2, riict_dashboard_url() ),
                );
                return; // das Code-Formular wird vom Shortcode angezeigt
            }
            // falsches Passwort: fällt unten durch die normale Fehlerbehandlung
        }
    }

    $user = wp_signon( $creds, is_ssl() );

    if ( is_wp_error( $user ) ) {
        $codes = $user->get_error_codes();
        if ( in_array( 'invalid_username', $codes, true ) || in_array( 'incorrect_password', $codes, true ) || in_array( 'invalid_email', $codes, true ) ) {
            $GLOBALS['riict_login_error'] = __( 'Wrong username or password.', 'riict-intranet' );
        } else {
            $GLOBALS['riict_login_error'] = __( 'Login failed. Please try again.', 'riict-intranet' );
        }
        return;
    }

    wp_set_current_user( $user->ID );

    $redir = ! empty( $_POST['riict_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['riict_redirect'] ) ) : riict_dashboard_url();
    $redir = wp_validate_redirect( $redir, riict_dashboard_url() );

    wp_safe_redirect( $redir );
    exit;
}
add_action( 'template_redirect', 'riict_process_login', 1 );


/* ==================================================================
 * SHORTCODE: [riict_login]
 * ================================================================== */

function riict_login_shortcode( $atts ) {
    // Bereits eingeloggt → Willkommensmeldung
    if ( is_user_logged_in() ) {
        return '<div class="riict-login-container">'
             . '<div class="riict-login-card riict-login-success">'
             . '<div class="riict-login-icon">✅</div>'
             . ( '<h2>' . esc_html__( 'Welcome,', 'riict-intranet' ) . ' ' ) . esc_html( wp_get_current_user()->display_name ) . '!</h2>'
             . ( '<p>' . esc_html__( 'You are already logged in.', 'riict-intranet' ) . '</p>' )
             . '<a href="' . esc_url( riict_dashboard_url() ) . ( '" class="riict-login-btn">' . esc_html__( 'Go to dashboard', 'riict-intranet' ) . '</a>' )
             . '<a href="' . esc_url( wp_logout_url( home_url() ) ) . ( '" class="riict-login-btn riict-login-btn-secondary">' . esc_html__( 'Log out', 'riict-intranet' ) . '</a>' )
             . '</div></div>';
    }

    // Zweiter Schritt des Login-Schutzes: Code-Abfrage
    if ( function_exists( 'riict_2fa_login_form_html' ) && ! empty( $GLOBALS['riict_login_2fa'] ) ) {
        $html_2fa = riict_2fa_login_form_html();
        if ( '' !== $html_2fa ) {
            return $html_2fa;
        }
    }

    $atts = shortcode_atts( array(
        'redirect' => '',
        'title'    => __( 'Intranet login', 'riict-intranet' ),
    ), $atts, 'riict_login' );

    // Weiterleitungs-Ziel
    $redirect = ! empty( $atts['redirect'] ) ? $atts['redirect'] : riict_dashboard_url();
    if ( riict_has_query( 'redirect_to' ) ) {
        $redirect = esc_url_raw( riict_query_text( 'redirect_to' ) );
    }

    // Meldungen
    $error   = '';
    $success = '';

    if ( riict_has_query( 'riict_login' ) ) {
        switch ( riict_query_key( 'riict_login' ) ) {
            case 'failed':
                $error = __( 'Wrong username or password.', 'riict-intranet' );
                break;
            case 'empty':
                $error = __( 'Please enter username and password.', 'riict-intranet' );
                break;
            case 'loggedout':
                $success = __( 'You have been logged out.', 'riict-intranet' );
                break;
            case 'lostpassword':
                $success = __( 'Check your e-mail for the password reset link.', 'riict-intranet' );
                break;
        }
    }

    // Fehlermeldung aus der Verarbeitung (siehe riict_process_login)
    if ( ! empty( $GLOBALS['riict_login_error'] ) ) {
        $error = $GLOBALS['riict_login_error'];
    }

    ob_start();
    ?>
    <div class="riict-login-container">
        <div class="riict-login-card">

            <div class="riict-login-header">
                <?php if ( has_custom_logo() ) : ?>
                    <div class="riict-login-logo"><?php echo wp_kses_post( get_custom_logo() ); ?></div>
                <?php else : ?>
                    <div class="riict-login-icon">🏢</div>
                <?php endif; ?>
                <h1 class="riict-login-title"><?php echo esc_html( $atts['title'] ); ?></h1>
                <p class="riict-login-subtitle"><?php esc_html_e( 'Log in to access the intranet.', 'riict-intranet' ); ?></p>
            </div>

            <?php if ( $success ) : ?>
                <div class="riict-login-message riict-login-message-success">
                    <?php echo esc_html( $success ); ?>
                </div>
            <?php endif; ?>

            <?php if ( $error ) : ?>
                <div class="riict-login-message riict-login-message-error">
                    <span class="riict-login-error-icon">⚠️</span>
                    <?php echo esc_html( $error ); ?>
                </div>
            <?php endif; ?>

            <form method="post" class="riict-login-form">
                <input type="hidden" name="riict_login_action" value="login">
                <?php wp_nonce_field( 'riict_login', 'riict_login_nonce' ); ?>
                <input type="hidden" name="riict_redirect" value="<?php echo esc_url( $redirect ); ?>">

                <div class="riict-login-field">
                    <label for="riict_username"><?php esc_html_e( 'Username', 'riict-intranet' ); ?></label>
                    <div class="riict-login-input-wrap">
                        <span class="riict-login-input-icon">👤</span>
                        <input type="text" name="riict_username" id="riict_username"
                            class="riict-login-input"
                            placeholder="<?php esc_attr_e( 'Your username', 'riict-intranet' ); ?>"
                            required
                            autocomplete="username"
                            value="<?php echo esc_attr( isset( $GLOBALS['riict_login_user'] ) ? $GLOBALS['riict_login_user'] : '' ); ?>"
                            <?php echo $error ? 'autofocus' : ''; ?>>
                    </div>
                </div>

                <div class="riict-login-field">
                    <label for="riict_password"><?php esc_html_e( 'Password', 'riict-intranet' ); ?></label>
                    <div class="riict-login-input-wrap">
                        <span class="riict-login-input-icon">🔑</span>
                        <input type="password" name="riict_password" id="riict_password"
                            class="riict-login-input"
                            placeholder="<?php esc_attr_e( 'Your password', 'riict-intranet' ); ?>"
                            required
                            autocomplete="current-password"
                            <?php echo ! $error ? 'autofocus' : ''; ?>>
                        <button type="button" class="riict-login-toggle-pw" title="<?php esc_attr_e( 'Show/hide password', 'riict-intranet' ); ?>">
                            <span class="riict-pw-eye">👁️</span>
                        </button>
                    </div>
                </div>

                <div class="riict-login-options">
                    <label class="riict-login-remember">
                        <input type="checkbox" name="riict_remember" value="1">
                        <span><?php esc_html_e( 'Remember me', 'riict-intranet' ); ?></span>
                    </label>
                </div>

                <button type="submit" class="riict-login-btn riict-login-btn-primary"><?php esc_html_e( 'Log in', 'riict-intranet' ); ?></button>
            </form>

            <div class="riict-login-footer">
                <a href="<?php echo esc_url( wp_lostpassword_url( get_permalink() ) ); ?>"><?php esc_html_e( 'Forgot your password?', 'riict-intranet' ); ?></a>
            </div>

        </div>
    </div>

    <?php riict_enqueue_script( 'riict-login' ); ?>

    <?php
    return ob_get_clean();
}
add_shortcode( 'riict_login', 'riict_login_shortcode' );


/* ==================================================================
 * SHORTCODE: [riict_lost_password]
 * ================================================================== */

function riict_lost_password_shortcode() {
    if ( is_user_logged_in() ) {
        return '<div class="riict-login-container"><div class="riict-login-card riict-login-success">'
             . '<div class="riict-login-icon">✅</div>'
             . ( '<h2>' . esc_html__( 'Already logged in', 'riict-intranet' ) . '</h2>' )
             . '<a href="' . esc_url( riict_dashboard_url() ) . ( '" class="riict-login-btn">' . esc_html__( 'Go to dashboard', 'riict-intranet' ) . '</a>' )
             . '</div></div>';
    }

    if ( riict_query_key( 'riict_login' ) === 'lostpassword' ) {
        return '<div class="riict-login-container"><div class="riict-login-card riict-login-success">'
             . '<div class="riict-login-icon">📧</div>'
             . ( '<h2>' . esc_html__( 'E-mail sent', 'riict-intranet' ) . '</h2>' )
             . ( '<p>' . esc_html__( 'Check your e-mail for the link to reset your password.', 'riict-intranet' ) . '</p>' )
             . '<a href="' . esc_url( riict_login_page_url() ) . ( '" class="riict-login-btn">' . esc_html__( 'Back to login', 'riict-intranet' ) . '</a>' )
             . '</div></div>';
    }

    ob_start();
    ?>
    <div class="riict-login-container">
        <div class="riict-login-card">
            <div class="riict-login-header">
                <div class="riict-login-icon">🔑</div>
                <h1 class="riict-login-title"><?php esc_html_e( 'Forgot your password?', 'riict-intranet' ); ?></h1>
                <p class="riict-login-subtitle"><?php esc_html_e( 'Enter your username or e-mail address.', 'riict-intranet' ); ?></p>
            </div>

            <form method="post" class="riict-login-form" action="<?php echo esc_url( wp_lostpassword_url() ); ?>">
                <div class="riict-login-field">
                    <label for="user_login"><?php esc_html_e( 'Username or e-mail', 'riict-intranet' ); ?></label>
                    <div class="riict-login-input-wrap">
                        <span class="riict-login-input-icon">👤</span>
                        <input type="text" name="user_login" id="user_login"
                            class="riict-login-input"
                            placeholder="<?php esc_attr_e( 'Username or e-mail', 'riict-intranet' ); ?>"
                            required
                            autofocus
                            size="20">
                    </div>
                </div>

                <button type="submit" class="riict-login-btn riict-login-btn-primary"><?php esc_html_e( 'Request link', 'riict-intranet' ); ?></button>
            </form>

            <div class="riict-login-footer">
                <a href="<?php echo esc_url( riict_login_page_url() ); ?>"><?php esc_html_e( '← Back to login', 'riict-intranet' ); ?></a>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'riict_lost_password', 'riict_lost_password_shortcode' );


/**
 * WP-LOGIN.PHP UMLEITEN
 * Nur wenn eine eigene Login-Seite konfiguriert ist.
 */
function riict_redirect_wp_login() {
    global $pagenow;

    // Nur wp-login.php behandeln
    if ( $pagenow !== 'wp-login.php' ) {
        return;
    }

    // POST-Requests nicht umleiten (Passwort-Reset etc.)
    if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
        return;
    }

    // Bestimmte Actions nicht umleiten
    if ( riict_has_query( 'action' ) ) {
        $allowed = array( 'logout', 'resetpass', 'rp', 'lostpassword' );
        if ( in_array( riict_query_key( 'action' ), $allowed, true ) ) {
            return;
        }
    }

    // AJAX nicht umleiten
    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
        return;
    }

    // Eigene Login-Seite ermitteln
    $settings = riict_get_settings();
    if ( empty( $settings['login_page'] ) ) {
        return; // Keine eigene Seite konfiguriert → wp-login.php normal nutzen
    }

    $custom_url = get_permalink( $settings['login_page'] );
    if ( ! $custom_url || is_wp_error( $custom_url ) ) {
        return;
    }

    // Cookie-Test bereits hier setzen, damit ein späterer POST an
    // wp-login.php (z.B. Passwort-Reset) nicht am Cookie-Test scheitert
    riict_set_test_cookie();

    // Parameter übernehmen
    $query = riict_query_all();
    unset( $query['action'] );
    if ( ! empty( $query ) ) {
        $custom_url = add_query_arg( $query, $custom_url );
    }

    wp_safe_redirect( $custom_url );
    exit;
}
add_action( 'init', 'riict_redirect_wp_login' );