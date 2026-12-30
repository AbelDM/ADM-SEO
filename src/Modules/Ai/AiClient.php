<?php
/**
 * Cliente IA integrado (BYOK - Bring Your Own Key) con cifrado AES-256-CBC.
 *
 * Compatible con Google Gemini API y endpoints tipo OpenAI / Groq / Personalizados,
 * permitiendo escribir manualmente el nombre exacto del modelo.
 *
 * @package AdmSeo\Modules\Ai
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Ai;

use AdmSeo\Core\Settings;

if (!defined('ABSPATH')) {
	exit;
}

final class AiClient {
	public function __construct(
		private readonly Settings $settings
	) {}

	/**
	 * Indica si la IA está habilitada y tiene API Key y modelo configurados.
	 */
	public function is_configured(): bool {
		if (!$this->settings->is_module_enabled('ai_byok')) {
			return false;
		}
		$enc   = (string) $this->settings->get('ai.api_key_enc', '');
		$model = trim((string) $this->settings->get('ai.model', ''));
		return $enc !== '' && $model !== '';
	}

	/**
	 * Guarda la API Key cifrada con AES-256-CBC (nunca en texto plano).
	 */
	public function save_encrypted_key(string $plain_key): bool {
		$plain_key = trim($plain_key);
		if ($plain_key === '') {
			$this->settings->update(['ai' => ['api_key_enc' => '']]);
			return true;
		}

		$encrypted = Settings::encrypt_secret($plain_key);
		if ($encrypted === '') {
			return false;
		}

		$this->settings->update(['ai' => ['api_key_enc' => $encrypted]]);
		return true;
	}

	/**
	 * Genera contenido SEO (title | description | synonyms | alt) usando el proveedor configurado.
	 *
	 * @param string               $task    title | description | synonyms | alt.
	 * @param array<string, mixed> $context Contexto real del post o imagen.
	 * @return array{ok: bool, text: string, message: string}
	 */
	public function generate(string $task, array $context): array {
		if (!$this->is_configured()) {
			return [
				'ok'      => false,
				'text'    => '',
				'message' => 'Activa el módulo IA (BYOK) y configura tu API Key y nombre de modelo en Ajustes.',
			];
		}

		$api_key = Settings::decrypt_secret((string) $this->settings->get('ai.api_key_enc', ''));
		if ($api_key === '') {
			return [
				'ok'      => false,
				'text'    => '',
				'message' => 'No se pudo descifrar la API Key. Vuelve a guardarla en Ajustes de IA.',
			];
		}

		$provider = (string) $this->settings->get('ai.provider', 'gemini');
		$model    = trim((string) $this->settings->get('ai.model', ''));
		$prompt   = $this->build_prompt($task, $context);

		if ($provider === 'gemini') {
			return $this->call_gemini($api_key, $model, $prompt);
		}

		$endpoint = match ($provider) {
			'openai' => 'https://api.openai.com/v1/chat/completions',
			'groq'   => 'https://api.groq.com/openai/v1/chat/completions',
			default  => trim((string) $this->settings->get('ai.endpoint', '')),
		};

		if ($endpoint === '' || !wp_http_validate_url($endpoint)) {
			return [
				'ok'      => false,
				'text'    => '',
				'message' => 'El endpoint de IA configurado no es una URL válida.',
			];
		}

		return $this->call_openai_compatible($endpoint, $api_key, $model, $prompt);
	}

	/**
	 * Llama a la API oficial de Google Gemini (generateContent).
	 *
	 * @return array{ok: bool, text: string, message: string}
	 */
	private function call_gemini(string $api_key, string $model, string $prompt): array {
		$safe_model = rawurlencode($model);
		$url        = "https://generativelanguage.googleapis.com/v1beta/models/{$safe_model}:generateContent";

		$body = wp_json_encode(
			[
				'contents'         => [
					[
						'parts' => [
							['text' => $prompt],
						],
					],
				],
				'generationConfig' => [
					'temperature'     => 0.6,
					'maxOutputTokens' => 220,
				],
			]
		);

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 20,
				'headers' => [
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				],
				'body'    => is_string($body) ? $body : '',
			]
		);

		if (is_wp_error($response)) {
			return ['ok' => false, 'text' => '', 'message' => $response->get_error_message()];
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		$data = json_decode((string) wp_remote_retrieve_body($response), true);

		if ($code < 200 || $code >= 300 || !is_array($data)) {
			$err = is_array($data) && isset($data['error']['message']) ? (string) $data['error']['message'] : sprintf('Error HTTP %d de Gemini API.', $code);
			return ['ok' => false, 'text' => '', 'message' => $err];
		}

		$text = (string) ($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
		$text = $this->clean_output($text);

		return [
			'ok'      => $text !== '',
			'text'    => $text,
			'message' => $text !== '' ? 'Generado con éxito.' : 'La IA devolvió una respuesta vacía.',
		];
	}

	/**
	 * Llama a un endpoint compatible con OpenAI / Groq Chat Completions.
	 *
	 * @return array{ok: bool, text: string, message: string}
	 */
	private function call_openai_compatible(string $endpoint, string $api_key, string $model, string $prompt): array {
		$body = wp_json_encode(
			[
				'model'       => $model,
				'temperature' => 0.6,
				'max_tokens'  => 220,
				'messages'    => [
					['role' => 'system', 'content' => 'Eres un especialista SEO técnico y copywriter en español. Responde únicamente con el texto solicitado, sin comillas ni explicaciones.'],
					['role' => 'user', 'content' => $prompt],
				],
			]
		);

		$response = wp_remote_post(
			$endpoint,
			[
				'timeout' => 20,
				'headers' => [
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				],
				'body'    => is_string($body) ? $body : '',
			]
		);

		if (is_wp_error($response)) {
			return ['ok' => false, 'text' => '', 'message' => $response->get_error_message()];
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		$data = json_decode((string) wp_remote_retrieve_body($response), true);

		if ($code < 200 || $code >= 300 || !is_array($data)) {
			$err = is_array($data) && isset($data['error']['message']) ? (string) $data['error']['message'] : sprintf('Error HTTP %d del proveedor IA.', $code);
			return ['ok' => false, 'text' => '', 'message' => $err];
		}

		$text = (string) ($data['choices'][0]['message']['content'] ?? '');
		$text = $this->clean_output($text);

		return [
			'ok'      => $text !== '',
			'text'    => $text,
			'message' => $text !== '' ? 'Generado con éxito.' : 'La IA devolvió una respuesta vacía.',
		];
	}

	/**
	 * Construye prompts precisos según la tarea solicitada.
	 *
	 * @param array<string, mixed> $context Contexto.
	 */
	private function build_prompt(string $task, array $context): string {
		$title   = sanitize_text_field((string) ($context['title'] ?? ''));
		$keyword = sanitize_text_field((string) ($context['keyword'] ?? ''));
		$excerpt = mb_substr(sanitize_textarea_field((string) ($context['excerpt'] ?? '')), 0, 600, 'UTF-8');

		return match ($task) {
			'title' => sprintf(
				'Redacta UN único título SEO atractivo en español (máximo 58 caracteres, sin comillas) para un artículo titulado "%s". Palabra clave objetivo: "%s". Extracto: "%s".',
				$title,
				$keyword,
				$excerpt
			),
			'description' => sprintf(
				'Redacta UNA única metadescripción SEO persuasiva en español (entre 130 y 155 caracteres, sin comillas) para "%s". Palabra clave: "%s". Contexto: "%s".',
				$title,
				$keyword,
				$excerpt
			),
			'synonyms' => sprintf(
				'Devuelve entre 4 y 6 sinónimos o variaciones semánticas en español separados únicamente por comas para la palabra clave "%s" (tema: "%s"). Sin numeración ni explicación.',
				$keyword ?: $title,
				$title
			),
			'alt' => sprintf(
				'Escribe un texto alternativo (atributo alt) conciso y descriptivo en español (máximo 110 caracteres, sin comillas) para una imagen del artículo "%s". Palabra clave: "%s".',
				$title,
				$keyword
			),
			default => sprintf('Resume en una frase SEO en español el tema "%s".', $title),
		};
	}

	private function clean_output(string $text): string {
		$text = trim($text);
		$text = trim($text, "\"'`");
		$text = preg_replace('/\s+/u', ' ', $text) ?? $text;
		return sanitize_text_field($text);
	}
}
