/**
 * ADM SEO — Panel SPA sin recargas (Fase 1 + Fase 2 completa)
 */
(function () {
	'use strict';

	const cfg = window.admSeoAdminData;
	const root = document.getElementById('admseo-app');
	const wrap = document.querySelector('.admseo-wrap');

	if (!cfg || !root) {
		return;
	}

	const MODULES_CATALOG = [
		{ key: 'meta_social', name: 'Meta, Social y <head> limpio', desc: 'Títulos dinámicos, canónicas, robots, Open Graph, Twitter/X y Slack.', phase: 'Activo' },
		{ key: 'sitemaps', name: 'Sitemaps XML e IndexNow', desc: 'Sitemaps por lotes, imágenes, Video/News Sitemaps e IndexNow.', phase: 'Activo' },
		{ key: 'geo_ai', name: 'SEO para IA / GEO', desc: 'Generador /llms.txt, AI Bot Blocker y Schema Aggregation.', phase: 'Activo' },
		{ key: 'schema', name: 'Schema.org / JSON-LD Modular', desc: 'Grafo unificado: Organization, Article, Product, FAQ, LocalBusiness y más.', phase: 'Activo' },
		{ key: 'redirects_404', name: 'Redirecciones y Monitor 404', desc: '301/302/307/410/451 con Regex, hits, auto-slug y monitor 404.', phase: 'Activo' },
		{ key: 'breadcrumbs', name: 'Breadcrumbs SEO', desc: 'Shortcode [adm_breadcrumbs] y función admseo_breadcrumbs().', phase: 'Activo' },
		{ key: 'analyzer', name: 'Análisis SEO y Legibilidad', desc: 'Palabras clave ilimitadas, sinónimos y puntuación 0-100 en tiempo real.', phase: 'Activo' },
		{ key: 'content_audit', name: 'Auditoría y Enlaces Internos', desc: 'Sugerencias de enlaces, contenido huérfano, Image SEO y Bulk Editor.', phase: 'Activo' },
		{ key: 'ai_byok', name: 'IA Integrada (BYOK Cifrado)', desc: 'Conecta tu propia API Key de Gemini / OpenAI / Groq con AES-256-CBC.', phase: 'Activo' },
	];

	const SITE_TYPES = [
		{ id: 'organization', label: 'Empresa / Corporativo', desc: 'Sitio institucional, agencia o servicios.' },
		{ id: 'blog', label: 'Blog / Contenido', desc: 'Artículos, guías y publicaciones editoriales.' },
		{ id: 'ecommerce', label: 'Tienda WooCommerce', desc: 'Catálogo de productos y comercio electrónico.' },
		{ id: 'news', label: 'Noticias / Medio', desc: 'Portal informativo y noticias frecuentes.' },
		{ id: 'person', label: 'Marca Personal', desc: 'Autor, consultor o creador independiente.' },
		{ id: 'portfolio', label: 'Portafolio / Proyectos', desc: 'Muestra visual de trabajos y casos.' },
	];

	const SEPARATORS = ['-', '|', '·', '•', '—', '–', '/', '»', '›'];

	const state = {
		settings: structuredClone(cfg.settings),
		activeTab: 'dashboard',
		showWizard: Boolean(cfg.openWizard),
		wizardStep: 1,
		redirects: [],
		redirectsLoaded: false,
		logs404: [],
		logs404Loaded: false,
		activeFile: 'robots',
		fileData: { exists: false, writable: false, content: '', path: 'robots.txt', loaded: false },
		audit: { orphans: [], stale_pillar: [], broken: [], loaded: false },
		bulk: { items: [], postType: 'post', search: '', loaded: false },
		tasks: Array.isArray(cfg.tasks) ? cfg.tasks : [],
		hasAiKey: Boolean(cfg.hasAiKey),
		updateResult: null,
	};

	const escapeHtml = (str) =>
		String(str ?? '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');

	async function apiRequest(endpoint, method = 'GET', body = null) {
		const options = {
			method,
			headers: {
				'X-WP-Nonce': cfg.nonce,
				'Content-Type': 'application/json',
			},
			credentials: 'same-origin',
		};
		if (body !== null) {
			options.body = JSON.stringify(body);
		}
		const res = await fetch(cfg.restUrl + endpoint, options);
		const data = await res.json();
		if (!res.ok) {
			throw new Error(data.message || 'Error en la petición al servidor.');
		}
		return data;
	}

	function showToast(message, isError = false) {
		let toast = document.getElementById('admseo-toast');
		if (!toast) {
			toast = document.createElement('div');
			toast.id = 'admseo-toast';
			toast.className = 'admseo-toast';
			document.body.appendChild(toast);
		}
		toast.textContent = message;
		toast.classList.toggle('is-error', isError);
		toast.classList.add('is-visible');
		clearTimeout(toast._timer);
		toast._timer = setTimeout(() => toast.classList.remove('is-visible'), 3400);
	}

	function openMediaPicker(onSelect) {
		if (!window.wp || !window.wp.media) {
			showToast('La biblioteca de medios no está disponible.', true);
			return;
		}
		const frame = window.wp.media({
			title: 'Seleccionar imagen',
			button: { text: 'Usar esta imagen' },
			multiple: false,
			library: { type: 'image' },
		});
		frame.on('select', () => {
			const attachment = frame.state().get('selection').first().toJSON();
			if (attachment && attachment.url) {
				onSelect(attachment.url);
			}
		});
		frame.open();
	}

	async function persistSettings(partial, successMsg = 'Ajustes guardados correctamente.') {
		try {
			const res = await apiRequest('settings', 'POST', partial);
			if (res.settings) {
				state.settings = res.settings;
			}
			if (wrap) {
				wrap.setAttribute('data-admseo-theme', state.settings.ui.theme);
			}
			showToast(successMsg);
			render();
		} catch (err) {
			showToast(err.message, true);
		}
	}

	async function loadRedirects(search = '') {
		try {
			const q = search ? `?search=${encodeURIComponent(search)}` : '';
			const res = await apiRequest(`redirects${q}`);
			state.redirects = res.items || [];
			state.redirectsLoaded = true;
			render();
		} catch (err) {
			showToast(err.message, true);
		}
	}

	async function load404Logs() {
		try {
			const res = await apiRequest('logs-404');
			state.logs404 = res.items || [];
			state.logs404Loaded = true;
			render();
		} catch (err) {
			showToast(err.message, true);
		}
	}

	async function loadSystemFile(fileKey) {
		try {
			const res = await apiRequest(`files/${fileKey}`);
			state.activeFile = fileKey;
			state.fileData = { ...res, loaded: true };
			render();
		} catch (err) {
			showToast(err.message, true);
		}
	}

	async function loadAuditData() {
		try {
			const [overview, broken] = await Promise.all([
				apiRequest('audit/overview'),
				apiRequest('audit/broken-links'),
			]);
			state.audit = {
				orphans: overview.orphans || [],
				stale_pillar: overview.stale_pillar || [],
				broken: broken.items || [],
				loaded: true,
			};
			render();
		} catch (err) {
			showToast(err.message, true);
		}
	}

	async function loadBulkData(postType = state.bulk.postType, search = state.bulk.search) {
		try {
			state.bulk.postType = postType;
			state.bulk.search = search;
			const res = await apiRequest(`bulk?post_type=${encodeURIComponent(postType)}&search=${encodeURIComponent(search)}`);
			state.bulk.items = res.items || [];
			state.bulk.loaded = true;
			render();
		} catch (err) {
			showToast(err.message, true);
		}
	}

	function renderConflictBanner() {
		if (!cfg.conflicts || cfg.conflicts.length === 0) {
			return '';
		}
		const names = cfg.conflicts.map((c) => escapeHtml(c.name)).join(', ');
		return `
			<div class="admseo-alert admseo-alert-warn">
				<div>
					<strong>Conflicto SEO detectado (${names}):</strong>
					Para evitar etiquetas <code>&lt;meta&gt;</code> y JSON-LD duplicados, la salida en <code>&lt;head&gt;</code> está protegida mientras otro plugin SEO siga activo.
				</div>
			</div>
		`;
	}

	function renderWizard() {
		const s = state.settings;
		const step = state.wizardStep;
		const yoastCount = cfg.importable?.yoast_meta_count || 0;
		const rmCount = cfg.importable?.rankmath_meta_count || 0;

		let stepBody = '';
		if (step === 1) {
			stepBody = `
				<h3>1. ¿Qué tipo de sitio web es este?</h3>
				<p style="color:var(--adm-text-muted);margin-top:0;">Define la entidad raíz de Schema JSON-LD y los ajustes iniciales.</p>
				<div class="admseo-type-grid">
					${SITE_TYPES.map(
						(t) => `
						<button type="button" class="admseo-type-option ${s.site.type === t.id ? 'is-active' : ''}" data-wiz-type="${t.id}">
							<strong>${escapeHtml(t.label)}</strong>
							<span>${escapeHtml(t.desc)}</span>
						</button>`
					).join('')}
				</div>
			`;
		} else if (step === 2) {
			stepBody = `
				<h3>2. Identidad de marca y separador</h3>
				<div class="admseo-field">
					<label for="wiz-brand-name">Nombre de marca o sitio</label>
					<input id="wiz-brand-name" class="admseo-input" type="text" value="${escapeHtml(s.site.brand_name || cfg.siteName)}" />
				</div>
				<div class="admseo-field">
					<label>Separador de títulos</label>
					<div class="admseo-sep-picker">
						${SEPARATORS.map(
							(sep) => `<button type="button" class="admseo-sep-btn ${s.site.separator === sep ? 'is-active' : ''}" data-wiz-sep="${escapeHtml(sep)}">${escapeHtml(sep)}</button>`
						).join('')}
					</div>
				</div>
				<div class="admseo-field">
					<label for="wiz-logo-url">Logo de la marca (URL)</label>
					<div class="admseo-input-row">
						<input id="wiz-logo-url" class="admseo-input" type="url" value="${escapeHtml(s.site.logo_url)}" placeholder="https://..." />
						<button type="button" class="admseo-btn" data-media-target="wiz-logo-url">Elegir</button>
					</div>
				</div>
				<div class="admseo-field">
					<label for="wiz-og-img">Imagen social por defecto (1200×630 px)</label>
					<div class="admseo-input-row">
						<input id="wiz-og-img" class="admseo-input" type="url" value="${escapeHtml(s.social.default_image)}" placeholder="https://..." />
						<button type="button" class="admseo-btn" data-media-target="wiz-og-img">Elegir</button>
					</div>
				</div>
			`;
		} else if (step === 3) {
			stepBody = `
				<h3>3. Detección e Importador en 1 clic</h3>
				<p style="color:var(--adm-text-muted);margin-top:0;">Escaneo real de metadatos en tu base de datos:</p>
				<div class="admseo-status-list" style="margin:16px 0;">
					<div class="admseo-status-item"><span>Yoast SEO / Premium</span><strong>${yoastCount} entradas</strong></div>
					<div class="admseo-status-item"><span>Rank Math SEO</span><strong>${rmCount} entradas</strong></div>
				</div>
				<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
					<button type="button" class="admseo-btn admseo-btn-primary" data-run-migrate="yoast" ${yoastCount === 0 ? 'disabled' : ''}>Importar desde Yoast SEO (1 clic)</button>
					<button type="button" class="admseo-btn admseo-btn-primary" data-run-migrate="rankmath" ${rmCount === 0 ? 'disabled' : ''}>Importar desde Rank Math (1 clic)</button>
				</div>
				<div class="admseo-alert admseo-alert-info">
					<div>${yoastCount > 0 || rmCount > 0 ? 'La importación copia títulos, metadescripciones, canónicas, keywords, contenido pilar y redirecciones sin borrar los datos originales.' : 'Instalación limpia: sin metadatos previos de Yoast ni Rank Math.'}</div>
				</div>
			`;
		} else {
			stepBody = `
				<h3>4. Activa los módulos que necesitas</h3>
				<div class="admseo-modules-grid" style="margin-top:14px;">
					${MODULES_CATALOG.map(
						(m) => `
						<div class="admseo-module-card">
							<div class="admseo-module-top">
								<div>
									<div class="admseo-module-name">${escapeHtml(m.name)}</div>
									<p class="admseo-module-desc">${escapeHtml(m.desc)}</p>
								</div>
								<label class="admseo-switch">
									<input type="checkbox" data-wiz-mod="${m.key}" ${s.modules[m.key] ? 'checked' : ''} />
									<span class="admseo-switch-slider"></span>
								</label>
							</div>
						</div>`
					).join('')}
				</div>
			`;
		}

		root.innerHTML = `
			<div class="admseo-wizard">
				<div class="admseo-section-head">
					<div>
						<h2>Asistente de configuración — ${escapeHtml(cfg.brandLabel)}</h2>
						<p>Configura tu SEO técnico en 4 pasos sencillos.</p>
					</div>
					<button type="button" class="admseo-btn" id="admseo-wizard-skip">Ir al panel</button>
				</div>
				<div class="admseo-wizard-steps">
					<div class="admseo-wizard-step ${step === 1 ? 'is-active' : step > 1 ? 'is-done' : ''}">1. Tipo de sitio</div>
					<div class="admseo-wizard-step ${step === 2 ? 'is-active' : step > 2 ? 'is-done' : ''}">2. Marca y Logo</div>
					<div class="admseo-wizard-step ${step === 3 ? 'is-active' : step > 3 ? 'is-done' : ''}">3. Importador</div>
					<div class="admseo-wizard-step ${step === 4 ? 'is-active' : ''}">4. Módulos</div>
				</div>
				${stepBody}
				<div class="admseo-wizard-footer">
					<button type="button" class="admseo-btn" id="admseo-wiz-prev" ${step === 1 ? 'disabled' : ''}>Anterior</button>
					${
						step < 4
							? '<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-wiz-next">Siguiente</button>'
							: '<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-wiz-finish">Finalizar y guardar</button>'
					}
				</div>
			</div>
		`;

		bindWizardEvents();
	}

	function bindWizardEvents() {
		document.getElementById('admseo-wizard-skip')?.addEventListener('click', () => {
			state.showWizard = false;
			render();
		});
		document.querySelectorAll('[data-wiz-type]').forEach((btn) =>
			btn.addEventListener('click', () => {
				state.settings.site.type = btn.getAttribute('data-wiz-type');
				renderWizard();
			})
		);
		document.querySelectorAll('[data-wiz-sep]').forEach((btn) =>
			btn.addEventListener('click', () => {
				state.settings.site.separator = btn.getAttribute('data-wiz-sep');
				renderWizard();
			})
		);
		document.querySelectorAll('[data-media-target]').forEach((btn) =>
			btn.addEventListener('click', () => {
				const targetId = btn.getAttribute('data-media-target');
				openMediaPicker((url) => {
					const input = document.getElementById(targetId);
					if (input) input.value = url;
					if (targetId === 'wiz-logo-url') state.settings.site.logo_url = url;
					if (targetId === 'wiz-og-img') state.settings.social.default_image = url;
				});
			})
		);
		document.querySelectorAll('[data-wiz-mod]').forEach((chk) =>
			chk.addEventListener('change', () => {
				state.settings.modules[chk.getAttribute('data-wiz-mod')] = chk.checked;
			})
		);
		document.querySelectorAll('[data-run-migrate]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				const src = btn.getAttribute('data-run-migrate');
				btn.disabled = true;
				try {
					const res = await apiRequest(`migrate/${src}`, 'POST', { overwrite: false });
					showToast(res.message);
				} catch (err) {
					showToast(err.message, true);
				} finally {
					btn.disabled = false;
				}
			})
		);
		const capture = () => {
			const b = document.getElementById('wiz-brand-name');
			const l = document.getElementById('wiz-logo-url');
			const o = document.getElementById('wiz-og-img');
			if (b) state.settings.site.brand_name = b.value;
			if (l) state.settings.site.logo_url = l.value;
			if (o) state.settings.social.default_image = o.value;
		};
		document.getElementById('admseo-wiz-prev')?.addEventListener('click', () => {
			capture();
			state.wizardStep = Math.max(1, state.wizardStep - 1);
			renderWizard();
		});
		document.getElementById('admseo-wiz-next')?.addEventListener('click', () => {
			capture();
			state.wizardStep = Math.min(4, state.wizardStep + 1);
			renderWizard();
		});
		document.getElementById('admseo-wiz-finish')?.addEventListener('click', async () => {
			capture();
			try {
				const res = await apiRequest('wizard', 'POST', {
					site: state.settings.site,
					social: state.settings.social,
					modules: state.settings.modules,
				});
				if (res.settings) state.settings = res.settings;
				state.showWizard = false;
				showToast('¡Configuración inicial completada!');
				render();
			} catch (err) {
				showToast(err.message, true);
			}
		});
	}

	function renderMainPanel() {
		const s = state.settings;
		const isAdvanced = s.ui.mode === 'advanced';

		if (state.activeTab === 'dashboard') {
			const prioLabels = { high: 'Alta', medium: 'Media', low: 'Baja' };
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Módulos y Panel Principal</h2>
						<p>Task List SEO con prioridades reales y control de módulos sin recargar.</p>
					</div>
					<button type="button" class="admseo-btn" id="admseo-open-wizard">Abrir Setup Wizard</button>
				</div>
				${renderConflictBanner()}
				<div class="admseo-card">
					<h3 class="admseo-card-title">Task List SEO (${state.tasks.length} pendientes)</h3>
					${
						state.tasks.length === 0
							? '<p style="margin:0;color:var(--adm-success);font-weight:600;">¡Excelente! No hay tareas SEO pendientes en este momento.</p>'
							: `<div class="admseo-task-list">
								${state.tasks
									.map(
										(t) => `
									<div class="admseo-task-item">
										<div>
											<span class="admseo-badge admseo-prio-${escapeHtml(t.priority)}" style="margin-right:8px;">${escapeHtml(prioLabels[t.priority] || t.priority)}</span>
											<strong>${escapeHtml(t.title)}</strong>
											<div style="font-size:12.5px;color:var(--adm-text-muted);margin-top:3px;">${escapeHtml(t.desc)}</div>
										</div>
										<button type="button" class="admseo-btn" data-nav="${escapeHtml(t.tab)}">Resolver →</button>
									</div>`
									)
									.join('')}
							</div>`
					}
				</div>
				<div class="admseo-modules-grid">
					${MODULES_CATALOG.map(
						(m) => `
						<div class="admseo-module-card">
							<div class="admseo-module-top">
								<div>
									<div class="admseo-module-name">${escapeHtml(m.name)}</div>
									<p class="admseo-module-desc">${escapeHtml(m.desc)}</p>
								</div>
								<label class="admseo-switch">
									<input type="checkbox" data-mod-toggle="${m.key}" ${s.modules[m.key] ? 'checked' : ''} />
									<span class="admseo-switch-slider"></span>
								</label>
							</div>
							<div>
								<span class="admseo-badge ${s.modules[m.key] ? 'admseo-badge-active' : 'admseo-badge-phase'}">
									${s.modules[m.key] ? 'Activado' : 'Inactivo'} · ${escapeHtml(m.phase)}
								</span>
							</div>
						</div>`
					).join('')}
				</div>
			`;
		}

		if (state.activeTab === 'titles') {
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Títulos, Metas y &lt;head&gt;</h2>
						<p>Variables: <code>%%title%%</code> <code>%%sitename%%</code> <code>%%sep%%</code> <code>%%excerpt%%</code> <code>%%category%%</code> <code>%%currentyear%%</code> <code>%%page%%</code></p>
					</div>
					<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-titles">Guardar cambios</button>
				</div>
				<div class="admseo-card">
					<h3 class="admseo-card-title">Identidad y Separador</h3>
					<div class="admseo-form-grid">
						<div class="admseo-field">
							<label for="f-brand-name">Nombre de marca</label>
							<input id="f-brand-name" class="admseo-input" type="text" value="${escapeHtml(s.site.brand_name)}" placeholder="${escapeHtml(cfg.siteName)}" />
						</div>
						<div class="admseo-field">
							<label>Separador de títulos</label>
							<div class="admseo-sep-picker">
								${SEPARATORS.map((sep) => `<button type="button" class="admseo-sep-btn ${s.site.separator === sep ? 'is-active' : ''}" data-sep-pick="${escapeHtml(sep)}">${escapeHtml(sep)}</button>`).join('')}
							</div>
						</div>
					</div>
				</div>
				<div class="admseo-card">
					<h3 class="admseo-card-title">Plantillas</h3>
					<div class="admseo-form-grid">
						<div class="admseo-field"><label for="f-home-title">Título Portada</label><input id="f-home-title" class="admseo-input" value="${escapeHtml(s.titles.home_title)}" /></div>
						<div class="admseo-field"><label for="f-home-desc">Descripción Portada</label><input id="f-home-desc" class="admseo-input" value="${escapeHtml(s.titles.home_description)}" /></div>
						<div class="admseo-field"><label for="f-post-title">Plantilla Entradas</label><input id="f-post-title" class="admseo-input" value="${escapeHtml(s.titles.post_title)}" /></div>
						<div class="admseo-field"><label for="f-page-title">Plantilla Páginas</label><input id="f-page-title" class="admseo-input" value="${escapeHtml(s.titles.page_title)}" /></div>
					</div>
					${
						isAdvanced
							? `<div class="admseo-form-grid" style="margin-top:8px;">
								<div class="admseo-field"><label for="f-post-desc">Descripción Entradas</label><input id="f-post-desc" class="admseo-input" value="${escapeHtml(s.titles.post_description)}" /></div>
								<div class="admseo-field"><label for="f-archive-title">Plantilla Archivos</label><input id="f-archive-title" class="admseo-input" value="${escapeHtml(s.titles.archive_title)}" /></div>
							</div>`
							: ''
					}
				</div>
				<div class="admseo-card">
					<h3 class="admseo-card-title">Robots y Limpieza</h3>
					<div class="admseo-toggle-row">
						<div><strong>Noindex en páginas de búsqueda</strong></div>
						<label class="admseo-switch"><input type="checkbox" id="f-noindex-search" ${s.titles.noindex_search ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
					</div>
					<div class="admseo-toggle-row">
						<div><strong>Protección automática anti-duplicados</strong></div>
						<label class="admseo-switch"><input type="checkbox" id="f-disable-conflict" ${s.head.disable_on_conflict ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
					</div>
					${
						isAdvanced
							? `<div class="admseo-toggle-row"><div><strong>Noindex en etiquetas (Tags)</strong></div><label class="admseo-switch"><input type="checkbox" id="f-noindex-tags" ${s.titles.noindex_tags ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
							<div class="admseo-toggle-row"><div><strong>Noindex en archivos de autor</strong></div><label class="admseo-switch"><input type="checkbox" id="f-noindex-author" ${s.titles.noindex_author ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
							<div class="admseo-toggle-row"><div><strong>Limpiar shortlink, RSD, wlwmanifest y generator</strong></div><label class="admseo-switch"><input type="checkbox" id="f-clean-head" ${s.head.remove_generator ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>`
							: ''
					}
				</div>
			`;
		}

		if (state.activeTab === 'social') {
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Redes Sociales</h2>
						<p>Open Graph (Facebook/WhatsApp), Twitter/X Cards y Slack.</p>
					</div>
					<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-social">Guardar cambios</button>
				</div>
				<div class="admseo-card">
					<div class="admseo-toggle-row"><div><strong>Open Graph</strong></div><label class="admseo-switch"><input type="checkbox" id="f-enable-og" ${s.social.enable_og ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-toggle-row"><div><strong>Twitter / X Cards</strong></div><label class="admseo-switch"><input type="checkbox" id="f-enable-tw" ${s.social.enable_twitter ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-toggle-row"><div><strong>Metadatos Slack (Autor y tiempo de lectura)</strong></div><label class="admseo-switch"><input type="checkbox" id="f-enable-slack" ${s.social.enable_slack ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
				</div>
				<div class="admseo-card">
					<div class="admseo-field">
						<label for="f-social-img">Imagen social por defecto (1200×630 px)</label>
						<div class="admseo-input-row">
							<input id="f-social-img" class="admseo-input" type="url" value="${escapeHtml(s.social.default_image)}" placeholder="https://..." />
							<button type="button" class="admseo-btn" id="admseo-pick-social-img">Elegir</button>
						</div>
					</div>
					<div class="admseo-form-grid">
						<div class="admseo-field">
							<label for="f-tw-card">Formato Twitter / X</label>
							<select id="f-tw-card" class="admseo-select">
								<option value="summary_large_image" ${s.social.twitter_card_type === 'summary_large_image' ? 'selected' : ''}>Imagen grande (summary_large_image)</option>
								<option value="summary" ${s.social.twitter_card_type === 'summary' ? 'selected' : ''}>Compacta (summary)</option>
							</select>
						</div>
						<div class="admseo-field">
							<label for="f-tw-site">Usuario X (sin @)</label>
							<input id="f-tw-site" class="admseo-input" value="${escapeHtml(s.social.twitter_site)}" />
						</div>
					</div>
				</div>
			`;
		}

		if (state.activeTab === 'sitemaps') {
			const base = cfg.siteUrl.replace(/\/$/, '');
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Sitemaps XML, IndexNow y Herramientas Técnicas</h2>
						<p>Sitemaps dinámicos en lotes, IndexNow, adjuntos y Breadcrumbs.</p>
					</div>
					<div style="display:flex;gap:8px;">
						<button type="button" class="admseo-btn" id="admseo-flush-sitemaps">Refrescar rutas</button>
						<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-sitemaps">Guardar cambios</button>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Sitemaps XML</h3>
					<div class="admseo-status-list" style="margin-bottom:14px;">
						<div class="admseo-status-item"><span>Índice principal</span><a href="${escapeHtml(base)}/sitemap_index.xml" target="_blank" rel="noopener">Abrir XML ↗</a></div>
						<div class="admseo-status-item"><span>Video SEO Sitemap</span><a href="${escapeHtml(base)}/admseo-video-sitemap.xml" target="_blank" rel="noopener">Abrir XML ↗</a></div>
						<div class="admseo-status-item"><span>News SEO Sitemap</span><a href="${escapeHtml(base)}/admseo-news-sitemap.xml" target="_blank" rel="noopener">Abrir XML ↗</a></div>
					</div>
					<div class="admseo-toggle-row"><div><strong>Activar Sitemaps XML de ADM SEO</strong></div><label class="admseo-switch"><input type="checkbox" id="f-sm-enabled" ${s.sitemaps.enabled ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-toggle-row"><div><strong>Incluir imágenes en Sitemaps</strong></div><label class="admseo-switch"><input type="checkbox" id="f-sm-images" ${s.sitemaps.include_images ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-toggle-row"><div><strong>Video SEO Sitemap</strong></div><label class="admseo-switch"><input type="checkbox" id="f-sm-video" ${s.sitemaps.enable_video ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-toggle-row"><div><strong>Google News Sitemap (últimas 48h)</strong></div><label class="admseo-switch"><input type="checkbox" id="f-sm-news" ${s.sitemaps.enable_news ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-form-grid" style="margin-top:12px;">
						<div class="admseo-field"><label for="f-sm-perpage">URLs por lote</label><input id="f-sm-perpage" type="number" min="50" max="5000" class="admseo-input" value="${escapeHtml(s.sitemaps.items_per_page)}" /></div>
						<div class="admseo-field"><label for="f-sm-news-name">Nombre de publicación (News)</label><input id="f-sm-news-name" class="admseo-input" value="${escapeHtml(s.sitemaps.news_name)}" placeholder="${escapeHtml(cfg.siteName)}" /></div>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">IndexNow (Bing / Yandex)</h3>
					<div class="admseo-toggle-row"><div><strong>Envío automático al publicar o actualizar</strong></div><label class="admseo-switch"><input type="checkbox" id="f-in-enabled" ${s.technical.indexnow_enabled ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-field" style="margin-top:12px;">
						<label>Clave API IndexNow</label>
						<div class="admseo-input-row">
							<input id="f-in-key" class="admseo-input" readonly value="${escapeHtml(s.technical.indexnow_key || 'Se generará automáticamente al activar')}" />
							<button type="button" class="admseo-btn" id="admseo-regen-in">Regenerar</button>
							<button type="button" class="admseo-btn" id="admseo-ping-in">Enviar portada ahora</button>
						</div>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Adjuntos y Breadcrumbs</h3>
					<div class="admseo-toggle-row"><div><strong>Redirigir páginas de adjuntos (301 al post padre)</strong></div><label class="admseo-switch"><input type="checkbox" id="f-redir-att" ${s.technical.redirect_attachment ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-form-grid" style="margin-top:12px;">
						<div class="admseo-field"><label for="f-bc-home">Texto de Inicio (Breadcrumbs)</label><input id="f-bc-home" class="admseo-input" value="${escapeHtml(s.technical.breadcrumb_home)}" /></div>
						<div class="admseo-field"><label for="f-bc-sep">Separador</label><input id="f-bc-sep" class="admseo-input" value="${escapeHtml(s.technical.breadcrumb_sep)}" /></div>
					</div>
					<small style="color:var(--adm-text-muted);">Uso en contenido: <code>[adm_breadcrumbs]</code> · En plantilla PHP: <code>&lt;?php admseo_breadcrumbs(); ?&gt;</code></small>
				</div>
			`;
		}

		if (state.activeTab === 'geo') {
			const base = cfg.siteUrl.replace(/\/$/, '');
			const bots = s.geo.blocked_ai_bots || {};
			return `
				<div class="admseo-section-head">
					<div>
						<h2>SEO para IA / GEO</h2>
						<p>Generador /llms.txt, AI Bot Blocker en robots.txt y Schema Aggregation.</p>
					</div>
					<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-geo">Guardar cambios</button>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Archivo /llms.txt y Schema Aggregation</h3>
					<div class="admseo-toggle-row">
						<div><strong>Generar /llms.txt automáticamente</strong> · <a href="${escapeHtml(base)}/llms.txt" target="_blank" rel="noopener">Ver /llms.txt ↗</a></div>
						<label class="admseo-switch"><input type="checkbox" id="f-llms-enabled" ${s.geo.enable_llms_txt ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
					</div>
					<div class="admseo-toggle-row">
						<div><strong>Schema Aggregation (schemamap)</strong><div style="font-size:12px;color:var(--adm-text-muted);">Unifica y deduplica el grafo JSON-LD en un único bloque limpio.</div></div>
						<label class="admseo-switch"><input type="checkbox" id="f-schema-agg" ${s.geo.schema_aggregate ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
					</div>
					<div class="admseo-field" style="margin-top:12px;">
						<label for="f-llms-intro">Contexto adicional para modelos de IA (opcional)</label>
						<textarea id="f-llms-intro" class="admseo-textarea" rows="3" placeholder="Resume brevemente tus productos, servicios o especialidad para motores generativos...">${escapeHtml(s.geo.llms_intro)}</textarea>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">AI Bot Blocker (Bloquear crawlers de entrenamiento en robots.txt)</h3>
					<div class="admseo-bot-grid">
						${Object.keys(bots)
							.map(
								(bot) => `
							<div class="admseo-bot-item">
								<span>${escapeHtml(bot)}</span>
								<label class="admseo-switch">
									<input type="checkbox" data-ai-bot="${escapeHtml(bot)}" ${bots[bot] ? 'checked' : ''} />
									<span class="admseo-switch-slider"></span>
								</label>
							</div>`
							)
							.join('')}
					</div>
				</div>
			`;
		}

		if (state.activeTab === 'schema') {
			const lb = s.schema.local_business || { enabled: false, type: 'LocalBusiness', locations: [] };
			const locs = Array.isArray(lb.locations) ? lb.locations : [];
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Schema.org / JSON-LD Modular</h2>
						<p>Grafo unificado @graph con soporte de LocalBusiness multi-sede y WooCommerce.</p>
					</div>
					<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-schema">Guardar cambios</button>
				</div>

				<div class="admseo-card">
					<div class="admseo-form-grid">
						<div class="admseo-field">
							<label for="f-schema-article">Tipo de artículo por defecto</label>
							<select id="f-schema-article" class="admseo-select">
								<option value="Article" ${s.schema.default_article_type === 'Article' ? 'selected' : ''}>Article</option>
								<option value="NewsArticle" ${s.schema.default_article_type === 'NewsArticle' ? 'selected' : ''}>NewsArticle</option>
								<option value="BlogPosting" ${s.schema.default_article_type === 'BlogPosting' ? 'selected' : ''}>BlogPosting</option>
							</select>
						</div>
					</div>
					<div class="admseo-toggle-row">
						<div><strong>WebSite SearchAction (Sitelinks Searchbox)</strong></div>
						<label class="admseo-switch"><input type="checkbox" id="f-schema-search" ${s.schema.enable_search_action ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
					</div>
				</div>

				<div class="admseo-card">
					<div class="admseo-section-head" style="margin-bottom:12px;">
						<h3 class="admseo-card-title" style="margin:0;">LocalBusiness (Múltiples Sedes y Horarios)</h3>
						<button type="button" class="admseo-btn" id="admseo-add-location">+ Añadir sede</button>
					</div>
					<div class="admseo-toggle-row">
						<div><strong>Activar Schema LocalBusiness</strong></div>
						<label class="admseo-switch"><input type="checkbox" id="f-lb-enabled" ${lb.enabled ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
					</div>
					<div class="admseo-field" style="margin-top:12px;">
						<label for="f-lb-type">Subtipo Schema (ej. LocalBusiness, Store, Dentist, Restaurant)</label>
						<input id="f-lb-type" class="admseo-input" value="${escapeHtml(lb.type || 'LocalBusiness')}" />
					</div>
					<div id="admseo-locations-list">
						${
							locs.length === 0
								? '<p style="color:var(--adm-text-muted);font-size:13px;">No hay sedes configuradas. Haz clic en "+ Añadir sede" para agregar una.</p>'
								: locs
										.map(
											(loc, idx) => `
									<div class="admseo-card" style="background:var(--adm-bg);margin-top:10px;" data-loc-index="${idx}">
										<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
											<strong>Sede #${idx + 1}</strong>
											<button type="button" class="admseo-btn admseo-btn-danger" data-remove-loc="${idx}">Eliminar</button>
										</div>
										<div class="admseo-form-grid">
											<div class="admseo-field"><label>Nombre</label><input class="admseo-input" data-loc-field="name" value="${escapeHtml(loc.name)}" /></div>
											<div class="admseo-field"><label>Dirección</label><input class="admseo-input" data-loc-field="street" value="${escapeHtml(loc.street)}" /></div>
											<div class="admseo-field"><label>Ciudad</label><input class="admseo-input" data-loc-field="city" value="${escapeHtml(loc.city)}" /></div>
											<div class="admseo-field"><label>Región / Estado</label><input class="admseo-input" data-loc-field="region" value="${escapeHtml(loc.region)}" /></div>
											<div class="admseo-field"><label>País (ISO 2 letras)</label><input class="admseo-input" data-loc-field="country" maxlength="2" value="${escapeHtml(loc.country)}" placeholder="PE" /></div>
											<div class="admseo-field"><label>Teléfono</label><input class="admseo-input" data-loc-field="phone" value="${escapeHtml(loc.phone)}" /></div>
											<div class="admseo-field"><label>Horario (ej. Mo-Fr 09:00-18:00)</label><input class="admseo-input" data-loc-field="hours" value="${escapeHtml(loc.hours)}" /></div>
										</div>
									</div>`
										)
										.join('')
						}
					</div>
				</div>
			`;
		}

		if (state.activeTab === 'redirects') {
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Gestor de Redirecciones y Monitor 404</h2>
						<p>301, 302, 307, 410, 451 con contador de hits, CSV/JSON y detección automática de cambios de slug.</p>
					</div>
					<div style="display:flex;gap:8px;">
						<button type="button" class="admseo-btn" id="admseo-export-csv">Exportar CSV</button>
						<button type="button" class="admseo-btn" id="admseo-export-json">Exportar JSON</button>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Nueva Redirección</h3>
					<div class="admseo-form-grid">
						<div class="admseo-field"><label for="r-source">Origen (ej. /url-antigua)</label><input id="r-source" class="admseo-input" placeholder="/ruta-antigua" /></div>
						<div class="admseo-field"><label for="r-target">Destino (ej. /url-nueva o https://...)</label><input id="r-target" class="admseo-input" placeholder="/ruta-nueva" /></div>
						<div class="admseo-field">
							<label for="r-code">Código HTTP</label>
							<select id="r-code" class="admseo-select">
								<option value="301">301 Permanente</option>
								<option value="302">302 Temporal</option>
								<option value="307">307 Temporal estricta</option>
								<option value="410">410 Eliminado (Gone)</option>
								<option value="451">451 Motivos legales</option>
							</select>
						</div>
					</div>
					<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
						${
							isAdvanced
								? '<label style="display:flex;align-items:center;gap:8px;font-size:13px;"><input type="checkbox" id="r-regex" /> Usar expresión regular (Regex seguro)</label>'
								: '<span></span>'
						}
						<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-add-redirect">Crear redirección</button>
					</div>
				</div>

				<div class="admseo-table-wrap" style="margin-bottom:20px;">
					<table class="admseo-table">
						<thead><tr><th>Origen</th><th>Destino</th><th>Código</th><th>Hits</th><th>Acciones</th></tr></thead>
						<tbody>
							${
								state.redirects.length === 0
									? '<tr><td colspan="5" style="text-align:center;color:var(--adm-text-muted);padding:20px;">Aún no hay redirecciones registradas.</td></tr>'
									: state.redirects
											.map(
												(r) => `
										<tr>
											<td><code>${escapeHtml(r.source_url)}</code> ${Number(r.is_regex) ? '<span class="admseo-badge admseo-badge-phase">REGEX</span>' : ''}</td>
											<td>${r.target_url ? `<code>${escapeHtml(r.target_url)}</code>` : '—'}</td>
											<td><span class="admseo-code-pill">${escapeHtml(r.status_code)}</span></td>
											<td>${escapeHtml(r.hits)}</td>
											<td><button type="button" class="admseo-btn admseo-btn-danger" data-del-redir="${r.id}">Eliminar</button></td>
										</tr>`
											)
											.join('')
							}
						</tbody>
					</table>
				</div>

				<div class="admseo-card">
					<div class="admseo-section-head" style="margin-bottom:12px;">
						<h3 class="admseo-card-title" style="margin:0;">Monitor de Errores 404</h3>
						<button type="button" class="admseo-btn admseo-btn-danger" id="admseo-clear-404">Vaciar historial 404</button>
					</div>
					<div class="admseo-table-wrap">
						<table class="admseo-table">
							<thead><tr><th>URL no encontrada</th><th>Hits</th><th>Última vez</th><th>Acciones</th></tr></thead>
							<tbody>
								${
									state.logs404.length === 0
										? '<tr><td colspan="4" style="text-align:center;color:var(--adm-text-muted);padding:20px;">Sin errores 404 registrados.</td></tr>'
										: state.logs404
												.map(
													(l) => `
											<tr>
												<td><code>${escapeHtml(l.request_url)}</code></td>
												<td><strong>${escapeHtml(l.hits)}</strong></td>
												<td>${escapeHtml(l.last_seen_at)}</td>
												<td style="display:flex;gap:6px;">
													<button type="button" class="admseo-btn" data-convert-404="${l.id}" data-url="${escapeHtml(l.request_url)}">Crear 301</button>
													<button type="button" class="admseo-btn admseo-btn-danger" data-del-404="${l.id}">Borrar</button>
												</td>
											</tr>`
												)
												.join('')
								}
							</tbody>
						</table>
					</div>
				</div>
			`;
		}

		if (state.activeTab === 'audit') {
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Auditoría de Contenido, Enlaces e Image SEO</h2>
						<p>Detecta contenido huérfano, pilares obsoletos y automatiza textos alt/title.</p>
					</div>
					<div style="display:flex;gap:8px;">
						<button type="button" class="admseo-btn" id="admseo-reindex-links">Reindexar enlaces SQL</button>
						<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-audit">Guardar Image SEO</button>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Image SEO Automático</h3>
					<div class="admseo-toggle-row"><div><strong>Rellenar atributo <code>alt</code> faltante automáticamente</strong></div><label class="admseo-switch"><input type="checkbox" id="f-img-alt" ${s.image_seo?.auto_alt ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-toggle-row"><div><strong>Rellenar atributo <code>title</code> faltante</strong></div><label class="admseo-switch"><input type="checkbox" id="f-img-title" ${s.image_seo?.auto_title ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
					<div class="admseo-form-grid" style="margin-top:12px;">
						<div class="admseo-field"><label for="f-img-alt-tpl">Plantilla Alt (%%posttitle%%, %%filename%%, %%sitename%%)</label><input id="f-img-alt-tpl" class="admseo-input" value="${escapeHtml(s.image_seo?.alt_template || '%%posttitle%% - %%filename%%')}" /></div>
						<div class="admseo-field"><label for="f-audit-days">Días para considerar Pilar Obsoleto</label><input id="f-audit-days" type="number" min="30" max="1095" class="admseo-input" value="${escapeHtml(s.audit?.stale_days || 180)}" /></div>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Contenido Huérfano (0 enlaces internos entrantes) — ${state.audit.orphans.length}</h3>
					<div class="admseo-table-wrap">
						<table class="admseo-table">
							<thead><tr><th>Título</th><th>Tipo</th><th>Modificado</th><th>Acción</th></tr></thead>
							<tbody>
								${
									state.audit.orphans.length === 0
										? '<tr><td colspan="4" style="text-align:center;color:var(--adm-text-muted);padding:18px;">No se detectó contenido huérfano. Ejecuta "Reindexar enlaces SQL" si acabas de instalar el plugin.</td></tr>'
										: state.audit.orphans
												.map((p) => `<tr><td><strong>${escapeHtml(p.title)}</strong></td><td>${escapeHtml(p.post_type)}</td><td>${escapeHtml(p.modified)}</td><td><a class="admseo-btn" href="${escapeHtml(p.edit_url)}">Editar</a></td></tr>`)
												.join('')
								}
							</tbody>
						</table>
					</div>
				</div>

				<div class="admseo-card">
					<h3 class="admseo-card-title">Contenido Pilar Obsoleto — ${state.audit.stale_pillar.length}</h3>
					<div class="admseo-table-wrap">
						<table class="admseo-table">
							<thead><tr><th>Título</th><th>Tipo</th><th>Última actualización</th><th>Acción</th></tr></thead>
							<tbody>
								${
									state.audit.stale_pillar.length === 0
										? '<tr><td colspan="4" style="text-align:center;color:var(--adm-text-muted);padding:18px;">Todos tus contenidos pilar están al día.</td></tr>'
										: state.audit.stale_pillar
												.map((p) => `<tr><td><strong>${escapeHtml(p.title)}</strong></td><td>${escapeHtml(p.post_type)}</td><td>${escapeHtml(p.modified)}</td><td><a class="admseo-btn" href="${escapeHtml(p.edit_url)}">Actualizar</a></td></tr>`)
												.join('')
								}
							</tbody>
						</table>
					</div>
				</div>

				<div class="admseo-card">
					<div class="admseo-section-head" style="margin-bottom:12px;">
						<h3 class="admseo-card-title" style="margin:0;">Escáner Ligero de Enlaces Rotos (${state.audit.broken.length})</h3>
						<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-scan-broken">Escanear lote (15 enlaces)</button>
					</div>
					<div class="admseo-table-wrap">
						<table class="admseo-table">
							<thead><tr><th>Origen</th><th>URL rota</th><th>HTTP</th><th>Acción</th></tr></thead>
							<tbody>
								${
									state.audit.broken.length === 0
										? '<tr><td colspan="4" style="text-align:center;color:var(--adm-text-muted);padding:18px;">No se han detectado enlaces rotos.</td></tr>'
										: state.audit.broken
												.map(
													(b) => `
											<tr>
												<td><strong>${escapeHtml(b.source_title)}</strong></td>
												<td><code>${escapeHtml(b.target_url)}</code></td>
												<td><span class="admseo-badge admseo-prio-high">${b.http_status || 'Sin resp.'}</span></td>
												<td><a class="admseo-btn" href="${escapeHtml(b.edit_url)}">Corregir</a></td>
											</tr>`
												)
												.join('')
								}
							</tbody>
						</table>
					</div>
				</div>
			`;
		}

		if (state.activeTab === 'bulk') {
			const aiReady = Boolean(s.modules.ai_byok && state.hasAiKey && s.ai?.model);
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Bulk Editor SEO</h2>
						<p>Edita títulos y metadescripciones en lote sin abrir cada entrada${aiReady ? ' (con asistencia IA BYOK)' : ''}.</p>
					</div>
					<div style="display:flex;gap:8px;">
						<select id="f-bulk-type" class="admseo-select" style="width:auto;">
							<option value="post" ${state.bulk.postType === 'post' ? 'selected' : ''}>Entradas</option>
							<option value="page" ${state.bulk.postType === 'page' ? 'selected' : ''}>Páginas</option>
						</select>
						<input id="f-bulk-search" class="admseo-input" style="width:200px;" placeholder="Buscar..." value="${escapeHtml(state.bulk.search)}" />
						<button type="button" class="admseo-btn" id="admseo-bulk-filter">Filtrar</button>
					</div>
				</div>
				<div class="admseo-table-wrap">
					<table class="admseo-table">
						<thead><tr><th>Entrada</th><th>Título SEO</th><th>Metadescripción</th><th>Score</th><th>Guardar</th></tr></thead>
						<tbody>
							${
								state.bulk.items.length === 0
									? '<tr><td colspan="5" style="text-align:center;color:var(--adm-text-muted);padding:20px;">No hay entradas publicadas que coincidan.</td></tr>'
									: state.bulk.items
											.map(
												(item) => `
										<tr data-bulk-row="${item.id}">
											<td><strong>${escapeHtml(item.post_title)}</strong><div style="font-size:11.5px;margin-top:4px;"><label><input type="checkbox" data-b-noindex ${item.noindex ? 'checked' : ''} /> noindex</label> · <label><input type="checkbox" data-b-pillar ${item.cornerstone ? 'checked' : ''} /> Pilar</label></div></td>
											<td>
												<div class="admseo-input-row">
													<input class="admseo-input" data-b-title value="${escapeHtml(item.seo_title)}" placeholder="Plantilla automática" />
													${aiReady ? `<button type="button" class="admseo-btn" data-b-ai="title" data-b-posttitle="${escapeHtml(item.post_title)}" title="Generar título con IA">✨</button>` : ''}
												</div>
											</td>
											<td>
												<div class="admseo-input-row">
													<input class="admseo-input" data-b-desc value="${escapeHtml(item.seo_desc)}" placeholder="Metadescripción..." />
													${aiReady ? `<button type="button" class="admseo-btn" data-b-ai="description" data-b-posttitle="${escapeHtml(item.post_title)}" title="Generar descripción con IA">✨</button>` : ''}
												</div>
											</td>
											<td><span class="admseo-code-pill">${escapeHtml(item.score)}/100</span></td>
											<td><button type="button" class="admseo-btn admseo-btn-primary" data-b-save="${item.id}">Guardar</button></td>
										</tr>`
											)
											.join('')
							}
						</tbody>
					</table>
				</div>
			`;
		}

		if (state.activeTab === 'ai') {
			const ai = s.ai || {};
			return `
				<div class="admseo-section-head">
					<div>
						<h2>IA Integrada (BYOK — API Key Propia Cifrada)</h2>
						<p>Conecta Google Gemini API, OpenAI, Groq o cualquier endpoint compatible. Tu clave se cifra con AES-256-CBC.</p>
					</div>
					<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-ai">Guardar configuración IA</button>
				</div>

				<div class="admseo-card">
					<div class="admseo-form-grid">
						<div class="admseo-field">
							<label for="f-ai-provider">Proveedor de IA</label>
							<select id="f-ai-provider" class="admseo-select">
								<option value="gemini" ${ai.provider === 'gemini' ? 'selected' : ''}>Google Gemini API</option>
								<option value="openai" ${ai.provider === 'openai' ? 'selected' : ''}>OpenAI API</option>
								<option value="groq" ${ai.provider === 'groq' ? 'selected' : ''}>Groq (OpenAI-compatible)</option>
								<option value="custom" ${ai.provider === 'custom' ? 'selected' : ''}>Endpoint OpenAI-compatible personalizado</option>
							</select>
						</div>
						<div class="admseo-field">
							<label for="f-ai-model">Nombre exacto del modelo (campo manual)</label>
							<input id="f-ai-model" class="admseo-input" value="${escapeHtml(ai.model || '')}" placeholder="Ej: gemini-2.5-flash, llama-3.3-70b-versatile, gpt-4o-mini" />
						</div>
					</div>
					${
						ai.provider === 'custom'
							? `<div class="admseo-field"><label for="f-ai-endpoint">URL del Endpoint (Chat Completions)</label><input id="f-ai-endpoint" class="admseo-input" type="url" value="${escapeHtml(ai.endpoint || '')}" placeholder="https://api.ejemplo.com/v1/chat/completions" /></div>`
							: ''
					}
				</div>

				<div class="admseo-card">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
						<h3 class="admseo-card-title" style="margin:0;">API Key (Cifrado AES-256-CBC)</h3>
						<span class="admseo-badge ${state.hasAiKey ? 'admseo-badge-active' : 'admseo-badge-phase'}">${state.hasAiKey ? 'Clave cifrada guardada' : 'Sin API Key'}</span>
					</div>
					<div class="admseo-field">
						<label for="f-ai-key">Introduce una nueva API Key (nunca se muestra en texto plano)</label>
						<div class="admseo-input-row">
							<input id="f-ai-key" class="admseo-input" type="password" autocomplete="new-password" placeholder="Pega tu API Key aquí..." />
							<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-ai-key">Cifrar y guardar clave</button>
						</div>
					</div>
				</div>
			`;
		}

		if (state.activeTab === 'files' && isAdvanced) {
			return `
				<div class="admseo-section-head">
					<div>
						<h2>Editor Seguro de robots.txt y .htaccess</h2>
						<p>Valida la sintaxis y crea un respaldo automático antes de guardar cambios.</p>
					</div>
					<div style="display:flex;gap:8px;">
						<button type="button" class="admseo-btn ${state.activeFile === 'robots' ? 'admseo-btn-primary' : ''}" data-load-file="robots">robots.txt</button>
						<button type="button" class="admseo-btn ${state.activeFile === 'htaccess' ? 'admseo-btn-primary' : ''}" data-load-file="htaccess">.htaccess</button>
					</div>
				</div>
				<div class="admseo-card">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
						<strong>Archivo: <code>${escapeHtml(state.fileData.path)}</code></strong>
						<span class="admseo-badge ${state.fileData.writable ? 'admseo-badge-active' : 'admseo-badge-phase'}">${state.fileData.writable ? 'Escribible' : 'Solo lectura'}</span>
					</div>
					<textarea id="f-system-file" class="admseo-code-editor" ${state.fileData.writable ? '' : 'readonly'}>${escapeHtml(state.fileData.content)}</textarea>
					<div style="margin-top:12px;display:flex;justify-content:flex-end;">
						<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-file" ${state.fileData.writable ? '' : 'disabled'}>Validar, respaldar y guardar</button>
					</div>
				</div>
			`;
		}

		// Tab: System & White-Label
		const tables = cfg.tables || {};
		return `
			<div class="admseo-section-head">
				<div>
					<h2>Sistema, White-Label y Base de Datos</h2>
					<p>Personalización para clientes y diagnóstico real del entorno.</p>
				</div>
				<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-save-system">Guardar cambios</button>
			</div>
			<div class="admseo-card">
				<h3 class="admseo-card-title">White-Label (Marca Blanca)</h3>
				<div class="admseo-toggle-row"><div><strong>Activar White-Label</strong></div><label class="admseo-switch"><input type="checkbox" id="f-wl-enabled" ${s.whitelabel.enabled ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label></div>
				<div class="admseo-form-grid" style="margin-top:14px;">
					<div class="admseo-field"><label for="f-wl-name">Nombre personalizado</label><input id="f-wl-name" class="admseo-input" value="${escapeHtml(s.whitelabel.plugin_name)}" /></div>
					<div class="admseo-field">
						<label for="f-wl-logo">Logo personalizado</label>
						<div class="admseo-input-row">
							<input id="f-wl-logo" class="admseo-input" type="url" value="${escapeHtml(s.whitelabel.logo_url)}" />
							<button type="button" class="admseo-btn" id="admseo-pick-wl-logo">Elegir</button>
						</div>
					</div>
				</div>
			</div>
			<div class="admseo-card">
				<div class="admseo-section-head" style="margin-bottom:12px;">
					<div>
						<h3 class="admseo-card-title" style="margin:0;">Actualizaciones vía GitHub (info.json)</h3>
						<small style="color:var(--adm-text-muted);">Origen configurado: <code>${escapeHtml(cfg.updateUrl || '')}</code></small>
					</div>
					<button type="button" class="admseo-btn admseo-btn-primary" id="admseo-check-updates">Buscar actualizaciones</button>
				</div>
				${
					state.updateResult
						? `<div class="admseo-alert ${state.updateResult.has_update ? 'admseo-alert-warn' : 'admseo-alert-info'}" style="margin-bottom:0;"><div>${escapeHtml(state.updateResult.message)}</div></div>`
						: ''
				}
			</div>

			<div class="admseo-card">
				<h3 class="admseo-card-title">Importador en 1 clic (Yoast SEO / Premium y Rank Math)</h3>
				<div class="admseo-status-list" style="margin-bottom:14px;">
					<div class="admseo-status-item"><span>Registros Yoast detectados</span><strong>${escapeHtml(cfg.importable?.yoast_meta_count || 0)}</strong></div>
					<div class="admseo-status-item"><span>Registros Rank Math detectados</span><strong>${escapeHtml(cfg.importable?.rankmath_meta_count || 0)}</strong></div>
				</div>
				<div style="display:flex;gap:10px;flex-wrap:wrap;">
					<button type="button" class="admseo-btn" data-run-migrate="yoast">Importar desde Yoast SEO / Premium</button>
					<button type="button" class="admseo-btn" data-run-migrate="rankmath">Importar desde Rank Math</button>
				</div>
			</div>

			<div class="admseo-card">
				<h3 class="admseo-card-title">Estado del Entorno y Tablas SQL</h3>
				<div class="admseo-status-list">
					<div class="admseo-status-item"><span>Versión ADM SEO</span><strong>v${escapeHtml(cfg.version)}</strong></div>
					<div class="admseo-status-item"><span>PHP / WordPress</span><strong>${escapeHtml(cfg.phpVersion)} / ${escapeHtml(cfg.wpVersion)}</strong></div>
					<div class="admseo-status-item"><span>admseo_redirects</span><strong>${tables.redirects ? 'OK' : 'Pendiente'}</strong></div>
					<div class="admseo-status-item"><span>admseo_404_logs</span><strong>${tables['404_logs'] ? 'OK' : 'Pendiente'}</strong></div>
					<div class="admseo-status-item"><span>admseo_link_index</span><strong>${tables.link_index ? 'OK' : 'Pendiente'}</strong></div>
				</div>
				<div class="admseo-toggle-row" style="margin-top:14px;">
					<div><strong>Eliminar tablas y datos al desinstalar</strong></div>
					<label class="admseo-switch"><input type="checkbox" id="f-delete-uninstall" ${s.system.delete_data_on_uninstall ? 'checked' : ''} /><span class="admseo-switch-slider"></span></label>
				</div>
			</div>
		`;
	}

	function render() {
		if (state.showWizard) {
			renderWizard();
			return;
		}

		const s = state.settings;
		const isAdvanced = s.ui.mode === 'advanced';
		const brandName = s.whitelabel.enabled && s.whitelabel.plugin_name ? s.whitelabel.plugin_name : 'ADM SEO';

		root.innerHTML = `
			<div class="admseo-shell">
				<header class="admseo-topbar">
					<div class="admseo-brand">
						<span class="admseo-brand-badge">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 2L3.5 6.8v10.4L12 22l8.5-4.8V6.8L12 2z" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.2 15.2l2.6-6.4h2.4l2.6 6.4h-2l-.55-1.45h-2.5L10.2 15.2h-2zm3.15-3.1h1.3L12 10.35l-.65 1.75z" fill="#fff"/></svg>
						</span>
						<div>
							<h1 class="admseo-brand-title">${escapeHtml(brandName)}</h1>
							<div class="admseo-brand-sub">v${escapeHtml(cfg.version)} · SEO Técnico y GEO Ultraligero</div>
						</div>
					</div>
					<div class="admseo-topbar-actions">
						<div class="admseo-mode-switch" role="group" aria-label="Modo de interfaz">
							<button type="button" class="${!isAdvanced ? 'is-active' : ''}" data-set-mode="basic">Básico</button>
							<button type="button" class="${isAdvanced ? 'is-active' : ''}" data-set-mode="advanced">Avanzado</button>
						</div>
						<button type="button" class="admseo-btn admseo-btn-icon" id="admseo-toggle-theme">
							${s.ui.theme === 'dark' ? '☀️ Claro' : '🌙 Oscuro'}
						</button>
					</div>
				</header>

				<div class="admseo-body">
					<aside class="admseo-sidebar">
						<nav class="admseo-nav">
							<button type="button" class="admseo-nav-item ${state.activeTab === 'dashboard' ? 'is-active' : ''}" data-nav="dashboard">Panel y Módulos</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'titles' ? 'is-active' : ''}" data-nav="titles">Títulos y &lt;head&gt;</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'social' ? 'is-active' : ''}" data-nav="social">Redes Sociales</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'sitemaps' ? 'is-active' : ''}" data-nav="sitemaps">Sitemaps e IndexNow</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'geo' ? 'is-active' : ''}" data-nav="geo">SEO para IA / GEO</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'schema' ? 'is-active' : ''}" data-nav="schema">Schema JSON-LD</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'redirects' ? 'is-active' : ''}" data-nav="redirects">Redirecciones y 404</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'audit' ? 'is-active' : ''}" data-nav="audit">Auditoría e Image SEO</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'bulk' ? 'is-active' : ''}" data-nav="bulk">Bulk Editor</button>
							<button type="button" class="admseo-nav-item ${state.activeTab === 'ai' ? 'is-active' : ''}" data-nav="ai">IA Integrada (BYOK)</button>
							${isAdvanced ? `<button type="button" class="admseo-nav-item ${state.activeTab === 'files' ? 'is-active' : ''}" data-nav="files">robots.txt / .htaccess</button>` : ''}
							<button type="button" class="admseo-nav-item ${state.activeTab === 'system' ? 'is-active' : ''}" data-nav="system">Sistema y White-Label</button>
						</nav>
						<div class="admseo-sidebar-footer">
							<strong>Soporte directo</strong>
							Autor: Abel Daza<br />
							<a href="${escapeHtml(cfg.supportUrl)}" target="_blank" rel="noopener noreferrer">WhatsApp ${escapeHtml(cfg.supportPhone)}</a>
						</div>
					</aside>
					<main class="admseo-main">${renderMainPanel()}</main>
				</div>
			</div>
		`;

		bindMainEvents();
	}

	function bindMainEvents() {
		document.querySelectorAll('[data-nav]').forEach((btn) =>
			btn.addEventListener('click', () => {
				state.activeTab = btn.getAttribute('data-nav');
				if (state.activeTab === 'redirects') {
					loadRedirects();
					load404Logs();
					return;
				}
				if (state.activeTab === 'files') {
					loadSystemFile(state.activeFile);
					return;
				}
				if (state.activeTab === 'audit') {
					loadAuditData();
					return;
				}
				if (state.activeTab === 'bulk') {
					loadBulkData();
					return;
				}
				render();
			})
		);

		document.querySelectorAll('[data-set-mode]').forEach((btn) =>
			btn.addEventListener('click', () => {
				const mode = btn.getAttribute('data-set-mode');
				if (mode === 'basic' && state.activeTab === 'files') state.activeTab = 'dashboard';
				persistSettings({ ui: { mode } }, `Modo ${mode === 'advanced' ? 'Avanzado' : 'Básico'} activado.`);
			})
		);

		document.getElementById('admseo-toggle-theme')?.addEventListener('click', () => {
			const nextTheme = state.settings.ui.theme === 'dark' ? 'light' : 'dark';
			persistSettings({ ui: { theme: nextTheme } }, `Tema ${nextTheme === 'dark' ? 'oscuro' : 'claro'} aplicado.`);
		});

		document.getElementById('admseo-open-wizard')?.addEventListener('click', () => {
			state.wizardStep = 1;
			state.showWizard = true;
			render();
		});

		document.querySelectorAll('[data-mod-toggle]').forEach((chk) =>
			chk.addEventListener('change', async () => {
				const key = chk.getAttribute('data-mod-toggle');
				const nextModules = { ...state.settings.modules, [key]: chk.checked };
				try {
					const res = await apiRequest('modules', 'POST', { modules: nextModules });
					if (res.settings) state.settings = res.settings;
					showToast('Módulo actualizado.');
					render();
				} catch (err) {
					chk.checked = !chk.checked;
					showToast(err.message, true);
				}
			})
		);

		document.querySelectorAll('[data-sep-pick]').forEach((btn) =>
			btn.addEventListener('click', () => {
				state.settings.site.separator = btn.getAttribute('data-sep-pick');
				render();
			})
		);

		document.getElementById('admseo-save-titles')?.addEventListener('click', () => {
			const cleanHead = document.getElementById('f-clean-head');
			persistSettings({
				site: { brand_name: document.getElementById('f-brand-name')?.value || '', separator: state.settings.site.separator },
				titles: {
					home_title: document.getElementById('f-home-title')?.value || '',
					home_description: document.getElementById('f-home-desc')?.value || '',
					post_title: document.getElementById('f-post-title')?.value || '',
					page_title: document.getElementById('f-page-title')?.value || '',
					post_description: document.getElementById('f-post-desc')?.value ?? state.settings.titles.post_description,
					archive_title: document.getElementById('f-archive-title')?.value ?? state.settings.titles.archive_title,
					noindex_search: Boolean(document.getElementById('f-noindex-search')?.checked),
					noindex_tags: document.getElementById('f-noindex-tags') ? document.getElementById('f-noindex-tags').checked : state.settings.titles.noindex_tags,
					noindex_author: document.getElementById('f-noindex-author') ? document.getElementById('f-noindex-author').checked : state.settings.titles.noindex_author,
				},
				head: {
					disable_on_conflict: Boolean(document.getElementById('f-disable-conflict')?.checked),
					remove_shortlink: cleanHead ? cleanHead.checked : state.settings.head.remove_shortlink,
					remove_wlwmanifest: cleanHead ? cleanHead.checked : state.settings.head.remove_wlwmanifest,
					remove_rsd_link: cleanHead ? cleanHead.checked : state.settings.head.remove_rsd_link,
					remove_generator: cleanHead ? cleanHead.checked : state.settings.head.remove_generator,
				},
			});
		});

		document.getElementById('admseo-pick-social-img')?.addEventListener('click', () =>
			openMediaPicker((url) => {
				const el = document.getElementById('f-social-img');
				if (el) el.value = url;
			})
		);

		document.getElementById('admseo-save-social')?.addEventListener('click', () =>
			persistSettings({
				social: {
					enable_og: Boolean(document.getElementById('f-enable-og')?.checked),
					enable_twitter: Boolean(document.getElementById('f-enable-tw')?.checked),
					enable_slack: Boolean(document.getElementById('f-enable-slack')?.checked),
					default_image: document.getElementById('f-social-img')?.value || '',
					twitter_card_type: document.getElementById('f-tw-card')?.value || 'summary_large_image',
					twitter_site: document.getElementById('f-tw-site')?.value || '',
				},
			})
		);

		// Sitemaps & IndexNow
		document.getElementById('admseo-flush-sitemaps')?.addEventListener('click', async () => {
			try {
				const res = await apiRequest('sitemaps/flush', 'POST');
				showToast(res.message);
			} catch (err) {
				showToast(err.message, true);
			}
		});

		document.getElementById('admseo-save-sitemaps')?.addEventListener('click', () =>
			persistSettings({
				sitemaps: {
					enabled: Boolean(document.getElementById('f-sm-enabled')?.checked),
					include_images: Boolean(document.getElementById('f-sm-images')?.checked),
					enable_video: Boolean(document.getElementById('f-sm-video')?.checked),
					enable_news: Boolean(document.getElementById('f-sm-news')?.checked),
					items_per_page: Number(document.getElementById('f-sm-perpage')?.value || 1000),
					news_name: document.getElementById('f-sm-news-name')?.value || '',
				},
				technical: {
					indexnow_enabled: Boolean(document.getElementById('f-in-enabled')?.checked),
					redirect_attachment: Boolean(document.getElementById('f-redir-att')?.checked),
					breadcrumb_home: document.getElementById('f-bc-home')?.value || 'Inicio',
					breadcrumb_sep: document.getElementById('f-bc-sep')?.value || '›',
				},
			})
		);

		document.getElementById('admseo-regen-in')?.addEventListener('click', async () => {
			try {
				const res = await apiRequest('indexnow/regenerate-key', 'POST');
				if (res.settings) state.settings = res.settings;
				showToast(res.message);
				render();
			} catch (err) {
				showToast(err.message, true);
			}
		});

		document.getElementById('admseo-ping-in')?.addEventListener('click', async () => {
			try {
				const res = await apiRequest('indexnow/ping', 'POST', { url: cfg.siteUrl });
				showToast(res.message, !res.ok);
			} catch (err) {
				showToast(err.message, true);
			}
		});

		// GEO
		document.getElementById('admseo-save-geo')?.addEventListener('click', () => {
			const blocked = {};
			document.querySelectorAll('[data-ai-bot]').forEach((chk) => {
				blocked[chk.getAttribute('data-ai-bot')] = chk.checked;
			});
			persistSettings({
				geo: {
					enable_llms_txt: Boolean(document.getElementById('f-llms-enabled')?.checked),
					schema_aggregate: Boolean(document.getElementById('f-schema-agg')?.checked),
					llms_intro: document.getElementById('f-llms-intro')?.value || '',
					blocked_ai_bots: blocked,
				},
			});
		});

		// Schema & LocalBusiness
		document.getElementById('admseo-add-location')?.addEventListener('click', () => {
			state.settings.schema.local_business.locations.push({ name: '', street: '', city: '', region: '', postal_code: '', country: '', phone: '', hours: '' });
			render();
		});

		document.querySelectorAll('[data-remove-loc]').forEach((btn) =>
			btn.addEventListener('click', () => {
				const idx = Number(btn.getAttribute('data-remove-loc'));
				state.settings.schema.local_business.locations.splice(idx, 1);
				render();
			})
		);

		document.getElementById('admseo-save-schema')?.addEventListener('click', () => {
			const locations = [];
			document.querySelectorAll('[data-loc-index]').forEach((card) => {
				const loc = {};
				card.querySelectorAll('[data-loc-field]').forEach((inp) => {
					loc[inp.getAttribute('data-loc-field')] = inp.value;
				});
				if (loc.name && loc.name.trim() !== '') locations.push(loc);
			});
			persistSettings({
				schema: {
					default_article_type: document.getElementById('f-schema-article')?.value || 'Article',
					enable_search_action: Boolean(document.getElementById('f-schema-search')?.checked),
					local_business: {
						enabled: Boolean(document.getElementById('f-lb-enabled')?.checked),
						type: document.getElementById('f-lb-type')?.value || 'LocalBusiness',
						locations,
					},
				},
			});
		});

		// Redirects & 404
		document.getElementById('admseo-add-redirect')?.addEventListener('click', async () => {
			try {
				const res = await apiRequest('redirects', 'POST', {
					source_url: document.getElementById('r-source')?.value || '',
					target_url: document.getElementById('r-target')?.value || '',
					status_code: Number(document.getElementById('r-code')?.value || 301),
					is_regex: Boolean(document.getElementById('r-regex')?.checked),
				});
				showToast(res.message);
				loadRedirects();
			} catch (err) {
				showToast(err.message, true);
			}
		});

		document.querySelectorAll('[data-del-redir]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				try {
					await apiRequest(`redirects/${btn.getAttribute('data-del-redir')}`, 'DELETE');
					showToast('Redirección eliminada.');
					loadRedirects();
				} catch (err) {
					showToast(err.message, true);
				}
			})
		);

		const exportFile = async (fmt) => {
			try {
				const res = await apiRequest(`redirects/export?format=${fmt}`);
				const blob = new Blob([res.content || ''], { type: fmt === 'json' ? 'application/json' : 'text/csv' });
				const a = document.createElement('a');
				a.href = URL.createObjectURL(blob);
				a.download = `admseo-redirects.${fmt}`;
				a.click();
			} catch (err) {
				showToast(err.message, true);
			}
		};
		document.getElementById('admseo-export-csv')?.addEventListener('click', () => exportFile('csv'));
		document.getElementById('admseo-export-json')?.addEventListener('click', () => exportFile('json'));

		document.querySelectorAll('[data-convert-404]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				const target = window.prompt('URL de destino para la redirección 301:', '/');
				if (!target) return;
				try {
					const res = await apiRequest('logs-404/convert', 'POST', {
						log_id: Number(btn.getAttribute('data-convert-404')),
						source_url: btn.getAttribute('data-url'),
						target_url: target,
					});
					showToast(res.message);
					loadRedirects();
					load404Logs();
				} catch (err) {
					showToast(err.message, true);
				}
			})
		);

		document.querySelectorAll('[data-del-404]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				try {
					await apiRequest(`logs-404/${btn.getAttribute('data-del-404')}`, 'DELETE');
					load404Logs();
				} catch (err) {
					showToast(err.message, true);
				}
			})
		);

		document.getElementById('admseo-clear-404')?.addEventListener('click', async () => {
			if (!window.confirm('¿Vaciar todo el historial de errores 404?')) return;
			try {
				await apiRequest('logs-404', 'DELETE');
				showToast('Historial 404 vaciado.');
				load404Logs();
			} catch (err) {
				showToast(err.message, true);
			}
		});

		// File Editor
		document.querySelectorAll('[data-load-file]').forEach((btn) =>
			btn.addEventListener('click', () => loadSystemFile(btn.getAttribute('data-load-file')))
		);

		// Audit & Image SEO
		document.getElementById('admseo-reindex-links')?.addEventListener('click', async () => {
			try {
				const res = await apiRequest('audit/reindex-links', 'POST');
				showToast(res.message);
				loadAuditData();
			} catch (err) {
				showToast(err.message, true);
			}
		});

		document.getElementById('admseo-scan-broken')?.addEventListener('click', async (e) => {
			const btn = e.currentTarget;
			btn.disabled = true;
			try {
				const res = await apiRequest('audit/broken-links', 'POST');
				state.audit.broken = res.items || [];
				showToast(res.message);
				render();
			} catch (err) {
				showToast(err.message, true);
			} finally {
				btn.disabled = false;
			}
		});

		// Migración 1 clic + Buscar actualizaciones GitHub
		document.querySelectorAll('[data-run-migrate]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				const src = btn.getAttribute('data-run-migrate');
				btn.disabled = true;
				try {
					const res = await apiRequest(`migrate/${src}`, 'POST', { overwrite: false });
					showToast(res.message);
				} catch (err) {
					showToast(err.message, true);
				} finally {
					btn.disabled = false;
				}
			})
		);

		document.getElementById('admseo-check-updates')?.addEventListener('click', async (e) => {
			const btn = e.currentTarget;
			btn.disabled = true;
			try {
				const res = await apiRequest('system/check-updates', 'POST');
				state.updateResult = res;
				showToast(res.message, !res.ok);
				render();
			} catch (err) {
				showToast(err.message, true);
			} finally {
				btn.disabled = false;
			}
		});

		document.getElementById('admseo-save-audit')?.addEventListener('click', () =>
			persistSettings({
				image_seo: {
					auto_alt: Boolean(document.getElementById('f-img-alt')?.checked),
					auto_title: Boolean(document.getElementById('f-img-title')?.checked),
					alt_template: document.getElementById('f-img-alt-tpl')?.value || '%%posttitle%% - %%filename%%',
				},
				audit: {
					stale_days: Number(document.getElementById('f-audit-days')?.value || 180),
				},
			})
		);

		// Bulk Editor
		document.getElementById('admseo-bulk-filter')?.addEventListener('click', () => {
			const pt = document.getElementById('f-bulk-type')?.value || 'post';
			const s = document.getElementById('f-bulk-search')?.value || '';
			loadBulkData(pt, s);
		});

		document.querySelectorAll('[data-b-save]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				const id = Number(btn.getAttribute('data-b-save'));
				const row = document.querySelector(`[data-bulk-row="${id}"]`);
				if (!row) return;
				try {
					const res = await apiRequest('bulk', 'POST', {
						id,
						seo_title: row.querySelector('[data-b-title]')?.value || '',
						seo_desc: row.querySelector('[data-b-desc]')?.value || '',
						noindex: Boolean(row.querySelector('[data-b-noindex]')?.checked),
						cornerstone: Boolean(row.querySelector('[data-b-pillar]')?.checked),
					});
					showToast(res.message);
					loadBulkData();
				} catch (err) {
					showToast(err.message, true);
				}
			})
		);

		document.querySelectorAll('[data-b-ai]').forEach((btn) =>
			btn.addEventListener('click', async () => {
				const task = btn.getAttribute('data-b-ai');
				const postTitle = btn.getAttribute('data-b-posttitle') || '';
				const row = btn.closest('tr');
				btn.disabled = true;
				try {
					const res = await apiRequest('ai/generate', 'POST', { task, context: { title: postTitle } });
					if (res.ok && res.text && row) {
						const target = row.querySelector(task === 'title' ? '[data-b-title]' : '[data-b-desc]');
						if (target) target.value = res.text;
						showToast('Sugerencia generada por IA.');
					}
				} catch (err) {
					showToast(err.message, true);
				} finally {
					btn.disabled = false;
				}
			})
		);

		// AI BYOK
		document.getElementById('f-ai-provider')?.addEventListener('change', (e) => {
			state.settings.ai.provider = e.target.value;
			render();
		});

		document.getElementById('admseo-save-ai')?.addEventListener('click', () =>
			persistSettings({
				ai: {
					provider: document.getElementById('f-ai-provider')?.value || 'gemini',
					model: document.getElementById('f-ai-model')?.value || '',
					endpoint: document.getElementById('f-ai-endpoint')?.value || state.settings.ai.endpoint || '',
				},
			})
		);

		document.getElementById('admseo-save-ai-key')?.addEventListener('click', async () => {
			const keyVal = document.getElementById('f-ai-key')?.value || '';
			try {
				const res = await apiRequest('ai/save-key', 'POST', { api_key: keyVal });
				state.hasAiKey = Boolean(res.hasKey);
				showToast(res.message);
				render();
			} catch (err) {
				showToast(err.message, true);
			}
		});

		document.getElementById('admseo-save-file')?.addEventListener('click', async () => {
			try {
				const content = document.getElementById('f-system-file')?.value || '';
				const res = await apiRequest(`files/${state.activeFile}`, 'POST', { content });
				showToast(res.message);
			} catch (err) {
				showToast(err.message, true);
			}
		});

		// System & White-Label
		document.getElementById('admseo-pick-wl-logo')?.addEventListener('click', () =>
			openMediaPicker((url) => {
				const el = document.getElementById('f-wl-logo');
				if (el) el.value = url;
			})
		);

		document.getElementById('admseo-save-system')?.addEventListener('click', () =>
			persistSettings({
				whitelabel: {
					enabled: Boolean(document.getElementById('f-wl-enabled')?.checked),
					plugin_name: document.getElementById('f-wl-name')?.value || '',
					logo_url: document.getElementById('f-wl-logo')?.value || '',
				},
				system: {
					delete_data_on_uninstall: Boolean(document.getElementById('f-delete-uninstall')?.checked),
				},
			})
		);
	}

	render();
})();
