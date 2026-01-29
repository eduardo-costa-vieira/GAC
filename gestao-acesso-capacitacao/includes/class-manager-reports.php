<?php
/**
 * Painel do Gestor - relatórios, disputas e exportações.
 *
 * @package GAC
 */

namespace GAC;

if ( class_exists( 'GAC\\Manager_Reports' ) ) {
    return;
}

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe principal do Painel do Gestor.
 */
class Manager_Reports {

    /**
     * Construtor.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
        add_action( 'admin_post_gac_export_by_tech', array( $this, 'handle_export_by_tech' ) );
        add_action( 'admin_post_gac_export_by_instruction', array( $this, 'handle_export_by_instruction' ) );
        add_action( 'admin_post_gac_resolve_dispute', array( $this, 'handle_resolve_dispute' ) );
    }

    /**
     * Registra submenu no menu GAC.
     */
    public function register_menu() {
        add_submenu_page(
            'gac-main',
            __( 'Painel do Gestor', 'gac' ),
            __( 'Painel do Gestor', 'gac' ),
            'manage_options',
            'gac-manager-reports',
            array( $this, 'render_page' )
        );
    }

    /**
     * Renderiza a página principal (tabs).
     */
    public function render_page() {
        if ( ! gac_is_manager() ) {
            return;
        }

        $tab = isset( $_GET['gac_tab'] ) ? sanitize_key( wp_unslash( $_GET['gac_tab'] ) ) : 'techs'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        ?>
        <div class="wrap gac-admin-dashboard-body gac-ui gac-manager-reports">
            <div class="container">
                <h2><span class="dashicons dashicons-chart-bar" style="vertical-align:middle;margin-right:6px;"></span> <?php esc_html_e( 'GAC - Painel do Gestor', 'gac' ); ?></h2>

                <div class="tabs">
                    <?php
                    $base_url = admin_url( 'admin.php?page=gac-manager-reports' );

                    $tabs_ui = array(
                        'instructions' => array(
                            'label' => __( 'Revisão das Instruções', 'gac' ),
                            'icon'  => 'dashicons-welcome-learn-more',
                        ),
                        'techs'        => array(
                            'label' => __( 'Atividades e Ranking', 'gac' ),
                            'icon'  => 'dashicons-chart-line',
                        ),
                        'disputes'     => array(
                            'label' => __( 'Disputas (monitoramento)', 'gac' ),
                            'icon'  => 'dashicons-warning',
                        ),
                        'exports'      => array(
                            'label' => __( 'Exportações', 'gac' ),
                            'icon'  => 'dashicons-download',
                        ),
                    );

                    foreach ( $tabs_ui as $k => $cfg ) :
                        $url     = add_query_arg( array( 'gac_tab' => $k ), $base_url );
                        $active  = ( $k === $tab ) ? ' active' : '';
                        ?>
                        <a href="<?php echo esc_url( $url ); ?>" class="tab-button<?php echo esc_attr( $active ); ?>">
                            <span class="dashicons <?php echo esc_attr( $cfg['icon'] ); ?>" aria-hidden="true"></span>
                            <?php echo esc_html( $cfg['label'] ); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="tab-content">
                    <div class="tab-pane active">
        <?php

        switch ( $tab ) {
            case 'instructions':
                $this->render_instructions_tab();
                break;
            case 'disputes':
                $this->render_disputes_tab();
                break;
            case 'gamification':
                $this->render_gamification_tab();
                break;
            case 'exports':
                $this->render_exports_tab();
                break;
            case 'techs':
            default:
                $this->render_techs_tab();
                break;
        }

        echo '</div></div></div></div>';
    }

    /**
     * Tab: Técnicos × Instruções pendentes.
     */
    protected function render_techs_tab() {
        global $wpdb;

        $levels   = Settings::get_levels();
        $level    = isset( $_GET['gac_level'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $per_page = 10;
        $offset   = ( $page - 1 ) * $per_page;

        $user_table = $wpdb->users;
        $meta_table = $wpdb->usermeta;
        $prog_table = $wpdb->prefix . 'gac_user_progress';

        $where_level = '';
        $params      = array();

        if ( '' !== $level && 'all' !== $level ) {
            $where_level = 'AND umeta.meta_value = %s';
            $params[]    = strtoupper( $level );
        }

        $sql_count = "
            SELECT COUNT(DISTINCT u.ID)
            FROM {$user_table} u
            INNER JOIN {$meta_table} umeta
                ON umeta.user_id = u.ID
                AND umeta.meta_key = '_gac_level'
            WHERE 1=1
            {$where_level}
        ";

        $total_users = (int) $wpdb->get_var(
            $params ? $wpdb->prepare( $sql_count, $params ) : $sql_count
        );

        $sql = "
            SELECT u.ID, u.display_name, u.user_email,
                MAX(CASE WHEN umeta.meta_key = '_gac_level' THEN umeta.meta_value END) AS level,
                SUM(CASE WHEN p.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
                SUM(CASE WHEN p.status = 'pending' OR p.status IS NULL THEN 1 ELSE 0 END) AS pending_count
            FROM {$user_table} u
            INNER JOIN {$meta_table} umeta
                ON umeta.user_id = u.ID
                AND umeta.meta_key = '_gac_level'
            LEFT JOIN {$prog_table} p
                ON p.user_id = u.ID
            WHERE 1=1
            {$where_level}
            GROUP BY u.ID, u.display_name, u.user_email
            ORDER BY u.display_name ASC
            LIMIT %d OFFSET %d
        ";

        $params_list   = $params;
        $params_list[] = $per_page;
        $params_list[] = $offset;

        $results = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params_list
            )
        );

        $total_pages = $total_users > 0 ? (int) ceil( $total_users / $per_page ) : 1;

        ?>
        <form method="get" style="margin-top: 16px;">
            <input type="hidden" name="page" value="gac-manager-reports" />
            <input type="hidden" name="gac_tab" value="techs" />
            <label for="gac_level_filter"><strong><?php esc_html_e( 'Filtrar por nível:', 'gac' ); ?></strong></label>
            <select name="gac_level" id="gac_level_filter">
                <option value="all"><?php esc_html_e( 'Todos os níveis', 'gac' ); ?></option>
                <?php foreach ( $levels as $lv ) : ?>
                    <option value="<?php echo esc_attr( $lv ); ?>" <?php selected( $level, $lv ); ?>>
                        <?php echo esc_html( $lv ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button"><?php esc_html_e( 'Filtrar', 'gac' ); ?></button>
        </form>

        <table class="widefat fixed striped" style="margin-top:16px;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Técnico', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'E-mail', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Nível', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Pendentes', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Concluídas', 'gac' ); ?></th>
                    <th><?php esc_html_e( '% Concluído', 'gac' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! empty( $results ) ) : ?>
                    <?php foreach ( $results as $row ) : ?>
                        <?php
                        $pending   = (int) $row->pending_count;
                        $completed = (int) $row->completed_count;
                        $total     = $pending + $completed;
                        $percent   = $total > 0 ? round( ( $completed / $total ) * 100 ) : 0;
                        ?>
                        <tr>
                            <td><?php echo esc_html( $row->display_name ); ?></td>
                            <td><?php echo esc_html( $row->user_email ); ?></td>
                            <td><?php echo esc_html( $row->level ); ?></td>
                            <td><?php echo esc_html( $pending ); ?></td>
                            <td><?php echo esc_html( $completed ); ?></td>
                            <td><?php echo esc_html( $percent ); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                <?php else : ?>
                    <tr>
                        <td colspan="6"><?php esc_html_e( 'Nenhum técnico encontrado para os filtros selecionados.', 'gac' ); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php $this->render_pagination( $page, $total_pages, 'gac-manager-reports', 'techs', array( 'gac_level' => $level ) ); ?>
        <?php
    }

    /**
     * Tab: Instruções × Quem ainda não concluiu.
     */
    protected function render_instructions_tab() {
        global $wpdb;

        $levels      = Settings::get_levels();
        $level       = isset( $_GET['gac_level'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $page        = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $per_page    = 10;
        $offset      = ( $page - 1 ) * $per_page;
        $instr_table = $wpdb->prefix . 'gac_instructions';
        $prog_table  = $wpdb->prefix . 'gac_user_progress';
        $fb_table    = $wpdb->prefix . 'gac_feedbacks';

        $where_level = '';
        $params      = array();

        if ( '' !== $level && 'all' !== $level ) {
            $where_level = 'WHERE i.level_required = %s';
            $params[]    = strtoupper( $level );
        }

        $sql_count = "
            SELECT COUNT(*)
            FROM {$instr_table} i
            {$where_level}
        ";

        $total_instructions = (int) $wpdb->get_var(
            $params ? $wpdb->prepare( $sql_count, $params ) : $sql_count
        );

        $sql = "
            SELECT
                i.id,
                i.title,
                i.level_required,
                COUNT(DISTINCT CASE WHEN p.status = 'completed' THEN p.user_id END) AS completed_count,
                COUNT(DISTINCT CASE WHEN p.status = 'pending' OR p.status IS NULL THEN p.user_id END) AS pending_count,
                COUNT(DISTINCT CASE WHEN f.status = 'pending_manager' THEN f.user_id END) AS disputed_count
            FROM {$instr_table} i
            LEFT JOIN {$prog_table} p
                ON p.instruction_id = i.id
            LEFT JOIN {$fb_table} f
                ON f.instruction_id = i.id
            {$where_level}
            GROUP BY i.id, i.title, i.level_required
            ORDER BY i.title ASC
            LIMIT %d OFFSET %d
        ";

        $params_list   = $params;
        $params_list[] = $per_page;
        $params_list[] = $offset;

        $instructions = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $params_list
            )
        );

        $total_pages = $total_instructions > 0 ? (int) ceil( $total_instructions / $per_page ) : 1;

        ?>
        <form method="get" style="margin-top: 16px;">
            <input type="hidden" name="page" value="gac-manager-reports" />
            <input type="hidden" name="gac_tab" value="instructions" />
            <label for="gac_level_filter_instr"><strong><?php esc_html_e( 'Filtrar por nível:', 'gac' ); ?></strong></label>
            <select name="gac_level" id="gac_level_filter_instr">
                <option value="all"><?php esc_html_e( 'Todos os níveis', 'gac' ); ?></option>
                <?php foreach ( $levels as $lv ) : ?>
                    <option value="<?php echo esc_attr( $lv ); ?>" <?php selected( $level, $lv ); ?>>
                        <?php echo esc_html( $lv ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button"><?php esc_html_e( 'Filtrar', 'gac' ); ?></button>
        </form>

        <table class="widefat fixed striped" style="margin-top:16px;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Instrução', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Nível', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Concluíram', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Em disputa', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Pendentes', 'gac' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! empty( $instructions ) ) : ?>
                    <?php foreach ( $instructions as $instr ) : ?>
                        <tr>
                            <td><?php echo esc_html( $instr->title ); ?></td>
                            <td><?php echo esc_html( $instr->level_required ? $instr->level_required : '-' ); ?></td>
                            <td><?php echo esc_html( (int) $instr->completed_count ); ?></td>
                            <td><?php echo esc_html( (int) $instr->disputed_count ); ?></td>
                            <td>
                                <?php
                                echo esc_html( (int) $instr->pending_count );
                                $details_url = add_query_arg(
                                    array(
                                        'page'      => 'gac-manager-reports',
                                        'gac_tab'   => 'instructions',
                                        'detail_id' => (int) $instr->id,
                                        'gac_level' => $level ? $level : 'all',
                                    ),
                                    admin_url( 'admin.php' )
                                );
                                ?>
                                <br />
                                <a href="<?php echo esc_url( $details_url ); ?>" class="button button-small">
                                    <?php esc_html_e( 'Ver detalhes', 'gac' ); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else : ?>
                    <tr>
                        <td colspan="5"><?php esc_html_e( 'Nenhuma instrução encontrada para os filtros selecionados.', 'gac' ); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php $this->render_pagination( $page, $total_pages, 'gac-manager-reports', 'instructions', array( 'gac_level' => $level ) ); ?>

        <?php
        $detail_id = isset( $_GET['detail_id'] ) ? (int) $_GET['detail_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $detail_id > 0 ) {
            $this->render_instruction_details( $detail_id );
        }
    }

    /**
     * Detalhes de uma instrução: técnicos pendentes.
     */
    protected function render_instruction_details( $instruction_id ) {
        global $wpdb;

        $instruction_id = (int) $instruction_id;

        $instr_table = $wpdb->prefix . 'gac_instructions';
        $prog_table  = $wpdb->prefix . 'gac_user_progress';
        $user_table  = $wpdb->users;
        $meta_table  = $wpdb->usermeta;

        $instruction = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$instr_table} WHERE id = %d",
                $instruction_id
            )
        );

        if ( ! $instruction ) {
            return;
        }

        $pending_users = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT u.ID, u.display_name, u.user_email,
                    umeta.meta_value AS level,
                    COALESCE(p.status, 'pending') AS status
                FROM {$user_table} u
                INNER JOIN {$meta_table} umeta
                    ON umeta.user_id = u.ID
                    AND umeta.meta_key = '_gac_level'
                LEFT JOIN {$prog_table} p
                    ON p.user_id = u.ID
                    AND p.instruction_id = %d
                WHERE (p.status IS NULL OR p.status = 'pending')
                ORDER BY u.display_name ASC
                ",
                $instruction_id
            )
        );

        ?>
        <h3 style="margin-top:24px;">
            <?php
            printf(
                /* translators: %s: título da instrução */
                esc_html__( 'Detalhes da instrução: %s', 'gac' ),
                esc_html( $instruction->title )
            );
            ?>
        </h3>
        <table class="widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Técnico', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'E-mail', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Nível', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'gac' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! empty( $pending_users ) ) : ?>
                    <?php foreach ( $pending_users as $row ) : ?>
                        <tr>
                            <td><?php echo esc_html( $row->display_name ); ?></td>
                            <td><?php echo esc_html( $row->user_email ); ?></td>
                            <td><?php echo esc_html( $row->level ); ?></td>
                            <td><?php echo esc_html( $row->status ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else : ?>
                    <tr>
                        <td colspan="4"><?php esc_html_e( 'Nenhum técnico pendente para esta instrução.', 'gac' ); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Tab: Feedbacks em disputa.
     */
    protected function render_disputes_tab() {
        global $wpdb;

        echo '<div class="no-data-message" style="margin-bottom:15px;">' . esc_html__( 'Aqui você acompanha as disputas. O julgamento/decisão é feito na aba "Julgamento de Disputa" do painel Admin.', 'gac' ) . '</div>';

if ( isset( $_GET['updated'] ) && '1' === $_GET['updated'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            echo '<div class="updated notice"><p>' . esc_html__( 'Disputa atualizada com sucesso.', 'gac' ) . '</p></div>';
        }

        // ID de feedback selecionado para resposta.
        $feedback_id = isset( $_GET['feedback_id'] ) ? (int) $_GET['feedback_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        // Formulário de resposta aparece ANTES da tabela,
        // para ficar visível logo após clicar em "Responder".
        if ( $feedback_id > 0 ) {
            $this->render_dispute_reply_form( $feedback_id );
            echo '<hr />';
        }

        $page      = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $per_page  = 10;
        $offset    = ( $page - 1 ) * $per_page;
        $table     = $wpdb->prefix . 'gac_feedbacks';
        $user_table = $wpdb->users;
        $instr_table = $wpdb->prefix . 'gac_instructions';

        $sql_count = "
            SELECT COUNT(*)
            FROM {$table}
            WHERE dispute_message IS NOT NULL AND dispute_message <> '' AND ( manager_reply IS NULL OR manager_reply = '' )
        ";

        $total_disputes = (int) $wpdb->get_var( $sql_count );

        $sql = "
            SELECT f.*, u.display_name AS tech_name, i.title AS instruction_title
            FROM {$table} f
            INNER JOIN {$user_table} u
                ON u.ID = f.user_id
            LEFT JOIN {$instr_table} i
                ON i.id = f.instruction_id
            WHERE (f.dispute_message IS NOT NULL AND f.dispute_message <> '') AND (f.manager_reply IS NULL OR f.manager_reply = '')
            ORDER BY f.updated_at DESC
            LIMIT %d OFFSET %d
        ";

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                $per_page,
                $offset
            )
        );

        $total_pages = $total_disputes > 0 ? (int) ceil( $total_disputes / $per_page ) : 1;

        ?>
        <h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=gac-manager-reports&gac_tab=gamification' ) ); ?>" class="nav-tab <?php echo ( 'gamification' === $tab ) ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Gamificação', 'gac' ); ?>
                </a>
                <?php esc_html_e( 'Feedbacks em disputa', 'gac' ); ?></h2>
        <p><?php esc_html_e( 'Aqui o gestor pode analisar e responder as contestações dos técnicos.', 'gac' ); ?></p>

        <table class="widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'ID', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Técnico', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Instrução', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Título do feedback', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Contestação do técnico', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Resposta do gestor', 'gac' ); ?></th>
                    <th><?php esc_html_e( 'Ações', 'gac' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! empty( $rows ) ) : ?>
                    <?php foreach ( $rows as $row ) : ?>
                        <tr>
                            <td><?php echo (int) $row->id; ?></td>
                            <td><?php echo esc_html( $row->tech_name ); ?></td>
                            <td><?php echo esc_html( $row->instruction_title ); ?></td>
                            <td><?php echo esc_html( $row->title ); ?></td>
                            <td><?php echo nl2br( esc_html( $row->dispute_message ) ); ?></td>
                            <td><?php echo nl2br( esc_html( $row->manager_reply ) ); ?></td>
                            <td>
                                <?php
                                $reply_url = add_query_arg(
                                    array(
                                        'page'        => 'gac-manager-reports',
                                        'gac_tab'     => 'disputes',
                                        'feedback_id' => (int) $row->id,
                                    ),
                                    admin_url( 'admin.php' )
                                );
                                ?>
                                <a href="<?php echo esc_url( $reply_url ); ?>" class="button button-small">
                                    <?php esc_html_e( 'Responder', 'gac' ); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else : ?>
                    <tr>
                        <td colspan="7"><?php esc_html_e( 'Nenhum feedback em disputa no momento.', 'gac' ); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php $this->render_pagination( $page, $total_pages, 'gac-manager-reports', 'disputes', array() ); ?>
        <?php
    }

    /**
     * Formulário de resposta do gestor para uma disputa específica.
     */
    protected function render_dispute_reply_form( $feedback_id ) {
        global $wpdb;

        $table       = $wpdb->prefix . 'gac_feedbacks';
        $user_table  = $wpdb->users;
        $instr_table = $wpdb->prefix . 'gac_instructions';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "
                SELECT f.*, u.display_name AS tech_name, u.user_email, i.title AS instruction_title
                FROM {$table} f
                INNER JOIN {$user_table} u
                    ON u.ID = f.user_id
                LEFT JOIN {$instr_table} i
                    ON i.id = f.instruction_id
                WHERE f.id = %d
                ",
                $feedback_id
            )
        );

        if ( ! $row ) {
            return;
        }

        ?>
        <h3 style="margin-top:24px;">
            <?php
            printf(
                /* translators: %d: feedback id */
                esc_html__( 'Responder disputa #%d', 'gac' ),
                (int) $row->id
            );
            ?>
        </h3>

        <p><strong><?php esc_html_e( 'Técnico:', 'gac' ); ?></strong> <?php echo esc_html( $row->tech_name ); ?> (<?php echo esc_html( $row->user_email ); ?>)</p>
        <p><strong><?php esc_html_e( 'Instrução:', 'gac' ); ?></strong> <?php echo esc_html( $row->instruction_title ); ?></p>
        <p><strong><?php esc_html_e( 'Título do feedback:', 'gac' ); ?></strong> <?php echo esc_html( $row->title ); ?></p>

        <p><strong><?php esc_html_e( 'Mensagem original do gestor:', 'gac' ); ?></strong><br />
            <?php echo nl2br( esc_html( $row->message ) ); ?>
        </p>

        <p><strong><?php esc_html_e( 'Contestação do técnico:', 'gac' ); ?></strong><br />
            <?php echo nl2br( esc_html( $row->dispute_message ) ); ?>
        </p>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px;">
            <?php wp_nonce_field( 'gac_resolve_dispute', 'gac_resolve_dispute_nonce' ); ?>
            <input type="hidden" name="action" value="gac_resolve_dispute" />
            <input type="hidden" name="gac_feedback_id" value="<?php echo (int) $row->id; ?>" />

            <p>
                <label for="gac_manager_reply"><strong><?php esc_html_e( 'Resposta do gestor para o técnico:', 'gac' ); ?></strong></label><br />
                <textarea name="gac_manager_reply" id="gac_manager_reply" rows="5" class="large-text"><?php echo esc_textarea( $row->manager_reply ); ?></textarea>
            </p>

            <p>
                <strong><?php esc_html_e( 'Definir status da disputa:', 'gac' ); ?></strong><br />
                <label>
                    <input type="radio" name="gac_dispute_status" value="pending_manager" <?php checked( 'pending_manager', $row->status ); ?> />
                    <?php esc_html_e( 'Continuar em disputa', 'gac' ); ?>
                </label><br />
                <label>
                    <input type="radio" name="gac_dispute_status" value="accepted" <?php checked( 'accepted', $row->status ); ?> />
                    <?php esc_html_e( 'Aceitar contestação do técnico', 'gac' ); ?>
                </label><br />
                <label>
                    <input type="radio" name="gac_dispute_status" value="closed" <?php checked( 'closed', $row->status ); ?> />
                    <?php esc_html_e( 'Encerrar disputa (manter orientação original)', 'gac' ); ?>
                </label>
            </p>

            <p>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e( 'Salvar resposta da disputa', 'gac' ); ?>
                </button>
            </p>
        </form>
        <?php
    }

    /**
     * Processa envio da resposta de disputa.
     */
    public function handle_resolve_dispute() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para atualizar disputas.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_resolve_dispute_nonce'] ) || ! wp_verify_nonce( $_POST['gac_resolve_dispute_nonce'], 'gac_resolve_dispute' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $feedback_id   = isset( $_POST['gac_feedback_id'] ) ? (int) $_POST['gac_feedback_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $manager_reply = isset( $_POST['gac_manager_reply'] ) ? wp_kses_post( wp_unslash( $_POST['gac_manager_reply'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $status        = isset( $_POST['gac_dispute_status'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_dispute_status'] ) ) : 'pending_manager'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( $feedback_id <= 0 ) {
            wp_die( esc_html__( 'Feedback inválido.', 'gac' ) );
        }

        if ( ! in_array( $status, array( 'pending_manager', 'accepted', 'closed' ), true ) ) {
            $status = 'pending_manager';
        }

        global $wpdb;

        $table = $wpdb->prefix . 'gac_feedbacks';
        $now   = current_time( 'mysql' );

        $data         = array(
            'manager_reply' => $manager_reply,
            'status'        => $status,
            'updated_at'    => $now,
        );
        $data_formats = array( '%s', '%s', '%s' );

        if ( 'pending_manager' !== $status ) {
            $data['resolved_at'] = $now;
            $data_formats[]      = '%s';
        }

        $wpdb->update(
            $table,
            $data,
            array( 'id' => $feedback_id ),
            $data_formats,
            array( '%d' )
        );

        $redirect = add_query_arg(
            array(
                'page'        => 'gac-manager-reports',
                'gac_tab'     => 'disputes',
                'updated'     => '1',
            ),
            admin_url( 'admin.php' )
        );

        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Tab: Exportação CSV.
     */
    protected function render_exports_tab() {
        ?>
        <h2><?php esc_html_e( 'Exportação CSV', 'gac' ); ?></h2>

        <h3><?php esc_html_e( 'Exportar por técnico', 'gac' ); ?></h3>
        <p><?php esc_html_e( 'Gera um CSV com todas as instruções pendentes e concluídas para um técnico específico.', 'gac' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gac_export_by_tech', 'gac_export_by_tech_nonce' ); ?>
            <input type="hidden" name="action" value="gac_export_by_tech" />
            <p>
                <label for="gac_export_user_id"><?php esc_html_e( 'ID do usuário (técnico)', 'gac' ); ?></label><br />
                <input type="number" name="gac_export_user_id" id="gac_export_user_id" class="small-text" required />
            </p>
            <p>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e( 'Baixar CSV por técnico', 'gac' ); ?>
                </button>
            </p>
        </form>

        <hr />

        <h3><?php esc_html_e( 'Exportar por instrução', 'gac' ); ?></h3>
        <p><?php esc_html_e( 'Gera um CSV com todos os técnicos e o status (pendente/concluído) para uma instrução específica.', 'gac' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gac_export_by_instruction', 'gac_export_by_instruction_nonce' ); ?>
            <input type="hidden" name="action" value="gac_export_by_instruction" />
            <p>
                <label for="gac_export_instruction_id"><?php esc_html_e( 'ID da instrução', 'gac' ); ?></label><br />
                <input type="number" name="gac_export_instruction_id" id="gac_export_instruction_id" class="small-text" required />
            </p>
            <p>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e( 'Baixar CSV por instrução', 'gac' ); ?>
                </button>
            </p>
        </form>
        <?php
    }

    /**
     * Exporta CSV por técnico.
     */
    public function handle_export_by_tech() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para exportar relatórios.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_export_by_tech_nonce'] ) || ! wp_verify_nonce( $_POST['gac_export_by_tech_nonce'], 'gac_export_by_tech' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $user_id = isset( $_POST['gac_export_user_id'] ) ? (int) $_POST['gac_export_user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $user_id <= 0 ) {
            wp_die( esc_html__( 'Usuário inválido.', 'gac' ) );
        }

        global $wpdb;

        $user = get_user_by( 'id', $user_id );
        if ( ! $user ) {
            wp_die( esc_html__( 'Usuário não encontrado.', 'gac' ) );
        }

        $prog_table  = $wpdb->prefix . 'gac_user_progress';
        $instr_table = $wpdb->prefix . 'gac_instructions';

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT i.id AS instruction_id, i.title AS instruction_title, p.status, p.updated_at
                FROM {$instr_table} i
                LEFT JOIN {$prog_table} p
                    ON p.instruction_id = i.id
                    AND p.user_id = %d
                ORDER BY i.title ASC
                ",
                $user_id
            ),
            ARRAY_A
        );

        $filename = 'gac-instrucoes-usuario-' . $user_id . '-' . date_i18n( 'Ymd-His' ) . '.csv';

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $filename );

        $output = fopen( 'php://output', 'w' );

        fputcsv(
            $output,
            array(
                'user_id',
                'user_name',
                'user_email',
                'instruction_id',
                'instruction_title',
                'status',
                'updated_at',
            )
        );

        foreach ( $rows as $row ) {
            fputcsv(
                $output,
                array(
                    $user_id,
                    $user->display_name,
                    $user->user_email,
                    $row['instruction_id'],
                    $row['instruction_title'],
                    $row['status'] ? $row['status'] : 'pending',
                    $row['updated_at'],
                )
            );
        }

        fclose( $output );
        exit;
    }

    /**
     * Exporta CSV por instrução.
     */
    public function handle_export_by_instruction() {
        if ( ! gac_is_manager() ) {
            wp_die( esc_html__( 'Você não tem permissão para exportar relatórios.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_export_by_instruction_nonce'] ) || ! wp_verify_nonce( $_POST['gac_export_by_instruction_nonce'], 'gac_export_by_instruction' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $instruction_id = isset( $_POST['gac_export_instruction_id'] ) ? (int) $_POST['gac_export_instruction_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $instruction_id <= 0 ) {
            wp_die( esc_html__( 'Instrução inválida.', 'gac' ) );
        }

        global $wpdb;

        $instr_table = $wpdb->prefix . 'gac_instructions';
        $prog_table  = $wpdb->prefix . 'gac_user_progress';
        $user_table  = $wpdb->users;
        $meta_table  = $wpdb->usermeta;

        $instruction = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$instr_table} WHERE id = %d",
                $instruction_id
            )
        );

        if ( ! $instruction ) {
            wp_die( esc_html__( 'Instrução não encontrada.', 'gac' ) );
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT
                    u.ID AS user_id,
                    u.display_name,
                    u.user_email,
                    umeta.meta_value AS level,
                    COALESCE(p.status, 'pending') AS status,
                    p.updated_at
                FROM {$user_table} u
                INNER JOIN {$meta_table} umeta
                    ON umeta.user_id = u.ID
                    AND umeta.meta_key = '_gac_level'
                LEFT JOIN {$prog_table} p
                    ON p.user_id = u.ID
                    AND p.instruction_id = %d
                ORDER BY u.display_name ASC
                ",
                $instruction_id
            ),
            ARRAY_A
        );

        $filename = 'gac-usuarios-instrucao-' . $instruction_id . '-' . date_i18n( 'Ymd-His' ) . '.csv';

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $filename );

        $output = fopen( 'php://output', 'w' );

        fputcsv(
            $output,
            array(
                'instruction_id',
                'instruction_title',
                'user_id',
                'user_name',
                'user_email',
                'level',
                'status',
                'updated_at',
            )
        );

        foreach ( $rows as $row ) {
            fputcsv(
                $output,
                array(
                    $instruction_id,
                    $instruction->title,
                    $row['user_id'],
                    $row['display_name'],
                    $row['user_email'],
                    $row['level'],
                    $row['status'],
                    $row['updated_at'],
                )
            );
        }

        fclose( $output );
        exit;
    }

    /**
     * Renderiza paginação simples.
     */
    protected function render_pagination( $current_page, $total_pages, $page_slug, $tab, $extra_args = array() ) {
        if ( $total_pages <= 1 ) {
            return;
        }

        $current_page = (int) $current_page;
        $total_pages  = (int) $total_pages;

        echo '<div class="tablenav"><div class="tablenav-pages">';

        $base_args = array(
            'page'    => $page_slug,
            'gac_tab' => $tab,
        );

        if ( ! empty( $extra_args ) && is_array( $extra_args ) ) {
            foreach ( $extra_args as $key => $value ) {
                if ( '' !== $value && null !== $value ) {
                    $base_args[ $key ] = $value;
                }
            }
        }

        // Primeira.
        if ( $current_page > 1 ) {
            $first_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => 1,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo '<a class="first-page button" href="' . esc_url( $first_url ) . '">&laquo;</a> ';
        }

        // Anterior.
        if ( $current_page > 1 ) {
            $prev_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => $current_page - 1,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo '<a class="prev-page button" href="' . esc_url( $prev_url ) . '">&lsaquo;</a> ';
        }

        echo '<span class="pagination-links">';
        printf(
            /* translators: 1: current page, 2: total pages */
            esc_html__( 'Página %1$d de %2$d', 'gac' ),
            $current_page,
            $total_pages
        );
        echo '</span>';

        // Próxima.
        if ( $current_page < $total_pages ) {
            $next_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => $current_page + 1,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo ' <a class="next-page button" href="' . esc_url( $next_url ) . '">&rsaquo;</a>';
        }

        // Última.
        if ( $current_page < $total_pages ) {
            $last_url = add_query_arg(
                array_merge(
                    $base_args,
                    array(
                        'paged' => $total_pages,
                    )
                ),
                admin_url( 'admin.php' )
            );
            echo ' <a class="last-page button" href="' . esc_url( $last_url ) . '">&raquo;</a>';
        }

        echo '</div></div>';
    }
}

