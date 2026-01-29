<?php
/**
 * CPT: Instruções (gac_instruction)
 *
 * @package GAC
 */
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Instruction_CPT {

    public static function init() : void {
        add_action( 'init', array( __CLASS__, 'register' ) );
        add_filter( 'wp_insert_post_data', array( __CLASS__, 'force_review_status' ), 10, 2 );
    }

    public static function register() : void {
        $labels = array(
            'name'          => __( 'Instruções', 'gac' ),
            'singular_name' => __( 'Instrução', 'gac' ),
            'add_new_item'  => __( 'Adicionar nova instrução', 'gac' ),
            'edit_item'     => __( 'Editar instrução', 'gac' ),
        );

        register_post_type(
            'gac_instruction',
            array(
                'labels'              => $labels,
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => false, // gerido via telas do GAC
                'supports'            => array( 'title', 'editor', 'author' ),
                'capability_type'     => array( 'gac_instruction', 'gac_instructions' ),
                'map_meta_cap'        => true,
                'has_archive'         => false,
                'rewrite'             => false,
            )
        );
    }

    /**
     * Dentro do GAC, "publicar" vira "revisão": força status para pending/draft para usuários sem publish.
     */
    public static function force_review_status( array $data, array $postarr ) : array {
        if ( isset( $data['post_type'] ) && 'gac_instruction' === $data['post_type'] ) {
            // Ninguém publica direto: sempre pending (exceto administradores).
            if ( ! current_user_can( 'publish_gac_instructions' ) ) {
                if ( 'publish' === $data['post_status'] ) {
                    $data['post_status'] = 'pending';
                }
            }
        }
        return $data;
    }
}
