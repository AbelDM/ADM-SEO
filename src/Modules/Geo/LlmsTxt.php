<?php
/**
 * Generador automático de /llms.txt para motores de IA (GEO).
 *
 * Emite un resumen Markdown limpio con la estructura real del sitio,
 * páginas clave, artículos recientes y enlaces a sitemaps.
 *
 * @package AdmSeo\Modules\Geo
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Geo;

use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class LlmsTxt {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra la ruta virtual /llms.txt.
	 */
	public function register(): void {
		if (!(bool) $this->settings->get('geo.enable_llms_txt', true)) {
			return;
		}

		add_action('init', [$this, 'add_rewrite_rules']);
		add_filter('query_vars', [$this, 'register_query_vars']);
		add_action('template_redirect', [$this, 'serve_llms_txt'], 1);
	}

	public function add_rewrite_rules(): void {
		add_rewrite_rule('^llms\.txt$', 'index.php?admseo_llms_txt=1', 'top');
	}

	/**
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars(array $vars): array {
		$vars[] = 'admseo_llms_txt';
		return $vars;
	}

	/**
	 * Sirve el archivo Markdown /llms.txt dinámicamente.
	 */
	public function serve_llms_txt(): void {
		if ((string) get_query_var('admseo_llms_txt') !== '1') {
			return;
		}

		status_header(200);
		header('Content-Type: text/markdown; charset=UTF-8');
		header('X-Robots-Tag: noindex', true);

		$brand = trim((string) $this->settings->get('site.brand_name', ''));
		if ($brand === '') {
			$brand = (string) get_bloginfo('name');
		}

		$desc  = (string) get_bloginfo('description');
		$intro = trim((string) $this->settings->get('geo.llms_intro', ''));

		$lines   = [];
		$lines[] = '# ' . $brand;
		$lines[] = '';
		if ($desc !== '') {
			$lines[] = '> ' . $desc;
			$lines[] = '';
		}
		if ($intro !== '') {
			$lines[] = $intro;
			$lines[] = '';
		}

		// Páginas principales publicadas e indexables.
		$pages = get_posts(
			[
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			]
		);

		$page_lines = [];
		foreach ($pages as $page) {
			if (!$page instanceof WP_Post || (bool) get_post_meta($page->ID, '_admseo_noindex', true)) {
				continue;
			}
			$url = get_permalink($page);
			if (!is_string($url)) {
				continue;
			}
			$summary = trim((string) get_post_meta($page->ID, '_admseo_description', true));
			$entry   = sprintf('- [%s](%s)', wp_strip_all_tags(get_the_title($page)), $url);
			if ($summary !== '') {
				$entry .= ': ' . $summary;
			}
			$page_lines[] = $entry;
		}

		if (!empty($page_lines)) {
			$lines[] = '## Páginas principales';
			$lines[] = '';
			$lines   = array_merge($lines, $page_lines);
			$lines[] = '';
		}

		// Artículos recientes publicados e indexables.
		$posts = get_posts(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 30,
				'orderby'        => 'date',
				'order'          => 'DESC',
			]
		);

		$post_lines = [];
		foreach ($posts as $post) {
			if (!$post instanceof WP_Post || (bool) get_post_meta($post->ID, '_admseo_noindex', true)) {
				continue;
			}
			$url = get_permalink($post);
			if (!is_string($url)) {
				continue;
			}
			$summary = trim((string) get_post_meta($post->ID, '_admseo_description', true));
			$entry   = sprintf('- [%s](%s)', wp_strip_all_tags(get_the_title($post)), $url);
			if ($summary !== '') {
				$entry .= ': ' . $summary;
			}
			$post_lines[] = $entry;
		}

		if (!empty($post_lines)) {
			$lines[] = '## Publicaciones recientes';
			$lines[] = '';
			$lines   = array_merge($lines, $post_lines);
			$lines[] = '';
		}

		// Recursos técnicos.
		$lines[] = '## Sitemaps y recursos';
		$lines[] = '';
		if ($this->settings->is_module_enabled('sitemaps') && (bool) $this->settings->get('sitemaps.enabled', true)) {
			$lines[] = '- [Sitemap XML](' . home_url('/sitemap_index.xml') . ')';
		}
		$lines[] = '- [Sitio web](' . home_url('/') . ')';
		$lines[] = '';

		echo implode("\n", $lines);
		exit;
	}
}
