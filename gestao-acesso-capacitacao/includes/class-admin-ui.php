<?php
namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin UI helper.
 *
 * Centraliza paginação e construção de URLs mantendo a aba atual.
 */
class Admin_UI {

    public static function get_table_per_page(): int {
        return defined( 'GAC_TABLE_PER_PAGE' ) ? max( 1, (int) GAC_TABLE_PER_PAGE ) : 10;
    }

    public static function get_current_page( string $param = 'paged' ): int {
        return isset( $_GET[ $param ] ) ? max( 1, absint( $_GET[ $param ] ) ) : 1;
    }

    /**
     * Build a URL preserving current query args and overriding with $args.
     */
    public static function build_url( array $args = array() ): string {
        $current = array();

        foreach ( (array) $_GET as $k => $v ) {
            $key = sanitize_key( (string) $k );
            if ( '' === $key ) {
                continue;
            }
            if ( is_array( $v ) ) {
                $v = reset( $v );
            }
            $current[ $key ] = sanitize_text_field( wp_unslash( (string) $v ) );
        }

        // Preserve explicit routing params.
        if ( isset( $_GET['page'] ) ) {
            $current['page'] = sanitize_key( (string) $_GET['page'] );
        }
        if ( isset( $_GET['tab'] ) ) {
            $current['tab'] = sanitize_text_field( wp_unslash( (string) $_GET['tab'] ) );
        }
        if ( isset( $_GET['gac_tab'] ) ) {
            $current['gac_tab'] = sanitize_text_field( wp_unslash( (string) $_GET['gac_tab'] ) );
        }

        $params = array_merge( $current, $args );

        return add_query_arg( $params, admin_url( 'admin.php' ) );
    }

    public static function render_pagination_html( int $total_items, string $page_param = 'paged' ): string {
        $per_page    = self::get_table_per_page();
        $current     = self::get_current_page( $page_param );
        $total_pages = max( 1, (int) ceil( $total_items / $per_page ) );

        $prev_disabled = ( $current <= 1 );
        $next_disabled = ( $current >= $total_pages );

        $html  = '<div class="gac-pagination" style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">';
        $html .= '<span class="gac-muted">' . esc_html__( 'Página', 'gac' ) . ' ' . esc_html( (string) $current ) . ' ' . esc_html__( 'de', 'gac' ) . ' ' . esc_html( (string) $total_pages ) . '</span>';

        if ( $prev_disabled ) {
            $html .= ' <span class="button disabled" aria-disabled="true">' . esc_html__( 'Anterior', 'gac' ) . '</span>';
        } else {
            $html .= ' <a class="button" href="' . esc_url( self::build_url( array( $page_param => $current - 1 ) ) ) . '">' . esc_html__( 'Anterior', 'gac' ) . '</a>';
        }

        if ( $next_disabled ) {
            $html .= ' <span class="button disabled" aria-disabled="true">' . esc_html__( 'Próxima', 'gac' ) . '</span>';
        } else {
            $html .= ' <a class="button" href="' . esc_url( self::build_url( array( $page_param => $current + 1 ) ) ) . '">' . esc_html__( 'Próxima', 'gac' ) . '</a>';
        }

        $html .= '</div>';

        return $html;
    }
}

/**
 * Compatibilidade: algumas views antigas chamam GAC_Admin_UI::render_pagination()
 * e esperam uma string.
 */
class GAC_Admin_UI {

    public static function get_table_per_page(): int {
        return Admin_UI::get_table_per_page();
    }

    public static function render_pagination( array $args = array() ): string {
        $total     = isset( $args['total'] ) ? max( 0, (int) $args['total'] ) : 0;
        $paged_key = isset( $args['paged_key'] ) ? sanitize_key( (string) $args['paged_key'] ) : 'paged';

        return Admin_UI::render_pagination_html( $total, $paged_key );
    }
}
