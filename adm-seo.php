<?php
/**
 * Plugin Name:       ADM SEO
 * Plugin URI:        https://github.com/AbelDM/ADM-SEO
 * Description:       Plugin SEO técnico y GEO ultraligero, sin publicidad ni bloat, con interfaz moderna (Modo Básico/Avanzado), vistas previas en vivo y arquitectura modular.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       adm-seo
 * Domain Path:       /languages
 *
 * @package AdmSeo
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
	exit;
}

// Constantes base del plugin.
define('ADMSEO_VERSION', '1.0.0');
define('ADMSEO_DB_VERSION', '1.0.0');
define('ADMSEO_FILE', __FILE__);
define('ADMSEO_DIR', plugin_dir_path(__FILE__));
define('ADMSEO_URL', plugin_dir_url(__FILE__));
define('ADMSEO_BASENAME', plugin_basename(__FILE__));
define('ADMSEO_MIN_PHP', '8.1');
define('ADMSEO_MIN_WP', '6.4');

/**
 * Verifica requisitos mínimos de PHP antes de cargar el autoloader.
 */
if (version_compare(PHP_VERSION, ADMSEO_MIN_PHP, '<')) {
	add_action(
		'admin_notices',
		static function (): void {
			if (!current_user_can('activate_plugins')) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p><strong>ADM SEO</strong> requiere PHP %1$s o superior. Tu servidor ejecuta PHP %2$s.</p></div>',
				esc_html(ADMSEO_MIN_PHP),
				esc_html(PHP_VERSION)
			);
		}
	);
	return;
}

// Registrar autoloader PSR-4 nativo.
require_once ADMSEO_DIR . 'src/Core/Autoloader.php';
\AdmSeo\Core\Autoloader::register();

// Hooks de activación y desactivación.
register_activation_hook(ADMSEO_FILE, [\AdmSeo\Core\Activator::class, 'activate']);
register_deactivation_hook(ADMSEO_FILE, [\AdmSeo\Core\Deactivator::class, 'deactivate']);

/**
 * Devuelve la instancia principal del plugin.
 *
 * @return \AdmSeo\Core\Plugin
 */
function admseo(): \AdmSeo\Core\Plugin {
	return \AdmSeo\Core\Plugin::instance();
}

/**
 * Función de plantilla para renderizar los Breadcrumbs SEO de ADM SEO.
 *
 * @param bool $echo Si true imprime directamente; si false devuelve el HTML.
 */
function admseo_breadcrumbs(bool $echo = true): string {
	return admseo()->breadcrumbs()->render($echo);
}

// Inicializar el plugin cuando WordPress haya cargado los plugins.
add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain('adm-seo', false, dirname(ADMSEO_BASENAME) . '/languages');
		admseo()->boot();
	},
	10
);
