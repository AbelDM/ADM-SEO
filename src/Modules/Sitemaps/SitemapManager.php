<?php
/**
 * Generador dinámico de Sitemaps XML por lotes:
 * Índice principal, Posts/CPTs con imágenes, Taxonomías, Video SEO y News SEO.
 *
 * @package AdmSeo\Modules\Sitemaps
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Sitemaps;

use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class SitemapManager {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Registra reglas de reescritura, query vars y desactiva sitemaps core para evitar duplicados.
	 */
	public function register(): void {
		if (!(bool) $this->settings->get('sitemaps.enabled', true)) {
			return;
		}

		add_filter('wp_sitemaps_enabled', '__return_false');
		add_action('init', [$this, 'add_rewrite_rules']);
		add_filter('query_vars', [$this, 'register_query_vars']);
		add_action('template_redirect', [$this, 'handle_sitemap_request'], 1);
	}

	/**
	 * Añade las rutas XML dinámicas de ADM SEO.
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule('^sitemap_index\.xml$', 'index.php?admseo_sitemap=index', 'top');
		add_rewrite_rule('^admseo-sitemap\.xml$', 'index.php?admseo_sitemap=index', 'top');
		add_rewrite_rule('^admseo-([a-z0-9_\-]+)-sitemap-([0-9]+)\.xml$', 'index.php?admseo_sitemap=post&admseo_sitemap_type=$matches[1]&admseo_sitemap_page=$matches[2]', 'top');
		add_rewrite_rule('^admseo-tax-([a-z0-9_\-]+)-sitemap-([0-9]+)\.xml$', 'index.php?admseo_sitemap=tax&admseo_sitemap_type=$matches[1]&admseo_sitemap_page=$matches[2]', 'top');
		add_rewrite_rule('^admseo-video-sitemap\.xml$', 'index.php?admseo_sitemap=video', 'top');
		add_rewrite_rule('^admseo-news-sitemap\.xml$', 'index.php?admseo_sitemap=news', 'top');
	}

	/**
	 * Registra las variables de consulta personalizadas.
	 *
	 * @param array<int, string> $vars Variables actuales.
	 * @return array<int, string>
	 */
	public function register_query_vars(array $vars): array {
		$vars[] = 'admseo_sitemap';
		$vars[] = 'admseo_sitemap_type';
		$vars[] = 'admseo_sitemap_page';
		return $vars;
	}

	/**
	 * Intercepta y sirve la respuesta XML correspondiente.
	 */
	public function handle_sitemap_request(): void {
		$kind = (string) get_query_var('admseo_sitemap');
		if ($kind === '') {
			return;
		}

		$type = sanitize_key((string) get_query_var('admseo_sitemap_type'));
		$page = max(1, absint(get_query_var('admseo_sitemap_page')));

		status_header(200);
		header('Content-Type: application/xml; charset=UTF-8');
		header('X-Robots-Tag: noindex, follow', true);

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

		switch ($kind) {
			case 'index':
				$this->render_index();
				break;
			case 'post':
				$this->render_post_type_sitemap($type, $page);
				break;
			case 'tax':
				$this->render_taxonomy_sitemap($type, $page);
				break;
			case 'video':
				$this->render_video_sitemap();
				break;
			case 'news':
				$this->render_news_sitemap();
				break;
			default:
				status_header(404);
				break;
		}

		exit;
	}

	/**
	 * Renderiza el índice maestro de sitemaps.
	 */
	private function render_index(): void {
		$per_page = max(50, (int) $this->settings->get('sitemaps.items_per_page', 1000));

		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		// Post types públicos.
		$post_types = $this->get_public_post_types();
		foreach ($post_types as $post_type) {
			$count = $this->count_indexable_posts($post_type);
			if ($count <= 0) {
				continue;
			}
			$pages = (int) ceil($count / $per_page);
			for ($p = 1; $p <= $pages; $p++) {
				$loc = home_url("/admseo-{$post_type}-sitemap-{$p}.xml");
				echo "  <sitemap>\n";
				echo '    <loc>' . esc_url($loc) . "</loc>\n";
				echo '    <lastmod>' . esc_html(gmdate('c')) . "</lastmod>\n";
				echo "  </sitemap>\n";
			}
		}

		// Taxonomías públicas.
		$taxonomies = $this->get_public_taxonomies();
		foreach ($taxonomies as $tax) {
			$term_count = wp_count_terms(['taxonomy' => $tax, 'hide_empty' => true]);
			if (is_wp_error($term_count) || (int) $term_count <= 0) {
				continue;
			}
			$pages = (int) ceil(((int) $term_count) / $per_page);
			for ($p = 1; $p <= $pages; $p++) {
				$loc = home_url("/admseo-tax-{$tax}-sitemap-{$p}.xml");
				echo "  <sitemap>\n";
				echo '    <loc>' . esc_url($loc) . "</loc>\n";
				echo "  </sitemap>\n";
			}
		}

		if ((bool) $this->settings->get('sitemaps.enable_video', true)) {
			echo "  <sitemap>\n";
			echo '    <loc>' . esc_url(home_url('/admseo-video-sitemap.xml')) . "</loc>\n";
			echo "  </sitemap>\n";
		}

		if ((bool) $this->settings->get('sitemaps.enable_news', false)) {
			echo "  <sitemap>\n";
			echo '    <loc>' . esc_url(home_url('/admseo-news-sitemap.xml')) . "</loc>\n";
			echo "  </sitemap>\n";
		}

		echo "</sitemapindex>\n";
	}

	/**
	 * Renderiza un lote de posts/CPTs incluyendo imágenes si está habilitado.
	 */
	private function render_post_type_sitemap(string $post_type, int $page): void {
		$allowed = $this->get_public_post_types();
		if (!in_array($post_type, $allowed, true)) {
			echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
			return;
		}

		$per_page       = max(50, (int) $this->settings->get('sitemaps.items_per_page', 1000));
		$include_images = (bool) $this->settings->get('sitemaps.include_images', true);

		$query = new \WP_Query(
			[
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => $per_page,
				'paged'                  => $page,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => [
					'relation' => 'OR',
					[
						'key'     => '_admseo_noindex',
						'compare' => 'NOT EXISTS',
					],
					[
						'key'     => '_admseo_noindex',
						'value'   => '1',
						'compare' => '!=',
					],
				],
			]
		);

		$ns_img = $include_images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '';
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . $ns_img . ">\n";

		foreach ($query->posts as $post) {
			if (!$post instanceof WP_Post) {
				continue;
			}
			$permalink = get_permalink($post);
			if (!is_string($permalink) || $permalink === '') {
				continue;
			}
			$lastmod = get_post_modified_time('c', true, $post);

			echo "  <url>\n";
			echo '    <loc>' . esc_url($permalink) . "</loc>\n";
			if (is_string($lastmod) && $lastmod !== '') {
				echo '    <lastmod>' . esc_html($lastmod) . "</lastmod>\n";
			}

			if ($include_images) {
				$images = $this->extract_post_images($post);
				foreach ($images as $img_url) {
					echo "    <image:image>\n";
					echo '      <image:loc>' . esc_url($img_url) . "</image:loc>\n";
					echo "    </image:image>\n";
				}
			}

			echo "  </url>\n";
		}

		echo "</urlset>\n";
	}

	/**
	 * Renderiza un lote de términos de taxonomía.
	 */
	private function render_taxonomy_sitemap(string $taxonomy, int $page): void {
		$allowed = $this->get_public_taxonomies();
		if (!in_array($taxonomy, $allowed, true)) {
			echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
			return;
		}

		$per_page = max(50, (int) $this->settings->get('sitemaps.items_per_page', 1000));
		$terms    = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => $per_page,
				'offset'     => ($page - 1) * $per_page,
			]
		);

		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		if (is_array($terms)) {
			foreach ($terms as $term) {
				$link = get_term_link($term);
				if (!is_string($link) || $link === '') {
					continue;
				}
				echo "  <url>\n";
				echo '    <loc>' . esc_url($link) . "</loc>\n";
				echo "  </url>\n";
			}
		}

		echo "</urlset>\n";
	}

	/**
	 * Renderiza el Video SEO Sitemap detectando videos YouTube, Vimeo o HTML5 en contenido publicado.
	 */
	private function render_video_sitemap(): void {
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";

		$query = new \WP_Query(
			[
				'post_type'      => $this->get_public_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			]
		);

		foreach ($query->posts as $post) {
			if (!$post instanceof WP_Post || (bool) get_post_meta($post->ID, '_admseo_noindex', true)) {
				continue;
			}

			$videos = $this->extract_videos_from_content($post);
			if (empty($videos)) {
				continue;
			}

			$permalink = get_permalink($post);
			if (!is_string($permalink) || $permalink === '') {
				continue;
			}

			$title = wp_strip_all_tags(get_the_title($post));
			$desc  = wp_strip_all_tags(get_the_excerpt($post));
			if ($desc === '') {
				$desc = $title;
			}
			$pub_date = (string) get_post_time('c', true, $post);

			echo "  <url>\n";
			echo '    <loc>' . esc_url($permalink) . "</loc>\n";
			foreach ($videos as $video) {
				echo "    <video:video>\n";
				echo '      <video:thumbnail_loc>' . esc_url($video['thumb']) . "</video:thumbnail_loc>\n";
				echo '      <video:title>' . esc_html($title) . "</video:title>\n";
				echo '      <video:description>' . esc_html(mb_substr($desc, 0, 2000, 'UTF-8')) . "</video:description>\n";
				echo '      <video:player_loc>' . esc_url($video['player']) . "</video:player_loc>\n";
				if ($pub_date !== '') {
					echo '      <video:publication_date>' . esc_html($pub_date) . "</video:publication_date>\n";
				}
				echo "    </video:video>\n";
			}
			echo "  </url>\n";
		}

		echo "</urlset>\n";
	}

	/**
	 * Renderiza el News SEO Sitemap (entradas publicadas en las últimas 48 horas).
	 */
	private function render_news_sitemap(): void {
		$pub_name = trim((string) $this->settings->get('sitemaps.news_name', ''));
		if ($pub_name === '') {
			$pub_name = trim((string) $this->settings->get('site.brand_name', ''));
		}
		if ($pub_name === '') {
			$pub_name = (string) get_bloginfo('name');
		}

		$lang = substr(get_locale(), 0, 2) ?: 'es';

		$query = new \WP_Query(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1000,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'date_query'     => [
					[
						'after'     => '48 hours ago',
						'inclusive' => true,
					],
				],
			]
		);

		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

		foreach ($query->posts as $post) {
			if (!$post instanceof WP_Post || (bool) get_post_meta($post->ID, '_admseo_noindex', true)) {
				continue;
			}
			$permalink = get_permalink($post);
			if (!is_string($permalink) || $permalink === '') {
				continue;
			}

			echo "  <url>\n";
			echo '    <loc>' . esc_url($permalink) . "</loc>\n";
			echo "    <news:news>\n";
			echo "      <news:publication>\n";
			echo '        <news:name>' . esc_html($pub_name) . "</news:name>\n";
			echo '        <news:language>' . esc_html($lang) . "</news:language>\n";
			echo "      </news:publication>\n";
			echo '      <news:publication_date>' . esc_html((string) get_post_time('c', true, $post)) . "</news:publication_date>\n";
			echo '      <news:title>' . esc_html(wp_strip_all_tags(get_the_title($post))) . "</news:title>\n";
			echo "    </news:news>\n";
			echo "  </url>\n";
		}

		echo "</urlset>\n";
	}

	/**
	 * Devuelve los post types públicos indexables.
	 *
	 * @return array<int, string>
	 */
	private function get_public_post_types(): array {
		$types = get_post_types(['public' => true], 'names');
		unset($types['attachment']);
		return array_values($types);
	}

	/**
	 * Devuelve las taxonomías públicas indexables.
	 *
	 * @return array<int, string>
	 */
	private function get_public_taxonomies(): array {
		$taxes = get_taxonomies(['public' => true], 'names');
		unset($taxes['post_format']);
		return array_values($taxes);
	}

	/**
	 * Cuenta entradas publicadas no marcadas como noindex usando consulta preparada.
	 */
	private function count_indexable_posts(string $post_type): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(p.ID)
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_admseo_noindex'
				WHERE p.post_type = %s
				AND p.post_status = 'publish'
				AND (pm.meta_value IS NULL OR pm.meta_value != '1')",
				$post_type
			)
		);
	}

	/**
	 * Extrae imagen destacada e imágenes <img> incrustadas en el contenido del post.
	 *
	 * @return array<int, string>
	 */
	private function extract_post_images(WP_Post $post): array {
		$urls = [];

		$featured = get_the_post_thumbnail_url($post, 'full');
		if (is_string($featured) && $featured !== '') {
			$urls[] = $featured;
		}

		if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $matches)) {
			foreach ($matches[1] as $src) {
				if (filter_var($src, FILTER_VALIDATE_URL)) {
					$urls[] = $src;
				}
			}
		}

		return array_values(array_unique(array_slice($urls, 0, 20)));
	}

	/**
	 * Extrae videos de YouTube y Vimeo embebidos en el post.
	 *
	 * @return array<int, array{player: string, thumb: string}>
	 */
	private function extract_videos_from_content(WP_Post $post): array {
		$videos   = [];
		$fallback = (string) get_the_post_thumbnail_url($post, 'large');
		if ($fallback === '') {
			$fallback = (string) $this->settings->get('social.default_image', '');
		}

		// YouTube URLs / embeds.
		if (preg_match_all('/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([A-Za-z0-9_\-]{11})/i', $post->post_content, $yt)) {
			foreach (array_unique($yt[1]) as $id) {
				$videos[] = [
					'player' => 'https://www.youtube.com/embed/' . $id,
					'thumb'  => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
				];
			}
		}

		// Vimeo URLs / embeds.
		if (preg_match_all('/vimeo\.com\/(?:video\/)?([0-9]{6,12})/i', $post->post_content, $vm)) {
			foreach (array_unique($vm[1]) as $id) {
				if ($fallback !== '') {
					$videos[] = [
						'player' => 'https://player.vimeo.com/video/' . $id,
						'thumb'  => $fallback,
					];
				}
			}
		}

		return $videos;
	}
}
