<?php
/**
 * Trilhas e Instruções (meta box + sincronização com tabela + atribuição).
 *
 * @package GAC
 */

namespace GAC;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Instructions {

    /**
     * Nome da tabela de instruções (sem prefixo).
     *
     * @var string
     */
    protected $table_name = 'gac_instructions';

    /**
     * Construtor.
     */
    public function __construct() {
        add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
        add_action( 'save_post', array( $this, 'save_post_meta' ), 10, 2 );
    }

    /**
     * Registra meta box em todos os post types públicos.
     */
    public function register_meta_box() {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        $post_types = get_post_types(
            array(
                'public' => true,
            ),
            'names'
        );

        foreach ( $post_types as $post_type ) {
            add_meta_box(
                'gac_instructions',
                __( 'Capacitação (GAC)', 'gac' ),
                array( $this, 'render_meta_box' ),
                $post_type,
                'side',
                'default'
            );
        }
    }

    /**
     * Renderiza meta box.
     *
     * @param \WP_Post $post Post atual.
     */
    public function render_meta_box( $post ) {
        if ( ! $post instanceof \WP_Post ) {
            return;
        }

        wp_nonce_field( 'gac_instructions_meta', 'gac_instructions_nonce' );

        $is_instruction = (int) get_post_meta( $post->ID, '_gac_is_instruction', true );
        $level_required = get_post_meta( $post->ID, '_gac_level_required', true );
        $is_mandatory   = (int) get_post_meta( $post->ID, '_gac_is_mandatory', true );

        // Níveis configurados no painel.
        $levels = Settings::get_levels();

        // Se não houver configuração, usa um fallback mínimo.
        if ( ! is_array( $levels ) || empty( $levels ) ) {
            $levels = array( 'N1', 'N2' );
        }

        // Garante que o nível especial "TODOS" sempre apareça na lista.
        // Esse nível é usado para enviar a instrução para todos os profissionais.
        if ( ! in_array( 'TODOS', $levels, true ) ) {
            $levels[] = 'TODOS';
        }
        ?>
        <p>
            <label>
                <input type="checkbox" name="gac_is_instruction" value="1" <?php checked( $is_instruction, 1 ); ?> />
                <?php esc_html_e( 'Usar este conteúdo como instrução de capacitação', 'gac' ); ?>
            </label>
        </p>

        <p>
            <label for="gac_level_required"><strong><?php esc_html_e( 'Nível alvo', 'gac' ); ?></strong></label><br />
            <select name="gac_level_required" id="gac_level_required">
                <option value=""><?php esc_html_e( 'Nenhum', 'gac' ); ?></option>
                <?php foreach ( $levels as $lvl ) : ?>
                    <option value="<?php echo esc_attr( $lvl ); ?>" <?php selected( $level_required, $lvl ); ?>><?php echo esc_html( $lvl ); ?></option>
                <?php endforeach; ?>
            </select>
        </p>

        <p>
            <label>
                <input type="checkbox" name="gac_is_mandatory" value="1" <?php checked( $is_mandatory, 1 ); ?> />
                <?php esc_html_e( 'Instrução obrigatória nesta trilha', 'gac' ); ?>
            </label>
        </p>
        <?php
    }

    /**
     * Salva meta e sincroniza com a tabela de instruções.
     *
     * @param int       $post_id Post ID.
     * @param \WP_Post $post    Post.
     */
    public function save_post_meta( $post_id, $post ) {
        if ( ! isset( $_POST['gac_instructions_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! $post instanceof \WP_Post ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gac_instructions_nonce'] ) ), 'gac_instructions_meta' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        $is_instruction = isset( $_POST['gac_is_instruction'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $is_mandatory   = isset( $_POST['gac_is_mandatory'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $level_required = isset( $_POST['gac_level_required'] ) ? sanitize_text_field( wp_unslash( $_POST['gac_level_required'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        update_post_meta( $post_id, '_gac_is_instruction', $is_instruction );
        update_post_meta( $post_id, '_gac_level_required', $level_required );
        update_post_meta( $post_id, '_gac_is_mandatory', $is_mandatory );

        $this->sync_instruction( $post_id, $post, $is_instruction, $level_required, $is_mandatory );
    }

    /**
     * Sincroniza instrução com a tabela dedicada.
     *
     * @param int       $post_id        ID do post.
     * @param \WP_Post $post           Objeto post.
     * @param int       $is_instruction 1 se é instrução.
     * @param string    $level_required Nível alvo.
     * @param int       $is_mandatory   Obrigatoriedade.
     */
    protected function sync_instruction( $post_id, $post, $is_instruction, $level_required, $is_mandatory ) {
        global $wpdb;

        $table = $wpdb->prefix . $this->table_name;

        $title = get_the_title( $post_id );
        if ( ! $title ) {
            $title = '';
        }

        $now = current_time( 'mysql' );

        try {
            $exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE post_id = %d",
                    $post_id
                )
            );

            if ( 1 !== (int) $is_instruction ) {
                if ( $exists ) {
                    $wpdb->update(
                        $table,
                        array(
                            'status'     => 'inactive',
                            'updated_at' => $now,
                        ),
                        array(
                            'id' => $exists,
                        ),
                        array(
                            '%s',
                            '%s',
                        ),
                        array(
                            '%d',
                        )
                    );
                }
                return;
            }

            $data = array(
                'post_id'        => $post_id,
                'title'          => $title,
                'last_version'   => GAC_VERSION,
                'media_type'     => 'article',
                'level_required' => $level_required ? $level_required : null,
                'is_mandatory'   => (int) $is_mandatory,
                'status'         => 'active',
                'created_at'     => $now,
                'updated_at'     => $now,
            );

            $formats = array(
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
                '%s',
            );

            $instruction_id = 0;

            if ( $exists ) {
                unset( $data['created_at'] );
                array_pop( $formats );

                $wpdb->update(
                    $table,
                    $data,
                    array( 'id' => $exists ),
                    $formats,
                    array( '%d' )
                );
                $instruction_id = (int) $exists;
            } else {
                $wpdb->insert(
                    $table,
                    $data,
                    $formats
                );
                $instruction_id = (int) $wpdb->insert_id;
            }

            if ( $instruction_id > 0 && class_exists( '\\GAC\\Progress' ) ) {
                Progress::assign_for_instruction( $instruction_id, $level_required );
            }
        } catch ( \Exception $e ) {
            if ( class_exists( '\\GAC\\Logger' ) ) {
                Logger::log(
                    'instructions_sync',
                    'Erro ao sincronizar instrução.',
                    array(
                        'post_id' => $post_id,
                        'error'   => $e->getMessage(),
                    )
                );
            }
        }
    }
}
