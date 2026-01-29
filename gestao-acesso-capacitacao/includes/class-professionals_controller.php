<?php
/**
 * Controlador de profissionais no painel do gestor (CRUD básico).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Professionals_Controller
 */
class Professionals_Controller {

    const ROLE = 'gac_professional';

    const MANAGER_ROLE = 'gac_manager';
    const CAP_MANAGE  = 'gac_manage';

    /**
     * Constructor.
     */
    /**
     * Check whether the current user can manage professionals actions.
     *
     * We keep this defensive because some environments customize admin capabilities.
     *
     * @return bool
     */
    private function current_user_can_manage() {
        $user = wp_get_current_user();
        if ( ! $user || ! $user->ID ) {
            return false;
        }

        if ( user_can( $user, 'gac_manage' ) || user_can( $user, 'manage_options' ) || user_can( $user, 'edit_users' ) ) {
            return true;
        }

        $roles = isset( $user->roles ) ? (array) $user->roles : array();
        return in_array( 'administrator', $roles, true );
    }

    public function __construct() {
        // Ações de formulário (admin-post).
        add_action( 'admin_post_gac_save_professional', array( $this, 'handle_save_professional' ) );
        add_action( 'admin_post_gac_toggle_professional', array( $this, 'handle_toggle_professional' ) );
        add_action( 'admin_post_gac_reset_prof_password', array( $this, 'handle_reset_prof_password' ) );

        // Em multisite, garante que usuários GAC logados tenham acesso ao site atual.
        add_action( 'admin_init', array( $this, 'maybe_fix_current_user_blog_membership' ) );
// Garante roles/caps do plugin.
        self::ensure_role();
        self::ensure_manager_role();
    }

    /**
     * Garante que o papel do profissional existe.
     */
    public static function ensure_role() {
        self::cleanup_duplicate_roles();
        $caps = array(
            'read'                 => true,
            'level_0'              => true,
            'edit_posts'           => true,
            'edit_others_posts'    => true,
            'edit_published_posts' => true,
            // Não queremos que publique do zero.
            'publish_posts'        => false,
            // Mantém mais seguro.
            'delete_posts'         => false,
        );

        if ( ! get_role( self::ROLE ) ) {
            add_role(
                self::ROLE,
                __( 'Profissional GAC', 'gac' ),
                $caps
            );
        } else {
            $role = get_role( self::ROLE );
            if ( $role ) {
                foreach ( $caps as $cap => $grant ) {
                    if ( $grant ) {
                        $role->add_cap( $cap );
                    } else {
                        $role->remove_cap( $cap );
                    }
                }
            }
        }
    }

    public static function ensure_manager_role() {
        self::cleanup_duplicate_roles();
        $caps = array(
            'read'           => true,
            'level_0'        => true,
            self::CAP_MANAGE => true,
        );

        if ( ! get_role( self::MANAGER_ROLE ) ) {
            add_role(
                self::MANAGER_ROLE,
                __( 'Gestor GAC', 'gac' ),
                $caps
            );
        } else {
            $role = get_role( self::MANAGER_ROLE );
            if ( $role ) {
                foreach ( $caps as $cap => $grant ) {
                    if ( $grant ) {
                        $role->add_cap( $cap );
                    } else {
                        $role->remove_cap( $cap );
                    }
                }
            }
        }

        // Administrador também pode gerir o GAC.
        $admin = get_role( 'administrator' );
        if ( $admin && ! $admin->has_cap( self::CAP_MANAGE ) ) {
            $admin->add_cap( self::CAP_MANAGE );
        }
    }


    /**
     * Cria / atualiza profissional (usuário + meta de nível/ativo).
     */
    public function handle_save_professional() {
        if ( ! current_user_can( 'gac_manage' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Você não tem permissão para salvar profissionais.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_nonce'] ) || ! wp_verify_nonce( $_POST['gac_nonce'], 'gac_save_professional' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $user_id = isset( $_POST['gac_professional_id'] ) ? absint( $_POST['gac_professional_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $name    = isset( $_POST['gac_professional_name'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_professional_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $email   = isset( $_POST['gac_professional_email'] ) ? sanitize_email( wp_unslash( $_POST['gac_professional_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $nivel   = isset( $_POST['gac_professional_level'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_professional_level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( empty( $name ) || empty( $email ) || empty( $nivel ) ) {
            wp_redirect( add_query_arg( 'gac_msg', 'missing_fields', wp_get_referer() ) );
            exit;
        }

        // Valida a equipe informada contra a lista cadastrada em Ajustes.
        $allowed_teams = Settings::get_levels();
        $allowed_teams[] = 'Todos';

        if ( ! in_array( $nivel, $allowed_teams, true ) ) {
            wp_redirect( add_query_arg( 'gac_msg', 'invalid_team', wp_get_referer() ) );
            exit;
        }


        $is_new = false;

        // Garante que o papel existe.
        self::ensure_role();
        self::ensure_manager_role();

        $userdata = array(
            'user_email'   => $email,
            'display_name' => $name,
            'role'         => self::ROLE,
        );

        if ( $user_id ) {
            // Atualiza usuário existente.
            $userdata['ID'] = $user_id;
            $user_id        = wp_update_user( $userdata );

        } else {
            $is_new = true;

            // Usuário novo: gera login e senha.
            $login_base = sanitize_user( current( explode( '@', $email ) ), true );
            $user_login = $this->generate_unique_login( $login_base );
            $password   = wp_generate_password( 16, true, true );

            $userdata['user_login'] = $user_login;
            $userdata['user_pass']  = $password;

            $user_id = wp_insert_user( $userdata );

            if ( ! is_wp_error( $user_id ) ) {
                // Força troca de senha no primeiro acesso.
                update_user_meta( (int) $user_id, '_gac_force_pw_reset', 1 );

                // Armazena senha inicial por poucos minutos para exibir ao gestor (não persistir em meta).
                $t_key = 'gac_init_pwd_' . (int) $user_id . '_' . (int) get_current_user_id();
                set_transient( $t_key, $password, 10 * MINUTE_IN_SECONDS );

                if ( class_exists( '\\GAC\\Logger' ) ) {
                    Logger::log( 'professionals', 'Senha inicial gerada para novo profissional', array( 'user_id' => (int) $user_id ) );
                }
            }
        }

        if ( is_wp_error( $user_id ) ) {
            wp_redirect( add_query_arg( 'gac_msg', 'error_save', wp_get_referer() ) );
            exit;
        }

        // Meta de nível e status ativo.
        update_user_meta( $user_id, '_gac_level', $nivel );
        update_user_meta( $user_id, 'gac_team', $nivel );
        update_user_meta( $user_id, '_gac_profile_type', 'professional' );

        // Aplica o papel WP (caps) para permitir editar posts publicados (sem publicar do zero).
        $user_obj = get_user_by( 'id', (int) $user_id );
        if ( $user_obj && ! user_can( (int) $user_id, 'manage_options' ) ) {
            self::ensure_user_on_current_blog( (int) $user_id, self::ROLE );

            $user_obj->add_role( self::ROLE );
        }

        if ( ! get_user_meta( $user_id, '_gac_active', true ) ) {
            update_user_meta( $user_id, '_gac_active', 1 );
        }

        if ( $is_new ) {
            wp_redirect( add_query_arg( array( 'gac_msg' => 'saved', 'gac_show_pwd' => '1', 'gac_user_id' => (int) $user_id ), wp_get_referer() ) );
        } else {
            wp_redirect( add_query_arg( 'gac_msg', 'saved', wp_get_referer() ) );
        }
        exit;
    }

    /**
     * Ativa / desativa profissional (não apaga).
     */
    public function handle_toggle_professional() {
        if ( ! current_user_can( 'gac_manage' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Você não tem permissão para alterar o status de profissionais.', 'gac' ) );
        }

        if ( ! isset( $_POST['gac_nonce'] ) || ! wp_verify_nonce( $_POST['gac_nonce'], 'gac_toggle_professional' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_die( esc_html__( 'Falha na verificação de segurança.', 'gac' ) );
        }

        $user_id = isset( $_POST['gac_professional_id'] ) ? absint( $_POST['gac_professional_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $status  = isset( $_POST['gac_new_status'] ) ? absint( $_POST['gac_new_status'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( ! $user_id ) {
            wp_redirect( wp_get_referer() );
            exit;
        }

        update_user_meta( $user_id, '_gac_active', $status ? 1 : 0 );

        wp_redirect( add_query_arg( 'gac_msg', 'status_changed', wp_get_referer() ) );
        exit;
    }

    /**
     * Gera um login único baseado no e-mail.
     *
     * @param string $base Login base.
     * @return string
     */
    protected function generate_unique_login( $base ) {
        $login  = $base;
        $suffix = 1;

        while ( username_exists( $login ) ) {
            $login = $base . $suffix;
            $suffix++;
        }

        return $login;
    }

    /**
     * Busca todos os profissionais (para listar na tabela).
     *
     * @return \WP_User[]
     */
    
    /**
     * Retorna todos os profissionais com nível configurado no GAC.
     *
     * @return \WP_User[]
     */
    public static function get_professionals() {
        // Independente do papel do WordPress, considera qualquer usuário
        // que possua o meta `_gac_level` definido. Assim, todas as telas
        // (cadastro, painel global, novo feedback) enxergam o mesmo conjunto.
        $args = array(
            'meta_key'     => '_gac_level',
            'meta_compare' => 'EXISTS',
            'orderby'      => 'display_name',
            'order'        => 'ASC',
            'number'       => 999,
        );

        return get_users( $args );
    }


    /**
     * Remove roles "fantasmas" criados em versões anteriores (mesmo nome, keys diferentes).
     *
     * @return void
     */
    
    /**
     * Ajusta o usuário atual para evitar bloqueio de acesso ao wp-admin.
     * (No single-site, apenas retorna.)
     *
     * @return void
     */
    public function maybe_fix_current_user_blog_membership() {
        // Em single-site não há associação por blog.
        if ( ! is_multisite() ) {
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return;
        }

        $user = get_user_by( 'id', (int) $user_id );
        if ( ! $user ) {
            return;
        }

        if ( in_array( self::ROLE, (array) $user->roles, true ) ) {
            self::ensure_user_on_current_blog( (int) $user_id, self::ROLE );
        }

        if ( in_array( self::MANAGER_ROLE, (array) $user->roles, true ) ) {
            self::ensure_user_on_current_blog( (int) $user_id, self::MANAGER_ROLE );
        }
    }

protected static function cleanup_duplicate_roles() {
        global $wp_roles;

        if ( ! isset( $wp_roles ) || ! $wp_roles instanceof \WP_Roles ) {
            $wp_roles = wp_roles();
        }

        if ( ! $wp_roles ) {
            return;
        }

        foreach ( $wp_roles->roles as $key => $role_data ) {
            if ( ! isset( $role_data['name'] ) ) {
                continue;
            }

            // Mantém apenas a key oficial.
            if ( 'Profissional GAC' === $role_data['name'] && self::ROLE !== $key ) {
                remove_role( $key );
            }

            if ( 'Gestor GAC' === $role_data['name'] && self::MANAGER_ROLE !== $key ) {
                remove_role( $key );
            }
        }
    }

    /**
     * Em multisite, garante que o usuário é membro do site atual, evitando:
     * "Você não tem permissão para editar este site."
     *
     * @param int    $user_id User ID.
     * @param string $role    Role.
     * @return void
     */
    protected static function ensure_user_on_current_blog( $user_id, $role ) {
        $user_id = (int) $user_id;

        if ( ! $user_id || ! is_multisite() ) {
            return;
        }

        $blog_id = get_current_blog_id();

        if ( ! is_user_member_of_blog( $user_id, $blog_id ) ) {
            add_user_to_blog( $blog_id, $user_id, $role );
        }
    }




    /**
     * Reseta a senha do profissional para uma senha aleatória forte e força troca no primeiro acesso.
     *
     * @return void
     */
    public function handle_reset_prof_password() {
        // Permission gate (defensive).
        if ( ! $this->current_user_can_manage() ) {
            if ( class_exists( '\\GAC\\Logger' ) ) {
                $u     = wp_get_current_user();
                $roles = ( $u && isset( $u->roles ) ) ? (array) $u->roles : array();
                \GAC\Logger::log(
                    'professionals',
                    'Ação negada: reset de senha (sem permissão)',
                    array(
                        'current_user_id'   => ( $u && isset( $u->ID ) ) ? (int) $u->ID : 0,
                        'roles'             => $roles,
                        'can_gac_manage'     => current_user_can( 'gac_manage' ),
                        'can_manage_options' => current_user_can( 'manage_options' ),
                        'can_edit_users'     => current_user_can( 'edit_users' ),
                        'request_uri'        => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
                        'referer'            => wp_get_referer(),
                    ),
                    'warning'
                );
            }
            wp_die( esc_html__( 'Sem permissão para acessar esta página.', 'gac' ) );
        }

        $nonce = isset( $_POST['gac_reset_prof_password_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_reset_prof_password_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gac_reset_prof_password' ) ) {
            wp_die( esc_html__( 'Nonce inválido.', 'gac' ) );
        }

        $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
        if ( ! $user_id ) {
            wp_die( esc_html__( 'Usuário inválido.', 'gac' ) );
        }

        $password = wp_generate_password( 16, true, true );
        wp_set_password( $password, (int) $user_id );

        update_user_meta( (int) $user_id, '_gac_force_pw_reset', 1 );

        $t_key = 'gac_init_pwd_' . (int) $user_id . '_' . (int) get_current_user_id();
        set_transient( $t_key, $password, 10 * MINUTE_IN_SECONDS );

        if ( class_exists( '\\GAC\\Logger' ) ) {
            Logger::log( 'professionals', 'Senha resetada (aleatória) para profissional', array( 'user_id' => (int) $user_id ) );
        }

        $redirect = wp_get_referer();
        if ( isset( $_POST['_redirect'] ) ) {
            $posted_redirect = esc_url_raw( wp_unslash( $_POST['_redirect'] ) );
            if ( ! empty( $posted_redirect ) ) {
                // Avoid redirecting to a non-registered admin page slug.
                if ( false === strpos( $posted_redirect, 'page=gac-professionals' ) ) {
                    $redirect = $posted_redirect;
                }
            }
        }

        if ( empty( $redirect ) ) {
            $redirect = admin_url( 'admin.php?page=gac-admin-dashboard' );
        }
        wp_safe_redirect(
            add_query_arg(
                array(
                    'gac_pwd_reset' => '1',
                    'gac_show_pwd'  => '1',
                    'gac_user_id'   => (int) $user_id,
                ),
                $redirect
            )
        );
        exit;
    }

}