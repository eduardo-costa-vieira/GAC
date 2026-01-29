<?php
/**
 * Aba: Alertas (Gestor)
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

$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'gac-admin-dashboard';
$tab_key = ( 'gac-manager-reports' === $current_page ) ? 'gac_tab' : 'tab';
$tab_val = ( 'gac-manager-reports' === $current_page ) ? 'alertas' : 'alertas';

$teams = is_object( $module ) ? $module->get_teams_list() : array();

?>
<div class="gac-card" style="margin-top:0;">
    <h3 style="margin-top:0;"><?php esc_html_e( 'Alertas', 'gac' ); ?></h3>
    <p class="gac-muted"><?php esc_html_e( 'Envie alertas manuais para todos, por equipe ou para profissionais específicos (etapas futuras). O profissional vê 1x e dispensa com OK.', 'gac' ); ?></p>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gac-form-row" style="gap:12px;display:flex;flex-wrap:wrap;">
        <?php wp_nonce_field( 'gac_create_alert', 'gac_create_alert_nonce' ); ?>
        <input type="hidden" name="action" value="gac_create_alert"/>
        <div style="flex-basis:100%;min-width:320px;">
            <label class="gac-label"><?php esc_html_e( 'Enviar para', 'gac' ); ?></label>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <label><input type="radio" name="gac_alert_audience_choice" value="all" checked> <?php esc_html_e( 'Todos', 'gac' ); ?></label>
                <label><input type="radio" name="gac_alert_audience_choice" value="team"> <?php esc_html_e( 'Equipe', 'gac' ); ?></label>
                <label><input type="radio" name="gac_alert_audience_choice" value="many"> <?php esc_html_e( 'Selecionar profissionais', 'gac' ); ?></label>
            </div>
        </div>

<div id="gac-alert-team-wrap" style="min-width:260px;display:none;">
            <label class="gac-label" for="gac_alert_team"><?php esc_html_e( 'Equipe (opcional)', 'gac' ); ?></label>
            <select id="gac_alert_team" name="gac_alert_team" class="regular-text" style="width:100%;">
                <option value=""><?php esc_html_e( 'Todas as equipes', 'gac' ); ?></option>
                <?php foreach ( $teams as $t ) : ?>
                    <option value="<?php echo esc_attr( $t ); ?>"><?php echo esc_html( $t ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>




        <div style="flex-basis:100%;min-width:320px;">
            <label class="gac-label" for="gac_alert_title"><?php esc_html_e( 'Título', 'gac' ); ?></label>
            <input type="text" id="gac_alert_title" name="gac_alert_title" class="regular-text" style="width:100%;" maxlength="120" required />
        </div>

        

        <div style="flex-basis:100%;min-width:260px;">
            
        <div style="min-width:260px;">
            <label class="gac-label" for="gac_alert_schedule"><?php esc_html_e( 'Agendar para (opcional)', 'gac' ); ?></label>
            <input type="datetime-local" id="gac_alert_schedule" name="gac_alert_schedule" class="regular-text" style="width:100%;" />
            <p class="description" style="margin-top:6px;"><?php esc_html_e( 'Se vazio, envia agora. Se preenchido, o alerta será enviado na data/hora (respeitando a janela 06–23).', 'gac' ); ?></p>
        </div>


        <div style="flex-basis:100%;min-width:320px;display:none;" id="gac-alert-many-wrap">
            <label class="gac-label" for="gac_alert_user_search"><?php esc_html_e( 'Profissionais', 'gac' ); ?></label>
            <input type="text" id="gac_alert_user_search" class="regular-text" style="width:100%;" placeholder="<?php echo esc_attr__( 'Digite nome ou e-mail para buscar...', 'gac' ); ?>" autocomplete="off"/>
            <div id="gac_alert_user_results" style="border:1px solid rgba(0,0,0,0.08);border-radius:8px;background:#fff;max-height:220px;overflow:auto;display:none;margin-top:6px;"></div>
            <div id="gac_alert_user_selected" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;"></div>
            <p class="description" style="margin-top:6px;"><?php esc_html_e( 'Selecione um ou mais profissionais.', 'gac' ); ?></p>
        </div>


        <div style="flex-basis:100%;min-width:320px;margin-top:12px;">
            <label class="gac-label" for="gac_recurrence_type"><?php esc_html_e( 'Recorrência (opcional)', 'gac' ); ?></label>
            <select id="gac_recurrence_type" name="gac_recurrence_type" class="regular-text" style="width:100%;max-width:420px;">
                <option value="none"><?php esc_html_e( 'Sem recorrência', 'gac' ); ?></option>
                <option value="daily"><?php esc_html_e( 'Diária', 'gac' ); ?></option>
                <option value="weekly"><?php esc_html_e( 'Semanal (dias da semana)', 'gac' ); ?></option>
                <option value="monthly_dom"><?php esc_html_e( 'Mensal (dia do mês)', 'gac' ); ?></option>
                <option value="monthly_nth"><?php esc_html_e( 'Mensal (ex.: 2ª terça)', 'gac' ); ?></option>
            </select>
        </div>

        <div id="gac-recurrence-weekly" style="display:none;flex-basis:100%;min-width:320px;margin-top:10px;">
            <label class="gac-label"><?php esc_html_e( 'Dias da semana', 'gac' ); ?></label>
            <div style="display:flex;flex-wrap:wrap;gap:10px;">
                <?php
                $wd = array(
                    1 => __( 'Seg', 'gac' ),
                    2 => __( 'Ter', 'gac' ),
                    3 => __( 'Qua', 'gac' ),
                    4 => __( 'Qui', 'gac' ),
                    5 => __( 'Sex', 'gac' ),
                    6 => __( 'Sáb', 'gac' ),
                    0 => __( 'Dom', 'gac' ),
                );
                foreach ( $wd as $k => $lbl ) :
                    ?>
                    <label style="display:inline-flex;align-items:center;gap:6px;">
                        <input type="checkbox" name="gac_recur_weekdays[]" value="<?php echo esc_attr( (string) $k ); ?>" />
                        <?php echo esc_html( $lbl ); ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="gac-recurrence-monthly-dom" style="display:none;flex-basis:100%;min-width:320px;margin-top:10px;">
            <label class="gac-label" for="gac_recur_dom"><?php esc_html_e( 'Dia do mês', 'gac' ); ?></label>
            <input type="number" min="1" max="31" id="gac_recur_dom" name="gac_recur_dom" class="small-text" value="1" />
        </div>

        <div id="gac-recurrence-monthly-nth" style="display:none;flex-basis:100%;min-width:320px;margin-top:10px;">
            <label class="gac-label"><?php esc_html_e( 'Padrão', 'gac' ); ?></label>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <select name="gac_recur_nth" id="gac_recur_nth" class="regular-text" style="max-width:160px;">
                    <option value="1"><?php esc_html_e( '1ª', 'gac' ); ?></option>
                    <option value="2"><?php esc_html_e( '2ª', 'gac' ); ?></option>
                    <option value="3"><?php esc_html_e( '3ª', 'gac' ); ?></option>
                    <option value="4"><?php esc_html_e( '4ª', 'gac' ); ?></option>
                    <option value="last"><?php esc_html_e( 'Última', 'gac' ); ?></option>
                </select>
                <select name="gac_recur_weekday" id="gac_recur_weekday" class="regular-text" style="max-width:220px;">
                    <option value="1"><?php esc_html_e( 'Segunda', 'gac' ); ?></option>
                    <option value="2"><?php esc_html_e( 'Terça', 'gac' ); ?></option>
                    <option value="3"><?php esc_html_e( 'Quarta', 'gac' ); ?></option>
                    <option value="4"><?php esc_html_e( 'Quinta', 'gac' ); ?></option>
                    <option value="5"><?php esc_html_e( 'Sexta', 'gac' ); ?></option>
                    <option value="6"><?php esc_html_e( 'Sábado', 'gac' ); ?></option>
                    <option value="0"><?php esc_html_e( 'Domingo', 'gac' ); ?></option>
                </select>
            </div>
        </div>

<label class="gac-label" for="gac_alert_message"><?php esc_html_e( 'Mensagem', 'gac' ); ?></label>
            <textarea id="gac_alert_message" name="gac_alert_message" class="large-text" rows="4" required></textarea>
        </div>

        <div class="gac-form-actions" style="flex-basis:100%;">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Enviar alerta', 'gac' ); ?></button>
        </div>
    </form>

    <?php
    if ( is_object( $module ) ) {
        echo $module->render_recent_alerts(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>
</div>
