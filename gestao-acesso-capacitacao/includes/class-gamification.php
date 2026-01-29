<?php
/**
 * Gamificação: medalhas automáticas e manuais + ranking público.
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gamification {

    const OPTION_THRESHOLDS = 'gac_auto_medals_thresholds';

    public function __construct() {
        add_shortcode( 'gac_ranking_mensal', array( $this, 'shortcode_monthly_ranking' ) );
    }

    /**
     * Thresholds padrão.
     *
     * @return array
     */
    public static function get_default_thresholds() {
        return array(
            'bronze'   => 2,
            'silver'   => 5,
            'gold'     => 10,
            'platinum' => 15,
            'diamond'  => 20,
        );
    }

    /**
     * Lê thresholds configurados.
     *
     * @return array
     */
    public static function get_thresholds( $context = 'contribution' ) {
        $context = ( 'feedback' === $context ) ? 'feedback' : 'contribution';

        $thr = get_option( self::OPTION_THRESHOLDS );
        if ( ! is_array( $thr ) ) {
            $thr = array();
        }

        $defaults = self::get_default_thresholds();

        // Novo formato: ['feedback'=>[], 'contribution'=>[]]
        if ( isset( $thr[ $context ] ) && is_array( $thr[ $context ] ) ) {
            $thr = $thr[ $context ];
        }

        // Formato antigo: ['bronze'=>...]
        $out = array();
        foreach ( $defaults as $k => $v ) {
            $out[ $k ] = isset( $thr[ $k ] ) ? absint( $thr[ $k ] ) : absint( $v );
        }

        // Garante ordem crescente.
        $out['silver']   = max( $out['silver'], $out['bronze'] );
        $out['gold']     = max( $out['gold'], $out['silver'] );
        $out['platinum'] = max( $out['platinum'], $out['gold'] );
        $out['diamond']  = max( $out['diamond'], $out['platinum'] );

        return $out;
    }

    /**
     * Retorna tipo de medalha automática (baseada no total acumulado).
     *
     * @param int $user_id User ID.
     * @return string empty|bronze|silver|gold|platinum|diamond
     */
    public static function get_auto_medal_type( $user_id ) {
        $user_id = absint( $user_id );
        $total   = (int) get_user_meta( $user_id, '_gac_contrib_total', true );

        $thr = self::get_thresholds( 'contribution' );

        if ( $total >= $thr['diamond'] ) {
            return 'diamond';
        }
        if ( $total >= $thr['platinum'] ) {
            return 'platinum';
        }
        if ( $total >= $thr['gold'] ) {
            return 'gold';
        }
        if ( $total >= $thr['silver'] ) {
            return 'silver';
        }
        if ( $total >= $thr['bronze'] ) {
            return 'bronze';
        }
        return 'empty';
    }

    /**
     * Renderiza medalha via PNG.
     *
     * @param string $type Tipo.
     * @param string $label Label.
     * @param string $desc Descrição.
     * @return string HTML
     */
    public static function render_medal( $type, $label = '', $desc = '' ) {
        $allowed = array( 'empty', 'bronze', 'silver', 'gold', 'platinum', 'diamond' );
        $type    = in_array( $type, $allowed, true ) ? $type : 'empty';

        $labels = array(
            'empty'    => __( 'Sem medalha', 'gac' ),
            'bronze'   => __( 'Bronze', 'gac' ),
            'silver'   => __( 'Prata', 'gac' ),
            'gold'     => __( 'Ouro', 'gac' ),
            'platinum' => __( 'Platina', 'gac' ),
            'diamond'  => __( 'Diamante', 'gac' ),
        );

        if ( '' === $label ) {
            $label = $labels[ $type ];
        }

        $src = plugins_url( 'assets/img/medals/medal-' . $type . '.png', GAC_PLUGIN_FILE );

        ob_start();
        ?>
        <article class="gac-badge gac-badge--<?php echo esc_attr( $type ); ?>" role="img" aria-label="<?php echo esc_attr( $label ); ?>">
            <img class="gac-badge__icon" src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( $label ); ?>" />
            <div class="gac-badge__label"><?php echo esc_html( $label ); ?></div>
            <?php if ( ! empty( $desc ) ) : ?>
                <div class="gac-badge__desc"><?php echo esc_html( $desc ); ?></div>
            <?php endif; ?>
        </article>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Medalha manual do gestor.
     *
     * @param int $user_id User ID.
     * @return array{type:string,reason:string,assigned_by:int,last_award_at:string}
     */
    public static function get_manual_medal( $user_id ) {
        $user_id = absint( $user_id );

        return array(
            'type'         => (string) get_user_meta( $user_id, '_gac_medal_type_manual', true ),
            'reason'       => (string) get_user_meta( $user_id, '_gac_medal_reason', true ),
            'assigned_by'  => (int) get_user_meta( $user_id, '_gac_medal_assigned_by', true ),
            'last_award_at'=> (string) get_user_meta( $user_id, '_gac_medal_last_award_at', true ),
        );
    }

    /**
     * Shortcode público do ranking mensal.
     *
     * @param array $atts Attribs.
     * @return string
     */
    public function shortcode_monthly_ranking( $atts ) {
        $atts = shortcode_atts(
            array(
                'ym'    => '',
                'limit' => 20,
            ),
            $atts,
            'gac_ranking_mensal'
        );

        $ym    = sanitize_text_field( (string) $atts['ym'] );
        $limit = absint( $atts['limit'] );

        if ( ! class_exists( 'GAC\Contributions' ) ) {
            return '';
        }

        $rows = Contributions::get_monthly_ranking( $ym ? $ym : null, $limit );

        ob_start();
        ?>
        <div class="gac-ranking">
            <h3><?php echo esc_html__( 'Ranking mensal de colaboradores', 'gac' ); ?></h3>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php echo esc_html__( 'Posição', 'gac' ); ?></th>
                        <th><?php echo esc_html__( 'Profissional', 'gac' ); ?></th>
                        <th><?php echo esc_html__( 'Contribuições no mês', 'gac' ); ?></th>
                        <th><?php echo esc_html__( 'Total acumulado', 'gac' ); ?></th>
                        <th><?php echo esc_html__( 'Medalha', 'gac' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $rows ) ) : ?>
                    <tr><td colspan="5"><?php echo esc_html__( 'Sem dados no período.', 'gac' ); ?></td></tr>
                <?php else : ?>
                    <?php $pos = 1; ?>
                    <?php foreach ( $rows as $row ) : ?>
                        <?php
                        $user = get_user_by( 'id', (int) $row['user_id'] );
                        $name = $user ? $user->display_name : '#' . (int) $row['user_id'];
                        $auto = self::get_auto_medal_type( (int) $row['user_id'] );
                        ?>
                        <tr>
                            <td><?php echo esc_html( (string) $pos ); ?></td>
                            <td><?php echo esc_html( $name ); ?></td>
                            <td><?php echo esc_html( (string) (int) $row['month_count'] ); ?></td>
                            <td><?php echo esc_html( (string) (int) $row['total'] ); ?></td>
                            <td><?php echo self::render_medal( $auto ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                        </tr>
                        <?php $pos++; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
