<?php
namespace BizGrowHub\Optimization;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Contracts\Hookable;

class ImageOptimizer implements Hookable {

    const OPT_ENABLED = 'BIZGROWHUB_image_optimizer_enabled';
    const OPT_QUALITY = 'BIZGROWHUB_image_optimizer_quality';
    const OPT_MAX_W   = 'BIZGROWHUB_image_optimizer_max_width';
    const OPT_MAX_H   = 'BIZGROWHUB_image_optimizer_max_height';

    public function registerHooks(): void {
        add_action( 'rest_api_init',   [ $this, 'registerRestRoutes' ] );
        add_filter( 'wp_handle_upload', [ $this, 'convertOnUpload' ] );
    }

    public function isEnabled(): bool {
        return (bool) get_option( self::OPT_ENABLED, false );
    }

    public function getSettings(): array {
        return [
            'enabled' => $this->isEnabled(),
            'quality' => (int) get_option( self::OPT_QUALITY, 80 ),
            'max_w'   => (int) get_option( self::OPT_MAX_W, 1920 ),
            'max_h'   => (int) get_option( self::OPT_MAX_H, 1080 ),
            'imagick' => extension_loaded( 'imagick' ),
            'gd'      => extension_loaded( 'gd' ),
        ];
    }

    /* ================================================================
       REST API
       ================================================================ */

    public function registerRestRoutes(): void {
        register_rest_route( 'bizgrowhub/v1', '/image-optimizer/settings', [
            [ 'methods' => 'GET',  'callback' => [ $this, 'restGetSettings' ],  'permission_callback' => [ $this, 'checkPermission' ] ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'restSaveSettings' ], 'permission_callback' => [ $this, 'checkPermission' ] ],
        ] );

        register_rest_route( 'bizgrowhub/v1', '/image-optimizer/bulk', [
            [ 'methods' => 'POST', 'callback' => [ $this, 'restBulkOptimize' ], 'permission_callback' => [ $this, 'checkPermission' ] ],
        ] );
    }

    public function checkPermission( \WP_REST_Request $request ) {
        if ( current_user_can( 'manage_options' ) ) return true;

        $keyHash = $request->get_header( 'X-Dashboard-Key-Hash' );
        if ( ! $keyHash ) {
            $params  = $request->get_json_params();
            $keyHash = $params['key_hash'] ?? null;
        }
        if ( $keyHash ) {
            $stored = get_option( Config::OPT_LICENSE_KEY, '' );
            if ( ! empty( $stored ) && hash_equals( hash( 'sha256', $stored ), $keyHash ) ) return true;
        }

        return new \WP_Error( 'unauthorized', 'Invalid key', [ 'status' => 403 ] );
    }

    public function restGetSettings( \WP_REST_Request $request ): \WP_REST_Response {
        return new \WP_REST_Response( [ 'success' => true, 'settings' => $this->getSettings() ], 200 );
    }

    public function restSaveSettings( \WP_REST_Request $request ): \WP_REST_Response {
        $p = $request->get_json_params();
        $s = $p['settings'] ?? $p;

        if ( isset( $s['enabled'] ) ) update_option( self::OPT_ENABLED, (bool) $s['enabled'] );
        if ( isset( $s['quality'] ) ) update_option( self::OPT_QUALITY, absint( $s['quality'] ) );
        if ( isset( $s['max_w'] ) )   update_option( self::OPT_MAX_W,   absint( $s['max_w'] ) );
        if ( isset( $s['max_h'] ) )   update_option( self::OPT_MAX_H,   absint( $s['max_h'] ) );

        return new \WP_REST_Response( [ 'success' => true, 'settings' => $this->getSettings() ], 200 );
    }

    public function restBulkOptimize( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        if ( ! $this->isEnabled() ) {
            return new \WP_Error( 'disabled', 'Image optimizer is disabled', [ 'status' => 400 ] );
        }
        if ( ! extension_loaded( 'imagick' ) ) {
            return new \WP_Error( 'no_imagick', 'Imagick PHP extension not available', [ 'status' => 400 ] );
        }

        $ids = get_posts( [
            'post_type'      => 'attachment',
            'post_mime_type' => [ 'image/jpeg', 'image/png' ],
            'post_status'    => 'inherit',
            'posts_per_page' => 20,
            'fields'         => 'ids',
        ] );

        $converted = 0;
        $errors    = [];

        foreach ( $ids as $id ) {
            $path = get_attached_file( $id );
            if ( ! $path || ! file_exists( $path ) ) continue;
            if ( $this->convertFileToWebp( $path ) ) $converted++;
            else $errors[] = basename( $path );
        }

        return new \WP_REST_Response( [
            'success'   => true,
            'converted' => $converted,
            'total'     => count( $ids ),
            'errors'    => $errors,
        ], 200 );
    }

    /* ================================================================
       Upload hook
       ================================================================ */

    public function convertOnUpload( array $upload ): array {
        if ( ! $this->isEnabled() )          return $upload;
        if ( ! extension_loaded( 'imagick' ) ) return $upload;

        $valid = [ 'image/jpeg', 'image/png', 'image/gif', 'image/heic' ];
        if ( ! in_array( $upload['type'], $valid, true ) ) return $upload;

        $newPath = $this->convertFileToWebp( $upload['file'] );
        if ( $newPath ) {
            $upload['file'] = $newPath;
            $upload['url']  = str_replace( basename( $upload['url'] ), basename( $newPath ), $upload['url'] );
            $upload['type'] = 'image/webp';
        }

        return $upload;
    }

    /* ================================================================
       Core conversion
       ================================================================ */

    public function convertFileToWebp( string $filePath ): ?string {
        if ( ! file_exists( $filePath ) ) return null;

        try {
            $imagick = new \Imagick( $filePath );
            $this->fixOrientation( $imagick );

            $quality = (int) get_option( self::OPT_QUALITY, 80 );
            $maxW    = (int) get_option( self::OPT_MAX_W, 1920 );
            $maxH    = (int) get_option( self::OPT_MAX_H, 1080 );
            $this->resizeImage( $imagick, $maxW, $maxH );

            $imagick->setImageFormat( 'webp' );
            $imagick->setImageCompressionQuality( $quality );

            $newPath = pathinfo( $filePath, PATHINFO_DIRNAME ) . '/' . pathinfo( $filePath, PATHINFO_FILENAME ) . '.webp';
            $imagick->writeImage( $newPath );

            if ( file_exists( $newPath ) && filesize( $newPath ) < filesize( $filePath ) ) {
                @unlink( $filePath );
                $imagick->clear();
                $imagick->destroy();
                return $newPath;
            }

            @unlink( $newPath );
            $imagick->clear();
            $imagick->destroy();
        } catch ( \Exception $e ) {
            error_log( 'bizgrowhub ImageOptimizer: conversion failed for ' . basename( $filePath ) . ' — ' . $e->getMessage() );
        }

        return null;
    }

    private function fixOrientation( \Imagick $imagick ): void {
        switch ( $imagick->getImageOrientation() ) {
            case \Imagick::ORIENTATION_BOTTOMRIGHT: $imagick->rotateImage( '#000', 180 );  break;
            case \Imagick::ORIENTATION_RIGHTTOP:    $imagick->rotateImage( '#000', 90 );   break;
            case \Imagick::ORIENTATION_LEFTBOTTOM:  $imagick->rotateImage( '#000', -90 );  break;
        }
        $imagick->setImageOrientation( \Imagick::ORIENTATION_TOPLEFT );
    }

    private function resizeImage( \Imagick $imagick, int $maxW, int $maxH ): void {
        $w = $imagick->getImageWidth();
        $h = $imagick->getImageHeight();
        if ( $w <= $maxW && $h <= $maxH ) return;

        $ratio = $w / $h;
        $newW  = $w;
        $newH  = $h;

        if ( $w > $maxW ) { $newW = $maxW; $newH = (int) ( $maxW / $ratio ); }
        if ( $newH > $maxH ) { $newH = $maxH; $newW = (int) ( $maxH * $ratio ); }

        $imagick->resizeImage( $newW, $newH, \Imagick::FILTER_LANCZOS, 1 );
    }
}
