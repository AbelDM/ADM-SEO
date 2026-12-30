<?php
/**
 * Orquestador principal de ADM SEO (Singleton).
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

use AdmSeo\Admin\Columns;
use AdmSeo\Admin\DashboardPage;
use AdmSeo\Admin\Menu;
use AdmSeo\Admin\PostMetabox;
use AdmSeo\Api\Phase2Controller;
use AdmSeo\Api\Phase3Controller;
use AdmSeo\Api\Phase4Controller;
use AdmSeo\Api\SettingsController;
use AdmSeo\Frontend\HeadManager;
use AdmSeo\Frontend\Replacer;
use AdmSeo\Modules\Ai\AiClient;
use AdmSeo\Modules\Audit\BrokenLinkScanner;
use AdmSeo\Modules\Audit\ContentAudit;
use AdmSeo\Modules\Audit\ImageSeo;
use AdmSeo\Modules\Audit\LinkIndexer;
use AdmSeo\Modules\Audit\TaskList;
use AdmSeo\Modules\Geo\LlmsTxt;
use AdmSeo\Modules\Geo\RobotsManager;
use AdmSeo\Modules\Migration\Importer;
use AdmSeo\Modules\Redirects\Monitor404;
use AdmSeo\Modules\Redirects\RedirectManager;
use AdmSeo\Modules\Schema\SchemaManager;
use AdmSeo\Modules\Sitemaps\SitemapManager;
use AdmSeo\Modules\Technical\AttachmentRedirect;
use AdmSeo\Modules\Technical\Breadcrumbs;
use AdmSeo\Modules\Technical\FileEditor;
use AdmSeo\Modules\Technical\IndexNow;

if (!defined('ABSPATH')) {
	exit;
}

final class Plugin {
	private static ?self $instance = null;

	private Settings $settings;
	private ConflictDetector $conflict_detector;
	private Replacer $replacer;
	private Breadcrumbs $breadcrumbs;
	private RedirectManager $redirects;
	private Monitor404 $monitor_404;
	private IndexNow $indexnow;
	private FileEditor $file_editor;
	private LinkIndexer $link_indexer;
	private ContentAudit $content_audit;
	private AiClient $ai_client;
	private Importer $importer;
	private TaskList $task_list;
	private BrokenLinkScanner $broken_scanner;
	private GitHubUpdater $updater;

	private function __construct() {
		$this->settings          = new Settings();
		$this->conflict_detector = new ConflictDetector();
		$this->replacer          = new Replacer($this->settings);
		$this->breadcrumbs       = new Breadcrumbs($this->settings);
		$this->redirects         = new RedirectManager($this->settings);
		$this->monitor_404       = new Monitor404($this->settings);
		$this->indexnow          = new IndexNow($this->settings);
		$this->file_editor       = new FileEditor();
		$this->link_indexer      = new LinkIndexer();
		$this->content_audit     = new ContentAudit($this->settings);
		$this->ai_client         = new AiClient($this->settings);
		$this->importer          = new Importer($this->redirects);
		$this->task_list         = new TaskList($this->settings, $this->conflict_detector);
		$this->broken_scanner    = new BrokenLinkScanner();
		$this->updater           = new GitHubUpdater();
	}

	/**
	 * Obtiene la instancia única del plugin.
	 */
	public static function instance(): self {
		if (self::$instance === null) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Inicializa los servicios del plugin según el contexto (Admin, REST, Frontend).
	 */
	public function boot(): void {
		// Actualizador nativo vía GitHub (info.json).
		$this->updater->register();

		// Controladores REST API.
		(new SettingsController($this->settings, $this->conflict_detector))->register();
		(new Phase2Controller(
			$this->settings,
			$this->redirects,
			$this->monitor_404,
			$this->indexnow,
			$this->file_editor
		))->register();
		(new Phase3Controller(
			$this->ai_client,
			$this->link_indexer,
			$this->content_audit
		))->register();
		(new Phase4Controller(
			$this->importer,
			$this->task_list,
			$this->broken_scanner,
			$this->updater
		))->register();

		// Módulos globales.
		if ($this->settings->is_module_enabled('sitemaps')) {
			(new SitemapManager($this->settings))->register();
			$this->indexnow->register();
			(new AttachmentRedirect($this->settings))->register();
		}

		if ($this->settings->is_module_enabled('geo_ai')) {
			(new LlmsTxt($this->settings))->register();
			(new RobotsManager($this->settings))->register();
		}

		if ($this->settings->is_module_enabled('breadcrumbs')) {
			$this->breadcrumbs->register();
		}

		if ($this->settings->is_module_enabled('redirects_404')) {
			$this->redirects->register();
			$this->monitor_404->register();
		}

		if ($this->settings->is_module_enabled('content_audit')) {
			$this->link_indexer->register();
			(new ImageSeo($this->settings))->register();
		}

		// Servicios de administración.
		if (is_admin()) {
			$this->conflict_detector->register();

			$dashboard = new DashboardPage($this->settings, $this->conflict_detector, $this->task_list, $this->updater);
			$menu      = new Menu($this->settings, $dashboard);
			$menu->register();

			if ($this->settings->is_module_enabled('meta_social')) {
				$metabox = new PostMetabox($this->settings, $this->replacer);
				$metabox->register();

				$columns = new Columns($this->settings);
				$columns->register();
			}

			add_action('admin_init', [$this, 'maybe_redirect_to_wizard']);
		}

		// Servicios exclusivos de frontend (<head> limpio y Schema JSON-LD).
		if (!is_admin()) {
			if ($this->settings->is_module_enabled('meta_social')) {
				(new HeadManager($this->settings, $this->replacer, $this->conflict_detector))->register();
			}

			if ($this->settings->is_module_enabled('schema')) {
				(new SchemaManager($this->settings, $this->conflict_detector, $this->breadcrumbs))->register();
			}
		}
	}

	/**
	 * Redirige una única vez al Setup Wizard tras la activación.
	 */
	public function maybe_redirect_to_wizard(): void {
		if (!get_transient('admseo_activation_redirect')) {
			return;
		}

		delete_transient('admseo_activation_redirect');

		if (
			!current_user_can('manage_options')
			|| wp_doing_ajax()
			|| is_network_admin()
			|| isset($_GET['activate-multi']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return;
		}

		wp_safe_redirect(admin_url('admin.php?page=adm-seo&wizard=1'));
		exit;
	}

	public function settings(): Settings {
		return $this->settings;
	}

	public function conflicts(): ConflictDetector {
		return $this->conflict_detector;
	}

	public function replacer(): Replacer {
		return $this->replacer;
	}

	public function breadcrumbs(): Breadcrumbs {
		return $this->breadcrumbs;
	}
}
