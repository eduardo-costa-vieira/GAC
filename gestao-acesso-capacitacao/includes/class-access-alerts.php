<?php
/**
 * Módulo: Acessos & Alertas (somente dentro do GAC)
 *
 * Regras:
 * - Janela de acesso: 06:00–23:00 (site timezone)
 * - 21:00: revoga sessões (logout geral) dos profissionais
 * - 09:30: alerta automático (e-mail + alerta interno) para quem NÃO acessou o GAC no dia
 * - Alertas manuais: gestor envia para todos ou por equipe; profissional vê 1x e dispensa com OK
 *
 * @package GAC
 */

namespace GAC;

use WP_User_Query;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Access_Alerts {

    const OPTION_ALERTS          = 'gac_manual_alerts';
    const OPTION_AUTO_REMINDER   = 'gac_auto_reminder_date';
    const OPTION_LAST_LOGOUT_DAY = 'gac_force_logout_last_day';
    const OPT_TEAMS            = 'gac_levels';
    const OPT_TEAM_TARGETS    = 'gac_team_targets';

    const META_TEAM              = 'gac_team';
    const META_LEGACY_LEVEL      = '_gac_level';


    /**
     * Retorna a lista de equipes configuradas (Ajustes & Configurações).
     *
     * @return string[]
     */
    
    /**
     * Retorna o mapa de quantidade base por equipe (opcional).
     *
     * @return array<string,int>
     */
    public function get_team_targets() {
        $raw = get_option( self::OPT_TEAM_TARGETS, array() );
        if ( ! is_array( $raw ) ) {
            return array();
        }
        $out = array();
        foreach ( $raw as $k => $v ) {
            $k = sanitize_text_field( (string) $k );
            $v = absint( $v );
            if ( '' !== $k && $v > 0 ) {
                $out[ $k ] = $v;
            }
        }
        return $out;
    }

public function get_teams_list() {
        $teams = get_option( self::OPT_TEAMS, array() );
        if ( ! is_array( $teams ) ) {
            $teams = array();
        }
        $teams = array_values(
            array_filter(
                array_map(
                    static function( $v ) {
                        $v = sanitize_text_field( (string) $v );
                        return '' === $v ? null : $v;
                    },
                    $teams
                )
            )
        );
        sort( $teams, SORT_NATURAL | SORT_FLAG_CASE );
        return $teams;
    }

    /**
     * Renderiza o dashboard superior (logados/total por equipe).
     *
     * @param string $date Data YYYY-MM-DD.
     * @return string HTML.
     */
    public function render_team_dashboard( $date ) {
        $date = sanitize_text_field( $date );

        $teams   = $this->get_teams_list();
        $targets = $this->get_team_targets();

        // Garante que todas as equipes cadastradas apareçam, mesmo com 0/0.
        // Se tiver target, usamos como total. Caso contrário, total vem da contagem real.
        $users = $this->get_all_gac_users();

        $totals = array();
        $logged = array();

        foreach ( $teams as $t ) {
            $totals[ $t ] = isset( $targets[ $t ] ) ? (int) $targets[ $t ] : 0;
            $logged[ $t ] = 0;
        }

        foreach ( $users as $u ) {
            $uid  = (int) $u->ID;
            $team = (string) get_user_meta( $uid, self::META_TEAM, true );
            if ( '' === $team ) {
                $team = (string) get_user_meta( $uid, self::META_LEGACY_LEVEL, true );
            }

            if ( '' === $team ) {
                continue;
            }

            // Se a equipe do usuário não está cadastrada em Equipes, ignora.
            if ( ! isset( $totals[ $team ] ) ) {
                continue;
            }

            if ( ! isset( $targets[ $team ] ) ) {
                $totals[ $team ]++;
            } else {
                // Se houver target, ainda assim garantimos que o total não fique menor que a contagem real.
                $totals[ $team ] = max( (int) $totals[ $team ], (int) $targets[ $team ] );
            }

            $first = (string) get_user_meta( $uid, self::META_FIRST_PREFIX . $date, true );
            if ( '' !== $first ) {
                $logged[ $team ]++;
            }
        }

        if ( empty( $teams ) ) {
            return '';
        }

        $color_cycle = array( 'vinho', 'azulpetro', 'azulcinti', 'verdecastell', 'azulnetuno', 'verdesusta' );
        $i = 0;

        ob_start();
        ?>
        <div class="plugin-status-container">
            <?php foreach ( $teams as $t ) : ?>
                <?php
                $total = isset( $totals[ $t ] ) ? (int) $totals[ $t ] : 0;
                $log   = isset( $logged[ $t ] ) ? (int) $logged[ $t ] : 0;

                // Percentual
                $pct = 0;
                if ( $total > 0 ) {
                    $pct = (int) round( ( $log / $total ) * 100 );
                }

                $color = $color_cycle[ $i % count( $color_cycle ) ];
                $i++;
                ?>
                <div class="status-item">
                    <div class="status-header">
                        <span class="status-label ?>"><?php echo esc_html( $t ); ?></span>
                        <span class="status-number"><?php echo esc_html( (string) $log ); ?><small>/<?php echo esc_html( (string) $total ); ?></small></span>
                    </div>
                    <div class="status-bar-bg">
                        <div class="status-bar-fill bg-<?php echo esc_attr( $color ); ?>" style="width: <?php echo esc_attr( (string) $pct ); ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    const META_FIRST_PREFIX      = 'gac_access_first_';
    const META_LAST_TS           = 'gac_access_last_ts';
    const META_DISMISSED         = 'gac_alerts_dismissed';

    const AJAX_DISMISS_ACTION    = 'gac_dismiss_alert';
    const AJAX_FETCH_ACTION      = 'gac_fetch_alerts';
    const AJAX_SEARCH_USERS_ACTION = 'gac_search_professionals';
    const CHUNK_SIZE = 200;

    /**
     * Get alerts tables names.
     *
     * @return array{alerts:string,recipients:string}
     */
    private function get_tables() {
        global $wpdb;
        return array(
            'alerts'     => $wpdb->prefix . 'gac_alerts',
            'recipients' => $wpdb->prefix . 'gac_alert_recipients',
        );
    }

    /**
     * Get professionals (regra C com fallback).
     *
     * @return array
     */
    private function get_professionals_for_alerts() {
        return $this->get_all_professionals();
    }

    /**
     * Build frozen recipients list for a team (or all).
     *
     * @param string $team
     * @return array<int,array{user_id:int,team_snapshot:string}>
     */
    
    /**
     * Build frozen recipients list from explicit user IDs.
     *
     * @param int[] $user_ids User IDs.
     * @return array<int,array{user_id:int,team_snapshot:string}>
     */
    private function build_frozen_recipients_from_ids( $user_ids ) {
        $out = array();
        if ( ! is_array( $user_ids ) ) {
            return $out;
        }
        foreach ( $user_ids as $uid_raw ) {
            $uid = absint( $uid_raw );
            if ( ! $uid ) {
                continue;
            }
            $t = (string) get_user_meta( $uid, self::META_TEAM, true );
            if ( '' === $t ) {
                $t = (string) get_user_meta( $uid, self::META_LEGACY_LEVEL, true );
            }
            $out[] = array(
                'user_id'       => $uid,
                'team_snapshot' => $t,
            );
        }
        return $out;
    }

private function build_frozen_recipients( $team ) {
        $team = sanitize_text_field( (string) $team );
        $users = $this->get_professionals_for_alerts();
        $out = array();
        foreach ( $users as $u ) {
            $uid = (int) $u->ID;
            $t = (string) get_user_meta( $uid, self::META_TEAM, true );
            if ( '' === $t ) {
                $t = (string) get_user_meta( $uid, self::META_LEGACY_LEVEL, true );
            }
            if ( '' !== $team && $team !== $t ) {
                continue;
            }
            $out[] = array(
                'user_id'       => $uid,
                'team_snapshot' => $t,
            );
        }
        return $out;
    }

    /**
     * Create a manual alert and freeze recipients (entrega garantida).
     *
     * @param int    $created_by
     * @param string $title
     * @param string $message
     * @param string $team
     * @return int Alert ID
     */
    private function create_manual_alert_db( $created_by, $title, $message, $team, $schedule_at = null, $aud_choice = "all", $user_ids = array(), $recur_json = "" ) {
        global $wpdb;
        $tables = $this->get_tables();

        $created_by = absint( $created_by );
        $title      = sanitize_text_field( (string) $title );
        $message    = (string) $message; // already kses in caller
        $team       = sanitize_text_field( (string) $team );

        $aud_choice = sanitize_key( (string) $aud_choice );
        if ( 'many' === $aud_choice ) {
            $aud_type    = 'many';
            $aud_payload = wp_json_encode( array( 'user_ids' => array_values( array_unique( array_map( 'absint', (array) $user_ids ) ) ) ) );
        } else {
            $aud_type    = ( '' === $team ) ? 'all' : 'team';
            $aud_payload = wp_json_encode( array( 'team' => $team ) );
        }

        $schedule_at = is_string( $schedule_at ) ? sanitize_text_field( $schedule_at ) : '';
        $status      = ( '' !== $schedule_at ) ? 'scheduled' : 'sent';

        $recur_json = is_string( $recur_json ) ? $recur_json : '';
        if ( '' !== $recur_json ) {
            $status = 'recurring';
            if ( '' === $schedule_at ) {
                $schedule_at = current_time( 'mysql' );
            }
            $schedule_at = $this->normalize_to_window( $schedule_at );
        }

        $recipients = array();
        if ( 'scheduled' !== $status ) {
            if ( 'many' === $aud_type ) {
                $payload_dec = json_decode( (string) $aud_payload, true );
                $ids = ( is_array( $payload_dec ) && isset( $payload_dec['user_ids'] ) && is_array( $payload_dec['user_ids'] ) ) ? $payload_dec['user_ids'] : array();
                $recipients = $this->build_frozen_recipients_from_ids( $ids );
            } else {
                $recipients = $this->build_frozen_recipients( $team );
            }
        }
        $snapshot   = ( 'scheduled' === $status ) ? '' : wp_json_encode( array( 'recipients' => $recipients ) );

        $wpdb->insert(
            $tables['alerts'],
            array(
                'created_by'      => $created_by,
                'created_at'      => current_time( 'mysql' ),
                'title'           => $title,
                'message'         => $message,
                'status'          => $status,
                'schedule_at'      => ( '' !== $schedule_at ) ? $schedule_at : null,
                'audience_type'   => $aud_type,
                'audience_payload'=> $aud_payload,
                'freeze_snapshot' => $snapshot,
                'recurrence'      => ( '' !== $recur_json ) ? $recur_json : null,
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );

        $alert_id = (int) $wpdb->insert_id;
        if ( ! $alert_id ) {
            return 0;
        }

        if ( 'scheduled' !== $status ) {
            foreach ( $recipients as $r ) {
            $wpdb->insert(
                $tables['recipients'],
                array(
                    'alert_id'       => $alert_id,
                    'user_id'        => (int) $r['user_id'],
                    'team_snapshot'  => (string) $r['team_snapshot'],
                    'state'          => 'pending',
                ),
                array( '%d', '%d', '%s', '%s' )
            );
            }
        }

        if ( class_exists( '\\GAC\\Logger' ) ) {
            \GAC\Logger::log(
                'alerts',
                'Alerta manual criado (DB)',
                array(
                    'alert_id' => $alert_id,
                    'team'     => $team,
                    'count'    => count( $recipients ),
                )
            );
        }

        return $alert_id;
    }

    /**
     * Get pending/delivered (unread) alerts for a user.
     *
     * @param int $user_id
     * @return array
     */
    private function get_open_alerts_for_user_db( $user_id ) {
        global $wpdb;
        $tables = $this->get_tables();
        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return array();
        }

        $sql = $wpdb->prepare(
            "SELECT r.id AS recipient_id, r.alert_id, r.state, r.delivered_at, a.title, a.message, a.created_at"
            . " FROM {$tables['recipients']} r"
            . " INNER JOIN {$tables['alerts']} a ON a.id = r.alert_id"
            . " WHERE r.user_id = %d AND (r.state = 'pending' OR r.state = 'delivered')"
            . " ORDER BY a.created_at ASC, r.id ASC LIMIT 10",
            $user_id
        );
        $rows = $wpdb->get_results( $sql, ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }

    /** Mark alert as delivered. */
    private function mark_delivered_db( $recipient_id ) {
        global $wpdb;
        $tables = $this->get_tables();
        $recipient_id = absint( $recipient_id );
        if ( ! $recipient_id ) {
            return;
        }
        $wpdb->update(
            $tables['recipients'],
            array(
                'state'        => 'delivered',
                'delivered_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $recipient_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );
    }

    /** Mark alert as read. */
    private function mark_read_db( $recipient_id ) {
        global $wpdb;
        $tables = $this->get_tables();
        $recipient_id = absint( $recipient_id );
        if ( ! $recipient_id ) {
            return;
        }
        $wpdb->update(
            $tables['recipients'],
            array(
                'state'   => 'read',
                'read_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $recipient_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );
    }

    /** Recent alerts list (DB). */
    private function get_recent_alerts_db( int $limit = 10, int $offset = 0 ) {
        global $wpdb;
        $tables = $this->get_tables();

        $limit  = max( 1, absint( $limit ) );
        $offset = max( 0, absint( $offset ) );

        $sql = $wpdb->prepare(
            "SELECT id, title, created_at, audience_type, audience_id, status, schedule_at
             FROM {$tables['alerts']}
             ORDER BY id DESC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );
        $rows = $wpdb->get_results( $sql, ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }

    public function get_recent_alerts_count(): int {
        global $wpdb;
        $tables = $this->get_tables();
        $sql = "SELECT COUNT(*) FROM {$tables['alerts']}";
        $count = (int) $wpdb->get_var( $sql );
        return max( 0, $count );
    }

    /**
     * Bootstrap hooks.
     */
    public function __construct() {
        // Track access inside GAC dashboard.
        add_action( 'wp', array( $this, 'maybe_track_frontend_access' ), 1 );

        // Block wp-admin GAC screens outside window.
        add_action( 'admin_init', array( $this, 'maybe_block_admin_gac' ), 1 );

        // Cron schedules.
        add_action( 'init', array( $this, 'maybe_schedule_events' ) );
        add_action( 'gac_force_logout_daily', array( $this, 'cron_force_logout' ) );
        add_action( 'gac_auto_login_reminder', array( $this, 'cron_auto_login_reminder' ) );

        // Manual alert creation.
        add_action( 'admin_post_gac_create_alert', array( $this, 'handle_create_alert' ) );

        // Dismiss alert (AJAX for frontend and admin).
        add_action( 'wp_ajax_' . self::AJAX_DISMISS_ACTION, array( $this, 'ajax_dismiss_alert' ) );
        add_action( 'wp_ajax_' . self::AJAX_FETCH_ACTION, array( $this, 'ajax_fetch_alerts' ) );
        add_action( 'wp_ajax_' . self::AJAX_SEARCH_USERS_ACTION, array( $this, 'ajax_search_professionals' ) );
        add_action( 'wp_ajax_nopriv_' . self::AJAX_DISMISS_ACTION, array( $this, 'ajax_dismiss_alert' ) );

        // Enqueue a tiny JS for dismiss button only when needed.
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'gac_process_scheduled_alerts', array( $this, 'process_scheduled_alerts' ) );
        add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
        $this->ensure_cron();
    }

    
    private function normalize_to_window( $dt_mysql ) {
        $dt_mysql = sanitize_text_field( (string) $dt_mysql );
        if ( '' === $dt_mysql ) { return ''; }
        try {
            $tz = wp_timezone();
            $dt = new \DateTimeImmutable( $dt_mysql, $tz );
            $day = $dt->setTime( 0, 0, 0 );
            $start = $day->setTime( 6, 0, 0 );
            $end   = $day->setTime( 23, 0, 0 );
            if ( $dt < $start ) { return $start->format('Y-m-d H:i:s'); }
            if ( $dt > $end ) { return $start->modify('+1 day')->format('Y-m-d H:i:s'); }
            return $dt->format('Y-m-d H:i:s');
        } catch ( \Exception $e ) {
            return $dt_mysql;
        }
    }

    private function next_run_daily( $base_dt ) {
        $base_dt = $this->normalize_to_window( $base_dt );
        if ( '' === $base_dt ) { return ''; }
        $tz = wp_timezone();
        $dt = new \DateTimeImmutable( $base_dt, $tz );
        return $this->normalize_to_window( $dt->modify('+1 day')->format('Y-m-d H:i:s') );
    }

    private function next_run_weekly( $base_dt, $weekdays ) {
        $base_dt = $this->normalize_to_window( $base_dt );
        if ( '' === $base_dt ) { return ''; }
        $weekdays = array_values( array_unique( array_map( 'absint', (array) $weekdays ) ) );
        if ( empty( $weekdays ) ) { return $this->next_run_daily( $base_dt ); }
        $tz = wp_timezone();
        $dt = new \DateTimeImmutable( $base_dt, $tz );
        $h = (int) $dt->format('H'); $m = (int) $dt->format('i');
        for ( $i=1; $i<=14; $i++ ) {
            $cand = $dt->modify('+' . $i . ' day');
            $w = (int) $cand->format('w');
            if ( in_array( $w, $weekdays, true ) ) {
                $cand2 = $cand->setTime($h,$m,0);
                return $this->normalize_to_window( $cand2->format('Y-m-d H:i:s') );
            }
        }
        return $this->next_run_daily( $base_dt );
    }

    private function next_run_monthly_dom( $base_dt, $dom ) {
        $base_dt = $this->normalize_to_window( $base_dt );
        if ( '' === $base_dt ) { return ''; }
        $dom = max(1, min(31, absint($dom)));
        $tz = wp_timezone();
        $dt = new \DateTimeImmutable( $base_dt, $tz );
        $h = (int) $dt->format('H'); $m = (int) $dt->format('i');
        $next = $dt->modify('first day of next month')->setTime(0,0,0);
        $days_in = (int) $next->format('t');
        $day = min($dom, $days_in);
        $next = $next->setDate((int)$next->format('Y'), (int)$next->format('m'), $day)->setTime($h,$m,0);
        return $this->normalize_to_window($next->format('Y-m-d H:i:s'));
    }

    private function next_run_monthly_nth( $base_dt, $nth, $weekday ) {
        $base_dt = $this->normalize_to_window( $base_dt );
        if ( '' === $base_dt ) { return ''; }
        $weekday = absint($weekday);
        $tz = wp_timezone();
        $dt = new \DateTimeImmutable( $base_dt, $tz );
        $h = (int) $dt->format('H'); $m = (int) $dt->format('i');
        $month_start = $dt->modify('first day of next month')->setTime(0,0,0);
        $month_end   = $dt->modify('last day of next month')->setTime(0,0,0);

        if ( 'last' === (string) $nth ) {
            $cur = $month_end;
            for ( $i=0; $i<7; $i++ ) {
                if ( (int) $cur->format('w') === $weekday ) {
                    return $this->normalize_to_window( $cur->setTime($h,$m,0)->format('Y-m-d H:i:s') );
                }
                $cur = $cur->modify('-1 day');
            }
        } else {
            $nth_i = max(1, min(4, absint($nth)));
            $cur = $month_start;
            while ( (int) $cur->format('w') !== $weekday ) {
                $cur = $cur->modify('+1 day');
            }
            $cur = $cur->modify('+' . (($nth_i-1)*7) . ' day');
            if ( (int) $cur->format('m') === (int) $month_start->format('m') ) {
                return $this->normalize_to_window( $cur->setTime($h,$m,0)->format('Y-m-d H:i:s') );
            }
        }
        return $this->next_run_monthly_dom( $base_dt, 1 );
    }

/* =========================================================
     * Time window helpers
     * ======================================================= */

    public function is_within_window() {
        $tz = wp_timezone();
        $now = new \DateTimeImmutable( 'now', $tz );
        $start = $now->setTime( 6, 0, 0 );
        $end   = $now->setTime( 23, 0, 0 );
        return ( $now >= $start && $now <= $end );
    }

    public function is_after_end() {
        $tz = wp_timezone();
        $now = new \DateTimeImmutable( 'now', $tz );
        $end = $now->setTime( 23, 0, 0 );
        return ( $now > $end );
    }

    public function today_key() {
        return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
    }

    /* =========================================================
     * Teams
     * ======================================================= */

    /**
     * Teams list comes from existing option used by Settings (formerly levels).
     *
     * @return string[]
     */
    public function get_teams() {
        $teams = get_option( 'gac_levels', array() );
        if ( ! is_array( $teams ) ) {
            return array();
        }
        $teams = array_filter( array_map( 'sanitize_text_field', $teams ) );
        sort( $teams );
        return $teams;
    }

    /* =========================================================
     * Tracking access
     * ======================================================= */

    /**
     * Track access when viewing a page that contains [gac_dashboard].
     */
    public function maybe_track_frontend_access() {
        if ( ! is_user_logged_in() ) {
            return;
        }
        if ( ! is_singular() ) {
            return;
        }
        $post = get_post();
        if ( ! $post instanceof \WP_Post ) {
            return;
        }
        if ( ! has_shortcode( (string) $post->post_content, 'gac_dashboard' ) ) {
            return;
        }

        // Enforce time window.
        if ( ! $this->is_within_window() ) {
            if ( $this->is_after_end() ) {
                wp_logout();
            }
            return;
        }

        $this->record_access( get_current_user_id() );
    }

    /**
     * Record first access of day + last access timestamp.
     *
     * @param int $user_id
     */
    public function record_access( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return;
        }
        $today = $this->today_key();
        $first_key = self::META_FIRST_PREFIX . $today;

        if ( ! get_user_meta( $user_id, $first_key, true ) ) {
            update_user_meta( $user_id, $first_key, current_time( 'mysql' ) );
        }
        update_user_meta( $user_id, self::META_LAST_TS, time() );
    }

    /**
     * Helper: get first access date string (mysql) for given day.
     */
    public function get_first_access( $user_id, $date ) {
        return (string) get_user_meta( (int) $user_id, self::META_FIRST_PREFIX . $date, true );
    }

    public function get_last_access_ts( $user_id ) {
        return (int) get_user_meta( (int) $user_id, self::META_LAST_TS, true );
    }

    /* =========================================================
     * Blocking admin GAC pages outside window
     * ======================================================= */

    public function maybe_block_admin_gac() {
        if ( ! is_user_logged_in() ) {
            return;
        }
        if ( ! is_admin() ) {
            return;
        }

        // Only affect GAC plugin screens.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( 0 !== strpos( $page, 'gac' ) ) {
            return;
        }

        // Allow managers always (they may need access).
        if ( function_exists( 'gac_is_manager' ) && gac_is_manager() ) {
            return;
        }

        if ( $this->is_within_window() ) {
            return;
        }

        if ( $this->is_after_end() ) {
            wp_logout();
        }

        wp_die(
            esc_html__( 'O GAC está disponível apenas entre 06:00 e 23:00.', 'gac' ),
            esc_html__( 'Acesso restrito', 'gac' ),
            array( 'response' => 403 )
        );
    }

    /* =========================================================
     * Cron scheduling
     * ======================================================= */

    public function maybe_schedule_events() {
        // Logout at 23:00.
        if ( ! wp_next_scheduled( 'gac_force_logout_daily' ) ) {
            $ts = $this->next_occurrence_timestamp( 23, 0 );
            wp_schedule_event( $ts, 'daily', 'gac_force_logout_daily' );
        }
        // Reminder at 09:30.
        if ( ! wp_next_scheduled( 'gac_auto_login_reminder' ) ) {
            $ts = $this->next_occurrence_timestamp( 9, 30 );
            wp_schedule_event( $ts, 'daily', 'gac_auto_login_reminder' );
        }
    
        // Best-effort: se passou de 09:30 e o lembrete ainda não rodou hoje, dispara agora.
        $tz  = wp_timezone();
        $now = new \DateTimeImmutable( 'now', $tz );
        $today_key = $this->today_key();
        $last = (string) get_option( self::OPTION_AUTO_REMINDER, '' );
        $target = $now->setTime( 9, 30, 0 );
        if ( $now >= $target && $last !== $today_key ) {
            $this->cron_auto_login_reminder();
        }

    }

    private function next_occurrence_timestamp( $hour, $minute ) {
        $tz = wp_timezone();
        $now = new \DateTimeImmutable( 'now', $tz );
        $target = $now->setTime( (int) $hour, (int) $minute, 0 );
        if ( $target <= $now ) {
            $target = $target->modify( '+1 day' );
        }
        return $target->getTimestamp();
    }

    /**
     * Revoke sessions for all professionals at 21:00.
     */
    public function cron_force_logout() {
        $today = $this->today_key();
        update_option( self::OPTION_LAST_LOGOUT_DAY, $today, false );

        $users = $this->get_all_gac_users();
        foreach ( $users as $user ) {
            $this->revoke_user_sessions( (int) $user->ID );
        }

        if ( function_exists( 'gac_log' ) ) {
            gac_log( 'Force logout executed for ' . count( $users ) . ' users.' );
        }
    }

    private function revoke_user_sessions( $user_id ) {
        $manager = \WP_Session_Tokens::get_instance( (int) $user_id );
        $manager->destroy_all();
    }

    /**
     * Auto reminder at 09:30 for users that did not access today.
     */
    public function cron_auto_login_reminder() {
        $today = $this->today_key();
        update_option( self::OPTION_AUTO_REMINDER, $today, false );

        $users = $this->get_all_gac_users();
        $missing = array();

        foreach ( $users as $user ) {
            $first = $this->get_first_access( (int) $user->ID, $today );
            if ( empty( $first ) ) {
                $missing[] = $user;
            }
        }

        // Email reminder.
        foreach ( $missing as $user ) {
            $to = (string) $user->user_email;
            if ( empty( $to ) || ! is_email( $to ) ) {
                continue;
            }
            $subject = sprintf( __( 'Lembrete: acesse o GAC hoje (%s)', 'gac' ), wp_date( 'd/m/Y' ) );
            $message = __( 'Você ainda não acessou o GAC hoje. Por favor, acesse o sistema durante o horário de 06:00–23:00.', 'gac' );
            wp_mail( $to, $subject, $message );
        }

        if ( class_exists( '\\GAC\\Logger' ) ) {
            \GAC\Logger::log( 'alerts', 'Auto reminder (email) executado', array( 'total_missing' => count( $missing ) ) );
        }

        if ( function_exists( 'gac_log' ) ) {
            gac_log( 'Auto reminder sent to ' . count( $missing ) . ' users.' );
        }
    }

    /**
     * Query professionals: by meta _gac_profile_type = professional OR role subscriber-like.
     *
     * @return \WP_User[]
     */
    public 
    /**
     * Retorna usuários GAC (Profissionais + Gestores).
     *
     * @return array
     */
    function get_all_gac_users() {
        $q = new WP_User_Query(
            array(
                'fields'     => array( 'ID', 'display_name', 'user_email' ),
                'number'     => 9999,
                'meta_query' => array(
                    'relation' => 'OR',
                    // Novo: perfil explícito.
                    array(
                        'key'     => '_gac_profile_type',
                        'value'   => array( 'professional', 'manager' ),
                        'compare' => 'IN',
                    ),
                    // Legado: nível existe.
                    array(
                        'key'     => self::META_LEGACY_LEVEL,
                        'compare' => 'EXISTS',
                    ),
                    // Regra C: tem equipe e está ativo.
                    array(
                        'relation' => 'AND',
                        array(
                            'key'     => self::META_TEAM,
                            'compare' => 'EXISTS',
                        ),
                        array(
                            'key'     => '_gac_active',
                            'value'   => '1',
                            'compare' => '=',
                        ),
                    ),
                ),
            )
        );
        return (array) $q->get_results();
    }

function get_all_professionals() {
        // Regra de seleção (compatível com legado):
        // - _gac_profile_type = professional (novo)
        // - OU _gac_level existe (legado)
        // - OU (gac_team existe E _gac_active = 1) (normalizado - regra C)
        $q = new WP_User_Query(
            array(
                'fields'     => array( 'ID', 'display_name', 'user_email' ),
                'number'     => 9999,
                'meta_query' => array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_gac_profile_type',
                        'value'   => 'professional',
                        'compare' => '=',
                    ),
                    array(
                        'key'     => self::META_LEGACY_LEVEL,
                        'compare' => 'EXISTS',
                    ),
                    array(
                        'relation' => 'AND',
                        array(
                            'key'     => self::META_TEAM,
                            'compare' => 'EXISTS',
                        ),
                        array(
                            'key'     => '_gac_active',
                            'value'   => '1',
                            'compare' => '=',
                        ),
                    ),
                ),
            )
        );

        $users = (array) $q->get_results();
        return $users;
    }

    /* =========================================================
     * Manual alerts storage
     * ======================================================= */

    /**
     * Create manual alert.
     */
    public function handle_create_alert() {
        if ( ! function_exists( 'gac_is_manager' ) || ! gac_is_manager() ) {
            wp_die( esc_html__( 'Acesso negado.', 'gac' ) );
        }
        if ( ! isset( $_POST['gac_create_alert_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gac_create_alert_nonce'] ) ), 'gac_create_alert' ) ) {
            wp_die( esc_html__( 'Nonce inválido.', 'gac' ) );
        }

        $title   = isset( $_POST['gac_alert_title'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_alert_title'] ) ) : '';
        $message = isset( $_POST['gac_alert_message'] ) ? wp_kses_post( wp_unslash( $_POST['gac_alert_message'] ) ) : '';
        $team    = isset( $_POST['gac_alert_team'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_alert_team'] ) ) : '';
        $schedule_raw = isset( $_POST['gac_alert_schedule'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_alert_schedule'] ) ) : '';
        $schedule_at  = '';
        if ( '' !== $schedule_raw ) {
            $schedule_at = str_replace( 'T', ' ', $schedule_raw ) . ':00';
        }

        $aud_choice = isset( $_POST['gac_alert_audience_choice'] ) ? sanitize_key( wp_unslash( $_POST['gac_alert_audience_choice'] ) ) : 'all';
        $user_ids   = array();
        if ( 'many' === $aud_choice ) {
            $raw_ids = isset( $_POST['gac_alert_users'] ) ? (array) wp_unslash( $_POST['gac_alert_users'] ) : array();
            foreach ( $raw_ids as $rid ) {
                $id = absint( $rid );
                if ( $id ) {
                    $user_ids[] = $id;
                }
            }
            // Não usa filtro de equipe quando o público é selecionado manualmente.
            $team = '';
        }

        if ( '' === $title || '' === $message ) {
            wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
            exit;
        }

        $recur_type = isset( $_POST['gac_recurrence_type'] ) ? sanitize_key( wp_unslash( $_POST['gac_recurrence_type'] ) ) : 'none';
        $recur = array( 'type' => $recur_type );
        if ( 'weekly' === $recur_type ) {
            $raw = isset( $_POST['gac_recur_weekdays'] ) ? (array) wp_unslash( $_POST['gac_recur_weekdays'] ) : array();
            $days = array();
            foreach ( $raw as $d ) { $days[] = absint( $d ); }
            $recur['weekdays'] = array_values( array_unique( $days ) );
        } elseif ( 'monthly_dom' === $recur_type ) {
            $recur['dom'] = isset( $_POST['gac_recur_dom'] ) ? absint( wp_unslash( $_POST['gac_recur_dom'] ) ) : 1;
        } elseif ( 'monthly_nth' === $recur_type ) {
            $recur['nth'] = isset( $_POST['gac_recur_nth'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_recur_nth'] ) ) : '1';
            $recur['weekday'] = isset( $_POST['gac_recur_weekday'] ) ? absint( wp_unslash( $_POST['gac_recur_weekday'] ) ) : 1;
        }
        $recur_json = ( 'none' === $recur_type ) ? '' : wp_json_encode( $recur );

        $alert_id = $this->create_manual_alert_db( (int) get_current_user_id(), $title, $message, $team, $schedule_at, $aud_choice, $user_ids, $recur_json );

        $this->ensure_cron();

        if ( class_exists( '\\GAC\\Logger' ) ) {
            \GAC\Logger::log(
                'alerts',
                'Solicitação de alerta manual processada',
                array(
                    'alert_id' => (int) $alert_id,
                    'team'     => $team,
                )
            );
        }

        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
        exit;
    }

    /**
     * Get alerts applicable for user.
     */
    public function get_user_alerts( $user_id ) {
        $user_id = (int) $user_id;
        $alerts = get_option( self::OPTION_ALERTS, array() );
        if ( ! is_array( $alerts ) ) {
            $alerts = array();
        }

        $team = (string) get_user_meta( $user_id, self::META_TEAM, true );
        $out = array();

        foreach ( $alerts as $a ) {
            $a_team = isset( $a['team'] ) ? (string) $a['team'] : '';
            if ( '' !== $a_team && $a_team !== $team ) {
                continue;
            }
            $out[] = $a;
        }

        // Auto reminder pseudo-alert (after 09:30).
        $today = $this->today_key();
        $rem_date = (string) get_option( self::OPTION_AUTO_REMINDER, '' );
        if ( $rem_date === $today ) {
            $first = $this->get_first_access( $user_id, $today );
            if ( empty( $first ) && ! $this->is_auto_reminder_dismissed( $user_id, $today ) ) {
                $out[] = array(
                    'id'      => 'auto_' . $today,
                    'title'   => __( 'Atenção', 'gac' ),
                    'message' => __( 'Você ainda não acessou o GAC hoje. Por favor, acesse agora para manter sua presença diária.', 'gac' ),
                    'team'    => '',
                    'ts'      => time(),
                    'author'  => 0,
                    'auto'    => 1,
                );
            }
        }

        return $out;
    }

    private function is_auto_reminder_dismissed( $user_id, $date ) {
        $dismissed = (array) get_user_meta( (int) $user_id, self::META_DISMISSED, true );
        return in_array( 'auto_' . $date, $dismissed, true );
    }

    public function ajax_dismiss_alert() {
        check_ajax_referer( 'gac_dismiss_alert', 'nonce' );

        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            wp_send_json_error();
        }

        $recipient_id = isset( $_POST['alert_id'] ) ? absint( wp_unslash( $_POST['alert_id'] ) ) : 0;
        if ( ! $recipient_id ) {
            wp_send_json_error();
        }

        // Garante que esse recipient pertence ao usuário atual.
        global $wpdb;
        $tables = $this->get_tables();
        $sql = $wpdb->prepare(
            "SELECT id FROM {$tables['recipients']} WHERE id=%d AND user_id=%d",
            $recipient_id,
            $user_id
        );
        $found = (int) $wpdb->get_var( $sql );
        if ( ! $found ) {
            wp_send_json_error();
        }

        $this->mark_read_db( $recipient_id );

        wp_send_json_success();
    }

    /* =========================================================
     * Rendering pieces for manager UI
     * ======================================================= */

    public function render_access_table( $date, $team_filter, $paged = 1 ) {
        $date = sanitize_text_field( $date );
        $team_filter = sanitize_text_field( $team_filter );

        $users = $this->get_all_gac_users();

        // Collect.
        $rows = array();
        foreach ( $users as $u ) {
            $uid = (int) $u->ID;
            $team = (string) get_user_meta( $uid, self::META_TEAM, true );
            if ( '' === $team ) {
                $team = (string) get_user_meta( $uid, self::META_LEGACY_LEVEL, true );
            }

            if ( '' !== $team_filter && $team_filter !== $team ) {
                continue;
            }

            $first = $this->get_first_access( $uid, $date );
            $last_ts = $this->get_last_access_ts( $uid );

            $rows[] = array(
                'name'  => $u->display_name,
                'email' => $u->user_email,
                'team'  => $team,
                'first' => $first,
                'last'  => $last_ts ? wp_date( 'Y-m-d H:i:s', $last_ts ) : '',
                'ok'    => ! empty( $first ),
            );
        }

        // Group by team for display.
        usort(
            $rows,
            static function( $a, $b ) {
                $la = ! empty( $a['logged_today'] ) ? 1 : 0;
                $lb = ! empty( $b['logged_today'] ) ? 1 : 0;

                if ( $la !== $lb ) {
                    return $la <=> $lb; // 0 (não logou) primeiro.
                }

                return strcmp( (string) $a['team'], (string) $b['team'] ) ?: strcmp( (string) $a['name'], (string) $b['name'] );
            }
        );

        // Paginação.
        $per_page = 15;
        $paged    = max( 1, absint( $paged ) );
        $total    = count( $rows );
        $pages    = (int) max( 1, (int) ceil( $total / $per_page ) );
        if ( $paged > $pages ) {
            $paged = $pages;
        }
        $offset  = ( $paged - 1 ) * $per_page;
        $rows_p  = array_slice( $rows, $offset, $per_page );

ob_start();
        echo '<div style="margin-top:14px;">';
        echo '<table class="widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'Profissional', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'E-mail', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Equipe', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Primeiro acesso do dia', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Último acesso', 'gac' ) . '</th>';
        echo '<th>' . esc_html__( 'Status', 'gac' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $rows_p as $r ) {
            echo '<tr>';
            echo '<td>' . esc_html( (string) $r['name'] ) . '</td>';
            echo '<td>' . esc_html( (string) $r['email'] ) . '</td>';
            echo '<td>' . esc_html( (string) $r['team'] ) . '</td>';
            echo '<td>' . esc_html( (string) $r['first'] ) . '</td>';
            echo '<td>' . esc_html( (string) $r['last'] ) . '</td>';
            echo '<td>' . ( $r['ok'] ? '<span class="gac-badge success">' . esc_html__( 'Logou', 'gac' ) . '</span>' : '<span class="gac-badge warning">' . esc_html__( 'Não logou', 'gac' ) . '</span>' ) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
        return ob_get_clean();
    }

    public function render_recent_alerts() {
        $per_page  = \GAC\Admin_UI::get_table_per_page();
        $paged_key = 'gac_alertas_paged';
        $current   = \GAC\Admin_UI::get_current_page( $paged_key );
        $offset    = ( $current - 1 ) * $per_page;

        $total = $this->get_recent_alerts_count();
        $rows  = $this->get_recent_alerts_db( $per_page, $offset );

        $html  = '<h4 style="margin-top:18px;">' . esc_html__( 'Enviados recentemente', 'gac' ) . '</h4>';

        if ( empty( $rows ) ) {
            $html .= '<p class="gac-muted">' . esc_html__( 'Nenhum alerta enviado ainda.', 'gac' ) . '</p>';
            $html .= \GAC\Admin_UI::render_pagination_html( $total, $paged_key );
            return $html;
        }

        $html .= '<table class="widefat fixed striped" style="margin-top:8px;">';
        $html .= '<thead><tr>';
        $html .= '<th>' . esc_html__( 'ID', 'gac' ) . '</th>';
        $html .= '<th>' . esc_html__( 'Título', 'gac' ) . '</th>';
        $html .= '<th>' . esc_html__( 'Equipe', 'gac' ) . '</th>';
        $html .= '<th>' . esc_html__( 'Status', 'gac' ) . '</th>';
        $html .= '<th>' . esc_html__( 'Agendado para', 'gac' ) . '</th>';
        $html .= '<th>' . esc_html__( 'Criado em', 'gac' ) . '</th>';
        $html .= '<th>' . esc_html__( 'Relatório', 'gac' ) . '</th>';
        $html .= '</tr></thead><tbody>';

        foreach ( $rows as $r ) {
            $id = isset( $r['id'] ) ? absint( $r['id'] ) : 0;
            $title = isset( $r['title'] ) ? (string) $r['title'] : '';
            $status = isset( $r['status'] ) ? (string) $r['status'] : '';

            $team_label = esc_html__( 'Todas', 'gac' );
            if ( 'team' === ( $r['audience_type'] ?? '' ) ) {
                $team_label = (string) ( $r['audience_id'] ?? '' );
            } elseif ( 'users' === ( $r['audience_type'] ?? '' ) ) {
                $team_label = esc_html__( 'Selecionados', 'gac' );
            }

            $created = isset( $r['created_at'] ) ? (string) $r['created_at'] : '';
            $created_fmt = $created ? mysql2date( 'd/m/Y H:i', $created ) : '—';

            $sched = isset( $r['schedule_at'] ) ? (string) $r['schedule_at'] : '';
            $sched_fmt = $sched ? mysql2date( 'd/m/Y H:i', $sched ) : '—';

            $url = admin_url( 'admin.php?page=gac-manager-reports&gac_tab=report&alert_id=' . (int) $id );

            $html .= '<tr>';
            $html .= '<td>' . esc_html( (string) $id ) . '</td>';
            $html .= '<td>' . esc_html( $title ) . '</td>';
            $html .= '<td>' . esc_html( $team_label ) . '</td>';
            $html .= '<td>' . esc_html( $status ) . '</td>';
            $html .= '<td>' . esc_html( $sched_fmt ) . '</td>';
            $html .= '<td>' . esc_html( $created_fmt ) . '</td>';
            $html .= '<td><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Ver', 'gac' ) . '</a></td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
        $html .= \GAC\Admin_UI::render_pagination_html( $total, $paged_key );

        return $html;
    }

    /* =========================================================
     * Frontend alert rendering + JS
     * ======================================================= */

    public function enqueue_frontend_assets() {
        if ( ! is_user_logged_in() ) {
            return;
        }
        if ( ! is_singular() ) {
            return;
        }
        $post = get_post();
        if ( ! $post instanceof \WP_Post ) {
            return;
        }
        if ( ! has_shortcode( (string) $post->post_content, 'gac_dashboard' ) ) {
            return;
        }

        wp_register_script(
            'gac-alerts',
            plugins_url( 'assets/js/gac-alerts.js', GAC_PLUGIN_FILE ),
            array( 'jquery' ),
            GAC_VERSION,
            true
        );
        wp_enqueue_script( 'gac-alerts' );
        wp_localize_script(
            'gac-alerts',
            'gacAlerts',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( self::AJAX_DISMISS_ACTION ),
                'action'  => self::AJAX_DISMISS_ACTION,
                'fetchAction' => self::AJAX_FETCH_ACTION,
                'fetchNonce'  => wp_create_nonce( self::AJAX_FETCH_ACTION ),
                'searchAction' => self::AJAX_SEARCH_USERS_ACTION,
                'searchNonce'  => wp_create_nonce( self::AJAX_SEARCH_USERS_ACTION ),
            )
        );
    }

    public function enqueue_admin_assets( $hook ) {
        // Only on GAC admin screens that can show alerts.
        $hook = (string) $hook;
        if ( false === strpos( $hook, 'gac-admin-dashboard' ) && false === strpos( $hook, 'gac-professional-panel' ) ) {
            return;
        }
        wp_register_script(
            'gac-alerts',
            plugins_url( 'assets/js/gac-alerts.js', GAC_PLUGIN_FILE ),
            array( 'jquery' ),
            GAC_VERSION,
            true
        );
        wp_enqueue_script( 'gac-alerts' );
        wp_localize_script(
            'gac-alerts',
            'gacAlerts',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( self::AJAX_DISMISS_ACTION ),
                'action'  => self::AJAX_DISMISS_ACTION,
                'fetchAction' => self::AJAX_FETCH_ACTION,
                'fetchNonce'  => wp_create_nonce( self::AJAX_FETCH_ACTION ),
                'searchAction' => self::AJAX_SEARCH_USERS_ACTION,
                'searchNonce'  => wp_create_nonce( self::AJAX_SEARCH_USERS_ACTION ),
            )
        );
    }

    /**
     * Render alerts for current user (HTML).
     */
    public function render_user_alerts_html( $user_id ) {
        // Best-effort: dispara alertas agendados quando houver usuário ativo (mitiga atraso do WP-Cron).
        if ( method_exists( $this, 'process_scheduled_alerts' ) ) {
            $this->process_scheduled_alerts();
        }
        // Janela B: só entrega/mostra dentro do horário permitido.
        if ( method_exists( $this, 'is_within_window' ) && ! $this->is_within_window() ) {
            return '';
        }

        $alerts = $this->get_open_alerts_for_user_db( (int) $user_id );
        if ( empty( $alerts ) ) {
            return '';
        }

        $html = '<div id="gac-alerts-container">';
        foreach ( $alerts as $a ) {
            $recipient_id = (int) ( $a['recipient_id'] ?? 0 );
            $title        = (string) ( $a['title'] ?? '' );
            $message      = (string) ( $a['message'] ?? '' );

            if ( ! $recipient_id || '' === $title || '' === $message ) {
                continue;
            }

            // Marca como entregue ao exibir.
            if ( isset( $a['state'] ) && 'pending' === (string) $a['state'] ) {
                $this->mark_delivered_db( $recipient_id );
            }

            $html .= '<div class="gac-card" data-gac-alert="' . esc_attr( (string) $recipient_id ) . '" style="border-left:4px solid #1e88e5;">';
            $html .= '<div style="display:flex;gap:12px;align-items:flex-start;justify-content:space-between;">';
            $html .= '<div>';
            $html .= '<h4 style="margin-top:0;margin-bottom:8px;">' . esc_html( $title ) . '</h4>';
            $html .= '<div class="gac-muted" style="margin-bottom:10px;">' . wp_kses_post( wpautop( $message ) ) . '</div>';
            $html .= '</div>';
            $html .= '<div>';
            $html .= '<button type="button" class="button button-primary gac-dismiss-alert" data-alert="' . esc_attr( (string) $recipient_id ) . '">' . esc_html__( 'OK', 'gac' ) . '</button>';
            $html .= '</div>';
            $html .= '</div>';
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    private function ensure_cron() {
        if ( ! wp_next_scheduled( 'gac_process_scheduled_alerts' ) ) {
            wp_schedule_event( time() + 60, 'five_minutes', 'gac_process_scheduled_alerts' );
        }
    }

    public function add_cron_schedules( $schedules ) {
        if ( ! isset( $schedules['five_minutes'] ) ) {
            $schedules['five_minutes'] = array(
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display'  => __( 'Every 5 Minutes', 'gac' ),
            );
        }
        return $schedules;
    }

    public function process_scheduled_alerts() {
        if ( ! $this->is_within_window() ) {
            return;
        }

        global $wpdb;
        $tables = $this->get_tables();
        $now_ts = current_time( 'timestamp' );

        $due = $wpdb->get_results(
            "SELECT id, audience_type, audience_payload, schedule_at, recurrence
             FROM {$tables['alerts']}
             WHERE (status='scheduled' OR status='recurring') AND schedule_at IS NOT NULL
             ORDER BY schedule_at ASC
             LIMIT 50",
            ARRAY_A
        );

        if ( is_array( $due ) && ! empty( $due ) ) {
            foreach ( $due as $row ) {
                $id  = isset( $row['id'] ) ? (int) $row['id'] : 0;
                $sch = isset( $row['schedule_at'] ) ? (string) $row['schedule_at'] : '';
                if ( ! $id || '' === $sch ) {
                    continue;
                }
                $due_ts = strtotime( $sch );
                if ( false === $due_ts || $due_ts > $now_ts ) {
                    continue;
                }

                $aud_type = isset( $row['audience_type'] ) ? (string) $row['audience_type'] : '';
                $payload  = array();
                if ( ! empty( $row['audience_payload'] ) ) {
                    $decoded = json_decode( (string) $row['audience_payload'], true );
                    if ( is_array( $decoded ) ) {
                        $payload = $decoded;
                    }
                }
                $team = isset( $payload['team'] ) ? sanitize_text_field( (string) $payload['team'] ) : '';
                $user_ids = isset( $payload['user_ids'] ) && is_array( $payload['user_ids'] ) ? array_map( 'absint', $payload['user_ids'] ) : array();

                $recipients = array();
                if ( 'many' === $aud_type && ! empty( $user_ids ) ) {
                    $recipients = $this->build_frozen_recipients_from_ids( $user_ids );
                } else {
                    $recipients = $this->build_frozen_recipients( $team );
                }

                $snapshot = wp_json_encode(
                    array(
                        'recipients' => $recipients,
                        'offset'     => 0,
                    )
                );

                $wpdb->update(
                    $tables['alerts'],
                    array(
                        'status'          => 'sending',
                        'freeze_snapshot' => $snapshot,
                    ),
                    array( 'id' => $id ),
                    array( '%s', '%s' ),
                    array( '%d' )
                );

                $recur = isset( $row['recurrence'] ) ? (string) $row['recurrence'] : '';
                if ( '' !== $recur ) {
                    $r = json_decode( $recur, true );
                    if ( is_array( $r ) && ! empty( $r['type'] ) ) {
                        $next = '';
                        $type = (string) $r['type'];
                        if ( 'daily' === $type ) {
                            $next = $this->next_run_daily( $sch );
                        } elseif ( 'weekly' === $type ) {
                            $next = $this->next_run_weekly( $sch, $r['weekdays'] ?? array() );
                        } elseif ( 'monthly_dom' === $type ) {
                            $next = $this->next_run_monthly_dom( $sch, $r['dom'] ?? 1 );
                        } elseif ( 'monthly_nth' === $type ) {
                            $next = $this->next_run_monthly_nth( $sch, $r['nth'] ?? '1', $r['weekday'] ?? 1 );
                        }
                        if ( '' !== $next ) {
                            $wpdb->update(
                                $tables['alerts'],
                                array( 'schedule_at' => $next ),
                                array( 'id' => $id ),
                                array( '%s' ),
                                array( '%d' )
                            );
                        }
                    }
                }
            }
        }

        $sending = $wpdb->get_results(
            "SELECT id, freeze_snapshot
             FROM {$tables['alerts']}
             WHERE status='sending'
             ORDER BY id ASC
             LIMIT 20",
            ARRAY_A
        );

        if ( ! is_array( $sending ) || empty( $sending ) ) {
            return;
        }

        foreach ( $sending as $row ) {
            $id = isset( $row['id'] ) ? (int) $row['id'] : 0;
            if ( ! $id ) { continue; }

            $snap = isset( $row['freeze_snapshot'] ) ? (string) $row['freeze_snapshot'] : '';
            $data = json_decode( $snap, true );
            if ( ! is_array( $data ) || empty( $data['recipients'] ) || ! is_array( $data['recipients'] ) ) {
                $wpdb->update( $tables['alerts'], array( 'status' => 'sent' ), array( 'id' => $id ), array('%s'), array('%d') );
                continue;
            }

            $offset = isset( $data['offset'] ) ? absint( $data['offset'] ) : 0;
            $recipients = $data['recipients'];
            $batch = array_slice( $recipients, $offset, self::CHUNK_SIZE );

            foreach ( $batch as $r ) {
                $uid = isset( $r['user_id'] ) ? absint( $r['user_id'] ) : 0;
                if ( ! $uid ) { continue; }
                $team_snap = isset( $r['team_snapshot'] ) ? (string) $r['team_snapshot'] : '';
                $wpdb->query(
                    $wpdb->prepare(
                        "INSERT IGNORE INTO {$tables['recipients']} (alert_id, user_id, team_snapshot, state) VALUES (%d,%d,%s,%s)",
                        $id, $uid, $team_snap, 'pending'
                    )
                );
            }

            $new_offset = $offset + count( $batch );
            $data['offset'] = $new_offset;

            if ( $new_offset >= count( $recipients ) ) {
                $wpdb->update(
                    $tables['alerts'],
                    array(
                        'status'          => 'sent',
                        'freeze_snapshot' => wp_json_encode( $data ),
                    ),
                    array( 'id' => $id ),
                    array( '%s', '%s' ),
                    array( '%d' )
                );
            } else {
                $wpdb->update(
                    $tables['alerts'],
                    array( 'freeze_snapshot' => wp_json_encode( $data ) ),
                    array( 'id' => $id ),
                    array( '%s' ),
                    array( '%d' )
                );
            }
        }
    }

    /**
     * AJAX: fetch current user's open alerts (HTML).
     */
    public function ajax_fetch_alerts() {
        if ( ! is_user_logged_in() ) {
            wp_send_json_error();
        }
        check_ajax_referer( self::AJAX_FETCH_ACTION, 'nonce' );

        $user_id = (int) get_current_user_id();

        // Best-effort: process scheduled alerts when a user is active (mitiga atraso do WP-Cron).
        if ( method_exists( $this, 'process_scheduled_alerts' ) ) {
            $this->process_scheduled_alerts();
        }

        $html = $this->render_user_alerts_html( $user_id );

        wp_send_json_success(
            array(
                'html' => (string) $html,
            )
        );
    }


    /**
     * AJAX: busca profissionais para multi-select (gestor).
     */
    public function ajax_search_professionals() {
        if ( ! function_exists( 'gac_is_manager' ) || ! gac_is_manager() ) {
            wp_send_json_error();
        }
        check_ajax_referer( self::AJAX_SEARCH_USERS_ACTION, 'nonce' );

        $q = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
        $q = trim( $q );
        if ( '' === $q ) {
            wp_send_json_success( array( 'items' => array() ) );
        }

        $users = $this->get_all_gac_users();
        $items = array();

        $q_l = strtolower( remove_accents( $q ) );
        foreach ( $users as $u ) {
            $name  = isset( $u->display_name ) ? (string) $u->display_name : '';
            $email = isset( $u->user_email ) ? (string) $u->user_email : '';
            $hay   = strtolower( remove_accents( $name . ' ' . $email ) );
            if ( false === strpos( $hay, $q_l ) ) {
                continue;
            }
            $items[] = array(
                'id'    => (int) $u->ID,
                'label' => $name . ' — ' . $email,
            );
            if ( count( $items ) >= 20 ) {
                break;
            }
        }

        wp_send_json_success( array( 'items' => $items ) );
    }


}    const OPT_TEAMS = 'gac_levels';

        // Ordenação: não logou primeiro, depois por equipe e nome.
        $rows = is_array( $rows ) ? $rows : array();
        $pages = isset( $pages ) ? (int) $pages : 1;
        foreach ( $rows as &$r ) {
            $r['logged_today'] = ( ! empty( $r['first_access'] ) );
        }
        unset( $r );



        // Links de paginação (mantém filtros).
        if ( $pages > 1 ) {
            $base_args = array(
                'page'     => ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'gac-admin-dashboard' ),
                'gac_tab'  => ( ( isset( $_GET['page'] ) && 'gac-manager-reports' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) ? 'acessos' : null ),
                'tab'      => ( ( isset( $_GET['page'] ) && 'gac-manager-reports' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) ? null : 'acessos' ),
                'gac_date' => $date,
            );
            if ( '' !== $team_filter ) {
                $base_args['gac_team'] = $team_filter;
            }

            echo '<div class="tablenav"><div class="tablenav-pages" style="margin:12px 0 0;">';
            echo '<span class="displaying-num">' . esc_html( sprintf( __( '%d itens', 'gac' ), $total ) ) . '</span> ';

            $prev = max( 1, $paged - 1 );
            $next = min( $pages, $paged + 1 );

            $prev_url = add_query_arg( $base_args + array( 'gac_paged' => $prev ), admin_url( 'admin.php' ) );
            $next_url = add_query_arg( $base_args + array( 'gac_paged' => $next ), admin_url( 'admin.php' ) );

            echo '<span class="pagination-links">';
            echo '<a class="button" href="' . esc_url( $prev_url ) . '" ' . ( $paged <= 1 ? 'disabled="disabled"' : '' ) . '>&laquo;</a> ';
            echo '<span class="paging-input">' . esc_html( $paged . ' / ' . $pages ) . '</span> ';
            echo '<a class="button" href="' . esc_url( $next_url ) . '" ' . ( $paged >= $pages ? 'disabled="disabled"' : '' ) . '>&raquo;</a>';
            echo '</span>';

            echo '</div></div>';
        }