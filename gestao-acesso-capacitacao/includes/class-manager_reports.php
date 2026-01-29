<?php
/**
 * Painel do Gestor - relatórios, disputas e exportações.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe principal do Painel do Gestor.
 */
class Manager_Reports {

    /**
     * Construtor.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
        add_action( 'admin_post_gac_export_by_tech', array( $this, 'handle_export_by_tech' ) );
        add_action( 'admin_post_gac_export_by_instruction', array( $this, 'handle_export_by_instruction' ) );
        add_action( 'admin_post_gac_resolve_dispute', array( $this, 'handle_resolve_dispute' ) );
        add_action( 'admin_post_gac_award_medal', array( $this, 'handle_award_medal' ) );
    }

    /**
     * Registra submenu no menu GAC.
     */
    public function register_menu() {
        add_submenu_page(
            'gac-main',
            __( 'Painel do Gestor', 'gac' ),
            __( 'Painel do Gestor', 'gac' ),
            'gac_manage',
            'gac-manager-reports',
            array( $this, 'render_page' )
        );
    }

    /**
     * Renderiza a página principal (tabs).
     */
    public function render_page() {
        if ( ! gac_is_manager() ) {
            return;
        }

        $tab = isset( $_GET['gac_tab'] ) ? sanitize_key( wp_unslash( $_GET['gac_tab'] ) ) : 'acessos';

        $tabs = array(
            'acessos'  => __( 'Acessos', 'gac' ),
            'alertas'  => __( 'Alertas', 'gac' ),
            'review'   => __( 'Revisão de Instruções', 'gac' ),
            'activity' => __( 'Atividade & Ranking', 'gac' ),
            'report'   => __( 'Relatórios', 'gac' ),
            'exports'  => __( 'Exportações', 'gac' ),
        );

if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'acessos';
        }

        echo '<div class="wrap gac-admin-dashboard-body gac-ui gac-manager-page gac-manager-reports"><div class="container">';
        echo '<h2 class=\"gac-panel-title\"><span class="dashicons dashicons-chart-bar" style="vertical-align:middle;margin-right:6px;"></span> ' . esc_html__( 'Painel do Gestor', 'gac' ) . '</h2>';

                echo '<div class="nav-tab-wrapper" role="tablist" aria-label="' . esc_attr__( 'Abas do painel do gestor', 'gac' ) . '">';
        $tabs_ui = array(
            'acessos'  => array(
                'label' => __( 'Acessos', 'gac' ),
                'icon'  => 'dashicons-shield',
            ),
            'alertas'  => array(
                'label' => __( 'Alertas', 'gac' ),
                'icon'  => 'dashicons-megaphone',
            ),
            'review'   => array(
                'label' => __( 'Revisão das Instruções', 'gac' ),
                'icon'  => 'dashicons-welcome-learn-more',
            ),
            'activity' => array(
                'label' => __( 'Atividades e Ranking', 'gac' ),
                'icon'  => 'dashicons-chart-line',
            ),
            'report'   => array(
                'label' => __( 'Relatórios', 'gac' ),
                'icon'  => 'dashicons-analytics',
            ),
            'exports'  => array(
                'label' => __( 'Exportações', 'gac' ),
                'icon'  => 'dashicons-download',
            ),
        );

        foreach ( $tabs_ui as $key => $cfg ) {
            $active = ( $key === $tab ) ? ' nav-tab-active' : '';
            $url    = add_query_arg(
                array(
                    'page'    => 'gac-manager-reports',
                    'gac_tab' => $key,
                ),
                admin_url( 'admin.php' )
            );

            echo '<a class="nav-tab' . esc_attr( $active ) . '" href="' . esc_url( $url ) . '">';
            if ( ! empty( $cfg['icon'] ) ) {
                echo '<span class="dashicons ' . esc_attr( $cfg['icon'] ) . '" aria-hidden="true"></span> ';
            }
            echo esc_html( $cfg['label'] ) . '</a>';
        }
        echo '</div>';
        echo '<div class="tab-content"><div class="tab-pane active">';
if ( 'review' === $tab ) {
            $this->render_review_tab();
        } elseif ( 'activity' === $tab ) {
            $this->render_activity_tab();
        } elseif ( 'disputes' === $tab ) {
            $this->render_disputes_tab();
        } elseif ( 'acessos' === $tab ) {
            require GAC_PATH . 'admin/views/admin-dashboard/partials/tabAcessos.php';
        } elseif ( 'alertas' === $tab ) {
            require GAC_PATH . 'admin/views/admin-dashboard/partials/tabAlertas.php';
        } elseif ( 'report' === $tab ) {
            $this->render_reports_tab();
        } elseif ( 'exports' === $tab ) {
            $this->render_exports_tab();
        } else {
            $this->render_exports_tab();
        }

        echo '</div>';
    }

    
    /**
     * Aba: Revisão de Posts (rascunhos pendentes + feedback obrigatório).
     *
     * @return void
     */
    protected function render_review_tab() {
        if ( ! class_exists( '\\GAC\\Contributions' ) ) {
            echo '<p>' . esc_html__( 'Módulo de contribuições não está ativo.', 'gac' ) . '</p>';
            return;
        }

        $drafts = Contributions::get_pending_drafts( 50 );

        echo '<h2>' . esc_html__( 'Instruções aguardando aprovação', 'gac' ) . '</h2>';

        if ( empty( $drafts ) ) {
            echo '<p>' . esc_html__( 'Nenhum rascunho pendente no momento.', 'gac' ) . '</p>';
            return;
        }

        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'Post', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Profissional', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Última edição', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Ações', 'gac' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $drafts as $p ) {
            $pid = (int) $p->ID;

            $pro_id   = (int) get_post_meta( $pid, '_gac_last_professional_id', true );
            $pro_user = $pro_id ? get_user_by( 'id', $pro_id ) : null;
            $pro_name = $pro_user ? $pro_user->display_name : __( '—', 'gac' );

            $last_at = get_post_meta( $pid, '_gac_last_professional_at', true );
            $last_at = $last_at ? $last_at : $p->post_modified;

            $edit_link = get_edit_post_link( $pid, 'raw' );

            echo '<tr>';
            echo '<td><strong>' . esc_html( get_the_title( $pid ) ) . '</strong></td>';
            echo '<td>' . esc_html( $pro_name ) . '</td>';
            echo '<td>' . esc_html( (string) $last_at ) . '</td>';
            echo '<td>';

            if ( $edit_link ) {
                echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Revisar (abrir)', 'gac' ) . '</a>';
            }

            echo '<div style="margin-top:10px;max-width:760px;">';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'gac_review_post', 'gac_review_nonce' );
            echo '<input type="hidden" name="action" value="gac_review_post" />';
            echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $pid ) . '" />';
            echo '<input type="hidden" name="_redirect" value="' . esc_attr( admin_url( 'admin.php?page=gac-manager-reports&gac_tab=review' ) ) . '" />';

            echo '<p style="margin:8px 0 4px;"><label><strong>' . esc_html__( 'Decisão', 'gac' ) . '</strong></label> ';
            echo '<select name="decision">';
            echo '<option value="approve">' . esc_html__( 'Aprovar e publicar', 'gac' ) . '</option>';
            echo '<option value="finalize">' . esc_html__( 'Editar e publicar (gestor)', 'gac' ) . '</option>';
            echo '<option value="changes">' . esc_html__( 'Solicitar ajustes (manter rascunho)', 'gac' ) . '</option>';
            echo '</select></p>';

            echo '<p style="margin:6px 0;"><label><strong>' . esc_html__( 'Feedback (obrigatório)', 'gac' ) . '</strong></label><br />';
            echo '<textarea name="feedback" rows="3" style="width:100%;"></textarea></p>';

            echo '<p style="margin:6px 0;"><button type="submit" class="button button-primary">' . esc_html__( 'Enviar feedback', 'gac' ) . '</button></p>';
            echo '</form>';
            echo '</div></div>'; // tab-pane + tab-content
        echo '</div></div>'; // container + wrap


            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    /**
     * Aba: Atividade do dia + ranking mensal + medalha manual.
     *
     * @return void
     */
    protected function render_activity_tab() {
        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Atividade do dia', 'gac' ) . '</h2>';

        if ( ! class_exists( '\\GAC\\Contributions' ) ) {
            echo '<p>' . esc_html__( 'Módulo de contribuições não está ativo.', 'gac' ) . '</p>';
            return;
        }

        $rows = Contributions::get_today_activity( 100 );

        if ( empty( $rows ) ) {
            echo '<div class="no-data-message"><p>' . esc_html__( 'Nenhuma atividade registrada hoje.', 'gac' ) . '</p></div>';
        } else {
            echo '<table class="widefat striped"><thead><tr>';
            echo '<th>' . esc_html__( 'Horário', 'gac' ) . '</th>';
            echo '<th>' . esc_html__( 'Profissional', 'gac' ) . '</th>';
            echo '<th>' . esc_html__( 'Ação', 'gac' ) . '</th>';
            echo '<th>' . esc_html__( 'Post', 'gac' ) . '</th>';
            echo '<th>' . esc_html__( 'Status', 'gac' ) . '</th>';
            echo '</tr></thead><tbody>';

            foreach ( $rows as $r ) {
                $u = get_user_by( 'id', (int) $r->user_id );
                $p = get_post( (int) $r->post_id );

                echo '<tr>';
                echo '<td>' . esc_html( (string) $r->created_at ) . '</td>';
                echo '<td>' . esc_html( $u ? $u->display_name : '—' ) . '</td>';
                echo '<td>' . esc_html( (string) $r->action ) . '</td>';
                echo '<td>' . esc_html( $p ? $p->post_title : '—' ) . '</td>';
                echo '<td>' . esc_html( $p ? $p->post_status : '—' ) . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        }

        echo '<hr />';
        echo '</div>';

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Ranking mensal', 'gac' ) . '</h2>';

        $ym   = wp_date( 'Ym' );
        $rank = Contributions::get_monthly_ranking( $ym, 50 );

        if ( empty( $rank ) ) {
            echo '<div class="no-data-message"><p>' . esc_html__( 'Nenhum profissional encontrado.', 'gac' ) . '</p></div>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__( 'Posição', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Profissional', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Contribuições (mês)', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Total acumulado', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Medalha por Contribuições', 'gac' ) . '</th>';
        echo '</tr></thead><tbody>';

        $pos = 0;
        foreach ( $rank as $row ) {
            $pos++;
            $type = class_exists( '\\GAC\\Gamification' ) ? Gamification::get_auto_medal_type( (int) $row['user_id'] ) : 'empty';

            echo '<tr>';
            echo '<td>' . esc_html( (string) $pos ) . '</td>';
            echo '<td>' . esc_html( $row['display_name'] ) . '</td>';
            echo '<td>' . esc_html( (string) $row['month_count'] ) . '</td>';
            echo '<td>' . esc_html( (string) $row['total_count'] ) . '</td>';
            echo '<td>';
            if ( class_exists( '\\GAC\\Gamification' ) ) {
                echo Gamification::render_medal( $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        echo '<hr />';
        echo '<h2>' . esc_html__( 'Medalha manual (gestor)', 'gac' ) . '</h2>';
        echo '<p>' . esc_html__( 'Use para premiar um profissional com elogio/medalha manual.', 'gac' ) . '</p>';

        $pros = get_users(
            array(
                'meta_key'   => '_gac_profile_type',
                'meta_value' => 'professional',
                'number'     => 2000,
                'orderby'    => 'display_name',
                'order'      => 'ASC',
            )
        );

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'gac_award_medal', 'gac_award_medal_nonce' );
        echo '<input type="hidden" name="action" value="gac_award_medal" />';

        echo '<table class="form-table" role="presentation"><tr>';
        echo '<th scope="row"><label for="gac_award_user">' . esc_html__( 'Profissional', 'gac' ) . '</label></th>';
        echo '<td><select name="user_id" id="gac_award_user">';
        foreach ( $pros as $u ) {
            echo '<option value="' . esc_attr( (string) $u->ID ) . '">' . esc_html( $u->display_name ) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th scope="row"><label for="gac_award_type">' . esc_html__( 'Medalha', 'gac' ) . '</label></th>';
        echo '<td><select name="medal_type" id="gac_award_type">';
        echo '<option value="empty">' . esc_html__( 'Cinza', 'gac' ) . '</option>';
        echo '<option value="bronze">' . esc_html__( 'Bronze', 'gac' ) . '</option>';
        echo '<option value="silver">' . esc_html__( 'Prata', 'gac' ) . '</option>';
        echo '<option value="gold">' . esc_html__( 'Ouro', 'gac' ) . '</option>';
        echo '<option value="platinum">' . esc_html__( 'Platina', 'gac' ) . '</option>';
        echo '<option value="diamond">' . esc_html__( 'Diamante', 'gac' ) . '</option>';
        echo '</select></td></tr>';

        echo '<tr><th scope="row"><label for="gac_award_reason">' . esc_html__( 'Elogio/feedback', 'gac' ) . '</label></th>';
        echo '<td><textarea name="reason" id="gac_award_reason" rows="3" style="width:100%;max-width:640px;"></textarea></td></tr>';
        echo '</table>';

        echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Salvar medalha manual', 'gac' ) . '</button></p>';
        echo '</form>';
    }

    public function handle_award_medal() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Sem permissão.', 'gac' ) );
        }

        $nonce = isset( $_POST['gac_award_medal_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_award_medal_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gac_award_medal' ) ) {
            wp_die( esc_html__( 'Nonce inválido.', 'gac' ) );
        }

        $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
        $medal   = isset( $_POST['medal_type'] ) ? sanitize_key( wp_unslash( $_POST['medal_type'] ) ) : 'empty';
        $reason  = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';

        if ( ! $user_id ) {
            wp_die( esc_html__( 'Usuário inválido.', 'gac' ) );
        }

        $allowed = array( 'empty', 'bronze', 'silver', 'gold', 'platinum', 'diamond' );
        if ( ! in_array( $medal, $allowed, true ) ) {
            $medal = 'empty';
        }

        update_user_meta( $user_id, '_gac_medal_type_manual', $medal );
        update_user_meta( $user_id, '_gac_medal_reason', $reason );

        wp_safe_redirect( admin_url( 'admin.php?page=gac-manager-reports&gac_tab=activity&updated=1' ) );
        exit;
    }

public function handle_resolve_dispute() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para atualizar disputas.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_resolve_dispute_nonce'] ) || ! wp_verify_nonce( $_POST['gac_resolve_dispute_nonce'], 'gac_resolve_dispute' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $feedback_id   = isset( $_POST['gac_feedback_id'] ) ? (int) $_POST['gac_feedback_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $manager_reply = isset( $_POST['gac_manager_reply'] ) ? wp_kses_post( wp_unslash( $_POST['gac_manager_reply'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $status        = isset( $_POST['gac_dispute_status'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_dispute_status'] ) ) : 'disputed'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( $feedback_id <= 0 ) {
            wp_die( esc_html__( 'Feedback inválido.', 'gac' ) );
        }

        if ( ! in_array( $status, array( 'disputed', 'accepted', 'closed' ), true ) ) {
            $status = 'disputed';
        }

        global $wpdb;

        $table = $wpdb->prefix . 'gac_feedbacks';
        $now   = current_time( 'mysql' );

        $data         = array(
            'manager_reply' => $manager_reply,
            'status'        => $status,
            'updated_at'    => $now,
        );
        $data_formats = array( '%s', '%s', '%s' );

        if ( 'disputed' !== $status ) {
            $data['resolved_at'] = $now;
            $data_formats[]      = '%s';
        }

        $wpdb->update(
            $table,
            $data,
            array( 'id' => $feedback_id ),
            $data_formats,
            array( '%d' )
        );

        $redirect = add_query_arg(
            array(
                'page'        => 'gac-manager-reports',
                'gac_tab'     => 'disputes',
                'updated'     => '1',
            ),
            admin_url( 'admin.php' )
        );

        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Tab: Exportação CSV.
     */
    
    /**
     * Aba: Disputas (feedbacks em disputa).
     *
     * @return void
     */
    protected function render_disputes_tab() {
        global $wpdb;

        $table = $wpdb->prefix . 'gac_feedbacks';

        $rows = $wpdb->get_results(
            "SELECT * FROM {$table} WHERE dispute_message IS NOT NULL AND dispute_message <> '' AND ( manager_reply IS NULL OR manager_reply = '' ) ORDER BY created_at DESC LIMIT 200"
        );

        echo '<h2>' . esc_html__( 'Disputas', 'gac' ) . '</h2>';

        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'Nenhuma disputa pendente.', 'gac' ) . '</p>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__( 'Data', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Post', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Profissional', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Mensagem do feedback', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Disputa', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Resolver', 'gac' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $rows as $r ) {
            $post = get_post( (int) $r->post_id );
            $user = get_user_by( 'id', (int) $r->professional_id );

            echo '<tr>';
            echo '<td>' . esc_html( (string) $r->created_at ) . '</td>';
            echo '<td>' . esc_html( $post ? $post->post_title : '—' ) . '</td>';
            echo '<td>' . esc_html( $user ? $user->display_name : '—' ) . '</td>';
            echo '<td>' . esc_html( (string) $r->message ) . '</td>';
            echo '<td>' . esc_html( (string) $r->dispute_message ) . '</td>';
            echo '<td>';

            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'gac_resolve_dispute', 'gac_resolve_dispute_nonce' );
            echo '<input type="hidden" name="action" value="gac_resolve_dispute" />';
            echo '<input type="hidden" name="gac_feedback_id" value="' . esc_attr( (string) $r->id ) . '" />';
            echo '<select name="gac_dispute_status">';
            echo '<option value="closed">' . esc_html__( 'Fechar disputa', 'gac' ) . '</option>';
            echo '<option value="disputed">' . esc_html__( 'Reabrir/pendente', 'gac' ) . '</option>';
            echo '</select> ';
            echo '<button type="submit" class="button">' . esc_html__( 'Aplicar', 'gac' ) . '</button>';
            echo '</form>';

            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }


    /**
     * Relatórios (Alertas).
     */
    protected function render_reports_tab() {
        global $wpdb;

        $alerts_table = $wpdb->prefix . 'gac_alerts';

        $per_page  = \GAC\Admin_UI::get_table_per_page();
        $paged_key = 'gac_report_list_paged';
        $current   = \GAC\Admin_UI::get_current_page( $paged_key );
        $offset    = ( $current - 1 ) * $per_page;

        $total_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$alerts_table}" );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, title, status, created_at
                 FROM {$alerts_table}
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ),
            ARRAY_A
        );

        echo '<div class="gac-card" style="margin-top:0;">';
        echo '<h3 style="margin-top:0;">' . esc_html__( 'Relatórios de Alertas', 'gac' ) . '</h3>';
        echo '<p class="gac-muted">' . esc_html__( 'Selecione um alerta para ver o relatório. A lista abaixo é paginada (10 por vez).', 'gac' ) . '</p>';

        if ( empty( $rows ) ) {
            echo '<p class="gac-muted">' . esc_html__( 'Nenhum alerta encontrado.', 'gac' ) . '</p>';
            echo \GAC\Admin_UI::render_pagination_html( $total_items, $paged_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</div>';
            return;
        }

        $base_url = admin_url( 'admin.php?page=gac-manager-reports&gac_tab=report' );

        echo '<table class="widefat fixed striped" style="margin-top:8px;">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'ID', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Título', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Status', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Criado em', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Relatório', 'gac' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $rows as $r ) {
            $id = isset( $r['id'] ) ? absint( $r['id'] ) : 0;
            $title = isset( $r['title'] ) ? (string) $r['title'] : '';
            $status = isset( $r['status'] ) ? (string) $r['status'] : '';
            $created = isset( $r['created_at'] ) ? (string) $r['created_at'] : '';
            $created_fmt = $created ? mysql2date( 'd/m/Y H:i', $created ) : '—';

            $report_url = add_query_arg(
                array(
                    'gac_tab'   => 'report',
                    'alert_id'  => $id,
                    $paged_key  => $current,
                ),
                $base_url
            );

            echo '<tr>';
            echo '<td>' . esc_html( (string) $id ) . '</td>';
            echo '<td>' . esc_html( $title ) . '</td>';
            echo '<td>' . esc_html( $status ) . '</td>';
            echo '<td>' . esc_html( $created_fmt ) . '</td>';
            echo '<td><a class="button" href="' . esc_url( $report_url ) . '">' . esc_html__( 'Ver', 'gac' ) . '</a></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo \GAC\Admin_UI::render_pagination_html( $total_items, $paged_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</div>';

        // Mantém o relatório detalhado existente (abaixo) se alert_id estiver selecionado.
    }


    protected function render_exports_tab() {
        global $wpdb;

        $professionals = get_users(
            array(
                'role__in'   => array( Professionals_Controller::ROLE ),
                'orderby'    => 'display_name',
                'order'      => 'ASC',
                'number'     => 2000,
                'fields'     => array( 'ID', 'display_name', 'user_email' ),
            )
        );

        // Fallback: também considera quem tem meta _gac_profile_type = professional.
        $professionals_meta = get_users(
            array(
                'meta_key'   => '_gac_profile_type',
                'meta_value' => 'professional',
                'orderby'    => 'display_name',
                'order'      => 'ASC',
                'number'     => 2000,
                'fields'     => array( 'ID', 'display_name', 'user_email' ),
            )
        );

        $indexed = array();
        foreach ( $professionals as $u ) {
            $indexed[ (int) $u->ID ] = $u;
        }
        foreach ( $professionals_meta as $u ) {
            $indexed[ (int) $u->ID ] = $u;
        }
        $professionals = array_values( $indexed );

        $instructions_table = $wpdb->prefix . 'gac_instructions';
        $instructions       = $wpdb->get_results( "SELECT id, title FROM {$instructions_table} ORDER BY id DESC LIMIT 200" );
        ?>
        <h2><?php esc_html_e( 'Exportação CSV', 'gac' ); ?></h2>

        <h3><?php esc_html_e( 'Exportar por profissional', 'gac' ); ?></h3>
        <p><?php esc_html_e( 'Gera um CSV com todas as instruções pendentes e concluídas para um profissional específico.', 'gac' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gac_export_by_tech', 'gac_export_by_tech_nonce' ); ?>
            <input type="hidden" name="action" value="gac_export_by_tech" />
            <p>
                <label for="gac_export_user_id"><?php esc_html_e( 'Profissional', 'gac' ); ?></label><br />
                <select name="gac_export_user_id" id="gac_export_user_id" required>
                    <option value=""><?php esc_html_e( 'Selecione...', 'gac' ); ?></option>
                    <?php foreach ( $professionals as $u ) : ?>
                        <option value="<?php echo esc_attr( (string) $u->ID ); ?>">
                            <?php echo esc_html( $u->display_name . ' (' . $u->user_email . ')' ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e( 'Baixar CSV por profissional', 'gac' ); ?>
                </button>
            </p>
        </form>

        <hr />

        <h3><?php esc_html_e( 'Exportar por instrução', 'gac' ); ?></h3>
        <p><?php esc_html_e( 'Gera um CSV com todos os profissionais e o status (pendente/concluído) para uma instrução específica.', 'gac' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gac_export_by_instruction', 'gac_export_by_instruction_nonce' ); ?>
            <input type="hidden" name="action" value="gac_export_by_instruction" />
            <p>
                <label for="gac_export_instruction_id"><?php esc_html_e( 'Instrução', 'gac' ); ?></label><br />
                <select name="gac_export_instruction_id" id="gac_export_instruction_id" required>
                    <option value=""><?php esc_html_e( 'Selecione...', 'gac' ); ?></option>
                    <?php if ( ! empty( $instructions ) ) : ?>
                        <?php foreach ( $instructions as $ins ) : ?>
                            <option value="<?php echo esc_attr( (string) $ins->id ); ?>">
                                <?php echo esc_html( $ins->title . ' (#' . $ins->id . ')' ); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </p>
            <p>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e( 'Baixar CSV por instrução', 'gac' ); ?>
                </button>
            </p>
        </form>
        <?php
    }

    /**
     * Exporta CSV por profissional.
     */
    public function handle_export_by_tech() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para exportar relatórios.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_export_by_tech_nonce'] ) || ! wp_verify_nonce( $_POST['gac_export_by_tech_nonce'], 'gac_export_by_tech' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $user_id = isset( $_POST['gac_export_user_id'] ) ? (int) $_POST['gac_export_user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $user_id <= 0 ) {
            wp_die( esc_html__( 'Usuário inválido.', 'gac' ) );
        }

        global $wpdb;

        $user = get_user_by( 'id', $user_id );
        if ( ! $user ) {
            wp_die( esc_html__( 'Usuário não encontrado.', 'gac' ) );
        }

        $prog_table  = $wpdb->prefix . 'gac_user_progress';
        $instr_table = $wpdb->prefix . 'gac_instructions';

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT i.id AS instruction_id, i.title AS instruction_title, p.status, p.updated_at
                FROM {$instr_table} i
                LEFT JOIN {$prog_table} p
                    ON p.instruction_id = i.id
                    AND p.user_id = %d
                ORDER BY i.title ASC
                ",
                $user_id
            ),
            ARRAY_A
        );

        $filename = 'gac-instrucoes-usuario-' . $user_id . '-' . date_i18n( 'Ymd-His' ) . '.csv';

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $filename );

        $output = fopen( 'php://output', 'w' );

        fputcsv(
            $output,
            array(
                'user_id',
                'user_name',
                'user_email',
                'instruction_id',
                'instruction_title',
                'status',
                'updated_at',
            )
        );

        foreach ( $rows as $row ) {
            fputcsv(
                $output,
                array(
                    $user_id,
                    $user->display_name,
                    $user->user_email,
                    $row['instruction_id'],
                    $row['instruction_title'],
                    $row['status'] ? $row['status'] : 'pending',
                    $row['updated_at'],
                )
            );
        }

        fclose( $output );
        exit;
    }

    /**
     * Exporta CSV por instrução.
     */
    public function handle_export_by_instruction() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para exportar relatórios.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_export_by_instruction_nonce'] ) || ! wp_verify_nonce( $_POST['gac_export_by_instruction_nonce'], 'gac_export_by_instruction' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $instruction_id = isset( $_POST['gac_export_instruction_id'] ) ? (int) $_POST['gac_export_instruction_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $instruction_id <= 0 ) {
            wp_die( esc_html__( 'Instrução inválida.', 'gac' ) );
        }

        global $wpdb;

        $instr_table = $wpdb->prefix . 'gac_instructions';
        $prog_table  = $wpdb->prefix . 'gac_user_progress';
        $user_table  = $wpdb->users;
        $meta_table  = $wpdb->usermeta;

        $instruction = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$instr_table} WHERE id = %d",
                $instruction_id
            )
        );

        if ( ! $instruction ) {
            wp_die( esc_html__( 'Instrução não encontrada.', 'gac' ) );
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT
                    u.ID AS user_id,
                    u.display_name,
                    u.user_email,
                    umeta.meta_value AS level,
                    COALESCE(p.status, 'pending') AS status,
                    p.updated_at
                FROM {$user_table} u
                INNER JOIN {$meta_table} umeta
                    ON umeta.user_id = u.ID
                    AND umeta.meta_key = '_gac_level'
                LEFT JOIN {$prog_table} p
                    ON p.user_id = u.ID
                    AND p.instruction_id = %d
                ORDER BY u.display_name ASC
                ",
                $instruction_id
            ),
            ARRAY_A
        );

        $filename = 'gac-usuarios-instrucao-' . $instruction_id . '-' . date_i18n( 'Ymd-His' ) . '.csv';

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $filename );

        $output = fopen( 'php://output', 'w' );

        fputcsv(
            $output,
            array(
                'instruction_id',
                'instruction_title',
                'user_id',
                'user_name',
                'user_email',
                'level',
                'status',
                'updated_at',
            )
        );

        foreach ( $rows as $row ) {
            fputcsv(
                $output,
                array(
                    $instruction_id,
                    $instruction->title,
                    $row['user_id'],
                    $row['display_name'],
                    $row['user_email'],
                    $row['level'],
                    $row['status'],
                    $row['updated_at'],
                )
            );
        }

        fclose( $output );
        exit;
    }

    /**
     * Renderiza paginação simples.
     */
    protected function render_pagination( $current_page, $total_pages, $page_slug, $tab, $extra_args = array() ) {
        if ( $total_pages <= 1 ) {
            return;
        }

        $current_page = (int) $current_page;
        $total_pages  = (int) $total_pages;

        echo '<div class="tablenav"><div class="tablenav-pages">';

        $base_args = array(
            'page'    => $page_slug,
            'gac_tab' => $tab,
        );

        if ( ! empty( $extra_args ) && is_array( $extra_args ) ) {
            foreach ( $extra_args as $key => $value ) {
                if ( '' !== $value && null !== $value ) {
                    $base_args[ $key ] = $value;
                }
            }
        }

        // Primeira.
        if ( $current_page > 1 ) {
            $first_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => 1,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo '<a class="first-page button" href="' . esc_url( $first_url ) . '">&laquo;</a> ';
        }

        // Anterior.
        if ( $current_page > 1 ) {
            $prev_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => $current_page - 1,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo '<a class="prev-page button" href="' . esc_url( $prev_url ) . '">&lsaquo;</a> ';
        }

        echo '<span class="pagination-links">';
        printf(
            /* translators: 1: current page, 2: total pages */
            esc_html__( 'Página %1$d de %2$d', 'gac' ),
            $current_page,
            $total_pages
        );
        echo '</span>';

        // Próxima.
        if ( $current_page < $total_pages ) {
            $next_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => $current_page + 1,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo ' <a class="next-page button" href="' . esc_url( $next_url ) . '">&rsaquo;</a>';
        }

        // Última.
        if ( $current_page < $total_pages ) {
            $last_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => $total_pages,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo ' <a class="last-page button" href="' . esc_url( $last_url ) . '">&raquo;</a>';
        }

        echo '</div></div>';
    }
}

