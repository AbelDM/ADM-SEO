<?php
/**
 * Gestor del <head> limpio de WordPress.
 *
 * Renderiza título SEO, meta description, canonical, robots (vía wp_robots),
 * Open Graph (Facebook/WhatsApp), Twitter/X Cards y metadatos enriquecidos de Slack.
 *
 * @package AdmSeo\Frontend
 */

declare(strict_types=1);

namespace AdmSeo\Frontend;

use AdmSeo\Core\ConflictDetector;
use AdmSeo\Core\Settings;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class HeadManager {
	public function __construct(
		private readonly Settings $settings,
		private readonly Replacer $replacer,
		private readonly ConflictDetector $conflicts
	) {}

	/**
	 * Registra los hooks de <head> limpio respetando la protección anti-duplicados.
	 */
	public function register(): void {
		// Limpieza opcional de etiquetas obsoletas del core.
		$this->cleanup_wp_head();

		// Evitar etiquetas duplicadas si existe otro plugin SEO activo y la protección está habilitada.
		if (
			(bool) $this->settings->get('head.disable_on_conflict', true)
			&& $this->conflicts->has_conflict()
		) {
			return;
		}

		// Reemplazamos el canonical nativo para emitir siempre el nuestro sanitizado.
		remove_action('wp_head', 'rel_canonical');

		add_filter('pre_get_document_title', [$this, 'filter_document_title'], 20);
		add_filter('wp_robots', [$this, 'filter_wp_robots'], 20);
		add_action('wp_head', [$this, 'render_head_tags'], 1);
	}

	/**
	 * Elimina etiquetas innecesarias del <head> de WordPress según configuración.
	 */
	private function cleanup_wp_head(): void {
		if ((bool) $this->settings->get('head.remove_shortlink', true)) {
			remove_action('wp_head', 'wp_shortlink_wp_head', 10);
		}
		if ((bool) $this->settings->get('head.remove_wlwmanifest', true)) {
			remove_action('wp_head', 'wlwmanifest_link');
		}
		if ((bool) $this->settings->get('head.remove_rsd_link', true)) {
			remove_action('wp_head', 'rsd_link');
		}
		if ((bool) $this->settings->get('head.remove_generator', true)) {
			remove_action('wp_head', 'wp_generator');
		}
	}

	/**
	 * Filtra la etiqueta <title> generada por WordPress.
	 *
	 * @param string $title Título actual.
	 */
	public function filter_document_title(string $title): string {
		$resolved = $this->get_seo_title();
		return $resolved !== '' ? $resolved : $title;
	}

	/**
	 * Filtra las directivas robots usando la API nativa wp_robots (WP 5.7+).
	 *
	 * @param array<string, bool|string> $robots Directivas actuales.
	 * @return array<string, bool|string>
	 */
	public function filter_wp_robots(array $robots): array {
		if (is_singular()) {
			$post = $this->get_current_post();
			if ($post instanceof WP_Post) {
				if ((bool) get_post_meta($post->ID, '_admseo_noindex', true)) {
					$robots['noindex'] = true;
					unset($robots['index']);
				}
				if ((bool) get_post_meta($post->ID, '_admseo_nofollow', true)) {
					$robots['nofollow'] = true;
					unset($robots['follow']);
				}
				if ((bool) get_post_meta($post->ID, '_admseo_noarchive', true)) {
					$robots['noarchive'] = true;
				}
				if ((bool) get_post_meta($post->ID, '_admseo_nosnippet', true)) {
					$robots['nosnippet'] = true;
				}
				if ((bool) get_post_meta($post->ID, '_admseo_noimageindex', true)) {
					$robots['noimageindex'] = true;
				}
			}
			return $robots;
		}

		if (is_search() && (bool) $this->settings->get('titles.noindex_search', true)) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		} elseif (is_tag() && (bool) $this->settings->get('titles.noindex_tags', false)) {
			$robots['noindex'] = true;
		} elseif (is_author() && (bool) $this->settings->get('titles.noindex_author', false)) {
			$robots['noindex'] = true;
		} elseif (is_archive() && (bool) $this->settings->get('titles.noindex_archives', false)) {
			$robots['noindex'] = true;
		}

		return $robots;
	}

	/**
	 * Imprime las metaetiquetas SEO, Canonical, Open Graph, Twitter/X y Slack en <head>.
	 */
	public function render_head_tags(): void {
		$brand       = $this->settings->get_brand_label();
		$title       = $this->get_seo_title();
		$description = $this->get_seo_description();
		$canonical   = $this->get_canonical_url();
		$post        = $this->get_current_post();

		echo "\n<!-- " . esc_html($brand) . ' v' . esc_html(ADMSEO_VERSION) . " -->\n";

		if ($description !== '') {
			echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
		}

		if ($canonical !== '') {
			echo '<link rel="canonical" href="' . esc_url($canonical) . '" />' . "\n";
		}

		// Open Graph (Facebook / WhatsApp / LinkedIn).
		if ((bool) $this->settings->get('social.enable_og', true)) {
			$og_title = $this->get_social_title($post, $title);
			$og_desc  = $this->get_social_description($post, $description);
			$og_image = $this->get_social_image($post);
			$og_type  = (is_singular('post') || is_single()) ? 'article' : 'website';
			$site_name = trim((string) $this->settings->get('site.brand_name', ''));
			if ($site_name === '') {
				$site_name = (string) get_bloginfo('name');
			}

			echo '<meta property="og:locale" content="' . esc_attr(get_locale()) . '" />' . "\n";
			echo '<meta property="og:type" content="' . esc_attr($og_type) . '" />' . "\n";
			if ($og_title !== '') {
				echo '<meta property="og:title" content="' . esc_attr($og_title) . '" />' . "\n";
			}
			if ($og_desc !== '') {
				echo '<meta property="og:description" content="' . esc_attr($og_desc) . '" />' . "\n";
			}
			if ($canonical !== '') {
				echo '<meta property="og:url" content="' . esc_url($canonical) . '" />' . "\n";
			}
			if ($site_name !== '') {
				echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '" />' . "\n";
			}
			if ($og_image !== '') {
				echo '<meta property="og:image" content="' . esc_url($og_image) . '" />' . "\n";
			}

			if ($post instanceof WP_Post && $og_type === 'article') {
				$published = get_post_time('c', true, $post);
				$modified  = get_post_modified_time('c', true, $post);
				if (is_string($published) && $published !== '') {
					echo '<meta property="article:published_time" content="' . esc_attr($published) . '" />' . "\n";
				}
				if (is_string($modified) && $modified !== '') {
					echo '<meta property="article:modified_time" content="' . esc_attr($modified) . '" />' . "\n";
				}
			}
		}

		// Twitter / X Cards.
		if ((bool) $this->settings->get('social.enable_twitter', true)) {
			$tw_card  = $this->get_twitter_card_type($post);
			$tw_title = $this->get_social_title($post, $title);
			$tw_desc  = $this->get_social_description($post, $description);
			$tw_image = $this->get_social_image($post);
			$tw_site  = (string) $this->settings->get('social.twitter_site', '');

			echo '<meta name="twitter:card" content="' . esc_attr($tw_card) . '" />' . "\n";
			if ($tw_site !== '') {
				echo '<meta name="twitter:site" content="@' . esc_attr($tw_site) . '" />' . "\n";
			}
			if ($tw_title !== '') {
				echo '<meta name="twitter:title" content="' . esc_attr($tw_title) . '" />' . "\n";
			}
			if ($tw_desc !== '') {
				echo '<meta name="twitter:description" content="' . esc_attr($tw_desc) . '" />' . "\n";
			}
			if ($tw_image !== '') {
				echo '<meta name="twitter:image" content="' . esc_url($tw_image) . '" />' . "\n";
			}
		}

		// Slack Enhanced Metadata (Autor y Tiempo de lectura).
		if ((bool) $this->settings->get('social.enable_slack', true) && $post instanceof WP_Post && is_singular()) {
			$author_name = (string) get_the_author_meta('display_name', (int) $post->post_author);
			$word_count  = str_word_count(wp_strip_all_tags(strip_shortcodes($post->post_content)));
			$minutes     = max(1, (int) ceil($word_count / 200));

			if ($author_name !== '') {
				echo '<meta name="twitter:label1" content="Escrito por" />' . "\n";
				echo '<meta name="twitter:data1" content="' . esc_attr($author_name) . '" />' . "\n";
			}
			echo '<meta name="twitter:label2" content="Tiempo de lectura" />' . "\n";
			echo '<meta name="twitter:data2" content="' . esc_attr(sprintf('%d min', $minutes)) . '" />' . "\n";
		}

		echo '<!-- /' . esc_html($brand) . " -->\n";
	}

	/**
	 * Resuelve el título SEO final para la petición actual.
	 */
	private function get_seo_title(): string {
		$post = $this->get_current_post();

		if (is_front_page() && is_home()) {
			return $this->replacer->replace((string) $this->settings->get('titles.home_title', '%%sitename%% %%sep%% %%sitedesc%%'));
		}

		if ($post instanceof WP_Post && is_singular()) {
			$custom = trim((string) get_post_meta($post->ID, '_admseo_title', true));
			if ($custom !== '') {
				return $this->replacer->replace($custom, $post);
			}

			$template_key = $post->post_type === 'page' ? 'titles.page_title' : 'titles.post_title';
			return $this->replacer->replace((string) $this->settings->get($template_key, '%%title%% %%sep%% %%sitename%%'), $post);
		}

		if (is_search()) {
			return $this->replacer->replace((string) $this->settings->get('titles.search_title', 'Resultados de búsqueda %%sep%% %%sitename%%'));
		}

		if (is_archive()) {
			return $this->replacer->replace((string) $this->settings->get('titles.archive_title', '%%title%% %%page%% %%sep%% %%sitename%%'));
		}

		return $this->replacer->replace('%%title%% %%sep%% %%sitename%%');
	}

	/**
	 * Resuelve la metadescripción SEO final.
	 */
	private function get_seo_description(): string {
		$post = $this->get_current_post();

		if (is_front_page() && is_home()) {
			$home_desc = trim((string) $this->settings->get('titles.home_description', ''));
			return $home_desc !== '' ? $this->replacer->replace($home_desc) : (string) get_bloginfo('description');
		}

		if ($post instanceof WP_Post && is_singular()) {
			$custom = trim((string) get_post_meta($post->ID, '_admseo_description', true));
			if ($custom !== '') {
				return $this->replacer->replace($custom, $post);
			}

			$template_key = $post->post_type === 'page' ? 'titles.page_description' : 'titles.post_description';
			return $this->replacer->replace((string) $this->settings->get($template_key, '%%excerpt%%'), $post);
		}

		if (is_category() || is_tag() || is_tax()) {
			return wp_strip_all_tags(term_description());
		}

		return '';
	}

	/**
	 * Resuelve la URL canónica sanitizada.
	 */
	private function get_canonical_url(): string {
		$post = $this->get_current_post();

		if ($post instanceof WP_Post && is_singular()) {
			$custom = trim((string) get_post_meta($post->ID, '_admseo_canonical', true));
			if ($custom !== '') {
				return esc_url_raw($custom);
			}
			$permalink = get_permalink($post);
			return is_string($permalink) ? $permalink : '';
		}

		if (is_front_page()) {
			return home_url('/');
		}

		if (is_category() || is_tag() || is_tax()) {
			$term = get_queried_object();
			$link = get_term_link($term);
			return is_string($link) ? $link : '';
		}

		if (is_post_type_archive()) {
			$post_type = get_query_var('post_type');
			if (is_array($post_type)) {
				$post_type = reset($post_type);
			}
			$link = is_string($post_type) ? get_post_type_archive_link($post_type) : false;
			return is_string($link) ? $link : '';
		}

		return '';
	}

	private function get_social_title(?WP_Post $post, string $fallback): string {
		if ($post instanceof WP_Post && is_singular()) {
			$custom = trim((string) get_post_meta($post->ID, '_admseo_og_title', true));
			if ($custom !== '') {
				return $this->replacer->replace($custom, $post);
			}
		}
		return $fallback;
	}

	private function get_social_description(?WP_Post $post, string $fallback): string {
		if ($post instanceof WP_Post && is_singular()) {
			$custom = trim((string) get_post_meta($post->ID, '_admseo_og_description', true));
			if ($custom !== '') {
				return $this->replacer->replace($custom, $post);
			}
		}
		return $fallback;
	}

	private function get_social_image(?WP_Post $post): string {
		if ($post instanceof WP_Post && is_singular()) {
			$custom = trim((string) get_post_meta($post->ID, '_admseo_og_image', true));
			if ($custom !== '') {
				return $custom;
			}
			$featured = get_the_post_thumbnail_url($post, 'large');
			if (is_string($featured) && $featured !== '') {
				return $featured;
			}
		}

		return (string) $this->settings->get('social.default_image', '');
	}

	private function get_twitter_card_type(?WP_Post $post): string {
		if ($post instanceof WP_Post && is_singular()) {
			$custom = (string) get_post_meta($post->ID, '_admseo_twitter_card', true);
			if (in_array($custom, ['summary_large_image', 'summary'], true)) {
				return $custom;
			}
		}

		return (string) $this->settings->get('social.twitter_card_type', 'summary_large_image');
	}

	private function get_current_post(): ?WP_Post {
		if (!is_singular()) {
			return null;
		}

		$obj = get_queried_object();
		return $obj instanceof WP_Post ? $obj : null;
	}
}
