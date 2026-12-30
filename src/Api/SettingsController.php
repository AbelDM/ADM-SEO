<?php
/**
 * Controlador REST API para ajustes, módulos, Setup Wizard y diagnóstico del sistema.
 *
 * @package AdmSeo\Api
 */

declare(strict_types=1);

namespace AdmSeo\Api;

use AdmSeo\Core\ConflictDetector;
use AdmSeo\Core\Database;
use AdmSeo\Core\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if (!defined('ABSPATH')) {
	exit;
}

final class SettingsController {
	public const NAMESPACE = 'adm-seo/v1';

	public function __construct(
		private readonly Settings $settings,
		private readonly ConflictDetector $conflicts
	) {}

	/**
	 * Registra los endpoints REST de ADM SEO.
	 */
	public function register(): void {
		add_action('rest_api_init', [$this, 'register_routes']);
	}

	/**
	 * Define las rutas y permisos del controlador.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [$this, 'get_settings'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [$this, 'save_settings'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/modules',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'toggle_modules'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/wizard',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'complete_wizard'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/system-status',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [$this, 'get_system_status'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);
	}

	/**
	 * Verifica capacidad manage_options y nonce REST en cada petición.
	 *
	 * @param WP_REST_Request $request Petición REST.
	 * @return bool|WP_Error
	 */
	public function check_admin_permission(WP_REST_Request $request): bool|WP_Error {
		if (!current_user_can('manage_options')) {
			return new WP_Error(
				'admseo_forbidden',
				'No tienes permisos suficientes para administrar ADM SEO.',
				['status' => 403]
			);
		}

		$nonce = $request->get_header('X-WP-Nonce');
		if (!is_string($nonce) || !wp_verify_nonce($nonce, 'wp_rest')) {
			return new WP_Error(
				'admseo_invalid_nonce',
				'Token de seguridad inválido o expirado. Recarga la página.',
				['status' => 403]
			);
		}

		return true;
	}

	/**
	 * GET /adm-seo/v1/settings
	 */
	public function get_settings(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success'  => true,
				'settings' => $this->mask_secrets($this->settings->all()),
			],
			200
		);
	}

	/**
	 * POST /adm-seo/v1/settings
	 *
	 * @param WP_REST_Request $request Petición con payload JSON.
	 */
	public function save_settings(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload)) {
			return new WP_Error(
				'admseo_invalid_payload',
				'El cuerpo de la petición debe ser un objeto JSON válido.',
				['status' => 400]
			);
		}

		// Nunca permitir sobrescribir api_key_enc desde /settings (solo vía /ai/save-key).
		if (isset($payload['ai']) && is_array($payload['ai'])) {
			unset($payload['ai']['api_key_enc']);
		}

		$saved = $this->settings->update($payload);

		return new WP_REST_Response(
			[
				'success'  => true,
				'message'  => 'Ajustes guardados correctamente.',
				'settings' => $this->mask_secrets($saved),
			],
			200
		);
	}

	/**
	 * Oculta secretos cifrados antes de serializar ajustes a la REST API.
	 *
	 * @param array<string, mixed> $settings Ajustes.
	 * @return array<string, mixed>
	 */
	private function mask_secrets(array $settings): array {
		if (isset($settings['ai']) && is_array($settings['ai'])) {
			$settings['ai']['api_key_enc'] = '';
		}
		return $settings;
	}

	/**
	 * POST /adm-seo/v1/modules
	 *
	 * @param WP_REST_Request $request Petición con mapa de módulos.
	 */
	public function toggle_modules(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload) || !isset($payload['modules']) || !is_array($payload['modules'])) {
			return new WP_Error(
				'admseo_invalid_modules',
				'Se requiere el objeto modules.',
				['status' => 400]
			);
		}

		$saved = $this->settings->update(['modules' => $payload['modules']]);

		return new WP_REST_Response(
			[
				'success'  => true,
				'message'  => 'Estado de módulos actualizado.',
				'settings' => $saved,
			],
			200
		);
	}

	/**
	 * POST /adm-seo/v1/wizard
	 *
	 * Guarda los 4 pasos del Setup Wizard y lo marca como completado.
	 *
	 * @param WP_REST_Request $request Petición con datos del asistente.
	 */
	public function complete_wizard(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload)) {
			return new WP_Error(
				'admseo_invalid_wizard',
				'Datos del asistente inválidos.',
				['status' => 400]
			);
		}

		$update = [
			'ui' => [
				'wizard_completed' => true,
			],
		];

		if (isset($payload['site']) && is_array($payload['site'])) {
			$update['site'] = $payload['site'];
		}

		if (isset($payload['social']) && is_array($payload['social'])) {
			$update['social'] = $payload['social'];
		}

		if (isset($payload['modules']) && is_array($payload['modules'])) {
			$update['modules'] = $payload['modules'];
		}

		$saved = $this->settings->update($update);

		return new WP_REST_Response(
			[
				'success'  => true,
				'message'  => 'Configuración inicial completada.',
				'settings' => $saved,
			],
			200
		);
	}

	/**
	 * GET /adm-seo/v1/system-status
	 */
	public function get_system_status(): WP_REST_Response {
		global $wp_version;

		return new WP_REST_Response(
			[
				'success'    => true,
				'version'    => ADMSEO_VERSION,
				'db_version' => (string) get_option('admseo_db_version', ADMSEO_DB_VERSION),
				'php'        => PHP_VERSION,
				'wordpress'  => (string) $wp_version,
				'openssl'    => function_exists('openssl_encrypt'),
				'tables'     => Database::get_tables_status(),
				'conflicts'  => $this->conflicts->get_active_conflicts(),
				'importable' => $this->conflicts->detect_importable_data(),
			],
			200
		);
	}
}
