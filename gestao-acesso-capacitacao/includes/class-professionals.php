<?php
/**
 * Painel de Profissionais (lista básica de usuários).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Professionals {

    public function __construct() {}

    /**
     * Renderiza painel (shortcode) com listagem de profissionais.
     *
     * @return string
     */
    public function render() {
        $users = get_users(
            array(
                'meta_key'   => '_gac_profile_type',
                'meta_value' => 'professional',
                'number'     => 2000,
                'orderby'    => 'display_name',
                'order'      => 'ASC',
            )
        );

        ob_start();
        ?>
        <div class="gac-wrap">
            <h2><?php esc_html_e( 'Painel de Profissionais', 'gac' ); ?></h2>
            <?php
            // Exibe senha inicial/reset apenas uma vez (por alguns minutos).
            $show_pwd = isset( $_GET['gac_show_pwd'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_show_pwd'] ) ) : '';
            $uid_q    = isset( $_GET['gac_user_id'] ) ? absint( $_GET['gac_user_id'] ) : 0;

            if ( '1' === $show_pwd && $uid_q ) {
                $t_key = 'gac_init_pwd_' . (int) $uid_q . '_' . (int) get_current_user_id();
                $pwd   = get_transient( $t_key );

                if ( $pwd ) {
                    delete_transient( $t_key );
                    $u = get_user_by( 'id', (int) $uid_q );
                    ?>
                    <div class="notice notice-success">
                        <p>
                            <?php
                            echo esc_html__( 'Senha inicial gerada (copie e envie ao profissional):', 'gac' ) . ' ';
                            ?> <input type="text" class="regular-text" readonly value="<?php echo esc_attr( $pwd ); ?>" style="max-width:280px;" />
                        <button type="button" class="button" data-gac-copy="<?php echo esc_attr( $pwd ); ?>" data-gac-label="<?php echo esc_attr__( 'Copiar', 'gac' ); ?>" data-gac-copied-label="<?php echo esc_attr__( 'Copiado', 'gac' ); ?>"><?php esc_html_e( 'Copiar', 'gac' ); ?></button>
                        <?php
                            if ( $u instanceof \WP_User ) {
                                echo ' — ' . esc_html__( 'Usuário:', 'gac' ) . ' <strong>' . esc_html( $u->user_login ) . '</strong>';
                            }
                            ?>
                        </p>
                        <p class="description"><?php esc_html_e( 'Por segurança, o profissional será obrigado a trocar a senha no primeiro acesso.', 'gac' ); ?></p>
                    </div>
                    <?php
                } else {
                    ?>
                    <div class="notice notice-warning"><p><?php esc_html_e( 'A senha já expirou (ou já foi exibida). Use "Resetar senha" se precisar gerar outra.', 'gac' ); ?></p></div>
                    <?php
                }
            }
            ?>


            <?php if ( isset( $_GET['gac_pwd_reset'] ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e( 'Senha resetada para o padrão.', 'gac' ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( empty( $users ) ) : ?>
                <p><?php esc_html_e( 'Nenhum profissional encontrado.', 'gac' ); ?></p>
            <?php else : ?>
                <table class="gac-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Nome', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'E-mail', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Equipe', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Usuário', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Ações', 'gac' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $users as $user ) : ?>
                            <?php $level = get_user_meta( $user->ID, '_gac_level', true ); ?>
                            <tr>
                                <td><?php echo esc_html( $user->display_name ); ?></td>
                                <td><?php echo esc_html( $user->user_email ); ?></td>
                                <td><?php echo esc_html( $level ? $level : '-' ); ?></td>
                                <td><?php echo esc_html( $user->user_login ); ?></td>
                                <td>
                                    <?php if ( function_exists( 'gac_is_manager' ) && gac_is_manager() ) : ?>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                            <?php wp_nonce_field( 'gac_reset_prof_password', 'gac_reset_prof_password_nonce' ); ?>
                                            <input type="hidden" name="action" value="gac_reset_prof_password" />
                                            <input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user->ID ); ?>" />
                                            <input type="hidden" name="_redirect" value="<?php echo esc_attr( admin_url( 'admin.php?page=gac-professionals' ) ); ?>" />
                                            <button type="submit" class="button">
                                                <?php esc_html_e( 'Gerar nova senha', 'gac' ); ?>
                                            </button>
                                        </form>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
