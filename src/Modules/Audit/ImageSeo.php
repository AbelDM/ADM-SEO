<?php
/**
 * Image SEO automático: rellena atributos alt y title faltantes de forma limpia y no destructiva.
 *
 * @package AdmSeo\Modules\Audit
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Audit;

use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class ImageSeo {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra filtros en subida de medios y renderizado de imágenes.
	 */
	public function register(): void {
		if (
			!(bool) $this->settings->get('image_seo.auto_alt', true)
			&& !(bool) $this->settings->get('image_seo.auto_title', false)
		) {
			return;
		}

		add_action('add_attachment', [$this, 'populate_on_upload']);
		add_filter('wp_get_attachment_image_attributes', [$this, 'filter_image_attributes'], 20, 2);
		add_filter('the_content', [$this, 'filter_content_images'], 20);
	}

	/**
	 * Al subir una imagen, asigna un texto alt limpio si viene vacío.
	 */
	public function populate_on_upload(int $attachment_id): void {
		if (!wp_attachment_is_image($attachment_id)) {
			return;
		}

		if ((bool) $this->settings->get('image_seo.auto_alt', true)) {
			$existing = trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true));
			if ($existing === '') {
				$generated = $this->format_template(
					(string) $this->settings->get('image_seo.alt_template', '%%posttitle%% - %%filename%%'),
					$attachment_id
				);
				if ($generated !== '') {
					update_post_meta($attachment_id, '_wp_attachment_image_alt', $generated);
				}
			}
		}
	}

	/**
	 * Completa alt/title faltantes al renderizar imágenes con funciones de WordPress.
	 *
	 * @param array<string, string> $attr       Atributos actuales.
	 * @param WP_Post               $attachment Adjunto.
	 * @return array<string, string>
	 */
	public function filter_image_attributes(array $attr, WP_Post $attachment): array {
		if ((bool) $this->settings->get('image_seo.auto_alt', true) && trim((string) ($attr['alt'] ?? '')) === '') {
			$attr['alt'] = $this->format_template(
				(string) $this->settings->get('image_seo.alt_template', '%%posttitle%% - %%filename%%'),
				$attachment->ID
			);
		}

		if ((bool) $this->settings->get('image_seo.auto_title', false) && trim((string) ($attr['title'] ?? '')) === '') {
			$attr['title'] = $this->format_template(
				(string) $this->settings->get('image_seo.title_template', '%%filename%%'),
				$attachment->ID
			);
		}

		return $attr;
	}

	/**
	 * Completa alt faltante en etiquetas <img> dentro de the_content.
	 */
	public function filter_content_images(string $content): string {
		if (!(bool) $this->settings->get('image_seo.auto_alt', true) || !str_contains($content, '<img')) {
			return $content;
		}

		$post_title = wp_strip_all_tags(get_the_title());
		if ($post_title === '') {
			return $content;
		}

		return preg_replace_callback(
			'/<img\b([^>]*)>/i',
			static function (array $m) use ($post_title): string {
				$attrs = $m[1];
				if (preg_match('/\balt=["\'][^"\']+["\']/i', $attrs)) {
					return $m[0];
				}
				// Reemplazar alt="" vacío o añadir alt.
				$clean_alt = esc_attr($post_title);
				if (preg_match('/\balt=["\']\s*["\']/i', $attrs)) {
					$attrs = preg_replace('/\balt=["\']\s*["\']/i', 'alt="' . $clean_alt . '"', $attrs, 1) ?? $attrs;
					return '<img' . $attrs . '>';
				}
				return '<img alt="' . $clean_alt . '"' . $attrs . '>';
			},
			$content
		) ?? $content;
	}

	private function format_template(string $template, int $attachment_id): string {
		$file      = (string) get_attached_file($attachment_id);
		$filename  = $file !== '' ? pathinfo($file, PATHINFO_FILENAME) : get_the_title($attachment_id);
		$filename  = ucfirst(trim(preg_replace('/[-_]+/', ' ', $filename) ?? $filename));
		$parent_id = (int) wp_get_post_parent_id($attachment_id);
		$post_t    = $parent_id > 0 ? wp_strip_all_tags(get_the_title($parent_id)) : '';
		$site_name = (string) get_bloginfo('name');

		$res = strtr(
			$template,
			[
				'%%filename%%'  => $filename,
				'%%posttitle%%' => $post_t,
				'%%sitename%%'  => $site_name,
			]
		);

		$res = preg_replace('/\s*-\s*$/', '', trim($res)) ?? trim($res);
		$res = preg_replace('/^\s*-\s*/', '', $res) ?? $res;
		return sanitize_text_field($res);
	}
}
