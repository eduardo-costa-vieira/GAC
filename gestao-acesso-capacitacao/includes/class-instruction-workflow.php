<?php
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Instruction_Workflow {

    public static function init() {
        add_action( 'save_post', [ __CLASS__, 'handle_submit' ], 10, 3 );
    }

    public static function handle_submit( $post_id, $post, $update ) {
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        if ( ! isset( $_POST['_gac_send_for_review'] ) ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        remove_action( 'save_post', [ __CLASS__, 'handle_submit' ], 10 );

        wp_update_post([
            'ID' => $post_id,
            'post_status' => 'pending',
        ]);

        update_post_meta( $post_id, '_gac_submitted_by', get_current_user_id() );
        update_post_meta( $post_id, '_gac_submitted_at', current_time( 'mysql' ) );
    }
}
Instruction_Workflow::init();
