<?php
/**
 * Registro del menú de administración, ícono SVG personalizado y encolado condicional de assets.
 *
 * @package AdmSeo\Admin
 */

declare(strict_types=1);

namespace AdmSeo\Admin;

use AdmSeo\Core\Settings;

if (!defined('ABSPATH')) {
	exit;
}

final class Menu {
	private string $hook_suffix = '';

	public function __construct(
		private readonly Settings $settings,
		private readonly DashboardPage $dashboard
	) {}

	/**
	 * Registra los hooks de menú, enlaces de acción y encolado de scripts/estilos.
	 */
	public function register(): void {
		add_action('admin_menu', [$this, 'register_menu']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
		add_filter('plugin_action_links_' . ADMSEO_BASENAME, [$this, 'add_plugin_action_links']);
	}

	/**
	 * Añade el menú principal de ADM SEO con ícono SVG codificado en base64.
	 */
	public function register_menu(): void {
		$label = $this->settings->get_brand_label();

		$this->hook_suffix = (string) add_menu_page(
			$label,
			$label,
			'manage_options',
			'adm-seo',
			[$this->dashboard, 'render'],
			$this->get_menu_icon_data_uri(),
			58
		);
	}

	/**
	 * Encola los assets de la app SaaS únicamente en la pantalla de ADM SEO.
	 *
	 * @param string $hook Hook de la pantalla actual de wp-admin.
	 */
	public function enqueue_assets(string $hook): void {
		if ($hook !== $this->hook_suffix) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'admseo-admin-app',
			ADMSEO_URL . 'assets/css/admin-app.css',
			[],
			ADMSEO_VERSION
		);

		wp_enqueue_script(
			'admseo-admin-app',
			ADMSEO_URL . 'assets/js/admin-app.js',
			[],
			ADMSEO_VERSION,
			true
		);

		wp_localize_script(
			'admseo-admin-app',
			'admSeoAdminData',
			$this->dashboard->get_localized_data()
		);
	}

	/**
	 * Añade acceso rápido a Ajustes en Plugins -> Plugins instalados.
	 *
	 * @param array<int, string> $links Enlaces existentes.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links(array $links): array {
		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url(admin_url('admin.php?page=adm-seo')),
			esc_html__('Ajustes', 'adm-seo')
		);

		array_unshift($links, $settings_link);
		return $links;
	}

	/**
	 * Lee assets/images/adm-seo-icon.svg y lo devuelve como data URI base64
	 * para que WordPress adapte automáticamente colores en hover y estado activo.
	 */
	private function get_menu_icon_data_uri(): string {
		$svg_path = ADMSEO_DIR . 'assets/images/adm-seo-icon.svg';
		if (is_readable($svg_path)) {
			$svg = file_get_contents($svg_path);
			if (is_string($svg) && $svg !== '') {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				return 'data:image/svg+xml;base64,' . base64_encode($svg);
			}
		}

		return 'dashicons-chart-line';
	}
}
