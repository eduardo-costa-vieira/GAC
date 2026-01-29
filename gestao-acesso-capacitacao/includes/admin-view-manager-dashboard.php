<?php
/**
 * Shim de compatibilidade: mantém a chamada antiga, mas delega para as views novas.
 *
 * @package GAC
 * @since 12.6.1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require GAC_PATH . 'admin/views/admin-dashboard/page.php';
