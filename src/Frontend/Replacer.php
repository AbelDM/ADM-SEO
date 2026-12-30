<?php
/**
 * Motor de reemplazo de variables dinámicas para títulos y metadescripciones.
 *
 * Soporta: %%title%%, %%sitename%%, %%sitedesc%%, %%sep%%, %%excerpt%%,
 * %%category%%, %%currentyear%%, %%page%% y %%author%%.
 *
 * @package AdmSeo\Frontend
 */

declare(strict_types=1);

namespace AdmSeo\Frontend;

use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class Replacer {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Reemplaza todas las variables dinámicas en una plantilla.
	 *
	 * @param string       $template Plantilla con placeholders %%...%%.
	 * @param WP_Post|null $post     Post actual opcional.
	 */
	public function replace(string $template, ?WP_Post $post = null): string {
		if ($template === '') {
			return '';
		}

		$site_name = trim((string) $this->settings->get('site.brand_name', ''));
		if ($site_name === '') {
			$site_name = (string) get_bloginfo('name');
		}

		$vars = [
			'%%sitename%%'    => $site_name,
			'%%sitedesc%%'    => (string) get_bloginfo('description'),
			'%%sep%%'         => (string) $this->settings->get('site.separator', '-'),
			'%%currentyear%%' => gmdate('Y'),
			'%%page%%'        => $this->get_page_number_label(),
			'%%title%%'       => $this->resolve_title($post),
			'%%excerpt%%'     => $this->resolve_excerpt($post),
			'%%category%%'    => $this->resolve_primary_category($post),
			'%%author%%'      => $this->resolve_author($post),
		];

		$result = strtr($template, $vars);
		$result = wp_strip_all_tags($result);
		$result = preg_replace('/\s{2,}/u', ' ', $result) ?? $result;

		// Limpia separadores huérfanos al inicio o al final.
		$sep = preg_quote($vars['%%sep%%'], '/');
		$result = preg_replace('/^[\s' . $sep . ']+|[\s' . $sep . ']+$/u', '', $result) ?? $result;

		return trim($result);
	}

	/**
	 * Resuelve %%title%% según el contexto actual o el post recibido.
	 */
	private function resolve_title(?WP_Post $post): string {
		if ($post instanceof WP_Post) {
			return get_the_title($post);
		}

		if (is_singular()) {
			return single_post_title('', false);
		}

		if (is_category() || is_tag() || is_tax()) {
			return single_term_title('', false);
		}

		if (is_post_type_archive()) {
			return post_type_archive_title('', false);
		}

		if (is_author()) {
			$author = get_queried_object();
			return isset($author->display_name) ? (string) $author->display_name : '';
		}

		if (is_search()) {
			return get_search_query();
		}

		return (string) get_bloginfo('name');
	}

	/**
	 * Resuelve %%excerpt%% a partir del extracto manual o los primeros 160 caracteres del contenido.
	 */
	private function resolve_excerpt(?WP_Post $post): string {
		if (!$post instanceof WP_Post && is_singular()) {
			$queried = get_queried_object();
			if ($queried instanceof WP_Post) {
				$post = $queried;
			}
		}

		if (!$post instanceof WP_Post) {
			if (is_category() || is_tag() || is_tax()) {
				return wp_strip_all_tags(term_description());
			}
			return '';
		}

		$source = trim($post->post_excerpt);
		if ($source === '') {
			$source = strip_shortcodes($post->post_content);
		}

		$clean = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($source)) ?? '');
		if ($clean === '') {
			return '';
		}

		if (mb_strlen($clean, 'UTF-8') > 160) {
			$clean = rtrim(mb_substr($clean, 0, 157, 'UTF-8')) . '...';
		}

		return $clean;
	}

	/**
	 * Resuelve %%category%% tomando la primera categoría asignada al post.
	 */
	private function resolve_primary_category(?WP_Post $post): string {
		if (!$post instanceof WP_Post && is_singular()) {
			$queried = get_queried_object();
			if ($queried instanceof WP_Post) {
				$post = $queried;
			}
		}

		if (!$post instanceof WP_Post) {
			return '';
		}

		$categories = get_the_category($post->ID);
		if (!empty($categories) && isset($categories[0]->name)) {
			return (string) $categories[0]->name;
		}

		return '';
	}

	/**
	 * Resuelve %%author%%.
	 */
	private function resolve_author(?WP_Post $post): string {
		if (!$post instanceof WP_Post && is_singular()) {
			$queried = get_queried_object();
			if ($queried instanceof WP_Post) {
				$post = $queried;
			}
		}

		if ($post instanceof WP_Post) {
			return (string) get_the_author_meta('display_name', (int) $post->post_author);
		}

		return '';
	}

	/**
	 * Resuelve %%page%% cuando existe paginación.
	 */
	private function get_page_number_label(): string {
		$paged = max((int) get_query_var('paged'), (int) get_query_var('page'));
		if ($paged > 1) {
			return sprintf('Página %d', $paged);
		}

		return '';
	}
}
