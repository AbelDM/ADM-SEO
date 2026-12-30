<?php
/**
 * Rutina de desinstalación segura de ADM SEO.
 *
 * Solo elimina tablas SQL, opciones y metadatos si el administrador activó explícitamente
 * "Eliminar tablas y datos al desinstalar" en Ajustes -> Sistema.
 *
 * @package AdmSeo
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

$settings = get_option('admseo_settings', []);
$should_delete = is_array($settings) && !empty($settings['system']['delete_data_on_uninstall']);

if (!$should_delete) {
	return;
}

global $wpdb;

// 1. Eliminar tablas propias de ADM SEO.
$tables = [
	$wpdb->prefix . 'admseo_redirects',
	$wpdb->prefix . 'admseo_404_logs',
	$wpdb->prefix . 'admseo_link_index',
];

foreach ($tables as $table) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}

// 2. Eliminar opciones y transients del plugin.
delete_option('admseo_settings');
delete_option('admseo_db_version');
delete_option('admseo_indexnow_last_log');
delete_transient('admseo_activation_redirect');
delete_transient('admseo_github_update_info');

// 3. Eliminar postmeta generado por ADM SEO.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like('_admseo_') . '%'
	)
);
