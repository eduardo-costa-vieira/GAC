<?php
/**
 * Perfil de profissional (nível profissional + bloqueio) do GAC.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Profile {

    protected $meta_key_level   = '_gac_level';
    protected $meta_key_blocked = '_gac_blocked';

    public function __construct() {
        add_action( 'show_user_profile', array( $this, 'render_profile_fields' ) );
        add_action( 'edit_user_profile', array( $this, 'render_profile_fields' ) );
        add_action( 'personal_options_update', array( $this, 'save_profile_fields' ) );
        add_action( 'edit_user_profile_update', array( $this, 'save_profile_fields' ) );
    }

    public function render_profile_fields( $user ) {
        if ( ! current_user_can( 'edit_user', $user->ID ) ) {
            return;
        }

        $levels  = Settings::get_levels();
        $level   = get_user_meta( $user->ID, $this->meta_key_level, true );
        $blocked = get_user_meta( $user->ID, $this->meta_key_blocked, true );
        ?>
        <h2><?php esc_html_e( 'Capacitação (GAC)', 'gac' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="gac_level"><?php esc_html_e( 'Nível profissional', 'gac' ); ?></label></th>
                <td>
                    <select name="gac_level" id="gac_level">
                        <option value=""><?php esc_html_e( 'Nenhum', 'gac' ); ?></option>
                        <?php foreach ( $levels as $lvl ) : ?>
                            <option value="<?php echo esc_attr( $lvl ); ?>" <?php selected( $level, $lvl ); ?>><?php echo esc_html( $lvl ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e( 'Define a trilha e o conjunto de instruções aplicáveis a este profissional.', 'gac' ); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="gac_blocked"><?php esc_html_e( 'Bloquear acesso (GAC)', 'gac' ); ?></label></th>
                <td>
                    <label>
                        <input type="checkbox" name="gac_blocked" id="gac_blocked" value="1" <?php checked( (int) $blocked, 1 ); ?> />
                        <?php esc_html_e( 'Marque para bloquear o login deste usuário pelos fluxos do GAC.', 'gac' ); ?>
                    </label>
                </td>
            </tr>
        </table>
        <?php
    }

    public function save_profile_fields( $user_id ) {
        if ( ! current_user_can( 'edit_user', $user_id ) ) {
            return;
        }

        if ( isset( $_POST['gac_level'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $level = sanitize_text_field( wp_unslash( $_POST['gac_level'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ( '' === $level ) {
                delete_user_meta( $user_id, $this->meta_key_level );
            } else {
                update_user_meta( $user_id, $this->meta_key_level, strtoupper( $level ) );
            }
        }

        $blocked = isset( $_POST['gac_blocked'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $blocked ) {
            update_user_meta( $user_id, $this->meta_key_blocked, 1 );
        } else {
            delete_user_meta( $user_id, $this->meta_key_blocked );
        }
    }
}
