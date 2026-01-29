<?php
/**
 * Carregamento de assets (CSS/JS) do GAC.
 *
 * Regra: um único CSS base para todo o plugin.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Assets {

    /**
     * Construtor.
     */
    public function __construct() {
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front_assets' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
    }

    /**
     * Carrega CSS no front-end.
     *
     * Observação: mantemos o carregamento global no front apenas quando
     * existir conteúdo GAC na página (shortcodes) ou em páginas criadas pelo plugin.
     */
    public function enqueue_front_assets() {
        // Evita carregar em telas irrelevantes quando possível.
        if ( is_admin() ) {
            return;
        }

        $should_enqueue = false;

        // Páginas GAC conhecidas (criadas pelo plugin / shortcodes).
        $gac_page_ids = array_filter(
            array(
                (int) get_option( 'gac_dashboard_page_id' ),
                (int) get_option( 'gac_feedbacks_page_id' ),
                (int) get_option( 'gac_register_page_id' ),
                (int) get_option( 'gac_login_page_id' ),
            )
        );

        $page_id = (int) get_queried_object_id();
        if ( $page_id && in_array( $page_id, $gac_page_ids, true ) ) {
            $should_enqueue = true;
        }

        // Se a página contém algum shortcode GAC, também carrega.
        if ( ! $should_enqueue && is_singular() ) {
            $post = get_post( $page_id );
            if ( $post && ! empty( $post->post_content ) ) {
                if ( false !== strpos( $post->post_content, '[gac_' ) ) {
                    $should_enqueue = true;
                }
            }
        }

        if ( ! $should_enqueue ) {
            return;
        }

        wp_enqueue_style(
            'gac-admin-base',
            GAC_URL . 'assets/css/gac-admin-base.css',
            array(),
            GAC_VERSION
        );
    }

    /**
     * Carrega CSS/JS do painel no admin.
     *
     * @param string $hook Hook da tela atual.
     */
    public function enqueue_admin_assets( $hook ) {
        // Somente no admin.
        if ( ! is_admin() ) {
            return;
        }

        $allowed_hooks = array(
            'toplevel_page_gac-admin-dashboard',
            'gac_page_gac-admin-dashboard',
            'gac_page_gac-feedbacks',
            'gac_page_gac-profissional-dashboard',
            'gac_page_gac-gestor-dashboard',
            'gac_page_gac-manager-reports',
        );

        $is_allowed = in_array( (string) $hook, $allowed_hooks, true );

        // Fallback: garante que só carregue em telas do GAC.
        if ( ! $is_allowed && false === strpos( (string) $hook, 'gac' ) ) {
            return;
        }

        // CSS Base Único.
        // CSS Base Único.
        wp_enqueue_style(
            'gac-admin-base',
            GAC_URL . 'assets/css/gac-admin-base.css',
            array(),
            GAC_VERSION
        );

        // CSS do Dashboard (Acessos/Alertas no Painel do Gestor).
        wp_enqueue_style(
            'gac-admin-dashboard',
            GAC_URL . 'assets/css/gac-admin-dashboard.css',
            array( 'gac-admin-base' ),
            GAC_VERSION
        );

        // JS do Admin: somente na tela do dashboard (evita interferir em outros painéis).
        if ( 'gac_page_gac-admin-dashboard' === $hook || 'toplevel_page_gac-admin-dashboard' === $hook ) {
            wp_enqueue_script(
                'gac-admin-dashboard',
                GAC_URL . 'assets/js/gac-admin-dashboard.js',
                array( 'jquery' ),
                GAC_VERSION,
                true
            );

            wp_enqueue_script(
                'gac-admin-copy',
                GAC_URL . 'assets/js/gac-admin-copy.js',
                array(),
                GAC_VERSION,
                true
            );
        }
    
        // JS Alertas (Gestor/Profissional): necessário para OK, polling e seletores.
        if ( $is_allowed ) {
            wp_enqueue_script(
                'gac-alerts',
                GAC_URL . 'assets/js/gac-alerts.js',
                array( 'jquery' ),
                GAC_VERSION,
                true
            );

            wp_localize_script(
                'gac-alerts',
                'gacAlerts',
                array(
                    'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                    'nonce'        => wp_create_nonce( 'gac_dismiss_alert' ),
                    'action'       => 'gac_dismiss_alert',
                    'fetchNonce'   => wp_create_nonce( 'gac_fetch_alerts' ),
                    'fetchAction'  => 'gac_fetch_alerts',
                    'searchNonce'  => wp_create_nonce( 'gac_search_professionals' ),
                    'searchAction' => 'gac_search_professionals',
                )
            );
        }

    }
}