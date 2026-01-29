<?php
/**
 * Autenticação (login, cadastro, reset) do GAC.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Auth {

    public function __construct() {
        add_shortcode( 'gac_register', array( $this, 'render_register_shortcode' ) );
        add_shortcode( 'gac_login', array( $this, 'render_login_shortcode' ) );
        add_shortcode( 'gac_reset_link', array( $this, 'render_reset_link_shortcode' ) );
        add_shortcode( 'gac_profile', array( $this, 'render_profile_shortcode' ) );

        add_action( 'init', array( $this, 'handle_register' ) );
        add_action( 'init', array( $this, 'handle_login' ) );
        add_action( 'init', array( $this, 'handle_profile_update' ) );
        // Profissional: cair direto no Meu GAC após login (inclusive via wp-login.php).
        add_filter( 'login_redirect', array( $this, 'login_redirect' ), 9999, 3 );
        // Segurança: restringe wp-admin para Profissionais (somente Meu GAC).
        add_action( 'admin_init', array( $this, 'lockdown_professional_admin' ), 1 );
        add_action( 'admin_menu', array( $this, 'hide_professional_admin_menus' ), 999 );
        add_filter( 'show_admin_bar', array( $this, 'maybe_hide_admin_bar' ), 99 );
    }

    protected function ensure_session() {
        if ( ! session_id() ) {
            @session_start(); // phpcs:ignore WordPress.PHP.SessionFunctions
        }
    }

    /**
     * Constrói o user_login a partir de "primeiro + último nome".
     *
     * @param string $full_name Nome completo.
     * @return string
     */
    protected function build_login_from_name( $full_name ) {
        $full_name = trim( wp_strip_all_tags( $full_name ) );
        $parts     = preg_split( '/\s+/', $full_name );
        if ( empty( $parts ) ) {
            return '';
        }

        $first = $parts[0];
        $last  = $parts[count( $parts ) - 1];

        if ( '' === $first ) {
            return '';
        }

        if ( '' === $last ) {
            $login_base = $first;
        } else {
            $login_base = $first . '.' . $last;
        }

        $login_base = remove_accents( strtolower( $login_base ) );
        $login      = sanitize_user( $login_base, true );

        if ( '' === $login ) {
            $login = 'user_' . wp_generate_password( 8, false );
        }

        // Garante unicidade.
        $unique = $login;
        $i      = 2;
        while ( username_exists( $unique ) ) {
            $unique = $login + $i;
            $i++;
        }

        return $unique;
    }

    public function handle_register() {
        if ( ! isset( $_POST['gac_register_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        $this->ensure_session();

        if ( ! isset( $_POST['gac_register_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gac_register_nonce'] ) ), 'gac_register_action' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $_SESSION['gac_register_errors'] = array( __( 'Falha de segurança. Tente novamente.', 'gac' ) );
            return;
        }

        $errors = array();

        $full_name = isset( $_POST['gac_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_full_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $email     = isset( $_POST['gac_email'] ) ? sanitize_email( wp_unslash( $_POST['gac_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( '' === $full_name ) {
            $errors[] = __( 'Informe seu nome completo.', 'gac' );
        }

        if ( '' === $email || ! is_email( $email ) ) {
            $errors[] = __( 'Informe um e-mail válido.', 'gac' );
        }

        if ( email_exists( $email ) ) {
            $errors[] = __( 'Já existe um usuário com este e-mail.', 'gac' );
        }

        if ( ! empty( $errors ) ) {
            $_SESSION['gac_register_errors'] = $errors;
            return;
        }

        // Senha fixa padrão para ambiente de testes.
        $password = apply_filters( 'gac_default_password', wp_generate_password( 16, true, true ) );

        // Login baseado em primeiro + último nome.
        $user_login = $this->build_login_from_name( $full_name );

        $user_data = array(
            'user_login'   => $user_login,
            'user_pass'    => $password,
            'user_email'   => $email,
            'display_name' => $full_name,
            'role'         => apply_filters( 'gac_default_role', 'subscriber' ),
        );

        $user_id = wp_insert_user( $user_data );

        if ( is_wp_error( $user_id ) ) {
            $_SESSION['gac_register_errors'] = array( $user_id->get_error_message() );
            return;
        }

        update_user_meta( $user_id, '_gac_level', apply_filters( 'gac_default_level', 'N1' ) );

        Logger::log(
            'register',
            'Usuário criado via GAC.',
            array(
                'user_id' => $user_id,
                'email'   => $email,
                'login'   => $user_login,
            )
        );

        $_SESSION['gac_register_success'] = sprintf(
            /* translators: 1: login, 2: senha */
            __( 'Cadastro realizado com sucesso. Seu login é "%1$s" e a senha padrão é "%2$s".', 'gac' ),
            $user_login,
            $password
        );
    }

    public function handle_login() {
        if ( ! isset( $_POST['gac_login_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        $this->ensure_session();

        if ( ! isset( $_POST['gac_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gac_login_nonce'] ) ), 'gac_login_action' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $_SESSION['gac_login_errors'] = array( __( 'Falha de segurança. Tente novamente.', 'gac' ) );
            return;
        }

        $login_input = isset( $_POST['gac_login_user'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_login_user'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $password    = isset( $_POST['gac_login_pass'] ) ? (string) $_POST['gac_login_pass'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $remember    = ! empty( $_POST['gac_login_remember'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( '' === $login_input || '' === $password ) {
            $_SESSION['gac_login_errors'] = array( __( 'Informe usuário/e-mail e senha.', 'gac' ) );
            return;
        }

        $user_obj = false;
        $login    = $login_input;

        // 1) Tenta por e-mail.
        $user_obj = get_user_by( 'email', $login );
        if ( $user_obj ) {
            $login = $user_obj->user_login;
        } else {
            // 2) Tenta diretamente como login (user_login).
            $user_obj = get_user_by( 'login', $login );
            if ( ! $user_obj ) {
                // 3) Interpreta como "Primeiro Último" -> "primeiro.ultimo".
                $raw   = trim( $login_input );
                $raw   = preg_replace( '/\s+/', ' ', $raw );
                $parts = explode( ' ', $raw );
                if ( count( $parts ) >= 2 ) {
                    $first    = $parts[0];
                    $last     = $parts[count( $parts ) - 1];
                    $base     = strtolower( remove_accents( $first . '.' . $last ) );
                    $candidate = sanitize_user( $base, true );
                    if ( $candidate ) {
                        $user_obj = get_user_by( 'login', $candidate );
                        if ( $user_obj ) {
                            $login = $candidate;
                        }
                    }
                }
            }
        }

        if ( $user_obj ) {
            $blocked = get_user_meta( $user_obj->ID, '_gac_blocked', true );
            if ( $blocked ) {
                $_SESSION['gac_login_errors'] = array( __( 'Seu acesso está bloqueado. Procure o administrador.', 'gac' ) );
                return;
            }
        }

        $creds = array(
            'user_login'    => $login,
            'user_password' => $password,
            'remember'      => $remember,
        );

        $signed = wp_signon( $creds, is_ssl() );

        if ( is_wp_error( $signed ) ) {
            $_SESSION['gac_login_errors'] = array( $signed->get_error_message() );
            return;
        }

        // Redirect after successful login.
        if ( function_exists( 'gac_is_professional' ) && \gac_is_professional( (int) $signed->ID ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=gac-professional-panel' ) );
            exit;
        }

        // Gestor/Admin: mantém o padrão do WP (wp-admin).
        wp_safe_redirect( admin_url() );
        exit;
    }

    public function handle_profile_update() {
        if ( ! isset( $_POST['gac_profile_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        $this->ensure_session();

        if ( ! isset( $_POST['gac_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gac_profile_nonce'] ) ), 'gac_profile_action' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $_SESSION['gac_profile_errors'] = array( __( 'Falha de segurança. Tente novamente.', 'gac' ) );
            return;
        }

        $current_user = wp_get_current_user();
        if ( ! $current_user || 0 === $current_user->ID ) {
            return;
        }

        $errors = array();

        $full_name = isset( $_POST['gac_profile_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_profile_full_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $email     = isset( $_POST['gac_profile_email'] ) ? sanitize_email( wp_unslash( $_POST['gac_profile_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( '' === $full_name ) {
            $errors[] = __( 'Informe seu nome completo.', 'gac' );
        }

        if ( '' === $email || ! is_email( $email ) ) {
            $errors[] = __( 'Informe um e-mail válido.', 'gac' );
        } else {
            $existing = get_user_by( 'email', $email );
            if ( $existing && (int) $existing->ID !== (int) $current_user->ID ) {
                $errors[] = __( 'Já existe outro usuário com este e-mail.', 'gac' );
            }
        }

        if ( ! empty( $errors ) ) {
            $_SESSION['gac_profile_errors'] = $errors;
            return;
        }

        $update_data = array(
            'ID'           => $current_user->ID,
            'display_name' => $full_name,
            'user_email'   => $email,
        );

        $result = wp_update_user( $update_data );

        if ( is_wp_error( $result ) ) {
            $_SESSION['gac_profile_errors'] = array( $result->get_error_message() );
            return;
        }

        $_SESSION['gac_profile_success'] = __( 'Dados atualizados com sucesso.', 'gac' );
    }

    public function render_register_shortcode() {
        $this->ensure_session();

        $errors  = isset( $_SESSION['gac_register_errors'] ) ? (array) $_SESSION['gac_register_errors'] : array();
        $success = isset( $_SESSION['gac_register_success'] ) ? $_SESSION['gac_register_success'] : '';

        unset( $_SESSION['gac_register_errors'], $_SESSION['gac_register_success'] );

        ob_start();
        ?>
        <div class="gac-wrap">
            <h2><?php esc_html_e( 'Cadastro de profissional', 'gac' ); ?></h2>

            <?php
            if ( ! empty( $errors ) ) {
                foreach ( $errors as $error ) {
                    echo '<div class="gac-message gac-error"><p>' . esc_html( $error ) . '</p></div>';
                }
            }

            if ( ! empty( $success ) ) {
                echo '<div class="gac-message gac-success"><p>' . esc_html( $success ) . '</p></div>';
            }
            ?>

            <form method="post" class="gac-form gac-form-register">
                <p>
                    <label for="gac_full_name"><?php esc_html_e( 'Nome completo', 'gac' ); ?></label>
                    <input type="text" name="gac_full_name" id="gac_full_name" required />
                </p>
                <p>
                    <label for="gac_email"><?php esc_html_e( 'E-mail', 'gac' ); ?></label>
                    <input type="email" name="gac_email" id="gac_email" required />
                </p>
                <?php wp_nonce_field( 'gac_register_action', 'gac_register_nonce' ); ?>
                <p>
                    <button type="submit" name="gac_register_submit">
                        <?php esc_html_e( 'Cadastrar', 'gac' ); ?>
                    </button>
                </p>
            </form>
            <p>
                <small><?php esc_html_e( 'Para testes, a senha padrão inicial é fixa e deverá ser alterada em produção.', 'gac' ); ?></small>
            </p>
        </div>
        <?php
        return ob_get_clean();
    }

    public function render_login_shortcode() {
        $this->ensure_session();

        $errors = isset( $_SESSION['gac_login_errors'] ) ? (array) $_SESSION['gac_login_errors'] : array();
        unset( $_SESSION['gac_login_errors'] );

        ob_start();
        ?>
        <div class="gac-wrap">
            <h2><?php esc_html_e( 'Login de profissional', 'gac' ); ?></h2>

            <?php
            if ( ! empty( $errors ) ) {
                foreach ( $errors as $error ) {
                    echo '<div class="gac-message gac-error"><p>' . wp_kses_post( $error ) . '</p></div>';
                }
            }
            ?>

            <form method="post" class="gac-form gac-form-login">
                <p>
                    <label for="gac_login_user"><?php esc_html_e( 'Login, nome completo ou e-mail', 'gac' ); ?></label>
                    <input type="text" name="gac_login_user" id="gac_login_user" required />
                </p>
                <p>
                    <label for="gac_login_pass"><?php esc_html_e( 'Senha', 'gac' ); ?></label>
                    <input type="password" name="gac_login_pass" id="gac_login_pass" required />
                </p>
                <p>
                    <label>
                        <input type="checkbox" name="gac_login_remember" value="1" />
                        <?php esc_html_e( 'Lembrar-me', 'gac' ); ?>
                    </label>
                </p>
                <?php wp_nonce_field( 'gac_login_action', 'gac_login_nonce' ); ?>
                <p>
                    <button type="submit" name="gac_login_submit">
                        <?php esc_html_e( 'Entrar', 'gac' ); ?>
                    </button>
                </p>
            </form>
            <p>
                <a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
                    <?php esc_html_e( 'Esqueci minha senha', 'gac' ); ?>
                </a>
            </p>
        </div>
        <?php
        return ob_get_clean();
    }

    public function render_reset_link_shortcode() {
        ob_start();
        ?>
        <div class="gac-wrap">
            <p>
                <a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
                    <?php esc_html_e( 'Esqueci minha senha', 'gac' ); ?>
                </a>
            </p>
        </div>
        <?php
        return ob_get_clean();
    }

    public function render_profile_shortcode() {
        if ( ! is_user_logged_in() ) {
            return '<div class="gac-wrap"><p>' . esc_html__( 'Faça login para editar seus dados.', 'gac' ) . '</p></div>';
        }

        $this->ensure_session();

        $errors  = isset( $_SESSION['gac_profile_errors'] ) ? (array) $_SESSION['gac_profile_errors'] : array();
        $success = isset( $_SESSION['gac_profile_success'] ) ? $_SESSION['gac_profile_success'] : '';

        unset( $_SESSION['gac_profile_errors'], $_SESSION['gac_profile_success'] );

        $user = wp_get_current_user();

        ob_start();
        ?>
        <div class="gac-wrap">
            <h2><?php esc_html_e( 'Meu cadastro', 'gac' ); ?></h2>

            <?php
            if ( ! empty( $errors ) ) {
                foreach ( $errors as $error ) {
                    echo '<div class="gac-message gac-error"><p>' . esc_html( $error ) . '</p></div>';
                }
            }

            if ( ! empty( $success ) ) {
                echo '<div class="gac-message gac-success"><p>' . esc_html( $success ) . '</p></div>';
            }
            ?>

            <form method="post" class="gac-form gac-form-profile">
                <p>
                    <label for="gac_profile_full_name"><?php esc_html_e( 'Nome completo', 'gac' ); ?></label>
                    <input type="text" name="gac_profile_full_name" id="gac_profile_full_name" value="<?php echo esc_attr( $user->display_name ); ?>" required />
                </p>
                <p>
                    <label for="gac_profile_email"><?php esc_html_e( 'E-mail', 'gac' ); ?></label>
                    <input type="email" name="gac_profile_email" id="gac_profile_email" value="<?php echo esc_attr( $user->user_email ); ?>" required />
                </p>
                <?php wp_nonce_field( 'gac_profile_action', 'gac_profile_nonce' ); ?>
                <p>
                    <button type="submit" name="gac_profile_submit">
                        <?php esc_html_e( 'Salvar alterações', 'gac' ); ?>
                    </button>
                </p>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }


    /**
     * Garante login por e-mail (modo 1).
     *
     * @param \WP_User|\WP_Error|null $user User.
     * @param string                  $username Username/email.
     * @param string                  $password Password.
     * @return \WP_User|\WP_Error|null
     */
    public function gac_allow_email_login( $user, $username, $password ) {
        if ( $user instanceof \WP_User || $user instanceof \WP_Error ) {
            return $user;
        }

        $username = is_string( $username ) ? trim( $username ) : '';
        if ( '' === $username ) {
            return $user;
        }

        if ( false !== strpos( $username, '@' ) ) {
            $u = get_user_by( 'email', $username );
            if ( $u instanceof \WP_User ) {
                return wp_authenticate_username_password( null, $u->user_login, $password );
            }
        }

        return $user;
    }


    public function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
        if ( ! ( $user instanceof \WP_User ) ) {
            return $redirect_to;
        }

        // Profissional: sempre manda para o Meu GAC, a menos que exista um redirect explícito para fora do wp-admin.
        if ( function_exists( 'gac_is_professional' ) && \gac_is_professional( (int) $user->ID ) ) {
            $req = (string) $requested_redirect_to;

            // Se o WP está apenas mandando para /wp-admin/ (padrão), nós sobrescrevemos.
            if ( '' === $req || false !== strpos( $req, 'wp-admin' ) ) {
                return admin_url( 'admin.php?page=gac-professional-panel' );
            }

            // Se existe um redirect explícito para outra área (ex.: página específica), respeita.
            return $redirect_to;
        }

        return $redirect_to;
    }


    public function maybe_hide_admin_bar( $show ) {
        $uid = (int) get_current_user_id();
        if ( $uid && function_exists( 'gac_is_professional' ) && \gac_is_professional( $uid ) ) {
            return false;
        }
        return $show;
    }

    public function hide_professional_admin_menus() {
        $uid = (int) get_current_user_id();
        if ( ! ( $uid && function_exists( 'gac_is_professional' ) && \gac_is_professional( $uid ) ) ) {
            return;
        }
        remove_menu_page( 'index.php' );
        remove_menu_page( 'edit.php' );
        remove_menu_page( 'upload.php' );
        remove_menu_page( 'edit.php?post_type=page' );
        remove_menu_page( 'edit-comments.php' );
        remove_menu_page( 'themes.php' );
        remove_menu_page( 'plugins.php' );
        remove_menu_page( 'users.php' );
        remove_menu_page( 'tools.php' );
        remove_menu_page( 'options-general.php' );
        remove_menu_page( 'profile.php' );
    }

    public function lockdown_professional_admin() {
        if ( ! is_admin() || wp_doing_ajax() ) {
            return;
        }
        $uid = (int) get_current_user_id();
        if ( ! ( $uid && function_exists( 'gac_is_professional' ) && \gac_is_professional( $uid ) ) ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        global $pagenow;
        $pagenow = isset( $pagenow ) ? (string) $pagenow : '';

        // Permite endpoints necessários.
        if ( in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php' ), true ) ) {
            return;
        }

        // Páginas permitidas para Profissionais no wp-admin.
        $allowed_pages = array(
            'gac-professional-panel',
            'gac-gamification-help-professional',
        );

        if ( 'admin.php' === $pagenow && in_array( $page, $allowed_pages, true ) ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=gac-professional-panel' ) );
        exit;
    }
}