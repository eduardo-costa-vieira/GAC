<?php
/**
 * Registro de contribuições (criação/edição de posts) por Profissional GAC.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Contributions {

    const TABLE_SUFFIX = 'gac_contributions';

    public function __construct() {
        add_action( 'save_post', array( $this, 'log_contribution' ), 10, 3 );
    }

    /**
     * Retorna nome completo da tabela.
     *
     * @return string
     */
    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * Loga contribuição do profissional.
     *
     * @param int     $post_id Post ID.
     * @param \WP_Post $post   Post.
     * @param bool    $update  Se é update.
     * @return void
     */
    public function log_contribution( $post_id, $post, $update ) {
        if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
            return;
        }

        if ( ! $post || empty( $post->post_type ) || 'post' !== $post->post_type ) {
            return;
        }

        $user_id = get_current_user_id();
        if ( ! $user_id || ! function_exists( '\gac_is_professional' ) || ! \gac_is_professional( $user_id ) ) {
            return;
        }

        global $wpdb;

        $table = self::table_name();

        $action = $update ? 'edit' : 'create';
        $now    = current_time( 'mysql' );

        $inserted = $wpdb->insert(
            $table,
            array(
                'user_id'    => (int) $user_id,
                'post_id'    => (int) $post_id,
                'action'     => $action,
                'created_at' => $now,
            ),
            array( '%d', '%d', '%s', '%s' )
        );

        if ( false === $inserted ) {
            if ( class_exists( 'GAC\Logger' ) ) {
                Logger::log( 'Falha ao inserir contribuição: ' . $wpdb->last_error );
            }
            return;
        }

        // Total acumulado.
        $total = (int) get_user_meta( $user_id, '_gac_contrib_total', true );
        $total++;
        update_user_meta( $user_id, '_gac_contrib_total', $total );

        // Total do mês para ranking mensal.
        $ym      = gmdate( 'Ym', current_time( 'timestamp' ) );
        $meta_ym = '_gac_contrib_' . $ym;

        $month = (int) get_user_meta( $user_id, $meta_ym, true );
        $month++;
        update_user_meta( $user_id, $meta_ym, $month );
    }

    /**
     * Retorna estatísticas básicas do usuário.
     *
     * @param int $user_id User ID.
     * @return array
     */
    public static function get_user_stats( $user_id ) {
        $user_id = absint( $user_id );

        $total = (int) get_user_meta( $user_id, '_gac_contrib_total', true );

        $ym      = gmdate( 'Ym', current_time( 'timestamp' ) );
        $meta_ym = '_gac_contrib_' . $ym;
        $month   = (int) get_user_meta( $user_id, $meta_ym, true );

        return array(
            'total' => $total,
            'month' => $month,
        );
    }

    /**
     * Últimas contribuições do usuário.
     *
     * @param int $user_id User ID.
     * @param int $limit   Limit.
     * @return array
     */
    public static function get_recent_for_user( $user_id, $limit = 10 ) {
        global $wpdb;

        $user_id = absint( $user_id );
        $limit   = max( 1, min( 50, absint( $limit ) ) );

        $table = self::table_name();

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- limit tratado e params preparados.
        $sql = $wpdb->prepare(
            "SELECT user_id, post_id, action, created_at
             FROM {$table}
             WHERE user_id = %d
             ORDER BY created_at DESC
             LIMIT {$limit}",
            $user_id
        );

        $rows = $wpdb->get_results( $sql, ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Ranking mensal (por contribuições no mês), mostrando também total acumulado.
     *
     * @param string|null $ym   YYYYMM (default mês atual).
     * @param int         $limit Limit.
     * @return array
     */
    public static function get_monthly_ranking( $ym = null, $limit = 50 ) {
        global $wpdb;

        $ym = $ym ? preg_replace( '/[^0-9]/', '', (string) $ym ) : gmdate( 'Ym', current_time( 'timestamp' ) );
        if ( 6 !== strlen( $ym ) ) {
            $ym = gmdate( 'Ym', current_time( 'timestamp' ) );
        }

        $limit = max( 1, min( 200, absint( $limit ) ) );

        $table = self::table_name();

        $start = $ym . '01 00:00:00';
        $year  = (int) substr( $ym, 0, 4 );
        $month = (int) substr( $ym, 4, 2 );

        $end_ts = gmmktime( 0, 0, 0, $month + 1, 1, $year ) - 1;
        $end    = gmdate( 'Y-m-d H:i:s', $end_ts );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- limit tratado.
        $sql = $wpdb->prepare(
            "SELECT user_id, COUNT(*) AS cnt
             FROM {$table}
             WHERE created_at BETWEEN %s AND %s
             GROUP BY user_id
             ORDER BY cnt DESC
             LIMIT {$limit}",
            $start,
            $end
        );

        $rows = $wpdb->get_results( $sql, ARRAY_A );
        $out  = array();

        if ( ! is_array( $rows ) ) {
            return $out;
        }

        foreach ( $rows as $row ) {
            $uid = absint( $row['user_id'] );
            $out[] = array(
                'user_id'     => $uid,
                'month_count' => (int) $row['cnt'],
                'total'       => (int) get_user_meta( $uid, '_gac_contrib_total', true ),
            );
        }

        return $out;
    }

    /**
     * Conta posts rascunho pendentes que tiveram contribuição de profissionais.
     *
     * @param int $limit Limit.
     * @return array{count:int,items:array}
     */
    public static function get_pending_drafts( $limit = 50 ) {
        global $wpdb;

        $limit = max( 1, min( 200, absint( $limit ) ) );

        $table = self::table_name();
        $posts = $wpdb->posts;

        // Busca rascunhos que tenham ao menos uma contribuição na tabela.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- limit tratado.
        $sql = "SELECT p.ID as post_id, p.post_title, p.post_modified
                FROM {$posts} p
                WHERE p.post_type = 'post'
                  AND p.post_status = 'draft'
                  AND EXISTS (SELECT 1 FROM {$table} c WHERE c.post_id = p.ID)
                ORDER BY p.post_modified DESC
                LIMIT {$limit}";

        $rows = $wpdb->get_results( $sql, ARRAY_A );
        $rows = is_array( $rows ) ? $rows : array();

        // Total (sem limit) para badge.
        $sql_count = "SELECT COUNT(1)
                      FROM {$posts} p
                      WHERE p.post_type = 'post'
                        AND p.post_status = 'draft'
                        AND EXISTS (SELECT 1 FROM {$table} c WHERE c.post_id = p.ID)";
        $count = (int) $wpdb->get_var( $sql_count );

        return array(
            'count' => $count,
            'items' => $rows,
        );
    }

    /**
     * "Edições de hoje" (UTC do site) para o gestor.
     *
     * @param int $limit Limit.
     * @return array
     */
    public static function get_today_activity( $limit = 100 ) {
        global $wpdb;

        $limit = max( 1, min( 300, absint( $limit ) ) );

        $table = self::table_name();
        $posts = $wpdb->posts;
        $users = $wpdb->users;

        $today = gmdate( 'Y-m-d', current_time( 'timestamp' ) );
        $start = $today . ' 00:00:00';
        $end   = $today . ' 23:59:59';

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- limit tratado.
        $sql = $wpdb->prepare(
            "SELECT c.user_id, u.display_name, c.post_id, p.post_title, p.post_status, c.action, c.created_at
             FROM {$table} c
             INNER JOIN {$users} u ON u.ID = c.user_id
             INNER JOIN {$posts} p ON p.ID = c.post_id
             WHERE c.created_at BETWEEN %s AND %s
             ORDER BY c.created_at DESC
             LIMIT {$limit}",
            $start,
            $end
        );

        $rows = $wpdb->get_results( $sql, ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }
}
