<?php
/**
 * REST API Endpoints
 * 
 * @package FlexifyBlocks
 * @version 1.0.0
 */

namespace FlexifyBlocks\RestApi;

use FlexifyBlocks\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

class RestApi {

    use Singleton;
    
    /**
     * API version
     * @var string
     */
    private $api_version = 'v1';
    
    /**
     * API namespace
     * @var string
     */
    private $api_namespace = 'flexify-blocks';
    
    /**
     * Private constructor to prevent direct instantiation
     */
    private function __construct() {
        $this->init();
    }
    
    /**
     * Initialize the API endpoints
     */
    private function init() {
        add_action('rest_api_init', array($this, 'register_endpoints'));
    }
    
    /**
     * Register all API endpoints
     */
    public function register_endpoints() {
        $this->register_date_archive_links();
        $this->register_block_styles_endpoint();
    }

    /**
     * Add published and modified date archive URLs to editor post records.
     * This lets Dynamic Text previews use the same archive destination as PHP.
     */
    private function register_date_archive_links() {
        $post_types = get_post_types( array( 'show_in_rest' => true ), 'names' );

        foreach ( $post_types as $post_type ) {
            register_rest_field( $post_type, 'flbl_date_archive_links', array(
                'get_callback' => function ( $post_data ) {
                    $post = get_post( isset( $post_data['id'] ) ? absint( $post_data['id'] ) : 0 );
                    if ( ! $post ) {
                        return null;
                    }

                    return array(
                        'published' => esc_url_raw( \FlexifyBlocks\Blocks\DynamicContent\DynamicTextResolver::date_archive_link( $post ) ),
                        'modified'  => esc_url_raw( \FlexifyBlocks\Blocks\DynamicContent\DynamicTextResolver::date_archive_link( $post, true ) ),
                    );
                },
                'schema'       => array(
                    'description' => __( 'Date archive URLs for the published and modified post dates.', 'flexify-blocks' ),
                    'type'        => 'object',
                    'context'     => array( 'view', 'edit', 'embed' ),
                    'readonly'    => true,
                    'properties'  => array(
                        'published' => array(
                            'type'   => 'string',
                            'format' => 'uri',
                        ),
                        'modified' => array(
                            'type'   => 'string',
                            'format' => 'uri',
                        ),
                    ),
                ),
            ) );
        }
    }
    
    /**
     * Get full API namespace with version
     * @return string
     */
    private function get_namespace() {
        return $this->api_namespace . '/' . $this->api_version;
    }
    
    /** Register the document-level block styles save endpoint. */
    private function register_block_styles_endpoint() {
        // Legacy single-document endpoint (kept for backward compatibility).
        register_rest_route($this->get_namespace(), '/update-optimized-block-css-file', array(
            'methods' => 'POST',
            'callback' => array(\FlexifyBlocks\Core\BlockStyleManager::class, 'compile_post_styles_with_cleanup'),
            'permission_callback' => array($this, 'save_block_styles_permission_check'),
        ));

        // Batch endpoint: one request saves every entity the editor just saved.
        register_rest_route($this->get_namespace(), '/update-optimized-block-css-files', array(
            'methods' => 'POST',
            'callback' => array(\FlexifyBlocks\Core\BlockStyleManager::class, 'compile_documents_batch'),
            'permission_callback' => array($this, 'save_block_styles_batch_permission_check'),
            'args' => array(
                'documents' => array(
                    'required' => true,
                    'type' => 'array',
                ),
            ),
        ));
    }

    /**
     * Coarse permission check for the batch endpoint. Each document is checked
     * against its own post (edit_post / edit_theme_options) inside the handler.
     *
     * @return bool|WP_Error
     */
    public function save_block_styles_batch_permission_check() {
        if (!is_user_logged_in()) {
            return new \WP_Error(
                'rest_unauthorized',
                'You must be logged in to save block styles.',
                array('status' => 401)
            );
        }

        if (!current_user_can('edit_posts') && !current_user_can('edit_theme_options')) {
            return new \WP_Error(
                'rest_forbidden',
                'You do not have permission to save block styles.',
                array('status' => 403)
            );
        }

        return true;
    }
    
    /**
     * Validate post ID
     * @param mixed $param
     * @return bool
     */
    private function validate_post_id($param) {
        if (is_int($param)) {
            return $param > 0;
        }

        return is_string($param) && 1 === preg_match('/^[1-9][0-9]*$/D', $param);
    }
    
    /**
     * Permission check for saving block styles
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function save_block_styles_permission_check($request) {
        if (!is_user_logged_in()) {
            return new \WP_Error(
                'rest_unauthorized',
                'You must be logged in to save block styles.',
                array('status' => 401)
            );
        }

        $post_id = $request->get_param('post_id');
        if (!$this->validate_post_id($post_id)) {
            return new \WP_Error(
                'invalid_post_id',
                'Post ID must be a positive integer.',
                array('status' => 400)
            );
        }

        $post_id = absint($post_id);
        $post = get_post($post_id);
        if (!$post) {
            return new \WP_Error(
                'post_not_found',
                'The requested post does not exist.',
                array('status' => 404)
            );
        }

        if ('trash' === $post->post_status || 'revision' === $post->post_type) {
            return new \WP_Error(
                'invalid_post',
                'Styles cannot be saved for this post.',
                array('status' => 400)
            );
        }

        $can_edit = in_array($post->post_type, array('wp_template', 'wp_template_part'), true)
            ? current_user_can('edit_theme_options')
            : current_user_can('edit_post', $post_id);

        if (!$can_edit) {
            return new \WP_Error(
                'rest_forbidden',
                'You do not have permission to edit styles for this post.',
                array('status' => 403)
            );
        }

        return true;
    }
    
}