<?php
/**
 * Initialize Optimization Manager hooks on WordPress load
 * 
 * @package BizGrowHub
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Load and initialize optimization manager
add_action( 'plugins_loaded', function() {
    require_once plugin_dir_path( __FILE__ ) . 'class-optimization-manager.php';
    
    $manager = new BizGrowHub_Optimization_Manager();
    $settings = get_option( 'bizgrowhub_optimization_settings', array() );
    
    if ( ! empty( $settings ) ) {
        // Apply hooks based on current settings
        $manager->apply_hooks( $settings );
    }
}, 1 );
