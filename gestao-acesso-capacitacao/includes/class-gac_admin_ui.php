<?php
/**
 * Helpers de UI/Admin (cards, paginação, padrões visuais).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GAC_Admin_UI {

    /**
     * Quantidade padrão de linhas por página em tabelas.
     */
    public static function get_table_per_page(): int {
        if ( defined( 'GAC_TABLE_PER_PAGE' ) ) {
            return max( 1, absint( GAC_TABLE_PER_PAGE ) );
        }
        return 10;
    }

    /**
     * Renderiza paginação (sempre renderiza; desabilita quando não aplicável).
     *
     * @param array $args {
     *   @type int   $current    Página atual (>=1).
     *   @type int   $total      Total de itens.
     *   @type int   $per_page   Itens por página.
     *   @type array $base_query Query base (page, tab, filtros etc.) SEM o paged.
     *   @type string $paged_key Nome do parâmetro de página (ex: gac_paged).
     * }
     * @return string HTML
     */
    public static function render_pagination( array $args ): string {
        $current  = isset( $args['current'] ) ? max( 1, absint( $args['current'] ) ) : 1;
        $total    = isset( $args['total'] ) ? max( 0, absint( $args['total'] ) ) : 0;
        $per_page = isset( $args['per_page'] ) ? max( 1, absint( $args['per_page'] ) ) : self::get_table_per_page();
        $paged_key = isset( $args['paged_key'] ) ? sanitize_key( (string) $args['paged_key'] ) : 'gac_paged';

        $total_pages = (int) ceil( $total / $per_page );
        if ( $total_pages < 1 ) {
            $total_pages = 1;
        }

        $base_query = isset( $args['base_query'] ) && is_array( $args['base_query'] ) ? $args['base_query'] : array();

        $prev_page = max( 1, $current - 1 );
        $next_page = min( $total_pages, $current + 1 );

        $prev_disabled = ( 1 === $current );
        $next_disabled = ( $current >= $total_pages );

        $prev_url = add_query_arg( array_merge( $base_query, array( $paged_key => $prev_page ) ), admin_url( 'admin.php' ) );
        $next_url = add_query_arg( array_merge( $base_query, array( $paged_key => $next_page ) ), admin_url( 'admin.php' ) );

        $html  = '<div class="gac-pagination" style="display:flex;gap:10px;align-items:center;margin-top:12px;">';
        $html .= '<span class="gac-muted" style="margin-right:8px;">' . esc_html( sprintf( __( 'Página %1$d de %2$d', 'gac' ), (int) $current, (int) $total_pages ) ) . '</span>';

        $html .= '<a class="button ' . ( $prev_disabled ? 'disabled' : '' ) . '" ' . ( $prev_disabled ? 'aria-disabled="true" tabindex="-1"' : 'href="' . esc_url( $prev_url ) . '"' ) . '>';
        $html .= '&laquo; ' . esc_html__( 'Anterior', 'gac' ) . '</a>';

        $html .= '<a class="button ' . ( $next_disabled ? 'disabled' : '' ) . '" ' . ( $next_disabled ? 'aria-disabled="true" tabindex="-1"' : 'href="' . esc_url( $next_url ) . '"' ) . '>';
        $html .= esc_html__( 'Próxima', 'gac' ) . ' &raquo;</a>';

        $html .= '</div>';

        return $html;
    }
}
