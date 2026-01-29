<?php
/**
 * Aba: Acessos & Alertas (Gestor)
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

$date = isset( $_GET['gac_date'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_date'] ) ) : gmdate( 'Y-m-d' );
$team = isset( $_GET['gac_team'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_team'] ) ) : '';

?>
<div class="gac-card" style="margin-top:0;">
    <h3 style="margin-top:0;"><?php esc_html_e( 'Monitor de Acessos', 'gac' ); ?></h3>
    <p class="gac-muted"><?php esc_html_e( 'Acompanhe quem acessou o GAC no dia. O acesso é contabilizado quando o profissional abre o Painel do Profissional (shortcode).', 'gac' ); ?></p>

    <form method="get" class="gac-form-row" style="gap:12px;align-items:flex-end;display:flex;flex-wrap:wrap;">
        <input type="hidden" name="page" value="gac-admin-dashboard"/>
        <input type="hidden" name="tab" value="acessos-alertas"/>

        <div style="min-width:220px;">
            <label class="gac-label" for="gac_date"><?php esc_html_e( 'Data', 'gac' ); ?></label>
            <input class="regular-text" type="date" id="gac_date" name="gac_date" value="<?php echo esc_attr( $date ); ?>"/>
        </div>

        <div style="min-width:260px;">
            <label class="gac-label" for="gac_team"><?php esc_html_e( 'Equipe', 'gac' ); ?></label>
            <select id="gac_team" name="gac_team" class="regular-text">
                <option value=""><?php esc_html_e( 'Todas', 'gac' ); ?></option>
                <?php
                $teams = is_object( $module ) ? $module->get_teams() : array();
                foreach ( $teams as $t ) :
                    $selected = selected( $team, $t, false );
                    ?>
                    <option value="<?php echo esc_attr( $t ); ?>" <?php echo $selected; ?>><?php echo esc_html( $t ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <button class="button button-primary" type="submit"><?php esc_html_e( 'Filtrar', 'gac' ); ?></button>
        </div>
    </form>

    <?php
    if ( is_object( $module ) ) {
        echo $module->render_access_table( $date, $team ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    } else {
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Módulo indisponível.', 'gac' ) . '</p></div>';
    }
    ?>
</div>

<div class="gac-card">
    <h3 style="margin-top:0;"><?php esc_html_e( 'Alertas', 'gac' ); ?></h3>
    <p class="gac-muted"><?php esc_html_e( 'Envie alertas manuais para todos ou por equipe. O profissional verá o alerta uma única vez e precisará clicar em OK para dispensar.', 'gac' ); ?></p>

    <form method="post">
        <?php wp_nonce_field( 'gac_create_alert', 'gac_create_alert_nonce' ); ?>
        <input type="hidden" name="action" value="gac_create_alert"/>

        <div class="gac-form-row" style="display:flex;flex-wrap:wrap;gap:12px;">
            <div style="flex:1;min-width:240px;">
                <label class="gac-label" for="gac_alert_title"><?php esc_html_e( 'Título', 'gac' ); ?></label>
                <input type="text" id="gac_alert_title" name="gac_alert_title" class="regular-text" style="width:100%;" maxlength="120" required />
            </div>

            <div style="min-width:260px;">
                <label class="gac-label" for="gac_alert_team"><?php esc_html_e( 'Equipe (opcional)', 'gac' ); ?></label>
                <select id="gac_alert_team" name="gac_alert_team" class="regular-text" style="width:100%;">
                    <option value=""><?php esc_html_e( 'Todas as equipes', 'gac' ); ?></option>
                    <?php foreach ( $teams as $t ) : ?>
                        <option value="<?php echo esc_attr( $t ); ?>"><?php echo esc_html( $t ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div style="margin-top:12px;">
            
        <div style="min-width:260px;">
            <label class="gac-label" for="gac_alert_schedule"><?php esc_html_e( 'Agendar para (opcional)', 'gac' ); ?></label>
            <input type="datetime-local" id="gac_alert_schedule" name="gac_alert_schedule" class="regular-text" style="width:100%;" />
            <p class="description" style="margin-top:6px;"><?php esc_html_e( 'Se vazio, envia agora. Se preenchido, o alerta será enviado na data/hora (respeitando a janela 06–23).', 'gac' ); ?></p>
        </div>

<label class="gac-label" for="gac_alert_message"><?php esc_html_e( 'Mensagem', 'gac' ); ?></label>
            <textarea id="gac_alert_message" name="gac_alert_message" rows="5" class="large-text" required></textarea>
        </div>

        <p class="gac-form-actions">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Enviar alerta', 'gac' ); ?></button>
        </p>
    </form>

    <?php
    if ( is_object( $module ) ) {
        echo $module->render_recent_alerts(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>
</div>
