<?php
/**
 * Simple internal logger for GAC.
 *
 * @package GAC
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
function gac_log( $message ) {
    $time = date( 'Y-m-d H:i:s' );
    $log_dir  = trailingslashit( plugin_dir_path( __FILE__ ) ) . 'logs';
    $log_file = trailingslashit( $log_dir ) . 'feedback-status.log';
    if ( ! file_exists( $log_dir ) ) {
        wp_mkdir_p( $log_dir );
    }
    $line = sprintf( "[%s] %s\n", $time, (string) $message );
    if ( file_exists( $log_dir ) && is_writable( $log_dir ) ) {
        error_log( $line, 3, $log_file );
    }
}
