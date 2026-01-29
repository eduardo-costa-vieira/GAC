
    <?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

$feedback_id = isset( $_GET['feedback_id'] ) ? absint( $_GET['feedback_id'] ) : 0;
$fb = $feedback_id ? \GAC\Feedbacks::get_by_id( $feedback_id ) : null;

$base_url = admin_url( 'admin.php?page=gac-admin-dashboard' );
?>

<?php
$msg = isset( $_GET['gac_admin_msg'] ) ? sanitize_key( (string) wp_unslash( $_GET['gac_admin_msg'] ) ) : '';
if ( $msg ) :
    $map = array(
        'status_ok'  => array( 'success', __( 'Ação executada com sucesso.', 'gac' ) ),
        'status_err' => array( 'error', __( 'Não foi possível executar a ação.', 'gac' ) ),
        'judge_ok'   => array( 'success', __( 'Julgamento salvo com sucesso.', 'gac' ) ),
        'judge_err'  => array( 'error', __( 'Não foi possível salvar o julgamento.', 'gac' ) ),
        'created'    => array( 'success', __( 'Feedback criado com sucesso.', 'gac' ) ),
        'create_err' => array( 'error', __( 'Não foi possível criar o feedback.', 'gac' ) ),
        'nonce_fail' => array( 'error', __( 'Requisição inválida (nonce).', 'gac' ) ),
        'invalid'    => array( 'error', __( 'Parâmetros inválidos.', 'gac' ) ),
    );
    $type = isset( $map[ $msg ][0] ) ? $map[ $msg ][0] : 'info';
    $text = isset( $map[ $msg ][1] ) ? $map[ $msg ][1] : '';
    if ( $text ) :
        ?>
        <div class="notice notice-<?php echo esc_attr( $type ); ?>" style="margin: 10px 0 20px 0;">
            <p><?php echo esc_html( $text ); ?></p>
        </div>
        <?php
    endif;
endif;
?>

    <?php if ( ! $fb ) : ?>
        <div class="gac-card"><div class="no-data-message" id="julgamento-empty">
            <i class="fas fa-gavel" aria-hidden="true"></i>
            <p><?php esc_html_e( 'Nenhuma disputa selecionada para julgamento. Selecione um item no Painel Global para julgar.', 'gac' ); ?></p>
        </div></div>
    <?php else : ?>
        <?php
        $status = $derived_status ? (string) $derived_status : \GAC\Feedbacks::calculate_status( (array) $fb );
        ?>
        <div class="feedback-container-disputa" id="julgamento-content">
            <div class="feedback-main-content-disputa">
                <div class="breadcrumb" style="margin-top: 10px;">
                    <a data-tab-switch="painel-global" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'painel-global' ), $base_url ) ); ?>"><?php esc_html_e( 'Painel Global', 'gac' ); ?></a> / <?php esc_html_e( 'Julgamento de Disputa', 'gac' ); ?>
                </div>

                <header class="feedback-header">
                    <h2 class="feedback-title"><?php echo esc_html( sprintf( __( 'Julgamento de Disputa: %s - Profissional %s', 'gac' ), (string) $fb->title, (string) $fb->professional_name ) ); ?></h2>
                    <span class="status-tag status-julgamento"><i class="fas fa-balance-scale"></i> <?php echo esc_html( ('pending_manager' === $status || 'pending_manager' === $status) ? __( 'Avaliação', 'gac' ) : __( 'Status atual: ', 'gac' ) . $status ); ?></span>
                </header>

                <section class="feedback-message feedback-admin-message">
                    <h3><i class="fas fa-clipboard-list"></i> 1. <?php esc_html_e( 'Feedback Inicial (Gestor)', 'gac' ); ?></h3>
                    <p><?php echo wp_kses_post( (string) $fb->message ); ?></p>
                </section>

                <section class="feedback-message user-message">
                    <h3><i class="fas fa-user"></i> 2. <?php esc_html_e( 'Contestação do Profissional', 'gac' ); ?></h3>
                    <?php if ( ! empty( $fb->dispute_message ) ) : ?>
                        <p><?php echo wp_kses_post( (string) $fb->dispute_message ); ?></p>
                    <?php else : ?>
                        <p><?php esc_html_e( 'Este feedback ainda não possui contestação registrada.', 'gac' ); ?></p>
                    <?php endif; ?>
                </section>

                <section class="action-form-disputa">
                    <h3><span class="dashicons dashicons-hammer" style="vertical-align:middle;margin-right:6px;"></span> 3. <?php esc_html_e( 'Julgamento Final e Fechamento do Ciclo', 'gac' ); ?></h3>

                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'gac_admin_dashboard_judge', 'gac_nonce' ); ?>
                        <input type="hidden" name="action" value="gac_admin_feedback_judge" />
                        <input type="hidden" name="feedback_id" value="<?php echo esc_attr( (string) absint( $fb->id ) ); ?>" />

                        <div class="form-group" style="margin-top: 5px; flex-direction: row; align-items: center;">
                            <label for="julgamentoFinal" style="font-weight: 700; min-width: 150px;"><?php esc_html_e( 'Decisão Final:', 'gac' ); ?></label>
                            <select name="decision" required="">
                                    <option value=""><?php esc_html_e( 'Escolha...', 'gac' ); ?></option>
                                    <option value="denied"><?php esc_html_e( 'Negada', 'gac' ); ?></option>
                                    <option value="accepted"><?php esc_html_e( 'Aceito', 'gac' ); ?></option>
                                    <option value="partial"><?php esc_html_e( 'Aceito em parte', 'gac' ); ?></option>
                                </select>
                        </div>

                        <textarea id="julgamentoDescricao" name="manager_reply" placeholder="<?php esc_attr_e( 'Descreva a decisão final...', 'gac' ); ?>" required="" rows="6" style="width:100%; margin-top: 10px;"></textarea>

                        <button class="button button-primary gac-btn-spaced" type="submit">
                            <i class="fas fa-gavel"></i> <?php esc_html_e( 'Finalizar julgamento', 'gac' ); ?>
                        </button>
                    </form>
                </section>
            </div>
        </div>
    <?php endif; ?>
