<?php
/**
 * Admin Dashboard (Controller de Abas) - Opção B.
 *
 * @package GAC
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$base_url = admin_url( 'admin.php?page=gac-admin-dashboard' );

// Abas (slugs simples e estáveis).
$tabs = array(
    'cadastro'      => array(
        'label' => __( 'Cadastro de Profissional', 'gac' ),
        'icon'  => 'dashicons-groups',
        'file'  => __DIR__ . '/partials/tabCadastroProfissionais.php',
    ),
    'painel-global' => array(
        'label' => __( 'Painel Global', 'gac' ),
        'icon'  => 'dashicons-dashboard',
        'file'  => __DIR__ . '/partials/tabPainelGlobal.php',
    ),
    'detalhes'      => array(
        'label' => __( 'Detalhes do Feedback', 'gac' ),
        'icon'  => 'dashicons-visibility',
        'file'  => __DIR__ . '/partials/tabDetalhesFeedback.php',
    ),
    'julgamento'    => array(
        'label' => __( 'Julgamento', 'gac' ),
        'icon'  => 'dashicons-hammer',
        'file'  => __DIR__ . '/partials/tabJulgamento.php',
    ),    'novo-feedback' => array(
        'label' => __( 'Novo Feedback', 'gac' ),
        'icon'  => 'dashicons-plus-alt2',
        'file'  => __DIR__ . '/partials/tabNovoFeedback.php',
    ),
);

// Tab atual (novo padrão: tab=slug). Compatível com legado: gac_admin_tab=tabCamelCase.
$current_tab = 'cadastro';

if ( isset( $_GET['tab'] ) ) {
    $current_tab = sanitize_key( wp_unslash( $_GET['tab'] ) );

// Compat: remove/redirect antiga aba "Alertas" para "Alertas".
if ( 'acessos-alertas' === $current_tab ) {
    wp_safe_redirect( add_query_arg( array( 'tab' => 'alertas' ), $base_url ) );
    exit;
}

} elseif ( isset( $_GET['gac_admin_tab'] ) ) {
    $legacy = sanitize_text_field( wp_unslash( $_GET['gac_admin_tab'] ) );
    // Mapeia tabs antigas (CamelCase) para slugs atuais.
    $legacy_map = array(
        'tabCadastroProfissionais' => 'cadastro',
        'tabPainelGlobal'          => 'painel-global',
        'tabDetalhesFeedback'      => 'detalhes',
        'tabJulgamento'            => 'julgamento',
        'tabNovoFeedback'          => 'novo-feedback',
        'tabAcessos'               => 'acessos',
        'tabAlertas'               => 'alertas',
        'tabAcessosAlertas'        => 'alertas',
    );
    if ( isset( $legacy_map[ $legacy ] ) ) {
        $current_tab = $legacy_map[ $legacy ];
    }
}

if ( ! isset( $tabs[ $current_tab ] ) ) {
    $current_tab = 'cadastro';
}
?>
<div class="gac-admin-dashboard-body gac-ui">
    <div class="container">
        <h2>
            <span class="dashicons dashicons-admin-generic" style="vertical-align:middle;margin-right:6px;"></span>
            <?php esc_html_e( 'Painel de Administração Consolidado', 'gac' ); ?>
        </h2>

        <?php
        // Exibe senha inicial/reset apenas uma vez (por alguns minutos) após o reset pelo admin.
        $show_pwd = isset( $_GET['gac_show_pwd'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_show_pwd'] ) ) : '';
        $uid_q    = isset( $_GET['gac_user_id'] ) ? absint( $_GET['gac_user_id'] ) : 0;

        if ( '1' === $show_pwd && $uid_q ) {
            $t_key = 'gac_init_pwd_' . (int) $uid_q . '_' . (int) get_current_user_id();
            $pwd   = get_transient( $t_key );

            if ( $pwd ) {
                delete_transient( $t_key );
                $u = get_user_by( 'id', (int) $uid_q );
                ?>
                <div class="notice notice-success">
                    <p>
                        <?php
                        echo esc_html__( 'Senha inicial gerada (copie e envie ao profissional):', 'gac' ) . ' ';
                        ?>
                        <input type="text" class="regular-text" readonly value="<?php echo esc_attr( $pwd ); ?>" style="max-width:280px;" />
                        <button type="button" class="button" data-gac-copy="<?php echo esc_attr( $pwd ); ?>" data-gac-label="<?php echo esc_attr__( 'Copiar', 'gac' ); ?>" data-gac-copied-label="<?php echo esc_attr__( 'Copiado', 'gac' ); ?>"><?php esc_html_e( 'Copiar', 'gac' ); ?></button>
                        <?php
                        if ( $u instanceof \WP_User ) {
                            echo ' — ' . esc_html__( 'Usuário:', 'gac' ) . ' <strong>' . esc_html( $u->user_login ) . '</strong>';
                        }
                        ?>
                    </p>
                    <p class="description"><?php esc_html_e( 'O profissional será obrigado a trocar a senha no primeiro acesso.', 'gac' ); ?></p>
                </div>
                <?php
            } else {
                ?>
                <div class="notice notice-warning"><p><?php esc_html_e( 'Senha não encontrada (expirada). Clique novamente em "Gerar nova senha" se precisar gerar outra.', 'gac' ); ?></p></div>
                <?php
            }
        }
        ?>


        <div class="nav-tab-wrapper" id="adminTabs" role="tablist" aria-label="<?php esc_attr_e( 'Abas do painel', 'gac' ); ?>">
            <?php foreach ( $tabs as $slug => $cfg ) : ?>
                <?php
                $is_active = ( $slug === $current_tab );
                $url       = add_query_arg( 'tab', $slug, $base_url );
                ?>
                <a
                    class="nav-tab <?php echo $is_active ? 'nav-tab-active' : ''; ?>"
                    href="<?php echo esc_url( $url ); ?>"
                    role="tab"
                    aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
                >
                    <span class="dashicons <?php echo esc_attr( $cfg['icon'] ); ?>" style="vertical-align:middle;margin-right:6px;"></span>
                    <?php echo esc_html( $cfg['label'] ); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="tab-content">
            <?php
            $file = $tabs[ $current_tab ]['file'];
            if ( file_exists( $file ) ) {
                require $file; // partial é conteúdo puro
            } else {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'Aba inválida.', 'gac' ) . '</p></div>';
            }
            ?>
        </div>
    </div>
</div></div>