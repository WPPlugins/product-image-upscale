<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODAIIM_API {

    private $api_key;
    // Updated to point to main application API gateway
    private $api_endpoint;

    public function __construct() {
        $this->api_key = get_option( 'prodaiim_api_key', '' );
        if ( empty( $this->api_key ) && is_multisite() ) {
            $this->api_key = get_site_option( 'prodaiim_api_key', '' );
            if ( empty( $this->api_key ) ) {
                $main_site_id = (int) get_main_site_id();
                if ( $main_site_id && $main_site_id !== get_current_blog_id() ) {
                    switch_to_blog( $main_site_id );
                    $this->api_key = get_option( 'prodaiim_api_key', '' );
                    restore_current_blog();
                }
            }
        }
        // Dynamically point to the main application if it's the same domain, or use a setting
        $this->api_endpoint = get_option( 'prodaiim_api_endpoint', 'https://' . PRODAIIM_DOMAIN . '/api/v1/upscale' );
    }

    /**
     * Send Image to External API
     */
    public function upscale_image( $image_url, $material_type = 'Model', $scale = 2, $file_path = null ) {
        if ( empty( $this->api_key ) ) {
            return new WP_Error( 'config_error', __( 'Missing API Key', 'product-image-upscale' ) );
        }

        // Prepare payload per api-key-manager.tsx spec
        $body = array(
            'imageUrl'     => $image_url,
            'materialType' => ucfirst($material_type),
            'scale'        => intval($scale)
        );

        // Prefer sending the file bytes directly. Many sites sit behind
        // Cloudflare/WAF bot protection that returns 403 when the upscaling
        // service tries to download the image from its public URL — sending
        // the bytes avoids any fetch through this site's firewall. Capped at
        // 3 MB so the JSON payload (base64 adds ~33%) stays under the API
        // gateway's request size limit; larger files fall back to the URL.
        $max_direct_upload = 3 * 1024 * 1024;
        if ( $file_path && file_exists( $file_path ) && is_readable( $file_path ) && filesize( $file_path ) <= $max_direct_upload ) {
            $contents = file_get_contents( $file_path );
            if ( false !== $contents ) {
                $filetype             = wp_check_filetype( $file_path );
                $body['imageBase64']  = base64_encode( $contents );
                $body['mimeType']     = ! empty( $filetype['type'] ) ? $filetype['type'] : 'image/jpeg';
            }
        } elseif ( empty( $body['imageBase64'] ) && ! empty( $image_url ) && 0 === strpos( $image_url, 'https://' ) ) {
            // Multisite cross-subsite or remote storage fallback:
            // Fetch bytes server-side so API receives bytes directly and never has to crawl the store.
            $remote_img = wp_safe_remote_get( $image_url, array(
                'timeout'    => 15,
                'sslverify'  => apply_filters( 'prodaiim_sslverify', true ),
                'user-agent' => 'ProductImageUpscale/' . PRODAIIM_VERSION,
            ) );
            if ( ! is_wp_error( $remote_img ) && 200 === wp_remote_retrieve_response_code( $remote_img ) ) {
                $remote_body = wp_remote_retrieve_body( $remote_img );
                if ( ! empty( $remote_body ) && strlen( $remote_body ) <= $max_direct_upload ) {
                    $content_type        = wp_remote_retrieve_header( $remote_img, 'content-type' );
                    $body['imageBase64'] = base64_encode( $remote_body );
                    $body['mimeType']    = ! empty( $content_type ) ? sanitize_mime_type( $content_type ) : 'image/jpeg';
                }
            }
        }

        // Make the request
        $response = wp_remote_post( $this->api_endpoint, array(
            'headers' => array(
                'x-api-key'     => $this->api_key,
                'Content-Type'  => 'application/json',
            ),
            'body'    => json_encode( $body ),
            'timeout' => 45,
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $response_body = wp_remote_retrieve_body( $response );
        $data = json_decode( $response_body, true );

        if ( ! $data ) {
             return new WP_Error( 'invalid_response', __( 'Invalid API Response', 'product-image-upscale' ) );
        }

        // Handle Success (Sync)
        if ( isset($data['success']) && $data['success'] === true && !empty($data['outputUrl']) ) {
            return array(
                'success' => true,
                'output'  => $data['outputUrl'],
                'status'  => 'succeeded'
            );
        }

        // Handle Processing (Async)
        if ( isset($data['success']) && $data['success'] === true && isset($data['status']) && $data['status'] === 'processing' ) {
             return array(
                'success' => true,
                'status'  => 'processing',
                'id'      => isset($data['imageId']) ? $data['imageId'] : null
            );
        }

        // Handle specific HTTP status codes with clear messages
        if ( $status_code === 402 || ( isset( $data['code'] ) && in_array( $data['code'], array( 'NO_CREDITS', 'CREDITS_EXHAUSTED', 'LIMIT_REACHED' ), true ) ) ) {
            return new WP_Error( 'no_credits', __( 'You have reached your image credit limit. Purchase a non-expiring credit pack (100 credits for $15 or 500 for $35) or upgrade to Starter ($9/mo) or Pro ($19/mo) to continue.', 'product-image-upscale' ) );
        }
        if ( $status_code === 403 ) {
            return new WP_Error( 'account_blocked', __( 'Your account has been blocked. Please contact support.', 'product-image-upscale' ) );
        }
        if ( $status_code === 404 ) {
            $error_msg = isset($data['error']) ? $data['error'] : '';
            if ( isset($data['code']) && $data['code'] === 'NOT_FOUND' ) {
                return new WP_Error( 'api_error', __( 'Error: Function not found. Please check your API Endpoint URL in settings.', 'product-image-upscale' ) );
            }
            return new WP_Error( 'not_connected', __( 'This shop is not connected to an account. Please connect from the Integrations page in the dashboard.', 'product-image-upscale' ) );
        }

        // Return error message from API without raw response dump
        $error_msg = isset($data['error']) ? $data['error'] : __( 'Unknown API Error', 'product-image-upscale' );
        return new WP_Error( 'api_error', $error_msg );
    }

    /**
     * Check status of prediction
     */
    public function get_status( $id ) {
        if ( empty( $this->api_key ) ) {
            return new WP_Error( 'config_error', __( 'Missing API Configuration', 'product-image-upscale' ) );
        }

        $body = array(
            'imageId' => $id
        );

        $response = wp_remote_post( $this->api_endpoint, array(
            'headers' => array(
                'x-api-key'     => $this->api_key,
                'Content-Type'  => 'application/json',
            ),
            'body'    => json_encode( $body ),
            'timeout' => 45,
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $response_body = wp_remote_retrieve_body( $response );
        $data = json_decode( $response_body, true );

        if ( ! $data ) {
             return new WP_Error( 'invalid_response', __( 'Invalid Status Response', 'product-image-upscale' ) );
        }

        if ( isset($data['success']) && $data['success'] === true ) {
            return array(
                'success' => true,
                'status'  => $data['status'],
                'output'  => isset($data['outputUrl']) ? $data['outputUrl'] : null,
                'message' => isset($data['message']) ? $data['message'] : ( isset($data['error']) ? $data['error'] : '' ),
            );
        }

        return new WP_Error( 'api_error', isset($data['error']) ? $data['error'] : __( 'Unknown Status Error', 'product-image-upscale' ) );
    }
}
