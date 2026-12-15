<?php

namespace FlexifyBlocks\Core;

use FlexifyBlocks\Traits\Singleton;

class BlockStyleManager {

    use Singleton;

    /** Maximum CSS per document (1.5 MiB). */
    private const MAX_CSS_BYTES = 1572864;
    private const CSS_SIZE_ERROR = 'CSS content cannot exceed 1.5 MiB.';
    /** Maximum documents accepted by one batch request. */
    private const MAX_BATCH_DOCUMENTS = 25;
    /** Maximum combined CSS accepted by one batch request (4 MiB). */
    private const MAX_BATCH_BYTES = 4194304;
    private const STYLES_VISIBILITY_CLEANUP = 'flbl_styles_visibility_cleanup';
    private const EMBEDDED_POST_TYPES = [ 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation' ];
    private static $last_save_error = null;
    private const REFERENCED_POST_TYPES = [
        'core/block'      => 'wp_block',
        'core/navigation' => 'wp_navigation',
    ];

    protected function __construct(...$args) {
        add_filter( 'wp_insert_post_data', [ BlockCssAccess::class, 'protect_custom_css' ], 10, 2 );
        add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_compiled_styles' ] );
        add_action( 'admin_init', [ self::class, 'clean_legacy_protected_stylesheets' ] );
        add_filter( 'wp_headers', [ self::class, 'prevent_caching_password_views' ] );
        add_action( 'post_updated', [ self::class, 'delete_renamed_post_css_file' ], 10, 3 );
        add_action( 'before_delete_post', [ self::class, 'delete_post_css_file' ] );
    }

    /**
     * Validate, persist, and compile CSS submitted by the editor.
     *
     * @param \WP_REST_Request $request REST request.
     * @return \WP_REST_Response|\WP_Error
     */
    public static function compile_post_styles_with_cleanup( $request ) {
        $raw_post_id = $request->get_param( 'post_id' );
        if ( ! self::is_valid_post_id( $raw_post_id ) ) {
            return new \WP_Error( 'invalid_post_id', 'Post ID must be a positive integer.', [ 'status' => 400 ] );
        }

        $post_id = absint( $raw_post_id );
        $post    = get_post( $post_id );
        if ( ! $post ) {
            return new \WP_Error( 'post_not_found', 'The requested post does not exist.', [ 'status' => 404 ] );
        }

        if ( 'trash' === $post->post_status || 'revision' === $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return new \WP_Error( 'invalid_post', 'Styles cannot be saved for this post.', [ 'status' => 400 ] );
        }

        if ( ! is_user_logged_in() || ! self::current_user_can_edit_styles( $post_id ) ) {
            return new \WP_Error( 'rest_forbidden', 'You do not have permission to edit styles for this post.', [ 'status' => 403 ] );
        }

        $css = $request->get_param( 'allCss' );
        if ( ! is_string( $css ) ) {
            return new \WP_Error( 'invalid_css', 'CSS content must be a string.', [ 'status' => 400 ] );
        }

        if ( strlen( $css ) > self::MAX_CSS_BYTES ) {
            return new \WP_Error( 'css_too_large', self::CSS_SIZE_ERROR, [ 'status' => 413 ] );
        }

        if ( ! self::compile_post_styles( $post_id, $css ) ) {
            return self::$last_save_error;
        }

        return new \WP_REST_Response(
            [
                'success' => true,
                'message' => 'Block styles saved successfully.',
            ],
            200
        );
    }

    /**
     * Save CSS for several editor entities in one request.
     *
     * The Site Editor saves a template, template parts and patterns together, so
     * the editor sends one document per saved entity. Each document identifies
     * its entity by type and ID: a numeric post ID for posts, pages and synced
     * patterns, or a "theme//slug" ID for templates and template parts.
     *
     * @param \WP_REST_Request $request REST request with a `documents` array.
     * @return \WP_REST_Response|\WP_Error
     */
    public static function compile_documents_batch( $request ) {
        $documents = $request->get_param( 'documents' );
        if ( ! is_array( $documents ) || empty( $documents ) ) {
            return new \WP_Error( 'invalid_documents', 'Provide at least one document.', [ 'status' => 400 ] );
        }

        if ( count( $documents ) > self::MAX_BATCH_DOCUMENTS ) {
            return new \WP_Error( 'too_many_documents', 'Too many documents in one request.', [ 'status' => 400 ] );
        }

        $total_bytes = 0;
        foreach ( $documents as $document ) {
            if ( is_array( $document ) && isset( $document['css'] ) && is_string( $document['css'] ) ) {
                $total_bytes += strlen( $document['css'] );
            }
        }
        if ( $total_bytes > self::MAX_BATCH_BYTES ) {
            return new \WP_Error( 'css_too_large', 'CSS content is too large.', [ 'status' => 413 ] );
        }

        $results = [];
        $all_ok  = true;
        foreach ( $documents as $document ) {
            $result = self::compile_single_document( is_array( $document ) ? $document : [] );
            if ( empty( $result['success'] ) ) {
                $all_ok = false;
            }
            $results[] = $result;
        }

        return new \WP_REST_Response( [ 'success' => $all_ok, 'results' => $results ], 200 );
    }

    /** Validate and save one document of a batch request. */
    private static function compile_single_document( array $document ) {
        $entity_type = isset( $document['entity_type'] ) && is_string( $document['entity_type'] )
            ? sanitize_key( $document['entity_type'] )
            : '';
        $entity_id   = isset( $document['entity_id'] ) && is_scalar( $document['entity_id'] )
            ? sanitize_text_field( (string) $document['entity_id'] )
            : '';

        $result = [
            'entity_type' => $entity_type,
            'entity_id'   => $entity_id,
            'success'     => false,
            'code'        => '',
            'message'     => '',
        ];

        if ( ! isset( $document['css'] ) || ! is_string( $document['css'] ) ) {
            $result['code']    = 'invalid_css';
            $result['message'] = 'CSS content must be a string.';
            return $result;
        }

        if ( strlen( $document['css'] ) > self::MAX_CSS_BYTES ) {
            $result['code']    = 'css_too_large';
            $result['message'] = self::CSS_SIZE_ERROR;
            return $result;
        }

        $post_id = self::resolve_entity_post_id( $entity_type, $entity_id );
        if ( ! $post_id ) {
            // A theme-file template/part that was never saved has no database post yet.
            $result['code']    = 'entity_not_saved';
            $result['message'] = 'The entity has no saved post to attach styles to.';
            return $result;
        }

        $post = get_post( $post_id );
        if ( ! $post || 'trash' === $post->post_status || 'revision' === $post->post_type || wp_is_post_autosave( $post_id ) ) {
            $result['code']    = 'invalid_post';
            $result['message'] = 'Styles cannot be saved for this post.';
            return $result;
        }

        if ( $post->post_type !== $entity_type ) {
            $result['code']    = 'entity_mismatch';
            $result['message'] = 'The entity type does not match the saved post.';
            return $result;
        }

        if ( ! is_user_logged_in() || ! self::current_user_can_edit_styles( $post_id ) ) {
            $result['code']    = 'rest_forbidden';
            $result['message'] = 'You do not have permission to edit styles for this post.';
            return $result;
        }

        if ( ! self::compile_post_styles( $post_id, $document['css'] ) ) {
            $result['code']    = self::$last_save_error->get_error_code();
            $result['message'] = self::$last_save_error->get_error_data()['reason'];
            return $result;
        }

        $result['success'] = true;
        $result['post_id'] = $post_id;
        return $result;
    }

    /**
     * Resolve an editor entity to its database post ID.
     *
     * @param string $entity_type Post type (page, post, wp_template, wp_template_part, wp_block...).
     * @param string $entity_id   Numeric ID, or "theme//slug" for templates and template parts.
     * @return int Post ID, or 0 when the entity is not stored in the database.
     */
    private static function resolve_entity_post_id( $entity_type, $entity_id ) {
        if ( '' === $entity_type || '' === $entity_id ) {
            return 0;
        }

        if ( 1 === preg_match( '/^[1-9][0-9]*$/D', $entity_id ) ) {
            return absint( $entity_id );
        }

        if (
            in_array( $entity_type, [ 'wp_template', 'wp_template_part' ], true )
            && false !== strpos( $entity_id, '//' )
            && function_exists( 'get_block_template' )
        ) {
            $template = get_block_template( $entity_id, $entity_type );
            return ( $template && ! empty( $template->wp_id ) ) ? absint( $template->wp_id ) : 0;
        }

        return 0;
    }

    /**
     * Persist the compiled CSS and write its named document stylesheet.
     *
     * Unchanged metadata is left untouched. File writes are skipped when the
     * existing file already contains the requested bytes.
     *
     * @param int    $post_id Post ID.
     * @param string $all_css CSS received from the editor.
     * @return bool
     */
    public static function compile_post_styles( $post_id, $all_css ) {
        self::$last_save_error = null;
        $post_id = absint( $post_id );
        if ( ! $post_id || ! is_string( $all_css ) || strlen( $all_css ) > self::MAX_CSS_BYTES ) {
            return self::fail_style_save( 'The post ID or CSS payload was invalid.' );
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            return self::fail_style_save( 'The requested post does not exist.' );
        }

        if ( ! self::is_safe_inline_css( $all_css ) ) {
            return self::fail_style_save( 'CSS must not contain a closing style tag.', 'invalid_css' );
        }
        $compiled_css = trim( $all_css );

        $meta_exists  = metadata_exists( 'post', $post_id, '_optimized_block_styles' );
        $current_data = get_post_meta( $post_id, '_optimized_block_styles', true );
        $current_css  = is_array( $current_data ) && isset( $current_data['compiled_css'] ) && is_string( $current_data['compiled_css'] )
            ? $current_data['compiled_css']
            : null;

        // Both REST paths have already checked document permissions.
        if ( ! BlockCssAccess::can_edit()
            && ! BlockCssAccess::allows( $post, $compiled_css, (string) $current_css ) ) {
            $reason = __( 'You do not have permission to change custom CSS. The previous stylesheet was preserved.', 'flexify-blocks' );
            self::$last_save_error = new \WP_Error( 'rest_forbidden', $reason, [ 'status' => 403, 'reason' => $reason ] );
            return false;
        }

        if ( ! $meta_exists || $current_css !== $compiled_css ) {
            update_post_meta( $post_id, '_optimized_block_styles', wp_slash( [ 'compiled_css' => $compiled_css ] ) );

            // update_post_meta() returns false both for errors and unchanged
            // values, so verify the saved value instead of trusting its return.
            $saved_data = get_post_meta( $post_id, '_optimized_block_styles', true );
            if ( ! is_array( $saved_data ) || ( $saved_data['compiled_css'] ?? null ) !== $compiled_css ) {
                return self::fail_style_save( 'WordPress did not retain the compiled CSS post metadata.' );
            }
        }

        if ( '' === $compiled_css || ! self::can_publish_document_styles( $post ) ) {
            return self::delete_post_css_file( $post_id )
                || self::fail_style_save( 'Could not remove the public stylesheet from uploads.' );
        }

        return self::write_compiled_styles_to_file( $post_id, $compiled_css );
    }

    /** Write a document stylesheet only when its bytes changed. */
    private static function write_compiled_styles_to_file( $post_id, $compiled_css ) {
        $locations = self::get_styles_locations();
        $filename  = self::get_styles_filename( $post_id );
        if ( ! $locations ) {
            return self::fail_style_save( 'WordPress did not provide a usable uploads directory.' );
        }
        if ( ! $filename ) {
            return self::fail_style_save( 'Could not build a stylesheet filename for this post.' );
        }

        $file_path = trailingslashit( $locations['basedir'] ) . $filename;
        $written   = self::write_css_file( $file_path, $compiled_css );

        // A concurrent WordPress update may have changed visibility during the write.
        wp_cache_delete( $post_id, 'posts' );
        $post = get_post( $post_id );
        if ( ! $post || ! self::can_publish_document_styles( $post ) ) {
            return self::remove_stylesheet_file( $file_path )
                || self::fail_style_save( 'Could not remove the public stylesheet from uploads.' );
        }

        return $written;
    }

    /** Remove the named public stylesheet. */
    public static function delete_post_css_file( $post_id ) {
        $locations = self::get_styles_locations();
        $filename  = self::get_styles_filename( $post_id );
        return $locations && $filename && self::remove_stylesheet_file( trailingslashit( $locations['basedir'] ) . $filename );
    }

    /** Remove public styles when a document is renamed or becomes protected. */
    public static function delete_renamed_post_css_file( $post_id, $post_after, $post_before ) {
        if ( ! ( $post_after instanceof \WP_Post ) || ! ( $post_before instanceof \WP_Post ) ) {
            return;
        }

        $old_filename = self::get_styles_filename_for_post( $post_before );
        $new_filename = self::get_styles_filename_for_post( $post_after );
        $is_public    = self::can_publish_document_styles( $post_after );
        if ( $is_public && $old_filename === $new_filename ) {
            return;
        }

        $locations = self::get_styles_locations();
        if ( ! $locations ) {
            if ( ! $is_public ) {
                delete_option( self::STYLES_VISIBILITY_CLEANUP );
            }
            return;
        }

        $directory = trailingslashit( $locations['basedir'] );
        $removed = self::remove_stylesheet_file( $directory . $old_filename );
        if ( ! $is_public && $old_filename !== $new_filename ) {
            $removed = self::remove_stylesheet_file( $directory . $new_filename ) && $removed;
        }
        if ( ! $is_public && ! $removed ) {
            delete_option( self::STYLES_VISIBILITY_CLEANUP );
        }
    }

    /** Clean up files generated before document visibility was enforced. */
    public static function clean_legacy_protected_stylesheets() {
        if ( ! current_user_can( 'manage_options' ) || get_option( self::STYLES_VISIBILITY_CLEANUP ) ) {
            return;
        }

        $locations = self::get_styles_locations();
        if ( ! $locations ) {
            return;
        }

        $directory = trailingslashit( $locations['basedir'] );
        $files     = is_dir( $directory ) ? @scandir( $directory, SCANDIR_SORT_NONE ) : [];
        if ( false === $files ) {
            return;
        }

        $complete = true;
        foreach ( $files as $filename ) {
            if ( ! preg_match( '/^[a-z0-9_-]+-.+-([1-9][0-9]*)\.css\z/i', $filename, $matches ) ) {
                continue;
            }

            $post = get_post( (int) $matches[1] );
            // Keep the current public file. Old filenames could otherwise survive a later visibility change.
            if ( $post && self::can_publish_document_styles( $post ) && $filename === self::get_styles_filename_for_post( $post ) ) {
                continue;
            }
            if ( ! self::remove_stylesheet_file( $directory . $filename ) ) {
                $complete = false;
            }
        }

        if ( $complete ) {
            update_option( self::STYLES_VISIBILITY_CLEANUP, '1', false );
        }
    }

    private static function remove_stylesheet_file( $path ) {
        if ( is_file( $path ) ) {
            wp_delete_file( $path );
            clearstatcache( true, $path );
        }

        return ! is_file( $path );
    }

    /** Enqueue each named stylesheet for the documents rendered on this page. */
    public static function enqueue_compiled_styles() {
        $post_ids = [];

        if ( is_singular() ) {
            self::add_style_post_id( get_queried_object_id(), $post_ids );
        } elseif ( is_home() || is_archive() || is_search() ) {
            global $wp_query;

            if ( $wp_query instanceof \WP_Query && ! empty( $wp_query->posts ) ) {
                foreach ( $wp_query->posts as $post ) {
                    if ( $post instanceof \WP_Post ) {
                        self::add_style_post_id( $post->ID, $post_ids );
                    }
                }
            }
        }

        self::collect_current_block_template_style_ids( $post_ids );
        self::collect_referenced_post_style_ids( $post_ids );
        self::enqueue_document_stylesheets( $post_ids );
    }

    /** Add a positive, unique document ID while preserving page order. */
    private static function add_style_post_id( $post_id, &$post_ids ) {
        $post_id = absint( $post_id );
        if ( $post_id && ! in_array( $post_id, $post_ids, true ) ) {
            $post_ids[] = $post_id;
        }
    }

    /** Collect the active FSE template and its referenced document IDs. */
    private static function collect_current_block_template_style_ids( &$post_ids ) {
        if ( ! wp_is_block_theme() && ! current_theme_supports( 'block-templates' ) ) {
            return;
        }

        $template_id = $GLOBALS['_wp_current_template_id'] ?? '';
        $content     = $GLOBALS['_wp_current_template_content'] ?? '';
        $template    = null;

        if ( is_string( $template_id ) && '' !== $template_id && function_exists( 'get_block_template' ) ) {
            $template = get_block_template( $template_id, 'wp_template' );
        }

        if ( $template && ! empty( $template->wp_id ) ) {
            $template_post = get_post( (int) $template->wp_id );
            if ( ! $template_post || ! self::can_view_document_styles( $template_post ) ) {
                return;
            }
            self::add_style_post_id( $template->wp_id, $post_ids );
        }

        // Prefer the stored template; fall back to the content WordPress resolved.
        if ( $template && ! empty( $template->content ) ) {
            $content = $template->content;
        }

        if ( ! is_string( $content ) || '' === $content ) {
            return;
        }

        $visited_entities = [ 'template:' . ( is_string( $template_id ) ? $template_id : '' ) => true ];
        self::collect_document_references( parse_blocks( $content ), $post_ids, $visited_entities );
    }

    /** Resolve synced patterns, navigation entities, and template parts. */
    private static function collect_document_references( array $blocks, &$post_ids, &$visited_entities ) {
        foreach ( $blocks as $block ) {
            $block_name = $block['blockName'] ?? '';
            $attributes = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];

            if ( isset( self::REFERENCED_POST_TYPES[ $block_name ] ) && ! empty( $attributes['ref'] ) ) {
                $reference_id = absint( $attributes['ref'] );
                $reference    = get_post( $reference_id );
                if (
                    $reference
                    && self::REFERENCED_POST_TYPES[ $block_name ] === $reference->post_type
                    && self::can_publish_document_styles( $reference )
                ) {
                    self::add_style_post_id( $reference_id, $post_ids );
                }
            } elseif ( 'core/template-part' === $block_name && ! empty( $attributes['slug'] ) ) {
                $slug        = (string) $attributes['slug'];
                $theme       = ! empty( $attributes['theme'] ) ? (string) $attributes['theme'] : get_stylesheet();
                $part_id     = $theme . '//' . $slug;
                $entity_key  = 'part:' . $part_id;

                if ( empty( $visited_entities[ $entity_key ] ) ) {
                    $visited_entities[ $entity_key ] = true;
                    $part = function_exists( 'get_block_template' )
                        ? get_block_template( $part_id, 'wp_template_part' )
                        : null;
                    if ( $part && ! empty( $part->wp_id ) ) {
                        $part_post = get_post( (int) $part->wp_id );
                        if ( ! $part_post || ! self::can_publish_document_styles( $part_post ) ) {
                            $part = get_block_file_template( $part_id, 'wp_template_part' );
                        }
                    }
                    if ( $part ) {
                        if ( ! empty( $part->wp_id ) ) {
                            self::add_style_post_id( $part->wp_id, $post_ids );
                        }
                        if ( ! empty( $part->content ) ) {
                            self::collect_document_references( parse_blocks( $part->content ), $post_ids, $visited_entities );
                        }
                    }
                }
            }

            if ( ! empty( $block['innerBlocks'] ) ) {
                self::collect_document_references( $block['innerBlocks'], $post_ids, $visited_entities );
            }
        }
    }

    /** Expand all saved documents to include the post records they reference. */
    private static function collect_referenced_post_style_ids( &$post_ids ) {
        $visited_posts    = [];
        $visited_entities = [];

        for ( $index = 0; $index < count( $post_ids ); $index++ ) {
            $post_id = absint( $post_ids[ $index ] );
            if ( ! $post_id || isset( $visited_posts[ $post_id ] ) ) {
                continue;
            }
            $visited_posts[ $post_id ] = true;

            $post = get_post( $post_id );
            if ( ! $post || '' === $post->post_content || ! self::can_view_document_styles( $post ) ) {
                continue;
            }

            self::collect_document_references( parse_blocks( $post->post_content ), $post_ids, $visited_entities );
        }
    }

    /** Enqueue the saved CSS file for each document, with an inline fallback. */
    private static function enqueue_document_stylesheets( array $post_ids ) {
        $locations = self::get_styles_locations();
        foreach ( array_unique( array_map( 'absint', $post_ids ) ) as $post_id ) {
            $post = $post_id ? get_post( $post_id ) : null;
            if ( ! $post || ! self::can_view_document_styles( $post ) ) {
                continue;
            }

            $compiled_data = get_post_meta( $post_id, '_optimized_block_styles', true );
            $css = $compiled_data['compiled_css'] ?? null;
            $is_public = self::can_publish_document_styles( $post );
            $filename  = $is_public ? self::get_styles_filename_for_post( $post ) : false;
            if ( $locations && $filename ) {
                $file_path = trailingslashit( $locations['basedir'] ) . $filename;
                // Older documents can have only a file. When metadata exists, it wins
                // even if a failed or concurrent write left different bytes on disk.
                if ( is_file( $file_path ) && ( null === $css || ( is_string( $css ) && '' !== $css && @file_get_contents( $file_path ) === $css ) ) ) {
                    // Files written by older versions may still have the
                    // 0600 mode assigned by tempnam(), which prevents the web
                    // server from reading them as static assets.
                    if ( self::set_css_file_permissions( $file_path ) ) {
                        $version = is_string( $css ) ? hash( 'sha256', $css ) : @filemtime( $file_path );
                        wp_enqueue_style(
                            'flexify-blocks-document-' . $post_id,
                            trailingslashit( $locations['baseurl'] ) . $filename,
                            [],
                            (string) $version
                        );
                        continue;
                    }
                }
            }

            if ( is_string( $css ) && '' !== $css && self::is_safe_inline_css( $css ) ) {
                $handle = 'flexify-blocks-document-' . $post_id . '-inline';
                wp_register_style( $handle, false, [], defined( 'FLBL_VERSION' ) ? FLBL_VERSION : null );
                wp_enqueue_style( $handle );
                wp_add_inline_style( $handle, $css );
            }
        }
    }

    /** Keep CSS unlocked by the post password cookie out of shared caches. */
    public static function prevent_caching_password_views( $headers ) {
        if ( isset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] ) ) {
            $headers = array_merge( $headers, wp_get_nocache_headers(), [ 'Cache-Control' => 'private, no-store, max-age=0' ] );
        }

        return $headers;
    }

    /** CSS sent to an HTML style element must stay inside that element. */
    private static function is_safe_inline_css( $css ) {
        return false === stripos( $css, '</style' );
    }

    /** Published block entities can be embedded even though they lack permalinks. */
    private static function has_public_document_status( \WP_Post $post ) {
        if ( in_array( $post->post_type, self::EMBEDDED_POST_TYPES, true ) ) {
            return 'publish' === $post->post_status;
        }

        return is_post_type_viewable( $post->post_type ) && is_post_status_viewable( $post->post_status );
    }

    private static function can_publish_document_styles( \WP_Post $post ) {
        return '' === $post->post_password && self::has_public_document_status( $post );
    }

    private static function can_view_document_styles( \WP_Post $post ) {
        if ( self::can_publish_document_styles( $post ) ) {
            return true;
        }

        if ( in_array( $post->post_status, [ 'trash', 'auto-draft' ], true ) || post_password_required( $post ) ) {
            return false;
        }

        return self::has_public_document_status( $post )
            || ( is_user_logged_in() && current_user_can( 'read_post', $post->ID ) );
    }

    /** Return the deterministic CSS filename for a document post. */
    private static function get_styles_filename( $post_id ) {
        $post = get_post( absint( $post_id ) );
        if ( ! $post ) {
            return false;
        }

        return self::get_styles_filename_for_post( $post );
    }

    /** Build a document filename from its post type, slug, and ID. */
    private static function get_styles_filename_for_post( $post ) {
        if ( ! ( $post instanceof \WP_Post ) ) {
            return false;
        }

        $post_type = sanitize_key( $post->post_type );
        $slug      = (string) $post->post_name;
        if ( in_array( $post_type, [ 'wp_template', 'wp_template_part' ], true ) ) {
            $namespace_separator = strrpos( $slug, '//' );
            if ( false !== $namespace_separator ) {
                $slug = substr( $slug, $namespace_separator + 2 );
            }
        }

        $slug = sanitize_file_name( $slug );
        if ( '' === $slug ) {
            $slug = sanitize_file_name( sanitize_title( $post->post_title ) );
        }
        if ( '' === $slug ) {
            $slug = 'document';
        }

        return $post_type . '-' . $slug . '-' . absint( $post->ID ) . '.css';
    }

    /** Return the plugin CSS directory in uploads, or false on configuration errors. */
    private static function get_styles_locations() {
        $upload_dir = wp_get_upload_dir();
        if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) || empty( $upload_dir['baseurl'] ) ) {
            return false;
        }

        // Some hosts retain an http:// upload_url_path after the site has
        // moved to HTTPS. Browsers block that stylesheet as mixed content,
        // even though the file exists and WordPress enqueued its URL.
        $home_scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );
        $url_scheme  = is_ssl() || 'https' === strtolower( (string) $home_scheme )
            ? 'https'
            : 'http';

        return [
            'basedir' => trailingslashit( $upload_dir['basedir'] ) . 'flexify-blocks',
            'baseurl' => set_url_scheme( trailingslashit( $upload_dir['baseurl'] ) . 'flexify-blocks', $url_scheme ),
        ];
    }

    /** Write CSS through WordPress's filesystem API, skipping unchanged content. */
    private static function write_css_file( $file_path, $css ) {
        $directory = dirname( $file_path );
        if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
            return self::fail_style_save( 'Could not create the Flexify Blocks CSS directory in uploads.' );
        }

        if ( is_file( $file_path ) ) {
            $existing_css = @file_get_contents( $file_path );
            if ( false !== $existing_css && $existing_css === $css ) {
                self::set_css_file_permissions( $file_path );
                return true;
            }
        }

        // Use tempnam() here because wp_tempnam() lives in an admin include
        // that is not guaranteed to be loaded for front-end REST requests.
        $temporary_file = @tempnam( $directory, 'flexify-' );
        $temporary_directory = $temporary_file ? untrailingslashit( wp_normalize_path( dirname( $temporary_file ) ) ) : '';
        $expected_directory  = untrailingslashit( wp_normalize_path( $directory ) );
        $same_directory      = DIRECTORY_SEPARATOR === '\\'
            ? 0 === strcasecmp( $temporary_directory, $expected_directory )
            : $temporary_directory === $expected_directory;

        if ( ! $temporary_file || ! $same_directory ) {
            if ( $temporary_file && is_file( $temporary_file ) ) {
                wp_delete_file( $temporary_file );
            }
            return self::fail_style_save( 'Could not create a temporary CSS file inside the uploads directory.' );
        }

        $bytes_written = @file_put_contents( $temporary_file, $css, LOCK_EX );
        if ( false === $bytes_written || $bytes_written !== strlen( $css ) ) {
            wp_delete_file( $temporary_file );
            return self::fail_style_save( 'Could not write the complete CSS contents to the temporary file.' );
        }

        // Permission changes are best-effort here. Some filesystems do not support Unix
        // modes; the frontend will use the saved metadata inline if it cannot
        // make the generated file readable by the web server.
        self::set_css_file_permissions( $temporary_file );

        $filesystem = self::get_wp_filesystem( $directory );
        if ( ! $filesystem ) {
            wp_delete_file( $temporary_file );
            return self::fail_style_save( 'Could not initialize the WordPress filesystem for the CSS file.' );
        }

        // WP_Filesystem::move() handles overwrite and its platform-specific copy fallback.
        $file_moved = $filesystem->move( $temporary_file, $file_path, true );
        if ( ! $file_moved ) {
            wp_delete_file( $temporary_file );
            return self::fail_style_save( 'Could not move the completed CSS file into its final uploads path.' );
        }

        return true;
    }

    /** Record a safe diagnostic for the REST response and fail the save. */
    private static function fail_style_save( $reason, $code = 'style_save_failed' ) {
        $invalid_css = 'invalid_css' === $code;
        self::$last_save_error = new \WP_Error(
            $code,
            $invalid_css ? $reason : 'Could not save the compiled block styles. ' . $reason,
            [ 'status' => $invalid_css ? 400 : 500, 'reason' => $reason ]
        );
        return false;
    }

    /** Make generated stylesheets readable by the web server. */
    private static function set_css_file_permissions( $file_path ) {
        $permissions = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
        $filesystem  = self::get_wp_filesystem( dirname( $file_path ) );
        if ( ! $filesystem ) {
            return DIRECTORY_SEPARATOR === '\\';
        }

        $changed = $filesystem->chmod( $file_path, $permissions );

        // Windows uses ACLs for access control; filesystem chmod only maps partially
        // to the read-only flag there, so a false result is not actionable.
        return DIRECTORY_SEPARATOR === '\\' || $changed;
    }

    /** Initialize WordPress's filesystem API for this request when needed. */
    private static function get_wp_filesystem( $context = false ) {
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        global $wp_filesystem;

        if ( ! ( $wp_filesystem instanceof \WP_Filesystem_Base ) && ! \WP_Filesystem( false, $context ) ) {
            return false;
        }

        return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : false;
    }

    /** Check whether the current user can edit a post or an FSE entity. */
    private static function current_user_can_edit_styles( $post_id ) {
        $post_type = get_post_type( $post_id );
        if ( in_array( $post_type, [ 'wp_template', 'wp_template_part' ], true ) ) {
            return current_user_can( 'edit_theme_options' );
        }

        return current_user_can( 'edit_post', $post_id );
    }

    /** Validate REST IDs without accepting floats, exponents, or arrays. */
    private static function is_valid_post_id( $post_id ) {
        if ( is_int( $post_id ) ) {
            return $post_id > 0;
        }

        return is_string( $post_id ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $post_id );
    }

    /**
     * Recreate the legacy representation when checking previously saved custom CSS.
     *
     * @param string $css CSS text.
     * @return string
     */
    public static function minify_css( $css ) {
        $css = preg_replace( '!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css );
        $css = str_replace( [ "\r\n", "\r", "\n", "\t" ], '', $css );
        $css = preg_replace( '/\s+/', ' ', $css );
        $css = str_replace( [ ' {', '{ ', ' }', '} ', '; ', ' ;', ', ', ' ,' ], [ '{', '{', '}', '}', ';', ';', ',', ',' ], $css );

        return trim( $css );
    }
}
