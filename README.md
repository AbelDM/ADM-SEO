# ADM SEO

Plugin SEO técnico y GEO (**Generative Engine Optimization**) ultraligero para WordPress, sin publicidad ni *bloat*, con arquitectura modular PSR-4 (PHP 8.1+) e interfaz SaaS moderna (**Modo Básico / Avanzado** y **Claro / Oscuro**).

- **Versión actual:** `1.0.0`
- **Requisitos:** WordPress `6.4+`, PHP `8.1+`
- **Autor:** Abel Daza
- **Soporte directo:** [WhatsApp +51 994447715](https://wa.me/51994447715)
- **Repositorio:** [github.com/AbelDM/ADM-SEO](https://github.com/AbelDM/ADM-SEO)

---

## Características principales

### 1. Identidad Visual y UI/UX SaaS
- Panel SPA sin recargas conectado a la REST API de WordPress (`/wp-json/adm-seo/v1/`).
- Selector **Modo Básico / Avanzado** y **Tema Claro / Oscuro**.
- **Setup Wizard de 4 pasos:** Tipo de sitio, Marca/Logo, Importador 1 clic (Yoast / Rank Math) y Módulos.
- **White-Label (Marca Blanca):** Renombra el plugin y personaliza el logo para sitios de clientes.
- Ícono SVG propio adaptable a los esquemas de color de `wp-admin`.

### 2. Meta, Social y `<head>` Limpio
- Títulos SEO, metadescripciones, URL canónica y directivas `robots` (vía `wp_robots`).
- Variables dinámicas: `%%title%%`, `%%sitename%%`, `%%sitedesc%%`, `%%sep%%`, `%%excerpt%%`, `%%category%%`, `%%currentyear%%`, `%%page%%`, `%%author%%`.
- Metabox con vista previa en vivo para **Google (Escritorio y Móvil)**, **Facebook / WhatsApp (Open Graph)**, **Twitter / X Cards** y **Slack**.
- Detección automática de conflictos si Yoast SEO, Rank Math, AIOSEO o SEOPress están activos.

### 3. Análisis SEO Multi-Keyword y Legibilidad (0–100)
- Palabras clave objetivo **ilimitadas** + sinónimos por entrada (compatible con Gutenberg, Editor Clásico y WPBakery).
- Puntuación en tiempo real **0–100** (densidad, H2–H6, primer párrafo, slug, `alt` de imágenes, enlaces y legibilidad en español) + badge en el listado de entradas.

### 4. SEO para IA / GEO y Schema.org (`@graph`)
- Generador automático de **`/llms.txt`** para motores de IA.
- **AI Bot Blocker** en `robots.txt` por crawler (`GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `CCBot`, `Bytespider`, `Meta-ExternalAgent`, etc.).
- **Schema Aggregation (`schemamap`):** Grafo JSON-LD unificado y deduplicado con soporte para `Organization`, `Person`, `WebSite` (`SearchAction`), `WebPage`, `BreadcrumbList`, `Article`, `NewsArticle`, `BlogPosting`, `FAQPage`, `HowTo`, `Event`, `JobPosting`, `Course`, `Product` (WooCommerce) y `LocalBusiness` multi-sede con horarios.

### 5. Sitemaps XML, IndexNow y Herramientas Técnicas
- Sitemaps XML dinámicos por lotes (posts, CPTs, taxonomías e imágenes), **Video SEO Sitemap** y **Google News Sitemap**.
- Integración nativa **IndexNow** (clave automática, verificación `/{key}.txt` y envío al publicar/actualizar).
- Redirección 301 automática de páginas de adjuntos (`attachment`).
- **Breadcrumbs SEO:** shortcode `[adm_breadcrumbs]` y función de plantilla `admseo_breadcrumbs()`.
- Editor seguro de `robots.txt` y `.htaccess` (Modo Avanzado) con validación de sintaxis y respaldo automático.

### 6. Redirecciones, Monitor 404, Auditoría e IA BYOK
- Tablas SQL dedicadas: `admseo_redirects`, `admseo_404_logs` y `admseo_link_index` (100% `$wpdb->prepare()`).
- Redirecciones `301`, `302`, `307`, `410`, `451` con Regex anti-ReDoS, contador de *hits*, auto-redirección al cambiar slug e importación/exportación CSV/JSON.
- Monitor 404 con conversión a redirección 301 en 1 clic.
- Sugerencias de enlaces internos en el editor, **Contenido Huérfano**, **Contenido Pilar Obsoleto**, **Image SEO automático**, **Bulk Editor**, **Escáner ligero de enlaces rotos** y **Task List SEO** con prioridades reales.
- **IA Integrada (BYOK):** Compatible con Google Gemini API, OpenAI, Groq y endpoints personalizados, con campo manual de modelo y API Key cifrada con **AES-256-CBC** usando los salts de WordPress.

### 7. Migración, Actualizaciones Automáticas y Desinstalación
- **Importador en 1 clic** desde Yoast SEO / Premium (`_yoast_wpseo_*` + redirecciones) y Rank Math.
- **Actualizador automático vía GitHub** conectado a `AbelDM/wp-plugins-updates` con botón manual **"Buscar actualizaciones"** en `Plugins instalados` y en *Sistema y White-Label*.
- `uninstall.php` con opción en Ajustes para conservar o eliminar tablas y datos.

---

## Instalación

1. Descarga `adm-seo-1.0.0.zip` desde la sección [Releases](https://github.com/AbelDM/ADM-SEO/releases).
2. Ve a **WordPress → Plugins → Añadir nuevo → Subir plugin**, selecciona el ZIP y actívalo.
3. Completa el **Setup Wizard de 4 pasos** y configura tus módulos.

## Actualizaciones automáticas

El plugin consulta automáticamente el manifiesto de versiones en:

```text
https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/adm-seo/info.json
```

También puedes sobreescribir esta URL definiendo `ADMSEO_UPDATE_INFO_URL` en `wp-config.php` o mediante el filtro `admseo_update_info_url`.
