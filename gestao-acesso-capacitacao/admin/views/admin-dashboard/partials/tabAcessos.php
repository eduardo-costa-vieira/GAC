<?php
/**
 * Aba: Acessos (Gestor)
 *
 * @package GAC
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'gac_is_manager' ) || ! gac_is_manager() ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'Acesso negado.', 'gac' ) . '</p></div>';
    return;
}

$module = null;
if ( class_exists( '\\GAC\\Access_Alerts' ) ) {
    $module = new \GAC\Access_Alerts();
}

$teams = is_object( $module ) ? $module->get_teams_list() : array();

$date = isset( $_GET['gac_date'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_date'] ) ) : gmdate( 'Y-m-d' );
$team = isset( $_GET['gac_team'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_team'] ) ) : '';
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'gac-admin-dashboard';
$tab_key = ( 'gac-manager-reports' === $current_page ) ? 'gac_tab' : 'tab';
$tab_val = ( 'gac-manager-reports' === $current_page ) ? 'acessos' : 'acessos';

$paged = isset( $_GET['gac_paged'] ) ? max( 1, absint( $_GET['gac_paged'] ) ) : 1;

?>
<div class="gac-card" style="margin-top:0;">
    <h3 style="margin-top:0;"><?php esc_html_e( 'Acessos', 'gac' ); ?></h3>
    <p class="gac-muted"><?php esc_html_e( 'Acompanhe quem acessou o GAC no dia. O acesso é contabilizado quando o profissional abre o Painel do Profissional (shortcode).', 'gac' ); ?></p>

    <?php
    if ( is_object( $module ) ) {
        echo $module->render_team_dashboard( $date ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>

    <form method="get" class="gac-form-row" style="gap:12px;align-items:flex-end;display:flex;flex-wrap:wrap;">
        <input type="hidden" name="page" value="<?php echo esc_attr( $current_page ); ?>"/>
        <input type="hidden" name="<?php echo esc_attr( $tab_key ); ?>" value="<?php echo esc_attr( $tab_val ); ?>"/>

        <div style="min-width:220px;">
            <label class="gac-label" for="gac_date"><?php esc_html_e( 'Data', 'gac' ); ?></label>
            <input class="regular-text" type="date" id="gac_date" name="gac_date" value="<?php echo esc_attr( $date ); ?>"/>
        </div>

        <div style="min-width:260px;">
            <label class="gac-label" for="gac_team"><?php esc_html_e( 'Equipe', 'gac' ); ?></label>
            <select id="gac_team" name="gac_team" class="regular-text">
                <option value=""><?php esc_html_e( 'Todas', 'gac' ); ?></option>
                <?php foreach ( $teams as $t ) : ?>
                    <option value="<?php echo esc_attr( $t ); ?>" <?php selected( $team, $t ); ?>><?php echo esc_html( $t ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <button class="button button-primary" type="submit"><?php esc_html_e( 'Filtrar', 'gac' ); ?></button>
        </div>
    </form>

    <?php
    if ( is_object( $module ) ) {
        echo $module->render_access_table( $date, $team, $paged ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    } else {
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Módulo indisponível.', 'gac' ) . '</p></div>';
    }
    ?>
</div>
