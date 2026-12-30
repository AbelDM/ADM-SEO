<?php
/**
 * Auditoría de Contenido: Contenido Huérfano, Contenido Pilar Obsoleto y Bulk Editor.
 *
 * @package AdmSeo\Modules\Audit
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Audit;

use AdmSeo\Admin\PostMetabox;
use AdmSeo\Core\Database;
use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class ContentAudit {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Devuelve contenido publicado sin ningún enlace interno entrante (Contenido Huérfano).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_orphan_content(int $limit = 50): array {
		global $wpdb;
		$table      = Database::table('link_index');
		$post_types = get_post_types(['public' => true], 'names');
		unset($post_types['attachment']);
		$placeholders = implode(',', array_fill(0, count($post_types), '%s'));

		$sql = "SELECT p.ID, p.post_title, p.post_type, p.post_modified
			FROM {$wpdb->posts} p
			LEFT JOIN {$table} l ON l.target_post_id = p.ID AND l.link_type = 'internal'
			WHERE p.post_status = 'publish'
			AND p.post_type IN ({$placeholders})
			AND l.id IS NULL
			ORDER BY p.post_modified DESC
			LIMIT %d";

		$params = array_merge(array_values($post_types), [$limit]);
		$rows   = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);

		$items = [];
		if (is_array($rows)) {
			foreach ($rows as $r) {
				$id      = (int) $r['ID'];
				$items[] = [
					'id'        => $id,
					'title'     => (string) $r['post_title'],
					'post_type' => (string) $r['post_type'],
					'modified'  => (string) $r['post_modified'],
					'edit_url'  => (string) get_edit_post_link($id, 'raw'),
					'view_url'  => (string) get_permalink($id),
				];
			}
		}

		return $items;
	}

	/**
	 * Devuelve contenido marcado como Pilar (_admseo_cornerstone = 1) sin actualizar en X días.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_stale_pillar_content(int $limit = 50): array {
		$days   = max(30, (int) $this->settings->get('audit.stale_days', 180));
		$cutoff = gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));

		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type, p.post_modified
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_admseo_cornerstone' AND pm.meta_value = '1'
				WHERE p.post_status = 'publish'
				AND p.post_modified < %s
				ORDER BY p.post_modified ASC
				LIMIT %d",
				$cutoff,
				$limit
			),
			ARRAY_A
		);

		$items = [];
		if (is_array($rows)) {
			foreach ($rows as $r) {
				$id      = (int) $r['ID'];
				$items[] = [
					'id'        => $id,
					'title'     => (string) $r['post_title'],
					'post_type' => (string) $r['post_type'],
					'modified'  => (string) $r['post_modified'],
					'edit_url'  => (string) get_edit_post_link($id, 'raw'),
					'view_url'  => (string) get_permalink($id),
				];
			}
		}

		return $items;
	}

	/**
	 * Lista entradas y páginas para el Bulk Editor con sus títulos y descripciones actuales.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function get_bulk_items(string $post_type = 'post', int $page = 1, int $per_page = 25, string $search = ''): array {
		$allowed = get_post_types(['public' => true], 'names');
		unset($allowed['attachment']);
		if (!isset($allowed[$post_type])) {
			$post_type = 'post';
		}

		$query = new \WP_Query(
			[
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => max(1, min(100, $per_page)),
				'paged'          => max(1, $page),
				's'              => $search,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			]
		);

		$items = [];
		foreach ($query->posts as $post) {
			if (!$post instanceof WP_Post) {
				continue;
			}
			$items[] = [
				'id'          => $post->ID,
				'post_title'  => $post->post_title,
				'seo_title'   => (string) get_post_meta($post->ID, '_admseo_title', true),
				'seo_desc'    => (string) get_post_meta($post->ID, '_admseo_description', true),
				'noindex'     => (bool) get_post_meta($post->ID, '_admseo_noindex', true),
				'cornerstone' => (bool) get_post_meta($post->ID, '_admseo_cornerstone', true),
				'score'       => (int) (get_post_meta($post->ID, '_admseo_score', true) ?: PostMetabox::calculate_base_score($post->ID)),
				'edit_url'    => (string) get_edit_post_link($post->ID, 'raw'),
			];
		}

		return [
			'items' => $items,
			'total' => (int) $query->found_posts,
		];
	}
}
