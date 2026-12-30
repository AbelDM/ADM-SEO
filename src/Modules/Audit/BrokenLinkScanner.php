<?php
/**
 * Escáner ligero de enlaces rotos sobre admseo_link_index.
 *
 * Verifica enlaces por lotes pequeños usando wp_remote_head (con fallback GET en 405),
 * validación anti-SSRF (wp_http_validate_url) y consultas preparadas.
 *
 * @package AdmSeo\Modules\Audit
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Audit;

use AdmSeo\Core\Database;

if (!defined('ABSPATH')) {
	exit;
}

final class BrokenLinkScanner {
	/**
	 * Escanea un lote de enlaces pendientes o más antiguos y guarda su código HTTP.
	 *
	 * @param int $batch_size Cantidad de enlaces por lote (máx 25).
	 * @return array{checked: int, broken_found: int, message: string}
	 */
	public function scan_batch(int $batch_size = 15): array {
		global $wpdb;
		$table      = Database::table('link_index');
		$batch_size = max(1, min(25, $batch_size));

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, target_url FROM {$table}
				ORDER BY last_checked_at IS NOT NULL ASC, last_checked_at ASC
				LIMIT %d",
				$batch_size
			),
			ARRAY_A
		);

		if (!is_array($rows) || empty($rows)) {
			return [
				'checked'      => 0,
				'broken_found' => 0,
				'message'      => 'No hay enlaces en el índice SQL. Ejecuta primero "Reindexar enlaces SQL".',
			];
		}

		$checked = 0;
		$broken  = 0;
		$now     = current_time('mysql');

		foreach ($rows as $row) {
			$id  = (int) $row['id'];
			$url = (string) $row['target_url'];

			$status = $this->probe_url($url);

			$wpdb->update(
				$table,
				[
					'http_status'     => $status,
					'last_checked_at' => $now,
				],
				['id' => $id],
				['%d', '%s'],
				['%d']
			);

			$checked++;
			if ($status === 0 || $status >= 400) {
				$broken++;
			}
		}

		return [
			'checked'      => $checked,
			'broken_found' => $broken,
			'message'      => sprintf('Lote verificado: %d enlaces comprobados, %d roto(s) en este lote.', $checked, $broken),
		];
	}

	/**
	 * Devuelve los enlaces rotos detectados (HTTP >= 400 o sin respuesta).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_broken_links(int $limit = 100): array {
		global $wpdb;
		$table = Database::table('link_index');

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.id, l.source_post_id, l.target_url, l.anchor_text, l.http_status, l.last_checked_at, p.post_title
				FROM {$table} l
				LEFT JOIN {$wpdb->posts} p ON p.ID = l.source_post_id
				WHERE l.http_status IS NOT NULL AND (l.http_status >= 400 OR l.http_status = 0)
				ORDER BY l.last_checked_at DESC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		$items = [];
		if (is_array($rows)) {
			foreach ($rows as $r) {
				$post_id = (int) $r['source_post_id'];
				$items[] = [
					'id'              => (int) $r['id'],
					'source_post_id'  => $post_id,
					'source_title'    => (string) ($r['post_title'] ?: "Post #{$post_id}"),
					'edit_url'        => (string) get_edit_post_link($post_id, 'raw'),
					'target_url'      => (string) $r['target_url'],
					'anchor_text'     => (string) $r['anchor_text'],
					'http_status'     => (int) $r['http_status'],
					'last_checked_at' => (string) $r['last_checked_at'],
				];
			}
		}

		return $items;
	}

	/**
	 * Realiza una verificación HTTP segura (protegida contra SSRF).
	 */
	private function probe_url(string $url): int {
		if (!wp_http_validate_url($url)) {
			return 0;
		}

		$args = [
			'timeout'     => 5,
			'redirection' => 3,
			'user-agent'  => 'ADM-SEO-LinkChecker/' . ADMSEO_VERSION,
		];

		$response = wp_remote_head($url, $args);
		if (is_wp_error($response)) {
			return 0;
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code === 405 || $code === 403) {
			$get_resp = wp_remote_get($url, $args);
			if (!is_wp_error($get_resp)) {
				$code = (int) wp_remote_retrieve_response_code($get_resp);
			}
		}

		return $code;
	}
}
