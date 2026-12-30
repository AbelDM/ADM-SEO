<?php
/**
 * Gestor de Redirecciones 301, 302, 307, 410 y 451 con soporte Regex seguro (anti-ReDoS),
 * contador de hits, auto-detección al cambiar slug e importación/exportación CSV y JSON.
 *
 * @package AdmSeo\Modules\Redirects
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Redirects;

use AdmSeo\Core\Database;
use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class RedirectManager {
	public const ALLOWED_CODES = [301, 302, 307, 410, 451];

	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra los hooks de ejecución de redirecciones y auto-detección de cambio de slug.
	 */
	public function register(): void {
		if (!is_admin()) {
			add_action('template_redirect', [$this, 'maybe_redirect'], 0);
		}

		if ((bool) $this->settings->get('redirects.auto_slug_redirect', true)) {
			add_action('post_updated', [$this, 'handle_slug_change'], 10, 3);
		}
	}

	/**
	 * Evalúa la petición actual contra la tabla de redirecciones.
	 */
	public function maybe_redirect(): void {
		if (wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
			return;
		}

		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
		$path        = $this->normalize_path($request_uri);
		if ($path === '' || $path === '/') {
			return;
		}

		global $wpdb;
		$table = Database::table('redirects');

		// 1. Búsqueda ultrarrápida por coincidencia exacta (índice SHA-256).
		$hash = hash('sha256', $path);
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, source_url, target_url, status_code, is_regex FROM {$table} WHERE is_active = 1 AND is_regex = 0 AND source_hash = %s LIMIT 1",
				$hash
			),
			ARRAY_A
		);

		$resolved_target = null;

		if (is_array($row)) {
			$resolved_target = (string) $row['target_url'];
		} else {
			// 2. Evaluación de reglas Regex activas.
			$regex_rows = $wpdb->get_results(
				"SELECT id, source_url, target_url, status_code, is_regex FROM {$table} WHERE is_active = 1 AND is_regex = 1 ORDER BY id ASC LIMIT 200",
				ARRAY_A
			);

			if (is_array($regex_rows)) {
				foreach ($regex_rows as $candidate) {
					$pattern = (string) $candidate['source_url'];
					if (!$this->is_safe_regex($pattern)) {
						continue;
					}
					$compiled = '#' . str_replace('#', '\#', $pattern) . '#i';
					if (@preg_match($compiled, $path) === 1) {
						$row             = $candidate;
						$target_template = (string) $candidate['target_url'];
						$replaced        = @preg_replace($compiled, $target_template, $path);
						$resolved_target = is_string($replaced) ? $replaced : $target_template;
						break;
					}
				}
			}
		}

		if (!is_array($row)) {
			return;
		}

		$id   = (int) $row['id'];
		$code = (int) $row['status_code'];

		// Actualizar contador de hits de forma segura.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET hits = hits + 1, last_hit_at = %s WHERE id = %d",
				current_time('mysql'),
				$id
			)
		);

		// Códigos terminales sin destino (410 Gone / 451 Unavailable For Legal Reasons).
		if ($code === 410 || $code === 451) {
			status_header($code);
			nocache_headers();
			header('X-Robots-Tag: noindex, nofollow', true);
			wp_die(
				$code === 410
					? esc_html__('El contenido solicitado ha sido eliminado permanentemente (410 Gone).', 'adm-seo')
					: esc_html__('El contenido solicitado no está disponible por motivos legales (451).', 'adm-seo'),
				esc_html((string) $code),
				['response' => $code]
			);
		}

		$target_url = $this->resolve_target_url((string) $resolved_target);
		if ($target_url === '') {
			return;
		}

		// Evitar bucle hacia la misma URL.
		$target_path = $this->normalize_path((string) wp_parse_url($target_url, PHP_URL_PATH));
		if ($target_path === $path && wp_parse_url($target_url, PHP_URL_HOST) === wp_parse_url(home_url('/'), PHP_URL_HOST)) {
			return;
		}

		wp_redirect($target_url, in_array($code, [301, 302, 307], true) ? $code : 301, 'ADM SEO');
		exit;
	}

	/**
	 * Auto-crea una redirección 301 cuando cambia el slug de un contenido publicado.
	 */
	public function handle_slug_change(int $post_id, WP_Post $post_after, WP_Post $post_before): void {
		if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
			return;
		}

		if ($post_before->post_status !== 'publish' || $post_after->post_status !== 'publish') {
			return;
		}

		if ($post_before->post_name === $post_after->post_name || $post_before->post_name === '') {
			return;
		}

		$pt_obj = get_post_type_object($post_after->post_type);
		if (!$pt_obj || !$pt_obj->public) {
			return;
		}

		$new_permalink = get_permalink($post_after);
		if (!is_string($new_permalink) || $new_permalink === '') {
			return;
		}

		$new_path = $this->normalize_path((string) wp_parse_url($new_permalink, PHP_URL_PATH));
		$old_path = str_replace('/' . $post_after->post_name, '/' . $post_before->post_name, $new_path);

		if ($old_path === '' || $old_path === $new_path) {
			return;
		}

		$this->create(
			[
				'source_url'  => $old_path,
				'target_url'  => $new_path,
				'status_code' => 301,
				'is_regex'    => false,
				'is_active'   => true,
				'notes'       => sprintf('Auto-redirección por cambio de slug (Post #%d)', $post_id),
			]
		);
	}

	/**
	 * Lista redirecciones paginadas con búsqueda opcional.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_items(string $search = '', int $page = 1, int $per_page = 50): array {
		global $wpdb;
		$table    = Database::table('redirects');
		$page     = max(1, $page);
		$per_page = max(1, min(200, $per_page));
		$offset   = ($page - 1) * $per_page;

		if ($search !== '') {
			$like  = '%' . $wpdb->esc_like($search) . '%';
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table} WHERE source_url LIKE %s OR target_url LIKE %s OR notes LIKE %s",
					$like,
					$like,
					$like
				)
			);
			$items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE source_url LIKE %s OR target_url LIKE %s OR notes LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
					$like,
					$like,
					$like,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			$total = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table}");
			$items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d",
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}

		return [
			'items' => is_array($items) ? $items : [],
			'total' => $total,
		];
	}

	/**
	 * Crea o actualiza una regla de redirección validando Regex y URLs.
	 *
	 * @param array<string, mixed> $data Datos de la regla.
	 * @return array{ok: bool, id?: int, message: string}
	 */
	public function create(array $data): array {
		global $wpdb;
		$table = Database::table('redirects');

		$is_regex = !empty($data['is_regex']);
		$raw_src  = trim((string) ($data['source_url'] ?? ''));
		$source   = $is_regex ? sanitize_text_field($raw_src) : $this->normalize_path($raw_src);
		$code     = (int) ($data['status_code'] ?? 301);
		if (!in_array($code, self::ALLOWED_CODES, true)) {
			$code = 301;
		}

		if ($source === '') {
			return ['ok' => false, 'message' => 'La URL de origen es obligatoria.'];
		}

		if ($is_regex && !$this->is_safe_regex($source)) {
			return ['ok' => false, 'message' => 'La expresión regular no es válida o puede causar ReDoS.'];
		}

		$target = trim((string) ($data['target_url'] ?? ''));
		if (!in_array($code, [410, 451], true)) {
			$target = $this->sanitize_target($target);
			if ($target === '') {
				return ['ok' => false, 'message' => 'La URL de destino es obligatoria para códigos 301/302/307.'];
			}
		} else {
			$target = '';
		}

		$notes     = substr(sanitize_text_field((string) ($data['notes'] ?? '')), 0, 255);
		$is_active = isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1;
		$hash      = hash('sha256', $source);
		$id        = isset($data['id']) ? absint($data['id']) : 0;

		if ($id > 0) {
			$wpdb->update(
				$table,
				[
					'source_url'  => $source,
					'source_hash' => $hash,
					'target_url'  => $target,
					'status_code' => $code,
					'is_regex'    => $is_regex ? 1 : 0,
					'is_active'   => $is_active,
					'notes'       => $notes,
				],
				['id' => $id],
				['%s', '%s', '%s', '%d', '%d', '%d', '%s'],
				['%d']
			);
			return ['ok' => true, 'id' => $id, 'message' => 'Redirección actualizada.'];
		}

		// Evitar duplicado exacto.
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare("SELECT id FROM {$table} WHERE source_hash = %s AND is_regex = %d LIMIT 1", $hash, $is_regex ? 1 : 0)
		);
		if ($existing_id > 0) {
			return ['ok' => false, 'message' => 'Ya existe una redirección configurada para ese origen.'];
		}

		$inserted = $wpdb->insert(
			$table,
			[
				'source_url'  => $source,
				'source_hash' => $hash,
				'target_url'  => $target,
				'status_code' => $code,
				'is_regex'    => $is_regex ? 1 : 0,
				'is_active'   => $is_active,
				'notes'       => $notes,
			],
			['%s', '%s', '%s', '%d', '%d', '%d', '%s']
		);

		if ($inserted === false) {
			return ['ok' => false, 'message' => 'No se pudo guardar la redirección en la base de datos.'];
		}

		return ['ok' => true, 'id' => (int) $wpdb->insert_id, 'message' => 'Redirección creada correctamente.'];
	}

	/**
	 * Elimina una redirección por ID.
	 */
	public function delete(int $id): bool {
		global $wpdb;
		$table = Database::table('redirects');
		return (bool) $wpdb->delete($table, ['id' => $id], ['%d']);
	}

	/**
	 * Importa redirecciones desde CSV o JSON.
	 *
	 * @param string $format  csv | json.
	 * @param string $payload Contenido crudo.
	 * @return array{imported: int, skipped: int}
	 */
	public function import(string $format, string $payload): array {
		$imported = 0;
		$skipped  = 0;

		if ($format === 'json') {
			$decoded = json_decode($payload, true);
			if (is_array($decoded)) {
				foreach ($decoded as $row) {
					if (!is_array($row)) {
						$skipped++;
						continue;
					}
					$res = $this->create($row);
					$res['ok'] ? $imported++ : $skipped++;
				}
			}
			return ['imported' => $imported, 'skipped' => $skipped];
		}

		// CSV: source_url,target_url,status_code,is_regex,notes
		$lines = preg_split('/\r\n|\r|\n/', trim($payload)) ?: [];
		foreach ($lines as $idx => $line) {
			$cols = str_getcsv($line);
			if (count($cols) < 2) {
				continue;
			}
			if ($idx === 0 && strtolower(trim((string) $cols[0])) === 'source_url') {
				continue;
			}
			$res = $this->create(
				[
					'source_url'  => $cols[0] ?? '',
					'target_url'  => $cols[1] ?? '',
					'status_code' => isset($cols[2]) ? (int) $cols[2] : 301,
					'is_regex'    => !empty($cols[3]) && in_array(strtolower((string) $cols[3]), ['1', 'true', 'yes'], true),
					'notes'       => $cols[4] ?? '',
				]
			);
			$res['ok'] ? $imported++ : $skipped++;
		}

		return ['imported' => $imported, 'skipped' => $skipped];
	}

	/**
	 * Exporta todas las redirecciones en CSV o JSON.
	 */
	public function export(string $format): string {
		global $wpdb;
		$table = Database::table('redirects');
		$rows  = $wpdb->get_results(
			"SELECT source_url, target_url, status_code, is_regex, is_active, hits, notes FROM {$table} ORDER BY id ASC",
			ARRAY_A
		);
		$rows = is_array($rows) ? $rows : [];

		if ($format === 'json') {
			return (string) wp_json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}

		$out = ["source_url,target_url,status_code,is_regex,notes"];
		foreach ($rows as $r) {
			$out[] = sprintf(
				'"%s","%s",%d,%d,"%s"',
				str_replace('"', '""', (string) $r['source_url']),
				str_replace('"', '""', (string) $r['target_url']),
				(int) $r['status_code'],
				(int) $r['is_regex'],
				str_replace('"', '""', (string) $r['notes'])
			);
		}

		return implode("\n", $out);
	}

	/**
	 * Normaliza una ruta interna (sin dominio, con slash inicial, sin slash final salvo raíz).
	 */
	public function normalize_path(string $url): string {
		$trimmed = trim($url);
		if ($trimmed === '') {
			return '';
		}

		if (preg_match('#^https?://#i', $trimmed)) {
			$trimmed = (string) wp_parse_url($trimmed, PHP_URL_PATH);
		} else {
			$trimmed = (string) wp_parse_url($trimmed, PHP_URL_PATH);
		}

		$trimmed = '/' . ltrim($trimmed, '/');
		if ($trimmed !== '/') {
			$trimmed = rtrim($trimmed, '/');
		}

		return $trimmed;
	}

	/**
	 * Valida patrones Regex para prevenir vulnerabilidades ReDoS.
	 */
	public function is_safe_regex(string $pattern): bool {
		if ($pattern === '' || strlen($pattern) > 250) {
			return false;
		}

		// Rechazar cuantificadores anidados peligrosos tipo (a+)+, (.*)*, (.+){2,}.
		if (preg_match('/\([^)]*[\+\*][^)]*\)[\+\*\{]/', $pattern)) {
			return false;
		}

		$compiled = '#' . str_replace('#', '\#', $pattern) . '#i';
		return @preg_match($compiled, '') !== false;
	}

	private function sanitize_target(string $target): string {
		$target = trim($target);
		if ($target === '') {
			return '';
		}
		if (str_starts_with($target, '/')) {
			return '/' . ltrim(sanitize_text_field($target), '/');
		}
		return esc_url_raw($target);
	}

	private function resolve_target_url(string $target): string {
		if ($target === '') {
			return '';
		}
		if (str_starts_with($target, '/')) {
			return home_url($target);
		}
		return esc_url_raw($target);
	}
}
