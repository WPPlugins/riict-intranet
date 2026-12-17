<?php
/**
 * File system helpers.
 *
 * The file store lives in wp-content/uploads/riict and is always on the
 * local disk, so the "direct" WP_Filesystem method is used for it
 * (independent of FS_METHOD, which only concerns updates of WordPress).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Local file system object.
 *
 * @return WP_Filesystem_Direct
 */
function riict_fs() {
    static $fs = null;
    if ( null === $fs ) {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        // WordPress core constants, with the same defaults that WP_Filesystem() sets up.
        if ( ! defined( 'FS_CHMOD_DIR' ) ) {
            define( 'FS_CHMOD_DIR', ( fileperms( ABSPATH ) & 0777 | 0755 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
        }
        if ( ! defined( 'FS_CHMOD_FILE' ) ) {
            define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
        }
        $fs = new WP_Filesystem_Direct( null );
    }
    return $fs;
}

/**
 * Deletes a file.
 *
 * @param string $file Absolute path.
 * @return bool True if the file is gone.
 */
function riict_fs_delete( $file ) {
    if ( ! is_file( $file ) && ! is_link( $file ) ) {
        return ! file_exists( $file );
    }
    wp_delete_file( $file );
    clearstatcache( true, $file );
    return ! file_exists( $file );
}

/**
 * Moves (renames) a file or directory.
 *
 * Files replace an existing file at the destination, like rename().
 * Directories are never merged into an existing destination.
 *
 * @param string $src Source path.
 * @param string $dst Destination path.
 * @return bool
 */
function riict_fs_move( $src, $dst ) {
    if ( ! file_exists( $src ) ) {
        return false;
    }
    if ( is_dir( $src ) ) {
        return riict_fs()->move( $src, $dst, false );
    }
    if ( is_dir( $dst ) ) {
        return false;
    }
    return riict_fs()->move( $src, $dst, true );
}

/**
 * Sets the modification time of a file (creates it if missing).
 *
 * @param string $file Path.
 * @param int    $time Unix time, 0 = now.
 * @return bool
 */
function riict_fs_touch( $file, $time = 0 ) {
    $ok = riict_fs()->touch( $file, (int) $time );
    clearstatcache( true, $file );
    return $ok;
}

/**
 * Removes an empty directory.
 *
 * @param string $dir Path.
 * @return bool
 */
function riict_fs_rmdir( $dir ) {
    if ( ! is_dir( $dir ) ) {
        return false;
    }
    return riict_fs()->rmdir( $dir, false );
}

/**
 * Changes file permissions.
 *
 * @param string $file Path.
 * @param int    $mode Mode, e.g. 0644.
 * @return bool
 */
function riict_fs_chmod( $file, $mode ) {
    if ( ! file_exists( $file ) ) {
        return false;
    }
    return riict_fs()->chmod( $file, $mode, false );
}

/**
 * Writes a file.
 *
 * @param string $file    Path.
 * @param string $content Content.
 * @return bool
 */
function riict_fs_put( $file, $content ) {
    return riict_fs()->put_contents( $file, $content, 0644 );
}

/**
 * Simple cross-process lock based on an atomic mkdir().
 *
 * @param string $dir     Lock directory.
 * @param int    $wait    Seconds to wait for the lock.
 * @param int    $stale   Seconds after which a lock is considered abandoned.
 * @return bool True if the lock was acquired.
 */
function riict_fs_lock( $dir, $wait = 170, $stale = 300 ) {
    $fs    = riict_fs();
    $start = time();
    while ( ! $fs->mkdir( $dir ) ) {
        clearstatcache( true, $dir );
        if ( is_dir( $dir ) && filemtime( $dir ) < time() - $stale ) {
            riict_fs_rmdir( $dir );
            continue;
        }
        if ( time() - $start >= $wait ) {
            return false;
        }
        sleep( 1 );
    }
    return true;
}

/**
 * Releases a lock acquired with riict_fs_lock().
 *
 * @param string $dir Lock directory.
 */
function riict_fs_unlock( $dir ) {
    riict_fs_rmdir( $dir );
}

/**
 * Sends a file to the browser in chunks of 1 MB.
 *
 * The file store can contain files of several gigabytes. WP_Filesystem
 * would read them completely into memory, so the file is streamed.
 *
 * @param string $file Absolute path, access has been checked by the caller.
 */
function riict_fs_stream( $file ) {
    // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming of large files, see above.
    readfile( $file );
    // phpcs:enable
}

/**
 * Stores an uploaded file at an exact path of the file store.
 *
 * Uses wp_handle_upload() with the upload directory pointed to the
 * target folder for the duration of the call.
 *
 * @param array  $file Entry of $_FILES (name, type, tmp_name, error, size).
 * @param string $dest Absolute destination path (must not exist).
 * @return bool
 */
function riict_store_uploaded_file( $file, $dest ) {
    if ( ! function_exists( 'wp_handle_upload' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $dir  = dirname( $dest );
    $name = basename( $dest );

    $dir_filter = function ( $uploads ) use ( $dir ) {
        $uploads['path']   = $dir;
        $uploads['subdir'] = '';
        $uploads['error']  = false;
        return $uploads;
    };
    $name_cb = function () use ( $name ) {
        return $name;
    };

    add_filter( 'upload_dir', $dir_filter, PHP_INT_MAX );
    $result = wp_handle_upload(
        $file,
        array(
            'action'                   => 'riict_upload',
            'test_form'                => false,
            'test_size'                => false,
            'test_type'                => false,
            'unique_filename_callback' => $name_cb,
        )
    );
    remove_filter( 'upload_dir', $dir_filter, PHP_INT_MAX );

    if ( empty( $result['file'] ) || ! empty( $result['error'] ) ) {
        return false;
    }
    if ( wp_normalize_path( $result['file'] ) !== wp_normalize_path( $dest ) ) {
        // Another plugin changed the name: move the file to where it belongs.
        return riict_fs_move( $result['file'], $dest );
    }
    riict_fs_chmod( $dest, 0644 );
    return true;
}

/**
 * Checks whether a real path is the base directory itself or below it.
 *
 * A plain string prefix is not enough: "/uploads-old" would pass a prefix
 * check against "/uploads". The separator makes the containment explicit.
 *
 * @param string $path Real path to check.
 * @param string $base Real base directory.
 * @return bool
 */
function riict_path_is_within( $path, $base ) {
    $path = (string) $path;
    $base = rtrim( (string) $base, '/\\' );
    if ( '' === $base || '' === $path ) {
        return false;
    }
    return $path === $base || 0 === strpos( $path, $base . DIRECTORY_SEPARATOR );
}
