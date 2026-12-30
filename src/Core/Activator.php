<?php
/**
 * Lógica de activación del plugin ADM SEO.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class Activator {
	/**
	 * Ejecuta tareas de instalación segura al activar el plugin.
	 */
	public static function activate(): void {
		global $wp_version;

		if (version_compare(PHP_VERSION, ADMSEO_MIN_PHP, '<')) {
			deactivate_plugins(ADMSEO_BASENAME);
			wp_die(
				esc_html(
					sprintf(
						'ADM SEO requiere PHP %1$s o superior. Versión actual: %2$s.',
						ADMSEO_MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}

		if (version_compare((string) $wp_version, ADMSEO_MIN_WP, '<')) {
			deactivate_plugins(ADMSEO_BASENAME);
			wp_die(
				esc_html(
					sprintf(
						'ADM SEO requiere WordPress %1$s o superior. Versión actual: %2$s.',
						ADMSEO_MIN_WP,
						(string) $wp_version
					)
				)
			);
		}

		Database::create_tables();

		$settings = new Settings();
		$settings->initialize_defaults();

		// Marca redirección única al Setup Wizard si no se ha completado aún.
		if (!$settings->get('ui.wizard_completed', false)) {
			set_transient('admseo_activation_redirect', 1, 60);
		}

		flush_rewrite_rules(false);
	}
}
