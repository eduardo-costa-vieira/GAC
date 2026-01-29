<?php
require_once plugin_dir_path( __FILE__ ) . 'gac-fatal-logger.php';

/**
 * Plugin Name:       Gestão de Acesso e Capacitação
 * Description:       Gestão de acesso, trilhas de capacitação e feedback profissional.
 * Version: 13.26.3
 * Author:            Sistema
 * Text Domain:       gac
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


require_once plugin_dir_path( __FILE__ ) . 'includes/class-admin-ui.php';
define( 'GAC_TABLE_PER_PAGE', 10 );

define( 'GAC_VERSION', '13.26.3' );
define( 'GAC_PATH', plugin_dir_path( __FILE__ ) );

// Internal logger.
require_once GAC_PATH . 'gac-logger.php';
define( 'GAC_PLUGIN_FILE', __FILE__ );
define( 'GAC_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoloader simples para classes GAC.
 *
 * @param string $class Nome completo da classe.
 */
function gac_autoload( $class ) {
    if ( 0 !== strpos( $class, 'GAC\\' ) ) {
        return;
    }

    $relative = str_replace( 'GAC\\', '', $class );
    $relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
    $relative = strtolower( $relative );
    $file     = GAC_PATH . 'includes/class-' . $relative . '.php';

    if ( file_exists( $file ) ) {
        require_once $file;
    }
}
spl_autoload_register( 'gac_autoload' );

// Classes base obrigatórias na ativação.
require_once GAC_PATH . 'includes/class-activator.php';
require_once GAC_PATH . 'includes/class-assets.php';
require_once GAC_PATH . 'includes/class-logger.php';
require_once GAC_PATH . 'includes/class-settings.php';
require_once GAC_PATH . 'includes/class-access-alerts.php';

// Ativação.
register_activation_hook(
    __FILE__,
    array(
        'GAC\\Activator',
        'activate',
    )
);


/**
 * Perfis internos do GAC (válidos apenas dentro do plugin).
 *
 * Gestor GAC: admin do WP (manage_options) OU meta _gac_profile_type = manager.
 * Profissional GAC: meta _gac_profile_type = professional.
 */

function gac_is_manager( $user_id = 0 ) {
    $user_id = $user_id ? absint( $user_id ) : get_current_user_id();
    if ( ! $user_id ) {
        return false;
    }

    // Caps (admin or role with gac_manage).
    if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'gac_manage' ) ) {
        return true;
    }

    // Role fallback (some environments assign role but caps sync may lag).
    $u = get_user_by( 'id', (int) $user_id );
    if ( $u instanceof \WP_User ) {
        $roles = isset( $u->roles ) ? (array) $u->roles : array();
        if ( in_array( 'gac_manager', $roles, true ) ) {
            return true;
        }
    }

    // Meta fallback (legacy).
    $type = (string) get_user_meta( $user_id, '_gac_profile_type', true );
    return ( 'manager' === $type );
}

function gac_is_professional( $user_id = 0 ) {
    $user_id = $user_id ? absint( $user_id ) : get_current_user_id();
    if ( ! $user_id ) {
        return false;
    }

    $type = (string) get_user_meta( $user_id, '_gac_profile_type', true );
    if ( 'professional' === $type ) {
        return true;
    }

    $user = get_user_by( 'id', (int) $user_id );
    if ( $user instanceof \WP_User && in_array( 'gac_professional', (array) $user->roles, true ) ) {
        // Auto-corrige: se o usuário foi criado manualmente, sincroniza o meta.
        update_user_meta( (int) $user_id, '_gac_profile_type', 'professional' );
        return true;
    }

    return false;
}



/**
 * Inicializa o plugin.
 */
function gac_init_plugin() {

// Hotfix: esconder o rodapé padrão do wp-admin apenas nas telas do GAC (evita "Obrigado por criar..." aparecendo no meio).
add_action( 'admin_print_footer_scripts', 'gac_admin_print_footer_scripts_hide_wpfooter', 999 );


    // Assets (CSS).
    new GAC\Assets();

    // Configurações (níveis, etc.).
    new GAC\Settings();

    // Normalização de dados (Bloco A).
    new GAC\Data_Normalizer();


    // Admin Consolidado (handlers Etapa 1).
    if ( class_exists( 'GAC\\Admin_Dashboard_Actions' ) ) {
        new GAC\Admin_Dashboard_Actions();
    }
    // Autenticação (login, cadastro, reset, edição de perfil).
    if ( class_exists( 'GAC\\Auth' ) ) {
        new GAC\Auth();
    }

    // Perfil (nível profissional e bloqueio).
    if ( class_exists( 'GAC\\Profile' ) ) {
        new GAC\Profile();
    }

    // Trilhas / instruções / progresso.
    if ( class_exists( 'GAC\\Instructions' ) ) {
        new GAC\Instructions();
    }
    if ( class_exists( 'GAC\\Progress' ) ) {
        new GAC\Progress();
    }

    // Painel do profissional.
    if ( class_exists( 'GAC\\Dashboard' ) ) {
        new GAC\Dashboard();
    }

    // Acessos & Alertas (controle diário 06:00–21:00).
    if ( class_exists( 'GAC\\Access_Alerts' ) ) {
        new GAC\Access_Alerts();
    }

    // Painel de profissionais.
    if ( class_exists( 'GAC\\Professionals' ) ) {
        new GAC\Professionals();
    }

    if ( class_exists( 'GAC\\Professionals_Controller' ) ) {
        new GAC\Professionals_Controller();
    }

    // Fluxo de posts para Profissional GAC (força rascunho em novos posts).
    if ( class_exists( 'GAC\\Professional_Flow' ) ) {
        new GAC\Professional_Flow();
    }

    // Registro de contribuições.
    if ( class_exists( 'GAC\\Contributions' ) ) {
        new GAC\Contributions();
    }

    // Gamificação (ranking público + medalhas).
    if ( class_exists( 'GAC\\Gamification' ) ) {
        new GAC\Gamification();
    }

    // UI de feedback colaborativo.
    if ( class_exists( 'GAC\\FeedbackUI' ) ) {
        new GAC\FeedbackUI();
    }

    // Painel do Gestor (relatórios, disputas, exportações).

    // Fluxo editorial do Profissional GAC (post novo sempre rascunho).
    if ( class_exists( 'GAC\\Professional_Flow' ) ) {
        new GAC\Professional_Flow();
    }

    // Contribuições (log/ranking).
    if ( class_exists( 'GAC\\Contributions' ) ) {
        new GAC\Contributions();
    }

    // Gamificação (medalhas + ranking).
    if ( class_exists( 'GAC\\Gamification' ) ) {
        new GAC\Gamification();
    }

    // Revisão de posts (gestor -> profissional).
    if ( class_exists( 'GAC\\Post_Reviews' ) ) {
        new GAC\Post_Reviews();
    }

    // Painel do Profissional (admin, abas).
    if ( class_exists( 'GAC\\Professional_Panel' ) ) {
        new GAC\Professional_Panel();
    }

    if ( class_exists( 'GAC\\Manager_Reports' ) ) {
        new GAC\Manager_Reports();
    }

    // Notificações automáticas de feedback.
    if ( class_exists( 'GAC\\Mailer' ) ) {
        new GAC\Mailer();
    }

    // Log de verificação (1 vez por dia) para garantir que o Logger está ativo.
    if ( is_admin() && ! get_transient( 'gac_log_boot_daily' ) ) {
        if ( class_exists( 'GAC\\Logger' ) ) {
            \GAC\Logger::log( 'boot', 'Plugin carregado (log diário de verificação)', array( 'user_id' => get_current_user_id() ), 'info' );
        }
        set_transient( 'gac_log_boot_daily', 1, DAY_IN_SECONDS );
    }

}
add_action( 'plugins_loaded', 'gac_init_plugin' );
add_action( 'init', 'gac_sync_profile_meta_from_roles' );
add_action( 'wp_ajax_gac_get_instruction_items', 'gac_ajax_get_instruction_items' );


/**
 * Redireciona usuários GAC para o painel correto após login.
 *
 * @param string           $redirect_to Redirect URL.
 * @param string           $requested   Requested URL.
 * @param \WP_User|\WP_Error $user      User object.
 * @return string
 */
function gac_login_redirect( $redirect_to, $requested, $user ) {
    if ( $user instanceof \WP_User ) {
        $uid = (int) $user->ID;

        if ( function_exists( 'gac_is_manager' ) && gac_is_manager( $uid ) ) {
            return admin_url( 'admin.php?page=gac-manager-reports' );
        }

        if ( function_exists( 'gac_is_professional' ) && gac_is_professional( $uid ) ) {
            return admin_url( 'admin.php?page=gac-professional-panel' );
        }
    }

    return $redirect_to;
}


/**
 * Sincroniza meta de perfil do GAC a partir do role (para usuários criados manualmente).
 *
 * @return void
 */
function gac_sync_profile_meta_from_roles() {
    if ( ! is_user_logged_in() ) {
        return;
    }

    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        return;
    }

    $type = (string) get_user_meta( $user_id, '_gac_profile_type', true );
    if ( '' !== $type ) {
        return;
    }

    $user = get_user_by( 'id', (int) $user_id );
    if ( ! ( $user instanceof \WP_User ) ) {
        return;
    }

    if ( in_array( 'gac_professional', (array) $user->roles, true ) ) {
        update_user_meta( (int) $user_id, '_gac_profile_type', 'professional' );
    } elseif ( in_array( 'gac_manager', (array) $user->roles, true ) ) {
        update_user_meta( (int) $user_id, '_gac_profile_type', 'manager' );
    }
}


/**
 * AJAX: retorna itens (títulos/âncoras) encontrados no conteúdo de uma instrução (post).
 *
 * @return void
 */
function gac_ajax_get_instruction_items() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Sem permissão.', 'gac' ) ), 403 );
    }

    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'gac_items_nonce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Nonce inválido.', 'gac' ) ), 400 );
    }

    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( ! $post_id ) {
        wp_send_json_success( array( 'items' => array() ) );
    }

    $cache_key = 'gac_instruction_items_' . $post_id;
    $cached    = get_transient( $cache_key );
    if ( false !== $cached && is_array( $cached ) ) {
        wp_send_json_success( array( 'items' => $cached ) );
    }

    $post = get_post( $post_id );
    if ( ! $post ) {
        wp_send_json_error( array( 'message' => __( 'Instrução não encontrada.', 'gac' ) ), 404 );
    }

    $html = (string) $post->post_content;

    // Keywords to ignore (intro sections). Filterable for maintainability.
    $intro_keywords = array(
        'introdução',
        'objetivo',
        'conceito',
        'definição',
        'contexto',
        'escopo',
        'visão geral',
        'resumo',
        'considerações',
        'referências',
        'glossário',
        'última atualização',
        'ultima atualização',
        'ultima atualizacao',
        'última atualizacao',
    );
    $intro_keywords = apply_filters( 'gac_instruction_item_intro_keywords', $intro_keywords, $post_id );

    $raw_items = array();

    // 1) Preferred source: anchors from index (<a href="#...">...</a>).
    if ( preg_match_all( '/<a\s+[^>]*href\s*=\s*["\']#([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $mm, PREG_SET_ORDER ) ) {
        $seen = array();
        foreach ( $mm as $m ) {
            $anchor = trim( html_entity_decode( (string) $m[1] ) );
            $text   = trim( wp_strip_all_tags( html_entity_decode( (string) $m[2] ) ) );

            if ( '' === $anchor || '' === $text || isset( $seen[ $anchor ] ) ) {
                continue;
            }
            $seen[ $anchor ] = true;

            $lower = mb_strtolower( $text, 'UTF-8' );
            $skip  = false;
            foreach ( $intro_keywords as $kw ) {
                $kw = trim( (string) $kw );
                if ( '' !== $kw && false !== mb_strpos( $lower, mb_strtolower( $kw, 'UTF-8' ) ) ) {
                    $skip = true;
                    break;
                }
            }
            if ( $skip ) {
                continue;
            }

            $num = '';
            if ( preg_match( '/^\s*(\d+(?:\.\d+)*)\s*/u', $text, $nm ) ) {
                $num = $nm[1];
            }

            $raw_items[] = array(
                'text'   => $text,
                'anchor' => $anchor,
                'num'    => $num,
            );
        }
    }

    // 2) Fallback: <li> items (when no index exists).
    if ( empty( $raw_items ) ) {
        $html_no_scripts = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
        $html_no_scripts = preg_replace( '#<style\b[^>]*>.*?</style>#is', '', $html_no_scripts );
        $wrapped         = '<div id="gac-wrap">' . $html_no_scripts . '</div>';

        libxml_use_internal_errors( true );
        $dom = new DOMDocument();
        $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_NOERROR | LIBXML_NOWARNING );
        libxml_clear_errors();

        $xpath = new DOMXPath( $dom );

        $li_nodes = $xpath->query( '//*[@id="gac-wrap"]//li' );
        if ( $li_nodes && $li_nodes->length ) {
            foreach ( $li_nodes as $li ) {
                $text = trim( preg_replace( '/\s+/', ' ', $li->textContent ) );
                if ( '' === $text ) {
                    continue;
                }

                $lower = mb_strtolower( $text, 'UTF-8' );
                $skip  = false;
                foreach ( $intro_keywords as $kw ) {
                    $kw = trim( (string) $kw );
                    if ( '' !== $kw && false !== mb_strpos( $lower, mb_strtolower( $kw, 'UTF-8' ) ) ) {
                        $skip = true;
                        break;
                    }
                }
                if ( $skip ) {
                    continue;
                }

                $num = '';
                if ( preg_match( '/^\s*(\d+(?:\.\d+)*)\s*/u', $text, $nm ) ) {
                    $num = $nm[1];
                }

                $raw_items[] = array(
                    'text'   => $text,
                    'anchor' => '',
                    'num'    => $num,
                );
            }
        }
    }

    // Decide cutoff (5/4/3/1) based on detected numeric prefixes.
    $cutoff    = 1;
    $max_first = 0;
    foreach ( $raw_items as $it ) {
        if ( empty( $it['num'] ) ) {
            continue;
        }
        $first = (int) explode( '.', (string) $it['num'] )[0];
        if ( $first > $max_first ) {
            $max_first = $first;
        }
    }
    if ( $max_first >= 5 ) {
        $cutoff = 5;
    } elseif ( $max_first >= 4 ) {
        $cutoff = 4;
    } elseif ( $max_first >= 3 ) {
        $cutoff = 3;
    }

    $cutoff = (int) apply_filters( 'gac_instruction_item_cutoff', $cutoff, $post_id, $raw_items );

    $base_url = get_permalink( $post_id );
    $payload  = array();

    foreach ( $raw_items as $it ) {
        $num = (string) $it['num'];
        if ( '' === $num ) {
            if ( $cutoff > 1 ) {
                continue;
            }
        } else {
            $first = (int) explode( '.', $num )[0];
            if ( $first < $cutoff ) {
                continue;
            }
        }

        $label = $it['text'];
        if ( '' !== $num && 0 !== strpos( $label, $num ) ) {
            $label = $num . ' — ' . $label;
        }

        $url = '';
        if ( ! empty( $it['anchor'] ) && $base_url ) {
            $url = $base_url . '#' . ltrim( (string) $it['anchor'], '#' );
        }

        $payload[] = array(
            'text'  => $label,
            'value' => $num, // used to fill "Item dentro da instrução"
            'url'   => $url,
        );
    }

    set_transient( $cache_key, $payload, 30 * MINUTE_IN_SECONDS );

    /* GAC items debug */
    if ( empty( $payload ) && function_exists( 'gac_log' ) ) {
        gac_log( 'Itens vazios para instruction_id=' . $post_id );
    }

    if ( function_exists( 'gac_log' ) ) {
        gac_log( 'instruction_items post_id=' . $post_id . ' count=' . count( $payload ) );
    }

    wp_send_json_success( array( 'items' => $payload ) );
}



/**
 * Esconde o #wpfooter apenas nas telas do GAC.
 * Motivo: em telas com abas/conteúdo dinâmico o footer pode aparecer "no meio" do layout.
 */
function gac_admin_print_footer_scripts_hide_wpfooter() {
    if ( ! function_exists( 'get_current_screen' ) ) {
        return;
    }

    $screen = get_current_screen();
    if ( empty( $screen ) || empty( $screen->id ) ) {
        return;
    }

    // Aplica somente em telas do GAC.
    if ( false === strpos( (string) $screen->id, 'gac' ) ) {
        return;
    }
    ?>
    <script>
    (function(){
        try{
            var f = document.getElementById('wpfooter');
            if (f) { f.style.display = 'none'; }
            var c = document.getElementById('wpbody-content');
            if (c) { c.style.paddingBottom = '20px'; }
        }catch(e){}
    })();
    </script>
    <?php
}



/**
 * Ajusta o título da página que contém o shortcode [gac_dashboard].
 */
function gac_filter_dashboard_page_title( $title, $post_id ) {
    if ( is_admin() ) {
        return $title;
    }
    if ( ! in_the_loop() || ! is_main_query() ) {
        return $title;
    }
    $post = get_post( $post_id );
    if ( ! $post instanceof WP_Post ) {
        return $title;
    }
    if ( has_shortcode( (string) $post->post_content, 'gac_dashboard' ) ) {
        if ( 'Painel do Técnico' === trim( wp_strip_all_tags( $title ) ) ) {
            return __( 'Painel do Profissional', 'gac' );
        }
    }
    return $title;
}
add_filter( 'the_title', 'gac_filter_dashboard_page_title', 10, 2 );