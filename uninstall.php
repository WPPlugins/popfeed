<?php
/**
 * Deleting the plugin removes what it stored here. Responses stay in Popfeed.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'popfeed_connection' );
delete_option( 'popfeed_settings' );
wp_clear_scheduled_hook( 'popfeed_sync_event' );
