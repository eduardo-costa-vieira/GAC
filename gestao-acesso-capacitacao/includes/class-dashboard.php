<?php
/**
 * Dashboard (shortcode) do Profissional.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Dashboard {

    public function __construct() {
        add_shortcode( 'gac_dashboard', array( $this, 'render_dashboard' ) );
    }

    /**
     * Shortcode: [gac_dashboard]
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    public function render_dashboard( $atts = array() ) {
        if ( ! is_user_logged_in() ) {
            return '<p>' . esc_html__( 'Você precisa estar logado.', 'gac' ) . '</p>';
        }

        $user_id = get_current_user_id();

        
        // Controle de janela (06:00–21:00) e rastreio de acesso (somente dentro do GAC).
        if ( class_exists( '\GAC\Access_Alerts' ) ) {
            $aa = new \GAC\Access_Alerts();
            if ( ! $aa->is_within_window() ) {
                if ( $aa->is_after_end() ) {
                    wp_logout();
                }
                return '<div class="gac-card"><p>' . esc_html__( 'O GAC está disponível apenas entre 06:00 e 21:00.', 'gac' ) . '</p></div>';
            }
            $aa->record_access( (int) $user_id );
        }
$tab = isset( $_GET['gac_tab'] ) ? sanitize_key( wp_unslash( $_GET['gac_tab'] ) ) : 'overview';

        $tabs = array(
            'overview'  => __( 'Visão Geral', 'gac' ),
            'feedbacks' => __( 'Meus Feedbacks', 'gac' ),
            'gami'      => __( 'Gamificação', 'gac' ),
            'contrib'   => __( 'Minhas Contribuições', 'gac' ),
                    );

        ob_start();

        echo '<div class="gac-wrap gac-ui">';
                        // Alertas (manuais e automáticos) - aparece 1x e dispensa com OK.
        if ( class_exists( '\GAC\Access_Alerts' ) ) {
            $aa = new \GAC\Access_Alerts();
            echo $aa->render_user_alerts_html( (int) $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        echo '<div class="gac-tabs">';
        foreach ( $tabs as $key => $label ) {
            $url    = add_query_arg( 'gac_tab', $key );
            $active = ( $key === $tab ) ? ' active' : '';
            echo '<a class="tab-button' . esc_attr( $active ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</div>';

        echo '<div class="gac-card">';

        switch ( $tab ) {
            case 'overview':
                $this->render_summary( $user_id );
                break;

            case 'gami':
                $this->render_gamification( $user_id );
                break;

            case 'contrib':
                $this->render_contributions( $user_id );
                break;

                        case 'feedbacks':
            default:
                $this->render_feedbacks();
                break;
        }

        echo '</div>';
        echo '</div>';

        return ob_get_clean();
    }

    private function render_summary( $user_id ) {
        if ( ! class_exists( '\\GAC\\Progress' ) ) {
            return;
        }

        $items = Progress::get_user_progress( (int) $user_id );
        if ( ! is_array( $items ) ) {
            $items = array();
        }

        $total        = count( $items );
        $pending      = 0;
        $in_progress  = 0;
        $completed    = 0;
        $needs_review = 0;

        foreach ( $items as $item ) {
            $status = isset( $item->status ) ? (string) $item->status : '';
            switch ( $status ) {
                case 'completed':
                    $completed++;
                    break;
                case 'in_progress':
                    $in_progress++;
                    break;
                case 'needs_review':
                    $needs_review++;
                    break;
                default:
                    $pending++;
                    break;
            }
        }

        echo '<div class="gac-card" style="margin-top:0;">';
        echo '<h3 style="margin-top:0;">' . esc_html__( 'Resumo', 'gac' ) . '</h3>';
        echo '<p class="gac-muted">' . esc_html__( 'Abaixo estão suas instruções de capacitação.', 'gac' ) . '</p>';
        echo '<ul>';
        echo '<li><strong>' . esc_html__( 'Total de instruções', 'gac' ) . ':</strong> ' . (int) $total . '</li>';
        echo '<li><strong>' . esc_html__( 'Pendentes', 'gac' ) . ':</strong> ' . (int) $pending . '</li>';
        echo '<li><strong>' . esc_html__( 'Em andamento', 'gac' ) . ':</strong> ' . (int) $in_progress . '</li>';
        echo '<li><strong>' . esc_html__( 'Concluídas', 'gac' ) . ':</strong> ' . (int) $completed . '</li>';
        echo '<li><strong>' . esc_html__( 'Precisa revisar', 'gac' ) . ':</strong> ' . (int) $needs_review . '</li>';
        echo '</ul>';
        echo '</div>';
    }

    private function render_feedbacks() {
        if ( class_exists( '\\GAC\\FeedbackUI' ) ) {
            $ui = new FeedbackUI();
            echo $ui->render_feedbacks();
            return;
        }
        echo '<p>' . esc_html__( 'Módulo de feedback indisponível.', 'gac' ) . '</p>';
    }

    private function render_gamification( $user_id ) {
        echo '<h3>' . esc_html__( 'Gamificação', 'gac' ) . '</h3>';
        echo '<p class="gac-muted">' . esc_html__( 'Acompanhe sua medalha por contribuições e a medalha atribuída pelo gestor com base nos feedbacks.', 'gac' ) . '</p>';

        $auto_type = class_exists( '\\GAC\\Gamification' ) ? Gamification::get_auto_medal_type( (int) $user_id ) : 'empty';
        $manual    = class_exists( '\\GAC\\Gamification' ) ? Gamification::get_manual_medal( (int) $user_id ) : array( 'type' => 'empty' );
        $manual_t  = isset( $manual['type'] ) ? (string) $manual['type'] : 'empty';

        echo '<div style="display:flex; gap:16px; flex-wrap:wrap;">';
        echo '<div class="gac-card" style="min-width:260px;">';
        echo '<h4>' . esc_html__( 'Medalha por Feedback', 'gac' ) . '</h4>';
        echo class_exists( '\\GAC\\Gamification' ) ? Gamification::render_medal( $manual_t ) : '';
        echo '</div>';

        echo '<div class="gac-card" style="min-width:260px;">';
        echo '<h4>' . esc_html__( 'Medalha por Contribuições', 'gac' ) . '</h4>';
        echo class_exists( '\\GAC\\Gamification' ) ? Gamification::render_medal( $auto_type ) : '';
        echo '</div>';
        echo '</div>';

        $total = (int) get_user_meta( (int) $user_id, '_gac_contrib_total', true );
        $month = (int) get_user_meta( (int) $user_id, '_gac_contrib_month', true );

        echo '<p style="margin-top:12px;"><strong>' . esc_html__( 'Total de contribuições', 'gac' ) . ':</strong> ' . esc_html( (string) $total ) . ' &nbsp;|&nbsp; ';
        echo '<strong>' . esc_html__( 'No mês', 'gac' ) . ':</strong> ' . esc_html( (string) $month ) . '</p>';
    }

    private function render_contributions( $user_id ) {
        echo '<h3>' . esc_html__( 'Minhas Contribuições', 'gac' ) . '</h3>';
        if ( class_exists( '\\GAC\\Contributions' ) && method_exists( '\\GAC\\Contributions', 'render_user_contributions' ) ) {
            echo Contributions::render_user_contributions( (int) $user_id );
            return;
        }
        echo '<p>' . esc_html__( 'Ainda não registramos contribuições.', 'gac' ) . '</p>';
    }
}