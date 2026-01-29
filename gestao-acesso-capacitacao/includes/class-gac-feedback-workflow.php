<?php
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) exit;

class Feedback_Workflow {

    public static function init() {
        // Hooks would be here
    }

    public static function close_denied( $feedback_id ) {
        // denied => closed
        Logger::log( "Feedback {$feedback_id} closed as denied" );
    }
}
