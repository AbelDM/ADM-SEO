<?php
/**
 * Monitor ligero de errores 404 con privacidad (IP hasheada) y conversión a 301 en 1 clic.
 *
 * @package AdmSeo\Modules\Redirects
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Redirects;

use AdmSeo\Core\Database;
use AdmSeo\Core\Settings;

if (!defined('ABSPATH')) {
	exit;
}

final class Monitor404 {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra el listener de errores 404 en el frontend.
	 */
	public function register(): void {
		if (is_admin() || !(bool) $this->settings->get('redirects.enable_404_monitor', true)) {
			return;
		}

		add_action('template_redirect', [$this, 'log_404'], 99);
	}

	/**
	 * Registra la URL no encontrada en admseo_404_logs usando consultas preparadas.
	 */
	public function log_404(): void {
		if (!is_404()) {
			return;
		}

		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
		if ($request_uri === '' || strlen($request_uri) > 2000) {
			return;
		}

		$path = '/' . ltrim((string) wp_parse_url($request_uri, PHP_URL_PATH), '/');
		if ($path === '/') {
			return;
		}

		$url_hash = hash('sha256', $path);
		$referrer = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash((string) $_SERVER['HTTP_REFERER'])) : '';
		$ua       = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])), 0, 500) : '';
		$raw_ip   = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '';
		$ip_hash  = $raw_ip !== '' ? hash('sha256', $raw_ip . wp_salt('auth')) : '';
		$now      = current_time('mysql');

		global $wpdb;
		$table = Database::table('404_logs');

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (request_url, url_hash, referrer, user_agent, ip_hash, hits, first_seen_at, last_seen_at)
				VALUES (%s, %s, %s, %s, %s, 1, %s, %s)
				ON DUPLICATE KEY UPDATE
					hits = hits + 1,
					referrer = IF(VALUES(referrer) != '', VALUES(referrer), referrer),
					user_agent = VALUES(user_agent),
					last_seen_at = VALUES(last_seen_at)",
				$path,
				$url_hash,
				$referrer,
				$ua,
				$ip_hash,
				$now,
				$now
			)
		);

		$this->enforce_row_limit();
	}

	/**
	 * Devuelve los registros 404 ordenados por más recientes o más frecuentes.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_logs(int $page = 1, int $per_page = 50): array {
		global $wpdb;
		$table    = Database::table('404_logs');
		$page     = max(1, $page);
		$per_page = max(1, min(200, $per_page));
		$offset   = ($page - 1) * $per_page;

		$total = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table}");
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, request_url, referrer, hits, first_seen_at, last_seen_at FROM {$table} ORDER BY hits DESC, last_seen_at DESC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return [
			'items' => is_array($items) ? $items : [],
			'total' => $total,
		];
	}

	/**
	 * Elimina un registro 404 por ID.
	 */
	public function delete(int $id): bool {
		global $wpdb;
		return (bool) $wpdb->delete(Database::table('404_logs'), ['id' => $id], ['%d']);
	}

	/**
	 * Limpia toda la tabla de logs 404.
	 */
	public function clear_all(): void {
		global $wpdb;
		$table = Database::table('404_logs');
		$wpdb->query("TRUNCATE TABLE {$table}");
	}

	/**
	 * Mantiene el tamaño de la tabla acotado según el límite configurado.
	 */
	private function enforce_row_limit(): void {
		global $wpdb;
		$limit = max(50, (int) $this->settings->get('redirects.log_404_limit', 500));
		$table = Database::table('404_logs');
		$total = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table}");

		if ($total > $limit) {
			$excess = $total - $limit;
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} ORDER BY last_seen_at ASC LIMIT %d",
					$excess
				)
			);
		}
	}
}
