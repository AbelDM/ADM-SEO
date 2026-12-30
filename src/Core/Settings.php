<?php
/**
 * Gestión centralizada de ajustes, valores por defecto, sanitización y cifrado AES-256-CBC.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class Settings {
	/**
	 * Nombre de la opción principal en wp_options.
	 */
	public const OPTION_NAME = 'admseo_settings';

	/**
	 * Caché en memoria durante el ciclo de la petición.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Devuelve el esquema de valores por defecto (sin datos falsos ni hardcoded de terceros).
	 *
	 * @return array<string, mixed>
	 */
	public function get_defaults(): array {
		return [
			'ui'         => [
				'mode'             => 'basic', // basic | advanced
				'theme'            => 'light', // light | dark
				'wizard_completed' => false,
			],
			'site'       => [
				'type'       => 'organization', // organization | person | blog | ecommerce | news | portfolio
				'brand_name' => '',
				'logo_url'   => '',
				'separator'  => '-',
			],
			'modules'    => [
				'meta_social'   => true,
				'analyzer'      => true,
				'geo_ai'        => true,
				'schema'        => true,
				'sitemaps'      => true,
				'redirects_404' => true,
				'content_audit' => true,
				'ai_byok'       => false,
				'breadcrumbs'   => true,
			],
			'titles'     => [
				'home_title'       => '%%sitename%% %%sep%% %%sitedesc%%',
				'home_description' => '',
				'post_title'       => '%%title%% %%sep%% %%sitename%%',
				'post_description' => '%%excerpt%%',
				'page_title'       => '%%title%% %%sep%% %%sitename%%',
				'page_description' => '%%excerpt%%',
				'archive_title'    => '%%title%% %%page%% %%sep%% %%sitename%%',
				'search_title'     => 'Resultados de búsqueda %%sep%% %%sitename%%',
				'noindex_search'   => true,
				'noindex_archives' => false,
				'noindex_tags'     => false,
				'noindex_author'   => false,
			],
			'social'     => [
				'enable_og'         => true,
				'enable_twitter'    => true,
				'enable_slack'      => true,
				'default_image'     => '',
				'twitter_card_type' => 'summary_large_image',
				'twitter_site'      => '',
			],
			'head'       => [
				'disable_on_conflict' => true,
				'remove_shortlink'    => true,
				'remove_wlwmanifest'  => true,
				'remove_rsd_link'     => true,
				'remove_generator'    => true,
			],
			'sitemaps'   => [
				'enabled'        => true,
				'items_per_page' => 1000,
				'include_images' => true,
				'enable_video'   => true,
				'enable_news'    => false,
				'news_name'      => '',
			],
			'geo'        => [
				'enable_llms_txt'  => true,
				'llms_intro'       => '',
				'schema_aggregate' => true,
				'blocked_ai_bots'  => [
					'GPTBot'             => false,
					'OAI-SearchBot'      => false,
					'ChatGPT-User'       => false,
					'ClaudeBot'          => false,
					'anthropic-ai'       => false,
					'Google-Extended'    => false,
					'CCBot'              => false,
					'PerplexityBot'      => false,
					'Bytespider'         => false,
					'Meta-ExternalAgent' => false,
					'Applebot-Extended'  => false,
				],
			],
			'technical'  => [
				'indexnow_enabled'    => false,
				'indexnow_key'        => '',
				'redirect_attachment' => true,
				'breadcrumb_sep'      => '›',
				'breadcrumb_home'     => 'Inicio',
			],
			'redirects'  => [
				'auto_slug_redirect' => true,
				'enable_404_monitor' => true,
				'log_404_limit'      => 500,
			],
			'schema'     => [
				'default_article_type' => 'Article', // Article | NewsArticle | BlogPosting
				'enable_search_action' => true,
				'local_business'       => [
					'enabled'   => false,
					'type'      => 'LocalBusiness',
					'locations' => [], // [{name, street, city, region, postal_code, country, phone, hours}]
				],
			],
			'image_seo'  => [
				'auto_alt'        => true,
				'auto_title'      => false,
				'alt_template'    => '%%posttitle%% - %%filename%%',
				'title_template'  => '%%filename%%',
			],
			'audit'      => [
				'stale_days' => 180,
			],
			'ai'         => [
				'provider'        => 'gemini', // gemini | openai | groq | custom
				'endpoint'        => '',
				'model'           => '',
				'api_key_enc'     => '',
				'language'        => 'es',
			],
			'whitelabel' => [
				'enabled'     => false,
				'plugin_name' => '',
				'logo_url'    => '',
			],
			'system'     => [
				'delete_data_on_uninstall' => false,
			],
		];
	}

	/**
	 * Obtiene todos los ajustes combinados recursivamente con los valores por defecto.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ($this->cache !== null) {
			return $this->cache;
		}

		$saved = get_option(self::OPTION_NAME, []);
		if (!is_array($saved)) {
			$saved = [];
		}

		$this->cache = $this->deep_merge($this->get_defaults(), $saved);
		return $this->cache;
	}

	/**
	 * Obtiene un valor por ruta de puntos (ej: "ui.mode", "titles.post_title").
	 *
	 * @param string $path    Ruta separada por puntos.
	 * @param mixed  $default Valor alternativo si no existe.
	 * @return mixed
	 */
	public function get(string $path, mixed $default = null): mixed {
		$data = $this->all();
		$keys = explode('.', $path);

		foreach ($keys as $key) {
			if (!is_array($data) || !array_key_exists($key, $data)) {
				return $default;
			}
			$data = $data[$key];
		}

		return $data;
	}

	/**
	 * Verifica si un módulo está activo.
	 *
	 * @param string $module Clave del módulo.
	 */
	public function is_module_enabled(string $module): bool {
		return (bool) $this->get('modules.' . $module, false);
	}

	/**
	 * Actualiza parcialmente o totalmente los ajustes tras sanitizar estrictamente.
	 *
	 * @param array<string, mixed> $input Datos entrantes.
	 * @return array<string, mixed> Ajustes guardados.
	 */
	public function update(array $input): array {
		$current   = $this->all();
		$merged    = $this->deep_merge($current, $input);
		$sanitized = $this->sanitize($merged);

		update_option(self::OPTION_NAME, $sanitized, true);
		$this->cache = $sanitized;

		return $sanitized;
	}

	/**
	 * Inicializa los ajustes si no existen aún en wp_options.
	 */
	public function initialize_defaults(): void {
		if (get_option(self::OPTION_NAME, null) === null) {
			add_option(self::OPTION_NAME, $this->get_defaults(), '', 'yes');
		}
		$this->cache = null;
	}

	/**
	 * Sanitización estricta campo por campo.
	 *
	 * @param array<string, mixed> $raw Datos sin sanitizar.
	 * @return array<string, mixed>
	 */
	public function sanitize(array $raw): array {
		$defaults = $this->get_defaults();
		$clean    = $defaults;

		// UI.
		$ui_mode     = (string) ($raw['ui']['mode'] ?? $defaults['ui']['mode']);
		$ui_theme    = (string) ($raw['ui']['theme'] ?? $defaults['ui']['theme']);
		$clean['ui'] = [
			'mode'             => in_array($ui_mode, ['basic', 'advanced'], true) ? $ui_mode : 'basic',
			'theme'            => in_array($ui_theme, ['light', 'dark'], true) ? $ui_theme : 'light',
			'wizard_completed' => !empty($raw['ui']['wizard_completed']),
		];

		// Site.
		$allowed_types = ['organization', 'person', 'blog', 'ecommerce', 'news', 'portfolio'];
		$site_type     = (string) ($raw['site']['type'] ?? $defaults['site']['type']);
		$allowed_seps  = ['-', '|', '·', '•', '—', '–', '/', '»', '›'];
		$separator     = (string) ($raw['site']['separator'] ?? $defaults['site']['separator']);
		$clean['site'] = [
			'type'       => in_array($site_type, $allowed_types, true) ? $site_type : 'organization',
			'brand_name' => sanitize_text_field((string) ($raw['site']['brand_name'] ?? '')),
			'logo_url'   => esc_url_raw((string) ($raw['site']['logo_url'] ?? '')),
			'separator'  => in_array($separator, $allowed_seps, true) ? $separator : '-',
		];

		// Modules.
		foreach ($defaults['modules'] as $mod_key => $mod_default) {
			$clean['modules'][$mod_key] = isset($raw['modules'][$mod_key])
				? (bool) $raw['modules'][$mod_key]
				: (bool) $mod_default;
		}

		// Titles & Meta templates.
		$title_fields = [
			'home_title',
			'home_description',
			'post_title',
			'post_description',
			'page_title',
			'page_description',
			'archive_title',
			'search_title',
		];
		foreach ($title_fields as $field) {
			$clean['titles'][$field] = sanitize_text_field((string) ($raw['titles'][$field] ?? $defaults['titles'][$field]));
		}
		foreach (['noindex_search', 'noindex_archives', 'noindex_tags', 'noindex_author'] as $bool_field) {
			$clean['titles'][$bool_field] = !empty($raw['titles'][$bool_field]);
		}

		// Social.
		$card_type      = (string) ($raw['social']['twitter_card_type'] ?? $defaults['social']['twitter_card_type']);
		$twitter_handle = ltrim(sanitize_text_field((string) ($raw['social']['twitter_site'] ?? '')), '@');
		$clean['social'] = [
			'enable_og'         => !empty($raw['social']['enable_og']),
			'enable_twitter'    => !empty($raw['social']['enable_twitter']),
			'enable_slack'      => !empty($raw['social']['enable_slack']),
			'default_image'     => esc_url_raw((string) ($raw['social']['default_image'] ?? '')),
			'twitter_card_type' => in_array($card_type, ['summary_large_image', 'summary'], true) ? $card_type : 'summary_large_image',
			'twitter_site'      => preg_replace('/[^A-Za-z0-9_]/', '', $twitter_handle) ?? '',
		];

		// Head cleanup.
		foreach (['disable_on_conflict', 'remove_shortlink', 'remove_wlwmanifest', 'remove_rsd_link', 'remove_generator'] as $head_key) {
			$clean['head'][$head_key] = !empty($raw['head'][$head_key]);
		}

		// Sitemaps.
		$items_per_page    = max(50, min(5000, absint($raw['sitemaps']['items_per_page'] ?? 1000)));
		$clean['sitemaps'] = [
			'enabled'        => !empty($raw['sitemaps']['enabled']),
			'items_per_page' => $items_per_page,
			'include_images' => !empty($raw['sitemaps']['include_images']),
			'enable_video'   => !empty($raw['sitemaps']['enable_video']),
			'enable_news'    => !empty($raw['sitemaps']['enable_news']),
			'news_name'      => sanitize_text_field((string) ($raw['sitemaps']['news_name'] ?? '')),
		];

		// GEO / AI.
		$clean_bots = [];
		foreach ($defaults['geo']['blocked_ai_bots'] as $bot => $bot_default) {
			$clean_bots[$bot] = !empty($raw['geo']['blocked_ai_bots'][$bot]);
		}
		$clean['geo'] = [
			'enable_llms_txt'  => !empty($raw['geo']['enable_llms_txt']),
			'llms_intro'       => sanitize_textarea_field((string) ($raw['geo']['llms_intro'] ?? '')),
			'schema_aggregate' => !empty($raw['geo']['schema_aggregate']),
			'blocked_ai_bots'  => $clean_bots,
		];

		// Technical (IndexNow, Attachments, Breadcrumbs).
		$indexnow_key       = preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($raw['technical']['indexnow_key'] ?? '')) ?? '';
		$clean['technical'] = [
			'indexnow_enabled'    => !empty($raw['technical']['indexnow_enabled']),
			'indexnow_key'        => substr($indexnow_key, 0, 64),
			'redirect_attachment' => !empty($raw['technical']['redirect_attachment']),
			'breadcrumb_sep'      => sanitize_text_field((string) ($raw['technical']['breadcrumb_sep'] ?? '›')) ?: '›',
			'breadcrumb_home'     => sanitize_text_field((string) ($raw['technical']['breadcrumb_home'] ?? 'Inicio')) ?: 'Inicio',
		];

		// Redirects & 404.
		$clean['redirects'] = [
			'auto_slug_redirect' => !empty($raw['redirects']['auto_slug_redirect']),
			'enable_404_monitor' => !empty($raw['redirects']['enable_404_monitor']),
			'log_404_limit'      => max(50, min(5000, absint($raw['redirects']['log_404_limit'] ?? 500))),
		];

		// Schema.
		$article_type = (string) ($raw['schema']['default_article_type'] ?? 'Article');
		$locations    = [];
		if (isset($raw['schema']['local_business']['locations']) && is_array($raw['schema']['local_business']['locations'])) {
			foreach ($raw['schema']['local_business']['locations'] as $loc) {
				if (!is_array($loc)) {
					continue;
				}
				$loc_name = sanitize_text_field((string) ($loc['name'] ?? ''));
				if ($loc_name === '') {
					continue;
				}
				$locations[] = [
					'name'        => $loc_name,
					'street'      => sanitize_text_field((string) ($loc['street'] ?? '')),
					'city'        => sanitize_text_field((string) ($loc['city'] ?? '')),
					'region'      => sanitize_text_field((string) ($loc['region'] ?? '')),
					'postal_code' => sanitize_text_field((string) ($loc['postal_code'] ?? '')),
					'country'     => strtoupper(substr(sanitize_text_field((string) ($loc['country'] ?? '')), 0, 2)),
					'phone'       => sanitize_text_field((string) ($loc['phone'] ?? '')),
					'hours'       => sanitize_text_field((string) ($loc['hours'] ?? '')),
				];
			}
		}

		$clean['schema'] = [
			'default_article_type' => in_array($article_type, ['Article', 'NewsArticle', 'BlogPosting'], true) ? $article_type : 'Article',
			'enable_search_action' => !empty($raw['schema']['enable_search_action']),
			'local_business'       => [
				'enabled'   => !empty($raw['schema']['local_business']['enabled']),
				'type'      => sanitize_text_field((string) ($raw['schema']['local_business']['type'] ?? 'LocalBusiness')) ?: 'LocalBusiness',
				'locations' => $locations,
			],
		];

		// Image SEO.
		$clean['image_seo'] = [
			'auto_alt'       => !empty($raw['image_seo']['auto_alt']),
			'auto_title'     => !empty($raw['image_seo']['auto_title']),
			'alt_template'   => sanitize_text_field((string) ($raw['image_seo']['alt_template'] ?? $defaults['image_seo']['alt_template'])),
			'title_template' => sanitize_text_field((string) ($raw['image_seo']['title_template'] ?? $defaults['image_seo']['title_template'])),
		];

		// Audit.
		$clean['audit'] = [
			'stale_days' => max(30, min(1095, absint($raw['audit']['stale_days'] ?? 180))),
		];

		// AI (BYOK) — nunca sobrescribir api_key_enc con texto vacío accidental.
		$provider    = (string) ($raw['ai']['provider'] ?? 'gemini');
		$allowed_prv = ['gemini', 'openai', 'groq', 'custom'];
		$clean['ai'] = [
			'provider'    => in_array($provider, $allowed_prv, true) ? $provider : 'gemini',
			'endpoint'    => esc_url_raw((string) ($raw['ai']['endpoint'] ?? '')),
			'model'       => sanitize_text_field((string) ($raw['ai']['model'] ?? '')),
			'api_key_enc' => is_string($raw['ai']['api_key_enc'] ?? null) ? (string) $raw['ai']['api_key_enc'] : '',
			'language'    => sanitize_key((string) ($raw['ai']['language'] ?? 'es')) ?: 'es',
		];

		// White-Label.
		$clean['whitelabel'] = [
			'enabled'     => !empty($raw['whitelabel']['enabled']),
			'plugin_name' => sanitize_text_field((string) ($raw['whitelabel']['plugin_name'] ?? '')),
			'logo_url'    => esc_url_raw((string) ($raw['whitelabel']['logo_url'] ?? '')),
		];

		// System.
		$clean['system'] = [
			'delete_data_on_uninstall' => !empty($raw['system']['delete_data_on_uninstall']),
		];

		return $clean;
	}

	/**
	 * Devuelve el nombre visible del plugin (respetando White-Label si está activo).
	 */
	public function get_brand_label(): string {
		if ((bool) $this->get('whitelabel.enabled', false)) {
			$custom = trim((string) $this->get('whitelabel.plugin_name', ''));
			if ($custom !== '') {
				return $custom;
			}
		}

		return 'ADM SEO';
	}

	/**
	 * Cifra un secreto (ej. API Key de IA) usando AES-256-CBC con los salts de WordPress.
	 *
	 * @param string $plaintext Texto plano.
	 */
	public static function encrypt_secret(string $plaintext): string {
		if ($plaintext === '' || !function_exists('openssl_encrypt')) {
			return '';
		}

		$key    = hash('sha256', self::get_crypto_salt(), true);
		$iv_len = openssl_cipher_iv_length('AES-256-CBC');
		if ($iv_len === false || $iv_len <= 0) {
			return '';
		}

		$iv         = random_bytes($iv_len);
		$ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

		if ($ciphertext === false) {
			return '';
		}

		return base64_encode($iv . $ciphertext);
	}

	/**
	 * Descifra un secreto cifrado con encrypt_secret().
	 *
	 * @param string $encoded Cadena base64 cifrada.
	 */
	public static function decrypt_secret(string $encoded): string {
		if ($encoded === '' || !function_exists('openssl_decrypt')) {
			return '';
		}

		$raw = base64_decode($encoded, true);
		if ($raw === false) {
			return '';
		}

		$iv_len = openssl_cipher_iv_length('AES-256-CBC');
		if ($iv_len === false || strlen($raw) <= $iv_len) {
			return '';
		}

		$iv         = substr($raw, 0, $iv_len);
		$ciphertext = substr($raw, $iv_len);
		$key        = hash('sha256', self::get_crypto_salt(), true);
		$decrypted  = openssl_decrypt($ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

		return $decrypted !== false ? $decrypted : '';
	}

	/**
	 * Construye la llave derivada desde AUTH_KEY y SECURE_AUTH_KEY.
	 */
	private static function get_crypto_salt(): string {
		$auth        = defined('AUTH_KEY') ? (string) AUTH_KEY : '';
		$secure_auth = defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '';
		return $auth . '|' . $secure_auth . '|admseo_v1';
	}

	/**
	 * Fusión recursiva preservando listas indexadas (ej. sedes LocalBusiness).
	 *
	 * @param array<string, mixed> $base     Base.
	 * @param array<string, mixed> $override Sobrescritura.
	 * @return array<string, mixed>
	 */
	private function deep_merge(array $base, array $override): array {
		foreach ($override as $key => $value) {
			if (
				is_array($value)
				&& isset($base[$key])
				&& is_array($base[$key])
				&& !array_is_list($value)
			) {
				$base[$key] = $this->deep_merge($base[$key], $value);
			} else {
				$base[$key] = $value;
			}
		}

		return $base;
	}
}
