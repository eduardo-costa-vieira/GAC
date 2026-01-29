<?php
/**
 * Logger interno do GAC (banco + arquivo).
 *
 * Arquivo visível no diretório do plugin: gac-error.log
 * Tabela: {$wpdb->prefix}gac_logs
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Logger {

    public static function log( $context, $message, $data = array(), $level = 'info' ) {
        global $wpdb;

        $context = sanitize_key( (string) $context );
        $level   = sanitize_key( (string) $level );
        $message = (string) $message;

        if ( ! is_array( $data ) ) {
            $data = array( 'data' => $data );
        }

        $time = current_time( 'mysql' );

        $entry = array(
            'time'    => $time,
            'level'   => $level,
            'context' => $context,
            'message' => $message,
            'data'    => $data,
        );

        $db_ok  = null;
        $db_err = '';

        // 1) Banco de dados (não quebra o fluxo se falhar).
        if ( isset( $wpdb ) && is_object( $wpdb ) ) {
            $inserted = $wpdb->insert(
                $wpdb->prefix . 'gac_logs',
                array(
                    'level'      => $level,
                    'context'    => $context,
                    'message'    => $message,
                    'data'       => wp_json_encode( $data ),
                    'created_at' => $time,
                ),
                array( '%s', '%s', '%s', '%s', '%s' )
            );

            $db_ok = ( false !== $inserted );
            if ( false === $inserted ) {
                $db_err = (string) $wpdb->last_error;
            }
        }

        $entry['db_ok']  = $db_ok;
        $entry['db_err'] = $db_err;

        // 2) Arquivo no diretório do plugin (compatível com o arquivo já existente).
        $file = defined( 'GAC_PATH' ) ? GAC_PATH . 'gac-error.log' : plugin_dir_path( __FILE__ ) . '../gac-error.log';
        $line = wp_json_encode( $entry ) . PHP_EOL;

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
        file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
    }
}
