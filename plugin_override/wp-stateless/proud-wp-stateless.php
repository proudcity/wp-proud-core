<?php

/**
 * WP Stateless overrides
 *
 * Moves the cache-busting hash from the filename prefix (upstream default)
 * to a suffix so the human-readable portion of the name is visible first.
 *
 * Upstream:  a8oset-report.pdf
 * ProudCity: report-a8oset.pdf
 *
 * The hook point is `stateless_skip_cache_busting` (class-utility.php:71).
 * Returning a non-null string from that filter short-circuits the upstream
 * randomizer entirely.
 *
 * @since 2026.06.23
 */

/**
 * Returns true when GFFormsModel::get_file_upload_path is on the call stack,
 * meaning we are at the authoritative GF destination-naming point
 * (forms_model.php:6185). Returns false when GFExport is also present (export
 * path should not be treated as an upload).
 *
 * Accepts an optional $frames parameter so tests can pass a synthetic backtrace
 * without needing to stub debug_backtrace() (which is a language construct that
 * Brain Monkey cannot intercept). Production callers pass no argument.
 *
 * Precedent: the WP-Stateless GF add-on uses the same technique in its own
 * skip_cache_busting() (class-gravity-forms.php:289).
 *
 * @param array|null $frames Synthetic frame list for testing; null = live backtrace.
 * @return bool
 */
function proudcity_stateless_gform_naming_upload( ?array $frames = null ) {
    if ( null === $frames ) {
        $frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
    }

    $has_upload_path = false;
    $has_gfexport    = false;

    foreach ( $frames as $frame ) {
        if ( isset( $frame['class'] ) && $frame['class'] === 'GFExport' ) {
            $has_gfexport = true;
        }
        if ( isset( $frame['class'], $frame['function'] )
            && $frame['class'] === 'GFFormsModel'
            && $frame['function'] === 'get_file_upload_path' ) {
            $has_upload_path = true;
        }
    }

    return $has_upload_path && ! $has_gfexport;
}

/**
 * Returns true when a Gravity Forms file upload is currently in progress.
 *
 * Three signals are checked so all GF integration paths are covered:
 *
 * 1. Explicit flag ($GLOBALS['proudcity_gform_upload_context']) — set by
 *    gform_get_gcloud_file() in proud-gravityforms.php around the direct
 *    Utility::randomize_filename() call. Deterministic for our direct path.
 *
 * 2. doing_filter('gform_save_field_value') fallback — covers the WP-Stateless
 *    GF add-on path when the flag above is never set.
 *
 * 3. Backtrace detector (proudcity_stateless_gform_naming_upload()) — the
 *    primary signal for production. GFFormsModel::get_file_upload_path() at
 *    forms_model.php:6185 is the single authoritative destination-naming point
 *    for BOTH integration paths. When it is on the call stack, we are at the
 *    exact moment the on-disk name is minted and must ensure uniqueness.
 *
 * @param array|null $frames Synthetic frame list forwarded to the backtrace
 *                           detector for testing; null = live backtrace.
 * @return bool
 */
function proudcity_stateless_is_gform_upload( ?array $frames = null ) {
    if ( ! empty( $GLOBALS['proudcity_gform_upload_context'] ) ) {
        return true;
    }
    if ( function_exists( 'doing_filter' ) && doing_filter( 'gform_save_field_value' ) ) {
        return true;
    }
    if ( proudcity_stateless_gform_naming_upload( $frames ) ) {
        return true;
    }
    return false;
}

/**
 * Replace the upstream prefix hash with a suffix hash on file upload.
 *
 * @param string|null $return  Value set by an earlier filter; respected if non-null.
 * @param string      $filename Filename being processed (after sanitize_file_name).
 * @return string|null Suffixed filename, or null to let the upstream handler run.
 */
function proudcity_stateless_suffix_cache_bust( $return, $filename ) {
    // If something else already decided, respect it.
    if ( $return ) {
        return $return;
    }

    $info = pathinfo( $filename );
    $name = isset( $info['filename'] ) ? $info['filename'] : '';
    $ext  = empty( $info['extension'] ) ? '' : '.' . strtolower( $info['extension'] );

    // In a GF-upload context every submission is a genuinely new file, so we
    // bypass both idempotency guards and always mint a fresh unique suffix.
    // This prevents multiple applicants uploading the same pre-named form from
    // colliding onto the same GCS object (issue #2876).
    if ( proudcity_stateless_is_gform_upload() ) {
        $rand = substr( md5( (string) time() . wp_rand() ), 0, 8 );

        if ( false !== strpos( $name, '@' ) ) {
            list( $clean, $retina ) = explode( '@', $name, 2 );
            return strtolower( $clean ) . '-' . $rand . '@' . strtolower( $retina ) . $ext;
        }

        return strtolower( $name ) . '-' . $rand . $ext;
    }

    // Idempotency: already suffixed with -[8 hex chars] before the extension.
    if ( preg_match( '/-[a-f0-9]{8}$/', $name ) ) {
        return $filename;
    }

    // Respect files uploaded before this change shipped — they carry the
    // upstream prefix format and should not be double-randomized.
    if ( preg_match( '/^[a-f0-9]{8}-/', $name ) ) {
        return $filename;
    }

    // sanitize_file_name() must be deterministic within a request: Gravity Forms
    // 3.1.2 sanitizes a temp filename twice in get_tmp_file_details(), once to
    // store it and once to HMAC it, then silently drops the upload when the two
    // differ (issue #2950). Reuse the name minted for this input earlier in the
    // request. Separate requests still get fresh hashes for #2232.
    if ( isset( $GLOBALS['proudcity_stateless_minted_names'][ $filename ] ) ) {
        return $GLOBALS['proudcity_stateless_minted_names'][ $filename ];
    }

    // Mix wp_rand() into the seed so two uploads in the same second get
    // different hashes. md5(time()) alone collides within the same second,
    // which is the latent upstream bug that caused issue #2232.
    $rand = substr( md5( (string) time() . wp_rand() ), 0, 8 );

    // Handle retina @2x-style suffixes: keep the @2x marker in the right
    // position so WordPress srcset handling continues to work correctly.
    if ( false !== strpos( $name, '@' ) ) {
        list( $clean, $retina ) = explode( '@', $name, 2 );
        $minted = strtolower( $clean ) . '-' . $rand . '@' . strtolower( $retina ) . $ext;
    } else {
        $minted = strtolower( $name ) . '-' . $rand . $ext;
    }

    $GLOBALS['proudcity_stateless_minted_names'][ $filename ] = $minted;

    return $minted;
}
add_filter( 'stateless_skip_cache_busting', 'proudcity_stateless_suffix_cache_bust', 10, 2 );

/**
 * Whether the active image editor is Imagick.
 *
 * Imagick decodes outside PHP's memory_limit, so the pixel cap below only
 * exists to protect GD. Split out so tests can drive it.
 *
 * @return bool
 */
function proudcity_upload_guard_uses_imagick() {
    if ( ! function_exists( '_wp_image_editor_choose' ) ) {
        return false;
    }
    return 'WP_Image_Editor_Imagick' === _wp_image_editor_choose();
}

/**
 * Reject images GD can't decode inside the PHP memory limit, before WordPress
 * creates an attachment row (wp-proudcity#3047).
 *
 * GD decodes the full bitmap (about 4 bytes per pixel plus working copies) and
 * wp_raise_memory_limit( 'image' ) stops at 256M, so the file size on disk is
 * irrelevant; only the pixel count matters. If it fatals mid-request the
 * editor's automatic retry lands on another pod, which has no local file, and
 * the attachment ends up with no GCS copy. Rejecting here leaves no row and no
 * retry.
 *
 * The cap is in megapixels and can be changed with the
 * `proudcity_max_upload_megapixels` filter (0 disables it).
 *
 * @param array $file Upload array from $_FILES (name, type, tmp_name, error, size).
 * @return array Same array; 'error' is set to a plain-text message when over the cap.
 */
function proudcity_reject_oversized_images( $file ) {
    if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
        return $file;
    }

    if ( proudcity_upload_guard_uses_imagick() ) {
        return $file;
    }

    $max_mp = (int) apply_filters( 'proudcity_max_upload_megapixels', 25 );
    if ( $max_mp < 1 ) {
        return $file;
    }

    // Reads only the image header. False for anything that isn't an image.
    $size = wp_getimagesize( $file['tmp_name'] );
    if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) ) {
        return $file;
    }

    $gd_types = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' );
    if ( empty( $size['mime'] ) || ! in_array( $size['mime'], $gd_types, true ) ) {
        return $file;
    }

    $width  = (int) $size[0];
    $height = (int) $size[1];
    $pixels = $width * $height;

    if ( $pixels > $max_mp * 1000000 ) {
        $file['error'] = sprintf(
            'This image is %1$d x %2$d pixels (%3$d megapixels). The largest we can process is %4$d megapixels. Resize it (for example to 5000 pixels on the long side) and upload again.',
            $width,
            $height,
            (int) round( $pixels / 1000000 ),
            $max_mp
        );
    }

    return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'proudcity_reject_oversized_images' );
add_filter( 'wp_handle_sideload_prefilter', 'proudcity_reject_oversized_images' );

/**
 * Log one line when a freshly uploaded attachment finishes with no GCS copy
 * (wp-proudcity#3047).
 *
 * WP-Stateless keeps upload errors in a private in-memory array, so a failed
 * upload (for example the wrong-pod retry, or a Google Cloud outage) is
 * otherwise invisible until a fleet sweep. Runs after Stateless' own
 * wp_update_attachment_metadata handler (priority 999). The line lands in
 * Cloud Logging next to the PHP fatals. Only attachments created in the last
 * 10 minutes are checked, and each is logged at most once per request.
 *
 * @param array $data          Attachment metadata (returned unchanged).
 * @param int   $attachment_id Attachment ID.
 * @return array
 */
function proudcity_log_attachment_without_gcs_copy( $data, $attachment_id = 0 ) {
    static $logged = array();

    $attachment_id = absint( $attachment_id );
    if ( ! $attachment_id || isset( $logged[ $attachment_id ] ) ) {
        return $data;
    }

    // No Stateless, nothing to report.
    if ( ! has_filter( 'wp_stateless_get_file' ) ) {
        return $data;
    }

    $created = strtotime( (string) get_post_field( 'post_date_gmt', $attachment_id ) . ' UTC' );
    if ( ! $created || ( time() - $created ) > 600 ) {
        return $data;
    }

    $file = get_post_meta( $attachment_id, '_wp_attached_file', true );
    if ( ! is_string( $file ) || '' === $file ) {
        return $data;
    }

    $cloud = apply_filters( 'wp_stateless_get_file', array(), $attachment_id );
    if ( is_array( $cloud ) && ! empty( $cloud['name'] ) ) {
        return $data;
    }

    $logged[ $attachment_id ] = true;
    error_log( sprintf( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        'proud-stateless: attachment %d has no GCS copy after upload (file=%s, pod=%s)',
        $attachment_id,
        preg_replace( '/[\x00-\x1F\x7F]/', '', $file ),
        (string) gethostname()
    ) );

    return $data;
}
add_filter( 'wp_update_attachment_metadata', 'proudcity_log_attachment_without_gcs_copy', 1000, 2 );
