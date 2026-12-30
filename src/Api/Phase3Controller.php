<?php
/**
 * Controlador REST API para Fase 3:
 * IA (BYOK cifrado), Sugerencias de enlaces internos, Auditoría (huérfano/pilar obsoleto) y Bulk Editor.
 *
 * @package AdmSeo\Api
 */

declare(strict_types=1);

namespace AdmSeo\Api;

use AdmSeo\Admin\PostMetabox;
use AdmSeo\Modules\Ai\AiClient;
use AdmSeo\Modules\Audit\ContentAudit;
use AdmSeo\Modules\Audit\LinkIndexer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if (!defined('ABSPATH')) {
	exit;
}

final class Phase3Controller {
	public function __construct(
		private readonly AiClient $ai,
		private readonly LinkIndexer $indexer,
		private readonly ContentAudit $audit
	) {}

	public function register(): void {
		add_action('rest_api_init', [$this, 'register_routes']);
	}

	public function register_routes(): void {
		$ns = SettingsController::NAMESPACE;

		// IA (BYOK).
		register_rest_route(
			$ns,
			'/ai/save-key',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'save_ai_key'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/ai/generate',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'ai_generate'],
				'permission_callback' => [$this, 'check_editor_permission'],
			]
		);

		// Sugerencias de enlaces internos (usable desde el editor).
		register_rest_route(
			$ns,
			'/audit/link-suggestions/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [$this, 'get_link_suggestions'],
				'permission_callback' => [$this, 'check_editor_permission'],
			]
		);

		// Auditoría de contenido y reindexado SQL.
		register_rest_route(
			$ns,
			'/audit/overview',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [$this, 'get_audit_overview'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		register_rest_route(
			$ns,
			'/audit/reindex-links',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [$this, 'reindex_links'],
				'permission_callback' => [$this, 'check_admin_permission'],
			]
		);

		// Bulk Editor.
		register_rest_route(
			$ns,
			'/bulk',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [$this, 'get_bulk'],
					'permission_callback' => [$this, 'check_editor_permission'],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [$this, 'save_bulk_row'],
					'permission_callback' => [$this, 'check_editor_permission'],
				],
			]
		);
	}

	public function check_admin_permission(WP_REST_Request $request): bool|WP_Error {
		return $this->verify_cap_and_nonce($request, 'manage_options');
	}

	public function check_editor_permission(WP_REST_Request $request): bool|WP_Error {
		return $this->verify_cap_and_nonce($request, 'edit_posts');
	}

	private function verify_cap_and_nonce(WP_REST_Request $request, string $cap): bool|WP_Error {
		if (!current_user_can($cap)) {
			return new WP_Error('admseo_forbidden', 'Permisos insuficientes.', ['status' => 403]);
		}
		$nonce = $request->get_header('X-WP-Nonce');
		if (!is_string($nonce) || !wp_verify_nonce($nonce, 'wp_rest')) {
			return new WP_Error('admseo_invalid_nonce', 'Token de seguridad inválido.', ['status' => 403]);
		}
		return true;
	}

	public function save_ai_key(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload) || !array_key_exists('api_key', $payload)) {
			return new WP_Error('admseo_bad_request', 'Campo api_key requerido.', ['status' => 400]);
		}

		$ok = $this->ai->save_encrypted_key((string) $payload['api_key']);
		return new WP_REST_Response(
			[
				'success' => $ok,
				'hasKey'  => trim((string) $payload['api_key']) !== '' && $ok,
				'message' => $ok
					? 'API Key cifrada con AES-256-CBC y guardada de forma segura.'
					: 'No se pudo cifrar la API Key (verifica extensión OpenSSL).',
			],
			$ok ? 200 : 500
		);
	}

	public function ai_generate(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload)) {
			return new WP_Error('admseo_bad_request', 'Payload inválido.', ['status' => 400]);
		}

		$task    = sanitize_key((string) ($payload['task'] ?? 'title'));
		$allowed = ['title', 'description', 'synonyms', 'alt'];
		if (!in_array($task, $allowed, true)) {
			return new WP_Error('admseo_invalid_task', 'Tarea de IA no soportada.', ['status' => 400]);
		}

		$result = $this->ai->generate($task, is_array($payload['context'] ?? null) ? $payload['context'] : []);
		return new WP_REST_Response($result, $result['ok'] ? 200 : 400);
	}

	public function get_link_suggestions(WP_REST_Request $request): WP_REST_Response {
		$post_id = absint($request['id']);
		if (!current_user_can('edit_post', $post_id)) {
			return new WP_REST_Response(['success' => false, 'items' => []], 403);
		}
		return new WP_REST_Response(
			[
				'success' => true,
				'items'   => $this->indexer->get_suggestions($post_id),
			],
			200
		);
	}

	public function get_audit_overview(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success'      => true,
				'orphans'      => $this->audit->get_orphan_content(),
				'stale_pillar' => $this->audit->get_stale_pillar_content(),
			],
			200
		);
	}

	public function reindex_links(): WP_REST_Response {
		$stats = $this->indexer->reindex_all();
		return new WP_REST_Response(
			[
				'success' => true,
				'message' => sprintf('Índice actualizado: %d contenidos analizados y %d enlaces registrados.', $stats['posts_indexed'], $stats['links_found']),
			] + $stats,
			200
		);
	}

	public function get_bulk(WP_REST_Request $request): WP_REST_Response {
		$post_type = sanitize_key((string) ($request->get_param('post_type') ?: 'post'));
		$page      = max(1, absint($request->get_param('page') ?: 1));
		$search    = sanitize_text_field((string) $request->get_param('search'));
		return new WP_REST_Response(['success' => true] + $this->audit->get_bulk_items($post_type, $page, 25, $search), 200);
	}

	public function save_bulk_row(WP_REST_Request $request): WP_REST_Response|WP_Error {
		$payload = $request->get_json_params();
		if (!is_array($payload) || empty($payload['id'])) {
			return new WP_Error('admseo_bad_request', 'ID de entrada requerido.', ['status' => 400]);
		}

		$post_id = absint($payload['id']);
		if (!current_user_can('edit_post', $post_id)) {
			return new WP_Error('admseo_forbidden', 'No puedes editar esta entrada.', ['status' => 403]);
		}

		$title = sanitize_text_field((string) ($payload['seo_title'] ?? ''));
		$desc  = sanitize_text_field((string) ($payload['seo_desc'] ?? ''));

		$title !== '' ? update_post_meta($post_id, '_admseo_title', $title) : delete_post_meta($post_id, '_admseo_title');
		$desc !== '' ? update_post_meta($post_id, '_admseo_description', $desc) : delete_post_meta($post_id, '_admseo_description');

		if (!empty($payload['noindex'])) {
			update_post_meta($post_id, '_admseo_noindex', '1');
		} else {
			delete_post_meta($post_id, '_admseo_noindex');
		}

		if (!empty($payload['cornerstone'])) {
			update_post_meta($post_id, '_admseo_cornerstone', '1');
		} else {
			delete_post_meta($post_id, '_admseo_cornerstone');
		}

		$score = PostMetabox::calculate_base_score($post_id);
		update_post_meta($post_id, '_admseo_score', $score);

		return new WP_REST_Response(
			[
				'success' => true,
				'score'   => $score,
				'message' => 'Entrada actualizada correctamente.',
			],
			200
		);
	}
}
