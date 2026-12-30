<?php
/**
 * Autoloader PSR-4 nativo para el namespace AdmSeo\.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class Autoloader {
	/**
	 * Prefijo de namespace raíz.
	 */
	private const PREFIX = 'AdmSeo\\';

	/**
	 * Registra el autoloader en SPL.
	 */
	public static function register(): void {
		spl_autoload_register([self::class, 'autoload']);
	}

	/**
	 * Carga la clase solicitada si pertenece a AdmSeo\.
	 *
	 * @param string $class Nombre completo de la clase.
	 */
	public static function autoload(string $class): void {
		if (!str_starts_with($class, self::PREFIX)) {
			return;
		}

		$relative = substr($class, strlen(self::PREFIX));
		$path     = ADMSEO_DIR . 'src/' . str_replace('\\', '/', $relative) . '.php';

		if (is_readable($path)) {
			require_once $path;
		}
	}
}
