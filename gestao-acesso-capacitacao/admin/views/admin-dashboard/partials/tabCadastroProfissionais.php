
<?php
// Notices (save professional).
$gac_msg = isset( $_GET['gac_msg'] ) ? sanitize_key( wp_unslash( $_GET['gac_msg'] ) ) : '';
if ( $gac_msg ) {
    $map = array(
        'missing_fields' => array( 'error', __( 'Preencha todos os campos.', 'gac' ) ),
        'invalid_team'   => array( 'error', __( 'Equipe inválida. Verifique Ajustes & Configurações.', 'gac' ) ),
        'error_save'     => array( 'error', __( 'Erro ao salvar o profissional. Verifique se o e-mail já existe.', 'gac' ) ),
        'saved'          => array( 'success', __( 'Profissional atualizado com sucesso.', 'gac' ) ),
        'saved_new'      => array( 'success', __( 'Profissional cadastrado com sucesso.', 'gac' ) ),
    );
    $type = isset( $map[ $gac_msg ][0] ) ? $map[ $gac_msg ][0] : 'info';
    $text = isset( $map[ $gac_msg ][1] ) ? $map[ $gac_msg ][1] : '';
    if ( $text ) {
        echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
    }
}

// Show initial password after creating a new professional (10 minutes window).
$show_pwd = isset( $_GET['gac_show_pwd'] ) ? sanitize_text_field( wp_unslash( $_GET['gac_show_pwd'] ) ) : '';
$uid_q    = isset( $_GET['gac_user_id'] ) ? absint( $_GET['gac_user_id'] ) : 0;
if ( '1' === $show_pwd && $uid_q ) {
    $t_key = 'gac_init_pwd_' . (int) $uid_q . '_' . (int) get_current_user_id();
    $pwd   = get_transient( $t_key );
    if ( $pwd ) {
        delete_transient( $t_key );
        $u = get_user_by( 'id', (int) $uid_q );
        echo '<div class="notice notice-success"><p>';
        echo esc_html__( 'Senha inicial (copie e envie ao profissional):', 'gac' ) . ' ';
        echo '<input type="text" class="regular-text" readonly value="' . esc_attr( $pwd ) . '" style="max-width:280px;" /> ';
        echo '<button type="button" class="button" data-gac-copy="' . esc_attr( $pwd ) . '" data-gac-label="' . esc_attr__( 'Copiar', 'gac' ) . '" data-gac-copied-label="' . esc_attr__( 'Copiado', 'gac' ) . '">' . esc_html__( 'Copiar', 'gac' ) . '</button>';
        if ( $u instanceof \WP_User ) {
            echo ' — ' . esc_html__( 'Usuário:', 'gac' ) . ' <strong>' . esc_html( $u->user_login ) . '</strong>';
        }
        echo '</p><p class="description">' . esc_html__( 'O profissional será obrigado a trocar a senha no primeiro acesso.', 'gac' ) . '</p></div>';
    }
}
?>

<?php
/**
 * Aba: Cadastro de Profissional (Admin)
 *
 * @package GAC
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'gac_is_manager' ) || ! gac_is_manager() ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'Acesso negado.', 'gac' ) . '</p></div>';
    return;
}

$levels = array();
if ( class_exists( '\\GAC\\Settings' ) && method_exists( '\\GAC\\Settings', 'get_levels' ) ) {
    $levels = (array) \GAC\Settings::get_levels();
}

$levels = array_values(
    array_filter(
        array_map(
            static function( $v ) {
                $v = sanitize_text_field( (string) $v );
                return '' === $v ? null : $v;
            },
            $levels
        )
    )
);

?>
<div class="gac-card" style="margin-top:0;">
    <h3 style="margin-top:0;"><?php echo esc_html__( 'Cadastrar novo profissional', 'gac' ); ?></h3>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gac-form-row" style="gap:12px;display:flex;flex-wrap:wrap;align-items:flex-end;">
        <?php wp_nonce_field( 'gac_save_professional', 'gac_nonce' ); ?>
        <input type="hidden" name="action" value="gac_save_professional" />
        <input type="hidden" name="gac_professional_id" value="" />

        <div style="flex:1;min-width:220px;">
            <label class="gac-label" for="gac_professional_name"><?php esc_html_e( 'Nome', 'gac' ); ?></label>
            <input id="gac_professional_name" name="gac_professional_name" type="text" class="regular-text" style="width:100%;" required />
        </div>

        <div style="flex:1;min-width:240px;">
            <label class="gac-label" for="gac_professional_email"><?php esc_html_e( 'E-mail (login)', 'gac' ); ?></label>
            <input id="gac_professional_email" name="gac_professional_email" type="email" class="regular-text" style="width:100%;" required />
        </div>

        <div style="min-width:260px;">
            <label class="gac-label" for="gac_professional_level"><?php esc_html_e( 'Equipe', 'gac' ); ?></label>
            <select id="gac_professional_level" name="gac_professional_level" class="regular-text" style="width:100%;" required>
                <option value="" selected="selected" disabled="disabled"><?php esc_html_e( 'Selecione uma equipe', 'gac' ); ?></option>
                <?php foreach ( $levels as $nivel ) : ?>
                    <option value="<?php echo esc_attr( $nivel ); ?>"><?php echo esc_html( $nivel ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="gac-form-actions" style="flex-basis:100%;margin-top:4px;">
            <button class="button button-primary" type="submit"><?php esc_html_e( 'Cadastrar novo profissional', 'gac' ); ?></button>
        </div>
    </form>
</div>

<hr style="margin:24px 0;" />

<div class="gac-card">
    <h3 style="margin-top:0;"><?php echo esc_html__( 'Profissionais cadastrados', 'gac' ); ?></h3>

    <?php
    $users = get_users(
        array(
            'role'    => 'gac_professional',
            'orderby' => 'display_name',
            'order'   => 'ASC',
        )
    );

    if ( empty( $users ) ) :
        ?>
        <p class="gac-muted"><?php echo esc_html__( 'Nenhum profissional encontrado.', 'gac' ); ?></p>
    <?php else : ?>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php echo esc_html__( 'Nome', 'gac' ); ?></th>
                    <th><?php echo esc_html__( 'E-mail (login)', 'gac' ); ?></th>
                    <th><?php echo esc_html__( 'Equipe', 'gac' ); ?></th>
                    <th><?php echo esc_html__( 'Ações', 'gac' ); ?></th>
                    <th><?php echo esc_html__( 'Nova senha', 'gac' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $users as $u ) : ?>
                    <?php
                    $uid   = (int) $u->ID;
                    $team  = (string) get_user_meta( $uid, 'gac_team', true );
                    if ( '' === $team ) {
                        $team = (string) get_user_meta( $uid, '_gac_level', true );
                    }
                    ?>
                    <tr>
                        <td><?php echo esc_html( $u->display_name ); ?></td>
                        <td><?php echo esc_html( $u->user_email ); ?></td>
                        <td><?php echo esc_html( $team ); ?></td>
                        <td>
                            <a class="button button-primary" href="<?php echo esc_url( get_edit_user_link( $uid ) ); ?>">
                                <?php echo esc_html__( 'Editar no WP', 'gac' ); ?>
                            </a>
                        </td>
                        <td class="gac-prof-pwd-col">
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
                                <?php wp_nonce_field( 'gac_reset_prof_password', 'gac_reset_prof_password_nonce' ); ?>
                                <input type="hidden" name="action" value="gac_reset_prof_password" />
                                <input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $uid ); ?>" />
                                <input type="hidden" name="return_url" value="<?php echo esc_url( admin_url( 'admin.php?page=gac-admin-dashboard&tab=cadastro' ) ); ?>" />
                                <button type="submit" class="button button-primary"><?php echo esc_html__( 'Gerar nova senha', 'gac' ); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
