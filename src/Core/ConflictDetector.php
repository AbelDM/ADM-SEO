<?php
/**
 * Detector de conflictos con otros plugins SEO activos.
 *
 * Evita etiquetas meta duplicadas en <head> y alerta al administrador.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class ConflictDetector {
	/**
	 * Lista de plugins SEO conocidos que pueden generar etiquetas duplicadas.
	 *
	 * @var array<string, array{name: string, slug: string}>
	 */
	private const KNOWN_PLUGINS = [
		'wordpress-seo/wp-seo.php'                         => ['name' => 'Yoast SEO', 'slug' => 'yoast'],
		'wordpress-seo-premium/wp-seo-premium.php'         => ['name' => 'Yoast SEO Premium', 'slug' => 'yoast_premium'],
		'seo-by-rank-math/rank-math.php'                   => ['name' => 'Rank Math SEO', 'slug' => 'rank_math'],
		'seo-by-rank-math-pro/rank-math-pro.php'           => ['name' => 'Rank Math SEO PRO', 'slug' => 'rank_math_pro'],
		'all-in-one-seo-pack/all_in_one_seo_pack.php'      => ['name' => 'All in One SEO', 'slug' => 'aioseo'],
		'all-in-one-seo-pack-pro/all_in_one_seo_pack.php'  => ['name' => 'All in One SEO Pro', 'slug' => 'aioseo_pro'],
		'wp-seopress/seopress.php'                         => ['name' => 'SEOPress', 'slug' => 'seopress'],
		'autodescription/autodescription.php'              => ['name' => 'The SEO Framework', 'slug' => 'tsf'],
	];

	/**
	 * Registra el aviso de conflicto en el panel de WordPress.
	 */
	public function register(): void {
		add_action('admin_notices', [$this, 'render_admin_notice']);
	}

	/**
	 * Devuelve los plugins SEO en conflicto actualmente activos.
	 *
	 * @return array<int, array{file: string, name: string, slug: string}>
	 */
	public function get_active_conflicts(): array {
		if (!function_exists('is_plugin_active')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$detected = [];
		foreach (self::KNOWN_PLUGINS as $plugin_file => $meta) {
			if (is_plugin_active($plugin_file)) {
				$detected[] = [
					'file' => $plugin_file,
					'name' => $meta['name'],
					'slug' => $meta['slug'],
				];
			}
		}

		return $detected;
	}

	/**
	 * Indica si existe al menos un plugin SEO en conflicto activo.
	 */
	public function has_conflict(): bool {
		return count($this->get_active_conflicts()) > 0;
	}

	/**
	 * Detecta si existen metadatos reales de Yoast o Rank Math en la base de datos (para el Wizard).
	 *
	 * @return array{yoast_meta_count: int, rankmath_meta_count: int}
	 */
	public function detect_importable_data(): array {
		global $wpdb;

		$yoast_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like('_yoast_wpseo_') . '%'
			)
		);

		$rankmath_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like('rank_math_') . '%'
			)
		);

		return [
			'yoast_meta_count'    => $yoast_count,
			'rankmath_meta_count' => $rankmath_count,
		];
	}

	/**
	 * Renderiza una notificación clara en wp-admin cuando hay otro plugin SEO activo.
	 */
	public function render_admin_notice(): void {
		if (!current_user_can('manage_options')) {
			return;
		}

		$conflicts = $this->get_active_conflicts();
		if (empty($conflicts)) {
			return;
		}

		$names = array_map(static fn (array $item): string => $item['name'], $conflicts);
		$list  = implode(', ', $names);

		printf(
			'<div class="notice notice-warning is-dismissible"><p><strong>ADM SEO:</strong> Se detectó otro plugin SEO activo (%1$s). Para evitar etiquetas <code>&lt;meta&gt;</code> duplicadas, desactívalo tras migrar tus datos o mantén activa la protección automática en <a href="%2$s">Ajustes de ADM SEO</a>.</p></div>',
			esc_html($list),
			esc_url(admin_url('admin.php?page=adm-seo'))
		);
	}
}
