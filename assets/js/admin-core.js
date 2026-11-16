jQuery(document).ready(function ($) {
	const t = (window.NeuroCrossData && NeuroCrossData.i18n) ? NeuroCrossData.i18n : {};
	const isPro = !!(window.NeuroCrossData && Number(NeuroCrossData.is_pro) === 1);
	const catCap = (window.NeuroCrossData && Number(NeuroCrossData.cat_cap)) ? Number(NeuroCrossData.cat_cap) : (isPro ? 10 : 2);
	const attrCap = (window.NeuroCrossData && Number(NeuroCrossData.attr_cap)) ? Number(NeuroCrossData.attr_cap) : (isPro ? 100 : 5);
	const modelsMeta = (window.NeuroCrossData && NeuroCrossData.models) ? NeuroCrossData.models : {};

	const fallbackVramMap = {
		'SmolLM2-360M-Instruct-q4f16_1-MLC': 350,
		'Llama-3.2-1B-Instruct-q4f16_1-MLC': 800,
		'Qwen2.5-1.5B-Instruct-q4f16_1-MLC': 1150,
		'SmolLM2-1.7B-Instruct-q4f16_1-MLC': 1250,
		'gemma-2-2b-it-q4f16_1-MLC': 1650,
		'Qwen2.5-3B-Instruct-q4f16_1-MLC': 2150,
		'Llama-3.2-3B-Instruct-q4f16_1-MLC': 2350,
		'Phi-3.5-mini-instruct-q4f16_1-MLC': 3650,
		'Mistral-7B-Instruct-v0.3-q4f16_1-MLC': 5200,
		'Qwen2.5-7B-Instruct-q4f16_1-MLC': 5500,
		'DeepSeek-R1-Distill-Qwen-7B-q4f16_1-MLC': 5800,
		'Llama-3.1-8B-Instruct-q4f16_1-MLC': 6400,
		'gemma-2-9b-it-q4f16_1-MLC': 7500,
		'Qwen2.5-14B-Instruct-q4f16_1-MLC': 10500
	};

	let detectedMaxVramMB = 2048;

	function fmt(str, ...args) {
		if (!str) return '';
		let out = str;
		args.forEach((val, idx) => {
			const pos = idx + 1;
			out = out.replace(new RegExp('%' + pos + '\\$[sd]', 'g'), val);
			out = out.replace(/%[sd]/, val);
		});
		return out.replace(/%%/g, '%');
	}

	function showAjaxNotice(message, isError = false) {
		const $notice = $('#nc-ajax-notice');
		if (!$notice.length) return;
		$notice.removeClass('nc-notice-success nc-notice-error');
		$notice.addClass(isError ? 'nc-notice-error' : 'nc-notice-success');
		$notice.html(message).fadeIn(200);
		setTimeout(() => {
			$notice.fadeOut(300);
		}, 3800);
	}

	$('#nc-theme-switcher').on('click', function () {
		const $stage = $('#nc-stage-root');
		const currentTheme = $stage.attr('data-theme') === 'light' ? 'light' : 'dark';
		const nextTheme = currentTheme === 'dark' ? 'light' : 'dark';

		$stage.attr('data-theme', nextTheme);
		$('#nc-global-ui-theme').val(nextTheme);

		$(this).attr('data-theme', nextTheme).html(
			nextTheme === 'dark' ? (t.theme_light || '☀️ Светлая тема') : (t.theme_dark || '🌙 Темная тема')
		);

		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_toggle_theme',
			nonce: NeuroCrossData.nonce,
			theme: nextTheme
		});
	});

	$('.nc-tab').on('click', function (e) {
		e.preventDefault();
		const target = $(this).data('tab');
		$('.nc-tab').removeClass('active');
		$('.nc-panel').removeClass('active');
		$(this).addClass('active');
		$('#' + target).addClass('active');
	});

	$(document).on('click', '.nc-go-pro-tab', function (e) {
		e.preventDefault();
		const $proTabBtn = $('.nc-tab[data-tab="tab-pro"]');
		if ($proTabBtn.length) {
			$proTabBtn.trigger('click');
			$('html, body').animate({
				scrollTop: $('#nc-stage-root').offset().top - 20
			}, 300);
		}
	});

	$('#nc-jump-to-ai').on('click', function () {
		$('.nc-tab[data-tab="tab-ai"]').trigger('click');
	});

	$('#nc-dismiss-new-prod').on('click', function () {
		$('#nc-new-prod-banner').slideUp(200);
		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_dismiss_new_products',
			nonce: NeuroCrossData.nonce
		});
	});

	const ua = navigator.userAgent.toLowerCase();
	const mobileTokens = ['android', 'webos', 'iphone', 'ipad', 'ipod', 'blackberry', 'iemobile', 'opera mini'];
	const isMobile = mobileTokens.some(token => ua.includes(token)) ? true : window.innerWidth < 820;
	const hasWebGPU = Boolean(navigator.gpu);

	let llmEngine = null;
	let loadedModelId = '';
	let workMode = 'server';
	let allCategories = [];
	let currentMatrix = [];
	let storeAttributes = [];
	let currentAttrRules = {};
	let bgPollTimer = null;

	function getWebGLRendererName() {
		try {
			const canvas = document.createElement('canvas');
			const gl = canvas.getContext('webgl') || canvas.getContext('experimental-webgl');
			if (!gl) return '';
			const dbg = gl.getExtension('WEBGL_debug_renderer_info');
			return dbg ? gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) : '';
		} catch (e) {
			return '';
		}
	}

	function getModelRequiredVram(modelId, $opt) {
		if (modelsMeta[modelId] && modelsMeta[modelId].vram_mb) {
			return Number(modelsMeta[modelId].vram_mb);
		}
		if (fallbackVramMap[modelId]) {
			return fallbackVramMap[modelId];
		}
		const attrVal = Number($opt.attr('data-vram') || 0);
		return attrVal > 0 ? attrVal : 1200;
	}

	function applyVramModelFilter(showAll) {
		const $sel = $('#nc-ai-model');
		if (!$sel.length) return;

		let hiddenCount = 0;
		const currentVal = $sel.val();

		$sel.find('option').each(function () {
			const $opt = $(this);
			const modelId = $opt.val();
			const reqVram = getModelRequiredVram(modelId, $opt);

			if (!showAll && reqVram > detectedMaxVramMB) {
				$opt.prop('disabled', true).hide();
				hiddenCount++;
			} else {
				$opt.prop('disabled', false).show();
			}
		});

		const $selectedOpt = $sel.find(`option[value="${currentVal}"]`);
		if ($selectedOpt.prop('disabled')) {
			const $lastValid = $sel.find('option:not(:disabled)').last();
			if ($lastValid.length) {
				$sel.val($lastValid.val());
			}
		}

		if (showAll) {
			$('#nc-vram-filter-badge').html(t.vram_all_shown || '⚠️ Показаны все модели без ограничений VRAM.');
			$('#nc-vram-disclaimer').slideDown(180);
		} else {
			$('#nc-vram-disclaimer').slideUp(180);
			if (hiddenCount > 0) {
				$('#nc-vram-filter-badge').html(fmt(t.vram_filtered_info || '🔒 Скрыто тяжелых моделей: %2$s шт.', detectedMaxVramMB, hiddenCount));
			} else {
				$('#nc-vram-filter-badge').empty();
			}
		}
	}

	$(document).on('change', '#nc-show-all-models', function () {
		const showAll = $(this).is(':checked');
		applyVramModelFilter(showAll);
	});

	function pickBestAvailableModel(preferredList) {
		const $sel = $('#nc-ai-model');
		for (let i = 0; i < preferredList.length; i++) {
			const candidate = preferredList[i];
			if ($sel.find(`option[value="${candidate}"]:not(:disabled)`).length) {
				return candidate;
			}
		}
		return $sel.find('option:not(:disabled)').last().val() || 'Llama-3.2-1B-Instruct-q4f16_1-MLC';
	}

	function estimateGpuVramMB(cleanGpuName, maxBufferMB, isIntegrated) {
		const g = cleanGpuName.toLowerCase();
		let est = maxBufferMB > 0 ? maxBufferMB : 2048;

		if (/rtx 4090|rtx 3090|rx 7900|m[1-4] ultra|m[1-4] max|24gb|32gb|16gb|4080|4070 ti super|5060 ti|4060 ti 16/i.test(g)) {
			est = Math.max(est, 16384);
		} else if (/rtx 4070|rtx 3080|rtx 3060 12|rx 6700|rx 6800|rx 7700|rx 7800|12gb|m[1-4] pro/i.test(g)) {
			est = Math.max(est, 12288);
		} else if (/rtx 4060|rtx 3070|rtx 3060 ti|rtx 2070|rtx 2080|rx 6600|rx 7600|apple m[1-4]|8gb/i.test(g)) {
			est = Math.max(est, 8192);
		} else if (/rtx 2060|rtx 3060|gtx 1660|rtx 3050|6gb/i.test(g)) {
			est = Math.max(est, 6144);
		} else if (/gtx 1650|gtx 1050|rtx 2050|rx 580|rx 570|4gb/i.test(g)) {
			est = Math.max(est, 4096);
		} else if (isIntegrated) {
			if (/iris xe|radeon 680m|radeon 780m|arc/i.test(g)) {
				est = Math.min(Math.max(est, 1300), 2000);
			} else {
				est = Math.min(Math.max(est, 950), 1100);
			}
		} else if (maxBufferMB >= 4096) {
			est = Math.max(est, 8192);
		} else if (maxBufferMB >= 2048) {
			est = Math.max(est, 4096);
		}

		return est;
	}

	async function detectHardwareAndRecommendModel() {
		if (!$('#nc-webgpu-status').length) return;

		let gpuName = getWebGLRendererName();
		let maxBufferMB = 0;

		if (hasWebGPU && !isMobile) {
			try {
				const adapter = await navigator.gpu.requestAdapter({ powerPreference: 'high-performance' });
				if (adapter) {
					if (adapter.info && (adapter.info.description || adapter.info.vendor)) {
						gpuName = adapter.info.description || `${adapter.info.vendor} (${adapter.info.architecture || 'GPU'})`;
					}
					if (adapter.limits && adapter.limits.maxBufferSize) {
						maxBufferMB = Math.round(adapter.limits.maxBufferSize / (1024 * 1024));
					}
				}
			} catch (e) {}
		}

		let cleanGpu = gpuName || t.std_gpu;
		const angleMatch = cleanGpu.match(/ANGLE \([^,]+,\s*([^,(]+)/i);
		if (angleMatch && angleMatch[1]) {
			cleanGpu = angleMatch[1].trim();
		}

		const gpuLower = cleanGpu.toLowerCase();
		const isIntegrated = /uhd|hd graphics|iris|intel\(r\)|mali|adreno|basic render|llvmpipe|swiftshader/i.test(gpuLower) && !/arc/i.test(gpuLower);

		detectedMaxVramMB = estimateGpuVramMB(cleanGpu, maxBufferMB, isIntegrated);
		applyVramModelFilter($('#nc-show-all-models').is(':checked'));

		let freeDiskGB = '—';
		let isPersisted = false;
		if (navigator.storage && navigator.storage.estimate) {
			try {
				isPersisted = navigator.storage.persist ? await navigator.storage.persist() : false;
				const estimate = await navigator.storage.estimate();
				freeDiskGB = ((estimate.quota - estimate.usage) / (1024 * 1024 * 1024)).toFixed(1);
			} catch (e) {}
		}

		const bufferText = detectedMaxVramMB > 0 ? fmt(t.webgpu_buffer, detectedMaxVramMB) : '';
		const persistLabel = isPersisted ? t.persisted_yes : t.persisted_no;
		$('#nc-storage-quota-info').html(bufferText + fmt(t.free_cache, freeDiskGB, persistLabel));

		if (isMobile || !hasWebGPU) {
			$('#nc-webgpu-status').text(t.server_mode_badge);
			$('#nc-gpu-hardware-box').removeClass('nc-alert-success').addClass('nc-alert-warning');
			$('#nc-gpu-model-text').html(fmt(t.no_webgpu_msg, cleanGpu));
			$('#nc-btn-step2-gpu').prop('disabled', true).text(t.gpu_unavailable_btn);
			return;
		}

		if (isIntegrated) {
			const chosen = pickBestAvailableModel([
				'Qwen2.5-1.5B-Instruct-q4f16_1-MLC',
				'Llama-3.2-1B-Instruct-q4f16_1-MLC',
				'SmolLM2-360M-Instruct-q4f16_1-MLC'
			]);
			$('#nc-ai-model').val(chosen);
			$('#nc-webgpu-status').text(fmt(t.igpu_badge, cleanGpu));
			$('#nc-gpu-hardware-box').removeClass('nc-alert-success').addClass('nc-alert-warning');
			$('#nc-gpu-model-text').html(fmt(t.igpu_msg, cleanGpu));
		} else if (detectedMaxVramMB >= 6000) {
			const chosen = pickBestAvailableModel([
				'Qwen2.5-14B-Instruct-q4f16_1-MLC',
				'gemma-2-9b-it-q4f16_1-MLC',
				'Llama-3.1-8B-Instruct-q4f16_1-MLC',
				'DeepSeek-R1-Distill-Qwen-7B-q4f16_1-MLC',
				'Qwen2.5-7B-Instruct-q4f16_1-MLC',
				'Mistral-7B-Instruct-v0.3-q4f16_1-MLC',
				'Phi-3.5-mini-instruct-q4f16_1-MLC',
				'Llama-3.2-3B-Instruct-q4f16_1-MLC',
				'gemma-2-2b-it-q4f16_1-MLC'
			]);
			$('#nc-ai-model').val(chosen);
			const modelLabel = $('#nc-ai-model option:selected').text();
			$('#nc-webgpu-status').text(fmt(t.dgpu_badge, cleanGpu));
			$('#nc-gpu-hardware-box').removeClass('nc-alert-warning').addClass('nc-alert-success');
			$('#nc-gpu-model-text').html(fmt(t.dgpu_msg, cleanGpu, modelLabel));
		} else {
			const chosen = pickBestAvailableModel([
				'Phi-3.5-mini-instruct-q4f16_1-MLC',
				'Llama-3.2-3B-Instruct-q4f16_1-MLC',
				'Qwen2.5-3B-Instruct-q4f16_1-MLC',
				'gemma-2-2b-it-q4f16_1-MLC',
				'Qwen2.5-1.5B-Instruct-q4f16_1-MLC',
				'Llama-3.2-1B-Instruct-q4f16_1-MLC'
			]);
			$('#nc-ai-model').val(chosen);
			const modelLabel = $('#nc-ai-model option:selected').text();
			$('#nc-webgpu-status').text(fmt(t.gpu_badge, cleanGpu));
			$('#nc-gpu-hardware-box').removeClass('nc-alert-warning').addClass('nc-alert-success');
			$('#nc-gpu-model-text').html(fmt(t.gpu_msg, cleanGpu, modelLabel));
		}
	}
	detectHardwareAndRecommendModel();

	function unlockAndGoToStep(stepNum, scroll = true, lockHigher = false) {
		for (let i = 1; i <= 5; i++) {
			const $box = $('#nc-wizard-step-' + i);
			if (i <= stepNum) {
				$box.removeClass('nc-step-locked').addClass('nc-step-active');
			} else if (lockHigher) {
				$box.removeClass('nc-step-active').addClass('nc-step-locked');
			}
		}
		const $targetBox = $('#nc-wizard-step-' + stepNum);
		if (scroll && $targetBox.length) {
			$('html, body').animate({
				scrollTop: $targetBox.offset().top - 40
			}, 350);
		}
	}

	$(document).on('change', 'input[name="pro_target_type"]', function () {
		const val = $(this).val();
		$('#nc-global-target-field').val(val);
		$(this).closest('.nc-type-cards').find('.nc-type-card').removeClass('active');
		$(this).closest('.nc-type-card').addClass('active');
	});

	$(document).on('click', '.nc-back-btn', function () {
		const targetStep = parseInt($(this).data('goto'), 10);
		if (targetStep >= 1 && targetStep <= 5) {
			unlockAndGoToStep(targetStep, true, true);
		}
	});

	$(document).on('click', '#nc-btn-step1-type-next', function () {
		const val = $('input[name="pro_target_type"]:checked').val() || 'both';
		$('#nc-global-target-field').val(val);
		unlockAndGoToStep(2, true);
	});

	function loadInitialWizardData() {
		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_get_categories_for_ai',
			nonce: NeuroCrossData.nonce
		}, function (res) {
			if (res && res.success) {
				allCategories = Array.isArray(res.data.categories) ? res.data.categories : [];
				const savedMatrix = Array.isArray(res.data.saved_matrix) ? res.data.saved_matrix : [];
				const savedAttrs = (res.data.saved_attrs && typeof res.data.saved_attrs === 'object') ? res.data.saved_attrs : {};

				const $newSelect = $('#nc-new-matrix-source');
				$newSelect.empty();
				allCategories.forEach(c => {
					$newSelect.append(`<option value="${c.id}">${c.full_name} (${c.count})</option>`);
				});

				if (savedMatrix.length > 0) {
					currentMatrix = savedMatrix.map(row => ({
						s: parseInt(row.s, 10),
						t: (row.t || []).slice(0, catCap).map(Number),
						mode: row.mode || 'auto_smart'
					}));
					renderMatrixTable();
					$('#nc-step3-matrix-editor').show();
				}

				if (Object.keys(savedAttrs).length > 0) {
					currentAttrRules = savedAttrs;
				}
			}
		});

		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_get_bg_status',
			nonce: NeuroCrossData.nonce
		}, function (res) {
			if (res && res.success && res.data && res.data.status === 'running') {
				unlockAndGoToStep(5, false);
				updateBgUI(res.data);
				startBgPolling();
			}
		});
	}
	loadInitialWizardData();

	$(document).on('click', '#nc-btn-step2-gpu', async function () {
		const $btn = $(this);
		const selectedModel = $('#nc-ai-model').val();

		$btn.prop('disabled', true);
		$('#nc-step2-mode-progress-wrap').show();

		try {
			const webllm = await import('https://esm.run/@mlc-ai/web-llm');

			if (!llmEngine || loadedModelId !== selectedModel) {
				$('#nc-step2-mode-status').text(fmt(t.loading_model, selectedModel));

				llmEngine = await webllm.CreateMLCEngine(selectedModel, {
					initProgressCallback: (report) => {
						const prog = report.progress ? report.progress : 0;
						$('#nc-step2-mode-progress').css('width', Math.max(5, Math.round(prog * 100)) + '%');
						$('#nc-step2-mode-status').text(`📥 ${report.text}`);
					}
				}, {
					context_window_size: 2048,
					prefill_chunk_size: 512
				});
				loadedModelId = selectedModel;
			}

			workMode = 'gpu';
			$('#nc-step2-mode-progress').css('width', '100%');
			$('#nc-step2-mode-status').html(t.webgpu_ready);
			$btn.prop('disabled', false);
			unlockAndGoToStep(3, true);
		} catch (err) {
			$('#nc-step2-mode-status').html(fmt(t.webgpu_fallback, err.message));
			$btn.prop('disabled', false);
			$('#nc-btn-step2-server').trigger('click');
		}
	});

	$(document).on('click', '#nc-btn-step2-server', function () {
		workMode = 'server';
		$('#nc-step2-mode-progress-wrap').show();
		$('#nc-step2-mode-progress').css('width', '100%');
		$('#nc-step2-mode-status').html(t.server_mode_ready);
		unlockAndGoToStep(3, true);
	});

	function renderMatrixTable() {
		const $container = $('#nc-ai-matrix-rows');
		$container.empty();

		const filterText = ($('#nc-matrix-search').val() || '').toLowerCase().trim();
		const optionsHtml = [`<option value="">${t.add_target_cat}</option>`]
			.concat(allCategories.map(c => `<option value="${c.id}">${c.full_name} (${c.count})</option>`))
			.join('');

		currentMatrix.forEach((rule, idx) => {
			const srcCat = allCategories.find(c => c.id === parseInt(rule.s, 10));
			if (!srcCat) return;

			const targets = Array.isArray(rule.t) ? rule.t.slice(0, catCap).map(Number) : [];
			const targetCats = targets.map(tid => allCategories.find(c => c.id === tid)).filter(Boolean);

			if (filterText !== '') {
				const matchSrc = srcCat.full_name.toLowerCase().includes(filterText);
				const matchTrg = targetCats.some(tc => tc.full_name.toLowerCase().includes(filterText));
				if (!matchSrc && !matchTrg) return;
			}

			const chipsHtml = targetCats.map(tc => `
				<span class="nc-chip">
					${tc.full_name}
					<button type="button" class="nc-remove-target-chip" data-row="${idx}" data-tid="${tc.id}" style="border:none; background:transparent; color:#94a3b8; cursor:pointer; font-weight:bold; padding:0 0 0 4px;">✕</button>
				</span>
			`).join('');

			const mode = rule.mode || 'auto_smart';

			$container.append(`
				<div class="nc-rule-row ai-matrix-row" data-idx="${idx}" style="display:grid; grid-template-columns: 1.2fr 2.2fr 1fr auto; gap:12px; align-items:center; padding:12px 16px; margin-bottom:8px;">
					<div>
						<strong>${srcCat.name}</strong>
						<br><small style="color:var(--nc-text-muted);">${srcCat.parent_name ? srcCat.parent_name + ' • ' : ''}${fmt(t.products_count, srcCat.count)}</small>
					</div>
					<div>
						<div style="margin-bottom:8px;">${chipsHtml || `<small style="color:var(--nc-text-muted);">${t.no_linked_cats}</small>`}</div>
						<select class="nc-add-target-select" data-row="${idx}" style="max-width:280px;">
							${optionsHtml}
						</select>
					</div>
					<div>
						<select class="nc-matrix-mode-select" data-row="${idx}" style="width:100%;">
							<option value="auto_smart" ${mode === 'auto_smart' ? 'selected' : ''}>${t.mode_auto_smart}</option>
							<option value="size_and_brand" ${mode === 'size_and_brand' ? 'selected' : ''}>${t.mode_strict_size}</option>
							<option value="any_in_cat" ${mode === 'any_in_cat' ? 'selected' : ''}>${t.mode_any_in_cat}</option>
						</select>
					</div>
					<button type="button" class="nc-btn-del nc-remove-matrix-row" data-row="${idx}" title="${t.remove_row}">✕</button>
				</div>
			`);
		});
	}

	$(document).on('input', '#nc-matrix-search', renderMatrixTable);

	$(document).on('click', '.nc-remove-target-chip', function () {
		const idx = parseInt($(this).data('row'), 10);
		const tid = parseInt($(this).data('tid'), 10);
		if (currentMatrix[idx]) {
			currentMatrix[idx].t = currentMatrix[idx].t.filter(id => parseInt(id, 10) !== tid);
			renderMatrixTable();
		}
	});

	$(document).on('change', '.nc-add-target-select', function () {
		const idx = parseInt($(this).data('row'), 10);
		const tid = parseInt($(this).val(), 10);
		if (tid && currentMatrix[idx]) {
			if (currentMatrix[idx].t.length >= catCap) {
				showAjaxNotice(t.free_cat_limit, true);
				$(this).val('');
				return;
			}
			if (!currentMatrix[idx].t.includes(tid) && parseInt(currentMatrix[idx].s, 10) !== tid) {
				currentMatrix[idx].t.push(tid);
				renderMatrixTable();
			}
		}
	});

	$(document).on('change', '.nc-matrix-mode-select', function () {
		const idx = parseInt($(this).data('row'), 10);
		if (currentMatrix[idx]) {
			currentMatrix[idx].mode = $(this).val();
		}
	});

	$(document).on('click', '.nc-remove-matrix-row', function () {
		const idx = parseInt($(this).data('row'), 10);
		currentMatrix.splice(idx, 1);
		renderMatrixTable();
	});

	$(document).on('click', '#nc-btn-add-matrix-row', function () {
		const sid = parseInt($('#nc-new-matrix-source').val(), 10);
		if (!sid) return;
		const existing = currentMatrix.find(r => parseInt(r.s, 10) === sid);
		if (!existing) {
			currentMatrix.unshift({ s: sid, t: [], mode: 'auto_smart' });
		}
		$('#nc-step3-matrix-editor').show();
		renderMatrixTable();
	});

	$(document).on('click', '#nc-btn-step3-symmetrize', function () {
		const map = {};
		currentMatrix.forEach(r => {
			const s = parseInt(r.s, 10);
			if (!map[s]) map[s] = new Set();
			(r.t || []).forEach(tid => {
				const trg = parseInt(tid, 10);
				if (s !== trg) {
					if (map[s].size < catCap) map[s].add(trg);
					if (!map[trg]) map[trg] = new Set();
					if (map[trg].size < catCap) map[trg].add(s);
				}
			});
		});

		const updated = [];
		Object.keys(map).forEach(sKey => {
			const s = parseInt(sKey, 10);
			const targets = Array.from(map[s]).slice(0, catCap);
			if (targets.length > 0) {
				updated.push({ s: s, t: targets, mode: 'auto_smart' });
			}
		});
		currentMatrix = updated;
		renderMatrixTable();
	});

	$(document).on('click', '#nc-btn-step3-generate', async function () {
		const $btn = $(this);
		$btn.prop('disabled', true);
		$('#nc-step3-matrix-progress-wrap').show();
		$('#nc-step3-matrix-progress').css('width', '20%');
		$('#nc-step3-matrix-status').text(t.analyzing_matrix);

		try {
			const baseRes = await $.post(NeuroCrossData.ajax_url, {
				action: 'nc_auto_generate_matrix',
				nonce: NeuroCrossData.nonce
			});

			const matrixMap = {};
			if (baseRes && baseRes.success && Array.isArray(baseRes.data.matrix)) {
				baseRes.data.matrix.forEach(r => {
					matrixMap[r.s] = new Set((r.t || []).slice(0, catCap).map(Number));
				});
			}

			if (workMode === 'gpu' && llmEngine && allCategories.length > 0) {
				const batchSize = 5;
				const compactCatalog = allCategories.slice(0, 75).map(c => `${c.id}:${c.name}`).join('; ');

				for (let i = 0; i < allCategories.length; i += batchSize) {
					const chunk = allCategories.slice(i, i + batchSize);
					const pct = Math.round(((i + chunk.length) / allCategories.length) * 100);
					$('#nc-step3-matrix-progress').css('width', pct + '%');
					$('#nc-step3-matrix-status').text(fmt(t.ai_checking_cats, Math.floor(i / batchSize) + 1, i + 1, Math.min(i + batchSize, allCategories.length), allCategories.length));

					if (typeof llmEngine.resetChat === 'function') {
						await llmEngine.resetChat();
					}

					const chunkText = chunk.map(c => `${c.id}="${c.name}"`).join(', ');
					const prompt = `Store categories (ID:Name): ${compactCatalog}\nFor categories: ${chunkText} pick 1-${catCap} complementary accessory category IDs from the list (do not pick the same category). Output ONLY JSON: [{"s":ID,"t":[ID1]}]`;

					const reply = await llmEngine.chat.completions.create({
						messages: [
							{ role: 'system', content: 'Output only a valid JSON array of objects with keys "s" and "t".' },
							{ role: 'user', content: prompt }
						],
						temperature: 0.1,
						max_tokens: 150
					});

					const aiText = (reply.choices && reply.choices[0]) ? reply.choices[0].message.content : '';
					const matchJson = aiText.match(/\[[\s\S]*\]/);
					if (matchJson) {
						try {
							const parsed = JSON.parse(matchJson[0]);
							if (Array.isArray(parsed)) {
								parsed.forEach(rule => {
									const s = parseInt(rule.s, 10);
									if (!s || !Array.isArray(rule.t)) return;
									if (!matrixMap[s]) matrixMap[s] = new Set();
									rule.t.forEach(tid => {
										const trg = parseInt(tid, 10);
										const exists = allCategories.some(c => c.id === trg);
										if (exists && trg !== s && matrixMap[s].size < catCap) {
											matrixMap[s].add(trg);
										}
									});
								});
							}
						} catch (e) {}
					}
					await new Promise(r => setTimeout(r, 180));
				}
			}

			const finalMatrix = [];
			Object.keys(matrixMap).forEach(sKey => {
				const s = parseInt(sKey, 10);
				const targets = Array.from(matrixMap[s]).slice(0, catCap);
				if (targets.length > 0) {
					finalMatrix.push({ s: s, t: targets, mode: 'auto_smart' });
				}
			});

			currentMatrix = finalMatrix;
			$('#nc-step3-matrix-progress').css('width', '100%');
			$('#nc-step3-matrix-status').html(fmt(t.matrix_generated, finalMatrix.length));
			$('#nc-step3-matrix-editor').show();
			renderMatrixTable();
		} catch (e) {
			$('#nc-step3-matrix-status').text(fmt(t.matrix_gen_error, e.message));
			showAjaxNotice(fmt(t.matrix_gen_error, e.message), true);
		}
		$btn.prop('disabled', false);
	});

	$(document).on('click', '#nc-btn-step3-save', function () {
		const validMatrix = currentMatrix.filter(r => Array.isArray(r.t) && r.t.length > 0);
		if (validMatrix.length === 0) {
			showAjaxNotice(t.matrix_empty, true);
			return;
		}

		const $btn = $(this);
		$btn.prop('disabled', true);

		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_save_ai_matrix',
			nonce: NeuroCrossData.nonce,
			matrix: JSON.stringify(validMatrix)
		}, function (res) {
			$btn.prop('disabled', false);
			if (res && res.success) {
				showAjaxNotice(t.matrix_saved);
				unlockAndGoToStep(4, true);
			}
		});
	});

	function renderAttributesTable() {
		const $container = $('#nc-ai-attrs-rows');
		$container.empty();

		if (storeAttributes.length === 0) {
			$container.html(`<div class="nc-glass-alert nc-alert-warning">${t.no_global_attrs}</div>`);
			return;
		}

		storeAttributes.slice(0, attrCap).forEach(attr => {
			const role = currentAttrRules[attr.tax] || attr.default_role || 'style';
			$container.append(`
				<div class="nc-rule-row" style="display:grid; grid-template-columns: 1.2fr 1.8fr 1.2fr; gap:12px; align-items:center; padding:12px 16px; margin-bottom:8px;">
					<div>
						<strong>${attr.label}</strong> <code>(pa_${attr.tax})</code>
						<br><small style="color:var(--nc-text-muted);">${fmt(t.attr_records_count, attr.total_count)}</small>
					</div>
					<div>
						<small style="color:var(--nc-text-muted);"><strong>${t.attr_samples_label}</strong> ${attr.samples || '—'}</small>
					</div>
					<div>
						<select class="nc-attr-role-select" data-tax="${attr.tax}" style="width:100%;">
							<option value="strict_size" ${role === 'strict_size' ? 'selected' : ''}>${t.role_strict_size}</option>
							<option value="boost_brand" ${role === 'boost_brand' ? 'selected' : ''}>${t.role_boost_brand}</option>
							<option value="style" ${role === 'style' ? 'selected' : ''}>${t.role_style}</option>
							<option value="ignore" ${role === 'ignore' ? 'selected' : ''}>${t.role_ignore}</option>
						</select>
					</div>
				</div>
			`);
		});
	}

	$(document).on('change', '.nc-attr-role-select', function () {
		const tax = $(this).data('tax');
		currentAttrRules[tax] = $(this).val();
	});

	$(document).on('click', '#nc-btn-step4-analyze', async function () {
		const $btn = $(this);
		$btn.prop('disabled', true);
		$('#nc-step4-attrs-progress-wrap').show();
		$('#nc-step4-attrs-progress').css('width', '25%');
		$('#nc-step4-attrs-status').text(t.analyzing_attrs);

		try {
			const res = await $.post(NeuroCrossData.ajax_url, {
				action: 'nc_get_attributes_for_ai',
				nonce: NeuroCrossData.nonce
			});

			if (res && res.success) {
				storeAttributes = Array.isArray(res.data.attributes) ? res.data.attributes.slice(0, attrCap) : [];
				const totalFound = Number(res.data.total_found || storeAttributes.length);

				if (!isPro && totalFound > attrCap) {
					$('#nc-step4-attrs-limit-notice')
						.addClass('nc-glass-alert nc-alert-info')
						.html(fmt(t.free_attr_limit_msg, attrCap, totalFound) + ` <a href="#tab-pro" class="nc-go-pro-tab" style="color:#a855f7; font-weight:700;">PRO ➔</a>`)
						.show();
				}

				storeAttributes.forEach(a => {
					if (!currentAttrRules[a.tax]) {
						currentAttrRules[a.tax] = a.default_role;
					}
				});

				if (workMode === 'gpu' && llmEngine && storeAttributes.length > 0) {
					const attrBatch = 4;
					for (let i = 0; i < storeAttributes.length; i += attrBatch) {
						const chunk = storeAttributes.slice(i, i + attrBatch);
						const pct = Math.round(((i + chunk.length) / storeAttributes.length) * 100);
						$('#nc-step4-attrs-progress').css('width', pct + '%');
						$('#nc-step4-attrs-status').text(fmt(t.ai_checking_attrs, i + 1, Math.min(i + attrBatch, storeAttributes.length), storeAttributes.length));

						if (typeof llmEngine.resetChat === 'function') {
							await llmEngine.resetChat();
						}

						const lines = chunk.map(a => `${a.tax}: "${a.label}" (samples: ${a.samples})`).join('\n');
						const prompt = `Product attributes:\n${lines}\nAssign each key a role: "strict_size" (dimensions/compatibility/numbers), "boost_brand" (brand/series/collection), "style" (color/material/visual). Output ONLY JSON object: {"key":"role"}`;

						const reply = await llmEngine.chat.completions.create({
							messages: [
								{ role: 'system', content: 'Return only a valid JSON object mapping attribute keys to roles: strict_size, boost_brand, or style.' },
								{ role: 'user', content: prompt }
							],
							temperature: 0.1,
							max_tokens: 120
						});

						const aiText = (reply.choices && reply.choices[0]) ? reply.choices[0].message.content : '';
						const matchObj = aiText.match(/\{[\s\S]*\}/);
						if (matchObj) {
							try {
								const parsed = JSON.parse(matchObj[0]);
								Object.keys(parsed).forEach(k => {
									const val = parsed[k];
									if (['strict_size', 'boost_brand', 'style', 'ignore'].includes(val)) {
										currentAttrRules[k] = val;
									}
								});
							} catch (e) {}
						}
						await new Promise(r => setTimeout(r, 180));
					}

					if (typeof llmEngine.unload === 'function') {
						await llmEngine.unload();
						llmEngine = null;
					}
				}

				$('#nc-step4-attrs-progress').css('width', '100%');
				$('#nc-step4-attrs-status').html(t.attrs_analyzed);
				$('#nc-step4-attrs-editor').show();
				renderAttributesTable();
			}
		} catch (e) {
			showAjaxNotice(e.message, true);
		}
		$btn.prop('disabled', false);
	});

	$(document).on('click', '#nc-btn-step4-save', function () {
		const $btn = $(this);
		$btn.prop('disabled', true);

		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_save_attr_rules',
			nonce: NeuroCrossData.nonce,
			attr_rules: JSON.stringify(currentAttrRules)
		}, function (res) {
			$btn.prop('disabled', false);
			if (res && res.success) {
				showAjaxNotice(t.attrs_saved);
				unlockAndGoToStep(5, true);
			}
		});
	});

	function updateBgUI(state) {
		if (!state) return;
		$('#nc-ai-run-progress-wrap').show();

		const total = parseInt(state.total, 10) ? parseInt(state.total, 10) : 1;
		const offset = parseInt(state.offset, 10) ? parseInt(state.offset, 10) : 0;
		const matched = parseInt(state.matched, 10) ? parseInt(state.matched, 10) : 0;
		const pct = Math.min(100, Math.round((offset / total) * 100));

		$('#nc-ai-run-progress').css('width', pct + '%');

		if (state.status === 'running') {
			$('#nc-btn-run-autopilot').prop('disabled', true);
			$('#nc-btn-stop-autopilot').show();
			$('#nc-ai-run-status').html(fmt(t.bg_running, offset, total, pct, matched));
		} else if (state.status === 'completed') {
			$('#nc-btn-run-autopilot').prop('disabled', false);
			$('#nc-btn-stop-autopilot').hide();
			$('#nc-ai-run-status').html(fmt(t.bg_completed, offset, total, matched));
			$('#nc-new-prod-banner').slideUp(200);
			stopBgPolling();
		} else if (state.status === 'stopped') {
			$('#nc-btn-run-autopilot').prop('disabled', false);
			$('#nc-btn-stop-autopilot').hide();
			$('#nc-ai-run-status').text(fmt(t.bg_stopped_status, offset, total, matched));
			stopBgPolling();
		}

		if (Array.isArray(state.recent_logs) && state.recent_logs.length > 0) {
			const logsHtml = state.recent_logs.map(item => `
				<div class="nc-ai-item" style="background:var(--nc-bg-step); border:1px solid var(--nc-border-card); padding:12px 16px; border-radius:12px; margin-bottom:8px;">
					<strong>#${item.id} ${item.title}</strong> <span style="color:#38bdf8;">(${item.cat})</span><br>
					<span style="color:#a855f7;">${t.matched_prefix}</span> <b>${item.matches}</b>
				</div>
			`).join('');
			$('#nc-ai-preview').html(logsHtml);
		}
	}

	function startBgPolling() {
		stopBgPolling();
		bgPollTimer = setInterval(function () {
			$.post(NeuroCrossData.ajax_url, {
				action: 'nc_get_bg_status',
				nonce: NeuroCrossData.nonce
			}, function (res) {
				if (res && res.success) {
					updateBgUI(res.data);
				}
			});
		}, 2500);
	}

	function stopBgPolling() {
		if (bgPollTimer) {
			clearInterval(bgPollTimer);
			bgPollTimer = null;
		}
	}

	$(document).on('click', '#nc-btn-run-autopilot', async function () {
		const validMatrix = currentMatrix.filter(r => Array.isArray(r.t) && r.t.length > 0);
		if (validMatrix.length === 0) {
			showAjaxNotice(t.matrix_empty, true);
			unlockAndGoToStep(3, true);
			return;
		}

		const $btn = $(this);
		$btn.prop('disabled', true);

		await $.post(NeuroCrossData.ajax_url, {
			action: 'nc_save_ai_matrix',
			nonce: NeuroCrossData.nonce,
			matrix: JSON.stringify(validMatrix)
		});
		await $.post(NeuroCrossData.ajax_url, {
			action: 'nc_save_attr_rules',
			nonce: NeuroCrossData.nonce,
			attr_rules: JSON.stringify(currentAttrRules)
		});

		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_start_bg_linking',
			nonce: NeuroCrossData.nonce,
			min_match_score: $('#nc-step5-min-score').val(),
			orphan_mode: $('#nc-step5-orphan-mode').val(),
			target_field: $('#nc-global-target-field').val()
		}, function (res) {
			if (res && res.success) {
				showAjaxNotice(t.bg_started);
				updateBgUI(res.data);
				startBgPolling();
			} else {
				showAjaxNotice(res && res.data ? res.data : 'Error', true);
				$btn.prop('disabled', false);
			}
		});
	});

	$(document).on('click', '#nc-btn-stop-autopilot', function () {
		$.post(NeuroCrossData.ajax_url, {
			action: 'nc_stop_bg_linking',
			nonce: NeuroCrossData.nonce
		}, function (res) {
			if (res && res.success) {
				showAjaxNotice(t.bg_stopped);
				updateBgUI(res.data);
			}
		});
	});

	function updateShortcodeGenerator() {
		if (!$('#nc-sc-layout').length) return;
		const layout = $('#nc-sc-layout').val() || 'slider';
		const source = $('#nc-sc-source').val() || 'auto';
		const title = ($('#nc-sc-title').val() || t.default_title || '').replace(/"/g, '&quot;');
		const limit = $('#nc-sc-limit').val() || 5;
		const cols = $('#nc-sc-columns').val() || 4;
		const aColor = $('#nc-sc-arrow-color').val() || '#ffffff';
		const aBg = $('#nc-sc-arrow-bg').val() || '#0f172a';
		const aSize = $('#nc-sc-arrow-size').val() || 18;
		const aPad = $('#nc-sc-arrow-pad').val() || 12;
		const aRadius = $('#nc-sc-arrow-radius').val() || 50;

		let sc = `[neurocross_products layout="${layout}" source="${source}" limit="${limit}" columns="${cols}" title="${title}"`;
		if (layout === 'slider') {
			sc += ` arrow_color="${aColor}" arrow_bg="${aBg}" arrow_size="${aSize}" arrow_pad="${aPad}" arrow_radius="${aRadius}"`;
		}
		sc += `]`;

		const phpCode = `<?php echo do_shortcode( '${sc}' ); ?>`;

		$('#nc-shortcode-plain').val(sc);
		$('#nc-shortcode-php').val(phpCode);
	}

	$('#nc-sc-layout, #nc-sc-source, #nc-sc-title, #nc-sc-limit, #nc-sc-columns, #nc-sc-arrow-color, #nc-sc-arrow-bg, #nc-sc-arrow-size, #nc-sc-arrow-pad, #nc-sc-arrow-radius').on('input change', updateShortcodeGenerator);
	updateShortcodeGenerator();

	$('.nc-copy-btn').on('click', function () {
		const targetSel = $(this).data('target');
		const $input = $(targetSel);
		if (!$input.length) return;
		navigator.clipboard.writeText($input.val());
		const origText = $(this).text();
		$(this).text(t.copied || '✅ Скопировано!');
		setTimeout(() => $(this).text(origText), 1500);
	});

	$('#nc-settings-form').on('submit', function (e) {
		e.preventDefault();
		const stopCats = $('#nc-stop-cats').val() || [];

		const data = {
			action: 'nc_save_settings',
			nonce: NeuroCrossData.nonce,
			ui_theme: $('#nc-global-ui-theme').val() || 'light',
			enable_logging: $('input[name="enable_logging"]').is(':checked') ? 1 : 0,
			auto_sync_supplier: (isPro && $('input[name="auto_sync_supplier"]').is(':checked')) ? 1 : 0,
			enable_cron_sync: (isPro && $('input[name="enable_cron_sync"]').is(':checked')) ? 1 : 0,
			cron_interval: $('select[name="cron_interval"]').val() || 'nc_every_12h',
			show_on_single: $('input[name="show_on_single"]').is(':checked') ? 1 : 0,
			only_instock: $('input[name="only_instock"]').is(':checked') ? 1 : 0,
			max_items: $('#nc-sc-limit').val() || 5,
			min_match_score: $('#nc-step5-min-score').val() || 25,
			orphan_mode: $('#nc-step5-orphan-mode').val() || 'skip',
			columns: $('#nc-sc-columns').val() || 4,
			target_field: $('#nc-global-target-field').val() || 'both',
			overwrite_mode: $('select[name="overwrite_mode"]').val(),
			block_title: $('#nc-sc-title').val(),
			display_layout: $('#nc-sc-layout').val(),
			display_source: $('#nc-sc-source').val(),
			display_hook: $('select[name="display_hook"]').val(),
			display_priority: $('input[name="display_priority"]').val(),
			theme_list_selector: $('#nc-sc-selector').val(),
			arrow_color: $('#nc-sc-arrow-color').val(),
			arrow_bg: $('#nc-sc-arrow-bg').val(),
			arrow_size: $('#nc-sc-arrow-size').val(),
			arrow_pad: $('#nc-sc-arrow-pad').val(),
			arrow_radius: $('#nc-sc-arrow-radius').val(),
			stop_cats: JSON.stringify(stopCats)
		};

		$.post(NeuroCrossData.ajax_url, data, function (res) {
			if (res.success) {
				showAjaxNotice(t.saved);
			} else {
				showAjaxNotice(t.error + ': ' + res.data, true);
			}
		});
	});

	function runRollbackOrWipeBatch(mode) {
		const $btnRollback = $('#nc-btn-rollback');
		const $btnWipe = $('#nc-btn-wipe-all');
		const labelAction = mode === 'wipe_all' ? t.wipe_label : t.rollback_label;

		$btnRollback.prop('disabled', true);
		$btnWipe.prop('disabled', true);
		$('#nc-rollback-progress-wrap').show();
		$('#nc-rollback-progress').css('width', '2%');
		$('#nc-rollback-status').text(`${labelAction}: ${t.counting_items}`);

		function step(offset, total) {
			$.post(NeuroCrossData.ajax_url, {
				action: 'nc_rollback_batch',
				nonce: NeuroCrossData.nonce,
				mode: mode,
				offset: offset,
				total: total
			}, function (res) {
				if (!res.success) {
					$('#nc-rollback-status').text(t.op_error);
					showAjaxNotice(t.op_error, true);
					$btnRollback.prop('disabled', false);
					$btnWipe.prop('disabled', false);
					return;
				}

				const d = res.data;
				if (d.total === 0) {
					$('#nc-rollback-progress').css('width', '100%');
					$('#nc-rollback-status').text(t.no_backups);
					$btnRollback.prop('disabled', false);
					$btnWipe.prop('disabled', false);
					return;
				}

				const pct = Math.min(100, Math.round((d.processed / d.total) * 100));
				$('#nc-rollback-progress').css('width', pct + '%');
				$('#nc-rollback-status').text(`${labelAction}: ` + fmt(t.processed_of, d.processed, d.total, pct));

				if (!d.done) {
					step(d.processed, d.total);
				} else {
					$('#nc-backup-counter').text('0');
					const doneMsg = fmt(t.op_done, labelAction, d.total);
					$('#nc-rollback-status').text(doneMsg);
					showAjaxNotice(doneMsg);
					$btnRollback.prop('disabled', false);
					$btnWipe.prop('disabled', false);
				}
			});
		}
		step(0, 0);
	}

	$('#nc-btn-rollback').on('click', function () {
		if (!confirm(t.confirm_rollback)) return;
		runRollbackOrWipeBatch('rollback');
	});

	$('#nc-btn-wipe-all').on('click', function () {
		if (!confirm(t.confirm_wipe)) return;
		runRollbackOrWipeBatch('wipe_all');
	});

	$('#nc-ticket-image').on('change', function () {
		const file = this.files && this.files[0];
		if (!file) return;

		const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
		const maxSizeBytes = 5 * 1024 * 1024;

		if (!allowedTypes.includes(file.type) || file.size > maxSizeBytes) {
			showAjaxNotice(t.invalid_img, true);
			$(this).val('');
		}
	});

	$('#nc-btn-send-ticket').on('click', function () {
		const $btn = $(this);
		const name = ($('#nc-ticket-name').val() || '').trim();
		const email = ($('#nc-ticket-email').val() || '').trim();
		const messenger = $('#nc-ticket-messenger').val() || 'telegram';
		const contact = ($('#nc-ticket-contact').val() || '').trim();
		const message = ($('#nc-ticket-message').val() || '').trim();
		const fileInput = $('#nc-ticket-image')[0];

		if (!name || !email || !contact || !message) {
			showAjaxNotice(t.fill_all_fields, true);
			return;
		}

		const formData = new FormData();
		formData.append('action', 'nc_send_support_ticket');
		formData.append('nonce', NeuroCrossData.nonce);
		formData.append('client_name', name);
		formData.append('client_email', email);
		formData.append('messenger', messenger);
		formData.append('contact_handle', contact);
		formData.append('ticket_message', message);

		if (fileInput && fileInput.files && fileInput.files[0]) {
			formData.append('ticket_image', fileInput.files[0]);
		}

		$btn.prop('disabled', true).text(t.btn_sending || '⏳ Отправка...');

		$.ajax({
			url: NeuroCrossData.ajax_url,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success: function (res) {
				$btn.prop('disabled', false).text(t.btn_send_ticket || '📨 Отправить тикет');
				if (res && res.success) {
					showAjaxNotice(res.data.message || t.ticket_sent);
					$('#nc-ticket-message').val('');
					$('#nc-ticket-image').val('');
				} else {
					showAjaxNotice((res && res.data && res.data.message) ? res.data.message : t.op_error, true);
				}
			},
			error: function () {
				$btn.prop('disabled', false).text(t.btn_send_ticket || '📨 Отправить тикет');
				showAjaxNotice(t.conn_error, true);
			}
		});
	});

	$('#nc-refresh-logs').on('click', function () {
		$.post(NeuroCrossData.ajax_url, { action: 'nc_manage_logs', nonce: NeuroCrossData.nonce, cmd: 'get' }, function (res) {
			if (res.success) $('#nc-log-viewer').text(res.data.logs);
		});
	});

	$('#nc-clear-logs').on('click', function () {
		$.post(NeuroCrossData.ajax_url, { action: 'nc_manage_logs', nonce: NeuroCrossData.nonce, cmd: 'clear' }, function (res) {
			if (res.success) {
				$('#nc-log-viewer').text(res.data.logs);
				showAjaxNotice(t.logs_cleared);
			}
		});
	});
});