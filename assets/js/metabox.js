/**
 * ADM SEO — Metabox con vista previa en vivo, Analizador Multi-Keyword 0-100,
 * Legibilidad en español, Sugerencias de enlaces internos e IA (BYOK).
 */
(function () {
	'use strict';

	const cfg = window.admSeoMetaboxData;
	const container = document.querySelector('.admseo-mb');
	if (!cfg || !container) {
		return;
	}

	const titleInput = document.getElementById('admseo_title');
	const descInput = document.getElementById('admseo_description');
	const ogTitleInput = document.getElementById('admseo_og_title');
	const ogDescInput = document.getElementById('admseo_og_description');
	const ogImageInput = document.getElementById('admseo_og_image');
	const noindexInput = container.querySelector('input[name="admseo_noindex"]');
	const kwHidden = document.getElementById('admseo_keywords_json');
	const kwListEl = document.getElementById('admseo-kw-list');

	const serpPreview = document.getElementById('admseo-serp-preview');
	const socialPreview = document.getElementById('admseo-social-preview');
	const socialImgBox = document.getElementById('admseo-social-img-box');

	const ES_TRANSITIONS = [
		'además', 'sin embargo', 'por lo tanto', 'en conclusión', 'por ejemplo',
		'asimismo', 'no obstante', 'por otro lado', 'es decir', 'en resumen',
		'finalmente', 'primero', 'segundo', 'en cambio', 'de hecho', 'aunque', 'también'
	];

	let keywords = [];
	try {
		const parsed = JSON.parse(kwHidden?.value || '[]');
		if (Array.isArray(parsed)) keywords = parsed;
	} catch (e) {
		keywords = [];
	}

	function getLivePostTitle() {
		if (window.wp && window.wp.data && window.wp.data.select('core/editor')) {
			const edited = window.wp.data.select('core/editor').getEditedPostAttribute('title');
			if (typeof edited === 'string' && edited.trim() !== '') return edited.trim();
		}
		const classicTitle = document.getElementById('title');
		if (classicTitle && classicTitle.value.trim() !== '') return classicTitle.value.trim();
		return cfg.postTitle || 'Título de ejemplo';
	}

	function getLivePostContentHtml() {
		if (window.wp && window.wp.data && window.wp.data.select('core/editor')) {
			const content = window.wp.data.select('core/editor').getEditedPostContent();
			if (typeof content === 'string') return content;
		}
		if (window.tinymce && window.tinymce.get('content')) {
			return window.tinymce.get('content').getContent();
		}
		const textarea = document.getElementById('content');
		return textarea ? textarea.value : '';
	}

	function stripHtmlAndShortcodes(html) {
		const cleaned = String(html || '').replace(/\[\/?vc_[^\]]*\]/gi, ' ').replace(/\[[^\]]+\]/g, ' ');
		const tmp = document.createElement('div');
		tmp.innerHTML = cleaned;
		return (tmp.textContent || tmp.innerText || '').replace(/\s+/g, ' ').trim();
	}

	function replaceVars(template) {
		const map = {
			'%%title%%': getLivePostTitle(),
			'%%sitename%%': cfg.siteName || '',
			'%%sitedesc%%': cfg.siteDesc || '',
			'%%sep%%': cfg.separator || '-',
			'%%excerpt%%': cfg.postExcerpt || '',
			'%%category%%': cfg.category || '',
			'%%currentyear%%': cfg.currentYear || String(new Date().getFullYear()),
			'%%author%%': cfg.author || '',
			'%%page%%': '',
		};
		let out = String(template || '');
		Object.keys(map).forEach((k) => {
			out = out.split(k).join(map[k]);
		});
		return out.replace(/\s{2,}/g, ' ').trim();
	}

	function syncKeywordsHidden() {
		if (kwHidden) {
			kwHidden.value = JSON.stringify(keywords);
		}
	}

	function renderKeywordRows() {
		if (!kwListEl) return;
		kwListEl.textContent = '';

		if (keywords.length === 0) {
			const empty = document.createElement('p');
			empty.className = 'description';
			empty.textContent = 'Añade una o más palabras clave objetivo (ilimitadas) y sus sinónimos separados por comas.';
			kwListEl.appendChild(empty);
			return;
		}

		keywords.forEach((item, idx) => {
			const row = document.createElement('div');
			row.className = 'admseo-kw-row';

			const kwInput = document.createElement('input');
			kwInput.type = 'text';
			kwInput.className = 'admseo-input';
			kwInput.placeholder = 'Palabra clave objetivo';
			kwInput.value = item.keyword || '';
			kwInput.addEventListener('input', () => {
				keywords[idx].keyword = kwInput.value;
				syncKeywordsHidden();
				updateAll();
			});

			const synInput = document.createElement('input');
			synInput.type = 'text';
			synInput.className = 'admseo-input';
			synInput.placeholder = 'Sinónimos (separados por coma)';
			synInput.value = item.synonyms || '';
			synInput.addEventListener('input', () => {
				keywords[idx].synonyms = synInput.value;
				syncKeywordsHidden();
				updateAll();
			});

			const actions = document.createElement('div');
			actions.style.display = 'flex';
			actions.style.gap = '4px';

			if (cfg.aiReady) {
				const aiBtn = document.createElement('button');
				aiBtn.type = 'button';
				aiBtn.className = 'button button-small';
				aiBtn.textContent = '✨';
				aiBtn.title = 'Sugerir sinónimos con IA';
				aiBtn.addEventListener('click', async () => {
					aiBtn.disabled = true;
					const generated = await runAiTask('synonyms', kwInput.value);
					aiBtn.disabled = false;
					if (generated) {
						synInput.value = generated;
						keywords[idx].synonyms = generated;
						syncKeywordsHidden();
						updateAll();
					}
				});
				actions.appendChild(aiBtn);
			}

			const delBtn = document.createElement('button');
			delBtn.type = 'button';
			delBtn.className = 'button button-small';
			delBtn.textContent = '×';
			delBtn.addEventListener('click', () => {
				keywords.splice(idx, 1);
				syncKeywordsHidden();
				renderKeywordRows();
				updateAll();
			});
			actions.appendChild(delBtn);

			row.appendChild(kwInput);
			row.appendChild(synInput);
			row.appendChild(actions);
			kwListEl.appendChild(row);
		});
	}

	function updateBar(barEl, counterEl, length, minGood, maxGood) {
		if (!barEl || !counterEl) return;
		counterEl.textContent = `${length} / ${maxGood}`;
		barEl.style.width = `${Math.min(100, Math.round((length / maxGood) * 100))}%`;
		barEl.style.background =
			length === 0 ? '#94a3b8' : length >= minGood && length <= maxGood ? '#16a34a' : length > maxGood ? '#dc2626' : '#d97706';
	}

	function runLiveAnalysis(resolvedTitle, resolvedDesc) {
		const html = getLivePostContentHtml();
		const text = stripHtmlAndShortcodes(html);
		const wordsArr = text ? text.split(/\s+/).filter(Boolean) : [];
		const wordCount = wordsArr.length;
		const lowerText = text.toLowerCase();
		const checks = [];
		let score = 0;

		if (noindexInput && noindexInput.checked) {
			checks.push({ status: 'bad', label: 'Entrada marcada como noindex (oculta en buscadores).' });
		} else {
			// Título (15)
			if (resolvedTitle.length >= 30 && resolvedTitle.length <= 60) {
				score += 15;
				checks.push({ status: 'good', label: `Título SEO óptimo (${resolvedTitle.length} caracteres).` });
			} else {
				score += resolvedTitle.length > 0 ? 8 : 0;
				checks.push({ status: 'warn', label: `Título SEO de ${resolvedTitle.length} caracteres (ideal 30–60).` });
			}

			// Descripción (15)
			const customDescLen = descInput ? descInput.value.trim().length : 0;
			if (customDescLen >= 120 && customDescLen <= 160) {
				score += 15;
				checks.push({ status: 'good', label: `Metadescripción óptima (${customDescLen} caracteres).` });
			} else if (customDescLen > 0) {
				score += 8;
				checks.push({ status: 'warn', label: `Metadescripción de ${customDescLen} caracteres (ideal 120–160).` });
			} else {
				checks.push({ status: 'bad', label: 'Añade una metadescripción personalizada.' });
			}

			// Palabras (15)
			if (wordCount >= 600) {
				score += 15;
				checks.push({ status: 'good', label: `Extensión sólida: ${wordCount} palabras.` });
			} else if (wordCount >= 300) {
				score += 10;
				checks.push({ status: 'warn', label: `${wordCount} palabras (recomendado > 600).` });
			} else {
				checks.push({ status: 'bad', label: `Contenido corto (${wordCount} palabras; mínimo 300).` });
			}

			// Encabezados H2-H6 (10)
			if (/<h[2-6]\b/i.test(html)) {
				score += 10;
				checks.push({ status: 'good', label: 'Subtítulos H2–H6 detectados.' });
			} else {
				checks.push({ status: 'warn', label: 'Añade encabezados H2/H3 para estructurar el contenido.' });
			}

			// Imágenes y alt (10)
			const imgs = html.match(/<img\b[^>]*>/gi) || [];
			const missingAlt = imgs.filter((tag) => !/\balt=["'][^"']+["']/i.test(tag)).length;
			if (imgs.length > 0 && missingAlt === 0) {
				score += 10;
				checks.push({ status: 'good', label: 'Todas las imágenes incluyen atributo alt.' });
			} else if (missingAlt > 0) {
				score += 5;
				checks.push({ status: 'warn', label: `${missingAlt} imagen(es) sin texto alt.` });
			} else if (cfg.featuredImg) {
				score += 8;
				checks.push({ status: 'good', label: 'Imagen destacada presente.' });
			} else {
				checks.push({ status: 'warn', label: 'Añade imágenes con texto alt.' });
			}

			// Enlaces (10)
			const links = html.match(/<a\b[^>]+href=["']([^"']+)["']/gi) || [];
			if (links.length >= 2) {
				score += 10;
				checks.push({ status: 'good', label: `${links.length} enlaces detectados en el contenido.` });
			} else if (links.length === 1) {
				score += 6;
				checks.push({ status: 'warn', label: 'Solo 1 enlace detectado. Añade más enlaces internos.' });
			} else {
				checks.push({ status: 'bad', label: 'Sin enlaces en el contenido. Usa la pestaña Enlaces Internos.' });
			}

			// Multi-Keyword + sinónimos (25)
			const terms = [];
			keywords.forEach((k) => {
				if (k.keyword && k.keyword.trim()) terms.push(k.keyword.trim().toLowerCase());
				if (k.synonyms) {
					k.synonyms.split(',').forEach((s) => {
						if (s.trim()) terms.push(s.trim().toLowerCase());
					});
				}
			});
			const uniqTerms = [...new Set(terms)];

			if (uniqTerms.length > 0) {
				let kwPts = 0;
				const has = (str) => uniqTerms.some((t) => str.includes(t));
				if (has(resolvedTitle.toLowerCase())) kwPts += 7;
				if (has(resolvedDesc.toLowerCase())) kwPts += 5;
				if (has(lowerText.slice(0, 350))) kwPts += 5;
				if (has((cfg.slug || '').replace(/-/g, ' ').toLowerCase())) kwPts += 3;

				let hits = 0;
				uniqTerms.forEach((t) => {
					let idx = lowerText.indexOf(t);
					while (idx !== -1) {
						hits++;
						idx = lowerText.indexOf(t, idx + t.length);
					}
				});
				const density = wordCount > 0 ? (hits / wordCount) * 100 : 0;
				if (density >= 0.4 && density <= 2.8) kwPts += 5;
				else if (hits > 0) kwPts += 2;

				score += kwPts;
				checks.push({
					status: kwPts >= 18 ? 'good' : kwPts >= 10 ? 'warn' : 'bad',
					label: `Multi-keyword (${keywords.length} objetivo): ${kwPts}/25 pts · densidad ${density.toFixed(1)}%.`,
				});
			} else {
				checks.push({ status: 'warn', label: 'Añade al menos una palabra clave objetivo.' });
			}
		}

		// Legibilidad en español
		let readScore = 50;
		if (wordCount >= 20) {
			const sentences = text.split(/[.!?¡¿]+/).filter((s) => s.trim().length > 0);
			const avgLen = wordCount / Math.max(1, sentences.length);
			readScore = 100;
			if (avgLen > 24) readScore -= Math.min(45, Math.round((avgLen - 24) * 3));
			else if (avgLen > 20) readScore -= 10;

			const transCount = ES_TRANSITIONS.filter((tw) => lowerText.includes(tw)).length;
			if (transCount >= 3) readScore = Math.min(100, readScore + 8);
			else if (transCount === 0) readScore -= 12;
			readScore = Math.max(0, Math.min(100, readScore));
		}

		score = Math.min(100, score);

		const pill = document.getElementById('admseo-mb-score-pill');
		const val = document.getElementById('admseo-mb-score-val');
		if (pill && val) {
			val.textContent = String(score);
			pill.classList.remove('admseo-score-good', 'admseo-score-warn', 'admseo-score-bad');
			pill.classList.add(score >= 80 ? 'admseo-score-good' : score >= 50 ? 'admseo-score-warn' : 'admseo-score-bad');
		}

		const liveSeo = document.getElementById('admseo-live-seo-score');
		const liveRead = document.getElementById('admseo-live-read-score');
		const liveWords = document.getElementById('admseo-live-word-count');
		if (liveSeo) liveSeo.textContent = `${score} / 100`;
		if (liveRead) liveRead.textContent = `${readScore} / 100`;
		if (liveWords) liveWords.textContent = String(wordCount);

		const list = document.getElementById('admseo-live-checklist');
		if (list) {
			list.textContent = '';
			checks.forEach((c) => {
				const li = document.createElement('li');
				const dot = document.createElement('span');
				dot.className = `admseo-dot is-${c.status}`;
				li.appendChild(dot);
				li.appendChild(document.createTextNode(c.label));
				list.appendChild(li);
			});
		}
	}

	function updateAll() {
		const rawTitle = titleInput && titleInput.value.trim() !== '' ? titleInput.value : cfg.defaultTitle;
		const rawDesc = descInput && descInput.value.trim() !== '' ? descInput.value : cfg.defaultDesc;
		const resolvedTitle = replaceVars(rawTitle);
		const resolvedDesc = replaceVars(rawDesc) || 'Añade una metadescripción atractiva para mejorar el CTR en Google.';

		const brandEl = serpPreview.querySelector('[data-preview="site-name"]');
		const urlEl = serpPreview.querySelector('[data-preview="url"]');
		const titleEl = serpPreview.querySelector('[data-preview="title"]');
		const descEl = serpPreview.querySelector('[data-preview="desc"]');
		if (brandEl) brandEl.textContent = cfg.siteName;
		if (urlEl) urlEl.textContent = cfg.permalink;
		if (titleEl) titleEl.textContent = resolvedTitle;
		if (descEl) descEl.textContent = resolvedDesc;

		updateBar(document.getElementById('admseo-title-bar'), document.getElementById('admseo-title-counter'), resolvedTitle.length, 30, 60);
		updateBar(document.getElementById('admseo-desc-bar'), document.getElementById('admseo-desc-counter'), resolvedDesc.length, 120, 160);

		const ogTitle = ogTitleInput && ogTitleInput.value.trim() !== '' ? replaceVars(ogTitleInput.value) : resolvedTitle;
		const ogDesc = ogDescInput && ogDescInput.value.trim() !== '' ? replaceVars(ogDescInput.value) : resolvedDesc;
		const ogImg = (ogImageInput && ogImageInput.value.trim() !== '' ? ogImageInput.value.trim() : '') || cfg.featuredImg || cfg.defaultImage;

		let domain = cfg.siteUrl;
		try {
			domain = new URL(cfg.permalink).hostname;
		} catch (e) {}

		const sDomain = socialPreview.querySelector('[data-social="domain"]');
		const sTitle = socialPreview.querySelector('[data-social="title"]');
		const sDesc = socialPreview.querySelector('[data-social="desc"]');
		const sSlack = socialPreview.querySelector('[data-social="slack-meta"]');
		if (sDomain) sDomain.textContent = domain;
		if (sTitle) sTitle.textContent = ogTitle;
		if (sDesc) sDesc.textContent = ogDesc;
		if (sSlack) {
			sSlack.textContent = '';
			const aSpan = document.createElement('span');
			const aStrong = document.createElement('strong');
			aStrong.textContent = 'Escrito por: ';
			aSpan.appendChild(aStrong);
			aSpan.appendChild(document.createTextNode(cfg.author || 'Autor'));
			const rSpan = document.createElement('span');
			const rStrong = document.createElement('strong');
			rStrong.textContent = 'Lectura: ';
			rSpan.appendChild(rStrong);
			rSpan.appendChild(document.createTextNode('~2 min'));
			sSlack.appendChild(aSpan);
			sSlack.appendChild(rSpan);
		}
		if (socialImgBox) {
			socialImgBox.textContent = '';
			if (ogImg && /^https?:\/\//i.test(ogImg)) {
				const img = document.createElement('img');
				img.src = ogImg;
				img.alt = '';
				socialImgBox.appendChild(img);
			} else {
				const empty = document.createElement('span');
				empty.className = 'admseo-social-img-empty';
				empty.textContent = 'Sin imagen social configurada';
				socialImgBox.appendChild(empty);
			}
		}

		runLiveAnalysis(resolvedTitle, resolvedDesc);
	}

	async function runAiTask(task, kwOverride = '') {
		try {
			const res = await fetch(`${cfg.restUrl}ai/generate`, {
				method: 'POST',
				headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
				credentials: 'same-origin',
				body: JSON.stringify({
					task,
					context: {
						title: getLivePostTitle(),
						keyword: kwOverride || (keywords[0]?.keyword || ''),
						excerpt: stripHtmlAndShortcodes(getLivePostContentHtml()).slice(0, 500),
					},
				}),
			});
			const data = await res.json();
			if (!res.ok || !data.ok) {
				window.alert(data.message || 'No se pudo generar con IA.');
				return '';
			}
			return data.text || '';
		} catch (err) {
			window.alert('Error de conexión con la API de IA.');
			return '';
		}
	}

	async function loadLinkSuggestions() {
		const box = document.getElementById('admseo-link-suggestions');
		if (!box || !cfg.postId) return;
		box.textContent = 'Buscando sugerencias de enlaces internos...';
		try {
			const res = await fetch(`${cfg.restUrl}audit/link-suggestions/${cfg.postId}`, {
				headers: { 'X-WP-Nonce': cfg.nonce },
				credentials: 'same-origin',
			});
			const data = await res.json();
			box.textContent = '';
			const items = data.items || [];
			if (items.length === 0) {
				box.textContent = 'No hay nuevas sugerencias pendientes para esta entrada.';
				return;
			}
			items.forEach((item) => {
				const card = document.createElement('div');
				card.className = 'admseo-link-card';
				const left = document.createElement('div');
				const strong = document.createElement('strong');
				strong.textContent = item.title;
				const sub = document.createElement('div');
				sub.style.fontSize = '12px';
				sub.style.color = '#64748b';
				sub.textContent = `${item.url} · ${item.inbound_count} enlaces entrantes`;
				left.appendChild(strong);
				left.appendChild(sub);

				const copyBtn = document.createElement('button');
				copyBtn.type = 'button';
				copyBtn.className = 'button button-small';
				copyBtn.textContent = 'Copiar URL';
				copyBtn.addEventListener('click', () => {
					navigator.clipboard?.writeText(item.url);
					copyBtn.textContent = '¡Copiado!';
					setTimeout(() => (copyBtn.textContent = 'Copiar URL'), 1500);
				});

				card.appendChild(left);
				card.appendChild(copyBtn);
				box.appendChild(card);
			});
		} catch (e) {
			box.textContent = 'No se pudieron cargar las sugerencias.';
		}
	}

	// Tabs
	container.querySelectorAll('.admseo-mb-tab').forEach((tab) => {
		tab.addEventListener('click', () => {
			const target = tab.getAttribute('data-tab');
			container.querySelectorAll('.admseo-mb-tab').forEach((t) => {
				const active = t === tab;
				t.classList.toggle('is-active', active);
				t.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			container.querySelectorAll('.admseo-mb-panel').forEach((panel) => {
				panel.classList.toggle('is-active', panel.getAttribute('data-panel') === target);
			});
			if (target === 'links') loadLinkSuggestions();
		});
	});

	container.querySelectorAll('[data-serp-mode]').forEach((btn) =>
		btn.addEventListener('click', () => {
			const mode = btn.getAttribute('data-serp-mode');
			container.querySelectorAll('[data-serp-mode]').forEach((b) => b.classList.toggle('is-active', b === btn));
			serpPreview.classList.toggle('is-mobile', mode === 'mobile');
			serpPreview.classList.toggle('is-desktop', mode !== 'mobile');
		})
	);

	container.querySelectorAll('[data-social-mode]').forEach((btn) =>
		btn.addEventListener('click', () => {
			const mode = btn.getAttribute('data-social-mode');
			container.querySelectorAll('[data-social-mode]').forEach((b) => b.classList.toggle('is-active', b === btn));
			socialPreview.classList.remove('is-og', 'is-twitter', 'is-slack');
			socialPreview.classList.add(`is-${mode}`);
		})
	);

	container.querySelectorAll('.admseo-var-chips button').forEach((chip) =>
		chip.addEventListener('click', () => {
			const input = document.getElementById(chip.parentElement.getAttribute('data-target'));
			if (!input) return;
			const token = chip.getAttribute('data-var');
			const sep = input.value.length > 0 && !input.value.endsWith(' ') ? ' ' : '';
			input.value = `${input.value}${sep}${token}`;
			input.focus();
			updateAll();
		})
	);

	document.getElementById('admseo-add-kw-btn')?.addEventListener('click', () => {
		keywords.push({ keyword: '', synonyms: '' });
		syncKeywordsHidden();
		renderKeywordRows();
	});

	document.getElementById('admseo-refresh-links')?.addEventListener('click', loadLinkSuggestions);

	container.querySelectorAll('.admseo-ai-btn').forEach((btn) =>
		btn.addEventListener('click', async () => {
			const task = btn.getAttribute('data-ai-task');
			btn.disabled = true;
			const generated = await runAiTask(task);
			btn.disabled = false;
			if (!generated) return;
			if (task === 'title' && titleInput) titleInput.value = generated;
			if (task === 'description' && descInput) descInput.value = generated;
			updateAll();
		})
	);

	document.getElementById('admseo-pick-og-image')?.addEventListener('click', () => {
		if (!window.wp || !window.wp.media) return;
		const frame = window.wp.media({ title: 'Seleccionar imagen social', button: { text: 'Usar' }, multiple: false, library: { type: 'image' } });
		frame.on('select', () => {
			const att = frame.state().get('selection').first().toJSON();
			if (att && att.url && ogImageInput) {
				ogImageInput.value = att.url;
				updateAll();
			}
		});
		frame.open();
	});

	[titleInput, descInput, ogTitleInput, ogDescInput, ogImageInput, noindexInput].forEach((el) => {
		if (el) {
			el.addEventListener('input', updateAll);
			el.addEventListener('change', updateAll);
		}
	});

	const classicTitle = document.getElementById('title');
	if (classicTitle) classicTitle.addEventListener('input', updateAll);

	let debounceTimer = null;
	if (window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function') {
		window.wp.data.subscribe(() => {
			clearTimeout(debounceTimer);
			debounceTimer = setTimeout(updateAll, 350);
		});
	}

	renderKeywordRows();
	updateAll();
})();
