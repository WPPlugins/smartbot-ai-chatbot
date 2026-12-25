<?php
/**
 * SmartBot Uninstall
 *
 * Removes everything the plugin has stored when it is deleted in the admin, on
 * a multisite network for every site. The SmartBot account itself stays, it is
 * managed in the portal.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/** Remove what the plugin has stored for the current site. */
function smbot_uninstall_site(): void {
    global $wpdb;

    foreach ( [ 'smbot_settings', 'smbot_setup_completed_at', 'smbot_review_dismissed', 'smbot_pending_registration' ] as $option ) {
        delete_option( $option );
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_smbot_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_smbot_' ) . '%'
        )
    );
}

if ( is_multisite() ) {
    foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $smbot_site_id ) {
        switch_to_blog( (int) $smbot_site_id );
        smbot_uninstall_site();
        restore_current_blog();
    }
} else {
    smbot_uninstall_site();
}
