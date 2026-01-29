<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

$status_counts = \GAC\Feedbacks::get_status_counts();
$count_pending_professional = isset( $status_counts['pending_professional'] ) ? (int) $status_counts['pending_professional'] : 0;
$count_pending_manager      = isset( $status_counts['pending_manager'] ) ? (int) $status_counts['pending_manager'] : 0;
$count_closed               = isset( $status_counts['closed'] ) ? (int) $status_counts['closed'] : 0;
$count_total                = $count_pending_professional + $count_pending_manager + $count_closed;


$filter_status = isset( $_GET['filter_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['filter_status'] ) ) : 'all';
$filter_user   = isset( $_GET['filter_user'] ) ? absint( $_GET['filter_user'] ) : 0;

$allowed_status = array( 'all', 'pending_professional', 'pending_manager', 'closed' );
if ( ! in_array( $filter_status, $allowed_status, true ) ) {
    $filter_status = 'all';
}

$professionals_for_filter = \GAC\Feedbacks::get_professionals_for_filter();
$feedbacks_global         = \GAC\Feedbacks::get_global_list(
    array(
        'status'  => $filter_status,
        'user_id' => $filter_user,
        'limit'   => 200,
        'offset'  => 0,
    )
);

$base_url = admin_url( 'admin.php?page=gac-admin-dashboard' );
?>

<h2><span class="dashicons dashicons-dashboard gac-icon" aria-hidden="true"></span> <?php esc_html_e( 'Painel Global de Feedbacks', 'gac' ); ?></h2>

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

    <div class="gac-card gac-filter-card">
        <div class="gac-filter-row" role="group" aria-label="<?php echo esc_attr__( 'Filtros do Painel Global', 'gac' ); ?>">
            <div class="gac-field">
                <label for="filtro-status"><?php esc_html_e( 'Filtrar por Status:', 'gac' ); ?></label>
                <select id="filtro-status">
                    <option value="all" <?php selected( $filter_status, 'all' ); ?>><?php echo esc_html( sprintf( __( 'Todos os status (%s)', 'gac' ), isset( $status_counts['total'] ) ? (string) $status_counts['total'] : (string) $count_total ) ); ?></option>
                    <option value="pending_professional" <?php selected( $filter_status, 'pending_professional' ); ?>><?php echo esc_html( sprintf( __( 'Pendente do profissional (%s)', 'gac' ), (string) $count_pending_professional ) ); ?></option>
                    <option value="pending_manager" <?php selected( $filter_status, 'pending_manager' ); ?>><?php echo esc_html( sprintf( __( 'Pendente do gestor (%s)', 'gac' ), (string) $count_pending_manager ) ); ?></option>
                    <option value="closed" <?php selected( $filter_status, 'closed' ); ?>><?php echo esc_html( sprintf( __( 'Concluído (%s)', 'gac' ), (string) $count_closed ) ); ?></option>
                </select>
            </div>

            <div class="gac-field">
                <label for="filtro-profissional"><?php esc_html_e( 'Filtrar por Profissional:', 'gac' ); ?></label>
                <select id="filtro-profissional">
                    <option value="0"><?php echo esc_html( sprintf( __( 'Todos os profissionais (%s)', 'gac' ), count( (array) $professionals_for_filter ) ) ); ?></option>
                    <?php if ( ! empty( $professionals_for_filter ) ) : ?>
                        <?php foreach ( $professionals_for_filter as $p ) : ?>
                            <option value="<?php echo esc_attr( (string) $p->ID ); ?>" <?php selected( $filter_user, (int) $p->ID ); ?>>
                                <?php echo esc_html( (string) $p->display_name ); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="gac-field gac-field--action">
                <button type="button" id="gac_apply_global_filters" class="button button-primary gac-btn">
                    <?php esc_html_e( 'Aplicar filtros', 'gac' ); ?>
                </button>
            </div>
        </div>
    </div>

    <div class="data-list-container" id="painel-global-list">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="gac-th-center"><?php esc_html_e( 'Data', 'gac' ); ?></th>
                    <th class="gac-th-center"><?php esc_html_e( 'Profissional', 'gac' ); ?></th>
                    <th class="gac-th-center"><?php esc_html_e( 'Título', 'gac' ); ?></th>
                    <th class="gac-th-center"><?php esc_html_e( 'Tipo', 'gac' ); ?></th>
                        <th class="gac-th-center"><?php esc_html_e( 'Severidade', 'gac' ); ?></th>
                    <th class="gac-th-center"><?php esc_html_e( 'Status', 'gac' ); ?></th>
                    <th class="gac-th-center"><?php esc_html_e( 'Ações', 'gac' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( empty( $feedbacks_global ) ) : ?>
                    <tr>
                        <td colspan="7" style="text-align:center; padding: 18px;"><?php esc_html_e( 'Nenhum feedback encontrado para os filtros aplicados.', 'gac' ); ?></td>
                    </tr>
                <?php else : ?>
                    <?php foreach ( $feedbacks_global as $fb ) : ?>
                        <?php
                        $created = ! empty( $fb->created_at ) ? mysql2date( 'd/m/Y', (string) $fb->created_at ) : '';
                        $status = \GAC\Feedbacks::calculate_status( (array) $fb );

                        $status_label = __( 'Pendente', 'gac' );
                        $status_class = 'status-pendente';
if ( 'pending_manager' === $status ) {
                            $status_label = __( 'Avaliação', 'gac' );
                            $status_class = 'status-disputa';
                        } elseif ( 'closed' === $status ) {
                            $manager_reply_text = isset( $fb->manager_reply ) ? trim( (string) $fb->manager_reply ) : '';
                            if ( '' === $manager_reply_text ) {
                                $status_label = __( 'Concluído (Exceção)', 'gac' );
                            }
 $status_label = __( 'Concluído', 'gac' ); $status_class = 'status-julgamento'; }

                        $details_url = add_query_arg(
                            array(
                                'tab' => 'detalhes',
                                'feedback_id'   => absint( $fb->id ),
                            ),
                            $base_url
                        );

                        $judge_url = add_query_arg(
                            array(
                                'tab' => 'julgamento',
                                'feedback_id'   => absint( $fb->id ),
                            ),
                            $base_url
                        );
                        ?>
                        <tr>
                            <td class="date-col"><?php echo wp_kses_post( $created ); ?></td>
                            <td><i class="fas fa-user-circle"></i> <?php echo esc_html( (string) $fb->professional_name ); ?></td>
                            <?php
                            $msg_snippet = ! empty( $fb->message ) ? wp_html_excerpt( (string) $fb->message, 80, '…' ) : '';
                            $title_text  = ! empty( $fb->title ) ? (string) $fb->title : '';
                            if ( '' !== $msg_snippet && '' !== $title_text ) {
                                $display_title = sprintf( '%s (%s)', $msg_snippet, $title_text );
                            } elseif ( '' !== $msg_snippet ) {
                                $display_title = $msg_snippet;
                            } elseif ( '' !== $title_text ) {
                                $display_title = $title_text;
                            } else {
                                $display_title = '—';
                            }
                            ?>
                            <td><?php echo esc_html( $display_title ); ?></td>
                            <?php
                        $type_map = array(
                            'correction' => __( 'Correção', 'gac' ),
                            'info'       => __( 'Informação', 'gac' ),
                            'warning'    => __( 'Alerta', 'gac' ),
                        );
                        $sev_map = array(
                            'low'    => __( 'Baixa', 'gac' ),
                            'normal' => __( 'Normal', 'gac' ),
                            'high'   => __( 'Alta', 'gac' ),
                        );
                        $type_label = isset( $type_map[ (string) $fb->type ] ) ? $type_map[ (string) $fb->type ] : (string) $fb->type;
                        $sev_label  = isset( $sev_map[ (string) $fb->severity ] ) ? $sev_map[ (string) $fb->severity ] : (string) $fb->severity;
                    ?>
                        <td><?php echo esc_html( ! empty( $type_label ) ? $type_label : '—' ); ?></td>
                            <td><?php echo esc_html( ! empty( $sev_label ) ? $sev_label : '—' ); ?></td>
                            <td>
                                <span class="status-tag <?php echo esc_attr( $status_class ); ?>">
                                    <?php echo esc_html( $status_label ); ?>
                                </span>
                            </td>
                            <td class="actions-col">
                                <?php if ( 'pending_manager' === $status ) : ?>
                                    <a class="btn-action btn-judge" href="<?php echo esc_url( add_query_arg( array( 'page' => 'gac-admin-dashboard', 'tab' => 'julgamento', 'feedback_id' => absint( $fb->id ) ), admin_url( 'admin.php' ) ) ); ?>">
                                        <?php esc_html_e( 'Julgar', 'gac' ); ?>
                                    </a>
                                <?php else : ?>
                                    <a class="btn-action btn-details" href="<?php echo esc_url( add_query_arg( array( 'page' => 'gac-admin-dashboard', 'tab' => 'detalhes', 'feedback_id' => absint( $fb->id ) ), admin_url( 'admin.php' ) ) ); ?>">
                                        <?php esc_html_e( 'Detalhes', 'gac' ); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>