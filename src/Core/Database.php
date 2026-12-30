<?php
/**
 * Gestión del esquema de base de datos para ADM SEO.
 *
 * Crea y mantiene las tablas propias usando dbDelta y consultas preparadas.
 *
 * @package AdmSeo\Core
 */

declare(strict_types=1);

namespace AdmSeo\Core;

if (!defined('ABSPATH')) {
	exit;
}

final class Database {
	/**
	 * Devuelve el nombre completo de una tabla del plugin.
	 *
	 * @param string $table Sufijo lógico: redirects | 404_logs | link_index.
	 */
	public static function table(string $table): string {
		global $wpdb;

		$allowed = [
			'redirects'  => 'admseo_redirects',
			'404_logs'   => 'admseo_404_logs',
			'link_index' => 'admseo_link_index',
		];

		if (!isset($allowed[$table])) {
			throw new \InvalidArgumentException('Tabla ADM SEO no reconocida.');
		}

		return $wpdb->prefix . $allowed[$table];
	}

	/**
	 * Crea o actualiza las tablas SQL del plugin.
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate  = $wpdb->get_charset_collate();
		$redirects_table  = self::table('redirects');
		$logs_404_table   = self::table('404_logs');
		$link_index_table = self::table('link_index');

		$sql_redirects = "CREATE TABLE {$redirects_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_url VARCHAR(2048) NOT NULL,
			source_hash CHAR(64) NOT NULL,
			target_url VARCHAR(2048) NOT NULL DEFAULT '',
			status_code SMALLINT(3) UNSIGNED NOT NULL DEFAULT 301,
			is_regex TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			hits BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			last_hit_at DATETIME NULL DEFAULT NULL,
			is_active TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			notes VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_source_hash (source_hash),
			KEY idx_active_regex (is_active, is_regex),
			KEY idx_status_code (status_code)
		) {$charset_collate};";

		$sql_404 = "CREATE TABLE {$logs_404_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			request_url VARCHAR(2048) NOT NULL,
			url_hash CHAR(64) NOT NULL,
			referrer VARCHAR(2048) NOT NULL DEFAULT '',
			user_agent VARCHAR(512) NOT NULL DEFAULT '',
			ip_hash CHAR(64) NOT NULL DEFAULT '',
			hits BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
			first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY uniq_url_hash (url_hash),
			KEY idx_hits (hits),
			KEY idx_last_seen (last_seen_at)
		) {$charset_collate};";

		$sql_links = "CREATE TABLE {$link_index_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_post_id BIGINT(20) UNSIGNED NOT NULL,
			target_post_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			target_url VARCHAR(2048) NOT NULL,
			url_hash CHAR(64) NOT NULL,
			anchor_text VARCHAR(512) NOT NULL DEFAULT '',
			link_type VARCHAR(20) NOT NULL DEFAULT 'internal',
			http_status SMALLINT(3) UNSIGNED NULL DEFAULT NULL,
			last_checked_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_source_post (source_post_id),
			KEY idx_target_post (target_post_id),
			KEY idx_link_type (link_type),
			KEY idx_http_status (http_status),
			KEY idx_url_hash (url_hash)
		) {$charset_collate};";

		dbDelta($sql_redirects);
		dbDelta($sql_404);
		dbDelta($sql_links);

		update_option('admseo_db_version', ADMSEO_DB_VERSION, false);
	}

	/**
	 * Verifica si todas las tablas del plugin existen en la base de datos.
	 *
	 * @return array<string, bool>
	 */
	public static function get_tables_status(): array {
		global $wpdb;

		$status = [];
		foreach (['redirects', '404_logs', 'link_index'] as $key) {
			$table_name   = self::table($key);
			$found        = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
			$status[$key] = ($found === $table_name);
		}

		return $status;
	}
}
