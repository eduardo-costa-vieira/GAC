<?php
/**
 * Painel do Profissional (wp-admin).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Professional_Panel {

    public function __construct() {
        add_action( 'admin_post_gac_change_password', array( $this, 'handle_change_password' ) );
    }

    /**
     * Renderiza a página do painel do profissional.
     *
     * @return void
     */
    public function render_page() {
        $user_id = get_current_user_id();

        if ( ! $user_id || ! function_exists( 'gac_is_professional' ) || ! \gac_is_professional( $user_id ) ) {
            echo '<div class="wrap"><h1>' . esc_html__( 'Meu Painel de Capacitação', 'gac' ) . '</h1><p>' . esc_html__( 'Este painel é exclusivo para Profissionais GAC.', 'gac' ) . '</p></div>';
            return;
        }

        $must_change = (bool) get_user_meta( (int) $user_id, '_gac_force_pw_reset', true );

        // Registra acesso do profissional (para o painel de Acessos do gestor).
        if ( class_exists( '\\GAC\\Access_Alerts' ) ) {
            $aa_access = new \GAC\Access_Alerts();
            if ( method_exists( $aa_access, 'record_access' ) ) {
                $aa_access->record_access( (int) $user_id );
            }
        }


        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'feedbacks';
        if ( $must_change ) {
            $tab = 'senha';
        }


        $tabs = array(
            'feedbacks' => array(
                'label' => __( 'Meus Feedbacks', 'gac' ),
                'icon'  => 'dashicons-format-status',
            ),
            'medalhas'  => array(
                'label' => __( 'Gamificação', 'gac' ),
                'icon'  => '',
            ),
            'posts'     => array(
                'label' => __( 'Minhas Contribuições', 'gac' ),
                'icon'  => '',
            ),
            'instrucoes' => array(
                'label' => __( 'Instruções', 'gac' ),
                'icon'  => 'dashicons-welcome-learn-more',
            ),
            'senha'     => array(
                'label' => __( 'Trocar Senha', 'gac' ),
                'icon'  => 'dashicons-lock',
            ),
        );

        if ( $must_change ) {
            // Força a troca de senha antes de qualquer outra ação.
            $tabs = array(
                'senha' => $tabs['senha'],
            );
        }

        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = key( $tabs );
        }

        $user = wp_get_current_user();

        echo '<div class="wrap gac-admin-dashboard-body gac-ui gac-professional-page">';
        echo '<div class="container">';
        echo '<h2><span class="dashicons dashicons-welcome-learn-more" style="vertical-align:middle;margin-right:6px;"></span> ' . esc_html__( 'Meu Painel de Capacitação', 'gac' ) . '</h2>';
        echo '<p class="description">' . esc_html( sprintf( __( 'Olá, %s, seja bem vindo(a).', 'gac' ), $user->display_name ) ) . '</p>';

        // Alertas (manuais e automáticos) - aparece 1x e dispensa com OK.
        if ( class_exists( '\\GAC\\Access_Alerts' ) ) {
            $aa = new \GAC\Access_Alerts();
            echo $aa->render_user_alerts_html( (int) $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }


        if ( isset( $_GET['gac_pw_changed'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Senha alterada com sucesso.', 'gac' ) . '</p></div>';
        }

        if ( $must_change ) {
            echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Atenção:', 'gac' ) . '</strong> ' . esc_html__( 'por segurança, você precisa trocar sua senha no primeiro acesso.', 'gac' ) . '</p></div>';
        }

        // Tabs.
        echo '<div class="nav-tab-wrapper" role="tablist" aria-label="' . esc_attr__( 'Abas do painel do profissional', 'gac' ) . '">';
        foreach ( $tabs as $key => $cfg ) {
            $active = ( $key === $tab ) ? ' nav-tab-active' : '';
            $url    = add_query_arg(
                array(
                    'page' => 'gac-professional-panel',
                    'tab'  => $key,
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
// Content.
        if ( 'senha' === $tab ) {
            $this->render_password_tab();
        } elseif ( 'feedbacks' === $tab ) {
            $this->render_feedbacks_tab( $user_id );
        } elseif ( 'medalhas' === $tab ) {
            $this->render_medalhas_tab( $user_id );
        } elseif ( 'instrucoes' === $tab ) {
            $this->render_instrucoes_tab( $user_id );
        } else {
            $this->render_posts_tab( $user_id );
        }

        echo '</div>'; // .gac-panel
        echo '</div></div></div></div>';
    }

    /**
     * Aba de troca de senha.
     *
     * @return void
     */
    protected function render_password_tab() {
        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Trocar senha', 'gac' ) . '</h2>';
        echo '<p class="description">' . esc_html__( 'Informe sua senha atual e defina uma nova senha.', 'gac' ) . '</p>';

        if ( isset( $_GET['gac_pw_error'] ) ) {
            $err = sanitize_text_field( wp_unslash( $_GET['gac_pw_error'] ) );
            echo '<div class="notice notice-error"><p>' . esc_html( $this->password_error_message( $err ) ) . '</p></div>';
        }

        echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=gac-professional-panel&tab=instrucoes' ) ) . '">';
        wp_nonce_field( 'gac_change_password', 'gac_change_password_nonce' );
        echo '<input type="hidden" name="action" value="gac_change_password" />';

        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="gac_current_password">' . esc_html__( 'Senha atual', 'gac' ) . '</label></th><td><input type="password" name="gac_current_password" id="gac_current_password" class="regular-text" autocomplete="current-password" required></td></tr>';
        echo '<tr><th><label for="gac_new_password">' . esc_html__( 'Nova senha', 'gac' ) . '</label></th><td><input type="password" name="gac_new_password" id="gac_new_password" class="regular-text" autocomplete="new-password" required></td></tr>';
        echo '<tr><th><label for="gac_new_password2">' . esc_html__( 'Confirmar nova senha', 'gac' ) . '</label></th><td><input type="password" name="gac_new_password2" id="gac_new_password2" class="regular-text" autocomplete="new-password" required></td></tr>';
        echo '</tbody></table>';

        submit_button( __( 'Salvar nova senha', 'gac' ) );
        echo '</form>';
        echo '</div>'; // .gac-panel
        echo '</div></div></div></div>';
    }

    /**
     * Handler de troca de senha.
     *
     * @return void
     */
    public function handle_change_password() {
        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( wp_login_url() );
            exit;
        }

        $user_id = get_current_user_id();

        if ( ! function_exists( 'gac_is_professional' ) || ! \gac_is_professional( $user_id ) ) {
            wp_die( esc_html__( 'Sem permissão.', 'gac' ) );
        }

        $nonce = isset( $_POST['gac_change_password_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_change_password_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gac_change_password' ) ) {
            wp_die( esc_html__( 'Nonce inválido.', 'gac' ) );
        }

        $current = isset( $_POST['gac_current_password'] ) ? (string) wp_unslash( $_POST['gac_current_password'] ) : '';
        $new1    = isset( $_POST['gac_new_password'] ) ? (string) wp_unslash( $_POST['gac_new_password'] ) : '';
        $new2    = isset( $_POST['gac_new_password2'] ) ? (string) wp_unslash( $_POST['gac_new_password2'] ) : '';

        if ( '' === $current || '' === $new1 || '' === $new2 ) {
            wp_safe_redirect( add_query_arg( 'gac_pw_error', 'missing', admin_url( 'admin.php?page=gac-professional-panel-panel&tab=senha' ) ) );
            exit;
        }

        if ( $new1 !== $new2 ) {
            wp_safe_redirect( add_query_arg( 'gac_pw_error', 'mismatch', admin_url( 'admin.php?page=gac-professional-panel-panel&tab=senha' ) ) );
            exit;
        }

        if ( strlen( $new1 ) < 8 ) {
            wp_safe_redirect( add_query_arg( 'gac_pw_error', 'weak', admin_url( 'admin.php?page=gac-professional-panel-panel&tab=senha' ) ) );
            exit;
        }

        $user = get_user_by( 'id', (int) $user_id );
        if ( ! ( $user instanceof \WP_User ) ) {
            wp_safe_redirect( add_query_arg( 'gac_pw_error', 'user', admin_url( 'admin.php?page=gac-professional-panel-panel&tab=senha' ) ) );
            exit;
        }

        if ( ! wp_check_password( $current, $user->user_pass, $user_id ) ) {
            wp_safe_redirect( add_query_arg( 'gac_pw_error', 'current', admin_url( 'admin.php?page=gac-professional-panel-panel&tab=senha' ) ) );
            exit;
        }

        wp_set_password( $new1, (int) $user_id );

        delete_user_meta( (int) $user_id, '_gac_force_pw_reset' );

        // Re-autentica para não derrubar a sessão após wp_set_password().
        wp_set_current_user( (int) $user_id );
        wp_set_auth_cookie( (int) $user_id, true );

        if ( class_exists( '\\GAC\\Logger' ) ) {
            Logger::log( 'auth', 'Profissional trocou a senha', array( 'user_id' => (int) $user_id ) );
        }

        wp_safe_redirect( add_query_arg( 'gac_pw_changed', '1', admin_url( 'admin.php?page=gac-professional-panel-panel' ) ) );
        exit;
    }

    /**
     * Mensagens amigáveis de erro.
     *
     * @param string $code Code.
     * @return string
     */
    protected function password_error_message( $code ) {
        $map = array(
            'missing'   => __( 'Preencha todos os campos.', 'gac' ),
            'mismatch'  => __( 'As senhas não conferem.', 'gac' ),
            'weak'      => __( 'A nova senha deve ter pelo menos 8 caracteres.', 'gac' ),
            'current'   => __( 'A senha atual está incorreta.', 'gac' ),
            'user'      => __( 'Usuário inválido.', 'gac' ),
        );

        return isset( $map[ $code ] ) ? $map[ $code ] : __( 'Não foi possível trocar a senha.', 'gac' );
    }

    /* ---- abas existentes (feedbacks, medalhas, posts) ---- */

    protected function render_feedbacks_tab( $user_id ) {
    if ( ! class_exists( '\GAC\FeedbackUI' ) ) {
        echo '<div class="gac-card"><p>' . esc_html__( 'Módulo de feedback indisponível.', 'gac' ) . '</p></div>';
        return;
    }

    echo '<div class="gac-card">';

    $ui = new FeedbackUI();
    echo $ui->render_feedbacks();

    echo '</div>';
}

    protected function render_medalhas_tab( $user_id ) {
    global $wpdb;

    $year = isset( $_GET['gac_year'] ) ? absint( $_GET['gac_year'] ) : (int) gmdate( 'Y' );
    if ( $year < 2000 || $year > (int) gmdate( 'Y' ) + 1 ) {
        $year = (int) gmdate( 'Y' );
    }

    $years = array( 2025, 2026, 2027, 2028 );
echo '<div class="gac-panel__header">';
    echo '<h2 class="gac-panel-title">' . esc_html__( 'Gamificação', 'gac' ) . '</h2>';
    echo '<p class="gac-subtitle">' . esc_html__( 'Acompanhe suas medalhas mês a mês.', 'gac' ) . '</p>';

    echo '<form method="get" class="gac-year-form">';
    echo '<input type="hidden" name="page" value="gac-professional-panel" />';
    echo '<input type="hidden" name="tab" value="medalhas" />';
    echo '<label class="gac-year-label" for="gac_year_select">' . esc_html__( 'Ano:', 'gac' ) . '</label>';
    echo '<select id="gac_year_select" class="gac-year-select" name="gac_year" onchange="this.form.submit()">';
    foreach ( $years as $y ) {
        echo '<option value="' . esc_attr( (string) $y ) . '"' . selected( $year, $y, false ) . '>' . esc_html( (string) $y ) . '</option>';
    }
    echo '</select>';
    echo '</form>';
    echo '</div>';

    echo '<div class="gac-panel__content">';

    // Feedback counts by month for selected year (tabela de feedbacks).
    $months_feedback = array();
    $fb_table        = $wpdb->prefix . 'gac_feedbacks';

    $rows_fb = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT MONTH(created_at) AS m, COUNT(*) AS c
             FROM {$fb_table}
             WHERE user_id = %d AND medal_candidate = 1 AND YEAR(created_at) = %d
             GROUP BY MONTH(created_at)",
            (int) $user_id,
            (int) $year
        )
    );

    if ( is_array( $rows_fb ) ) {
        foreach ( $rows_fb as $r ) {
            $m = isset( $r->m ) ? (int) $r->m : 0;
            if ( $m >= 1 && $m <= 12 ) {
                $months_feedback[ $m ] = (int) $r->c;
            }
        }
    }

    // Contribuições por mês (tabela de contribuições).
    $months_contrib = array();
    $ct_table       = $wpdb->prefix . 'gac_contributions';

    $rows_ct = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT MONTH(created_at) AS m, COUNT(*) AS c
             FROM {$ct_table}
             WHERE user_id = %d AND YEAR(created_at) = %d
             GROUP BY MONTH(created_at)",
            (int) $user_id,
            (int) $year
        )
    );

    if ( is_array( $rows_ct ) ) {
        foreach ( $rows_ct as $r ) {
            $m = isset( $r->m ) ? (int) $r->m : 0;
            if ( $m >= 1 && $m <= 12 ) {
                $months_contrib[ $m ] = (int) $r->c;
            }
        }
    }

    $has_any = ! empty( $months_feedback ) || ! empty( $months_contrib );
    // Mesmo sem dados, exibimos a grade (ícones cinza + zeros) para facilitar validação.
$thr_fb = class_exists( '\\GAC\\Gamification' ) ? \GAC\Gamification::get_thresholds( 'feedback' ) : array();
    $thr_ct = class_exists( '\\GAC\\Gamification' ) ? \GAC\Gamification::get_thresholds( 'contribution' ) : array();

    $total_fb = 0;
    $total_ct = 0;

    
    // Barra superior (totais + legenda) e grade de meses.
    $total_year = $total_fb + $total_ct;

    echo '<div class="gac-gamification-topbar">';
    echo '<div class="gac-gamification-topbar__left">';
    echo '<div class="gac-gamification-topbar__total">' . esc_html__( 'Total anual:', 'gac' ) . ' <strong>' . esc_html( (string) $total_year ) . '</strong></div>';
    echo '</div>';

    echo '<div class="gac-gamification-topbar__right">';
    echo '<div class="gac-gamification-topbar__metric">' . esc_html__( 'Feedback:', 'gac' ) . ' <strong>' . esc_html( (string) $total_fb ) . '</strong></div>';
    echo '<div class="gac-gamification-topbar__metric">' . esc_html__( 'Contribuição:', 'gac' ) . ' <strong>' . esc_html( (string) $total_ct ) . '</strong></div>';
    echo '</div>';

    echo '<a class="gac-help-link gac-help-link--corner" target="_blank" rel="noopener noreferrer" href="' . esc_url( admin_url( 'admin.php?page=gac-gamification-help-professional' ) ) . '" aria-label="' . esc_attr__( 'Ajuda sobre medalhas', 'gac' ) . '">ℹ️</a>';
    echo '</div>';

    echo '<div class="gac-gamification-legend-row">';
    echo '<span class="gac-info-icon" aria-hidden="true">ℹ️</span> ';
    echo '<span>' . esc_html__( 'Medalhas cinzas indicam que você ainda não atingiu a faixa naquele mês.', 'gac' ) . '</span>';
    echo '</div>';

    echo '<div class="gac-month-grid">';

    for ( $m = 1; $m <= 12; $m++ ) {
        $feedback_count = isset( $months_feedback[ $m ] ) ? (int) $months_feedback[ $m ] : 0;
        $contrib_count  = isset( $months_contrib[ $m ] ) ? (int) $months_contrib[ $m ] : 0;

        $ym         = sprintf( '%04d-%02d', $year, $m );
        $month_name = date_i18n( 'F', strtotime( $ym . '-01' ) );

        $fb_type = $this->get_medal_type_by_count( $feedback_count, $thr_fb );
        $ct_type = $this->get_medal_type_by_count( $contrib_count, $thr_ct );

        $url_fb = add_query_arg(
            array(
                'page'          => 'gac-professional-panel',
                'tab'           => 'feedbacks',
                'gac_fb_month'  => $ym,
                'gac_fb_source' => 'feedback',
            ),
            admin_url( 'admin.php' )
        );

        $url_ct = add_query_arg(
            array(
                'page'         => 'gac-professional-panel',
                'tab'          => 'posts',
                'gac_ct_month' => $ym,
            ),
            admin_url( 'admin.php' )
        );

        echo '<div class="gac-month">';
        echo '<h3>' . esc_html( ucfirst( $month_name ) ) . '</h3>';

        echo '<div class="gac-month-items">';

        echo '<a class="gac-card-link" href="' . esc_url( $url_fb ) . '">';
        echo '<div class="gac-month-item">';
        echo '<span class="gac-medal-icon gac-medal-icon--feedback gac-medal-type-' . esc_attr( $fb_type ) . '" aria-hidden="true">'
            . '<svg viewBox="0 0 64 64" class="gac-medal-svg" focusable="false" aria-hidden="true">'
            . '<path d="M20 6 L32 20 L44 6" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<circle cx="32" cy="40" r="18" fill="none" stroke="currentColor" stroke-width="4"/>'
            . '<circle cx="32" cy="40" r="10" fill="none" stroke="currentColor" stroke-width="4"/>'
            . '</svg>'
            . '</span>';
        echo '<div class="gac-month-item__meta">';
        echo '<div class="gac-month-item__label">' . esc_html__( 'Feedback', 'gac' ) . '</div>';
        echo '<div class="gac-month-item__value">' . esc_html( (string) min( 999, $feedback_count ) ) . '</div>';
        echo '</div>';
        echo '</div>';
        echo '</a>';

        echo '<a class="gac-card-link" href="' . esc_url( $url_ct ) . '">';
        echo '<div class="gac-month-item">';
        echo '<span class="gac-medal-icon gac-medal-icon--contribution gac-medal-type-' . esc_attr( $ct_type ) . '" aria-hidden="true">'
            . '<svg viewBox="0 0 64 64" class="gac-medal-svg" focusable="false" aria-hidden="true">'
            . '<path d="M20 6 L32 20 L44 6" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<path d="M32 24 L50 40 L32 56 L14 40 Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/>'
            . '<path d="M32 32 L42 40 L32 48 L22 40 Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/>'
            . '</svg>'
            . '</span>';
        echo '<div class="gac-month-item__meta">';
        echo '<div class="gac-month-item__label">' . esc_html__( 'Contribuição', 'gac' ) . '</div>';
        echo '<div class="gac-month-item__value">' . esc_html( (string) min( 999, $contrib_count ) ) . '</div>';
        echo '</div>';
        echo '</div>';
        echo '</a>';

        echo '</div>';
        echo '</div>';
    }

    echo '</div>';


    $total_year = $total_fb + $total_ct;

    echo '</div>'; // content
}



    public function render_instrucoes_tab( $user_id ) {
        // Carrega o módulo de workflow de instruções, caso ainda não esteja carregado.
        if ( ! class_exists( '\\GAC\\Instruction_Review' ) && file_exists( __DIR__ . '/class-instruction-review.php' ) ) {
            require_once __DIR__ . '/class-instruction-review.php';
        }
        if ( ! class_exists( '\\GAC\\Instruction_Review' ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Módulo de instruções indisponível.', 'gac' ) . '</p></div>';
            return;
        }

        
        $nonce = wp_create_nonce( \GAC\Instruction_Review::NONCE_ACTION_PRO );

        // Processa ações via POST ANTES de qualquer saída (evita falhas de redirect).
        if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['gac_action'] ) ) {
            $action = sanitize_key( wp_unslash( $_POST['gac_action'] ) );
            $n = isset( $_POST['_gac_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_gac_nonce'] ) ) : '';
            if ( ! wp_verify_nonce( $n, \GAC\Instruction_Review::NONCE_ACTION_PRO ) ) {
                wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
            }

            if ( 'create_new' === $action ) {
                $title = isset( $_POST['gac_title'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_title'] ) ) : '';
                if ( '' === $title ) {
                    $title = __( 'Nova instrução', 'gac' );
                }

                $post_id = wp_insert_post(
                    array(
                        'post_title'   => $title,
                        'post_content' => '',
                        'post_status'  => 'draft',
                        'post_type'    => 'post',
                        'post_author'  => get_current_user_id(),
                    ),
                    true
                );

                if ( is_wp_error( $post_id ) ) {
                    wp_die( esc_html( $post_id->get_error_message() ) );
                }

                update_post_meta( (int) $post_id, '_gac_is_instruction', '1' );

                wp_safe_redirect(
                    add_query_arg(
                        array(
                            'page'       => 'gac-professional-panel',
                            'tab'        => 'instrucoes',
                            'edit_draft' => (int) $post_id,
                            'created'    => 1,
                        ),
                        admin_url( 'admin.php' )
                    )
                );
                exit;
            }

            if ( 'create_from' === $action ) {
                $original_id = isset( $_POST['original_id'] ) ? absint( $_POST['original_id'] ) : 0;
                if ( ! $original_id ) {
                    wp_die( esc_html__( 'Post inválido.', 'gac' ) );
                }

                $draft_id = \GAC\Instruction_Review::create_linked_draft( (int) $original_id );
                if ( $draft_id <= 0 ) {
                    wp_die( esc_html__( 'Falha ao criar rascunho.', 'gac' ) );
                }

                update_post_meta( $draft_id, '_gac_submitted_by', get_current_user_id() );
                update_post_meta( $draft_id, '_gac_submitted_at', current_time( 'mysql' ) );

                wp_safe_redirect(
                    add_query_arg(
                        array(
                            'page'       => 'gac-professional-panel',
                            'tab'        => 'instrucoes',
                            'edit_draft' => (int) $draft_id,
                            'created'    => 1,
                        ),
                        admin_url( 'admin.php' )
                    )
                );
                exit;
            }
        }

echo '<div class="gac-card">';
        echo '<h3 style="margin-top:0;">' . esc_html__( 'Instruções (Rascunhos e Validação)', 'gac' ) . '</h3>';
        echo '<p class="gac-muted">' . esc_html__( 'Crie uma nova instrução ou selecione uma instrução publicada para sugerir alterações. Ao enviar, o gestor valida antes de publicar.', 'gac' ) . '</p>';

        if ( isset( $_GET['created'] ) ) {
            echo '<div class="notice notice-success"><p>' . esc_html__( 'Rascunho criado.', 'gac' ) . '</p></div>';
        } elseif ( isset( $_GET['saved'] ) ) {
            echo '<div class="notice notice-success"><p>' . esc_html__( 'Rascunho salvo.', 'gac' ) . '</p></div>';
        } elseif ( isset( $_GET['submitted'] ) ) {
            echo '<div class="notice notice-success"><p>' . esc_html__( 'Enviado para validação do gestor.', 'gac' ) . '</p></div>';
        }

        $nonce = wp_create_nonce( \GAC\Instruction_Review::NONCE_ACTION_PRO );
// Handle create_from (GET) to create linked draft then redirect to edit.
        if ( isset( $_GET['create_from'] ) ) {
            $orig = absint( $_GET['create_from'] );
            if ( $orig > 0 && current_user_can( 'edit_posts' ) ) {
                $draft_id = \GAC\Instruction_Review::create_linked_draft( $orig );
                if ( $draft_id > 0 ) {
                    wp_safe_redirect( add_query_arg( [ 'page' => 'gac-professional-panel', 'tab' => 'instrucoes', 'edit_draft' => $draft_id, 'created' => 1 ], admin_url( 'admin.php' ) ) );
                    exit;
                }
            }
        }

        
        // Create new draft.
        echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=gac-professional-panel&tab=instrucoes' ) ) . '" style="margin-top:10px;">';
        echo '<input type="hidden" name="gac_action" value="create_new" />';
        echo '<input type="hidden" name="_gac_nonce" value="' . esc_attr( $nonce ) . '" />';
        echo '<label class="gac-label" for="gac_title_new">' . esc_html__( 'Título da nova instrução', 'gac' ) . '</label><br />';
        echo '<input class="regular-text" style="width:100%;max-width:520px;" id="gac_title_new" name="gac_title" type="text" value="" /> ';
        echo '<button type="submit" class="button button-primary" style="margin-top:8px;">' . esc_html__( 'Criar rascunho', 'gac' ) . '</button>';
        echo '</form>';

        
        // Buscar instrução publicada (apenas posts publicados). Você pode buscar por título ou por ID.
        $search   = isset( $_GET['gac_instr_search'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_instr_search'] ) ) : '';
        $instr_id = isset( $_GET['gac_instr_id'] ) ? absint( $_GET['gac_instr_id'] ) : 0;

        echo '<hr style="margin:16px 0;" />';
        echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
        echo '<input type="hidden" name="page" value="gac-professional-panel" />';
        echo '<input type="hidden" name="tab" value="instrucoes" />';
        echo '<label class="gac-label" for="gac_instr_search">' . esc_html__( 'Editar instrução existente (buscar por título)', 'gac' ) . '</label><br />';
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:6px;">';
        echo '<input class="regular-text" style="width:100%;max-width:160px;" id="gac_instr_id" name="gac_instr_id" type="number" min="1" placeholder="' . esc_attr__( 'ID (opcional)', 'gac' ) . '" value="' . esc_attr( $instr_id ? (string) $instr_id : '' ) . '" />';
        echo '<input class="regular-text" style="width:100%;max-width:520px;" id="gac_instr_search" name="gac_instr_search" type="text" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Ex: Impressoras e Papercut', 'gac' ) . '" />';
        echo '<button class="button" type="submit">' . esc_html__( 'Buscar', 'gac' ) . '</button>';
        echo '</div>';
        echo '</form>';

        $results = array();

        if ( $instr_id > 0 ) {
            $p = get_post( $instr_id );
            if ( $p && 'publish' === $p->post_status && 'post' === $p->post_type ) {
                $results[] = $p;
            }
        } elseif ( '' !== $search ) {
            $q = new \WP_Query(
                array(
                    'post_type'      => 'post',
                    'post_status'    => 'publish',
                    's'              => $search,
                    'posts_per_page' => 20,
                )
            );
            if ( $q->have_posts() ) {
                while ( $q->have_posts() ) {
                    $q->the_post();
                    $results[] = get_post( get_the_ID() );
                }
                wp_reset_postdata();
            }
        }

        if ( ( $instr_id > 0 || '' !== $search ) ) {
            if ( empty( $results ) ) {
                echo '<p class="gac-muted" style="margin-top:10px;">' . esc_html__( 'Nenhuma instrução encontrada.', 'gac' ) . '</p>';
            } else {
                echo '<ul style="margin-top:10px;">';
                foreach ( $results as $p ) {
                    if ( ! $p instanceof \WP_Post ) { continue; }
                    $create_nonce = wp_create_nonce( \GAC\Instruction_Review::NONCE_ACTION_PRO );
                    echo '<li style="margin:6px 0;">';
                    echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=gac-professional-panel&tab=instrucoes' ) ) . '" style="display:inline-block;margin-right:8px;">';
                    echo '<input type="hidden" name="gac_action" value="create_from" />';
                    echo '<input type="hidden" name="_gac_nonce" value="' . esc_attr( $create_nonce ) . '" />';
                    echo '<input type="hidden" name="original_id" value="' . esc_attr( (string) $p->ID ) . '" />';
                    echo '<button type="submit" class="button">' . esc_html__( 'Criar rascunho desta instrução', 'gac' ) . '</button>';
                    echo '</form>';
                    echo esc_html( $p->post_title );
                    echo '</li>';
                }
                echo '</ul>';
            }
        }
// Editor for a draft.
        $edit_draft = isset( $_GET['edit_draft'] ) ? absint( $_GET['edit_draft'] ) : 0;
        if ( $edit_draft > 0 ) {
            $post = get_post( $edit_draft );
            if ( $post && (int) $post->post_author === (int) $user_id && current_user_can( 'edit_post', $edit_draft ) ) {
                echo '<hr style="margin:16px 0;" />';
                echo '<h4 style="margin-top:0;">' . esc_html__( 'Editar rascunho', 'gac' ) . '</h4>';

                echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=gac-professional-panel&tab=instrucoes' ) ) . '">';
                echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $edit_draft ) . '" />';
                echo '<input type="hidden" name="_gac_nonce" value="' . esc_attr( $nonce ) . '" />';

                echo '<p><label class="gac-label" for="gac_title">' . esc_html__( 'Título', 'gac' ) . '</label><br />';
                echo '<input class="regular-text" style="width:100%;max-width:720px;" id="gac_title" name="gac_title" type="text" value="' . esc_attr( $post->post_title ) . '" /></p>';

                echo '<p><label class="gac-label" for="gac_content">' . esc_html__( 'Conteúdo', 'gac' ) . '</label><br />';
                echo '<textarea class="large-text" rows="10" id="gac_content" name="gac_content">' . esc_textarea( $post->post_content ) . '</textarea></p>';

                echo '<p style="display:flex;gap:8px;flex-wrap:wrap;">';
                echo '<button type="submit" name="action" value="gac_instruction_save" class="button">' . esc_html__( 'Salvar rascunho', 'gac' ) . '</button>';
                echo '<button type="submit" name="action" value="gac_instruction_submit" class="button button-primary">' . esc_html__( 'Enviar para validação', 'gac' ) . '</button>';
                echo '</p>';

                echo '</form>';
            }
        }

        echo '</div>'; // card
    }

function render_posts_tab( $user_id ) {
        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Minhas Contribuições', 'gac' ) . '</h2>';
        $ct_month = isset( $_GET['gac_ct_month'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['gac_ct_month'] ) ) : '';
        $ct_month = preg_replace( '/[^0-9\-]/', '', $ct_month );


                $include_ids = array();
        if ( $ct_month && preg_match( '/^\d{4}\-\d{2}$/', $ct_month ) ) {
            global $wpdb;
            $table = $wpdb->prefix . 'gac_contributions';
            $ym = str_replace( '-', '', $ct_month );
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT post_id FROM {$table} WHERE user_id = %d AND DATE_FORMAT(created_at,'%%Y%%m') = %s",
                    (int) $user_id,
                    (string) $ym
                )
            );
            if ( is_array( $ids ) ) {
                $include_ids = array_map( 'absint', $ids );
            }
        }

        $posts = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => array( 'draft', 'pending', 'publish' ),
                'author'         => (int) $user_id,
                'posts_per_page' => 50,
                'include'        => ! empty( $include_ids ) ? $include_ids : array(),
                'orderby'        => 'modified',
                'order'          => 'DESC',
            )
        );

        if ( empty( $posts ) ) {
            echo '<p>' . esc_html__( 'Nenhum post encontrado.', 'gac' ) . '</p>';
            echo '</div>';
            return;
        }

        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'Título', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Última atualização', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Status (GAC)', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Ações', 'gac' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $posts as $p ) {
            $pid = (int) $p->ID;

            $status = get_post_meta( $pid, '_gac_review_status', true );
            $status = $status ? (string) $status : '—';

            $edit_link = get_edit_post_link( $pid, 'raw' );

            echo '<tr>';
            echo '<td>' . esc_html( get_the_title( $pid ) ) . '</td>';
            echo '<td>' . esc_html( (string) $p->post_modified ) . '</td>';
            echo '<td>' . esc_html( $status ) . '</td>';
            echo '<td>';
            if ( $edit_link ) {
                echo '<a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Continuar edição', 'gac' ) . '</a>';
            } else {
                echo '—';
            }
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>'; // .gac-panel
        echo '</div></div></div></div>';
    }

    
    /**
     * Retorna o tipo de medalha (bronze/silver/gold/platinum/diamond/empty) com base em um contador e thresholds.
     *
     * @param int   $count Contagem do mês.
     * @param array $thr   Thresholds (bronze..diamond).
     * @return string
     */
    protected function get_medal_type_by_count( $count, $thr ) {
        $count = absint( $count );
        if ( ! is_array( $thr ) ) {
            $thr = array();
        }

        $bronze   = isset( $thr['bronze'] ) ? absint( $thr['bronze'] ) : 0;
        $silver   = isset( $thr['silver'] ) ? absint( $thr['silver'] ) : 0;
        $gold     = isset( $thr['gold'] ) ? absint( $thr['gold'] ) : 0;
        $platinum = isset( $thr['platinum'] ) ? absint( $thr['platinum'] ) : 0;
        $diamond  = isset( $thr['diamond'] ) ? absint( $thr['diamond'] ) : 0;

        if ( $diamond > 0 && $count >= $diamond ) {
            return 'diamond';
        }
        if ( $platinum > 0 && $count >= $platinum ) {
            return 'platinum';
        }
        if ( $gold > 0 && $count >= $gold ) {
            return 'gold';
        }
        if ( $silver > 0 && $count >= $silver ) {
            return 'silver';
        }
        if ( $bronze > 0 && $count >= $bronze ) {
            return 'bronze';
        }

        return 'empty';
    }

protected function human_medal_name( $type ) {
        $type = $type ? (string) $type : 'empty';

        $map = array(
            'empty'    => __( 'Sem medalha', 'gac' ),
            'none'     => __( 'Sem medalha', 'gac' ),
            'bronze'   => __( 'Bronze', 'gac' ),
            'silver'   => __( 'Prata', 'gac' ),
            'gold'     => __( 'Ouro', 'gac' ),
            'platinum' => __( 'Platina', 'gac' ),
            'diamond'  => __( 'Diamante', 'gac' ),
        );

        return isset( $map[ $type ] ) ? $map[ $type ] : $map['empty'];
    }

    protected function render_medal_icon( $type ) {
        $type = $type ? (string) $type : 'empty';
        $cls  = 'gac-medal-icon gac-medal-' . sanitize_html_class( $type );

        if ( 'empty' === $type || 'none' === $type ) {
            $cls .= ' gac-medal-empty';
        }

        $svg = '<svg class="' . esc_attr( $cls ) . '" viewBox="0 0 64 64" width="52" height="52" style="width:52px;height:52px;max-width:52px;max-height:52px;" aria-hidden="true" focusable="false">'
            . '<path d="M22 4h8l2 8 2-8h8l-6 20H28L22 4z" fill="none" stroke="currentColor" stroke-width="2"/>'
            . '<circle cx="32" cy="42" r="14" fill="none" stroke="currentColor" stroke-width="2"/>'
            . '<path d="M32 32l3 7 7 .6-5.5 4.3 1.8 6.8L32 47l-6.3 4.7 1.8-6.8L22 39.6l7-.6 3-7z" fill="none" stroke="currentColor" stroke-width="2"/>'
            . '</svg>';

        return $svg;
    }
}