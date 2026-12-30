<?php
/**
 * Task List SEO del Dashboard basada en métricas reales de la instalación (cero datos falsos).
 *
 * @package AdmSeo\Modules\Audit
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Audit;

use AdmSeo\Core\ConflictDetector;
use AdmSeo\Core\Database;
use AdmSeo\Core\Settings;

if (!defined('ABSPATH')) {
	exit;
}

final class TaskList {
	public function __construct(
		private readonly Settings $settings,
		private readonly ConflictDetector $conflicts
	) {}

	/**
	 * Evalúa el estado real del sitio y devuelve tareas ordenadas por prioridad (high | medium | low).
	 *
	 * @return array<int, array{id: string, priority: string, title: string, desc: string, tab: string}>
	 */
	public function get_tasks(): array {
		global $wpdb;
		$tasks = [];

		// 1. Sitio bloqueado para buscadores (ALTA).
		if ((string) get_option('blog_public', '1') === '0') {
			$tasks[] = [
				'id'       => 'blog_public',
				'priority' => 'high',
				'title'    => 'WordPress está bloqueando a los motores de búsqueda',
				'desc'     => 'Desactiva "Disuadir a los motores de búsqueda de indexar este sitio" en Ajustes → Lectura.',
				'tab'      => 'titles',
			];
		}

		// 2. Conflicto con otro plugin SEO activo (ALTA).
		$active_conflicts = $this->conflicts->get_active_conflicts();
		if (!empty($active_conflicts)) {
			$names   = implode(', ', array_column($active_conflicts, 'name'));
			$tasks[] = [
				'id'       => 'seo_conflict',
				'priority' => 'high',
				'title'    => sprintf('Otro plugin SEO activo (%s)', $names),
				'desc'     => 'Importa tus datos desde Sistema y desactiva el plugin anterior para evitar duplicidades.',
				'tab'      => 'system',
			];
		}

		// 3. Errores 404 registrados sin atender (ALTA).
		$table_404 = Database::table('404_logs');
		$count_404 = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table_404}");
		if ($count_404 > 0) {
			$tasks[] = [
				'id'       => 'unresolved_404',
				'priority' => 'high',
				'title'    => sprintf('%d URLs con error 404 detectadas', $count_404),
				'desc'     => 'Revisa el Monitor 404 y crea redirecciones 301 en 1 clic para recuperar tráfico.',
				'tab'      => 'redirects',
			];
		}

		// 4. Enlaces rotos detectados (ALTA).
		$table_links  = Database::table('link_index');
		$broken_count = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table_links} WHERE http_status IS NOT NULL AND (http_status >= 400 OR http_status = 0)");
		if ($broken_count > 0) {
			$tasks[] = [
				'id'       => 'broken_links',
				'priority' => 'high',
				'title'    => sprintf('%d enlace(s) roto(s) encontrados', $broken_count),
				'desc'     => 'Corrige o elimina los enlaces rotos desde Auditoría de Contenido.',
				'tab'      => 'audit',
			];
		}

		// 5. Entradas publicadas sin metadescripción personalizada (MEDIA).
		$missing_desc = (int) $wpdb->get_var(
			"SELECT COUNT(p.ID)
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_admseo_description'
			WHERE p.post_type IN ('post', 'page')
			AND p.post_status = 'publish'
			AND (pm.meta_value IS NULL OR pm.meta_value = '')"
		);
		if ($missing_desc > 0) {
			$tasks[] = [
				'id'       => 'missing_descriptions',
				'priority' => 'medium',
				'title'    => sprintf('%d entradas/páginas sin metadescripción', $missing_desc),
				'desc'     => 'Usa el Bulk Editor para completarlas rápidamente o con asistencia de IA.',
				'tab'      => 'bulk',
			];
		}

		// 6. Falta imagen social por defecto (MEDIA).
		if (trim((string) $this->settings->get('social.default_image', '')) === '') {
			$tasks[] = [
				'id'       => 'default_og_image',
				'priority' => 'medium',
				'title'    => 'Configura una imagen social por defecto (1200×630)',
				'desc'     => 'Asegura una vista previa atractiva al compartir enlaces en WhatsApp, Facebook y X.',
				'tab'      => 'social',
			];
		}

		// 7. Falta logo de marca para Schema Organization (MEDIA).
		if (trim((string) $this->settings->get('site.logo_url', '')) === '') {
			$tasks[] = [
				'id'       => 'brand_logo',
				'priority' => 'medium',
				'title'    => 'Añade el logo de tu marca para Schema JSON-LD',
				'desc'     => 'Mejora el reconocimiento de tu entidad Organization en Google y motores de IA.',
				'tab'      => 'titles',
			];
		}

		// 8. IndexNow desactivado (BAJA).
		if (!(bool) $this->settings->get('technical.indexnow_enabled', false)) {
			$tasks[] = [
				'id'       => 'enable_indexnow',
				'priority' => 'low',
				'title'    => 'Activa IndexNow para indexación instantánea',
				'desc'     => 'Notifica automáticamente a Bing y Yandex cada vez que publiques o actualices contenido.',
				'tab'      => 'sitemaps',
			];
		}

		return $tasks;
	}
}
