<?php
/**
 * Aba: Revisão de Instruções (Gestor/Admin)
 *
 * @package GAC
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! current_user_can( 'gac_manage' ) && ! current_user_can( 'manage_options' ) ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'Acesso negado.', 'gac' ) . '</p></div>';
    return;
}

$nonce = wp_create_nonce( \GAC\Instruction_Review::NONCE_ACTION_MGR );

$q = new \WP_Query([
    'post_type'      => 'post',
    'post_status'    => 'pending',
    'posts_per_page' => 30,
    'meta_key'       => '_gac_is_instruction',
    'meta_value'     => '1',
]);

echo '<div class="gac-card" style="margin-top:0;">';
echo '<h3 style="margin-top:0;">' . esc_html__( 'Revisão de Instruções', 'gac' ) . '</h3>';
echo '<p class="gac-muted">' . esc_html__( 'Aprovar ou solicitar ajustes nas instruções enviadas pelos profissionais.', 'gac' ) . '</p>';

if ( isset( $_GET['approved'] ) ) {
    echo '<div class="notice notice-success"><p>' . esc_html__( 'Instrução aprovada.', 'gac' ) . '</p></div>';
} elseif ( isset( $_GET['rejected'] ) ) {
    echo '<div class="notice notice-success"><p>' . esc_html__( 'Instrução devolvida para ajustes.', 'gac' ) . '</p></div>';
}

if ( ! $q->have_posts() ) {
    echo '<p class="gac-muted">' . esc_html__( 'Nenhuma instrução pendente.', 'gac' ) . '</p>';
    echo '</div>';
    return;
}

echo '<table class="widefat fixed striped" style="margin-top:8px;">';
echo '<thead><tr>';
echo '<th>' . esc_html__( 'Título', 'gac' ) . '</th>';
echo '<th>' . esc_html__( 'Enviado por', 'gac' ) . '</th>';
echo '<th>' . esc_html__( 'Data', 'gac' ) . '</th>';
echo '<th>' . esc_html__( 'Ações', 'gac' ) . '</th>';
echo '</tr></thead><tbody>';

while ( $q->have_posts() ) {
    $q->the_post();
    $draft_id = get_the_ID();
    $submitted_by = (int) get_post_meta( $draft_id, '_gac_submitted_by', true );
    $submitted_at = (string) get_post_meta( $draft_id, '_gac_submitted_at', true );
    $who = $submitted_by ? get_user_by( 'id', $submitted_by ) : null;

    echo '<tr>';
    echo '<td><strong>' . esc_html( get_the_title() ) . '</strong></td>';
    echo '<td>' . esc_html( $who ? $who->display_name : '—' ) . '</td>';
    echo '<td>' . esc_html( $submitted_at ? $submitted_at : '—' ) . '</td>';
    echo '<td>';

    // Approve form
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:6px;">';
    echo '<input type="hidden" name="action" value="gac_instruction_approve" />';
    echo '<input type="hidden" name="_gac_nonce" value="' . esc_attr( $nonce ) . '" />';
    echo '<input type="hidden" name="draft_id" value="' . esc_attr( (string) $draft_id ) . '" />';
    echo '<button type="submit" class="button button-primary">' . esc_html__( 'Aprovar', 'gac' ) . '</button>';
    echo '</form>';

    // Reject form (optional feedback)
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;">';
    echo '<input type="hidden" name="action" value="gac_instruction_reject" />';
    echo '<input type="hidden" name="_gac_nonce" value="' . esc_attr( $nonce ) . '" />';
    echo '<input type="hidden" name="draft_id" value="' . esc_attr( (string) $draft_id ) . '" />';
    echo '<input type="text" name="gac_feedback" placeholder="' . esc_attr__( 'Feedback (opcional)', 'gac' ) . '" style="width:220px;max-width:40vw;" /> ';
    echo '<button type="submit" class="button">' . esc_html__( 'Solicitar ajustes', 'gac' ) . '</button>';
    echo '</form>';

    echo '</td>';
    echo '</tr>';
}
wp_reset_postdata();

echo '</tbody></table>';
echo '</div>';
