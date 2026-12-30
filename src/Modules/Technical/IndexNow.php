<?php
/**
 * Integración nativa con IndexNow (Bing, Yandex, Seznam, Naver).
 *
 * Genera y sirve la clave de verificación /{key}.txt y envía URLs al publicar/actualizar.
 *
 * @package AdmSeo\Modules\Technical
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Technical;

use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class IndexNow {
	private const ENDPOINT = 'https://api.indexnow.org/indexnow';

	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra los hooks de verificación de clave y envío automático.
	 */
	public function register(): void {
		if (!(bool) $this->settings->get('technical.indexnow_enabled', false)) {
			return;
		}

		$this->ensure_api_key();

		add_action('template_redirect', [$this, 'serve_key_file'], 1);
		add_action('transition_post_status', [$this, 'on_post_status_change'], 10, 3);
	}

	/**
	 * Garantiza que exista una clave criptográficamente segura de 32 caracteres hex.
	 */
	public function ensure_api_key(): string {
		$key = trim((string) $this->settings->get('technical.indexnow_key', ''));
		if (strlen($key) >= 16) {
			return $key;
		}

		$generated = bin2hex(random_bytes(16));
		$this->settings->update(
			[
				'technical' => [
					'indexnow_key' => $generated,
				],
			]
		);

		return $generated;
	}

	/**
	 * Sirve dinámicamente /{key}.txt para verificación de propiedad de IndexNow.
	 */
	public function serve_key_file(): void {
		$key = trim((string) $this->settings->get('technical.indexnow_key', ''));
		if ($key === '') {
			return;
		}

		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
		$path        = trim((string) wp_parse_url($request_uri, PHP_URL_PATH), '/');

		if ($path !== $key . '.txt') {
			return;
		}

		status_header(200);
		header('Content-Type: text/plain; charset=UTF-8');
		echo esc_html($key);
		exit;
	}

	/**
	 * Envía automáticamente la URL a IndexNow al publicar o actualizar contenido público.
	 *
	 * @param string  $new_status Nuevo estado.
	 * @param string  $old_status Estado anterior.
	 * @param WP_Post $post       Objeto post.
	 */
	public function on_post_status_change(string $new_status, string $old_status, WP_Post $post): void {
		if ($new_status !== 'publish' && $old_status !== 'publish') {
			return;
		}

		if (wp_is_post_revision($post->ID) || wp_is_post_autosave($post->ID)) {
			return;
		}

		$post_type_obj = get_post_type_object($post->post_type);
		if (!$post_type_obj || !$post_type_obj->public || $post->post_type === 'attachment') {
			return;
		}

		if ((bool) get_post_meta($post->ID, '_admseo_noindex', true)) {
			return;
		}

		$url = get_permalink($post);
		if (is_string($url) && $url !== '') {
			$this->submit_urls([$url]);
		}
	}

	/**
	 * Envía un lote de URLs a la API de IndexNow.
	 *
	 * @param array<int, string> $urls Lista de URLs absolutas del sitio.
	 * @return array{ok: bool, code: int, message: string}
	 */
	public function submit_urls(array $urls): array {
		$key  = $this->ensure_api_key();
		$host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);

		$clean_urls = [];
		foreach ($urls as $u) {
			$sanitized = esc_url_raw(trim($u));
			if ($sanitized !== '' && wp_parse_url($sanitized, PHP_URL_HOST) === $host) {
				$clean_urls[] = $sanitized;
			}
		}

		if (empty($clean_urls) || $host === '') {
			return [
				'ok'      => false,
				'code'    => 400,
				'message' => 'No hay URLs válidas pertenecientes a este dominio para enviar.',
			];
		}

		$body = wp_json_encode(
			[
				'host'        => $host,
				'key'         => $key,
				'keyLocation' => home_url('/' . $key . '.txt'),
				'urlList'     => array_values(array_unique($clean_urls)),
			]
		);

		$response = wp_remote_post(
			self::ENDPOINT,
			[
				'timeout' => 8,
				'headers' => [
					'Content-Type' => 'application/json; charset=utf-8',
				],
				'body'    => is_string($body) ? $body : '',
			]
		);

		if (is_wp_error($response)) {
			$result = [
				'ok'      => false,
				'code'    => 0,
				'message' => $response->get_error_message(),
			];
		} else {
			$code = (int) wp_remote_retrieve_response_code($response);
			$ok   = in_array($code, [200, 202], true);
			$result = [
				'ok'      => $ok,
				'code'    => $code,
				'message' => $ok
					? 'URLs enviadas correctamente a IndexNow.'
					: sprintf('IndexNow respondió con HTTP %d.', $code),
			];
		}

		update_option(
			'admseo_indexnow_last_log',
			[
				'time'    => current_time('mysql'),
				'ok'      => $result['ok'],
				'code'    => $result['code'],
				'message' => $result['message'],
				'count'   => count($clean_urls),
			],
			false
		);

		return $result;
	}
}
