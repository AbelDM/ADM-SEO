<?php
/**
 * Controlador REST API para Fase 4:
 * Importador 1 clic (Yoast/Rank Math), Task List SEO, Escáner de Enlaces Rotos y Actualizador GitHub.
 *
 * @package AdmSeo\Api
 */

declare(strict_types=1);

namespace AdmSeo\Api;

use AdmSeo\Core\GitHubUpdater;
use AdmSeo\Modules\Audit\BrokenLinkScanner;
use AdmSeo\Modules\Audit\TaskList;
use AdmSeo\Modules\Migration\Importer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if (!defined('ABSPATH')) {
	exit;
}

final class Phase4Controller {
	public function __construct(
		private readonly Importer $importer,
		private readonly TaskList $task_list,
		private readonly BrokenLinkScanner $broken_scanner,
		private readonly GitHubUpdater $updater
	) {}

	public function register(): void {
		add_action('rest_api_init', [$this, 'register_routes']);
	}

	public function register_routes(): void {
		$ns = SettingsController::NAMESPACE;

		register_rest_route(
			$ns,
			'/tasks',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [$this, 'get_tasks'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/migrate/(?P<source>yoast|rankmath)',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'run_migration'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/audit/broken-links',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [$this, 'get_broken_links'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [$this, 'scan_broken_links'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
			]
		);

		register_rest_route(
			$ns,
			'/system/check-updates',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'check_updates'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);
	}

	public function check_admin_permission(WP_REST_Request $request): bool|WP_Error {
		if (!current_user_can('manage_options')) {
			return new WP_Error('admseo_forbidden', 'Permisos insuficientes.', ['status' => 403]);
		}
		$nonce = $request->get_header('X-WP-Nonce');
		if (!is_string($nonce) || !wp_verify_nonce($nonce, 'wp_rest')) {
			return new WP_Error('admseo_invalid_nonce', 'Token de seguridad inválido.', ['status' => 403]);
		}
		return true;
	}

	public function get_tasks(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => true,
				'tasks'   => $this->task_list->get_tasks(),
			],
			200
		);
	}

	public function run_migration(WP_REST_Request $request): WP_REST_Response {
		$source    = (string) $request['source'];
		$payload   = $request->get_json_params();
		$overwrite = is_array($payload) && !empty($payload['overwrite']);

		$result = $source === 'yoast'
			? $this->importer->import_yoast($overwrite)
			: $this->importer->import_rank_math($overwrite);

		return new WP_REST_Response($result, 200);
	}

	public function get_broken_links(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => true,
				'items'   => $this->broken_scanner->get_broken_links(),
			],
			200
		);
	}

	public function scan_broken_links(): WP_REST_Response {
		$res = $this->broken_scanner->scan_batch(15);
		return new WP_REST_Response(
			[
				'success' => true,
				'items'   => $this->broken_scanner->get_broken_links(),
			] + $res,
			200
		);
	}

	public function check_updates(): WP_REST_Response {
		if (!current_user_can('update_plugins')) {
			return new WP_REST_Response(['ok' => false, 'message' => 'No tienes permisos para buscar actualizaciones de plugins.'], 403);
		}
		$res = $this->updater->force_check();
		return new WP_REST_Response($res, $res['ok'] ? 200 : 400);
	}
}
