<?php
/**
 * Importador en 1 clic desde Yoast SEO / Premium y Rank Math SEO.
 *
 * Migra metadatos de posts, palabras clave, contenido pilar y redirecciones sin sobrescribir
 * datos existentes de ADM SEO salvo que se solicite explícitamente.
 *
 * @package AdmSeo\Modules\Migration
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Migration;

use AdmSeo\Modules\Redirects\RedirectManager;

if (!defined('ABSPATH')) {
	exit;
}

final class Importer {
	public function __construct(
		private readonly RedirectManager $redirects
	) {}

	/**
	 * Importa metadatos y redirecciones desde Yoast SEO / Yoast SEO Premium.
	 *
	 * @param bool $overwrite Sobrescribir metadatos existentes de ADM SEO.
	 * @return array{ok: bool, posts_migrated: int, redirects_migrated: int, message: string}
	 */
	public function import_yoast(bool $overwrite = false): array {
		global $wpdb;

		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like('_yoast_wpseo_') . '%'
			)
		);

		$posts_migrated = 0;

		if (is_array($post_ids)) {
			$simple_map = [
				'_yoast_wpseo_title'                 => '_admseo_title',
				'_yoast_wpseo_metadesc'              => '_admseo_description',
				'_yoast_wpseo_canonical'             => '_admseo_canonical',
				'_yoast_wpseo_opengraph-title'       => '_admseo_og_title',
				'_yoast_wpseo_opengraph-description' => '_admseo_og_description',
				'_yoast_wpseo_opengraph-image'       => '_admseo_og_image',
			];

			foreach ($post_ids as $raw_id) {
				$post_id = (int) $raw_id;
				if ($post_id <= 0) {
					continue;
				}
				$changed = false;

				foreach ($simple_map as $src_key => $dst_key) {
					$val = trim((string) get_post_meta($post_id, $src_key, true));
					if ($val === '') {
						continue;
					}
					if (!$overwrite && trim((string) get_post_meta($post_id, $dst_key, true)) !== '') {
						continue;
					}
					$clean = str_contains($dst_key, 'canonical') || str_contains($dst_key, 'image')
						? esc_url_raw($val)
						: sanitize_text_field($val);
					if ($clean !== '') {
						update_post_meta($post_id, $dst_key, $clean);
						$changed = true;
					}
				}

				if ((string) get_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', true) === '1') {
					update_post_meta($post_id, '_admseo_noindex', '1');
					$changed = true;
				}
				if ((string) get_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', true) === '1') {
					update_post_meta($post_id, '_admseo_nofollow', '1');
					$changed = true;
				}
				if ((string) get_post_meta($post_id, '_yoast_wpseo_is_cornerstone', true) === '1') {
					update_post_meta($post_id, '_admseo_cornerstone', '1');
					$changed = true;
				}

				// Keywords principales + secundarias de Yoast Premium.
				$keywords = [];
				$focus_kw = trim((string) get_post_meta($post_id, '_yoast_wpseo_focuskw', true));
				if ($focus_kw !== '') {
					$keywords[] = [
						'keyword'  => sanitize_text_field($focus_kw),
						'synonyms' => sanitize_text_field((string) get_post_meta($post_id, '_yoast_wpseo_keywordsynonyms', true)),
					];
				}
				$extra_raw = (string) get_post_meta($post_id, '_yoast_wpseo_focuskeywords', true);
				if ($extra_raw !== '') {
					$decoded = json_decode($extra_raw, true);
					if (is_array($decoded)) {
						foreach ($decoded as $ek) {
							if (is_array($ek) && !empty($ek['keyword'])) {
								$keywords[] = [
									'keyword'  => sanitize_text_field((string) $ek['keyword']),
									'synonyms' => sanitize_text_field((string) ($ek['synonyms'] ?? '')),
								];
							}
						}
					}
				}
				if (!empty($keywords) && ($overwrite || get_post_meta($post_id, '_admseo_keywords', true) === '')) {
					update_post_meta($post_id, '_admseo_keywords', wp_json_encode($keywords, JSON_UNESCAPED_UNICODE));
					$changed = true;
				}

				if ($changed) {
					$posts_migrated++;
				}
			}
		}

		// Redirecciones de Yoast SEO Premium (wpseo-premium-redirects-base).
		$redirects_migrated = 0;
		$yoast_redirects    = get_option('wpseo-premium-redirects-base', []);
		if (is_array($yoast_redirects)) {
			foreach ($yoast_redirects as $rule) {
				if (!is_array($rule) || empty($rule['origin'])) {
					continue;
				}
				$res = $this->redirects->create(
					[
						'source_url'  => (string) $rule['origin'],
						'target_url'  => (string) ($rule['url'] ?? ''),
						'status_code' => (int) ($rule['type'] ?? 301),
						'is_regex'    => (($rule['format'] ?? 'plain') === 'regex'),
						'notes'       => 'Importado desde Yoast SEO Premium',
					]
				);
				if ($res['ok']) {
					$redirects_migrated++;
				}
			}
		}

		return [
			'ok'                 => true,
			'posts_migrated'     => $posts_migrated,
			'redirects_migrated' => $redirects_migrated,
			'message'            => sprintf(
				'Migración Yoast completada: %d entradas y %d redirecciones importadas.',
				$posts_migrated,
				$redirects_migrated
			),
		];
	}

	/**
	 * Importa metadatos y redirecciones desde Rank Math SEO.
	 *
	 * @param bool $overwrite Sobrescribir metadatos existentes de ADM SEO.
	 * @return array{ok: bool, posts_migrated: int, redirects_migrated: int, message: string}
	 */
	public function import_rank_math(bool $overwrite = false): array {
		global $wpdb;

		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like('rank_math_') . '%'
			)
		);

		$posts_migrated = 0;

		if (is_array($post_ids)) {
			$map = [
				'rank_math_title'                => '_admseo_title',
				'rank_math_description'          => '_admseo_description',
				'rank_math_canonical_url'        => '_admseo_canonical',
				'rank_math_facebook_title'       => '_admseo_og_title',
				'rank_math_facebook_description' => '_admseo_og_description',
				'rank_math_facebook_image'       => '_admseo_og_image',
			];

			foreach ($post_ids as $raw_id) {
				$post_id = (int) $raw_id;
				if ($post_id <= 0) {
					continue;
				}
				$changed = false;

				foreach ($map as $src_key => $dst_key) {
					$val = trim((string) get_post_meta($post_id, $src_key, true));
					if ($val === '') {
						continue;
					}
					if (!$overwrite && trim((string) get_post_meta($post_id, $dst_key, true)) !== '') {
						continue;
					}
					$converted = $this->convert_rank_math_vars($val);
					$clean     = str_contains($dst_key, 'canonical') || str_contains($dst_key, 'image')
						? esc_url_raw($converted)
						: sanitize_text_field($converted);
					if ($clean !== '') {
						update_post_meta($post_id, $dst_key, $clean);
						$changed = true;
					}
				}

				$robots = get_post_meta($post_id, 'rank_math_robots', true);
				if (is_array($robots)) {
					foreach (['noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex'] as $dir) {
						if (in_array($dir, $robots, true)) {
							update_post_meta($post_id, '_admseo_' . $dir, '1');
							$changed = true;
						}
					}
				}

				if ((string) get_post_meta($post_id, 'rank_math_pillar_content', true) === 'on') {
					update_post_meta($post_id, '_admseo_cornerstone', '1');
					$changed = true;
				}

				$rm_kw = trim((string) get_post_meta($post_id, 'rank_math_focus_keyword', true));
				if ($rm_kw !== '' && ($overwrite || get_post_meta($post_id, '_admseo_keywords', true) === '')) {
					$parts    = array_filter(array_map('trim', explode(',', $rm_kw)));
					$keywords = [];
					foreach ($parts as $p) {
						$keywords[] = ['keyword' => sanitize_text_field($p), 'synonyms' => ''];
					}
					if (!empty($keywords)) {
						update_post_meta($post_id, '_admseo_keywords', wp_json_encode($keywords, JSON_UNESCAPED_UNICODE));
						$changed = true;
					}
				}

				if ($changed) {
					$posts_migrated++;
				}
			}
		}

		// Redirecciones de Rank Math si existe su tabla.
		$redirects_migrated = 0;
		$rm_table           = $wpdb->prefix . 'rank_math_redirections';
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rm_table)) === $rm_table) {
			$rows = $wpdb->get_results(
				"SELECT sources, url_to, header_code FROM {$rm_table} WHERE status = 'active' LIMIT 1000",
				ARRAY_A
			);
			if (is_array($rows)) {
				foreach ($rows as $row) {
					$sources = maybe_unserialize($row['sources']);
					if (!is_array($sources)) {
						continue;
					}
					foreach ($sources as $src) {
						if (!is_array($src) || empty($src['pattern'])) {
							continue;
						}
						$res = $this->redirects->create(
							[
								'source_url'  => (string) $src['pattern'],
								'target_url'  => (string) ($row['url_to'] ?? ''),
								'status_code' => (int) ($row['header_code'] ?? 301),
								'is_regex'    => (($src['comparison'] ?? 'exact') === 'regex'),
								'notes'       => 'Importado desde Rank Math',
							]
						);
						if ($res['ok']) {
							$redirects_migrated++;
						}
					}
				}
			}
		}

		return [
			'ok'                 => true,
			'posts_migrated'     => $posts_migrated,
			'redirects_migrated' => $redirects_migrated,
			'message'            => sprintf(
				'Migración Rank Math completada: %d entradas y %d redirecciones importadas.',
				$posts_migrated,
				$redirects_migrated
			),
		];
	}

	/**
	 * Convierte placeholders de Rank Math (%title%) al formato ADM SEO (%%title%%).
	 */
	private function convert_rank_math_vars(string $value): string {
		return strtr(
			$value,
			[
				'%title%'       => '%%title%%',
				'%sitename%'    => '%%sitename%%',
				'%sitedesc%'    => '%%sitedesc%%',
				'%sep%'         => '%%sep%%',
				'%excerpt%'     => '%%excerpt%%',
				'%category%'    => '%%category%%',
				'%currentyear%' => '%%currentyear%%',
				'%page%'        => '%%page%%',
				'%name%'        => '%%author%%',
			]
		);
	}
}
