<?php

/**
 * TODO(#3046): remove this file, its require_once in wp-proud-core.php, its
 * require in tests/bootstrap.php and tests/WpMediaFolderRemoteVideoTest.php once
 * JoomUnited ships a fix for WpmfHelper::doCreateVideo() (ticket 19251). Check
 * each WP Media Folder update for it (see core-plugin-update.md).
 */

/**
 * Directory, relative to the uploads basedir, where WP Media Folder stores
 * remote-video thumbnails.
 */
const PROUDCITY_WPMF_REMOTE_VIDEO_DIR = 'wpmf_remote_video';

/**
 * Move a remote-video thumbnail to the filename WordPress recorded for it.
 *
 * WpmfHelper::doCreateVideo() (class/class-helper.php) writes the thumbnail
 * with file_put_contents() under the raw name, then runs sanitize_file_name()
 * on it and records the sanitized name with wp_insert_attachment(). With
 * WP-Stateless cache busting on, sanitize_file_name() appends "-<8 hex>", so
 * the recorded file does not exist. Stateless then has nothing to upload and
 * saves an empty object name. An empty title has the same effect through
 * "unnamed-file".
 *
 * add_attachment fires after core has stored _wp_attached_file and before WPMF
 * calls wp_generate_attachment_metadata(), so the file is in place before
 * Stateless looks for it. Nothing is fetched; an existing file in the same
 * directory is renamed.
 *
 * @param int $attachment_id New attachment ID.
 */
function proudcity_wpmf_fix_remote_video_filename( $attachment_id ) {
    $relative = get_post_meta( $attachment_id, '_wp_attached_file', true );
    if ( ! is_string( $relative ) || 0 !== strpos( $relative, PROUDCITY_WPMF_REMOTE_VIDEO_DIR . '/' ) ) {
        return;
    }

    // Unfiltered, so Stateless's get_attached_file filter cannot swap in a URL.
    $recorded = get_attached_file( $attachment_id, true );
    if ( ! is_string( $recorded ) || '' === $recorded || file_exists( $recorded ) || is_link( $recorded ) ) {
        return;
    }

    $uploads = wp_upload_dir();
    $dir     = wp_normalize_path( $uploads['basedir'] ) . '/' . PROUDCITY_WPMF_REMOTE_VIDEO_DIR;
    $target  = wp_normalize_path( $recorded );

    // The recorded file must sit directly in the remote-video directory.
    if ( false !== strpos( $target, '..' ) || dirname( $target ) !== $dir ) {
        return;
    }

    $info = pathinfo( $target );
    $name = $info['filename'];
    $ext  = isset( $info['extension'] ) ? '.' . $info['extension'] : '';

    // Same patterns as proudcity_stateless_suffix_cache_bust().
    $candidates = array();
    if ( preg_match( '/-[a-f0-9]{8}$/', $name ) ) {
        $candidates[] = preg_replace( '/-[a-f0-9]{8}$/', '', $name ) . $ext;
    }
    if ( preg_match( '/^[a-f0-9]{8}-/', $name ) ) {
        $candidates[] = preg_replace( '/^[a-f0-9]{8}-/', '', $name ) . $ext;
    }
    // Empty title: sanitize_title( '' ) gives ".jpg" and sanitize_file_name()
    // turns that into "unnamed-file.jpg".
    if ( 'unnamed-file' === preg_replace( '/-[a-f0-9]{8}$/', '', $name ) ) {
        $candidates[] = $ext;
    }
    // Non-ASCII titles: sanitize_title() percent-encodes them ("%ea%b0") and
    // sanitize_file_name() then strips the "%" signs, so the raw file on disk
    // keeps them while the recorded name does not.
    if ( $candidates && is_dir( $dir ) ) {
        foreach ( (array) @scandir( $dir ) as $entry ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ( false !== strpos( $entry, '%' ) && in_array( str_replace( '%', '', $entry ), $candidates, true ) ) {
                $candidates[] = $entry;
            }
        }
    }

    foreach ( $candidates as $candidate ) {
        $source = $dir . '/' . $candidate;
        if ( '' === $candidate || false !== strpos( $candidate, '/' ) ) {
            continue;
        }
        if ( $source === $target || is_link( $source ) || ! is_file( $source ) ) {
            continue;
        }
        // A symlinked directory must not let the file escape it.
        if ( wp_normalize_path( dirname( realpath( $source ) ) ) !== wp_normalize_path( realpath( $dir ) ) ) {
            continue;
        }
        // Never take a file another attachment already records: copy it then,
        // so both have their file. (An older attachment can record the raw name
        // after its local copy was lost to a pod restart; WPMF then rewrites it.)
        $owners = get_posts(
            array(
                'post_type'      => 'attachment',
                'post_status'    => 'any',
                'fields'         => 'ids',
                'posts_per_page' => 1,
                'no_found_rows'  => true,
                'exclude'        => array( (int) $attachment_id ),
                'meta_key'       => '_wp_attached_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => PROUDCITY_WPMF_REMOTE_VIDEO_DIR . '/' . $candidate, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            )
        );
        // @ keeps the warning (which holds absolute paths) out of WPMF's AJAX JSON.
        $moved = empty( $owners )
            ? @rename( $source, $target ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            : @copy( $source, $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        if ( ! $moved ) {
            error_log( sprintf( 'proudcity #3046: could not move remote-video thumbnail for attachment %d', $attachment_id ) );
        }
        return;
    }
}
add_action( 'add_attachment', 'proudcity_wpmf_fix_remote_video_filename' );
