<?php
/**
 * Actualizador nativo de ADM SEO conectado a GitHub vía info.json remoto.
 *
 * Engancha pre_set_site_transient_update_plugins y plugins_api, y añade el botón manual
 * "Buscar actualizaciones" en Plugins -> Plugins instalados y en el panel de Sistema.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class GitHubUpdater {
	private const CACHE_KEY   = 'admseo_github_update_info';
	private const CACHE_TTL   = 12 * HOUR_IN_SECONDS;
	private const DEFAULT_URL = 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/adm-seo/info.json';

	/**
	 * Registra hooks de actualización, modal de changelog y enlace manual en Plugins instalados.
	 */
	public function register(): void {
		add_filter('pre_set_site_transient_update_plugins', [$this, 'inject_update']);
		add_filter('plugins_api', [$this, 'plugin_info_modal'], 20, 3);
		add_filter('plugin_row_meta', [$this, 'add_check_update_link'], 10, 2);
		add_action('admin_post_admseo_check_updates', [$this, 'handle_manual_check_redirect']);
		add_action('admin_notices', [$this, 'render_manual_check_notice']);
	}

	/**
	 * Devuelve la URL del archivo info.json (configurable mediante constante o filtro).
	 */
	public function get_info_url(): string {
		$url = defined('ADMSEO_UPDATE_INFO_URL') ? (string) ADMSEO_UPDATE_INFO_URL : self::DEFAULT_URL;
		return (string) apply_filters('admseo_update_info_url', $url);
	}

	/**
	 * Obtiene y cachea el JSON remoto de versión desde GitHub.
	 *
	 * @param bool $force Si true ignora la caché y consulta al instante.
	 * @return array<string, mixed>|null
	 */
	public function fetch_remote_info(bool $force = false): ?array {
		if (!$force) {
			$cached = get_transient(self::CACHE_KEY);
			if (is_array($cached)) {
				return $cached;
			}
		}

		$url = $this->get_info_url();
		if (!wp_http_validate_url($url)) {
			return null;
		}

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 10,
				'headers' => [
					'Accept' => 'application/json',
				],
			]
		);

		if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
			return null;
		}

		$data = json_decode((string) wp_remote_retrieve_body($response), true);
		if (!is_array($data) || empty($data['version']) || empty($data['download_url'])) {
			return null;
		}

		set_transient(self::CACHE_KEY, $data, self::CACHE_TTL);
		return $data;
	}

	/**
	 * Limpia cachés, consulta info.json al instante y devuelve el resultado estructurado.
	 *
	 * @return array{ok: bool, has_update: bool, current_version: string, latest_version: string, message: string}
	 */
	public function force_check(): array {
		delete_transient(self::CACHE_KEY);
		delete_site_transient('update_plugins');

		$remote = $this->fetch_remote_info(true);
		if ($remote === null) {
			return [
				'ok'              => false,
				'has_update'      => false,
				'current_version' => ADMSEO_VERSION,
				'latest_version'  => ADMSEO_VERSION,
				'message'         => 'No se pudo consultar info.json en GitHub. Verifica la URL o la conexión del servidor.',
			];
		}

		$latest     = sanitize_text_field((string) $remote['version']);
		$has_update = version_compare($latest, ADMSEO_VERSION, '>');

		// Forzar recálculo nativo de WordPress.
		wp_update_plugins();

		return [
			'ok'              => true,
			'has_update'      => $has_update,
			'current_version' => ADMSEO_VERSION,
			'latest_version'  => $latest,
			'message'         => $has_update
				? sprintf('¡Nueva versión disponible: v%s! Ya puedes actualizar desde Plugins instalados.', $latest)
				: sprintf('ADM SEO está actualizado en su última versión (v%s).', ADMSEO_VERSION),
		];
	}

	/**
	 * Inyecta la actualización disponible en el transient update_plugins de WordPress.
	 *
	 * @param mixed $transient Objeto transient.
	 * @return mixed
	 */
	public function inject_update(mixed $transient): mixed {
		if (!is_object($transient) || empty($transient->checked)) {
			return $transient;
		}

		$remote = $this->fetch_remote_info(false);
		if ($remote === null) {
			return $transient;
		}

		$latest = (string) $remote['version'];
		if (version_compare($latest, ADMSEO_VERSION, '>')) {
			$item              = new \stdClass();
			$item->slug        = 'adm-seo';
			$item->plugin      = ADMSEO_BASENAME;
			$item->new_version = $latest;
			$item->url         = esc_url_raw((string) ($remote['homepage'] ?? 'https://github.com/AbelDM/ADM-SEO'));
			$item->package     = esc_url_raw((string) $remote['download_url']);
			$item->tested      = sanitize_text_field((string) ($remote['tested'] ?? ''));
			$item->requires    = sanitize_text_field((string) ($remote['requires'] ?? ADMSEO_MIN_WP));
			$item->requires_php = sanitize_text_field((string) ($remote['requires_php'] ?? ADMSEO_MIN_PHP));

			$transient->response[ADMSEO_BASENAME] = $item;
		}

		return $transient;
	}

	/**
	 * Muestra el modal nativo de WordPress con detalles de versión y changelog.
	 *
	 * @param mixed  $result Resultado previo.
	 * @param string $action Acción solicitada.
	 * @param object $args   Argumentos.
	 * @return mixed
	 */
	public function plugin_info_modal(mixed $result, string $action, object $args): mixed {
		if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== 'adm-seo') {
			return $result;
		}

		$remote = $this->fetch_remote_info(false);
		if ($remote === null) {
			return $result;
		}

		$info                = new \stdClass();
		$info->name          = sanitize_text_field((string) ($remote['name'] ?? 'ADM SEO'));
		$info->slug          = 'adm-seo';
		$info->version       = sanitize_text_field((string) $remote['version']);
		$info->author        = '<a href="https://wa.me/51994447715">Abel Daza</a>';
		$info->homepage      = esc_url_raw((string) ($remote['homepage'] ?? 'https://github.com/AbelDM/ADM-SEO'));
		$info->requires      = sanitize_text_field((string) ($remote['requires'] ?? ADMSEO_MIN_WP));
		$info->tested        = sanitize_text_field((string) ($remote['tested'] ?? ''));
		$info->requires_php  = sanitize_text_field((string) ($remote['requires_php'] ?? ADMSEO_MIN_PHP));
		$info->last_updated  = sanitize_text_field((string) ($remote['last_updated'] ?? ''));
		$info->download_link = esc_url_raw((string) $remote['download_url']);
		$info->sections      = [
			'description' => wp_kses_post((string) ($remote['sections']['description'] ?? 'ADM SEO — Plugin SEO técnico y GEO ultraligero.')),
			'changelog'   => wp_kses_post((string) ($remote['sections']['changelog'] ?? '')),
		];

		return $info;
	}

	/**
	 * Añade el enlace manual "Buscar actualizaciones" en la fila del plugin.
	 *
	 * @param array<int, string> $links Enlaces actuales.
	 * @param string             $file  Archivo del plugin.
	 * @return array<int, string>
	 */
	public function add_check_update_link(array $links, string $file): array {
		if ($file !== ADMSEO_BASENAME || !current_user_can('update_plugins')) {
			return $links;
		}

		$url = wp_nonce_url(
			admin_url('admin-post.php?action=admseo_check_updates'),
			'admseo_check_updates_nonce'
		);

		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url($url),
			esc_html__('Buscar actualizaciones', 'adm-seo')
		);

		return $links;
	}

	/**
	 * Procesa el clic en "Buscar actualizaciones" desde Plugins instalados.
	 */
	public function handle_manual_check_redirect(): void {
		if (!current_user_can('update_plugins')) {
			wp_die(esc_html__('Permisos insuficientes.', 'adm-seo'));
		}

		check_admin_referer('admseo_check_updates_nonce');

		$result = $this->force_check();
		set_transient('admseo_update_notice_' . get_current_user_id(), $result, 60);

		wp_safe_redirect(admin_url('plugins.php'));
		exit;
	}

	/**
	 * Muestra la notificación de resultado tras buscar actualizaciones manualmente.
	 */
	public function render_manual_check_notice(): void {
		$key    = 'admseo_update_notice_' . get_current_user_id();
		$notice = get_transient($key);
		if (!is_array($notice)) {
			return;
		}

		delete_transient($key);

		$class = !$notice['ok']
			? 'notice-error'
			: ($notice['has_update'] ? 'notice-warning' : 'notice-success');

		printf(
			'<div class="notice %1$s is-dismissible"><p><strong>ADM SEO:</strong> %2$s</p></div>',
			esc_attr($class),
			esc_html((string) $notice['message'])
		);
	}
}
