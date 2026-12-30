<?php
/**
 * Analizador SEO Multi-Keyword (ilimitadas + sinónimos) y Legibilidad en español (0-100).
 *
 * Compatible con Gutenberg, Editor Clásico y WPBakery (limpia shortcodes visuales).
 *
 * @package AdmSeo\Modules\Analyzer
 */

declare(strict_types=1);

namespace AdmSeo\Modules\Analyzer;

use WP_Post;

if (!defined('ABSPATH')) {
	exit;
}

final class ContentAnalyzer {
	/**
	 * Palabras de transición comunes en español para análisis de legibilidad.
	 */
	private const SPANISH_TRANSITIONS = [
		'además', 'sin embargo', 'por lo tanto', 'en conclusión', 'por ejemplo',
		'asimismo', 'no obstante', 'por otro lado', 'es decir', 'en resumen',
		'finalmente', 'primero', 'segundo', 'mientras tanto', 'en cambio',
		'de hecho', 'por consiguiente', 'aunque', 'entonces', 'también',
	];

	/**
	 * Analiza un post completo y devuelve puntuación 0-100 y lista de verificaciones.
	 *
	 * @param WP_Post                                             $post     Objeto post.
	 * @param array<int, array{keyword: string, synonyms: string}> $keywords Lista ilimitada de keywords + sinónimos.
	 * @return array{score: int, readability: int, word_count: int, checks: array<int, array{id: string, status: string, label: string}>}
	 */
	public function analyze_post(WP_Post $post, array $keywords = []): array {
		$seo_title = trim((string) get_post_meta($post->ID, '_admseo_title', true));
		if ($seo_title === '') {
			$seo_title = $post->post_title;
		}
		$seo_desc = trim((string) get_post_meta($post->ID, '_admseo_description', true));
		$slug     = $post->post_name;
		$html     = $this->strip_builder_shortcodes($post->post_content);
		$text     = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($html)) ?? '');
		$words    = $this->count_words($text);

		$checks = [];
		$points = 0;

		// 1. Longitud de Título SEO (15 pts).
		$t_len = mb_strlen($seo_title, 'UTF-8');
		if ($t_len >= 30 && $t_len <= 60) {
			$points  += 15;
			$checks[] = ['id' => 'title_len', 'status' => 'good', 'label' => sprintf('Título SEO óptimo (%d caracteres).', $t_len)];
		} elseif ($t_len > 0) {
			$points  += 8;
			$checks[] = ['id' => 'title_len', 'status' => 'warn', 'label' => sprintf('Título SEO de %d caracteres (recomendado 30–60).', $t_len)];
		} else {
			$checks[] = ['id' => 'title_len', 'status' => 'bad', 'label' => 'Falta un título SEO definido.'];
		}

		// 2. Longitud de Metadescripción (15 pts).
		$d_len = mb_strlen($seo_desc, 'UTF-8');
		if ($d_len >= 120 && $d_len <= 160) {
			$points  += 15;
			$checks[] = ['id' => 'desc_len', 'status' => 'good', 'label' => sprintf('Metadescripción óptima (%d caracteres).', $d_len)];
		} elseif ($d_len > 0) {
			$points  += 8;
			$checks[] = ['id' => 'desc_len', 'status' => 'warn', 'label' => sprintf('Metadescripción de %d caracteres (recomendado 120–160).', $d_len)];
		} else {
			$checks[] = ['id' => 'desc_len', 'status' => 'bad', 'label' => 'Añade una metadescripción para mejorar el CTR.'];
		}

		// 3. Longitud del contenido (15 pts).
		if ($words >= 600) {
			$points  += 15;
			$checks[] = ['id' => 'words', 'status' => 'good', 'label' => sprintf('Extensión sólida: %d palabras.', $words)];
		} elseif ($words >= 300) {
			$points  += 10;
			$checks[] = ['id' => 'words', 'status' => 'warn', 'label' => sprintf('Contenido aceptable (%d palabras; ideal > 600).', $words)];
		} else {
			$checks[] = ['id' => 'words', 'status' => 'bad', 'label' => sprintf('Contenido corto (%d palabras; recomendado mínimo 300).', $words)];
		}

		// 4. Encabezados H2-H6 (10 pts).
		$has_subheadings = (bool) preg_match('/<h[2-6]\b/i', $html);
		if ($has_subheadings) {
			$points  += 10;
			$checks[] = ['id' => 'headings', 'status' => 'good', 'label' => 'Estructura con subtítulos H2–H6 detectada.'];
		} else {
			$checks[] = ['id' => 'headings', 'status' => 'warn', 'label' => 'Añade subtítulos H2/H3 para mejorar la jerarquía.'];
		}

		// 5. Imágenes y atributos alt (10 pts).
		$img_total   = preg_match_all('/<img\b[^>]*>/i', $html, $img_matches);
		$missing_alt = 0;
		if ($img_total > 0) {
			foreach ($img_matches[0] as $tag) {
				if (!preg_match('/\balt=["\'][^"\']+["\']/i', $tag)) {
					$missing_alt++;
				}
			}
			if ($missing_alt === 0) {
				$points  += 10;
				$checks[] = ['id' => 'images_alt', 'status' => 'good', 'label' => 'Todas las imágenes tienen atributo alt.'];
			} else {
				$points  += 5;
				$checks[] = ['id' => 'images_alt', 'status' => 'warn', 'label' => sprintf('%d imagen(es) sin texto alt.', $missing_alt)];
			}
		} elseif (has_post_thumbnail($post->ID)) {
			$points  += 8;
			$checks[] = ['id' => 'images_alt', 'status' => 'good', 'label' => 'Imagen destacada configurada.'];
		} else {
			$checks[] = ['id' => 'images_alt', 'status' => 'warn', 'label' => 'Añade al menos una imagen con texto alt descriptivo.'];
		}

		// 6. Enlaces internos y externos (10 pts).
		$home_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
		$internal  = 0;
		$external  = 0;
		if (preg_match_all('/<a[^>]+href=["\']([^"\']+)["\']/i', $html, $link_matches)) {
			foreach ($link_matches[1] as $href) {
				if (str_starts_with($href, '/') || ($home_host !== '' && wp_parse_url($href, PHP_URL_HOST) === $home_host)) {
					$internal++;
				} elseif (preg_match('#^https?://#i', $href)) {
					$external++;
				}
			}
		}
		if ($internal > 0 && $external > 0) {
			$points  += 10;
			$checks[] = ['id' => 'links', 'status' => 'good', 'label' => sprintf('Enlaces equilibrados (%d internos, %d externos).', $internal, $external)];
		} elseif ($internal > 0 || $external > 0) {
			$points  += 6;
			$checks[] = ['id' => 'links', 'status' => 'warn', 'label' => sprintf('Tienes %d enlaces internos y %d externos.', $internal, $external)];
		} else {
			$checks[] = ['id' => 'links', 'status' => 'bad', 'label' => 'Añade enlaces internos y referencias externas relevantes.'];
		}

		// 7. Palabras clave objetivo + sinónimos (25 pts).
		$primary_terms = $this->extract_terms($keywords);
		if (!empty($primary_terms)) {
			$kw_points = 0;
			$lower_t   = mb_strtolower($seo_title, 'UTF-8');
			$lower_d   = mb_strtolower($seo_desc, 'UTF-8');
			$lower_txt = mb_strtolower($text, 'UTF-8');
			$first_p   = mb_substr($lower_txt, 0, 350, 'UTF-8');

			if ($this->contains_any($lower_t, $primary_terms)) {
				$kw_points += 7;
			}
			if ($this->contains_any($lower_d, $primary_terms)) {
				$kw_points += 5;
			}
			if ($this->contains_any($first_p, $primary_terms)) {
				$kw_points += 5;
			}
			if ($this->contains_any(str_replace('-', ' ', strtolower($slug)), $primary_terms)) {
				$kw_points += 3;
			}

			$occurrences = $this->count_occurrences($lower_txt, $primary_terms);
			$density     = $words > 0 ? ($occurrences / $words) * 100 : 0.0;
			if ($density >= 0.4 && $density <= 2.8) {
				$kw_points += 5;
			} elseif ($occurrences > 0) {
				$kw_points += 2;
			}

			$points  += $kw_points;
			$checks[] = [
				'id'     => 'keywords',
				'status' => $kw_points >= 18 ? 'good' : ($kw_points >= 10 ? 'warn' : 'bad'),
				'label'  => sprintf('Optimización multi-keyword: %d/25 pts (densidad %.1f%%).', $kw_points, $density),
			];
		} else {
			$checks[] = ['id' => 'keywords', 'status' => 'warn', 'label' => 'Define al menos una palabra clave objetivo para el análisis completo.'];
		}

		$readability = $this->calculate_spanish_readability($text);

		return [
			'score'       => min(100, $points),
			'readability' => $readability,
			'word_count'  => $words,
			'checks'      => $checks,
		];
	}

	/**
	 * Calcula legibilidad en español (0-100) basada en longitud de frases y palabras de transición.
	 */
	public function calculate_spanish_readability(string $text): int {
		$words = $this->count_words($text);
		if ($words < 20) {
			return 50;
		}

		$sentences = preg_split('/[.!?¡¿]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$s_count   = max(1, count($sentences));
		$avg_words = $words / $s_count;

		$score = 100;
		if ($avg_words > 24) {
			$score -= (int) min(45, ($avg_words - 24) * 3);
		} elseif ($avg_words > 20) {
			$score -= 10;
		}

		$lower       = mb_strtolower($text, 'UTF-8');
		$transitions = 0;
		foreach (self::SPANISH_TRANSITIONS as $tw) {
			if (str_contains($lower, $tw)) {
				$transitions++;
			}
		}

		if ($transitions >= 3) {
			$score = min(100, $score + 8);
		} elseif ($transitions === 0) {
			$score -= 12;
		}

		return max(0, min(100, $score));
	}

	/**
	 * Elimina envoltorios de shortcodes de WPBakery ([vc_row], [vc_column_text], etc.) conservando el texto interno.
	 */
	private function strip_builder_shortcodes(string $content): string {
		$cleaned = preg_replace('/\[\/?vc_[^\]]*\]/i', '', $content) ?? $content;
		return strip_shortcodes($cleaned);
	}

	private function count_words(string $text): int {
		if ($text === '') {
			return 0;
		}
		$parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
		return is_array($parts) ? count($parts) : 0;
	}

	/**
	 * @param array<int, array{keyword: string, synonyms: string}> $keywords
	 * @return array<int, string>
	 */
	private function extract_terms(array $keywords): array {
		$terms = [];
		foreach ($keywords as $item) {
			$kw = trim(mb_strtolower((string) ($item['keyword'] ?? ''), 'UTF-8'));
			if ($kw !== '') {
				$terms[] = $kw;
			}
			$syns = explode(',', (string) ($item['synonyms'] ?? ''));
			foreach ($syns as $s) {
				$s = trim(mb_strtolower($s, 'UTF-8'));
				if ($s !== '') {
					$terms[] = $s;
				}
			}
		}
		return array_values(array_unique($terms));
	}

	/**
	 * @param array<int, string> $needles
	 */
	private function contains_any(string $haystack, array $needles): bool {
		foreach ($needles as $n) {
			if ($n !== '' && str_contains($haystack, $n)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<int, string> $needles
	 */
	private function count_occurrences(string $haystack, array $needles): int {
		$total = 0;
		foreach ($needles as $n) {
			if ($n !== '') {
				$total += substr_count($haystack, $n);
			}
		}
		return $total;
	}
}
