<?php
/**
 * Workflow de Instruções (Entrega 2):
 * - Profissional cria/edita rascunho e envia para validação (pending)
 * - Gestor aprova/rejeita no painel do gestor (admin-dashboard)
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Instruction_Review {

    const NONCE_ACTION_PRO = 'gac_instruction_pro';
    const NONCE_ACTION_MGR = 'gac_instruction_mgr';

    public static function init() {
        add_action( 'admin_post_gac_instruction_create', [ __CLASS__, 'handle_create' ] );
        add_action( 'admin_post_gac_instruction_create_from', [ __CLASS__, 'handle_create_from' ] );
        add_action( 'admin_post_gac_instruction_save', [ __CLASS__, 'handle_save' ] );
        add_action( 'admin_post_gac_instruction_submit', [ __CLASS__, 'handle_submit' ] );

        add_action( 'admin_post_gac_instruction_approve', [ __CLASS__, 'handle_approve' ] );
        add_action( 'admin_post_gac_instruction_reject', [ __CLASS__, 'handle_reject' ] );
    }

    public static function is_instruction( int $post_id ): bool {
        return '1' === (string) get_post_meta( $post_id, '_gac_is_instruction', true );
    }

    public static function pro_can_edit(): bool {
        return current_user_can( 'edit_posts' ) && ! current_user_can( 'gac_manage' ) && ! current_user_can( 'manage_options' );
    }

    public static function mgr_can_review(): bool {
        return current_user_can( 'gac_manage' ) || current_user_can( 'manage_options' );
    }

    private static function verify_nonce( string $field, string $action ): void {
        $nonce = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, $action ) ) {
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }
    }

    private static function redirect_back( string $url, array $args = [] ): void {
        $to = add_query_arg( $args, $url );
        wp_safe_redirect( $to );
        exit;
    }

    public static function handle_create() {
        if ( ! self::pro_can_edit() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        self::verify_nonce( '_gac_nonce', self::NONCE_ACTION_PRO );

        $title = isset( $_POST['gac_title'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_title'] ) ) : '';
        if ( '' === $title ) {
            $title = __( 'Nova instrução', 'gac' );
        }

        $post_id = wp_insert_post(
            [
                'post_title'   => $title,
                'post_content' => '',
                'post_status'  => 'draft',
                'post_type'    => 'post',
                'post_author'  => get_current_user_id(),
            ],
            true
        );

        if ( is_wp_error( $post_id ) ) {
            wp_die( esc_html( $post_id->get_error_message() ) );
        }

        update_post_meta( (int) $post_id, '_gac_is_instruction', '1' );

        self::redirect_back(
            admin_url( 'admin.php?page=gac-professional-panel-panel-panel&tab=instrucoes' ),
            [ 'edit_draft' => (int) $post_id, 'created' => 1 ]
        );
    }

    
    public static function handle_create_from() {
        if ( ! self::pro_can_edit() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        self::verify_nonce( '_gac_nonce', self::NONCE_ACTION_PRO );

        $original_id = isset( $_POST['original_id'] ) ? absint( $_POST['original_id'] ) : 0;
        if ( ! $original_id ) {
            wp_die( esc_html__( 'Post inválido.', 'gac' ) );
        }

        $original = get_post( $original_id );
        if ( ! $original || 'publish' !== $original->post_status || 'post' !== $original->post_type ) {
            wp_die( esc_html__( 'Instrução inválida.', 'gac' ) );
        }

        $draft_id = self::create_linked_draft( (int) $original_id );
        if ( $draft_id <= 0 ) {
            wp_die( esc_html__( 'Falha ao criar rascunho.', 'gac' ) );
        }

        // Marca envio/autor do rascunho.
        update_post_meta( $draft_id, '_gac_submitted_by', get_current_user_id() );
        update_post_meta( $draft_id, '_gac_submitted_at', current_time( 'mysql' ) );

        self::redirect_back(
            admin_url( 'admin.php?page=gac-professional-panel-panel&tab=instrucoes' ),
            [ 'edit_draft' => (int) $draft_id, 'created' => 1 ]
        );
    }

public static function handle_save() {
        if ( ! self::pro_can_edit() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        self::verify_nonce( '_gac_nonce', self::NONCE_ACTION_PRO );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_die( esc_html__( 'Post inválido.', 'gac' ) );
        }

        $title   = isset( $_POST['gac_title'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_title'] ) ) : '';
        $content = isset( $_POST['gac_content'] ) ? wp_kses_post( wp_unslash( $_POST['gac_content'] ) ) : '';

        wp_update_post(
            [
                'ID'           => $post_id,
                'post_title'   => $title,
                'post_content' => $content,
                'post_status'  => 'draft',
            ]
        );

        update_post_meta( $post_id, '_gac_is_instruction', '1' );

        self::redirect_back(
            admin_url( 'admin.php?page=gac-professional-panel-panel-panel&tab=instrucoes' ),
            [ 'edit_draft' => $post_id, 'saved' => 1 ]
        );
    }

    public static function handle_submit() {
        if ( ! self::pro_can_edit() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        self::verify_nonce( '_gac_nonce', self::NONCE_ACTION_PRO );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_die( esc_html__( 'Post inválido.', 'gac' ) );
        }

        wp_update_post(
            [
                'ID'          => $post_id,
                'post_status' => 'pending',
            ]
        );

        update_post_meta( $post_id, '_gac_submitted_by', get_current_user_id() );
        update_post_meta( $post_id, '_gac_submitted_at', current_time( 'mysql' ) );

        self::redirect_back(
            admin_url( 'admin.php?page=gac-professional-panel-panel-panel&tab=instrucoes' ),
            [ 'submitted' => 1 ]
        );
    }

    /**
     * Create a revision draft from an existing published instruction (linked draft).
     */
    public static function create_linked_draft( int $original_id ): int {
        $original = get_post( $original_id );
        if ( ! $original ) {
            return 0;
        }

        $draft_id = wp_insert_post(
            [
                'post_title'   => $original->post_title,
                'post_content' => $original->post_content,
                'post_status'  => 'draft',
                'post_type'    => $original->post_type,
                'post_author'  => get_current_user_id(),
            ],
            true
        );

        if ( is_wp_error( $draft_id ) ) {
            return 0;
        }

        update_post_meta( (int) $draft_id, '_gac_is_instruction', '1' );
        update_post_meta( (int) $draft_id, '_gac_parent_instruction_id', (int) $original_id );

        return (int) $draft_id;
    }

    public static function handle_approve() {
        if ( ! self::mgr_can_review() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        self::verify_nonce( '_gac_nonce', self::NONCE_ACTION_MGR );

        $draft_id = isset( $_POST['draft_id'] ) ? absint( $_POST['draft_id'] ) : 0;
        $draft    = $draft_id ? get_post( $draft_id ) : null;
        if ( ! $draft ) {
            wp_die( esc_html__( 'Rascunho inválido.', 'gac' ) );
        }

        $parent_id = (int) get_post_meta( $draft_id, '_gac_parent_instruction_id', true );

        if ( $parent_id > 0 ) {
            // Update original post keeping ID/URL.
            wp_update_post(
                [
                    'ID'           => $parent_id,
                    'post_title'   => $draft->post_title,
                    'post_content' => $draft->post_content,
                    'post_status'  => 'publish',
                ]
            );

            update_post_meta( $parent_id, '_gac_is_instruction', '1' );
            update_post_meta( $parent_id, '_gac_reviewed_by', get_current_user_id() );
            update_post_meta( $parent_id, '_gac_reviewed_at', current_time( 'mysql' ) );
            update_post_meta( $parent_id, '_gac_last_editor', (int) get_post_meta( $draft_id, '_gac_submitted_by', true ) );

            // Mark draft as approved (keep for audit).
            update_post_meta( $draft_id, '_gac_review_status', 'approved' );
            update_post_meta( $draft_id, '_gac_reviewed_by', get_current_user_id() );
            update_post_meta( $draft_id, '_gac_reviewed_at', current_time( 'mysql' ) );
        } else {
            // New instruction draft: publish it.
            wp_update_post(
                [
                    'ID'          => $draft_id,
                    'post_status' => 'publish',
                ]
            );
            update_post_meta( $draft_id, '_gac_is_instruction', '1' );
            update_post_meta( $draft_id, '_gac_review_status', 'approved' );
            update_post_meta( $draft_id, '_gac_reviewed_by', get_current_user_id() );
            update_post_meta( $draft_id, '_gac_reviewed_at', current_time( 'mysql' ) );
        }

        self::redirect_back(
            admin_url( 'admin.php?page=gac-admin-dashboard&tab=revisao-instrucoes' ),
            [ 'approved' => 1 ]
        );
    }

    public static function handle_reject() {
        if ( ! self::mgr_can_review() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        self::verify_nonce( '_gac_nonce', self::NONCE_ACTION_MGR );

        $draft_id = isset( $_POST['draft_id'] ) ? absint( $_POST['draft_id'] ) : 0;
        if ( ! $draft_id ) {
            wp_die( esc_html__( 'Rascunho inválido.', 'gac' ) );
        }

        $feedback = isset( $_POST['gac_feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['gac_feedback'] ) ) : '';

        wp_update_post(
            [
                'ID'          => $draft_id,
                'post_status' => 'draft',
            ]
        );

        update_post_meta( $draft_id, '_gac_review_status', 'changes_requested' );
        update_post_meta( $draft_id, '_gac_review_feedback', $feedback );
        update_post_meta( $draft_id, '_gac_reviewed_by', get_current_user_id() );
        update_post_meta( $draft_id, '_gac_reviewed_at', current_time( 'mysql' ) );

        self::redirect_back(
            admin_url( 'admin.php?page=gac-admin-dashboard&tab=revisao-instrucoes' ),
            [ 'rejected' => 1 ]
        );
    }
}

Instruction_Review::init();
