<?php
/**
 * Indexador SQL de enlaces internos y externos (admseo_link_index)
 * y motor de sugerencias de enlazado interno en el editor.
 *
 * @package AdmSeo\Modules\Audit
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Audit;

use AdmSeo\Core\Database;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class LinkIndexer {
	/**
	 * Registra hooks de indexación automática al guardar o eliminar posts.
	 */
	public function register(): void {
		add_action('save_post', [$this, 'on_save_post'], 20, 2);
		add_action('delete_post', [$this, 'delete_for_post']);
	}

	public function on_save_post(int $post_id, WP_Post $post): void {
		if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
			return;
		}
		if ($post->post_status !== 'publish') {
			$this->delete_for_post($post_id);
			return;
		}
		$pt = get_post_type_object($post->post_type);
		if (!$pt || !$pt->public || $post->post_type === 'attachment') {
			return;
		}

		$this->index_post($post);
	}

	/**
	 * Extrae y persiste los enlaces del post en admseo_link_index con consultas preparadas.
	 */
	public function index_post(WP_Post $post): int {
		global $wpdb;
		$table = Database::table('link_index');

		$this->delete_for_post($post->ID);

		if (!preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $post->post_content, $matches, PREG_SET_ORDER)) {
			return 0;
		}

		$home_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
		$count     = 0;

		foreach ($matches as $m) {
			$raw_url = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
			if ($raw_url === '' || str_starts_with($raw_url, '#') || str_starts_with($raw_url, 'mailto:') || str_starts_with($raw_url, 'tel:')) {
				continue;
			}

			$abs_url = str_starts_with($raw_url, '/') ? home_url($raw_url) : esc_url_raw($raw_url);
			if ($abs_url === '') {
				continue;
			}

			$host      = (string) wp_parse_url($abs_url, PHP_URL_HOST);
			$is_int    = ($host !== '' && strtolower($host) === strtolower($home_host));
			$target_id = $is_int ? (int) url_to_postid($abs_url) : 0;
			$anchor    = substr(trim(wp_strip_all_tags($m[2])), 0, 500);

			$wpdb->insert(
				$table,
				[
					'source_post_id' => $post->ID,
					'target_post_id' => $target_id,
					'target_url'     => substr($abs_url, 0, 2000),
					'url_hash'       => hash('sha256', $abs_url),
					'anchor_text'    => $anchor,
					'link_type'      => $is_int ? 'internal' : 'external',
				],
				['%d', '%d', '%s', '%s', '%s', '%s']
			);
			$count++;
		}

		return $count;
	}

	/**
	 * Reindexa en lote los posts públicos publicados.
	 *
	 * @return array{posts_indexed: int, links_found: int}
	 */
	public function reindex_all(int $limit = 300): array {
		$post_types = get_post_types(['public' => true], 'names');
		unset($post_types['attachment']);

		$posts = get_posts(
			[
				'post_type'      => array_values($post_types),
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			]
		);

		$links = 0;
		foreach ($posts as $post) {
			if ($post instanceof WP_Post) {
				$links += $this->index_post($post);
			}
		}

		return [
			'posts_indexed' => count($posts),
			'links_found'   => $links,
		];
	}

	/**
	 * Elimina del índice los enlaces salientes de un post.
	 */
	public function delete_for_post(int $post_id): void {
		global $wpdb;
		$wpdb->delete(Database::table('link_index'), ['source_post_id' => $post_id], ['%d']);
	}

	/**
	 * Sugiere posts internos relevantes aún no enlazados desde $post_id.
	 *
	 * @return array<int, array{id: int, title: string, url: string, inbound_count: int}>
	 */
	public function get_suggestions(int $post_id, int $limit = 8): array {
		$post = get_post($post_id);
		if (!$post instanceof WP_Post) {
			return [];
		}

		global $wpdb;
		$table = Database::table('link_index');

		// IDs ya enlazados desde este post.
		$linked_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT target_post_id FROM {$table} WHERE source_post_id = %d AND target_post_id > 0",
				$post_id
			)
		);
		$exclude   = array_map('intval', is_array($linked_ids) ? $linked_ids : []);
		$exclude[] = $post_id;

		$cat_ids = wp_get_post_categories($post_id);
		$args    = [
			'post_type'      => $post->post_type,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'post__not_in'   => array_values(array_unique($exclude)),
			'orderby'        => 'modified',
			'order'          => 'DESC',
		];

		if (!empty($cat_ids) && $post->post_type === 'post') {
			$args['category__in'] = $cat_ids;
		}

		$candidates = get_posts($args);
		$results    = [];

		foreach ($candidates as $cand) {
			if (!$cand instanceof WP_Post) {
				continue;
			}
			$url = get_permalink($cand);
			if (!is_string($url)) {
				continue;
			}
			$inbound = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table} WHERE target_post_id = %d AND link_type = 'internal'",
					$cand->ID
				)
			);
			$results[] = [
				'id'            => $cand->ID,
				'title'         => wp_strip_all_tags(get_the_title($cand)),
				'url'           => $url,
				'inbound_count' => $inbound,
			];
		}

		// Priorizar contenidos con menos enlaces entrantes para fortalecer la arquitectura interna.
		usort($results, static fn (array $a, array $b): int => $a['inbound_count'] <=> $b['inbound_count']);
		return $results;
	}
}
