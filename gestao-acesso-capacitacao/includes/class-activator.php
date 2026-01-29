<?php
/**
 * Classe de ativação do plugin Gestão de Acesso e Capacitação.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Activator {

    /**
     * Executado na ativação do plugin.
     */
    public static function activate() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate    = $wpdb->get_charset_collate();
        $instructions_table = $wpdb->prefix . 'gac_instructions';
        $progress_table     = $wpdb->prefix . 'gac_user_progress';
        $feedbacks_table    = $wpdb->prefix . 'gac_feedbacks';
        $logs_table         = $wpdb->prefix . 'gac_logs';

        $sql_instructions = "CREATE TABLE {$instructions_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            title varchar(255) NOT NULL,
            last_version varchar(64) NOT NULL,
            media_type varchar(50) NOT NULL DEFAULT 'article',
            level_required varchar(50) DEFAULT NULL,
            is_mandatory tinyint(1) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY post_id (post_id),
            KEY level_required (level_required),
            KEY status (status)
        ) {$charset_collate};";

        $sql_progress = "CREATE TABLE {$progress_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            instruction_id bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            progress_percent tinyint(3) unsigned NOT NULL DEFAULT 0,
            first_access_at datetime DEFAULT NULL,
            last_access_at datetime DEFAULT NULL,
            completed_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_instruction (user_id, instruction_id),
            KEY status (status),
            KEY user_id (user_id),
            KEY instruction_id (instruction_id)
        ) {$charset_collate};";

        $sql_feedbacks = "CREATE TABLE {$feedbacks_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            manager_id bigint(20) unsigned NOT NULL,
            instruction_id bigint(20) unsigned DEFAULT NULL,
            type varchar(50) NOT NULL,
            title varchar(255) NOT NULL,
            severity varchar(20) DEFAULT NULL,
            message text NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            dispute_message text NULL,
            manager_reply text NULL,
            attachments longtext NULL,
            medal_candidate tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            resolved_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY manager_id (manager_id),
            KEY instruction_id (instruction_id),
            KEY status (status),
            KEY type (type)
        ) {$charset_collate};";



        $contrib_table = $wpdb->prefix . 'gac_contributions';

        $sql_contrib = "CREATE TABLE {$contrib_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            action varchar(20) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY post_id (post_id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_logs = "CREATE TABLE {$logs_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            level varchar(20) NOT NULL,
            context varchar(100) NOT NULL,
            message text NOT NULL,
            data longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY context (context),
            KEY created_at (created_at)
        ) {$charset_collate};";


        $alerts_table         = $wpdb->prefix . 'gac_alerts';
        $recipients_table     = $wpdb->prefix . 'gac_alert_recipients';

        $sql_alerts = "CREATE TABLE {$alerts_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            title varchar(120) NOT NULL,
            message longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'sent',
            audience_type varchar(20) NOT NULL DEFAULT 'all',
            audience_payload longtext NULL,
            freeze_snapshot longtext NULL,
            schedule_at datetime NULL,
            recurrence longtext NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY created_at (created_at),
            KEY schedule_at (schedule_at)
        ) {$charset_collate};";

        $sql_recipients = "CREATE TABLE {$recipients_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            alert_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            team_snapshot varchar(191) NULL,
            state varchar(20) NOT NULL DEFAULT 'pending',
            delivered_at datetime NULL,
            read_at datetime NULL,
            fail_reason varchar(191) NULL,
            last_error longtext NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY alert_user (alert_id, user_id),
            KEY alert_id (alert_id),
            KEY user_id (user_id),
            KEY state (state)
        ) {$charset_collate};";
        dbDelta( $sql_instructions );
        dbDelta( $sql_progress );
        dbDelta( $sql_feedbacks );


        // Upgrade: garante coluna medal_candidate em feedbacks (instalações antigas).
        $col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$feedbacks_table} LIKE %s", 'medal_candidate' ) );
        if ( empty( $col ) ) {
            $wpdb->query( "ALTER TABLE {$feedbacks_table} ADD COLUMN medal_candidate tinyint(1) NOT NULL DEFAULT 0" );
        }

        dbDelta( $sql_contrib );
        dbDelta( $sql_logs );
        dbDelta( $sql_alerts );
        dbDelta( $sql_recipients );

        // Níveis padrão (N1, N2, TODOS).
        // Medalhas automáticas (thresholds) padrão.
        if ( ! get_option( 'gac_auto_medals_thresholds' ) ) {
            update_option(
                'gac_auto_medals_thresholds',
                array(
                    'feedback'     => array(
                        'bronze'   => 2,
                        'silver'   => 5,
                        'gold'     => 10,
                        'platinum' => 15,
                        'diamond'  => 20,
                    ),
                    'contribution' => array(
                        'bronze'   => 2,
                        'silver'   => 5,
                        'gold'     => 10,
                        'platinum' => 15,
                        'diamond'  => 20,
                    ),
                )
            );
        }


        if ( ! get_option( 'gac_levels' ) ) {
            $default_levels = array( 'N1', 'N2', 'TODOS' );
            update_option( 'gac_levels', $default_levels );
        }

        // Cria páginas padrão (todas as principais telas).
        self::maybe_create_page(
            'gac-dashboard',
            __( 'Painel do Profissional', 'gac' ),
            '[gac_dashboard]',
            'gac_dashboard_page_id'
        );

        
        // O plugin não deve recriar a página "Painel de Profissionais".
        // Mantemos somente "Painel do Profissional".
        delete_option( 'gac_profissionais_page_id' );

        self::maybe_create_page(
            'gac-feedbacks',
            __( 'Feedback Colaborativo', 'gac' ),
            '[gac_feedbacks]',
            'gac_feedbacks_page_id'
        );

        self::maybe_create_page(
            'gac-cadastro',
            __( 'Cadastro', 'gac' ),
            '[gac_register]',
            'gac_register_page_id'
        );

        self::maybe_create_page(
            'gac-login',
            __( 'Login', 'gac' ),
            '[gac_login]',
            'gac_login_page_id'
        );

        self::maybe_create_page(
            'gac-meu-cadastro',
            __( 'Meu Cadastro', 'gac' ),
            '[gac_profile]',
            'gac_profile_page_id'
        );

        if ( function_exists( 'flush_rewrite_rules' ) ) {
            flush_rewrite_rules();
        }
    }

    /**
     * Cria uma página se ainda não existir.
     *
     * @param string $slug        Slug desejado.
     * @param string $title       Título da página.
     * @param string $content     Conteúdo padrão.
     * @param string $option_name Nome da opção para armazenar o ID.
     */
    protected static function maybe_create_page( $slug, $title, $content, $option_name ) {
        $existing = get_page_by_path( $slug );

        if ( $existing && 'trash' !== $existing->post_status ) {
            update_option( $option_name, (int) $existing->ID );
            return;
        }

        $page_id = wp_insert_post(
            array(
                'post_title'   => $title,
                'post_name'    => $slug,
                'post_content' => $content,
                'post_status'  => 'publish',
                'post_type'    => 'page',
            )
        );

        if ( ! is_wp_error( $page_id ) && $page_id > 0 ) {
            update_option( $option_name, (int) $page_id );
        }
    }
}