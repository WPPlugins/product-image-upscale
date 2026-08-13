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
        // Dynamically point to the main application if it's the same domain, or use a setting
        $this->api_endpoint = get_option( 'prodaiim_api_endpoint', 'https://' . PRODAIIM_DOMAIN . '/api/v1/upscale' );
    }

    /**
     * Send Image to External API
     */
    public function upscale_image( $image_url, $material_type = 'Model', $scale = 2 ) {
        if ( empty( $this->api_key ) ) {
            return new WP_Error( 'config_error', __( 'Missing API Key', 'product-image-upscale' ) );
        }

        // Prepare payload per api-key-manager.tsx spec
        $body = array(
            'imageUrl'     => $image_url,
            'materialType' => ucfirst($material_type),
            'scale'        => intval($scale)
        );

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
        if ( $status_code === 402 ) {
            return new WP_Error( 'no_credits', __( 'You have no credits remaining. Please purchase more credits from the dashboard to continue upscaling.', 'product-image-upscale' ) );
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
                'output'  => isset($data['outputUrl']) ? $data['outputUrl'] : null
            );
        }

        return new WP_Error( 'api_error', isset($data['error']) ? $data['error'] : __( 'Unknown Status Error', 'product-image-upscale' ) );
    }
}
