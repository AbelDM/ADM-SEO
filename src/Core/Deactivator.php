<?php
/**
 * Lógica de desactivación del plugin ADM SEO.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class Deactivator {
	/**
	 * Limpia transients temporales y reglas de reescritura al desactivar.
	 */
	public static function deactivate(): void {
		delete_transient('admseo_activation_redirect');
		flush_rewrite_rules(false);
	}
}
