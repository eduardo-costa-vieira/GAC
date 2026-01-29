<?php
/**
 * Revisões de posts: gestor publica ou solicita ajustes com feedback obrigatório.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Post_Reviews {

    const TABLE = 'gac_post_reviews';

    public function __construct() {
        add_action( 'admin_post_gac_review_post', array( $this, 'handle_review_post' ) );
        add_action( 'transition_post_status', array( $this, 'maybe_mark_validated_on_publish' ), 10, 3 );
    }

    public function handle_review_post() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para executar esta ação.', 'gac' ) );
        }

        $nonce = isset( $_POST['gac_review_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_review_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gac_review_post' ) ) {
            wp_die( esc_html__( 'Nonce inválido.', 'gac' ) );
        }

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id ) {
            wp_die( esc_html__( 'Post inválido.', 'gac' ) );
        }

        $decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : 'changes';
        $feedback = isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '';

        if ( '' === $feedback ) {
            wp_die( esc_html__( 'O feedback é obrigatório.', 'gac' ) );
        }

        $professional_id = (int) get_post_meta( $post_id, '_gac_last_professional_id', true );
        $manager_id      = get_current_user_id();

        $new_status = ( 'approve' === $decision ) ? 'publish' : 'draft';

        wp_update_post(
            array(
                'ID'          => $post_id,
                'post_status' => $new_status,
            )
        );

        if ( 'finalize' === $decision ) {
            update_post_meta( $post_id, '_gac_manager_takeover', 1 );
            update_post_meta( $post_id, '_gac_manager_finalized_by', (int) $manager_id );
            update_post_meta( $post_id, '_gac_manager_finalized_at', current_time( 'mysql' ) );

            // Mantém como rascunho até o gestor publicar manualmente após ajustes.
            $edit_link = get_edit_post_link( $post_id, 'raw' );
            if ( $edit_link ) {
                wp_safe_redirect( $edit_link );
                exit;
            }
        }

        update_post_meta( $post_id, '_gac_review_status', ( 'approve' === $decision ) ? 'approved' : 'changes_requested' );
        update_post_meta( $post_id, '_gac_review_feedback', $feedback );
        update_post_meta( $post_id, '_gac_reviewed_by', (int) $manager_id );
        update_post_meta( $post_id, '_gac_reviewed_at', current_time( 'mysql' ) );

        if ( 'approve' === $decision ) {
            update_post_meta( $post_id, '_gac_validated_by', (int) $manager_id );
            update_post_meta( $post_id, '_gac_validated_at', current_time( 'mysql' ) );
        }

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $wpdb->insert(
            $table,
            array(
                'post_id'         => (int) $post_id,
                'professional_id' => (int) $professional_id,
                'manager_id'      => (int) $manager_id,
                'decision'        => ( 'approve' === $decision ) ? 'approved' : 'changes_requested',
                'feedback'        => $feedback,
                'created_at'      => current_time( 'mysql' ),
            ),
            array( '%d', '%d', '%d', '%s', '%s', '%s' )
        );

        $redirect = isset( $_POST['_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['_redirect'] ) ) : admin_url( 'admin.php?page=gac-manager-reports&gac_tab=review' );
        wp_safe_redirect( add_query_arg( 'gac_review', '1', $redirect ) );
        exit;
    }

    /**
     * Marca automaticamente como "validado" quando um post é publicado.
     *
     * Hook: transition_post_status (new_status, old_status, post).
     *
     * @param string    $new_status Novo status.
     * @param string    $old_status Status antigo.
     * @param \WP_Post $post       Post.
     * @return void
     */
    public function maybe_mark_validated_on_publish( $new_status, $old_status, $post ) {
        if ( ! ( $post instanceof \WP_Post ) ) {
            return;
        }

        $type = (string) $post->post_type;
        if ( ! in_array( $type, array( 'post', 'page' ), true ) ) {
            return;
        }

        if ( 'publish' !== (string) $new_status || 'publish' === (string) $old_status ) {
            return;
        }

        update_post_meta( (int) $post->ID, '_gac_validated', 1 );
        update_post_meta( (int) $post->ID, '_gac_validated_at', current_time( 'mysql' ) );

        if ( class_exists( '\\GAC\\Logger' ) ) {
            \GAC\Logger::log(
                'post_reviews',
                'Post marcado como validado ao publicar',
                array(
                    'post_id' => (int) $post->ID,
                    'type'    => $type,
                )
            );
        }
    }

    public static function get_feedbacks_for_professional( $professional_id, $limit = 50 ) {
        global $wpdb;

        $professional_id = absint( $professional_id );
        $limit           = max( 1, absint( $limit ) );

        $table = $wpdb->prefix . self::TABLE;

        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE professional_id = %d ORDER BY created_at DESC LIMIT %d",
            $professional_id,
            $limit
        );

        $rows = $wpdb->get_results( $sql );
        return is_array( $rows ) ? $rows : array();
    }
}