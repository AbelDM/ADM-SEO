<?php
/**
 * Editor seguro de archivos robots.txt y .htaccess con respaldo automático y validación de sintaxis.
 *
 * @package AdmSeo\Modules\Technical
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Technical;

if (!defined('ABSPATH')) {
	exit;
}

final class FileEditor {
	/**
	 * Devuelve la ruta física permitida para robots.txt o .htaccess.
	 *
	 * @param string $file Clave permitida: robots | htaccess.
	 */
	public function get_file_path(string $file): ?string {
		if ($file === 'robots') {
			return ABSPATH . 'robots.txt';
		}
		if ($file === 'htaccess') {
			return ABSPATH . '.htaccess';
		}
		return null;
	}

	/**
	 * Lee el contenido actual del archivo físico (si existe) y verifica permisos de escritura.
	 *
	 * @param string $file robots | htaccess.
	 * @return array{exists: bool, writable: bool, content: string, path: string}
	 */
	public function read(string $file): array {
		$path = $this->get_file_path($file);
		if ($path === null) {
			throw new \InvalidArgumentException('Archivo no permitido.');
		}

		$exists   = file_exists($path);
		$writable = $exists ? is_writable($path) : is_writable(dirname($path));
		$content  = '';

		if ($exists && is_readable($path)) {
			$raw     = file_get_contents($path);
			$content = is_string($raw) ? $raw : '';
		}

		return [
			'exists'   => $exists,
			'writable' => $writable,
			'content'  => $content,
			'path'     => basename($path),
		];
	}

	/**
	 * Valida sintaxis, crea respaldo automático y guarda el contenido de forma segura.
	 *
	 * @param string $file    robots | htaccess.
	 * @param string $content Contenido nuevo.
	 * @return array{ok: bool, message: string, backup: string}
	 */
	public function save(string $file, string $content): array {
		$path = $this->get_file_path($file);
		if ($path === null) {
			return ['ok' => false, 'message' => 'Archivo no permitido.', 'backup' => ''];
		}

		// Rechazar bytes nulos.
		if (str_contains($content, "\0")) {
			return ['ok' => false, 'message' => 'Contenido inválido: contiene caracteres nulos.', 'backup' => ''];
		}

		// Validación de sintaxis específica.
		$validation = $file === 'htaccess'
			? $this->validate_htaccess($content)
			: $this->validate_robots($content);

		if ($validation !== true) {
			return ['ok' => false, 'message' => $validation, 'backup' => ''];
		}

		$writable = file_exists($path) ? is_writable($path) : is_writable(dirname($path));
		if (!$writable) {
			return ['ok' => false, 'message' => 'El servidor no tiene permisos de escritura en ' . basename($path) . '.', 'backup' => ''];
		}

		// Crear respaldo automático antes de sobrescribir.
		$backup_name = '';
		if (file_exists($path)) {
			$backup_name = $this->create_backup($path, $file);
			if ($backup_name === '') {
				return ['ok' => false, 'message' => 'No se pudo crear el respaldo previo. Operación cancelada por seguridad.', 'backup' => ''];
			}
		}

		$normalized = str_replace(["\r\n", "\r"], "\n", $content);
		$written    = file_put_contents($path, $normalized, LOCK_EX);

		if ($written === false) {
			return ['ok' => false, 'message' => 'Error al escribir en el archivo.', 'backup' => $backup_name];
		}

		return [
			'ok'      => true,
			'message' => sprintf('Archivo %s guardado correctamente (respaldo previo creado).', basename($path)),
			'backup'  => $backup_name,
		];
	}

	/**
	 * Valida sintaxis básica de robots.txt.
	 *
	 * @return true|string
	 */
	private function validate_robots(string $content): true|string {
		$lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
		$allowed_directives = ['user-agent', 'disallow', 'allow', 'sitemap', 'crawl-delay', 'host'];

		foreach ($lines as $idx => $line) {
			$trimmed = trim($line);
			if ($trimmed === '' || str_starts_with($trimmed, '#')) {
				continue;
			}
			if (!str_contains($trimmed, ':')) {
				return sprintf('Error de sintaxis en robots.txt línea %d: falta ":".', $idx + 1);
			}
			[$directive] = explode(':', $trimmed, 2);
			$key         = strtolower(trim($directive));
			if (!in_array($key, $allowed_directives, true)) {
				return sprintf('Directiva no reconocida en robots.txt línea %d: "%s".', $idx + 1, $directive);
			}
		}

		return true;
	}

	/**
	 * Valida bloques balanceados y sintaxis básica de .htaccess para evitar HTTP 500.
	 *
	 * @return true|string
	 */
	private function validate_htaccess(string $content): true|string {
		$lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
		$stack = [];

		foreach ($lines as $idx => $line) {
			$trimmed = trim($line);
			if ($trimmed === '' || str_starts_with($trimmed, '#')) {
				continue;
			}

			// Apertura de bloque: <IfModule ...>, <Files ...>, etc.
			if (preg_match('/^<([A-Za-z][A-Za-z0-9]*)\b[^>]*>$/', $trimmed, $open)) {
				$stack[] = strtolower($open[1]);
				continue;
			}

			// Cierre de bloque: </IfModule>
			if (preg_match('/^<\/([A-Za-z][A-Za-z0-9]*)>$/', $trimmed, $close)) {
				$tag  = strtolower($close[1]);
				$last = array_pop($stack);
				if ($last !== $tag) {
					return sprintf('Error en .htaccess línea %d: cierre </%s> no coincide con apertura.', $idx + 1, $close[1]);
				}
				continue;
			}

			// Etiqueta mal cerrada.
			if (str_starts_with($trimmed, '<') && !str_ends_with($trimmed, '>')) {
				return sprintf('Error en .htaccess línea %d: bloque mal formado.', $idx + 1);
			}
		}

		if (!empty($stack)) {
			return sprintf('Error en .htaccess: bloque <%s> sin cerrar.', end($stack));
		}

		return true;
	}

	/**
	 * Guarda un respaldo con marca de tiempo en uploads/admseo-backups/ protegido contra acceso web.
	 */
	private function create_backup(string $source_path, string $prefix): string {
		$uploads = wp_upload_dir();
		if (!empty($uploads['error']) || empty($uploads['basedir'])) {
			return '';
		}

		$backup_dir = trailingslashit($uploads['basedir']) . 'admseo-backups';
		if (!is_dir($backup_dir)) {
			wp_mkdir_p($backup_dir);
		}

		// Proteger el directorio de respaldos contra descarga directa.
		$guard_htaccess = $backup_dir . '/.htaccess';
		if (!file_exists($guard_htaccess)) {
			file_put_contents($guard_htaccess, "Deny from all\n");
		}
		$guard_index = $backup_dir . '/index.php';
		if (!file_exists($guard_index)) {
			file_put_contents($guard_index, "<?php\n// Silence is golden.\n");
		}

		$filename = sprintf('%s-%s.bak', $prefix, gmdate('Ymd-His'));
		$dest     = $backup_dir . '/' . $filename;

		return copy($source_path, $dest) ? $filename : '';
	}
}
