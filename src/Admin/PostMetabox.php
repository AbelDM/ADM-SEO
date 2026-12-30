<?php
/**
 * Metabox SEO en el editor de entradas, páginas y CPTs con vista previa en vivo.
 *
 * Compatible con Gutenberg y Editor Clásico. Encola assets solo en pantallas de edición.
 *
 * @package AdmSeo\Admin
 */

declare(strict_types=1);

namespace AdmSeo\Admin;

use AdmSeo\Core\Settings;
use AdmSeo\Frontend\Replacer;
use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class PostMetabox {
	private const NONCE_ACTION = 'admseo_save_post_meta';
	private const NONCE_FIELD  = 'admseo_meta_nonce';

	public function __construct(
		private readonly Settings $settings,
		private readonly Replacer $replacer
	) {}

	/**
	 * Registra hooks del metabox, guardado y encolado condicional.
	 */
	public function register(): void {
		add_action('add_meta_boxes', [$this, 'add_meta_box']);
		add_action('save_post', [$this, 'save_meta_box'], 10, 2);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
	}

	/**
	 * Registra el metabox en todos los tipos de contenido públicos.
	 */
	public function add_meta_box(): void {
		$post_types = get_post_types(['public' => true], 'names');
		unset($post_types['attachment']);

		$brand = $this->settings->get_brand_label();

		foreach ($post_types as $post_type) {
			add_meta_box(
				'admseo_post_metabox',
				$brand,
				[$this, 'render_meta_box'],
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Encola CSS/JS del metabox estrictamente en pantallas de edición de posts.
	 *
	 * @param string $hook Pantalla actual.
	 */
	public function enqueue_assets(string $hook): void {
		if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'admseo-metabox',
			ADMSEO_URL . 'assets/css/metabox.css',
			[],
			ADMSEO_VERSION
		);

		wp_enqueue_script(
			'admseo-metabox',
			ADMSEO_URL . 'assets/js/metabox.js',
			[],
			ADMSEO_VERSION,
			true
		);

		global $post;
		$post_obj = $post instanceof WP_Post ? $post : null;

		$site_name = trim((string) $this->settings->get('site.brand_name', ''));
		if ($site_name === '') {
			$site_name = (string) get_bloginfo('name');
		}

		$permalink   = $post_obj ? (string) get_permalink($post_obj) : home_url('/');
		$featured    = $post_obj ? (string) get_the_post_thumbnail_url($post_obj, 'large') : '';
		$author_name = $post_obj ? (string) get_the_author_meta('display_name', (int) $post_obj->post_author) : wp_get_current_user()->display_name;
		$post_title  = $post_obj ? (string) $post_obj->post_title : '';
		$excerpt     = $post_obj ? $this->replacer->replace('%%excerpt%%', $post_obj) : '';
		$category    = $post_obj ? $this->replacer->replace('%%category%%', $post_obj) : '';

		$ai_ready = $this->settings->is_module_enabled('ai_byok')
			&& !empty($this->settings->get('ai.api_key_enc', ''))
			&& trim((string) $this->settings->get('ai.model', '')) !== '';

		wp_localize_script(
			'admseo-metabox',
			'admSeoMetaboxData',
			[
				'postId'       => $post_obj ? $post_obj->ID : 0,
				'restUrl'      => esc_url_raw(rest_url('adm-seo/v1/')),
				'nonce'        => wp_create_nonce('wp_rest'),
				'aiReady'      => $ai_ready,
				'uiMode'       => (string) $this->settings->get('ui.mode', 'basic'),
				'siteName'     => $site_name,
				'siteDesc'     => (string) get_bloginfo('description'),
				'siteUrl'      => esc_url_raw(home_url('/')),
				'permalink'    => esc_url_raw($permalink),
				'slug'         => $post_obj ? $post_obj->post_name : '',
				'separator'    => (string) $this->settings->get('site.separator', '-'),
				'defaultTitle' => (string) $this->settings->get(
					($post_obj && $post_obj->post_type === 'page') ? 'titles.page_title' : 'titles.post_title',
					'%%title%% %%sep%% %%sitename%%'
				),
				'defaultDesc'  => (string) $this->settings->get(
					($post_obj && $post_obj->post_type === 'page') ? 'titles.page_description' : 'titles.post_description',
					'%%excerpt%%'
				),
				'defaultImage' => esc_url_raw((string) $this->settings->get('social.default_image', '')),
				'featuredImg'  => esc_url_raw($featured),
				'postTitle'    => $post_title,
				'postExcerpt'  => $excerpt,
				'category'     => $category,
				'author'       => $author_name,
				'currentYear'  => gmdate('Y'),
			]
		);
	}

	/**
	 * Renderiza el HTML del metabox con pestañas General, Social y Avanzado.
	 *
	 * @param WP_Post $post Post actual.
	 */
	public function render_meta_box(WP_Post $post): void {
		wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);

		$title         = (string) get_post_meta($post->ID, '_admseo_title', true);
		$description   = (string) get_post_meta($post->ID, '_admseo_description', true);
		$canonical     = (string) get_post_meta($post->ID, '_admseo_canonical', true);
		$og_title      = (string) get_post_meta($post->ID, '_admseo_og_title', true);
		$og_desc       = (string) get_post_meta($post->ID, '_admseo_og_description', true);
		$og_image      = (string) get_post_meta($post->ID, '_admseo_og_image', true);
		$twitter_card  = (string) get_post_meta($post->ID, '_admseo_twitter_card', true);
		$noindex       = (bool) get_post_meta($post->ID, '_admseo_noindex', true);
		$nofollow      = (bool) get_post_meta($post->ID, '_admseo_nofollow', true);
		$noarchive     = (bool) get_post_meta($post->ID, '_admseo_noarchive', true);
		$nosnippet     = (bool) get_post_meta($post->ID, '_admseo_nosnippet', true);
		$noimageindex  = (bool) get_post_meta($post->ID, '_admseo_noimageindex', true);
		$schema_type   = (string) get_post_meta($post->ID, '_admseo_schema_type', true);
		$cornerstone   = (bool) get_post_meta($post->ID, '_admseo_cornerstone', true);
		$keywords_json = (string) get_post_meta($post->ID, '_admseo_keywords', true);
		if ($keywords_json === '') {
			$keywords_json = '[]';
		}
		$score         = (int) (get_post_meta($post->ID, '_admseo_score', true) ?: self::calculate_base_score($post->ID));
		$ui_mode       = (string) $this->settings->get('ui.mode', 'basic');
		$score_class   = self::get_score_class($score);
		$ai_ready      = $this->settings->is_module_enabled('ai_byok')
			&& !empty($this->settings->get('ai.api_key_enc', ''))
			&& trim((string) $this->settings->get('ai.model', '')) !== '';
		?>
		<div class="admseo-mb" data-ui-mode="<?php echo esc_attr($ui_mode); ?>">
			<div class="admseo-mb-header">
				<div class="admseo-mb-tabs" role="tablist">
					<button type="button" class="admseo-mb-tab is-active" data-tab="general" role="tab" aria-selected="true">
						General y SERP
					</button>
					<button type="button" class="admseo-mb-tab" data-tab="analyzer" role="tab" aria-selected="false">
						Keywords y Legibilidad
					</button>
					<button type="button" class="admseo-mb-tab" data-tab="links" role="tab" aria-selected="false">
						Enlaces Internos
					</button>
					<button type="button" class="admseo-mb-tab" data-tab="social" role="tab" aria-selected="false">
						Social (OG / X / Slack)
					</button>
					<button type="button" class="admseo-mb-tab<?php echo $ui_mode === 'basic' ? ' admseo-mb-advanced-only' : ''; ?>" data-tab="advanced" role="tab" aria-selected="false">
						Avanzado y Robots
					</button>
				</div>
				<div class="admseo-mb-score-wrap">
					<span class="admseo-score-pill admseo-score-<?php echo esc_attr($score_class); ?>" id="admseo-mb-score-pill">
						SEO: <strong id="admseo-mb-score-val"><?php echo esc_html((string) $score); ?></strong>/100
					</span>
				</div>
			</div>

			<!-- TAB: GENERAL Y SERP -->
			<div class="admseo-mb-panel is-active" data-panel="general">
				<div class="admseo-preview-box">
					<div class="admseo-preview-toolbar">
						<span class="admseo-preview-label">Vista previa en Google</span>
						<div class="admseo-segmented">
							<button type="button" class="is-active" data-serp-mode="desktop">Escritorio</button>
							<button type="button" data-serp-mode="mobile">Móvil</button>
						</div>
					</div>
					<div class="admseo-serp-card is-desktop" id="admseo-serp-preview">
						<div class="admseo-serp-site">
							<span class="admseo-serp-favicon"></span>
							<div>
								<div class="admseo-serp-brand" data-preview="site-name"></div>
								<div class="admseo-serp-url" data-preview="url"></div>
							</div>
						</div>
						<div class="admseo-serp-title" data-preview="title"></div>
						<div class="admseo-serp-desc" data-preview="desc"></div>
					</div>
				</div>

				<div class="admseo-field">
					<div class="admseo-field-head">
						<label for="admseo_title">Título SEO</label>
						<div style="display:flex;align-items:center;gap:8px;">
							<?php if ($ai_ready) : ?>
								<button type="button" class="button button-small admseo-ai-btn" data-ai-task="title">✨ IA Título</button>
							<?php endif; ?>
							<span class="admseo-counter" id="admseo-title-counter">0 / 60</span>
						</div>
					</div>
					<input
						type="text"
						id="admseo_title"
						name="admseo_title"
						class="admseo-input"
						value="<?php echo esc_attr($title); ?>"
						placeholder="%%title%% %%sep%% %%sitename%%"
					/>
					<div class="admseo-meter"><div class="admseo-meter-bar" id="admseo-title-bar"></div></div>
					<div class="admseo-var-chips" data-target="admseo_title">
						<button type="button" data-var="%%title%%">+ Título</button>
						<button type="button" data-var="%%sep%%">+ Separador</button>
						<button type="button" data-var="%%sitename%%">+ Sitio</button>
						<button type="button" data-var="%%category%%">+ Categoría</button>
						<button type="button" data-var="%%currentyear%%">+ Año</button>
					</div>
				</div>

				<div class="admseo-field">
					<div class="admseo-field-head">
						<label for="admseo_description">Metadescripción</label>
						<div style="display:flex;align-items:center;gap:8px;">
							<?php if ($ai_ready) : ?>
								<button type="button" class="button button-small admseo-ai-btn" data-ai-task="description">✨ IA Descripción</button>
							<?php endif; ?>
							<span class="admseo-counter" id="admseo-desc-counter">0 / 160</span>
						</div>
					</div>
					<textarea
						id="admseo_description"
						name="admseo_description"
						class="admseo-textarea"
						rows="3"
						placeholder="Describe brevemente el contenido para mejorar el CTR en resultados de búsqueda..."
					><?php echo esc_textarea($description); ?></textarea>
					<div class="admseo-meter"><div class="admseo-meter-bar" id="admseo-desc-bar"></div></div>
				</div>

				<div class="admseo-field" style="margin-top:10px;">
					<label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;">
						<input type="checkbox" name="admseo_cornerstone" value="1" <?php checked($cornerstone); ?> />
						Marcar como Contenido Pilar (Cornerstone)
					</label>
				</div>
			</div>

			<!-- TAB: KEYWORDS Y LEGIBILIDAD (MULTI-KEYWORD ILIMITADO) -->
			<div class="admseo-mb-panel" data-panel="analyzer">
				<input type="hidden" id="admseo_keywords_json" name="admseo_keywords_json" value="<?php echo esc_attr($keywords_json); ?>" />
				<div class="admseo-field">
					<div class="admseo-field-head">
						<label>Palabras clave objetivo (ilimitadas) y sinónimos</label>
						<button type="button" class="button button-small" id="admseo-add-kw-btn">+ Añadir palabra clave</button>
					</div>
					<div id="admseo-kw-list" class="admseo-kw-list"></div>
				</div>
				<div class="admseo-analysis-summary">
					<div class="admseo-analysis-box">
						<span>Puntuación SEO</span>
						<strong id="admseo-live-seo-score">0 / 100</strong>
					</div>
					<div class="admseo-analysis-box">
						<span>Legibilidad (ES)</span>
						<strong id="admseo-live-read-score">0 / 100</strong>
					</div>
					<div class="admseo-analysis-box">
						<span>Palabras</span>
						<strong id="admseo-live-word-count">0</strong>
					</div>
				</div>
				<ul class="admseo-checklist" id="admseo-live-checklist"></ul>
			</div>

			<!-- TAB: SUGERENCIAS DE ENLACES INTERNOS -->
			<div class="admseo-mb-panel" data-panel="links">
				<div class="admseo-field-head" style="margin-bottom:10px;">
					<span class="admseo-field-label" style="margin:0;">Sugerencias de enlaces internos (índice SQL)</span>
					<button type="button" class="button button-small" id="admseo-refresh-links">Actualizar sugerencias</button>
				</div>
				<div id="admseo-link-suggestions" class="admseo-link-suggestions">
					<p class="description">Haz clic en "Actualizar sugerencias" para consultar contenidos relacionados aún no enlazados.</p>
				</div>
			</div>

			<!-- TAB: SOCIAL -->
			<div class="admseo-mb-panel" data-panel="social">
				<div class="admseo-preview-box">
					<div class="admseo-preview-toolbar">
						<span class="admseo-preview-label">Vista previa en redes sociales</span>
						<div class="admseo-segmented">
							<button type="button" class="is-active" data-social-mode="og">Facebook / WhatsApp</button>
							<button type="button" data-social-mode="twitter">Twitter / X</button>
							<button type="button" data-social-mode="slack">Slack</button>
						</div>
					</div>
					<div class="admseo-social-card is-og" id="admseo-social-preview">
						<div class="admseo-social-media" id="admseo-social-img-box">
							<span class="admseo-social-img-empty">Sin imagen social configurada</span>
						</div>
						<div class="admseo-social-body">
							<div class="admseo-social-domain" data-social="domain"></div>
							<div class="admseo-social-title" data-social="title"></div>
							<div class="admseo-social-desc" data-social="desc"></div>
							<div class="admseo-social-slack-meta" data-social="slack-meta"></div>
						</div>
					</div>
				</div>

				<div class="admseo-field">
					<label for="admseo_og_title">Título Social (Open Graph / X)</label>
					<input
						type="text"
						id="admseo_og_title"
						name="admseo_og_title"
						class="admseo-input"
						value="<?php echo esc_attr($og_title); ?>"
						placeholder="Si se deja vacío se usará el Título SEO"
					/>
				</div>

				<div class="admseo-field">
					<label for="admseo_og_description">Descripción Social</label>
					<textarea
						id="admseo_og_description"
						name="admseo_og_description"
						class="admseo-textarea"
						rows="2"
						placeholder="Si se deja vacío se usará la Metadescripción"
					><?php echo esc_textarea($og_desc); ?></textarea>
				</div>

				<div class="admseo-field">
					<label for="admseo_og_image">Imagen Social (recomendado 1200×630 px)</label>
					<div class="admseo-media-row">
						<input
							type="url"
							id="admseo_og_image"
							name="admseo_og_image"
							class="admseo-input"
							value="<?php echo esc_attr($og_image); ?>"
							placeholder="https://..."
						/>
						<button type="button" class="button" id="admseo-pick-og-image">Seleccionar imagen</button>
					</div>
				</div>

				<div class="admseo-field">
					<label for="admseo_twitter_card">Formato de tarjeta Twitter / X</label>
					<select id="admseo_twitter_card" name="admseo_twitter_card" class="admseo-select">
						<option value="" <?php selected($twitter_card, ''); ?>>Usar ajuste global</option>
						<option value="summary_large_image" <?php selected($twitter_card, 'summary_large_image'); ?>>Imagen grande (summary_large_image)</option>
						<option value="summary" <?php selected($twitter_card, 'summary'); ?>>Tarjeta compacta (summary)</option>
					</select>
				</div>
			</div>

			<!-- TAB: AVANZADO Y ROBOTS -->
			<div class="admseo-mb-panel" data-panel="advanced">
				<div class="admseo-field">
					<label for="admseo_schema_type">Tipo de Schema.org (JSON-LD)</label>
					<select id="admseo_schema_type" name="admseo_schema_type" class="admseo-select">
						<option value="" <?php selected($schema_type, ''); ?>>Automático (según tipo de contenido)</option>
						<option value="Article" <?php selected($schema_type, 'Article'); ?>>Article</option>
						<option value="NewsArticle" <?php selected($schema_type, 'NewsArticle'); ?>>NewsArticle</option>
						<option value="BlogPosting" <?php selected($schema_type, 'BlogPosting'); ?>>BlogPosting</option>
						<option value="FAQPage" <?php selected($schema_type, 'FAQPage'); ?>>FAQPage (preguntas en H2/H3 + párrafo)</option>
						<option value="HowTo" <?php selected($schema_type, 'HowTo'); ?>>HowTo</option>
						<option value="Event" <?php selected($schema_type, 'Event'); ?>>Event</option>
						<option value="JobPosting" <?php selected($schema_type, 'JobPosting'); ?>>JobPosting</option>
						<option value="Course" <?php selected($schema_type, 'Course'); ?>>Course</option>
						<option value="Product" <?php selected($schema_type, 'Product'); ?>>Product (WooCommerce)</option>
						<option value="none" <?php selected($schema_type, 'none'); ?>>Ninguno (solo WebPage)</option>
					</select>
				</div>

				<div class="admseo-field">
					<label for="admseo_canonical">URL Canónica personalizada</label>
					<input
						type="url"
						id="admseo_canonical"
						name="admseo_canonical"
						class="admseo-input"
						value="<?php echo esc_attr($canonical); ?>"
						placeholder="Dejar vacío para usar el enlace permanente actual"
					/>
				</div>

				<div class="admseo-field">
					<span class="admseo-field-label">Directivas Robots</span>
					<div class="admseo-checkbox-grid">
						<label><input type="checkbox" name="admseo_noindex" value="1" <?php checked($noindex); ?> /> <code>noindex</code> (No indexar en buscadores)</label>
						<label><input type="checkbox" name="admseo_nofollow" value="1" <?php checked($nofollow); ?> /> <code>nofollow</code> (No seguir enlaces)</label>
						<label><input type="checkbox" name="admseo_noarchive" value="1" <?php checked($noarchive); ?> /> <code>noarchive</code> (No guardar caché)</label>
						<label><input type="checkbox" name="admseo_nosnippet" value="1" <?php checked($nosnippet); ?> /> <code>nosnippet</code> (Sin fragmento en SERP)</label>
						<label><input type="checkbox" name="admseo_noimageindex" value="1" <?php checked($noimageindex); ?> /> <code>noimageindex</code> (No indexar imágenes)</label>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Guarda los metadatos SEO validando nonce, autosave y capacidades del usuario.
	 *
	 * @param int     $post_id ID del post.
	 * @param WP_Post $post    Objeto post.
	 */
	public function save_meta_box(int $post_id, WP_Post $post): void {
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}

		if (wp_is_post_revision($post_id)) {
			return;
		}

		if (
			!isset($_POST[self::NONCE_FIELD])
			|| !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST[self::NONCE_FIELD])), self::NONCE_ACTION)
		) {
			return;
		}

		if (!current_user_can('edit_post', $post_id)) {
			return;
		}

		$text_fields = [
			'admseo_title'          => '_admseo_title',
			'admseo_description'    => '_admseo_description',
			'admseo_og_title'       => '_admseo_og_title',
			'admseo_og_description' => '_admseo_og_description',
		];

		foreach ($text_fields as $input_key => $meta_key) {
			if (isset($_POST[$input_key])) {
				$value = sanitize_text_field(wp_unslash((string) $_POST[$input_key]));
				if ($value !== '') {
					update_post_meta($post_id, $meta_key, $value);
				} else {
					delete_post_meta($post_id, $meta_key);
				}
			}
		}

		$url_fields = [
			'admseo_canonical' => '_admseo_canonical',
			'admseo_og_image'  => '_admseo_og_image',
		];

		foreach ($url_fields as $input_key => $meta_key) {
			if (isset($_POST[$input_key])) {
				$value = esc_url_raw(wp_unslash((string) $_POST[$input_key]));
				if ($value !== '') {
					update_post_meta($post_id, $meta_key, $value);
				} else {
					delete_post_meta($post_id, $meta_key);
				}
			}
		}

		if (isset($_POST['admseo_twitter_card'])) {
			$card = sanitize_text_field(wp_unslash((string) $_POST['admseo_twitter_card']));
			if (in_array($card, ['summary_large_image', 'summary'], true)) {
				update_post_meta($post_id, '_admseo_twitter_card', $card);
			} else {
				delete_post_meta($post_id, '_admseo_twitter_card');
			}
		}

		if (isset($_POST['admseo_schema_type'])) {
			$allowed_schema = ['Article', 'NewsArticle', 'BlogPosting', 'FAQPage', 'HowTo', 'Event', 'JobPosting', 'Course', 'Product', 'none'];
			$schema         = sanitize_text_field(wp_unslash((string) $_POST['admseo_schema_type']));
			if (in_array($schema, $allowed_schema, true)) {
				update_post_meta($post_id, '_admseo_schema_type', $schema);
			} else {
				delete_post_meta($post_id, '_admseo_schema_type');
			}
		}

		$bool_fields = [
			'admseo_noindex'      => '_admseo_noindex',
			'admseo_nofollow'     => '_admseo_nofollow',
			'admseo_noarchive'    => '_admseo_noarchive',
			'admseo_nosnippet'    => '_admseo_nosnippet',
			'admseo_noimageindex' => '_admseo_noimageindex',
			'admseo_cornerstone'  => '_admseo_cornerstone',
		];

		foreach ($bool_fields as $input_key => $meta_key) {
			if (!empty($_POST[$input_key])) {
				update_post_meta($post_id, $meta_key, '1');
			} else {
				delete_post_meta($post_id, $meta_key);
			}
		}

		// Guardar palabras clave ilimitadas + sinónimos sanitizados.
		$keywords = [];
		if (isset($_POST['admseo_keywords_json'])) {
			$decoded = json_decode(wp_unslash((string) $_POST['admseo_keywords_json']), true);
			if (is_array($decoded)) {
				foreach ($decoded as $item) {
					if (!is_array($item)) {
						continue;
					}
					$kw = sanitize_text_field((string) ($item['keyword'] ?? ''));
					if ($kw === '') {
						continue;
					}
					$keywords[] = [
						'keyword'  => $kw,
						'synonyms' => sanitize_text_field((string) ($item['synonyms'] ?? '')),
					];
				}
			}
			if (!empty($keywords)) {
				update_post_meta($post_id, '_admseo_keywords', wp_json_encode($keywords, JSON_UNESCAPED_UNICODE));
			} else {
				delete_post_meta($post_id, '_admseo_keywords');
			}
		}

		// Recalcular puntuación SEO con el analizador multi-keyword completo.
		$analyzer = new \AdmSeo\Modules\Analyzer\ContentAnalyzer();
		$report   = $analyzer->analyze_post($post, $keywords);
		$score    = !empty($_POST['admseo_noindex']) ? 0 : (int) $report['score'];
		update_post_meta($post_id, '_admseo_score', $score);
	}

	/**
	 * Calcula una puntuación SEO base 0-100 en Fase 1 (título, descripción, imagen y estado indexable).
	 * En Fase 3 se integrará el analizador multi-keyword y legibilidad completo.
	 *
	 * @param int $post_id ID del post.
	 */
	public static function calculate_base_score(int $post_id): int {
		$post = get_post($post_id);
		if (!$post instanceof WP_Post) {
			return 0;
		}

		if ((bool) get_post_meta($post_id, '_admseo_noindex', true)) {
			return 0;
		}

		$score = 0;

		$title = trim((string) get_post_meta($post_id, '_admseo_title', true));
		if ($title === '') {
			$title = trim($post->post_title);
		}
		$title_len = mb_strlen($title, 'UTF-8');
		if ($title_len >= 30 && $title_len <= 60) {
			$score += 35;
		} elseif ($title_len > 0) {
			$score += 20;
		}

		$desc = trim((string) get_post_meta($post_id, '_admseo_description', true));
		$desc_len = mb_strlen($desc, 'UTF-8');
		if ($desc_len >= 120 && $desc_len <= 160) {
			$score += 35;
		} elseif ($desc_len > 0) {
			$score += 20;
		}

		$has_image = trim((string) get_post_meta($post_id, '_admseo_og_image', true)) !== ''
			|| has_post_thumbnail($post_id);
		if ($has_image) {
			$score += 15;
		}

		$word_count = str_word_count(wp_strip_all_tags(strip_shortcodes($post->post_content)));
		if ($word_count >= 300) {
			$score += 15;
		} elseif ($word_count >= 100) {
			$score += 8;
		}

		return min(100, $score);
	}

	/**
	 * Devuelve la clase de semáforo (good | warn | bad) para una puntuación 0-100.
	 */
	public static function get_score_class(int $score): string {
		if ($score >= 80) {
			return 'good';
		}
		if ($score >= 50) {
			return 'warn';
		}
		return 'bad';
	}
}
