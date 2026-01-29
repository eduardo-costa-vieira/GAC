<?php
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) exit;

class Logger {

    private static $file;

    public static function init() {
        self::$file = WP_CONTENT_DIR . '/gac.log';
    }

    public static function log( $message ) {
        if ( ! self::$file ) return;
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
        file_put_contents( self::$file, $line, FILE_APPEND );
    }
}
