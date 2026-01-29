<?php
/**
 * Normalização de dados do GAC (Bloco A).
 *
 * Objetivo:
 * - Tornar `gac_team` a fonte principal (sem remover legado `_gac_level`).
 * - Garantir `_gac_active = 1` para profissionais existentes.
 * - Executar uma única vez, com trava em option.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Data_Normalizer {

    const OPT_DONE = 'gac_data_normalizer_done';

    /**
     * Registra hooks.
     */
    public function __construct() {
        add_action( 'admin_init', array( $this, 'maybe_run' ) );
    }

    /**
     * Executa a normalização uma única vez.
     */
    public function maybe_run() {
        if ( ! is_admin() ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $done = get_option( self::OPT_DONE, '' );
        if ( ! empty( $done ) ) {
            return;
        }

        $this->run();

        update_option( self::OPT_DONE, gmdate( 'c' ), false );
    }

    /**
     * Normaliza profissionais existentes.
     *
     * @return void
     */
    protected function run() {
        $users = get_users(
            array(
                'role'    => 'gac_professional',
                'fields'  => array( 'ID' ),
                'number'  => 2000,
                'orderby' => 'ID',
                'order'   => 'ASC',
            )
        );

        if ( empty( $users ) ) {
            return;
        }

        foreach ( $users as $u ) {
            $uid = (int) $u->ID;

            $team = (string) get_user_meta( $uid, 'gac_team', true );
            if ( '' === $team ) {
                $team = (string) get_user_meta( $uid, '_gac_level', true );
                if ( '' !== $team ) {
                    update_user_meta( $uid, 'gac_team', $team );
                }
            }

            // Garante ativo.
            $active = get_user_meta( $uid, '_gac_active', true );
            if ( '' === $active || '0' === (string) $active || 0 === (int) $active ) {
                update_user_meta( $uid, '_gac_active', 1 );
            }
        }
    }
}
