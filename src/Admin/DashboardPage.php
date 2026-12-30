<?php
/**
 * Página principal SPA del panel de administración de ADM SEO.
 *
 * @package AdmSeo\Admin
 */

declare(strict_types=1);

namespace AdmSeo\Admin;

use AdmSeo\Api\SettingsController;
use AdmSeo\Core\ConflictDetector;
use AdmSeo\Core\Database;
use AdmSeo\Core\GitHubUpdater;
use AdmSeo\Core\Settings;
use AdmSeo\Modules\Audit\TaskList;

if (!defined('ABSPATH')) {
	exit;
}

final class DashboardPage {
	public function __construct(
		private readonly Settings $settings,
		private readonly ConflictDetector $conflicts,
		private readonly TaskList $task_list,
		private readonly GitHubUpdater $updater
	) {}

	/**
	 * Renderiza el contenedor raíz donde se monta la interfaz JS moderna.
	 */
	public function render(): void {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('No tienes permisos para acceder a esta página.', 'adm-seo'));
		}

		$theme = (string) $this->settings->get('ui.theme', 'light');
		?>
		<div class="wrap admseo-wrap" data-admseo-theme="<?php echo esc_attr($theme); ?>">
			<div id="admseo-app" class="admseo-app-root" aria-live="polite">
				<noscript>
					<div class="notice notice-error">
						<p><?php esc_html_e('ADM SEO requiere JavaScript habilitado para mostrar el panel de control.', 'adm-seo'); ?></p>
					</div>
				</noscript>
			</div>
		</div>
		<?php
	}

	/**
	 * Prepara el estado inicial real para hidratar la aplicación sin recargas ni datos falsos.
	 *
	 * @return array<string, mixed>
	 */
	public function get_localized_data(): array {
		global $wp_version;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$force_wizard = isset($_GET['wizard']) && sanitize_text_field(wp_unslash((string) $_GET['wizard'])) === '1';

		$all_settings = $this->settings->all();
		$has_ai_key   = !empty($all_settings['ai']['api_key_enc']);
		// Nunca exponer el secreto cifrado al navegador.
		if (isset($all_settings['ai']['api_key_enc'])) {
			$all_settings['ai']['api_key_enc'] = '';
		}

		return [
			'restUrl'      => esc_url_raw(rest_url(SettingsController::NAMESPACE . '/')),
			'nonce'        => wp_create_nonce('wp_rest'),
			'version'      => ADMSEO_VERSION,
			'phpVersion'   => PHP_VERSION,
			'wpVersion'    => (string) $wp_version,
			'siteName'     => (string) get_bloginfo('name'),
			'siteDesc'     => (string) get_bloginfo('description'),
			'siteUrl'      => esc_url_raw(home_url('/')),
			'iconUrl'      => esc_url_raw(ADMSEO_URL . 'assets/images/adm-seo-icon.svg'),
			'brandLabel'   => $this->settings->get_brand_label(),
			'settings'     => $all_settings,
			'hasAiKey'     => $has_ai_key,
			'conflicts'    => $this->conflicts->get_active_conflicts(),
			'importable'   => $this->conflicts->detect_importable_data(),
			'tasks'        => $this->task_list->get_tasks(),
			'updateUrl'    => $this->updater->get_info_url(),
			'tables'       => Database::get_tables_status(),
			'openWizard'   => $force_wizard || !$this->settings->get('ui.wizard_completed', false),
			'supportPhone' => '+51 994447715',
			'supportUrl'   => 'https://wa.me/51994447715',
		];
	}
}
