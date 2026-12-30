<?php
/**
 * Redirección automática 301 de páginas de adjuntos (attachment) al post padre o al inicio.
 *
 * Evita páginas delgadas (thin content) indexadas por imágenes o archivos multimedia.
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

final class AttachmentRedirect {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra el hook de redirección de adjuntos.
	 */
	public function register(): void {
		if (!(bool) $this->settings->get('technical.redirect_attachment', true)) {
			return;
		}

		add_action('template_redirect', [$this, 'redirect_attachment_page'], 2);
	}

	/**
	 * Redirige páginas de adjunto con 301 permanente.
	 */
	public function redirect_attachment_page(): void {
		if (!is_attachment()) {
			return;
		}

		$post = get_queried_object();
		if (!$post instanceof WP_Post) {
			return;
		}

		$target = home_url('/');
		if ($post->post_parent > 0) {
			$parent_url = get_permalink($post->post_parent);
			if (is_string($parent_url) && $parent_url !== '') {
				$target = $parent_url;
			}
		}

		wp_safe_redirect($target, 301);
		exit;
	}
}
