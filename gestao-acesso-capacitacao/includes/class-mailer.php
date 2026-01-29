<?php
/**
 * Envio de notificações de feedback por e-mail.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe responsável por enviar notificações automáticas
 * quando novos feedbacks são criados.
 */
class Mailer {

    /**
     * Construtor: registra hooks.
     */
    public function __construct() {
        add_action( 'gac_feedback_created', array( $this, 'on_feedback_created' ), 10, 2 );
    }

    /**
     * Manipula evento de criação de feedback.
     *
     * @param int   $feedback_id ID do feedback.
     * @param array $data        Dados do feedback inserido na tabela gac_feedbacks.
     */
    public function on_feedback_created( $feedback_id, $data ) {
        $feedback_id = (int) $feedback_id;
        if ( $feedback_id <= 0 ) {
            return;
        }

        // Configurações definidas no painel GAC -> Capacitação.
        $notifications = Settings::get_notifications_settings();
        $templates     = Settings::get_email_templates();

        $notify_manager = ! empty( $notifications['notify_manager'] );
        $notify_tech    = ! empty( $notifications['notify_tech'] );
        $extra_emails   = isset( $notifications['extra_emails'] ) ? (string) $notifications['extra_emails'] : '';

        // Lista de e-mails extras (um por linha, vírgula ou ponto-e-vírgula).
        $extra_list = array();
        if ( '' !== $extra_emails ) {
            $parts = preg_split( '/[\r\n,;]+/', $extra_emails );
            if ( is_array( $parts ) ) {
                foreach ( $parts as $part ) {
                    $email = sanitize_email( trim( $part ) );
                    if ( $email && is_email( $email ) ) {
                        $extra_list[] = $email;
                    }
                }
            }
        }

        // Profissionalnico e gestor envolvidos nesse feedback.
        $user_id    = isset( $data['user_id'] ) ? (int) $data['user_id'] : 0;
        $manager_id = isset( $data['manager_id'] ) ? (int) $data['manager_id'] : 0;

        $tech    = $user_id ? get_user_by( 'id', $user_id ) : null;
        $manager = $manager_id ? get_user_by( 'id', $manager_id ) : null;

        // Título da instrução (se disponível).
        $instruction_title = '';
        if ( ! empty( $data['instruction_id'] ) ) {
            global $wpdb;
            $instructions_table = $wpdb->prefix . 'gac_instructions';
            $instruction        = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT title FROM {$instructions_table} WHERE id = %d",
                    (int) $data['instruction_id']
                )
            );
            if ( $instruction && ! empty( $instruction->title ) ) {
                $instruction_title = $instruction->title;
            }
        }

        $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $site_url  = home_url( '/' );

        $feedback_title   = isset( $data['title'] ) ? (string) $data['title'] : '';
        $feedback_message = isset( $data['message'] ) ? (string) $data['message'] : '';

        // Contexto para templates.
        $context = array(
            'tech_name'         => $tech ? $tech->display_name : '',
            'tech_email'        => $tech ? $tech->user_email : '',
            'manager_name'      => $manager ? $manager->display_name : '',
            'manager_email'     => $manager ? $manager->user_email : '',
            'instruction_title' => $instruction_title,
            'feedback_title'    => $feedback_title,
            'feedback_message'  => $feedback_message,
            'site_name'         => $site_name,
            'site_url'          => $site_url,
        );

        /*
         * E-MAIL PARA O PROFISSIONAL
         */
        if ( $notify_tech && $tech && is_email( $tech->user_email ) ) {
            $subject_tpl = isset( $templates['new_feedback_tech_subject'] ) ? $templates['new_feedback_tech_subject'] : '';
            $body_tpl    = isset( $templates['new_feedback_tech_body'] ) ? $templates['new_feedback_tech_body'] : '';

            if ( '' === $subject_tpl ) {
                $subject_tpl = __( 'Novo feedback para você: {instruction_title}', 'gac' );
            }

            if ( '' === $body_tpl ) {
                $body_tpl = __( 'Você recebeu um novo feedback sobre a instrução {instruction_title}. Acesse {site_url} para mais detalhes.', 'gac' );
            }

            $subject = $this->render_template( $subject_tpl, $context );
            $body    = $this->render_template( $body_tpl, $context );

            wp_mail( $tech->user_email, $subject, $body );
        }

        /*
         * E-MAIL PARA GESTORES / E-MAILS EXTRAS
         */
        if ( $notify_manager || ! empty( $extra_list ) ) {
            $recipients = array();

            if ( $notify_manager && $manager && is_email( $manager->user_email ) ) {
                $recipients[] = $manager->user_email;
            }

            if ( ! empty( $extra_list ) ) {
                $recipients = array_merge( $recipients, $extra_list );
            }

            $recipients = array_unique( $recipients );

            if ( ! empty( $recipients ) ) {
                $subject_tpl = isset( $templates['new_feedback_manager_subject'] ) ? $templates['new_feedback_manager_subject'] : '';
                $body_tpl    = isset( $templates['new_feedback_manager_body'] ) ? $templates['new_feedback_manager_body'] : '';

                if ( '' === $subject_tpl ) {
                    $subject_tpl = __( 'Feedback encaminhado para o profissional: {instruction_title}', 'gac' );
                }

                if ( '' === $body_tpl ) {
                    $body_tpl = __( 'Um novo feedback foi enviado para o profissional {tech_name} sobre a instrução {instruction_title}.', 'gac' );
                }

                $subject = $this->render_template( $subject_tpl, $context );
                $body    = $this->render_template( $body_tpl, $context );

                foreach ( $recipients as $email ) {
                    wp_mail( $email, $subject, $body );
                }
            }
        }
    }

    /**
     * Substitui placeholders no template.
     *
     * @param string $template Template com placeholders ({tech_name}, etc.).
     * @param array  $context  Valores para substituir.
     *
     * @return string
     */
    protected function render_template( $template, array $context ) {
        $replacements = array(
            '{tech_name}'         => isset( $context['tech_name'] ) ? $context['tech_name'] : '',
            '{tech_email}'        => isset( $context['tech_email'] ) ? $context['tech_email'] : '',
            '{manager_name}'      => isset( $context['manager_name'] ) ? $context['manager_name'] : '',
            '{manager_email}'     => isset( $context['manager_email'] ) ? $context['manager_email'] : '',
            '{instruction_title}' => isset( $context['instruction_title'] ) ? $context['instruction_title'] : '',
            '{feedback_title}'    => isset( $context['feedback_title'] ) ? $context['feedback_title'] : '',
            '{feedback_message}'  => isset( $context['feedback_message'] ) ? $context['feedback_message'] : '',
            '{site_name}'         => isset( $context['site_name'] ) ? $context['site_name'] : '',
            '{site_url}'          => isset( $context['site_url'] ) ? $context['site_url'] : '',
        );

        return strtr( (string) $template, $replacements );
    }
}

