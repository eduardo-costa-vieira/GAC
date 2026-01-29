<?php
/**
 * Camada de acesso a dados de feedbacks.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Feedbacks {

    /**
     * Calculate derived status (single source of truth).
     *
     * @param array $feedback
     * @return string
     */
    public static function calculate_status( array $feedback ): string {
        $manager_reply   = isset( $feedback['manager_reply'] ) ? (string) $feedback['manager_reply'] : '';
        $dispute_message = isset( $feedback['dispute_message'] ) ? (string) $feedback['dispute_message'] : '';
        $manager_id      = isset( $feedback['manager_id'] ) ? (int) $feedback['manager_id'] : 0;
        $resolved_at     = isset( $feedback['resolved_at'] ) ? (string) $feedback['resolved_at'] : '';

        $has_manager_reply = '' !== trim( wp_strip_all_tags( $manager_reply ) );
        $has_dispute       = '' !== trim( wp_strip_all_tags( $dispute_message ) );
        $has_resolved_at   = '' !== trim( $resolved_at );

        // Strict rule: only "closed" when manager replied AND resolved_at is set (and manager is set).
        if ( $has_manager_reply && $has_resolved_at && $manager_id > 0 ) {
            return 'closed';
        }
        if ( $has_dispute ) {
            return 'pending_manager';
        }

        return 'pending_professional';
    }
/**
 * Transient key for status counts cache.
 */
private const STATUS_COUNTS_TRANSIENT_KEY = 'gac_status_counts_v1';

/**
 * TTL (seconds) for the status counts transient.
 */
private const STATUS_COUNTS_TTL = 60;

/**
 * Build SQL WHERE fragment for derived status (Option B).
 *
 * @param string $status
 * @return string
 */
private static function build_where_for_derived_status( string $status ): string {
    $status = sanitize_key( $status );

    // Legacy mapping.
    if ( 'accepted' === $status ) {
        $status = 'pending_professional';
    } elseif ( 'disputed' === $status ) {
        $status = 'pending_manager';
    }

    switch ( $status ) {
        case 'pending_professional':
            return " ( (f.dispute_message IS NULL OR f.dispute_message = '') AND (f.manager_reply IS NULL OR f.manager_reply = '') ) ";
        case 'pending_manager':
            return " ( (f.dispute_message IS NOT NULL AND f.dispute_message <> '') AND (f.manager_reply IS NULL OR f.manager_reply = '') ) ";
        case 'closed':
            return " ( f.manager_reply IS NOT NULL AND f.manager_reply <> '' ) ";
        default:
            return '';
    }
}

/**
 * Invalidate cached status counts.
 *
 * @return void
 */
public static function invalidate_status_counts_cache(): void {
    delete_transient( self::STATUS_COUNTS_TRANSIENT_KEY );
}


    /**
     * Retorna feedbacks destinados a um profissional (user_id).
     *
     * @param int $user_id ID do usuário (profissional).
     * @return array
     */
    public static function get_by_user( $user_id ) {
        global $wpdb;

        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return array();
        }

        $feedbacks_table    = $wpdb->prefix . 'gac_feedbacks';
        $instructions_table = $wpdb->prefix . 'gac_instructions';

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT f.*, i.title AS instruction_title
                FROM {$feedbacks_table} AS f
                LEFT JOIN {$instructions_table} AS i
                    ON i.id = f.instruction_id
                WHERE f.user_id = %d
                ORDER BY f.created_at DESC
                ",
                $user_id
            )
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Retorna um feedback por ID (com nomes de profissional/gestor e título da instrução).
     *
     * @param int $feedback_id ID do feedback.
     * @return object|null
     */
    public static function get_by_id( $feedback_id ) {
        global $wpdb;

        $feedback_id = absint( $feedback_id );
        if ( ! $feedback_id ) {
            return null;
        }

        $feedbacks_table    = $wpdb->prefix . 'gac_feedbacks';
        $instructions_table = $wpdb->prefix . 'gac_instructions';
        $users_table        = $wpdb->users;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "
                SELECT f.*,
                       iu.title AS instruction_title,
                       u.display_name  AS professional_name,
                       m.display_name  AS manager_name
                FROM {$feedbacks_table} AS f
                LEFT JOIN {$instructions_table} AS iu
                    ON iu.id = f.instruction_id
                LEFT JOIN {$users_table} AS u
                    ON u.ID = f.user_id
                LEFT JOIN {$users_table} AS m
                    ON m.ID = f.manager_id
                WHERE f.id = %d
                LIMIT 1
                ",
                $feedback_id
            )
        );

        return $row;
    }

    /**
     * Lista global de feedbacks (para o Admin Consolidado).
     *
     * @param array $args {
     *   @type string $status   pending|dispute|resolved|all
     *   @type int    $user_id  Filtra por profissional (user_id).
     *   @type int    $limit    Limite.
     *   @type int    $offset   Offset.
     * }
     * @return array
     */
    public static function get_global_list( array $args = array() ) {
        global $wpdb;

        $status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'all';
        $user_id = isset( $args['user_id'] ) ? absint( $args['user_id'] ) : 0;
        $limit  = isset( $args['limit'] ) ? max( 1, absint( $args['limit'] ) ) : 50;
        $offset = isset( $args['offset'] ) ? max( 0, absint( $args['offset'] ) ) : 0;

        $feedbacks_table    = $wpdb->prefix . 'gac_feedbacks';
        $instructions_table = $wpdb->prefix . 'gac_instructions';
        $users_table        = $wpdb->users;

        $where   = array();
        $params  = array();

        if ( in_array( $status, array( 'pending_professional', 'pending_manager', 'closed', 'accepted', 'disputed' ), true ) ) {
            $derived_where_sql = self::build_where_for_derived_status( (string) $status );
            if ( $derived_where_sql ) {
                $where[] = $derived_where_sql;
            }
        }

        if ( $user_id ) {
            $where[]  = 'f.user_id = %d';
            $params[] = $user_id;
        }

        $where_sql = '';
        if ( ! empty( $where ) ) {
            $where_sql = 'WHERE ' . implode( ' AND ', $where );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $sql = "
            SELECT f.*,
                   iu.title AS instruction_title,
                   u.display_name AS professional_name,
                   m.display_name AS manager_name
            FROM {$feedbacks_table} AS f
            LEFT JOIN {$instructions_table} AS iu
                ON iu.id = f.instruction_id
            LEFT JOIN {$users_table} AS u
                ON u.ID = f.user_id
            LEFT JOIN {$users_table} AS m
                ON m.ID = f.manager_id
            {$where_sql}
            ORDER BY f.created_at DESC
            LIMIT %d OFFSET %d
        ";

        $params[] = $limit;
        $params[] = $offset;

        $prepared = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows     = $wpdb->get_results( $prepared );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Retorna contagens por status para o painel global.
     *
     * @return array { pending:int, dispute:int, resolved:int, total:int }
     */
    
public static function get_status_counts() {
        $cached = get_transient( self::STATUS_COUNTS_TRANSIENT_KEY );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        global $wpdb;
        $feedbacks_table = $wpdb->prefix . 'gac_feedbacks';

        $rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT id, manager_id, dispute_message, manager_reply, resolved_at FROM {$feedbacks_table} ORDER BY id DESC LIMIT 5000",
            ARRAY_A
        );

        $counts = array(
            'pending_professional' => 0,
            'pending_manager'      => 0,
            'closed'               => 0,
            'total'                => 0,
        );

        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $st = self::calculate_status( $row );
                if ( isset( $counts[ $st ] ) ) {
                    $counts[ $st ]++;
                }
            }
        }

        $counts['total'] = (int) $counts['pending_professional'] + (int) $counts['pending_manager'] + (int) $counts['closed'];

        set_transient( self::STATUS_COUNTS_TRANSIENT_KEY, $counts, self::STATUS_COUNTS_TTL );
        return $counts;
    }


    /**
     * Lista profissionais presentes na tabela de feedbacks (para filtro).
     *
     * @return array Array de objetos { ID, display_name }.
     */
    public static function get_professionals_for_filter() {
        global $wpdb;

        $feedbacks_table = $wpdb->prefix . 'gac_feedbacks';
        $users_table     = $wpdb->users;

        $rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT DISTINCT u.ID, u.display_name
             FROM {$feedbacks_table} f
             INNER JOIN {$users_table} u ON u.ID = f.user_id
             ORDER BY u.display_name ASC"
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Atualiza status (pending|dispute|resolved) e datas.
     *
     * @param int    $feedback_id ID.
     * @param string $status      Status.
     * @return bool
     */
    public static function update_status( $feedback_id, $status ) {
        global $wpdb;

        $feedback_id = absint( $feedback_id );
        $status      = sanitize_key( (string) $status );

        if ( ! $feedback_id ) {
            return false;
        }

        $feedbacks_table = $wpdb->prefix . 'gac_feedbacks';
        $now             = current_time( 'mysql' );

        $data = array(
            'updated_at' => $now,
        );
        $format = array( '%s' );

        if ( 'closed' === $status ) {
            $data['resolved_at'] = $now;
            $format[]            = '%s';
        } else {
            $data['resolved_at'] = null;
            $format[]            = '%s';
        }

        $updated = $wpdb->update(
            $feedbacks_table,
            $data,
            array( 'id' => $feedback_id ),
            $format,
            array( '%d' )
        );

        return false !== $updated;
    }

    /**
     * Registra julgamento/decisão do gestor.
     *
     * @param int    $feedback_id   ID.
     * @param string $manager_reply Texto.
     * @param string $final_status  dispute|resolved.
     * @return bool
     */
    public static function judge_dispute( $feedback_id, $manager_reply, $final_status ) {
        global $wpdb;

        $feedback_id   = absint( $feedback_id );
        $final_status  = sanitize_key( (string) $final_status );
        $manager_reply = wp_kses_post( (string) $manager_reply );

        if ( ! $feedback_id ) {
            return false;
        }

        $feedbacks_table = $wpdb->prefix . 'gac_feedbacks';
        $now             = current_time( 'mysql' );

        $data = array(
            'manager_reply' => $manager_reply,
            'status'        => $final_status,
            'updated_at'    => $now,
        );
        $format = array( '%s', '%s', '%s' );

        if ( 'closed' === $final_status ) {
            $data['resolved_at'] = $now;
            $format[]            = '%s';
        }

        $updated = $wpdb->update(
            $feedbacks_table,
            $data,
            array( 'id' => $feedback_id ),
            $format,
            array( '%d' )
        );

        return false !== $updated;
    }

    /**
     * Cria um feedback (Admin Consolidado -> Novo Feedback).
     *
     * @param array $data Dados.
     * @return int|false ID do feedback inserido ou false.
     */
    public static function create( array $data ) {
        global $wpdb;

        $feedbacks_table = $wpdb->prefix . 'gac_feedbacks';
        $now             = current_time( 'mysql' );

        $user_id        = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0;
        $manager_id     = isset( $data['manager_id'] ) ? absint( $data['manager_id'] ) : 0;
        $instruction_id = isset( $data['instruction_id'] ) ? absint( $data['instruction_id'] ) : 0;

        $type     = isset( $data['type'] ) ? sanitize_text_field( (string) $data['type'] ) : '';
        $title    = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
        $severity = isset( $data['severity'] ) ? sanitize_text_field( (string) $data['severity'] ) : '';
        $message  = isset( $data['message'] ) ? wp_kses_post( (string) $data['message'] ) : '';

        $attachments = isset( $data['attachments'] ) ? (string) $data['attachments'] : '';
        $medal_candidate = isset( $data['medal_candidate'] ) ? absint( $data['medal_candidate'] ) : 0;
        $items       = isset( $data['items'] ) ? (string) $data['items'] : '';

        if ( ! $user_id || ! $manager_id || '' === $type || '' === $title || '' === $message ) {
            return false;
        }

        $inserted = $wpdb->insert(
            $feedbacks_table,
            array(
                'user_id'        => $user_id,
                'manager_id'     => $manager_id,
                'instruction_id' => $instruction_id ? $instruction_id : null,
                'type'           => $type,
                'title'          => $title,
                'severity'       => $severity,
                'message'        => $message,
                'status'         => 'pending_professional',
                'attachments'    => $attachments ? $attachments : null,
                'items'          => $items ? $items : null,
                'created_at'     => $now,
                'updated_at'     => $now,
            ),
            array(
                '%d',
                '%d',
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            )
        );

        if ( false === $inserted ) {
            return false;
        }

        return absint( $wpdb->insert_id );
    }


    /**
     * Deriva o status real do feedback (fonte de verdade).
     *
     * pending_professional: sem contestação do profissional
     * pending_manager: com contestação, aguardando gestor
     * closed: gestor respondeu/decidiu
     *
     * @param object $fb Feedback.
     * @return string
     */
    public static function derive_status( $fb ) {
        return self::calculate_status( (array) $fb );
    }

    /**
     * Reconcilia o status persistido com o status derivado e registra log.
     *
     * @param object $fb Feedback (precisa ter id e status).
     * @return string Status reconciliado.
     */
    public static function reconcile_status( $fb ) {
        global $wpdb;

        $derived = self::calculate_status( (array) $fb );
        $id      = isset( $fb->id ) ? absint( $fb->id ) : 0;
        $raw     = isset( $fb->status ) ? (string) $fb->status : '';

        // Normaliza legado.
        if ( 'accepted' === $raw ) {
            $raw = 'pending_professional';
        } elseif ( 'disputed' === $raw ) {
            $raw = 'pending_manager';
        } elseif ( 'completed' === $raw ) {
            $raw = 'closed';
        } elseif ( 'pending' === $raw ) {
            // legado genérico
            $raw = $derived;
        }

        if ( ! $id || $raw === $derived ) {
            return $derived;
        }

        $table = $wpdb->prefix . 'gac_feedbacks';

        $updated = $wpdb->update(
            $table,
            array( 'status' => $derived ),
            array( 'id' => $id ),
            array( '%s' ),
            array( '%d' )
        );

        if ( false !== $updated && class_exists( '\\GAC\\Logger' ) ) {
            \GAC\Logger::log(
                'status_reconciled',
                'Status corrigido automaticamente (raw != derived).',
                array(
                    'feedback_id' => $id,
                    'raw'         => $raw,
                    'derived'     => $derived,
                ),
                'info'
            );
        }

        return $derived;
    }

}
