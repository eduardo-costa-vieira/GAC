<?php
/**
 * Força rascunho para novos posts criados por Profissional GAC (perfil interno).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Professional_Flow {

    public function __construct() {
        add_filter( 'wp_insert_post_data', array( $this, 'force_draft_for_professionals' ), 10, 2 );
    }

    /**
     * Se usuário for Profissional GAC:
     * - Post novo vira draft.
     * - Post publicado permanece publicado (não despublica).
     *
     * @param array $data    Dados do post.
     * @param array $postarr Dados originais.
     * @return array
     */
    public function force_draft_for_professionals( $data, $postarr ) {
        if ( empty( $data['post_type'] ) || 'post' !== $data['post_type'] ) {
            return $data;
        }

        $user_id = get_current_user_id();
        if ( ! $user_id || ! function_exists( '\gac_is_professional' ) || ! \gac_is_professional( $user_id ) ) {
            return $data;
        }

        $post_id = ! empty( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;

        if ( $post_id ) {
            $original = get_post( $post_id );
            if ( $original && 'publish' === $original->post_status ) {
                $data['post_status'] = 'publish';
                return $data;
            }
        }

        $data['post_status'] = 'draft';

        return $data;
    }
}
