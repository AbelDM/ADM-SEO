<?php
/**
 * Generador de migas de pan (Breadcrumbs) accesibles + datos para BreadcrumbList JSON-LD.
 *
 * Shortcode: [adm_breadcrumbs]
 * Función de plantilla: admseo_breadcrumbs()
 *
 * @package AdmSeo\Modules\Technical
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Technical;

use AdmSeo\Core\Settings;
use WP_Post;
use WP_Term;

if (!defined('ABSPATH')) {
	exit;
}

final class Breadcrumbs {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra el shortcode [adm_breadcrumbs].
	 */
	public function register(): void {
		add_shortcode('adm_breadcrumbs', [$this, 'shortcode']);
	}

	/**
	 * Callback del shortcode [adm_breadcrumbs].
	 */
	public function shortcode(): string {
		return $this->render(false);
	}

	/**
	 * Devuelve los elementos de la ruta actual para HTML y Schema BreadcrumbList.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	public function get_items(): array {
		$home_label = (string) $this->settings->get('technical.breadcrumb_home', 'Inicio');
		$items      = [
			[
				'name' => $home_label,
				'url'  => home_url('/'),
			],
		];

		if (is_front_page()) {
			return $items;
		}

		if (is_singular()) {
			$post = get_queried_object();
			if ($post instanceof WP_Post) {
				if ($post->post_type === 'post') {
					$cats = get_the_category($post->ID);
					if (!empty($cats) && $cats[0] instanceof WP_Term) {
						foreach ($this->get_term_ancestors($cats[0]) as $ancestor_item) {
							$items[] = $ancestor_item;
						}
						$cat_link = get_term_link($cats[0]);
						if (is_string($cat_link)) {
							$items[] = [
								'name' => $cats[0]->name,
								'url'  => $cat_link,
							];
						}
					}
				} elseif ($post->post_type === 'page') {
					$ancestors = array_reverse(get_post_ancestors($post));
					foreach ($ancestors as $ancestor_id) {
						$link = get_permalink($ancestor_id);
						if (is_string($link)) {
							$items[] = [
								'name' => get_the_title($ancestor_id),
								'url'  => $link,
							];
						}
					}
				} else {
					$pt_obj = get_post_type_object($post->post_type);
					if ($pt_obj && $pt_obj->has_archive) {
						$archive_link = get_post_type_archive_link($post->post_type);
						if (is_string($archive_link)) {
							$items[] = [
								'name' => (string) $pt_obj->labels->name,
								'url'  => $archive_link,
							];
						}
					}
				}

				$permalink = get_permalink($post);
				$items[]   = [
					'name' => wp_strip_all_tags(get_the_title($post)),
					'url'  => is_string($permalink) ? $permalink : '',
				];
			}
			return $items;
		}

		if (is_category() || is_tag() || is_tax()) {
			$term = get_queried_object();
			if ($term instanceof WP_Term) {
				foreach ($this->get_term_ancestors($term) as $ancestor_item) {
					$items[] = $ancestor_item;
				}
				$term_link = get_term_link($term);
				$items[]   = [
					'name' => $term->name,
					'url'  => is_string($term_link) ? $term_link : '',
				];
			}
			return $items;
		}

		if (is_post_type_archive()) {
			$items[] = [
				'name' => post_type_archive_title('', false),
				'url'  => '',
			];
			return $items;
		}

		if (is_search()) {
			$items[] = [
				'name' => sprintf('Búsqueda: %s', get_search_query()),
				'url'  => '',
			];
			return $items;
		}

		if (is_404()) {
			$items[] = [
				'name' => 'Error 404',
				'url'  => '',
			];
			return $items;
		}

		return $items;
	}

	/**
	 * Renderiza el HTML semántico y accesible de los breadcrumbs.
	 *
	 * @param bool $echo Si true imprime; si false retorna el string.
	 */
	public function render(bool $echo = true): string {
		$items = $this->get_items();
		if (count($items) <= 1) {
			return '';
		}

		$sep   = (string) $this->settings->get('technical.breadcrumb_sep', '›');
		$total = count($items);
		$parts = [];

		foreach ($items as $index => $item) {
			$is_last = ($index === $total - 1);
			if (!$is_last && $item['url'] !== '') {
				$parts[] = sprintf(
					'<li class="admseo-bc-item"><a href="%1$s">%2$s</a></li>',
					esc_url($item['url']),
					esc_html($item['name'])
				);
			} else {
				$parts[] = sprintf(
					'<li class="admseo-bc-item is-current" aria-current="page"><span>%s</span></li>',
					esc_html($item['name'])
				);
			}
		}

		$sep_html = '<li class="admseo-bc-sep" aria-hidden="true">' . esc_html($sep) . '</li>';
		$html     = '<nav class="admseo-breadcrumbs" aria-label="Breadcrumb"><ol style="display:flex;flex-wrap:wrap;gap:6px;list-style:none;margin:0;padding:0;">'
			. implode($sep_html, $parts)
			. '</ol></nav>';

		if ($echo) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $html;
		}

		return $html;
	}

	/**
	 * Obtiene los ancestros de un término jerárquico.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	private function get_term_ancestors(WP_Term $term): array {
		$ancestors = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
		$result    = [];

		foreach ($ancestors as $ancestor_id) {
			$ancestor = get_term($ancestor_id, $term->taxonomy);
			if ($ancestor instanceof WP_Term) {
				$link = get_term_link($ancestor);
				if (is_string($link)) {
					$result[] = [
						'name' => $ancestor->name,
						'url'  => $link,
					];
				}
			}
		}

		return $result;
	}
}
