<?php
/**
 * Controlador REST API para módulos de Fase 2:
 * Redirecciones (CRUD + CSV/JSON), Monitor 404, IndexNow, Editor robots.txt/.htaccess y Sitemaps.
 *
 * @package AdmSeo\Api
 */

declare(strict_types=1);

namespace AdmSeo\Api;

use AdmSeo\Core\Settings;
use AdmSeo\Modules\Redirects\Monitor404;
use AdmSeo\Modules\Redirects\RedirectManager;
use AdmSeo\Modules\Technical\FileEditor;
use AdmSeo\Modules\Technical\IndexNow;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if (!defined('ABSPATH')) {
	exit;
}

final class Phase2Controller {
	public function __construct(
		private readonly Settings $settings,
		private readonly RedirectManager $redirects,
		private readonly Monitor404 $monitor_404,
		private readonly IndexNow $indexnow,
		private readonly FileEditor $file_editor
	) {}

	public function register(): void {
		add_action('rest_api_init', [$this, 'register_routes']);
	}

	public function register_routes(): void {
		$ns = SettingsController::NAMESPACE;

		// Redirecciones CRUD.
		register_rest_route(
			$ns,
			'/redirects',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [$this, 'list_redirects'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [$this, 'save_redirect'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
			]
		);

		register_rest_route(
			$ns,
			'/redirects/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [$this, 'delete_redirect'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/redirects/import',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'import_redirects'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/redirects/export',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [$this, 'export_redirects'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		// Monitor 404.
		register_rest_route(
			$ns,
			'/logs-404',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [$this, 'list_404'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => [$this, 'clear_404'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
			]
		);

		register_rest_route(
			$ns,
			'/logs-404/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [$this, 'delete_404'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/logs-404/convert',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'convert_404_to_redirect'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		// IndexNow.
		register_rest_route(
			$ns,
			'/indexnow/ping',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'ping_indexnow'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/indexnow/regenerate-key',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'regenerate_indexnow_key'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		// Editor seguro robots.txt / .htaccess.
		register_rest_route(
			$ns,
			'/files/(?P<file>robots|htaccess)',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [$this, 'read_file'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [$this, 'save_file'],
					'permission_callback' => [$this, 'check_admin_permission'],
				],
			]
		);

		// Flush rewrite rules para Sitemaps / llms.txt.
		register_rest_route(
			$ns,
			'/sitemaps/flush',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'flush_rewrites'],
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

	public function list_redirects(WP_REST_Request $request): WP_REST_Response {
		$search = sanitize_text_field((string) $request->get_param('search'));
		$page   = max(1, absint($request->get_param('page') ?? 1));
		return new WP_REST_Response(['success' => true] + $this->redirects->list_items($search, $page), 200);
	}

	public function save_redirect(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload)) {
			return new WP_Error('admseo_bad_request', 'Payload JSON inválido.', ['status' => 400]);
		}

		$res = $this->redirects->create($payload);
		return new WP_REST_Response($res, $res['ok'] ? 200 : 400);
	}

	public function delete_redirect(WP_REST_Request $request): WP_REST_Response {
		$id = absint($request['id']);
		$ok = $this->redirects->delete($id);
		return new WP_REST_Response(['success' => $ok], $ok ? 200 : 404);
	}

	public function import_redirects(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload)) {
			return new WP_Error('admseo_bad_request', 'Datos inválidos.', ['status' => 400]);
		}

		$format  = (string) ($payload['format'] ?? 'csv') === 'json' ? 'json' : 'csv';
		$content = (string) ($payload['content'] ?? '');
		$result  = $this->redirects->import($format, $content);

		return new WP_REST_Response(
			[
				'success'  => true,
				'imported' => $result['imported'],
				'skipped'  => $result['skipped'],
				'message'  => sprintf('Importadas: %d | Omitidas: %d', $result['imported'], $result['skipped']),
			],
			200
		);
	}

	public function export_redirects(WP_REST_Request $request): WP_REST_Response {
		$format = (string) $request->get_param('format') === 'json' ? 'json' : 'csv';
		return new WP_REST_Response(
			[
				'success' => true,
				'format'  => $format,
				'content' => $this->redirects->export($format),
			],
			200
		);
	}

	public function list_404(WP_REST_Request $request): WP_REST_Response {
		$page = max(1, absint($request->get_param('page') ?? 1));
		return new WP_REST_Response(['success' => true] + $this->monitor_404->list_logs($page), 200);
	}

	public function delete_404(WP_REST_Request $request): WP_REST_Response {
		$ok = $this->monitor_404->delete(absint($request['id']));
		return new WP_REST_Response(['success' => $ok], $ok ? 200 : 404);
	}

	public function clear_404(): WP_REST_Response {
		$this->monitor_404->clear_all();
		return new WP_REST_Response(['success' => true, 'message' => 'Historial 404 limpiado.'], 200);
	}

	public function convert_404_to_redirect(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload)) {
			return new WP_Error('admseo_bad_request', 'Payload inválido.', ['status' => 400]);
		}

		$log_id = absint($payload['log_id'] ?? 0);
		$source = (string) ($payload['source_url'] ?? '');
		$target = (string) ($payload['target_url'] ?? '/');

		$res = $this->redirects->create(
			[
				'source_url'  => $source,
				'target_url'  => $target,
				'status_code' => 301,
				'is_regex'    => false,
				'notes'       => 'Creada desde Monitor 404',
			]
		);

		if ($res['ok'] && $log_id > 0) {
			$this->monitor_404->delete($log_id);
		}

		return new WP_REST_Response($res, $res['ok'] ? 200 : 400);
	}

	public function ping_indexnow(WP_REST_Request $request): WP_REST_Response {
		$payload = $request->get_json_params();
		$url     = is_array($payload) && !empty($payload['url'])
			? (string) $payload['url']
			: home_url('/');

		$result = $this->indexnow->submit_urls([$url]);
		return new WP_REST_Response($result, $result['ok'] ? 200 : 400);
	}

	public function regenerate_indexnow_key(): WP_REST_Response {
		$new_key = bin2hex(random_bytes(16));
		$saved   = $this->settings->update(['technical' => ['indexnow_key' => $new_key]]);
		return new WP_REST_Response(
			[
				'success'  => true,
				'key'      => $new_key,
				'settings' => $saved,
				'message'  => 'Nueva clave IndexNow generada.',
			],
			200
		);
	}

	public function read_file(WP_REST_Request $request): WP_REST_Response {
		$file = (string) $request['file'];
		return new WP_REST_Response(['success' => true] + $this->file_editor->read($file), 200);
	}

	public function save_file(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$file    = (string) $request['file'];
		$payload = $request->get_json_params();
		if (!is_array($payload) || !isset($payload['content'])) {
			return new WP_Error('admseo_bad_request', 'Contenido requerido.', ['status' => 400]);
		}

		$result = $this->file_editor->save($file, (string) $payload['content']);
		return new WP_REST_Response($result, $result['ok'] ? 200 : 400);
	}

	public function flush_rewrites(): WP_REST_Response {
		flush_rewrite_rules(false);
		return new WP_REST_Response(['success' => true, 'message' => 'Reglas de enlaces permanentes y Sitemaps actualizadas.'], 200);
	}
}
