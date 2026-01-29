<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

$feedback_id = isset( $_GET['feedback_id'] ) ? absint( $_GET['feedback_id'] ) : 0;
$fb = $feedback_id ? \GAC\Feedbacks::get_by_id( $feedback_id ) : null;
$derived_status = $fb ? \GAC\Feedbacks::reconcile_status( $fb ) : '';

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
        <div class="gac-card"><div class="no-data-message" id="detalhes-empty">
            <i class="fas fa-search-plus" aria-hidden="true"></i>
            <p><?php esc_html_e( 'Nenhum feedback selecionado. Volte ao Painel Global e clique em “Detalhes”.', 'gac' ); ?></p>
        </div></div>
    <?php else : ?>
        <?php
        $status = $derived_status ? (string) $derived_status : \GAC\Feedbacks::calculate_status( (array) $fb );
        $status_label = __( 'Aceito', 'gac' );
        $status_style = 'background: #e3f2fd; color: #1565c0; border: 1px solid #90caf9;';

        if ( 'pending_manager' === $status || 'pending_manager' === $status ) {
            $status_label = __( 'Avaliação', 'gac' );
            $status_style = 'background: #fff8e1; color: #ff8f00; border: 1px solid #ffe082;';
        } elseif ( 'closed' === $status ) {
            $status_label = __( 'Concluído', 'gac' );
            $status_style = 'background: #e8f5e9; color: #2e7d32; border: 1px solid #a5d6a7;';
        }

        $meta = array();
        if ( ! empty( $fb->attachments ) ) {
            $decoded = json_decode( (string) $fb->attachments, true );
            if ( is_array( $decoded ) ) { $meta = $decoded; }
        }
        ?>

        <div class="feedback-container-disputa" id="detalhes-content">
            <div class="
                <?php
                // Itens selecionados na instrução (salvo em fb->items como JSON).
                $selected_items = array();
                if ( ! empty( $fb->items ) ) {
                    $decoded_items = json_decode( (string) $fb->items, true );
                    if ( is_array( $decoded_items ) ) {
                        $selected_items = $decoded_items;
                    }
                }
                ?>
                <?php if ( ! empty( $selected_items ) ) : ?>
                    <div class="feedback-selected-items" style="margin-top:12px;">
                        <p><strong><?php esc_html_e( 'Itens selecionados:', 'gac' ); ?></strong></p>
                        <ul style="margin:6px 0 0 18px;">
                            <?php foreach ( $selected_items as $it ) :
                                $it_text = isset( $it['text'] ) ? (string) $it['text'] : '';
                                $it_url  = isset( $it['url'] ) ? (string) $it['url'] : '';
                                if ( '' === trim( $it_text ) ) { continue; }
                                ?>
                                <li>
                                    <?php echo esc_html( $it_text ); ?>
                                    <?php if ( $it_url ) : ?>
                                        <a class="gac-item-link" href="<?php echo esc_url( $it_url ); ?>" target="_blank" rel="noopener" style="margin-left:6px;"><?php esc_html_e( 'ver', 'gac' ); ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
feedback-main-content-disputa">
                <div class="breadcrumb" style="margin-top: 10px;">
                    <a data-tab-switch="painel-global" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'painel-global' ), $base_url ) ); ?>"><?php esc_html_e( 'Painel Global', 'gac' ); ?></a> / <?php esc_html_e( 'Detalhes do Feedback', 'gac' ); ?>
                </div>

                <header class="feedback-header">
                    <h2 class="feedback-title"><?php echo esc_html( sprintf( __( 'Detalhes do Feedback: %s - Profissional %s', 'gac' ), (string) $fb->title, (string) $fb->professional_name ) ); ?></h2>
                    <span class="status-tag status-julgamento" style="<?php echo esc_attr( $status_style ); ?>"><i class="fas fa-clock"></i> <?php echo esc_html( $status_label ); ?></span>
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
                <section class="feedback-message admin-message">
                    <h3><i class="fas fa-user-check"></i> 3. <?php esc_html_e( 'Resposta do Gestor (Julgamento)', 'gac' ); ?></h3>
                    <?php if ( ! empty( $fb->manager_reply ) ) : ?>
                        <p><?php echo wp_kses_post( (string) $fb->manager_reply ); ?></p>
                    <?php elseif ( ! empty( $fb->resolved_at ) ) : ?>
                        <p><?php esc_html_e( 'Este feedback foi concluído, mas não há uma resposta do gestor registrada.', 'gac' ); ?></p>
                    <?php else : ?>
                        <p><?php esc_html_e( 'Ainda não há julgamento/resposta do gestor para este feedback.', 'gac' ); ?></p>
                    <?php endif; ?>
                    <?php if ( ! empty( $fb->resolved_at ) ) : ?>
                        <p><small><strong><?php esc_html_e( 'Concluído em:', 'gac' ); ?></strong> <?php echo esc_html( (string) $fb->resolved_at ); ?></small></p>
                    <?php endif; ?>
                </section>


                <section class="action-form-disputa">
        <h3><i class="fas fa-reply"></i> <?php esc_html_e( 'Ação do Administrador', 'gac' ); ?></h3>

        <?php if ( empty( $fb ) ) : ?>
            <p><?php esc_html_e( 'Feedback inválido.', 'gac' ); ?></p>

        <?php elseif ( 'pending_manager' === $status ) : ?>
            <p><?php esc_html_e( 'Este feedback possui contestação do profissional e aguarda julgamento.', 'gac' ); ?></p>
            <a class="button button-primary" href="<?php echo esc_url( add_query_arg( array( 'page' => 'gac-admin-dashboard', 'tab' => 'julgamento', 'feedback_id' => (int) $fb->id ), admin_url( 'admin.php' ) ) ); ?>">
                <?php esc_html_e( 'Julgar', 'gac' ); ?>
            </a>

        <?php elseif ( 'pending_professional' === $status ) : ?>
            <p><?php esc_html_e( 'Regra: feedback pendente do profissional não pode ser concluído normalmente. Use apenas em exceções (mudança de equipe / desligamento).', 'gac' ); ?></p>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'gac_admin_feedback_force_close' ); ?>
                <input type="hidden" name="action" value="gac_admin_feedback_force_close" />
                <input type="hidden" name="feedback_id" value="<?php echo esc_attr( (string) absint( $fb->id ) ); ?>" />

                <div class="form-group">
                    <label for="gac_force_close_reason"><strong><?php esc_html_e( 'Motivo (obrigatório):', 'gac' ); ?></strong></label>
                    <textarea id="gac_force_close_reason" name="reason" rows="4" style="width:100%;" required></textarea>
                </div>

                <p>
                    <label>
                        <input type="checkbox" name="confirm" value="1" required />
                        <?php esc_html_e( 'Confirmo que é uma exceção e desejo concluir este feedback.', 'gac' ); ?>
                    </label>
                </p>

                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Concluir por exceção', 'gac' ); ?></button>
            </form>

        <?php else : ?>
            <p><?php esc_html_e( 'Feedback concluído. Nenhuma ação disponível.', 'gac' ); ?></p>
        <?php endif; ?>
</section>
            </div>

            <aside class="feedback-sidebar-disputa">
                <div class="card sidebar-card">

    <h4><i class="fas fa-info-circle"></i> <?php esc_html_e( 'Dados do Feedback', 'gac' ); ?></h4>
                    <p><strong><?php esc_html_e( 'Profissional:', 'gac' ); ?></strong> <?php echo esc_html( (string) $fb->professional_name ); ?></p>
                    <p><strong><?php esc_html_e( 'Gestor:', 'gac' ); ?></strong> <?php echo esc_html( (string) $fb->manager_name ); ?></p>
                    <p><strong><?php esc_html_e( 'Tipo:', 'gac' ); ?></strong> <?php echo esc_html( (string) $fb->type ); ?></p>
                    <p><strong><?php esc_html_e( 'Severidade:', 'gac' ); ?></strong> <?php echo esc_html( (string) $fb->severity ); ?></p>
                    <?php if ( ! empty( $fb->instruction_id ) ) : ?>
                        <p><strong><?php esc_html_e( 'Instrução:', 'gac' ); ?></strong> #<?php echo esc_html( (string) absint( $fb->instruction_id ) ); ?> <?php echo esc_html( (string) $fb->instruction_title ); ?></p>
                    <?php endif; ?>
                    <?php if ( ! empty( $meta['atendimento_id'] ) ) : ?>
                        <p><strong><?php esc_html_e( 'Chamado:', 'gac' ); ?></strong> <?php echo esc_html( (string) $meta['atendimento_id'] ); ?></p>
                    <?php endif; ?>
                    <?php if ( ! empty( $meta['reference'] ) ) : ?>
                        <p><strong><?php esc_html_e( 'Referência:', 'gac' ); ?></strong> <a class="link-action" href="<?php echo esc_url( (string) $meta['reference'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Abrir link', 'gac' ); ?></a></p>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    <?php endif; ?>
