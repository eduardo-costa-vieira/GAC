<?php
/**
 * Handlers do Painel Admin Consolidado (Etapa 1).
 *
 * @package GAC
 * @since 12.7.0
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Admin_Dashboard_Actions {

    /**
     * Construtor: registra handlers (admin-post).
     */
    public function __construct() {
        add_action( 'admin_post_gac_admin_feedback_status', array( $this, 'handle_status' ) );
        add_action( 'admin_post_gac_admin_feedback_judge', array( $this, 'handle_judge' ) );
        add_action( 'admin_post_gac_admin_feedback_create', array( $this, 'handle_create' ) );
    }

    /**
     * Garante permissão (Admin do WP / manage_options).
     */
    protected function ensure_permissions() {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'gac_manage' ) ) {
            wp_die( esc_html__( 'Você não tem permissão para executar esta ação.', 'gac' ), 403 );
        }
    }

    /**
     * Redireciona de volta ao painel, mantendo aba e contexto.
     *
     * @param array $args Query args adicionais.
     */
    protected function redirect( array $args ) {
        $base = admin_url( 'admin.php?page=gac-admin-dashboard' );
        $url  = add_query_arg( $args, $base );
        wp_safe_redirect( $url );
        exit;
    }

    /**
     * Ações de status: fechar/disputa/reabrir.
     */
    public function handle_status() {
        $this->ensure_permissions();

        $nonce = isset( $_POST['gac_admin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_admin_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gac_admin_feedback_status' ) ) {
            Logger::log( 'admin_dashboard', 'status_nonce_fail', array() );
            $this->redirect(
                array(
                    'tab' => 'detalhes',
                    'gac_admin_msg' => 'nonce_fail',
                )
            );
        }

        $feedback_id = isset( $_POST['feedback_id'] ) ? absint( $_POST['feedback_id'] ) : 0;
        $do          = isset( $_POST['do'] ) ? sanitize_key( (string) wp_unslash( $_POST['do'] ) ) : '';

        $map = array(
            'fechar'  => 'closed',
            'disputa' => 'pending_manager',
            'reabrir' => 'pending_professional',
        );

        if ( ! $feedback_id || ! isset( $map[ $do ] ) ) {
            Logger::log( 'admin_dashboard', 'status_invalid', array( 'feedback_id' => $feedback_id, 'do' => $do ) );
            $this->redirect(
                array(
                    'tab' => 'detalhes',
                    'feedback_id'   => $feedback_id,
                    'gac_admin_msg' => 'invalid',
                )
            );
        }

        $ok = Feedbacks::update_status( $feedback_id, $map[ $do ] );

        Logger::log(
            'admin_dashboard',
            'status_update',
            array(
                'feedback_id' => $feedback_id,
                'do'          => $do,
                'to_status'   => $map[ $do ],
                'ok'          => $ok ? 1 : 0,
                'user_id'     => get_current_user_id(),
            )
        );

        $this->redirect(
            array(
                'tab' => 'detalhes',
                'feedback_id'   => $feedback_id,
                'gac_admin_msg' => $ok ? 'status_ok' : 'status_err',
            )
        );
    }

    /**
     * Julgamento de disputa (grava manager_reply e status final).
     */
    public function handle_judge() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sem permissão.', 'gac' ) );
        }

        check_admin_referer( 'gac_admin_dashboard_judge', 'gac_nonce' );

        $feedback_id   = isset( $_POST['feedback_id'] ) ? absint( $_POST['feedback_id'] ) : 0;
        $decision      = isset( $_POST['decision'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['decision'] ) ) : '';
        $manager_reply = isset( $_POST['manager_reply'] ) ? wp_kses_post( (string) wp_unslash( $_POST['manager_reply'] ) ) : '';

        if ( ! $feedback_id || ! in_array( $decision, array( 'denied', 'accepted', 'partial' ), true ) ) {
            Logger::log( 'admin_dashboard', 'judge_invalid', array( 'feedback_id' => $feedback_id, 'decision' => $decision ) );
            $this->redirect(
                array(
                    'tab' => 'julgamento',
                    'feedback_id'   => $feedback_id,
                    'msg'           => 'judge_invalid',
                )
            );
        }

        $decision_map = array(
            'denied'   => array( 'status' => 'closed',              'label' => __( 'Negada', 'gac' ) ),
            'accepted' => array( 'status' => 'closed',              'label' => __( 'Aceito', 'gac' ) ),
            'partial'  => array( 'status' => 'closed',              'label' => __( 'Aceito em parte', 'gac' ) ),
        );

        $final_status   = $decision_map[ $decision ]['status'];
        $decision_label = $decision_map[ $decision ]['label'];

        // Guarda decisão dentro do manager_reply (compatível com o banco atual).
        $manager_reply = '<p><strong>' . esc_html__( 'Decisão:', 'gac' ) . '</strong> ' . esc_html( $decision_label ) . '</p>' . $manager_reply;

        $ok = Feedbacks::judge_dispute( $feedback_id, $manager_reply, $final_status );

        Logger::log(
            'admin_dashboard',
            'judge_dispute',
            array(
                'feedback_id'  => $feedback_id,
                'decision'     => $decision,
                'final_status' => $final_status,
                'ok'           => (bool) $ok,
            )
        );

        $this->redirect(
            array(
                'tab' => 'julgamento',
                'feedback_id'   => $feedback_id,
                'msg'           => $ok ? 'judge_ok' : 'judge_fail',
            )
        );
    }

    public function handle_create() {
        $this->ensure_permissions();

        $nonce = isset( $_POST['gac_admin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_admin_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gac_admin_feedback_create' ) ) {
            Logger::log( 'admin_dashboard', 'create_nonce_fail', array() );
            $this->redirect(
                array(
                    'tab' => 'novo-feedback',
                    'gac_admin_msg' => 'nonce_fail',
                )
            );
        }

        $user_id        = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
        $instruction_id = isset( $_POST['instruction_id'] ) ? absint( $_POST['instruction_id'] ) : 0;

        $type     = isset( $_POST['type'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['type'] ) ) : '';
        $severity = isset( $_POST['severity'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['severity'] ) ) : '';
        $message  = isset( $_POST['message'] ) ? wp_kses_post( (string) wp_unslash( $_POST['message'] ) ) : '';
        $medal_candidate = isset( $_POST['gac_medal_candidate'] ) ? 1 : 0;

        // Campos auxiliares (não alteram layout nem schema; vão em JSON em attachments).
        $level         = isset( $_POST['level'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['level'] ) ) : '';
        $atendimento_id = isset( $_POST['atendimento_id'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['atendimento_id'] ) ) : '';
        $item_post     = isset( $_POST['item_post'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['item_post'] ) ) : '';
        $items_json   = isset( $_POST['items_json'] ) ? wp_unslash( (string) $_POST['items_json'] ) : '';
        $reference     = isset( $_POST['reference'] ) ? esc_url_raw( (string) wp_unslash( $_POST['reference'] ) ) : '';

        // Título: usa tipo + chamado (se houver), mantendo a UI atual (não existe campo "título" na tela).
        $title = $type;
        if ( $atendimento_id ) {
            $title .= ' (Caso #' . $atendimento_id . ')';
        }

        $attachments = '';
        $meta_payload = array(
            'level'          => $level,
            'atendimento_id' => $atendimento_id,
            'item_post'      => $item_post,
            'reference'      => $reference,
        );
        $attachments = wp_json_encode( $meta_payload );

        // Itens selecionados (JSON) - armazenado na coluna 'items'.
        $items_payload = null;
        if ( ! empty( $items_json ) ) {
            $decoded_items = json_decode( (string) $items_json, true );
            if ( is_array( $decoded_items ) ) {
                $safe_items = array();
                foreach ( $decoded_items as $it ) {
                    if ( ! is_array( $it ) ) { continue; }
                    $num  = isset( $it['value'] ) ? sanitize_text_field( (string) $it['value'] ) : '';
                    $text = isset( $it['text'] ) ? sanitize_text_field( (string) $it['text'] ) : '';
                    $url  = isset( $it['url'] ) ? esc_url_raw( (string) $it['url'] ) : '';
                    if ( '' === $num && '' === $text ) { continue; }
                    $safe_items[] = array( 'value' => $num, 'text' => $text, 'url' => $url );
                }
                if ( ! empty( $safe_items ) ) {
                    $items_payload = wp_json_encode( $safe_items );
                    // Compat: se item_post vazio, usar o primeiro item selecionado.
                    if ( '' === $item_post && ! empty( $safe_items[0]['value'] ) ) {
                        $item_post = (string) $safe_items[0]['value'];
                        $meta_payload['item_post'] = $item_post;
                        $attachments = wp_json_encode( $meta_payload );
                    }
                }
            }
        }


        $id = Feedbacks::create(
            array(
                'user_id'        => $user_id,
                'manager_id'     => get_current_user_id(),
                'instruction_id' => $instruction_id,
                'type'           => $type,
                'title'          => $title,
                'severity'       => $severity,
                'message'        => $message,
                'attachments'    => $attachments,
                'items'          => $items_payload,
            )
        );

        Logger::log(
            'admin_dashboard',
            'create',
            array(
                'new_id'    => $id ? absint( $id ) : 0,
                'user_id'   => $user_id,
                'manager'   => get_current_user_id(),
                'ok'        => $id ? 1 : 0,
            )
        );

        if ( $id ) {
            if ( $medal_candidate ) {
                Logger::log( 'admin_dashboard', 'medal_candidate', array( 'feedback_id' => (int) $id ) );
            }

            // Volta para o Painel Global com flag "criado".
            $this->redirect(
                array(
                    'tab' => 'painel-global',
                    'gac_admin_msg' => 'created',
                )
            );
        }

        $this->redirect(
            array(
                'tab' => 'novo-feedback',
                'gac_admin_msg' => 'create_err',
            )
        );
    }
}
