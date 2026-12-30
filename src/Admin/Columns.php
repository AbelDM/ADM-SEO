<?php
/**
 * Columna de puntuación SEO (0-100) y estado Robots en el listado de entradas y páginas.
 *
 * @package AdmSeo\Admin
 */

declare(strict_types=1);

namespace AdmSeo\Admin;

use AdmSeo\Core\Settings;

if (!defined('ABSPATH')) {
	exit;
}

final class Columns {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra las columnas en todos los tipos de contenido públicos.
	 */
	public function register(): void {
		add_action('admin_init', [$this, 'attach_columns']);
		add_action('admin_head-edit.php', [$this, 'render_column_styles']);
	}

	/**
	 * Engancha las columnas a cada CPT público.
	 */
	public function attach_columns(): void {
		$post_types = get_post_types(['public' => true], 'names');
		unset($post_types['attachment']);

		foreach ($post_types as $post_type) {
			add_filter("manage_{$post_type}_posts_columns", [$this, 'add_column']);
			add_action("manage_{$post_type}_posts_custom_column", [$this, 'render_column'], 10, 2);
		}
	}

	/**
	 * Inserta la columna SEO en el listado.
	 *
	 * @param array<string, string> $columns Columnas actuales.
	 * @return array<string, string>
	 */
	public function add_column(array $columns): array {
		$columns['admseo_score'] = $this->settings->get_brand_label();
		return $columns;
	}

	/**
	 * Renderiza el badge numérico 0-100 o el indicador noindex.
	 *
	 * @param string $column  Clave de columna.
	 * @param int    $post_id ID del post.
	 */
	public function render_column(string $column, int $post_id): void {
		if ($column !== 'admseo_score') {
			return;
		}

		if ((bool) get_post_meta($post_id, '_admseo_noindex', true)) {
			echo '<span class="admseo-col-badge is-noindex">noindex</span>';
			return;
		}

		$saved = get_post_meta($post_id, '_admseo_score', true);
		$score = ($saved !== '') ? (int) $saved : PostMetabox::calculate_base_score($post_id);
		$state = PostMetabox::get_score_class($score);

		printf(
			'<span class="admseo-col-badge is-%1$s" title="Puntuación SEO">%2$d / 100</span>',
			esc_attr($state),
			(int) $score
		);
	}

	/**
	 * Estilos ligeros encolados únicamente en edit.php para los badges de columna.
	 */
	public function render_column_styles(): void {
		?>
		<style>
			.column-admseo_score { width: 108px; }
			.admseo-col-badge {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				padding: 3px 9px;
				border-radius: 999px;
				font-size: 11px;
				font-weight: 600;
				line-height: 1.4;
			}
			.admseo-col-badge.is-good { background: #dcfce7; color: #166534; }
			.admseo-col-badge.is-warn { background: #fef3c7; color: #92400e; }
			.admseo-col-badge.is-bad { background: #fee2e2; color: #991b1b; }
			.admseo-col-badge.is-noindex { background: #e2e8f0; color: #334155; }
		</style>
		<?php
	}
}
