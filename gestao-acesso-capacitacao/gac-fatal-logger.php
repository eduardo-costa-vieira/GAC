<?php
/**
 * GAC Fatal Logger (independente do WP_DEBUG).
 *
 * Registra erros fatais e warnings/notices em um arquivo de log próprio do plugin,
 * mesmo quando o WordPress exibe "Ocorreu um erro crítico neste site".
 *
 * Log: wp-content/plugins/gestao-acesso-capacitacao/gac-fatal.log
 *
 * @package GAC
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( defined( 'GAC_FATAL_LOGGER_LOADED' ) ) {
    return;
}
define( 'GAC_FATAL_LOGGER_LOADED', true );

function gac_fatal_logger_path() {
    return plugin_dir_path( __FILE__ ) . 'gac-fatal.log';
}

function gac_fatal_log_write( $context, $message, array $data = array() ) {
    $entry = array(
        'time'    => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
        'context' => (string) $context,
        'message' => (string) $message,
        'data'    => $data,
    );

    $line = wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";

    @file_put_contents( gac_fatal_logger_path(), $line, FILE_APPEND | LOCK_EX );
}

function gac_fatal_logger_error_handler( $errno, $errstr, $errfile, $errline ) {
    if ( 0 === ( error_reporting() & $errno ) ) {
        return false;
    }

    gac_fatal_log_write(
        'php_error',
        $errstr,
        array(
            'type' => (int) $errno,
            'file' => (string) $errfile,
            'line' => (int) $errline,
        )
    );

    return false;
}

function gac_fatal_logger_shutdown() {
    $err = error_get_last();
    if ( empty( $err ) ) {
        return;
    }

    $fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );
    if ( isset( $err['type'] ) && in_array( (int) $err['type'], $fatal_types, true ) ) {
        gac_fatal_log_write(
            'fatal',
            isset( $err['message'] ) ? (string) $err['message'] : 'fatal',
            array(
                'type' => (int) ( $err['type'] ?? 0 ),
                'file' => (string) ( $err['file'] ?? '' ),
                'line' => (int) ( $err['line'] ?? 0 ),
                'request' => array(
                    'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : '',
                    'uri'    => isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '',
                    'user'   => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
                    'action' => isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '',
                ),
            )
        );
    }
}

set_error_handler( 'gac_fatal_logger_error_handler' );
register_shutdown_function( 'gac_fatal_logger_shutdown' );
