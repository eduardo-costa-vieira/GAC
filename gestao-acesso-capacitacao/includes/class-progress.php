<?php
/**
 * Progresso de instruções do GAC (atribuição automática básica).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Progress {

    /**
     * Construtor.
     */
    public function __construct() {
        add_action( 'template_redirect', array( $this, 'handle_instruction_view' ) );
        add_action( 'template_redirect', array( $this, 'handle_mark_completed' ) );
        add_filter( 'the_content', array( $this, 'append_instruction_progress_box' ) );
    }

    /**
     * Atribui uma instrução ativa para usuários com nível compatível.
     *
     * @param int    $instruction_id ID da linha em gac_instructions.
     * @param string $level_required Nível alvo (N1, N2, TODOS, etc.).
     */
    public static function assign_for_instruction( $instruction_id, $level_required ) {
        $instruction_id = (int) $instruction_id;

        if ( $instruction_id <= 0 ) {
            return;
        }

        $instruction = self::get_instruction_row( $instruction_id );
        if ( ! $instruction ) {
            return;
        }

        if ( 'active' !== $instruction->status ) {
            return;
        }

        $users = self::get_users_for_level( $level_required );
        if ( empty( $users ) ) {
            return;
        }

        foreach ( $users as $user ) {
            self::ensure_progress_row( $user->ID, $instruction_id );
        }
    }

    /**
     * Garante que exista uma linha em gac_user_progress para user/instruction.
     *
     * @param int $user_id        ID do usuário.
     * @param int $instruction_id ID da instrução (linha em gac_instructions).
     */
    protected static function ensure_progress_row( $user_id, $instruction_id ) {
        $user_id        = (int) $user_id;
        $instruction_id = (int) $instruction_id;

        if ( $user_id <= 0 || $instruction_id <= 0 ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'gac_user_progress';

        $exists = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE user_id = %d AND instruction_id = %d",
                $user_id,
                $instruction_id
            )
        );

        if ( $exists ) {
            return;
        }

        $data = array(
            'user_id'          => $user_id,
            'instruction_id'   => $instruction_id,
            'status'           => 'pending',
            'progress_percent' => 0,
            'first_access_at'  => null,
            'last_access_at'   => null,
            'completed_at'     => null,
        );

        $formats = array(
            '%d',
            '%d',
            '%s',
            '%d',
            '%s',
            '%s',
            '%s',
        );

        try {
            $wpdb->insert(
                $table,
                $data,
                $formats
            );
        } catch ( \Exception $e ) {
            if ( class_exists( '\GAC\Logger' ) ) {
                Logger::log(
                    'progress_assign',
                    'Erro ao criar linha em gac_user_progress.',
                    array(
                        'user_id'        => $user_id,
                        'instruction_id' => $instruction_id,
                        'error'          => $e->getMessage(),
                    )
                );
            }
        }
    }

    /**
     * Retorna a linha de instrução a partir do ID.
     *
     * @param int $instruction_id ID.
     * @return object|false
     */
    protected static function get_instruction_row( $instruction_id ) {
        global $wpdb;

        $instruction_id = (int) $instruction_id;
        if ( $instruction_id <= 0 ) {
            return false;
        }

        $table = $wpdb->prefix . 'gac_instructions';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $instruction_id
            )
        );

        return $row;
    }

    /**
     * Retorna usuários compatíveis com o nível alvo.
     *
     * @param string $level_required Nível alvo.
     * @return array Lista de objetos WP_User mínimos.
     */
    protected static function get_users_for_level( $level_required ) {
        $level_required = (string) $level_required;

        $args = array(
            'fields' => array( 'ID', 'display_name', 'user_email' ),
            'number' => 5000,
        );

        if ( '' === $level_required ) {
            return array();
        }

        if ( 'TODOS' === strtoupper( $level_required ) ) {
            $args['meta_query'] = array(
                array(
                    'key'     => '_gac_level',
                    'compare' => 'EXISTS',
                ),
            );
        } else {
            $args['meta_query'] = array(
                array(
                    'key'   => '_gac_level',
                    'value' => $level_required,
                ),
            );
        }

        $query = new \WP_User_Query( $args );
        $users = $query->get_results();

        if ( ! is_array( $users ) ) {
            return array();
        }

        return $users;
    }

    /**
     * Obtém progresso do usuário para uso no painel.
     *
     * @param int $user_id ID do usuário.
     * @return array
     */
    public static function get_user_progress( $user_id ) {
        $user_id = (int) $user_id;
        if ( $user_id <= 0 ) {
            return array();
        }

        global $wpdb;

        // Nível atual do usuário (N1, N2, etc.).
        $user_level = get_user_meta( $user_id, '_gac_level', true );
        $user_level = is_string( $user_level ) ? strtoupper( trim( $user_level ) ) : '';

        $progress_table     = $wpdb->prefix . 'gac_user_progress';
        $instructions_table = $wpdb->prefix . 'gac_instructions';

        if ( '' === $user_level ) {
            // Usuário sem nível definido: vê apenas instruções de TODOS (ou sem nível).
            $sql = "
                SELECT p.*, i.title, i.is_mandatory, i.level_required
                FROM {$progress_table} AS p
                INNER JOIN {$instructions_table} AS i
                    ON i.id = p.instruction_id
                WHERE p.user_id = %d
                  AND i.status = %s
                  AND ( i.level_required IS NULL OR i.level_required = '' OR i.level_required = 'TODOS' )
                ORDER BY p.status ASC, i.is_mandatory DESC, i.title ASC
            ";

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    $sql,
                    $user_id,
                    'active'
                )
            );
        } else {
            // Usuário com nível definido: vê instruções do seu nível ou de TODOS.
            $sql = "
                SELECT p.*, i.title, i.is_mandatory, i.level_required
                FROM {$progress_table} AS p
                INNER JOIN {$instructions_table} AS i
                    ON i.id = p.instruction_id
                WHERE p.user_id = %d
                  AND i.status = %s
                  AND ( i.level_required = %s OR i.level_required = 'TODOS' )
                ORDER BY p.status ASC, i.is_mandatory DESC, i.title ASC
            ";

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    $sql,
                    $user_id,
                    'active',
                    $user_level
                )
            );
        }

        if ( ! is_array( $rows ) ) {
            return array();
        }

        return $rows;
    }


    /**
     * Marca instrução como "em progresso" ao ser visualizada.
     */
    public function handle_instruction_view() {
        if ( is_admin() || ! is_user_logged_in() || ! is_singular() ) {
            return;
        }

        global $post, $wpdb;

        if ( ! ( $post instanceof \WP_Post ) ) {
            return;
        }

        // Verifica se o post é uma instrução marcada pelo meta.
        $is_instruction = get_post_meta( $post->ID, '_gac_is_instruction', true );
        if ( empty( $is_instruction ) ) {
            return;
        }

        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return;
        }

        $table_instructions = $wpdb->prefix . 'gac_instructions';

        $instruction = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id FROM {$table_instructions} WHERE post_id = %d AND status = %s",
                $post->ID,
                'active'
            )
        );

        if ( ! $instruction || empty( $instruction->id ) ) {
            return;
        }

        $instruction_id = (int) $instruction->id;

        // Garante que exista linha de progresso.
        self::ensure_progress_row( $user_id, $instruction_id );

        $table_progress = $wpdb->prefix . 'gac_user_progress';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table_progress} WHERE user_id = %d AND instruction_id = %d",
                $user_id,
                $instruction_id
            )
        );

        if ( ! $row ) {
            return;
        }

        $now   = current_time( 'mysql' );
        $data  = array(
            'last_access_at' => $now,
        );
        $types = array( '%s' );

        if ( 'pending' === $row->status ) {
            $data['status']           = 'in_progress';
            $data['progress_percent'] = 50;
            $types[]                  = '%s';
            $types[]                  = '%d';

            if ( empty( $row->first_access_at ) ) {
                $data['first_access_at'] = $now;
                $types[]                 = '%s';
            }
        }

        $where       = array(
            'user_id'        => $user_id,
            'instruction_id' => $instruction_id,
        );
        $where_types = array( '%d', '%d' );

        $updated = $wpdb->update(
            $table_progress,
            $data,
            $where,
            $types,
            $where_types
        );

        if ( false === $updated && ! empty( $wpdb->last_error ) && class_exists( '\GAC\Logger' ) ) {
            Logger::log(
                'progress_update_view',
                'Erro ao atualizar progresso na visualização.',
                array(
                    'user_id'        => $user_id,
                    'instruction_id' => $instruction_id,
                    'error'          => $wpdb->last_error,
                )
            );
        }
    }

    /**
     * Trata o envio do formulário "Li e estou de acordo".
     */
    public function handle_mark_completed() {
        if ( ! is_user_logged_in() ) {
            return;
        }

        if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            return;
        }

        if ( empty( $_POST['gac_mark_completed_nonce'] ) || empty( $_POST['gac_instruction_id'] ) ) {
            return;
        }

        $nonce = wp_unslash( $_POST['gac_mark_completed_nonce'] );
        if ( ! wp_verify_nonce( $nonce, 'gac_mark_completed' ) ) {
            return;
        }

        $instruction_id = (int) wp_unslash( $_POST['gac_instruction_id'] );
        if ( $instruction_id <= 0 ) {
            return;
        }

        global $wpdb;

        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return;
        }

        // Garante linha de progresso.
        self::ensure_progress_row( $user_id, $instruction_id );

        $table_progress = $wpdb->prefix . 'gac_user_progress';

        $now     = current_time( 'mysql' );
        $data    = array(
            'status'           => 'completed',
            'progress_percent' => 100,
            'completed_at'     => $now,
            'last_access_at'   => $now,
        );
        $types   = array( '%s', '%d', '%s', '%s' );
        $where   = array(
            'user_id'        => $user_id,
            'instruction_id' => $instruction_id,
        );
        $wtypes  = array( '%d', '%d' );

        $updated = $wpdb->update(
            $table_progress,
            $data,
            $where,
            $types,
            $wtypes
        );

        if ( false === $updated && ! empty( $wpdb->last_error ) && class_exists( '\GAC\Logger' ) ) {
            Logger::log(
                'progress_update_complete',
                'Erro ao marcar instrução como concluída.',
                array(
                    'user_id'        => $user_id,
                    'instruction_id' => $instruction_id,
                    'error'          => $wpdb->last_error,
                )
            );
        }
    }

    /**
     * Adiciona um box simples de progresso ao final do conteúdo da instrução.
     *
     * @param string $content Conteúdo original.
     * @return string
     */
    public function append_instruction_progress_box( $content ) {
        if ( is_admin() || ! is_singular() || ! is_user_logged_in() ) {
            return $content;
        }

        global $post, $wpdb;

        if ( ! ( $post instanceof \WP_Post ) ) {
            return $content;
        }

        $is_instruction = get_post_meta( $post->ID, '_gac_is_instruction', true );
        if ( empty( $is_instruction ) ) {
            return $content;
        }

        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return $content;
        }

        $table_instructions = $wpdb->prefix . 'gac_instructions';

        $instruction = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id FROM {$table_instructions} WHERE post_id = %d AND status = %s",
                $post->ID,
                'active'
            )
        );

        if ( ! $instruction || empty( $instruction->id ) ) {
            return $content;
        }

        $instruction_id = (int) $instruction->id;

        // Garante linha de progresso.
        self::ensure_progress_row( $user_id, $instruction_id );

        $table_progress = $wpdb->prefix . 'gac_user_progress';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table_progress} WHERE user_id = %d AND instruction_id = %d",
                $user_id,
                $instruction_id
            )
        );

        if ( ! $row ) {
            return $content;
        }

        $status_label = $row->status;

        switch ( $row->status ) {
            case 'completed':
                $status_label = __( 'Concluída', 'gac' );
                break;
            case 'in_progress':
                $status_label = __( 'Em andamento', 'gac' );
                break;
            case 'needs_review':
                $status_label = __( 'Precisa de revisão', 'gac' );
                break;
            default:
                $status_label = __( 'Pendente', 'gac' );
                break;
        }

        ob_start();
        ?>
        <style>
        .gac-progress-box .gac-btn-primary {
            background:#2271b1;
            border-color:#2271b1;
            color:#ffffff;
        }
        .gac-progress-box .gac-btn-primary:hover {
            background:#DE5532;
            border-color:#DE5532;
            transform: scale(0.96);
            transition: all .15s ease-in-out;
        }
        </style>
        <div class="gac-progress-box">
            <p><strong><?php esc_html_e( 'Status da instrução:', 'gac' ); ?></strong> <?php echo esc_html( $status_label ); ?></p>
            <p><strong><?php esc_html_e( 'Progresso:', 'gac' ); ?></strong> <?php echo (int) $row->progress_percent; ?>%</p>
            <?php if ( 'completed' !== $row->status ) : ?>
                <form method="post">
                    <?php wp_nonce_field( 'gac_mark_completed', 'gac_mark_completed_nonce' ); ?>
                    <input type="hidden" name="gac_instruction_id" value="<?php echo (int) $instruction_id; ?>" />
                    <button type="submit" name="gac_mark_completed_submit" class="button button-primary gac-btn-primary">
                        <?php esc_html_e( 'Li e estou de acordo', 'gac' ); ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <?php
        $box = ob_get_clean();

        return $content . $box;
    }


}
