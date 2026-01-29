<?php
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Normaliza status legados para os novos status "pending_*".
 *
 * - accepted -> pending_professional
 * - disputed -> pending_manager
 * - closed   -> closed
 */
class Status_Migrator {

    const OPTION_KEY = 'gac_status_migration_1277_done';

    public static function maybe_run() {
        if ( get_option( self::OPTION_KEY ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'gac_feedbacks';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( $exists !== $table ) {
            update_option( self::OPTION_KEY, 1 );
            return;
        }

        // accepted -> pending_professional
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status=%s WHERE status=%s", 'pending_professional', 'accepted' ) );

        // disputed -> pending_manager
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status=%s WHERE status=%s", 'pending_manager', 'disputed' ) );

        update_option( self::OPTION_KEY, 1 );

        if ( class_exists( '\\GAC\\Logger' ) ) {
            Logger::log( 'status_migrator', 'migration_done', array( 'table' => $table ) );
        }
    }
}
