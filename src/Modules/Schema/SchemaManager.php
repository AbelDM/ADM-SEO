<?php
/**
 * Motor Schema.org / JSON-LD Modular (@graph) con Schema Aggregation (schemamap).
 *
 * Soporta: Organization, Person, WebSite (SearchAction), WebPage, BreadcrumbList,
 * Article, NewsArticle, FAQPage, HowTo, Event, JobPosting, Course, Product (WooCommerce)
 * y LocalBusiness (múltiples sedes y horarios).
 *
 * @package AdmSeo\Modules\Schema
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Schema;

use AdmSeo\Core\ConflictDetector;
use AdmSeo\Core\Settings;
use AdmSeo\Modules\Technical\Breadcrumbs;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class SchemaManager {
	public function __construct(
		private readonly Settings $settings,
		private readonly ConflictDetector $conflicts,
		private readonly Breadcrumbs $breadcrumbs
	) {}

	/**
	 * Registra la salida del grafo JSON-LD en wp_head.
	 */
	public function register(): void {
		if (
			(bool) $this->settings->get('head.disable_on_conflict', true)
			&& $this->conflicts->has_conflict()
		) {
			return;
		}

		add_action('wp_head', [$this, 'render_json_ld'], 25);
	}

	/**
	 * Construye, agrega/deduplica (schemamap) e imprime el bloque JSON-LD unificado.
	 */
	public function render_json_ld(): void {
		$nodes = [];

		$site_url   = trailingslashit(home_url('/'));
		$brand_name = trim((string) $this->settings->get('site.brand_name', ''));
		if ($brand_name === '') {
			$brand_name = (string) get_bloginfo('name');
		}
		$logo_url = (string) $this->settings->get('site.logo_url', '');
		$site_type = (string) $this->settings->get('site.type', 'organization');

		// 1. Organization o Person (entidad editora raíz).
		$publisher_id = $site_url . ($site_type === 'person' ? '#person' : '#organization');
		$publisher    = [
			'@type' => $site_type === 'person' ? 'Person' : 'Organization',
			'@id'   => $publisher_id,
			'name'  => $brand_name,
			'url'   => $site_url,
		];
		if ($logo_url !== '') {
			$publisher[$site_type === 'person' ? 'image' : 'logo'] = [
				'@type' => 'ImageObject',
				'@id'   => $site_url . '#logo',
				'url'   => $logo_url,
			];
		}
		$nodes[] = $publisher;

		// 2. WebSite (+ SearchAction).
		$website = [
			'@type'       => 'WebSite',
			'@id'         => $site_url . '#website',
			'url'         => $site_url,
			'name'        => $brand_name,
			'description' => (string) get_bloginfo('description'),
			'publisher'   => ['@id' => $publisher_id],
			'inLanguage'  => get_bloginfo('language'),
		];
		if ((bool) $this->settings->get('schema.enable_search_action', true)) {
			$website['potentialAction'] = [
				'@type'       => 'SearchAction',
				'target'      => $site_url . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			];
		}
		$nodes[] = $website;

		// 3. LocalBusiness (múltiples sedes y horarios).
		if ((bool) $this->settings->get('schema.local_business.enabled', false)) {
			$locations = $this->settings->get('schema.local_business.locations', []);
			$lb_type   = (string) $this->settings->get('schema.local_business.type', 'LocalBusiness');
			if (is_array($locations)) {
				foreach ($locations as $idx => $loc) {
					if (!is_array($loc) || empty($loc['name'])) {
						continue;
					}
					$lb_node = [
						'@type'        => $lb_type,
						'@id'          => $site_url . '#localbusiness-' . ($idx + 1),
						'name'         => (string) $loc['name'],
						'url'          => $site_url,
						'telephone'    => (string) ($loc['phone'] ?? ''),
						'openingHours' => (string) ($loc['hours'] ?? ''),
						'address'      => [
							'@type'           => 'PostalAddress',
							'streetAddress'   => (string) ($loc['street'] ?? ''),
							'addressLocality' => (string) ($loc['city'] ?? ''),
							'addressRegion'   => (string) ($loc['region'] ?? ''),
							'postalCode'      => (string) ($loc['postal_code'] ?? ''),
							'addressCountry'  => (string) ($loc['country'] ?? ''),
						],
					];
					if ($logo_url !== '') {
						$lb_node['image'] = $logo_url;
					}
					$nodes[] = $lb_node;
				}
			}
		}

		// 4. BreadcrumbList sincronizado con Breadcrumbs.
		$bc_items = $this->breadcrumbs->get_items();
		if (count($bc_items) > 1) {
			$list_elements = [];
			foreach ($bc_items as $pos => $item) {
				$el = [
					'@type'    => 'ListItem',
					'position' => $pos + 1,
					'name'     => $item['name'],
				];
				if ($item['url'] !== '') {
					$el['item'] = $item['url'];
				}
				$list_elements[] = $el;
			}
			$nodes[] = [
				'@type'           => 'BreadcrumbList',
				'@id'             => $this->get_current_url() . '#breadcrumb',
				'itemListElement' => $list_elements,
			];
		}

		// 5. WebPage + Esquemas específicos del contenido singular.
		if (is_singular()) {
			$post = get_queried_object();
			if ($post instanceof WP_Post) {
				$permalink = (string) get_permalink($post);
				$nodes[]   = [
					'@type'      => 'WebPage',
					'@id'        => $permalink . '#webpage',
					'url'        => $permalink,
					'name'       => wp_strip_all_tags(get_the_title($post)),
					'isPartOf'   => ['@id' => $site_url . '#website'],
					'breadcrumb' => ['@id' => $permalink . '#breadcrumb'],
					'inLanguage' => get_bloginfo('language'),
				];

				$specific = $this->build_singular_schema($post, $permalink, $publisher_id);
				if ($specific !== null) {
					$nodes[] = $specific;
				}
			}
		}

		/**
		 * Permite a integraciones externas o módulos añadir nodos al grafo unificado (Schema Aggregation).
		 *
		 * @param array<int, array<string, mixed>> $nodes Nodos actuales.
		 */
		$nodes = (array) apply_filters('admseo_schema_graph', $nodes);

		// Schema Aggregation (schemamap): deduplicación y fusión por @id.
		if ((bool) $this->settings->get('geo.schema_aggregate', true)) {
			$nodes = $this->aggregate_and_deduplicate($nodes);
		}

		$nodes = array_values(array_filter(array_map([$this, 'clean_empty'], $nodes)));
		if (empty($nodes)) {
			return;
		}

		$graph = [
			'@context' => 'https://schema.org',
			'@graph'   => $nodes,
		];

		$json = wp_json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if (!is_string($json) || $json === '') {
			return;
		}

		echo '<script type="application/ld+json" class="admseo-schema-graph">' . $json . "</script>\n";
	}

	/**
	 * Construye el nodo Schema específico para el post/página/producto actual.
	 *
	 * @return array<string, mixed>|null
	 */
	private function build_singular_schema(WP_Post $post, string $permalink, string $publisher_id): ?array {
		$schema_type = (string) get_post_meta($post->ID, '_admseo_schema_type', true);

		// Auto-detección de WooCommerce Product.
		if ($schema_type === '' && $post->post_type === 'product' && function_exists('wc_get_product')) {
			$schema_type = 'Product';
		}

		if ($schema_type === '' && $post->post_type === 'post') {
			$schema_type = (string) $this->settings->get('schema.default_article_type', 'Article');
		}

		if ($schema_type === '' || $schema_type === 'none') {
			return null;
		}

		$title     = wp_strip_all_tags(get_the_title($post));
		$desc      = trim((string) get_post_meta($post->ID, '_admseo_description', true));
		if ($desc === '') {
			$desc = wp_strip_all_tags(get_the_excerpt($post));
		}
		$image     = (string) get_the_post_thumbnail_url($post, 'full');
		$published = (string) get_post_time('c', true, $post);
		$modified  = (string) get_post_modified_time('c', true, $post);
		$author    = (string) get_the_author_meta('display_name', (int) $post->post_author);

		switch ($schema_type) {
			case 'Article':
			case 'NewsArticle':
			case 'BlogPosting':
				return [
					'@type'            => $schema_type,
					'@id'              => $permalink . '#article',
					'isPartOf'         => ['@id' => $permalink . '#webpage'],
					'headline'         => $title,
					'description'      => $desc,
					'image'            => $image,
					'datePublished'    => $published,
					'dateModified'     => $modified,
					'author'           => [
						'@type' => 'Person',
						'name'  => $author,
					],
					'publisher'        => ['@id' => $publisher_id],
					'mainEntityOfPage' => ['@id' => $permalink . '#webpage'],
				];

			case 'Product':
				return $this->build_woocommerce_product_schema($post, $permalink, $title, $desc, $image);

			case 'FAQPage':
				$faq_entities = $this->extract_faq_from_content($post->post_content);
				if (empty($faq_entities)) {
					return null;
				}
				return [
					'@type'      => 'FAQPage',
					'@id'        => $permalink . '#faq',
					'mainEntity' => $faq_entities,
				];

			case 'HowTo':
				return [
					'@type'       => 'HowTo',
					'@id'         => $permalink . '#howto',
					'name'        => $title,
					'description' => $desc,
					'image'       => $image,
				];

			case 'Event':
				return [
					'@type'       => 'Event',
					'@id'         => $permalink . '#event',
					'name'        => $title,
					'description' => $desc,
					'startDate'   => $published,
					'image'       => $image,
					'organizer'   => ['@id' => $publisher_id],
				];

			case 'JobPosting':
				return [
					'@type'              => 'JobPosting',
					'@id'                => $permalink . '#jobposting',
					'title'              => $title,
					'description'        => $desc,
					'datePosted'         => $published,
					'hiringOrganization' => ['@id' => $publisher_id],
				];

			case 'Course':
				return [
					'@type'       => 'Course',
					'@id'         => $permalink . '#course',
					'name'        => $title,
					'description' => $desc,
					'provider'    => ['@id' => $publisher_id],
				];

			default:
				return null;
		}
	}

	/**
	 * Construye el esquema Product tomando datos reales de WooCommerce cuando está activo.
	 *
	 * @return array<string, mixed>
	 */
	private function build_woocommerce_product_schema(WP_Post $post, string $permalink, string $title, string $desc, string $image): array {
		$node = [
			'@type'       => 'Product',
			'@id'         => $permalink . '#product',
			'name'        => $title,
			'description' => $desc,
			'image'       => $image,
			'url'         => $permalink,
		];

		if (function_exists('wc_get_product')) {
			$product = wc_get_product($post->ID);
			if ($product) {
				$sku = (string) $product->get_sku();
				if ($sku !== '') {
					$node['sku'] = $sku;
				}
				$price = (string) $product->get_price();
				if ($price !== '') {
					$node['offers'] = [
						'@type'         => 'Offer',
						'url'           => $permalink,
						'priceCurrency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
						'price'         => $price,
						'availability'  => $product->is_in_stock()
							? 'https://schema.org/InStock'
							: 'https://schema.org/OutOfStock',
					];
				}
				$rating_count = (int) $product->get_rating_count();
				if ($rating_count > 0) {
					$node['aggregateRating'] = [
						'@type'       => 'AggregateRating',
						'ratingValue' => (string) $product->get_average_rating(),
						'reviewCount' => $rating_count,
					];
				}
			}
		}

		return $node;
	}

	/**
	 * Extrae pares Pregunta/Respuesta desde encabezados H2/H3 seguidos de párrafo en posts FAQPage.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function extract_faq_from_content(string $content): array {
		$items = [];
		if (preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>\s*<p[^>]*>(.*?)<\/p>/is', $content, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $m) {
				$q = trim(wp_strip_all_tags($m[1]));
				$a = trim(wp_strip_all_tags($m[2]));
				if ($q !== '' && $a !== '') {
					$items[] = [
						'@type'          => 'Question',
						'name'           => $q,
						'acceptedAnswer' => [
							'@type' => 'Answer',
							'text'  => $a,
						],
					];
				}
			}
		}
		return $items;
	}

	/**
	 * Schema Aggregation: unifica y deduplica nodos que comparten el mismo @id.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodos crudos.
	 * @return array<int, array<string, mixed>>
	 */
	private function aggregate_and_deduplicate(array $nodes): array {
		$by_id      = [];
		$without_id = [];

		foreach ($nodes as $node) {
			if (!is_array($node) || empty($node)) {
				continue;
			}
			if (!empty($node['@id']) && is_string($node['@id'])) {
				$id = $node['@id'];
				if (isset($by_id[$id])) {
					$by_id[$id] = array_merge($by_id[$id], $node);
				} else {
					$by_id[$id] = $node;
				}
			} else {
				$without_id[] = $node;
			}
		}

		return array_merge(array_values($by_id), $without_id);
	}

	/**
	 * Elimina recursivamente claves vacías o nulas del JSON-LD.
	 *
	 * @param mixed $data Nodo o valor.
	 * @return mixed
	 */
	private function clean_empty(mixed $data): mixed {
		if (!is_array($data)) {
			return $data;
		}

		$cleaned = [];
		foreach ($data as $k => $v) {
			$val = $this->clean_empty($v);
			if ($val === '' || $val === null || (is_array($val) && empty($val))) {
				continue;
			}
			$cleaned[$k] = $val;
		}

		return $cleaned;
	}

	private function get_current_url(): string {
		if (is_singular()) {
			$link = get_permalink();
			if (is_string($link)) {
				return $link;
			}
		}
		return home_url('/');
	}
}
