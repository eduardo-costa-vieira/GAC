<?php
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) exit;

class Instruction_CPT {

    public static function init() {
        add_action( 'init', [ __CLASS__, 'register' ] );
    }

    public static function register() {
        register_post_type( 'gac_instruction', [
            'label' => __( 'Instruções', 'gac' ),
            'public' => false,
            'show_ui' => true,
            'supports' => [ 'title', 'editor' ],
            'capability_type' => 'gac_instruction',
            'map_meta_cap' => true,
        ]);
    }
}
