<?php
/**
 * Feedback Colaborativo (gestor x profissional).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FeedbackUI {

    /**
     * Construtor.
     */
    public function __construct() {
        add_shortcode( 'gac_feedbacks', array( $this, 'render_feedbacks' ) );
    }

    /**
     * Renderiza tela de feedback colaborativo.
     *
     * @return string
     */
    public function render_feedbacks() {
        if ( ! is_user_logged_in() ) {
            return '<div class="gac-wrap"><p>' . esc_html__( 'Faça login para ver seus feedbacks.', 'gac' ) . '</p></div>';
        }

        $current_user = wp_get_current_user();
        $user_id      = (int) $current_user->ID;
        $is_manager   = gac_is_manager();

        // Mensagens armazenadas em transient (pós-redirect).
        $stored   = get_transient( 'gac_fb_notice_' . $user_id );
        $messages = array();
        $errors   = array();

        if ( $stored && is_array( $stored ) ) {
            if ( ! empty( $stored['messages'] ) && is_array( $stored['messages'] ) ) {
                $messages = $stored['messages'];
            }
            if ( ! empty( $stored['errors'] ) && is_array( $stored['errors'] ) ) {
                $errors = $stored['errors'];
            }
            delete_transient( 'gac_fb_notice_' . $user_id );
        }

        // Se for POST, processa e redireciona (PRG).
        if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['gac_feedback_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $this->handle_post( $user_id );
        }

        global $wpdb;
        $feedbacks_table    = $wpdb->prefix . 'gac_feedbacks';
        $instructions_table = $wpdb->prefix . 'gac_instructions';

        // Feedbacks destinados ao profissional atual.
        $feedbacks = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT f.*, i.title AS instruction_title
                FROM {$feedbacks_table} AS f
                LEFT JOIN {$instructions_table} AS i
                    ON i.id = f.instruction_id
                WHERE f.user_id = %d
                ORDER BY f.created_at DESC
                LIMIT %d OFFSET %d
                ",
                $user_id,
                $per_page,
                $offset
            )
        );

        // Rótulos de tipos e severidades (podem ser personalizados no painel GAC).
        $type_labels     = Settings::get_feedback_types();
        $severity_labels = Settings::get_feedback_severities();

        ob_start();
        ?>
        <div class="gac-wrap gac-feedbacks">
            <?php if ( ! empty( $messages ) ) : ?>
                <div class="gac-message gac-success">
                    <?php foreach ( $messages as $msg ) : ?>
                        <p><?php echo esc_html( $msg ); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $errors ) ) : ?>
                <div class="gac-message gac-error">
                    <?php foreach ( $errors as $msg ) : ?>
                        <p><?php echo esc_html( $msg ); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ( $is_manager ) : ?>
                <?php $this->render_manager_form( $type_labels, $severity_labels ); ?>
                <hr />
            <?php endif; ?>

            
            <?php if ( empty( $feedbacks ) ) : ?>
                <div class="gac-card"><div class="gac-empty-state"><p><?php esc_html_e( 'Nenhum feedback foi registrado para você até o momento.', 'gac' ); ?></p></div></div>
            <?php else : ?>
                <table class="gac-table gac-feedbacks-table">
                    <?php if ( $month_filter ) : ?>
    <div class="gac-card" style="margin-top:0; margin-bottom:12px;">
        <strong><?php esc_html_e( 'Filtro ativo:', 'gac' ); ?></strong>
        <?php
        echo esc_html( $month_filter );
        if ( $source ) {
            echo ' — ' . esc_html( $source === 'contrib' ? __( 'Contribuição', 'gac' ) : __( 'Feedback', 'gac' ) );
        }
        ?>
        <a class="gac-btn" style="margin-left:10px;" href="<?php echo esc_url( remove_query_arg( array( 'gac_fb_month','gac_fb_source','gac_fb_page' ) ) ); ?>">
            <?php esc_html_e( 'Limpar', 'gac' ); ?>
        </a>
    </div>
<?php endif; ?>
<thead>
                        <tr>
                            <th><?php esc_html_e( 'Data', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Tipo', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Título', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Instrução vinculada', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Mensagem e anexos', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Status', 'gac' ); ?></th>
                            <th><?php esc_html_e( 'Ações', 'gac' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $feedbacks as $item ) : ?>
                            <tr>
                                <td>
                                    <?php
                                    echo esc_html(
                                        mysql2date(
                                            get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
                                            $item->created_at
                                        )
                                    );
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $type = isset( $item->type ) ? (string) $item->type : '';
                                    $type_aliases = array(
                                        'info' => 'informativo',
                                        'correction' => 'correcao',
                                        'praise' => 'elogio',
                                        'warning' => 'alerta',
                                    );
                                    if ( isset( $type_aliases[ $type ] ) && isset( $type_labels[ $type_aliases[ $type ] ] ) ) {
                                        $type = $type_aliases[ $type ];
                                    }

                                    if ( isset( $type_labels[ $type ] ) ) {
                                        echo esc_html( $type_labels[ $type ] );
                                    } else {
                                        echo esc_html( $type );
                                    }
                                    ?>
                                </td>
                                <td><?php echo esc_html( $item->title ); ?></td>
                                <td>
                                    <?php
                                    if ( $item->instruction_id && $item->instruction_title ) {
                                        $post_id = $wpdb->get_var(
                                            $wpdb->prepare(
                                                "SELECT post_id FROM {$instructions_table} WHERE id = %d",
                                                (int) $item->instruction_id
                                            )
                                        );
                                        if ( $post_id ) {
                                            $link = get_permalink( (int) $post_id );
                                            if ( $link ) {
                                                echo '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item->instruction_title ) . '</a>';
                                            } else {
                                                echo esc_html( $item->instruction_title );
                                            }
                                        } else {
                                            echo esc_html( $item->instruction_title );
                                        }
                                    } else {
                                        echo '&mdash;';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php echo nl2br( esc_html( $item->message ) ); ?>

                                    <?php
                                    // Extras do campo attachments (JSON).
                                    $extra = array();
                                    if ( ! empty( $item->attachments ) ) {
                                        $decoded = json_decode( $item->attachments, true );
                                        if ( is_array( $decoded ) ) {
                                            $extra = $decoded;
                                        }
                                    }

                                    if ( ! empty( $extra ) ) :
                                        ?>
                                        <div class="gac-feedback-target">
                                            <?php
                                            // Post relacionado.
                                            if ( ! empty( $extra['post_id'] ) ) {
                                                $extra_post_id = (int) $extra['post_id'];
                                                $extra_link    = get_permalink( $extra_post_id );
                                                echo '<span class="gac-clip-icon" aria-hidden="true">📎</span>';
                                                if ( $extra_link ) {
                                                    echo '<strong>' . esc_html__( 'Post relacionado:', 'gac' ) . '</strong> ';
                                                    echo '<a href="' . esc_url( $extra_link ) . '" target="_blank" rel="noopener noreferrer">#' . esc_html( $extra_post_id ) . '</a><br />';
                                                } else {
                                                    echo '<strong>' . esc_html__( 'Post relacionado (ID):', 'gac' ) . '</strong> #' . esc_html( $extra_post_id ) . '<br />';
                                                }
                                            }

                                            // Item dentro do post.
                                            if ( ! empty( $extra['post_item'] ) ) {
                                                echo '<span class="gac-clip-icon" aria-hidden="true">📎</span>';
                                                echo '<strong>' . esc_html__( 'Item dentro do post:', 'gac' ) . '</strong> ' . esc_html( $extra['post_item'] ) . '<br />';
                                            }

                                            // Links anexos.
                                            if ( ! empty( $extra['links'] ) ) {
                                                echo '<span class="gac-clip-icon" aria-hidden="true">📎</span>';
                                                echo '<strong>' . esc_html__( 'Links / anexos:', 'gac' ) . '</strong><br />';
                                                echo nl2br( esc_html( $extra['links'] ) ) . '<br />';
                                            }

                                            // Arquivos enviados (IDs de anexos).
                                            if ( ! empty( $extra['files'] ) && is_array( $extra['files'] ) ) {
                                                echo '<span class="gac-clip-icon" aria-hidden="true">📎</span>';
                                                echo '<strong>' . esc_html__( 'Arquivos:', 'gac' ) . '</strong><br />';
                                                foreach ( $extra['files'] as $fid ) {
                                                    $fid = (int) $fid;
                                                    if ( $fid <= 0 ) {
                                                        continue;
                                                    }
                                                    $url  = wp_get_attachment_url( $fid );
                                                    $name = get_the_title( $fid );
                                                    if ( ! $name ) {
                                                        $name = '#' . $fid;
                                                    }
                                                    if ( $url ) {
                                                        echo '<a href="' . esc_url( $url ) . '" download>' . esc_html( $name ) . '</a><br />';
                                                    }
                                                }
                                            }
                                            ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ( ! empty( $item->dispute_message ) ) : ?>
                                        <div class="gac-feedback-dispute">
                                            <strong><?php esc_html_e( 'Sua contestação:', 'gac' ); ?></strong><br />
                                            <?php echo nl2br( esc_html( $item->dispute_message ) ); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $item->manager_reply ) ) : ?>
                                        <div class="gac-feedback-manager-reply">
                                            <strong><?php esc_html_e( 'Resposta do gestor:', 'gac' ); ?></strong><br />
                                            <?php echo nl2br( esc_html( $item->manager_reply ) ); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $status_label = '';
                                    switch ( $item->status ) {
                                        case 'accepted':
                                            $status_label = __( 'Aceito', 'gac' );
                                            break;
                                        case 'disputed':
                                            $status_label = __( 'Em disputa', 'gac' );
                                            break;
                                        case 'closed':
                                            $status_label = __( 'Encerrado', 'gac' );
                                            break;
                                        default:
                                            $status_label = __( 'Pendente', 'gac' );
                                            break;
                                    }

                                    // Cor personalizada por status.
                                    $status_colors = Settings::get_status_colors();
                                    $status_key    = in_array( $item->status, array( 'accepted', 'disputed', 'closed' ), true ) ? $item->status : 'pending';
                                    $color         = isset( $status_colors[ $status_key ] ) ? $status_colors[ $status_key ] : '';
                                    $style_attr    = $color ? ' style=\"padding:2px 6px; border-radius:3px; background-color:' . esc_attr( $color ) . '; color:#fff;\"' : '';

                                    if ( $style_attr ) {
                                        echo '<span' . $style_attr . '>' . esc_html( $status_label ) . '</span>';
                                    } else {
                                        echo esc_html( $status_label );
                                    }
?>
                                </td>
                                <td>
                                    <?php if ( 'pending' === $item->status ) : ?>
                                        <form method="post" style="display:inline;">
                                            <?php wp_nonce_field( 'gac_feedback_action', 'gac_feedback_nonce' ); ?>
                                            <input type="hidden" name="gac_feedback_action" value="accept" />
                                            <input type="hidden" name="gac_feedback_id" value="<?php echo (int) $item->id; ?>" />
                                            <button type="submit" class="button button-small gac-btn">
                                                <?php esc_html_e( 'Aceitar', 'gac' ); ?>
                                            </button>
                                        </form>
                                        <button type="button" class="button button-small gac-btn gac-feedback-dispute-toggle" data-feedback-id="<?php echo (int) $item->id; ?>">
                                            <?php esc_html_e( 'Disputar', 'gac' ); ?>
                                        </button>
                                        <form method="post" class="gac-feedback-dispute-form" data-feedback-id="<?php echo (int) $item->id; ?>" style="display:none; margin-top:6px;">
                                            <?php wp_nonce_field( 'gac_feedback_action', 'gac_feedback_nonce' ); ?>
                                            <input type="hidden" name="gac_feedback_action" value="dispute" />
                                            <input type="hidden" name="gac_feedback_id" value="<?php echo (int) $item->id; ?>" />
                                            <textarea name="gac_dispute_message" rows="3" style="width:100%;"></textarea>
                                            <br />
                                            <button type="submit" class="button button-small gac-btn">
                                                <?php esc_html_e( 'Enviar disputa', 'gac' ); ?>
                                            </button>
                                        </form>
                                    <?php else : ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
<?php
$total_pages = ( $per_page > 0 ) ? (int) ceil( $total / $per_page ) : 1;
if ( $total_pages < 1 ) {
    $total_pages = 1;
}
?>
<div class="gac-pagination" style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;">
    <span class="gac-muted">
        <?php
        echo esc_html(
            sprintf(
                /* translators: 1: page 2: total pages */
                __( 'Página %1$d de %2$d', 'gac' ),
                (int) $page,
                (int) $total_pages
            )
        );
        ?>
    </span>
    <div class="gac-page-buttons" style="display:flex;gap:6px;flex-wrap:wrap;">
        <?php if ( $page > 1 ) : ?>
            <a class="gac-btn" href="<?php echo esc_url( add_query_arg( 'gac_fb_page', $page - 1 ) ); ?>"><?php esc_html_e( 'Anterior', 'gac' ); ?></a>
        <?php endif; ?>

        <?php if ( $page < $total_pages ) : ?>
            <a class="gac-btn" href="<?php echo esc_url( add_query_arg( 'gac_fb_page', $page + 1 ) ); ?>"><?php esc_html_e( 'Próximo', 'gac' ); ?></a>
        <?php endif; ?>
    </div>
</div>

            <?php endif; ?>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var buttons = document.querySelectorAll('.gac-feedback-dispute-toggle');
            buttons.forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    var id = btn.getAttribute('data-feedback-id');
                    var selector = '.gac-feedback-dispute-form[data-feedback-id="' + id + '"]';
                    var form = document.querySelector(selector);
                    if (form) {
                        form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
                    }
                });
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }

    /**
     * Processa POST (gestor e profissional) e redireciona (PRG).
     *
     * @param int $user_id ID do usuário atual.
     */
    protected function handle_post( $user_id ) {
        $messages = array();
        $errors   = array();

        if ( ! isset( $_POST['gac_feedback_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $errors[] = __( 'Requisição inválida (nonce ausente).', 'gac' );
            $this->store_and_redirect( $user_id, $messages, $errors );
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gac_feedback_nonce'] ) ), 'gac_feedback_action' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $errors[] = __( 'Requisição inválida (falha no nonce).', 'gac' );
            $this->store_and_redirect( $user_id, $messages, $errors );
        }

        $action = isset( $_POST['gac_feedback_action'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_feedback_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        switch ( $action ) {
            case 'create':
                $this->handle_create( $messages, $errors );
                break;
            case 'accept':
                $this->handle_accept( $messages, $errors );
                break;
            case 'dispute':
                $this->handle_dispute( $messages, $errors );
                break;
            default:
                $errors[] = __( 'Ação inválida.', 'gac' );
        }

        $this->store_and_redirect( $user_id, $messages, $errors );
    }

    /**
     * Armazena mensagens em transient e redireciona para a mesma página do shortcode.
     *
     * @param int   $user_id  ID do usuário.
     * @param array $messages Mensagens de sucesso.
     * @param array $errors   Mensagens de erro.
     */
    protected function store_and_redirect( $user_id, array $messages, array $errors ) {
        set_transient(
            'gac_fb_notice_' . (int) $user_id,
            array(
                'messages' => $messages,
                'errors'   => $errors,
            ),
            60
        );

        // 1ª tentativa: referer HTTP.
        $redirect_url = wp_get_referer();

        // 2ª tentativa: página atual (onde o shortcode está).
        if ( ! $redirect_url ) {
            $page_id = get_queried_object_id();
            if ( $page_id ) {
                $redirect_url = get_permalink( $page_id );
            }
        }

        // 3º fallback: home.
        if ( ! $redirect_url ) {
            $redirect_url = home_url( '/' );
        }

        wp_safe_redirect( $redirect_url );
        exit;
    }

    /**
     * Gestor cria um feedback para profissional.
     *
     * @param array $messages Mensagens de sucesso.
     * @param array $errors   Mensagens de erro.
     */
    protected function handle_create( array &$messages, array &$errors ) {
        if ( ! gac_is_manager() ) {
            $errors[] = __( 'Você não tem permissão para enviar feedbacks.', 'gac' );
            return;
        }

        // Campos básicos.
        $user_id        = isset( $_POST['gac_feedback_user_id'] ) ? (int) $_POST['gac_feedback_user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $instruction_id = isset( $_POST['gac_feedback_instruction_id'] ) ? (int) $_POST['gac_feedback_instruction_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $type           = isset( $_POST['gac_feedback_type'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_feedback_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $severity       = isset( $_POST['gac_feedback_severity'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_feedback_severity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $title          = isset( $_POST['gac_feedback_title'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_feedback_title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $message        = isset( $_POST['gac_feedback_message'] ) ? wp_kses_post( wp_unslash( $_POST['gac_feedback_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $links_raw      = isset( $_POST['gac_feedback_links'] ) ? wp_unslash( $_POST['gac_feedback_links'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        // Campos extras: ID de post e item dentro do post.
        $post_id_raw   = isset( $_POST['gac_feedback_post_id'] ) ? trim( wp_unslash( $_POST['gac_feedback_post_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $post_item_raw = isset( $_POST['gac_feedback_post_item'] ) ? wp_unslash( $_POST['gac_feedback_post_item'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        $post_id   = is_numeric( $post_id_raw ) ? (int) $post_id_raw : 0;
        $post_item = sanitize_text_field( $post_item_raw );
        $links     = trim( wp_kses_post( $links_raw ) );

        // Validações.
        if ( $user_id <= 0 ) {
            $errors[] = __( 'Selecione um profissional.', 'gac' );
            return;
        }

        if ( '' === $type ) {
            $errors[] = __( 'Selecione um tipo de feedback.', 'gac' );
            return;
        }

        if ( '' === $title ) {
            $errors[] = __( 'Informe um título para o feedback.', 'gac' );
            return;
        }

        if ( '' === trim( wp_strip_all_tags( $message ) ) ) {
            $errors[] = __( 'Informe uma mensagem.', 'gac' );
            return;
        }

        $extra_meta = array();
        if ( $post_id > 0 ) {
            $extra_meta['post_id'] = $post_id;
        }
        if ( '' !== $post_item ) {
            $extra_meta['post_item'] = $post_item;
        }
        if ( '' !== $links ) {
            $extra_meta['links'] = $links;
        }

                // Upload de arquivos (limites configuráveis).
        $file_ids = array();
        if ( isset( $_FILES['gac_feedback_files'] ) && ! empty( $_FILES['gac_feedback_files']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';

            $limits         = Settings::get_attachments_limits();
            $max_total_size = (int) $limits['max_total_mb'] * 1024 * 1024;
            $max_files      = (int) $limits['max_files'];
            $total_size     = 0;
            $processed      = 0;

            $files = $_FILES['gac_feedback_files']; // phpcs:ignore WordPress.Security.NonceVerification.Missing

            $names = $files['name'];
            if ( ! is_array( $names ) ) {
                $names = array( $names );
            }

            $count = count( $names );

            for ( $i = 0; $i < $count; $i++ ) {
                $name = $files['name'][ $i ];
                if ( empty( $name ) ) {
                    continue;
                }

                if ( $processed >= $max_files ) {
                    $errors[] = sprintf(
                        /* translators: %d: max files */
                        __( 'Somente os primeiros %d arquivos foram considerados. Arquivos adicionais foram ignorados.', 'gac' ),
                        (int) $max_files
                    );
                    break;
                }

                $size = isset( $files['size'][ $i ] ) ? (int) $files['size'][ $i ] : 0;
                if ( $size <= 0 ) {
                    continue;
                }

                if ( $total_size + $size > $max_total_size ) {
                    $errors[] = sprintf(
                        /* translators: %d: max total MB */
                        __( 'Os anexos ultrapassam o limite total de %dMB. Arquivos adicionais foram ignorados.', 'gac' ),
                        (int) $limits['max_total_mb']
                    );
                    break;
                }

                $error_code = isset( $files['error'][ $i ] ) ? (int) $files['error'][ $i ] : 0;
                if ( UPLOAD_ERR_OK !== $error_code ) {
                    continue;
                }

                $file_array = array(
                    'name'     => sanitize_file_name( $name ),
                    'type'     => isset( $files['type'][ $i ] ) ? $files['type'][ $i ] : '',
                    'tmp_name' => isset( $files['tmp_name'][ $i ] ) ? $files['tmp_name'][ $i ] : '',
                    'error'    => $error_code,
                    'size'     => $size,
                );

                $overrides = array(
                    'test_form' => false,
                );

                $handle = wp_handle_upload( $file_array, $overrides );
                if ( isset( $handle['error'] ) ) {
                    continue;
                }

                $file_path = $handle['file'];
                $file_url  = $handle['url'];

                $filetype = wp_check_filetype( $file_path, null );

                $filename   = basename( $file_path );
                $base_title = pathinfo( $filename, PATHINFO_FILENAME );

                $attachment = array(
                    'guid'           => $file_url,
                    'post_mime_type' => $filetype['type'],
                    'post_title'     => $base_title,
                    'post_content'   => '',
                    'post_status'    => 'inherit',
                );

                $attach_id = wp_insert_attachment( $attachment, $file_path );
                if ( ! is_wp_error( $attach_id ) ) {
                    $attach_data = wp_generate_attachment_metadata( $attach_id, $file_path );
                    wp_update_attachment_metadata( $attach_id, $attach_data );
                    $file_ids[]  = (int) $attach_id;
                    $total_size += $size;
                    $processed++;
                }
            }
        }

        if ( ! empty( $file_ids ) ) {
            $extra_meta['files'] = $file_ids;
        }


        global $wpdb;
        $table = $wpdb->prefix . 'gac_feedbacks';

        $current_user = wp_get_current_user();
        $manager_id   = (int) $current_user->ID;
        $now          = current_time( 'mysql' );

        $data = array(
            'user_id'        => $user_id,
            'manager_id'     => $manager_id,
            'instruction_id' => $instruction_id > 0 ? $instruction_id : null,
            'type'           => $type,
            'title'          => $title,
            'severity'       => $severity ? $severity : null,
            'message'        => $message,
            'status'         => 'pending',
            'dispute_message'=> null,
            'attachments'    => ! empty( $extra_meta ) ? wp_json_encode( $extra_meta ) : null,
            'created_at'     => $now,
            'updated_at'     => $now,
            'resolved_at'    => null,
        );

        $formats = array(
            '%d',
            '%d',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
        );

        try {
            $wpdb->insert( $table, $data, $formats );

            $feedback_id = (int) $wpdb->insert_id;
            if ( $feedback_id > 0 ) {
                /**
                 * Disparado quando um novo feedback é criado pelo gestor.
                 *
                 * @param int   $feedback_id ID do feedback.
                 * @param array $data        Dados do feedback inserido.
                 */
                do_action( 'gac_feedback_created', $feedback_id, $data );
            }

            $messages[] = __( 'Feedback enviado para o profissional.', 'gac' );
        } catch ( \Exception $e ) {
            $errors[] = __( 'Erro ao salvar o feedback.', 'gac' );
            if ( class_exists( '\\GAC\\Logger' ) ) {
                Logger::log(
                    'feedback_create',
                    'Erro ao criar feedback.',
                    array(
                        'user_id' => $user_id,
                        'error'   => $e->getMessage(),
                    )
                );
            }
        }
    }

    /**
     * Profissionalnico aceita o feedback.
     *
     * @param array $messages Mensagens de sucesso.
     * @param array $errors   Mensagens de erro.
     */
    protected function handle_accept( array &$messages, array &$errors ) {
        if ( ! is_user_logged_in() ) {
            $errors[] = __( 'É necessário estar logado para atualizar feedbacks.', 'gac' );
            return;
        }

        $feedback_id = isset( $_POST['gac_feedback_id'] ) ? (int) $_POST['gac_feedback_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( $feedback_id <= 0 ) {
            $errors[] = __( 'Feedback inválido.', 'gac' );
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'gac_feedbacks';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $feedback_id
            )
        );

        if ( ! $row ) {
            $errors[] = __( 'Feedback não encontrado.', 'gac' );
            return;
        }

        $current_user_id = get_current_user_id();
        if ( (int) $row->user_id !== (int) $current_user_id && ! gac_is_manager() ) {
            $errors[] = __( 'Você não tem permissão para alterar este feedback.', 'gac' );
            return;
        }

        $now = current_time( 'mysql' );

        $updated = $wpdb->update(
            $table,
            array(
                'status'      => 'accepted',
                'updated_at'  => $now,
                'resolved_at' => $now,
            ),
            array(
                'id' => $feedback_id,
            ),
            array(
                '%s',
                '%s',
                '%s',
            ),
            array(
                '%d',
            )
        );

        if ( false === $updated ) {
            $errors[] = __( 'Erro ao atualizar o feedback.', 'gac' );
            return;
        }

        $messages[] = __( 'Feedback marcado como aceito.', 'gac' );
    }

    /**
     * Profissionalnico disputa o feedback.
     *
     * @param array $messages Mensagens de sucesso.
     * @param array $errors   Mensagens de erro.
     */
    protected function handle_dispute( array &$messages, array &$errors ) {
        if ( ! is_user_logged_in() ) {
            $errors[] = __( 'É necessário estar logado para atualizar feedbacks.', 'gac' );
            return;
        }

        $feedback_id = isset( $_POST['gac_feedback_id'] ) ? (int) $_POST['gac_feedback_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $dispute     = isset( $_POST['gac_dispute_message'] ) ? wp_kses_post( wp_unslash( $_POST['gac_dispute_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( $feedback_id <= 0 ) {
            $errors[] = __( 'Feedback inválido.', 'gac' );
            return;
        }

        if ( '' === trim( wp_strip_all_tags( $dispute ) ) ) {
            $errors[] = __( 'Descreva sua contestação.', 'gac' );
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'gac_feedbacks';

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $feedback_id
            )
        );

        if ( ! $row ) {
            $errors[] = __( 'Feedback não encontrado.', 'gac' );
            return;
        }

        $current_user_id = get_current_user_id();
        if ( (int) $row->user_id !== (int) $current_user_id && ! gac_is_manager() ) {
            $errors[] = __( 'Você não tem permissão para alterar este feedback.', 'gac' );
            return;
        }

        $now = current_time( 'mysql' );

        $updated = $wpdb->update(
            $table,
            array(
                                'dispute_message' => $dispute,
                'updated_at'      => $now,
            ),
            array(
                'id' => $feedback_id,
            ),
            array(
                '%s',
                '%s',
                '%s',
            ),
            array(
                '%d',
            )
        );

        if ( false === $updated ) {
            $errors[] = __( 'Erro ao atualizar o feedback.', 'gac' );
            return;
        }

        $messages[] = __( 'Contestação registrada para este feedback.', 'gac' );
    

        if ( class_exists( '\GAC\Feedbacks' ) ) {
            \GAC\Feedbacks::invalidate_status_counts_cache();
        }
        if ( function_exists( 'gac_log' ) ) {
            gac_log( sprintf( 'feedback=%d user=%d action=dispute_created', (int) $feedback_id, (int) get_current_user_id() ) );
        }
}

    /**
     * Formulário de envio de feedback (gestor).
     *
     * @param array $type_labels     Map de tipos.
     * @param array $severity_labels Map de severidades.
     */
    protected function render_manager_form( array $type_labels, array $severity_labels ) {
        global $wpdb;

        // Profissionalnicos (usuários com nível configurado).
        $user_query = new \WP_User_Query(
            array(
                'meta_query' => array(
                    array(
                        'key'     => '_gac_level',
                        'compare' => 'EXISTS',
                    ),
                ),
                'fields' => array( 'ID', 'display_name', 'user_email' ),
                'number' => 5000,
            )
        );

        $users = $user_query->get_results();

        // Instruções ativas para vinculação opcional.
        $instructions_table = $wpdb->prefix . 'gac_instructions';
        $instructions       = $wpdb->get_results(
            "SELECT id, title, level_required FROM {$instructions_table} WHERE status = 'active' ORDER BY title ASC LIMIT 500"
        );
        ?>
        <form method="post" class="gac-feedback-manager-form" enctype="multipart/form-data">
            <?php wp_nonce_field( 'gac_feedback_action', 'gac_feedback_nonce' ); ?>
            <input type="hidden" name="gac_feedback_action" value="create" />

            <p>
                <label for="gac_feedback_user_id"><strong><?php esc_html_e( 'Profissionalnico', 'gac' ); ?></strong></label><br />
                <select name="gac_feedback_user_id" id="gac_feedback_user_id">
                    <option value=""><?php esc_html_e( 'Selecione um profissional', 'gac' ); ?></option>
                    <?php if ( ! empty( $users ) ) : ?>
                        <?php foreach ( $users as $user ) : ?>
                            <?php $user_level = get_user_meta( $user->ID, '_gac_level', true ); ?>
                            <option value="<?php echo (int) $user->ID; ?>" data-gac-level="<?php echo esc_attr( strtoupper( (string) $user_level ) ); ?>">
                                <?php
                                echo esc_html( $user->display_name );
                                if ( ! empty( $user->user_email ) ) {
                                    echo ' (' . esc_html( $user->user_email ) . ')';
                                }
                                ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </p>

            <p>
                <label for="gac_feedback_instruction_id"><strong><?php esc_html_e( 'Instrução vinculada (opcional)', 'gac' ); ?></strong></label><br />
                <select name="gac_feedback_instruction_id" id="gac_feedback_instruction_id">
                    <option value="0"><?php esc_html_e( 'Nenhuma instrução específica', 'gac' ); ?></option>
                    <?php if ( ! empty( $instructions ) ) : ?>
                        <?php foreach ( $instructions as $instruction ) : ?>
                            <?php
                            $instr_level = '';
                            if ( isset( $instruction->level_required ) && $instruction->level_required ) {
                                $instr_level = strtoupper( (string) $instruction->level_required );
                            }
                            ?>
                            <option value="<?php echo (int) $instruction->id; ?>" data-gac-level="<?php echo esc_attr( $instr_level ); ?>">
                                <?php echo esc_html( $instruction->title ); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </p>

            <p>
                <label for="gac_feedback_post_id"><strong><?php esc_html_e( 'ID do post (opcional)', 'gac' ); ?></strong></label><br />
                <input type="text" name="gac_feedback_post_id" id="gac_feedback_post_id" class="small-text" />
                <span class="description"><?php esc_html_e( 'Use para apontar um post específico que não esteja cadastrado como instrução.', 'gac' ); ?></span>
            </p>

            <p>
                <label for="gac_feedback_post_item"><strong><?php esc_html_e( 'Item dentro do post (opcional)', 'gac' ); ?></strong></label><br />
                <input type="text" name="gac_feedback_post_item" id="gac_feedback_post_item" class="regular-text" />
                <span class="description"><?php esc_html_e( 'Exemplo: 5.3 Erro “Windows Vista ou Superior Detectado”.', 'gac' ); ?></span>
            </p>

            <p>
                <label for="gac_feedback_type"><strong><?php esc_html_e( 'Tipo de feedback', 'gac' ); ?></strong></label><br />
                <select name="gac_feedback_type" id="gac_feedback_type">
                    <option value=""><?php esc_html_e( 'Selecione', 'gac' ); ?></option>
                    <?php foreach ( $type_labels as $slug => $label ) : ?>
                        <option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <label for="gac_feedback_severity"><strong><?php esc_html_e( 'Severidade (opcional)', 'gac' ); ?></strong></label><br />
                <select name="gac_feedback_severity" id="gac_feedback_severity">
                    <option value=""><?php esc_html_e( 'Nenhuma', 'gac' ); ?></option>
                    <?php foreach ( $severity_labels as $slug => $label ) : ?>
                        <option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <label for="gac_feedback_title"><strong><?php esc_html_e( 'Título do feedback', 'gac' ); ?></strong></label><br />
                <input type="text" name="gac_feedback_title" id="gac_feedback_title" class="regular-text" />
            </p>

            <p>
                <label for="gac_feedback_message"><strong><?php esc_html_e( 'Mensagem', 'gac' ); ?></strong></label><br />
                <textarea name="gac_feedback_message" id="gac_feedback_message" rows="5" style="width:100%;"></textarea>
            </p>

            <p>
                <label for="gac_feedback_links"><strong><span class="gac-clip-icon" aria-hidden="true">📎</span><?php esc_html_e( 'Anexos (links ou observações, opcional)', 'gac' ); ?></strong></label><br />
                <textarea name="gac_feedback_links" id="gac_feedback_links" rows="2" class="gac-feedback-attachments" placeholder="<?php esc_attr_e( 'Cole aqui links de vídeo, áudio, documentos, etc. (máx. ~3MB somando arquivos enviados).', 'gac' ); ?>"></textarea>
            </p>

            <p>
                <label for="gac_feedback_files"><strong><span class="gac-clip-icon" aria-hidden="true">📎</span><?php esc_html_e( 'Arquivos (opcional, até 3MB no total)', 'gac' ); ?></strong></label><br />
                <input type="file" name="gac_feedback_files[]" id="gac_feedback_files" multiple="multiple" />
            </p>

            <p class="gac-submit-row">
                <button type="submit" class="button button-primary gac-btn-primary">
                    <?php esc_html_e( 'Enviar feedback', 'gac' ); ?>
                </button>
            </p>
        
        <script>
        (function() {
            function filterInstructions() {
                var userSelect = document.getElementById('gac_feedback_user_id');
                var instrSelect = document.getElementById('gac_feedback_instruction_id');
                if (!userSelect || !instrSelect) {
                    return;
                }
                var userOption = userSelect.options[userSelect.selectedIndex];
                var userLevel = '';
                if (userOption && userOption.getAttribute('data-gac-level')) {
                    userLevel = userOption.getAttribute('data-gac-level');
                }
                for (var i = 0; i < instrSelect.options.length; i++) {
                    var opt = instrSelect.options[i];
                    var instrLevel = opt.getAttribute('data-gac-level') || '';
                    if (opt.value === '0') {
                        opt.style.display = '';
                        continue;
                    }
                    if (!userLevel) {
                        if (!instrLevel || instrLevel === 'TODOS') {
                            opt.style.display = '';
                        } else {
                            opt.style.display = 'none';
                        }
                    } else {
                        if (instrLevel === userLevel || instrLevel === 'TODOS') {
                            opt.style.display = '';
                        } else {
                            opt.style.display = 'none';
                        }
                    }
                }
                if (instrSelect.selectedIndex >= 0) {
                    var current = instrSelect.options[instrSelect.selectedIndex];
                    if (current && current.style.display === 'none') {
                        instrSelect.value = '0';
                    }
                }
            }
            document.addEventListener('DOMContentLoaded', function() {
                var userSelect = document.getElementById('gac_feedback_user_id');
                if (!userSelect) {
                    return;
                }
                userSelect.addEventListener('change', filterInstructions);
                filterInstructions();
            });
        })();
        </script>

        </form>
        <?php
    }
}
