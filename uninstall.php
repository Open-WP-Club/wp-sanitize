<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes its
 * settings and data, unless "Keep data when the plugin is deleted" is ticked
 * in its settings. On multisite every site is cleaned up.
 *
 * @package WP_Data_Sanitizer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function wp_data_sanitizer_uninstall_site() {
	global $wpdb;

	if ( 'yes' === get_option( 'wp_data_sanitizer_keep_data' ) ) {
		return;
	}

	delete_option( 'wp_data_sanitizer_options' );

	delete_option( 'wp_data_sanitizer_keep_data' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $wp_data_sanitizer_site_id ) {
		switch_to_blog( $wp_data_sanitizer_site_id );
		wp_data_sanitizer_uninstall_site();
		restore_current_blog();
	}
} else {
	wp_data_sanitizer_uninstall_site();
}
