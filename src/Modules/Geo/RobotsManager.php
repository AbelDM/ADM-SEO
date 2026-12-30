<?php
/**
 * AI Bot Blocker y generación dinámica de reglas en robots.txt.
 *
 * @package AdmSeo\Modules\Geo
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Geo;

use AdmSeo\Core\Settings;

if (!defined('ABSPATH')) {
	exit;
}

final class RobotsManager {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Filtra el robots.txt virtual de WordPress para inyectar reglas de AI Bot Blocker y Sitemaps.
	 */
	public function register(): void {
		add_filter('robots_txt', [$this, 'filter_robots_txt'], 20, 2);
	}

	/**
	 * Construye las directivas adicionales para robots.txt.
	 *
	 * @param string $output Contenido actual de robots.txt.
	 * @param bool   $public Si el sitio permite indexación.
	 */
	public function filter_robots_txt(string $output, bool $public): string {
		if (!$public) {
			return $output;
		}

		$blocks = [];

		// AI Bot Blocker.
		$bots = $this->settings->get('geo.blocked_ai_bots', []);
		if (is_array($bots)) {
			foreach ($bots as $agent => $is_blocked) {
				if ($is_blocked && is_string($agent) && preg_match('/^[A-Za-z0-9\-\_]+$/', $agent)) {
					$blocks[] = "User-agent: {$agent}\nDisallow: /";
				}
			}
		}

		// Sitemap XML y llms.txt.
		if ($this->settings->is_module_enabled('sitemaps') && (bool) $this->settings->get('sitemaps.enabled', true)) {
			$sitemap_url = home_url('/sitemap_index.xml');
			if (!str_contains($output, $sitemap_url)) {
				$blocks[] = 'Sitemap: ' . esc_url_raw($sitemap_url);
			}
		}

		if (empty($blocks)) {
			return $output;
		}

		$brand = $this->settings->get_brand_label();
		return rtrim($output) . "\n\n# {$brand}\n" . implode("\n\n", $blocks) . "\n";
	}
}
