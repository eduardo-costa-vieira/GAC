<?php
/**
 * Configurações do GAC (inclui níveis profissionals e painel de personalização).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe de configurações gerais do plugin.
 */
class Settings {

    /**
     * Option name dos níveis.
     *
     * @var string
     */
    protected $levels_option = 'gac_levels';
    protected $team_targets_option = 'gac_team_targets';

    /**
     * Option: tipos de feedback.
     *
     * @var string
     */
    protected $feedback_types_option = 'gac_feedback_types';

    /**
     * Option: severidades de feedback.
     *
     * @var string
     */
    protected $feedback_severities_option = 'gac_feedback_severities';

    /**
     * Option: cores por status de feedback.
     *
     * @var string
     */
    protected $status_colors_option = 'gac_status_colors';

    /**
     * Option: limites de anexos (quantidade/tamanho).
     *
     * @var string
     */
    protected $attachments_option = 'gac_attachments_limits';

    /**
     * Option: configurações de notificação automática.
     *
     * @var string
     */
    protected $notifications_option = 'gac_notifications_settings';

    /**
     * Option: templates de e-mail.
     *
     * @var string
     */
    protected $email_templates_option = 'gac_email_templates';

    /**
     * Construtor.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_help_pages' ) );
// Menu principal e submenu.
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
    }

    /**
     * Registra itens de menu (topo "GAC" + submenu de capacitação).
     */
    public function register_menu() {
        // Menu principal "GAC".
        add_menu_page(
            __( 'Gestão de Acesso e Capacitação', 'gac' ),
            __( 'GAC', 'gac' ),
            'manage_options',
            'gac-main',
            array( $this, 'render_page' ),
            'dashicons-welcome-learn-more',
            56
        );

        // Submenu de configurações / capacitação.
        add_submenu_page(
            'gac-main',
            __( 'Gestão de Acesso e Capacitação', 'gac' ),
            __( 'Ajustes e Configurações', 'gac' ),
            'manage_options',
            'gac-settings',
            array( $this, 'render_page' )
        );
    
        // Submenu: Painel Administrativo (cadastro de profissionais, painel global, julgamento, feedback).
        add_submenu_page(
            'gac-main',
            __( 'Painel Administrativo', 'gac' ),
            __( 'Admin (Cadastro)', 'gac' ),
            'manage_options',
            'gac-admin-dashboard',
            array( $this, 'render_admin_dashboard' )
        );
        // Menu do Profissional (visível apenas para Profissionais GAC).
        if ( function_exists( 'gac_is_professional' ) && gac_is_professional( get_current_user_id() ) ) {
            add_menu_page(
                __( 'Meu Painel de Capacitação', 'gac' ),
                __( 'Meu GAC', 'gac' ),
                'read',
                'gac-professional-panel',
                array( $this, 'render_professional_panel' ),
                'dashicons-id',
                57
            );

        // Remove submenu duplicado (WP cria um item com o mesmo slug do menu pai).
        remove_submenu_page( 'gac-main', 'gac-main' );

        }
}

    /**
     * Obtém níveis atuais.
     *
     * @return array
     */
    public static function get_levels() {
        $levels = get_option( 'gac_levels' );
        if ( ! is_array( $levels ) || empty( $levels ) ) {
            $levels = array( 'N1', 'N2', 'TODOS' );
        }
        return $levels;
    }

    /**
     * Obtém tipos de feedback configurados.
     *
     * @return array slug => label
     */
    public static function get_feedback_types() {
        $types = get_option( 'gac_feedback_types' );
        if ( ! is_array( $types ) || empty( $types ) ) {
            $types = array(
                'info'       => __( 'Informativo', 'gac' ),
                'correction' => __( 'Correção', 'gac' ),
                'praise'     => __( 'Elogio', 'gac' ),
                'warning'      => __( 'Alerta', 'gac' ),
                // Aliases (valores usados no formulário antigo)
                'informativo' => __( 'Informativo', 'gac' ),
                'correcao'    => __( 'Correção', 'gac' ),
                'elogio'      => __( 'Elogio', 'gac' ),
                'alerta'      => __( 'Alerta', 'gac' ),
            );
        }
        return $types;
    }

    /**
     * Obtém severidades de feedback configuradas.
     *
     * @return array slug => label
     */
    public static function get_feedback_severities() {
        $severities = get_option( 'gac_feedback_severities' );
        if ( ! is_array( $severities ) || empty( $severities ) ) {
            $severities = array(
                'low'    => __( 'Baixa', 'gac' ),
                'normal' => __( 'Normal', 'gac' ),
                'high'   => __( 'Alta', 'gac' ),
            );
        }
        return $severities;
    }

    /**
     * Obtém cores por status de feedback.
     *
     * @return array status => hexcolor
     */
    public static function get_status_colors() {
        $colors = get_option( 'gac_status_colors' );
        if ( ! is_array( $colors ) ) {
            $colors = array();
        }

        $defaults = array(
            'pending'  => '#ffb900', // amarelo.
            'accepted' => '#46b450', // verde.
            'disputed' => '#dc3232', // vermelho.
            'closed'   => '#555d66', // cinza.
        );

        $colors = array_merge( $defaults, $colors );

        return $colors;
    }

    /**
     * Obtém limites de anexos (quantidade máxima e tamanho total em MB).
     *
     * @return array{max_files:int,max_total_mb:int}
     */
    public static function get_attachments_limits() {
        $limits = get_option( 'gac_attachments_limits' );
        if ( ! is_array( $limits ) ) {
            $limits = array();
        }

        $max_files    = isset( $limits['max_files'] ) ? (int) $limits['max_files'] : 5;
        $max_total_mb = isset( $limits['max_total_mb'] ) ? (int) $limits['max_total_mb'] : 3;

        if ( $max_files <= 0 ) {
            $max_files = 5;
        }
        if ( $max_total_mb <= 0 ) {
            $max_total_mb = 3;
        }

        return array(
            'max_files'    => $max_files,
            'max_total_mb' => $max_total_mb,
        );
    }

    /**
     * Obtém configurações de notificação automática.
     *
     * @return array
     */
    public static function get_notifications_settings() {
        $settings = get_option( 'gac_notifications_settings' );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $defaults = array(
            'notify_manager' => true,
            'notify_tech'    => true,
            'extra_emails'   => '',
        );

        return array_merge( $defaults, $settings );
    }

    /**
     * Obtém templates de e-mail.
     *
     * @return array
     */
    public static function get_email_templates() {
        $templates = get_option( 'gac_email_templates' );
        if ( ! is_array( $templates ) ) {
            $templates = array();
        }

        return $templates;
    }

    /**
     * Renderiza página de configurações e personalização.
     */
    public function render_page() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Sem permissão para acessar o GAC.', 'gac' ) );
        }

        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'ajustes';

        $tabs = array(
            'ajustes'  => __( 'Ajustes & Configurações', 'gac' ),
            'feedback' => __( 'Personalizar Feedback', 'gac' ),
            'game'     => __( 'Gerenciar Gamificação', 'gac' ),
        );

        if ( ! isset( $tabs[ $active_tab ] ) ) {
            $active_tab = 'ajustes';
        }

        $notice = '';

        // Ajustes: níveis.
        if ( 'ajustes' === $active_tab && isset( $_POST['gac_levels_nonce'] ) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['gac_levels_nonce'] ) );

            if ( wp_verify_nonce( $nonce, 'gac_levels_save' ) ) {
                $raw    = isset( $_POST['gac_levels'] ) ? wp_unslash( $_POST['gac_levels'] ) : '';
                $raw    = str_replace( array( "\r", "\n" ), "\n", (string) $raw );
                $lines  = preg_split( '/[\r\n]+/', $raw );
                $levels = array();

                if ( is_array( $lines ) ) {
                    foreach ( $lines as $line ) {
                        $line = trim( sanitize_text_field( $line ) );
                        if ( '' === $line ) {
                            continue;
                        }
                        $levels[] = strtoupper( $line );
                    }
                }

                if ( empty( $levels ) ) {
                    $levels = array( 'N1', 'N2', 'TODOS' );
                }

                update_option( $this->levels_option, $levels );
                $notice = __( 'Níveis atualizados com sucesso.', 'gac' );
            }
        }

        // Feedback: tipos.
        if ( 'feedback' === $active_tab && isset( $_POST['gac_feedback_settings_nonce'] ) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['gac_feedback_settings_nonce'] ) );

            if ( wp_verify_nonce( $nonce, 'gac_feedback_settings_save' ) ) {
                $raw   = isset( $_POST['gac_feedback_types'] ) ? wp_unslash( $_POST['gac_feedback_types'] ) : '';
                $raw   = str_replace( array( "\r", "\n" ), "\n", (string) $raw );
                $lines = preg_split( '/[\r\n]+/', $raw );
                $types = array();

                if ( is_array( $lines ) ) {
                    foreach ( $lines as $line ) {
                        $line = trim( sanitize_text_field( $line ) );
                        if ( '' === $line ) {
                            continue;
                        }
                        $types[] = $line;
                    }
                }

                if ( empty( $types ) ) {
                    $types = array( __( 'Informativo', 'gac' ) );
                }

                update_option( $this->feedback_types_option, $types );
                $notice = __( 'Configurações de feedback salvas.', 'gac' );
            }
        }

        // Gamificação: thresholds.
        if ( 'game' === $active_tab && isset( $_POST['gac_gamification_nonce'] ) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['gac_gamification_nonce'] ) );

            if ( wp_verify_nonce( $nonce, 'gac_gamification_save' ) ) {

                // Defaults (compatibilidade com instalações antigas).
                $defaults = array(
                    'bronze'   => 2,
                    'silver'   => 5,
                    'gold'     => 10,
                    'platinum' => 15,
                    'diamond'  => 20,
                );

                // Feedback.
                $fb = array(
                    'bronze'   => isset( $_POST['gac_thr_feedback_bronze'] ) ? absint( $_POST['gac_thr_feedback_bronze'] ) : $defaults['bronze'],
                    'silver'   => isset( $_POST['gac_thr_feedback_silver'] ) ? absint( $_POST['gac_thr_feedback_silver'] ) : $defaults['silver'],
                    'gold'     => isset( $_POST['gac_thr_feedback_gold'] ) ? absint( $_POST['gac_thr_feedback_gold'] ) : $defaults['gold'],
                    'platinum' => isset( $_POST['gac_thr_feedback_platinum'] ) ? absint( $_POST['gac_thr_feedback_platinum'] ) : $defaults['platinum'],
                    'diamond'  => isset( $_POST['gac_thr_feedback_diamond'] ) ? absint( $_POST['gac_thr_feedback_diamond'] ) : $defaults['diamond'],
                );

                // Contribuição.
                $ct = array(
                    'bronze'   => isset( $_POST['gac_thr_contribution_bronze'] ) ? absint( $_POST['gac_thr_contribution_bronze'] ) : $defaults['bronze'],
                    'silver'   => isset( $_POST['gac_thr_contribution_silver'] ) ? absint( $_POST['gac_thr_contribution_silver'] ) : $defaults['silver'],
                    'gold'     => isset( $_POST['gac_thr_contribution_gold'] ) ? absint( $_POST['gac_thr_contribution_gold'] ) : $defaults['gold'],
                    'platinum' => isset( $_POST['gac_thr_contribution_platinum'] ) ? absint( $_POST['gac_thr_contribution_platinum'] ) : $defaults['platinum'],
                    'diamond'  => isset( $_POST['gac_thr_contribution_diamond'] ) ? absint( $_POST['gac_thr_contribution_diamond'] ) : $defaults['diamond'],
                );

                // Garante ordem crescente (por tipo).
                $fb['silver']   = max( $fb['silver'], $fb['bronze'] );
                $fb['gold']     = max( $fb['gold'], $fb['silver'] );
                $fb['platinum'] = max( $fb['platinum'], $fb['gold'] );
                $fb['diamond']  = max( $fb['diamond'], $fb['platinum'] );

                $ct['silver']   = max( $ct['silver'], $ct['bronze'] );
                $ct['gold']     = max( $ct['gold'], $ct['silver'] );
                $ct['platinum'] = max( $ct['platinum'], $ct['gold'] );
                $ct['diamond']  = max( $ct['diamond'], $ct['platinum'] );

                update_option(
                    'gac_auto_medals_thresholds',
                    array(
                        'feedback'      => $fb,
                        'contribution'  => $ct,
                    )
                );

                $notice = __( 'Configurações de gamificação salvas.', 'gac' );
            }
        }

        $levels = self::get_levels();
        $types  = self::get_feedback_types();
        $thr    = get_option( 'gac_auto_medals_thresholds', array() );

        $thr = wp_parse_args(
            is_array( $thr ) ? $thr : array(),
            array(
                'bronze'   => 2,
                'silver'   => 5,
                'gold'     => 10,
                'platinum' => 15,
                'diamond'  => 20,
            )
        );
        ?>
        <div class="wrap gac-admin-dashboard-body gac-ui gac-settings-page">
            <div class="container">
                <h2 class="gac-panel-title"><span class="dashicons dashicons-admin-settings" style="vertical-align:middle;margin-right:6px;"></span> <?php esc_html_e( 'Gestão de Acesso e Capacitação - Configurações', 'gac' ); ?></h2>

                <?php if ( '' !== $notice ) : ?>
                    <div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
                <?php endif; ?>

                <div class="nav-tab-wrapper" role="tablist" aria-label="<?php esc_attr_e( 'Abas de configurações', 'gac' ); ?>">
                    <?php
                    $tabs_ui = array(
                        'ajustes'  => array(
                            'label' => __( 'Ajustes & Configurações', 'gac' ),
                            'icon'  => 'dashicons-admin-settings',
                        ),
                        'feedback' => array(
                            'label' => __( 'Personalizar Feedback', 'gac' ),
                            'icon'  => 'dashicons-testimonial',
                        ),
                        'game'     => array(
                            'label' => __( 'Gerenciar Gamificação', 'gac' ),
                            'icon'  => 'dashicons-awards',
                        ),
                    );

                    foreach ( $tabs_ui as $k => $cfg ) :
                        $url    = add_query_arg(
                            array(
                                'page' => 'gac-settings',
                                'tab'  => $k,
                            ),
                            admin_url( 'admin.php' )
                        );
                        $active = ( $active_tab === $k ) ? ' nav-tab-active' : '';
                        ?>
                        <a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo esc_attr( $active ); ?>">
                            <span class="dashicons <?php echo esc_attr( $cfg['icon'] ); ?>" aria-hidden="true"></span>
                            <?php echo esc_html( $cfg['label'] ); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="tab-content">
                    <div class="tab-pane active">

            <?php if ( 'ajustes' === $active_tab ) : ?>
                <h2><?php esc_html_e( 'Equipes', 'gac' ); ?></h2>
                <p><?php esc_html_e( 'Uma equipe por linha. Exemplos: N1, N2 SEDE, N2 REGIONAL, COMUNICAÇÃO, ESTRATÉGICO, GERAL.', 'gac' ); ?></p>

                <form method="post">
                    <?php wp_nonce_field( 'gac_levels_save', 'gac_levels_nonce' ); ?>
                    <textarea name="gac_levels" rows="6" style="width:100%;max-width:700px;"><?php echo esc_textarea( implode( "\n", $levels ) ); ?></textarea>
                    <p class="gac-form-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Salvar equipes', 'gac' ); ?></button></p>
                </form>

            <?php elseif ( 'feedback' === $active_tab ) : ?>
                <h2><?php esc_html_e( 'Personalização do sistema de feedback', 'gac' ); ?></h2>
                <h3><?php esc_html_e( 'Tipos de feedback', 'gac' ); ?></h3>
                <p><?php esc_html_e( 'Um tipo por linha. Exemplo: Informativo, Alerta, Correção, Urgente, Elogio.', 'gac' ); ?></p>

                <form method="post">
                    <?php wp_nonce_field( 'gac_feedback_settings_save', 'gac_feedback_settings_nonce' ); ?>
                    <textarea name="gac_feedback_types" rows="6" style="width:100%;max-width:700px;"><?php echo esc_textarea( implode( "\n", $types ) ); ?></textarea>
                    <p class="gac-form-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Salvar tipos de feedback', 'gac' ); ?></button></p>
                </form>

            <?php else : ?>
                <?php $gac_assets_url = trailingslashit( \GAC_URL ) . 'assets/'; ?>
                <div class="gac-tab-header"><h2><?php esc_html_e( 'Gamificação', 'gac' ); ?></h2><a class="gac-help-link" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( admin_url( 'admin.php?page=gac-gamification-help-manager' ) ); ?>" aria-label="<?php echo esc_attr__( 'Ajuda sobre gamificação', 'gac' ); ?>">ℹ️</a></div>
                <p><?php esc_html_e( 'Defina as faixas (mínimos) para medalhas automáticas. Agora você pode definir valores diferentes para Feedback e Contribuição.', 'gac' ); ?></p>

                <div class="gac-gamification-info" role="note">
                    <span class="gac-info-icon" aria-hidden="true">ℹ️</span>
                    <span><?php esc_html_e( 'Cores das medalhas: Bronze, Prata, Ouro, Platina e Diamante. As mesmas cores valem para Feedback e Contribuição.', 'gac' ); ?></span>
                    <span class="gac-gamification-info__swatches" aria-hidden="true">
                        " alt="" />
                        " alt="" />
                        " alt="" />
                        " alt="" />
                        " alt="" />
                    </span>
                </div>
                <?php
                $defaults = array(
                    'bronze'   => 2,
                    'silver'   => 5,
                    'gold'     => 10,
                    'platinum' => 15,
                    'diamond'  => 20,
                );

                $thr_fb = $defaults;
                $thr_ct = $defaults;

                if ( is_array( $thr ) ) {
                    // Novo formato: ['feedback'=>[], 'contribution'=>[]]
                    if ( isset( $thr['feedback'] ) && is_array( $thr['feedback'] ) ) {
                        foreach ( $defaults as $k => $v ) {
                            $thr_fb[ $k ] = isset( $thr['feedback'][ $k ] ) ? absint( $thr['feedback'][ $k ] ) : absint( $v );
                        }
                    }
                    if ( isset( $thr['contribution'] ) && is_array( $thr['contribution'] ) ) {
                        foreach ( $defaults as $k => $v ) {
                            $thr_ct[ $k ] = isset( $thr['contribution'][ $k ] ) ? absint( $thr['contribution'][ $k ] ) : absint( $v );
                        }
                    }

                    // Formato antigo: ['bronze'=>...]
                    if ( ! isset( $thr['feedback'] ) && ! isset( $thr['contribution'] ) ) {
                        foreach ( $defaults as $k => $v ) {
                            $value       = isset( $thr[ $k ] ) ? absint( $thr[ $k ] ) : absint( $v );
                            $thr_fb[ $k ] = $value;
                            $thr_ct[ $k ] = $value;
                        }
                    }
                }

                // Garante ordem crescente para exibir coerente.
                $thr_fb['silver']   = max( $thr_fb['silver'], $thr_fb['bronze'] );
                $thr_fb['gold']     = max( $thr_fb['gold'], $thr_fb['silver'] );
                $thr_fb['platinum'] = max( $thr_fb['platinum'], $thr_fb['gold'] );
                $thr_fb['diamond']  = max( $thr_fb['diamond'], $thr_fb['platinum'] );

                $thr_ct['silver']   = max( $thr_ct['silver'], $thr_ct['bronze'] );
                $thr_ct['gold']     = max( $thr_ct['gold'], $thr_ct['silver'] );
                $thr_ct['platinum'] = max( $thr_ct['platinum'], $thr_ct['gold'] );
                $thr_ct['diamond']  = max( $thr_ct['diamond'], $thr_ct['platinum'] );
                ?>

                <form method="post">
                    <?php wp_nonce_field( 'gac_gamification_save', 'gac_gamification_nonce' ); ?>

                    <div class="gac-gamification-table-wrap"><table class="gac-table gac-table--gamification" role="presentation">
                        <thead>
                            <tr>
                                <th class="gac-th-left"><?php esc_html_e( 'Medalha', 'gac' ); ?></th>
                                <th class="gac-th-center">
                                    <div class="gac-gamification-colhead">
                                        <svg class="gac-gamification-icon gac-gamification-icon--feedback" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
  <path d="M20 6 L32 20 L44 6" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
  <circle cx="32" cy="40" r="18" fill="none" stroke="currentColor" stroke-width="4"/>
  <circle cx="32" cy="40" r="10" fill="none" stroke="currentColor" stroke-width="4"/>
</svg>
                                        <div class="gac-gamification-coltitle"><?php esc_html_e( 'Feedback', 'gac' ); ?></div>
                                    </div>
                                </th>
                                <th class="gac-th-center">
                                    <div class="gac-gamification-colhead">
                                        <svg class="gac-gamification-icon gac-gamification-icon--contribution" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
  <path d="M20 6 L32 20 L44 6" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
  <path d="M32 24 L50 40 L32 56 L14 40 Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/>
  <path d="M32 32 L42 40 L32 48 L22 40 Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/>
</svg>
                                        <div class="gac-gamification-coltitle"><?php esc_html_e( 'Contribuição', 'gac' ); ?></div>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><?php esc_html_e( 'Bronze', 'gac' ); ?></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_feedback_bronze" value="<?php echo esc_attr( (string) absint( $thr_fb['bronze'] ) ); ?>" /></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_contribution_bronze" value="<?php echo esc_attr( (string) absint( $thr_ct['bronze'] ) ); ?>" /></td>
                            </tr>
                            <tr>
                                <td><?php esc_html_e( 'Prata', 'gac' ); ?></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_feedback_silver" value="<?php echo esc_attr( (string) absint( $thr_fb['silver'] ) ); ?>" /></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_contribution_silver" value="<?php echo esc_attr( (string) absint( $thr_ct['silver'] ) ); ?>" /></td>
                            </tr>
                            <tr>
                                <td><?php esc_html_e( 'Ouro', 'gac' ); ?></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_feedback_gold" value="<?php echo esc_attr( (string) absint( $thr_fb['gold'] ) ); ?>" /></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_contribution_gold" value="<?php echo esc_attr( (string) absint( $thr_ct['gold'] ) ); ?>" /></td>
                            </tr>
                            <tr>
                                <td><?php esc_html_e( 'Platina', 'gac' ); ?></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_feedback_platinum" value="<?php echo esc_attr( (string) absint( $thr_fb['platinum'] ) ); ?>" /></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_contribution_platinum" value="<?php echo esc_attr( (string) absint( $thr_ct['platinum'] ) ); ?>" /></td>
                            </tr>
                            <tr>
                                <td><?php esc_html_e( 'Diamante', 'gac' ); ?></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_feedback_diamond" value="<?php echo esc_attr( (string) absint( $thr_fb['diamond'] ) ); ?>" /></td>
                                <td><input class="gac-input gac-input--sm" type="number" min="0" name="gac_thr_contribution_diamond" value="<?php echo esc_attr( (string) absint( $thr_ct['diamond'] ) ); ?>" /></td>
                            </tr>
                        </tbody>
                    </table></div>

                    <p class="gac-form-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Salvar gamificação', 'gac' ); ?></button></p>
                </form>

            <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Renderiza o painel administrativo consolidado antigo (cadastro de profissionais etc.).
     *
     * @return void
     */
    public function render_admin_dashboard() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Sem permissão para acessar o GAC.', 'gac' ) );
        }

        $file = GAC_PATH . 'includes/admin-view-manager-dashboard.php';

        if ( file_exists( $file ) ) {
            require $file;
            return;
        }

        echo '<div class="wrap"><h1>' . esc_html__( 'Painel Administrativo', 'gac' ) . '</h1><p>' . esc_html__( 'Arquivo de view não encontrado.', 'gac' ) . '</p></div>';
    }




    /**
     * Renderiza o painel do profissional no wp-admin.
     *
     * @return void
     */
    public function render_professional_panel() {
        if ( ! class_exists( '\\GAC\\Professional_Panel' ) ) {
            echo '<div class="wrap"><h1>' . esc_html__( 'Meu Painel de Capacitação', 'gac' ) . '</h1><p>' . esc_html__( 'Módulo indisponível.', 'gac' ) . '</p></div>';
            return;
        }

        $panel = new \GAC\Professional_Panel();
        $panel->render_page();
    }




    /**
     * Registra páginas internas de ajuda (abre em nova aba via ℹ️).
     * Sem arquivos extras (restrição do projeto).
     */
    public function register_help_pages() {

        // Ajuda do gestor.
        add_submenu_page(
            null,
            __( 'Ajuda: Gamificação (Gestor)', 'gac' ),
            __( 'Ajuda: Gamificação (Gestor)', 'gac' ),
            'manage_options',
            'gac-gamification-help-manager',
            array( $this, 'render_help_manager' )
        );

        // Ajuda do profissional (pode ser acessada por qualquer usuário logado no wp-admin).
        add_submenu_page(
            null,
            __( 'Ajuda: Medalhas (Profissional)', 'gac' ),
            __( 'Ajuda: Medalhas (Profissional)', 'gac' ),
            'read',
            'gac-gamification-help-professional',
            array( $this, 'render_help_professional' )
        );
    }

    protected function render_help_header( $title ) {
        echo '<div class="wrap gac-ui">';
        echo '<h1>' . esc_html( (string) $title ) . '</h1>';
        echo '<p class="gac-subtitle">' . esc_html__( 'Guia rápido em formato de perguntas e respostas.', 'gac' ) . '</p>';
    }

    
    /**
     * Renderiza uma galeria simples das medalhas (cores/níveis).
     *
     * @param string $assets_url URL base para /assets/.
     * @return void
     */
        /**
     * Renderiza uma galeria simples das medalhas (cores/níveis) usando SVG (sem depender de imagens).
     *
     * @return void
     */
        /**
     * Renderiza paleta de medalhas (quadrado colorido + nome).
     *
     * @return void
     */
        /**
     * Renderiza paleta de medalhas (somente quadrado colorido + nome).
     *
     * @return void
     */
    protected function render_medal_gallery( $assets_url = null ) {
        $items = array(
            'bronze'   => __( 'Bronze', 'gac' ),
            'silver'   => __( 'Prata', 'gac' ),
            'gold'     => __( 'Ouro', 'gac' ),
            'platinum' => __( 'Platina', 'gac' ),
            'diamond'  => __( 'Diamante', 'gac' ),
        );

        echo '<div class="gac-medal-palette">';

        foreach ( $items as $slug => $label ) {
            echo '<div class="gac-medal-palette__item gac-medal-type-' . esc_attr( $slug ) . '">';
            echo '<div class="gac-medal-palette__swatch" aria-hidden="true"></div>';
            echo '<div class="gac-medal-palette__label"><strong>' . esc_html( (string) $label ) . '</strong></div>';
            echo '</div>';
        }

        echo '</div>';
    }

protected function render_help_footer() {
        echo '</div>';
    }

        public function render_help_manager() {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'gac_manage' ) ) {
            wp_die( esc_html__( 'Sem permissão.', 'gac' ), 403 );
        }

        $gac_assets_url = trailingslashit( \GAC_URL ) . 'assets/';

        $this->render_help_header( __( 'Gamificação – Guia do Gestor', 'gac' ) );

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'O que são as medalhas?', 'gac' ) . '</h2>';
        echo '<p>' . esc_html__( 'Medalhas são separadas em dois tipos: Feedback e Contribuição.', 'gac' ) . '</p>';
        echo '<ul class="gac-list">';
        echo '<li>' . esc_html__( 'Feedback - medalhas atribuídas pelo Gestor via feedback positivo.', 'gac' ) . '</li>';
        echo '<li>' . esc_html__( 'Contribuição - medalhas conseguidas pelo profissional toda a vez que contribui com algum tipo de conhecimento na BdC através do sistema GAC.', 'gac' ) . '</li>';
        echo '<li>' . esc_html__( 'As medalhas variam entre os níveis: Bronze, Prata, Ouro, Platina e Diamante.', 'gac' ) . '</li>';
        echo '</ul>';
        $this->render_medal_gallery( $gac_assets_url );
        echo '</div>';

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Como as faixas funcionam?', 'gac' ) . '</h2>';
        echo '<ul class="gac-list">';
        echo '<li>' . esc_html__( 'Cada linha (Bronze → Diamante) define um valor mínimo para alcançar cada medalha.', 'gac' ) . '</li>';
        echo '<li>' . esc_html__( 'Feedback e Contribuição têm valores mínimos independentes.', 'gac' ) . '</li>';
        echo '<li>' . esc_html__( 'A mesma cor/nível vale para os dois tipos; muda apenas o formato do ícone.', 'gac' ) . '</li>';
        echo '</ul>';
        echo '</div>';

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Quando usar “Elegível para medalha” no Novo Feedback?', 'gac' ) . '</h2>';
        echo '<p>' . esc_html__( 'Use quando o feedback representa um comportamento excelente e recorrente, que deve contar para reconhecimento do profissional.', 'gac' ) . '</p>';
        echo '</div>';

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Como o profissional entende isso?', 'gac' ) . '</h2>';
        echo '<p>' . esc_html__( 'No painel do profissional, cada mês mostra duas medalhas (Feedback/Contribuição) e os números do mês. Os cards são clicáveis para abrir detalhes e exemplifica o porque de cada medalha.', 'gac' ) . '</p>';
        echo '</div>';

        $this->render_help_footer();
    }

    public function render_help_professional() {
        if ( ! is_user_logged_in() ) {
            wp_die( esc_html__( 'Você precisa estar logado.', 'gac' ), 403 );
        }

        $gac_assets_url = trailingslashit( \GAC_URL ) . 'assets/';

        $this->render_help_header( __( 'Medalhas – Guia do Profissional', 'gac' ) );

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'O que significa cada medalha?', 'gac' ) . '</h2>';
        echo '<p>' . esc_html__( 'Você pode conquistar dois tipos de medalhas: Feedback (círculo) e Contribuição (losango).', 'gac' ) . '</p>';
        $this->render_medal_gallery( $gac_assets_url );
        echo '</div>';

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Como eu ganho medalhas?', 'gac' ) . '</h2>';
        echo '<ul class="gac-list">';
        echo '<li>' . esc_html__( 'Feedback: depende da quantidade de feedbacks positivos registrados no mês.', 'gac' ) . '</li>';
        echo '<li>' . esc_html__( 'Contribuição: depende da quantidade de contribuições registradas no mês (criação/edição utilizando a sistema GAC).', 'gac' ) . '</li>';
        echo '</ul>';
        echo '</div>';

        echo '<div class="gac-card">';
        echo '<h2>' . esc_html__( 'Como ver os detalhes?', 'gac' ) . '</h2>';
        echo '<p>' . esc_html__( 'Clique no card do mês (Feedback ou Contribuição). Você será levado para a lista filtrada daquele mês, onde terá a explicação daquele feedback ou da contribuição feita.', 'gac' ) . '</p>';
        echo '</div>';

        $this->render_help_footer();
    }
}