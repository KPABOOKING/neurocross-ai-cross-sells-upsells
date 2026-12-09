jQuery(document).ready(function ($) {
	const t = (window.NeuroCrossData && NeuroCrossData.i18n) ? NeuroCrossData.i18n : {};
	const isPro = !!(window.NeuroCrossData && Number(NeuroCrossData.is_pro) === 1);
	const catCap = (window.NeuroCrossData && Number(NeuroCrossData.cat_cap)) ? Number(NeuroCrossData.cat_cap) : (isPro ? 12 : 2);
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
		const currentTheme = $stage.attr('data-theme') === 'dark' ? 'dark' : 'light';
		const nextTheme = currentTheme === 'dark' ? 'light' : 'dark';
		$stage.attr('data-theme', nextTheme);
		$('#nc-global-ui-theme').val(nextTheme);
		const iconSvg = nextTheme === 'dark'
			? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>'
			: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
		$(this).attr('data-theme', nextTheme).html(iconSvg);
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
			$('#nc-vram-filter-badge').html(t.vram_all_shown || ' Показаны все модели без ограничений VRAM.');
			$('#nc-vram-disclaimer').slideDown(180);
		} else {
			$('#nc-vram-disclaimer').slideUp(180);
			if (hiddenCount > 0) {
				$('#nc-vram-filter-badge').html(fmt(t.vram_filtered_info || ' Скрыто тяжелых моделей: %2$s шт.', detectedMaxVramMB, hiddenCount));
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
				const adapter = await navigator.gpu.requestAdapter();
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

	let maxUnlockedStep = 1;
	function unlockAndGoToStep(stepNum, scroll = true, lockHigher = false) {
		if (lockHigher) {
			maxUnlockedStep = Math.max(1, stepNum);
		} else {
			maxUnlockedStep = Math.max(maxUnlockedStep, stepNum);
		}
		for (let i = 1; i <= 5; i++) {
			const $box = $('#nc-wizard-step-' + i);
			const $st  = $(`.nc-hstep[data-step="${i}"]`);
			if (i === stepNum) {
				$box.removeClass('nc-step-locked').addClass('nc-step-active');
				$st.removeClass('is-locked is-done').addClass('is-current');
			} else {
				$box.removeClass('nc-step-active').addClass('nc-step-locked');
				if (i <= maxUnlockedStep) {
					$st.removeClass('is-locked is-current').addClass(i < stepNum ? 'is-done' : '');
				} else {
					$st.removeClass('is-current is-done').addClass('is-locked');
				}
			}
		}
		if (scroll) {
			const el = document.getElementById('nc-hstepper');
			if (el) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}
	}

	$(document).on('click', '.nc-hstep:not(.is-locked)', function () {
		const stepNum = parseInt($(this).data('step'), 10);
		if (stepNum >= 1 && stepNum <= 5) {
			unlockAndGoToStep(stepNum, false, false);
		}
	});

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
		const val = $('input[name="pro_target_type"]:checked').val() || 'crosssells';
		$('#nc-global-target-field').val(val);
		unlockAndGoToStep(2, true);
	});

	let currentMatrixScope = $('input[name="nc_matrix_scope"]:checked').val() || 'subcategories';
	let parentCategories = [];
	let stopMatrixAiRequested = false;
	let cachedParentLinks = null;
	let aiResumeIndex = 0;

	function populateCategoryDropdowns() {
		const $newSelect = $('#nc-new-matrix-source');
		$newSelect.empty();
		allCategories.forEach(c => {
			$newSelect.append(`<option value="${c.id}">${c.full_name} (${c.count})</option>`);
		});
	}

	function reloadCategoriesForScope(scope, keepExistingMatrix) {
		currentMatrixScope = scope || 'subcategories';
		return $.post(NeuroCrossData.ajax_url, {
			action: 'nc_get_categories_for_ai',
			nonce: NeuroCrossData.nonce,
			scope: currentMatrixScope
		}, function (res) {
			if (res && res.success && res.data) {
				if (res.data.scope) {
					currentMatrixScope = res.data.scope;
					$(`input[name="nc_matrix_scope"][value="${currentMatrixScope}"]`).prop('checked', true);
				}
				allCategories = Array.isArray(res.data.categories) ? res.data.categories : [];
				parentCategories = Array.isArray(res.data.parent_categories) ? res.data.parent_categories : [];
				const savedMatrix = Array.isArray(res.data.saved_matrix) ? res.data.saved_matrix : [];
				const savedAttrs = (res.data.saved_attrs && typeof res.data.saved_attrs === 'object') ? res.data.saved_attrs : {};

				populateCategoryDropdowns();

				if (keepExistingMatrix && savedMatrix.length > 0) {
					const validIds = new Set(allCategories.map(c => parseInt(c.id, 10)));
					currentMatrix = savedMatrix
						.map(row => ({
							s: parseInt(row.s, 10),
							t: (row.t || []).map(Number).filter(tid => validIds.has(tid)).slice(0, catCap),
							mode: row.mode || 'auto_smart'
						}))
						.filter(row => validIds.has(row.s));
					renderMatrixTable();
					if (currentMatrix.length > 0) {
						$('#nc-step3-matrix-editor').show();
					}
				} else if (!keepExistingMatrix) {
					currentMatrix = [];
					renderMatrixTable();
				}

				if (Object.keys(savedAttrs).length > 0) {
					currentAttrRules = savedAttrs;
				}
			}
		});
	}

	$(document).on('change', 'input[name="nc_matrix_scope"]', function () {
		const newScope = $(this).val();
		$('#nc-step3-matrix-progress-wrap').show();
		$('#nc-step3-matrix-progress').css('width', '0%');
		const label = newScope === 'parents' ? 'родительские разделы' : 'подкатегории (включая подразделы)';
		$('#nc-step3-matrix-status').text(`Загрузка списка категорий: ${label}...`);
		reloadCategoriesForScope(newScope, true).then(() => {
			$('#nc-step3-matrix-status').html(` Загружено категорий (${label}): <strong>${allCategories.length}</strong>. Нажмите «1. Сформировать карту связей разделов».`);
		});
	});

	function loadInitialWizardData() {
		reloadCategoriesForScope(currentMatrixScope, true);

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
						$('#nc-step2-mode-status').text(` ${report.text}`);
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

	let embedExtractor = null;
	const rowExpandedMap = {};
	const rowFilterMap = {};

	$(document).on('click', '#nc-btn-step2-embed', async function () {
		const $btn = $(this);
		$btn.prop('disabled', true);
		$('#nc-step2-mode-progress-wrap').show();
		$('#nc-step2-mode-progress').css('width', '10%');
		$('#nc-step2-mode-status').text(' Загрузка лёгкого семантического ИИ (работает на любом ПК без видеокарты)...');

		try {
			if (!embedExtractor) {
				const transformers = await import('https://cdn.jsdelivr.net/npm/@xenova/transformers@2.17.2');
				if (transformers.env) {
					transformers.env.allowLocalModels = false;
					transformers.env.useBrowserCache = true;
				}
				embedExtractor = await transformers.pipeline(
					'feature-extraction',
					'Xenova/paraphrase-multilingual-MiniLM-L12-v2',
					{
						quantized: true,
						progress_callback: (data) => {
							if (data && typeof data.progress === 'number') {
								const pct = Math.max(10, Math.min(99, Math.round(data.progress)));
								$('#nc-step2-mode-progress').css('width', pct + '%');
								$('#nc-step2-mode-status').text(` Загрузка семантической модели: ${pct}% (${data.file || ''})`);
							}
						}
					}
				);
			}

			workMode = 'embed';
			$('#nc-step2-mode-progress').css('width', '100%');
			$('#nc-step2-mode-status').html(' <strong>Лёгкий Семантический ИИ подключён!</strong> Работает локально на CPU без API-ключей и без требований к видеокарте.');
			$btn.prop('disabled', false);
			unlockAndGoToStep(3, true);
		} catch (err) {
			$('#nc-step2-mode-status').html(` Не удалось загрузить семантическую модель (${err.message}). Переключаем на серверный режим.`);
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

	function buildRowPillsHtml(idx, srcCat, targets) {
		const srcId = parseInt(srcCat.id, 10);
		const targetSet = new Set(targets);
		const rowQuery = (rowFilterMap[srcId] || '').toLowerCase().trim();
		const isExpanded = !!rowExpandedMap[srcId] || allCategories.length <= 28 || rowQuery !== '';

		const isUpsellUi = ($('#nc-global-target-field').val() === 'upsells');
		const others = isUpsellUi ? allCategories.slice() : allCategories.filter(c => parseInt(c.id, 10) !== srcId);
		const selectedList = [];
		const unselectedList = [];

		others.forEach(c => {
			if (targetSet.has(parseInt(c.id, 10))) {
				selectedList.push(c);
			} else {
				unselectedList.push(c);
			}
		});

		const filterFn = (c) => {
			if (!rowQuery) return true;
			return (c.full_name || c.name || '').toLowerCase().includes(rowQuery);
		};

		const visSelected = selectedList.filter(filterFn);
		const visUnselectedAll = unselectedList.filter(filterFn);
		const PREVIEW_LIMIT = 14;
		const visUnselected = isExpanded ? visUnselectedAll : visUnselectedAll.slice(0, PREVIEW_LIMIT);
		const hiddenCount = Math.max(0, visUnselectedAll.length - visUnselected.length);

		const checkSvg = '<svg class="nc-chip-ico" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
		const plusSvg  = '<svg class="nc-chip-ico" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
		let html = '';
		visSelected.forEach(c => {
			html += `<button type="button" class="nc-cat-pill nc-cat-pill-on" data-row="${idx}" data-tid="${c.id}" title="Клик — снять выбор (Ctrl+клик — не сбрасывать поиск)">${checkSvg}<span>${escHtml(c.full_name || c.name)}</span></button>`;
		});
		visUnselected.forEach(c => {
			html += `<button type="button" class="nc-cat-pill nc-cat-pill-off" data-row="${idx}" data-tid="${c.id}" title="Клик — добавить в комплект (Ctrl+клик — выбрать несколько)">${plusSvg}<span>${escHtml(c.full_name || c.name)}</span></button>`;
		});

		if (!html) {
			html = `<small style="color:var(--nc-text-muted);">Ничего не найдено по фильтру «${escHtml(rowQuery)}»</small>`;
		}

		return { html, hiddenCount, isExpanded, totalUnselected: visUnselectedAll.length };
	}

	function renderMatrixTable() {
		const $container = $('#nc-ai-matrix-rows');
		const filterText = ($('#nc-matrix-search').val() || '').toLowerCase().trim();
		const catById = new Map();
		allCategories.forEach(c => catById.set(parseInt(c.id, 10), c));
		const rowsHtml = [];

		currentMatrix.forEach((rule, idx) => {
			const srcCat = catById.get(parseInt(rule.s, 10));
			if (!srcCat) return;

			const srcId = parseInt(srcCat.id, 10);
			const targets = Array.isArray(rule.t) ? rule.t.slice(0, catCap).map(Number) : [];

			if (filterText !== '') {
				const matchSrc = (srcCat.full_name || srcCat.name).toLowerCase().includes(filterText);
				const matchTrg = targets.some(tid => {
					const tc = catById.get(tid);
					return tc && (tc.full_name || tc.name).toLowerCase().includes(filterText);
				});
				if (!matchSrc && !matchTrg) return;
			}

			const pillsData = buildRowPillsHtml(idx, srcCat, targets);
			const rowQVal = rowFilterMap[srcId] || '';
			const mode = rule.mode || 'auto_smart';

			let expandBtnHtml = '';
			if (allCategories.length > 28 && !rowQVal) {
				if (pillsData.hiddenCount > 0) {
					expandBtnHtml = `<button type="button" class="nc-pill-expand-btn" data-src="${srcId}" data-row="${idx}">+ Показать все (${pillsData.totalUnselected + targets.length})</button>`;
				} else if (rowExpandedMap[srcId]) {
					expandBtnHtml = `<button type="button" class="nc-pill-expand-btn" data-src="${srcId}" data-row="${idx}">▲ Свернуть неактивные</button>`;
				}
			}

			rowsHtml.push(`
				<div class="nc-rule-row ai-matrix-row ${rule.userEdited ? 'nc-row-edited' : ''}" data-idx="${idx}" data-src="${srcId}" style="display:grid; grid-template-columns: 1.05fr 2.6fr 0.95fr auto; gap:12px; align-items:start; padding:12px 14px; margin-bottom:10px;">
					<div>
						<strong>${escHtml(srcCat.name)}</strong>
						<br><small style="color:var(--nc-text-muted);">${srcCat.ancestor_path ? escHtml(srcCat.ancestor_path) + ' • ' : ''}${fmt(t.products_count, srcCat.count)}</small>
						<div style="margin-top:6px;">
							<span class="nc-row-count-badge" style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:var(--nc-olive-soft, #dde7d5); color:var(--nc-olive-text, #27391a);">Выбрано: ${targets.length} / ${catCap}</span>
						</div>
					</div>
					<div>
						<div class="nc-pills-toolbar">
							<div class="nc-row-search-box">
								<input type="text" class="nc-row-pill-filter" data-src="${srcId}" data-row="${idx}" value="${escHtml(rowQVal)}" placeholder="Поиск категории...">
								<button type="button" class="nc-row-search-clear" data-src="${srcId}" data-row="${idx}" title="Сбросить поиск" style="${rowQVal ? '' : 'display:none;'}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
							</div>
							${expandBtnHtml}
							<span class="nc-search-hint">Ctrl + клик — выбрать несколько</span>
						</div>
						<div class="nc-pills-wrap" data-row="${idx}">
							${pillsData.html}
						</div>
					</div>
					<div>
						<select class="nc-matrix-mode-select" data-row="${idx}" style="width:100%;">
							<option value="auto_smart" ${mode === 'auto_smart' ? 'selected' : ''}>${t.mode_auto_smart}</option>
							<option value="size_and_brand" ${mode === 'size_and_brand' ? 'selected' : ''}>${t.mode_strict_size}</option>
							<option value="any_in_cat" ${mode === 'any_in_cat' ? 'selected' : ''}>${t.mode_any_in_cat}</option>
						</select>
					</div>
					<button type="button" class="nc-btn-del nc-remove-matrix-row" data-row="${idx}" title="${t.remove_row}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
				</div>
			`);
		});

		$container.html(rowsHtml.join(''));
	}

	// Мгновенное точечное обновление одной строки матрицы (< 2мс вместо перерисовки всех 100+ строк)
	function updateSingleMatrixRow($row, idx) {
		const rule = currentMatrix[idx];
		if (!rule || !$row || !$row.length) return;
		const srcId = parseInt(rule.s, 10);
		const srcCat = allCategories.find(c => parseInt(c.id, 10) === srcId);
		if (!srcCat) return;

		const targets = Array.isArray(rule.t) ? rule.t.slice(0, catCap).map(Number) : [];
		const pillsData = buildRowPillsHtml(idx, srcCat, targets);
		const rowQVal = rowFilterMap[srcId] || '';

		$row.toggleClass('nc-row-edited', !!rule.userEdited);
		$row.find('.nc-row-count-badge').text(`Выбрано: ${targets.length} / ${catCap}`);
		$row.find('.nc-row-pill-filter').val(rowQVal);
		$row.find('.nc-row-search-clear').toggle(rowQVal.length > 0);
		$row.find('.nc-pills-wrap').html(pillsData.html);

		const $toolbar = $row.find('.nc-pills-toolbar');
		$toolbar.find('.nc-pill-expand-btn').remove();
		if (allCategories.length > 28 && !rowQVal) {
			const $hint = $toolbar.find('.nc-search-hint');
			if (pillsData.hiddenCount > 0) {
				const btn = `<button type="button" class="nc-pill-expand-btn" data-src="${srcId}" data-row="${idx}">+ Показать все (${pillsData.totalUnselected + targets.length})</button>`;
				$hint.length ? $hint.before(btn) : $toolbar.append(btn);
			} else if (rowExpandedMap[srcId]) {
				const btn = `<button type="button" class="nc-pill-expand-btn" data-src="${srcId}" data-row="${idx}">Свернуть неактивные</button>`;
				$hint.length ? $hint.before(btn) : $toolbar.append(btn);
			}
		}
	}

	$(document).on('input', '#nc-matrix-search', function () {
		$('#nc-matrix-search-clear').toggle(($(this).val() || '').length > 0);
		renderMatrixTable();
	});

	$(document).on('click', '#nc-matrix-search-clear', function () {
		$('#nc-matrix-search').val('').focus();
		$(this).hide();
		renderMatrixTable();
	});

	$(document).on('click', '.nc-row-search-clear', function () {
		const $btn = $(this);
		const $row = $btn.closest('.ai-matrix-row');
		const srcId = parseInt($btn.data('src'), 10);
		const idx = parseInt($btn.data('row'), 10);
		rowFilterMap[srcId] = '';
		updateSingleMatrixRow($row, idx);
		$row.find('.nc-row-pill-filter').focus();
	});

	$(document).on('keydown', '.nc-row-pill-filter', function (e) {
		if (e.key === 'Escape') {
			const $inp = $(this);
			const srcId = parseInt($inp.data('src'), 10);
			const idx = parseInt($inp.data('row'), 10);
			rowFilterMap[srcId] = '';
			updateSingleMatrixRow($inp.closest('.ai-matrix-row'), idx);
		}
	});

	$(document).on('click', '.nc-cat-pill', function (e) {
		const $pill = $(this);
		const $row = $pill.closest('.ai-matrix-row');
		const idx = parseInt($pill.data('row'), 10);
		const tid = parseInt($pill.data('tid'), 10);
		if (!currentMatrix[idx] || !tid) return;

		const srcId = parseInt(currentMatrix[idx].s, 10);
		const list = currentMatrix[idx].t.map(Number);
		const existsPos = list.indexOf(tid);
		if (existsPos >= 0) {
			list.splice(existsPos, 1);
			currentMatrix[idx].t = list;
			currentMatrix[idx].userEdited = true;
		} else {
			if (list.length >= catCap) {
				showAjaxNotice(`Достигнут лимит целевых категорий (${catCap} шт. на раздел). Снимите лишнюю кнопку.`, true);
				return;
			}
			if ($('#nc-global-target-field').val() === 'upsells' || srcId !== tid) {
				list.push(tid);
				currentMatrix[idx].t = list;
				currentMatrix[idx].userEdited = true;
			}
		}

		// С зажатым Ctrl / Cmd сохраняем поисковый запрос, чтобы можно было выбрать несколько чипсов подряд;
		// при обычном клике очищаем поиск строки (также всегда доступен крестик сброса).
		const keepSearch = !!(e.ctrlKey || e.metaKey);
		if (!keepSearch && srcId && rowFilterMap[srcId]) {
			rowFilterMap[srcId] = '';
		}
		updateSingleMatrixRow($row, idx);
	});

	$(document).on('click', '.nc-pill-expand-btn', function () {
		const $btn = $(this);
		const $row = $btn.closest('.ai-matrix-row');
		const srcId = parseInt($btn.data('src'), 10);
		const idx = parseInt($row.data('idx'), 10);
		rowExpandedMap[srcId] = !rowExpandedMap[srcId];
		updateSingleMatrixRow($row, idx);
	});

	$(document).on('input', '.nc-row-pill-filter', function () {
		const srcId = parseInt($(this).data('src'), 10);
		const idx = parseInt($(this).data('row'), 10);
		const val = $(this).val() || '';
		rowFilterMap[srcId] = val;
		$(this).siblings('.nc-row-search-clear').toggle(val.length > 0);

		const rule = currentMatrix[idx];
		const srcCat = allCategories.find(c => parseInt(c.id, 10) === srcId);
		if (rule && srcCat) {
			const targets = Array.isArray(rule.t) ? rule.t.slice(0, catCap).map(Number) : [];
			const pillsData = buildRowPillsHtml(idx, srcCat, targets);
			$(this).closest('.ai-matrix-row').find('.nc-pills-wrap').html(pillsData.html);
		}
	});

	$(document).on('click', '#nc-btn-matrix-fullscreen', function () {
		const $ed = $('#nc-step3-matrix-editor');
		const isFs = $ed.toggleClass('nc-matrix-fullscreen').hasClass('nc-matrix-fullscreen');
		$(this).text(isFs ? ' Свернуть (Esc)' : '⤢ На весь экран');
	});

	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $('#nc-step3-matrix-editor').hasClass('nc-matrix-fullscreen')) {
			$('#nc-step3-matrix-editor').removeClass('nc-matrix-fullscreen');
			$('#nc-btn-matrix-fullscreen').text('⤢ На весь экран');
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

	$(document).on('click', '#nc-btn-step3-stop', function () {
		stopMatrixAiRequested = true;
		$(this).prop('disabled', true).text('Останавливаем...');
	});

	function escHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function appendLiveChip(cat, status) {
		const $batch = $('#nc-ai-live-batch');
		let cls = 'nc-ai-chip-thinking';
		let icon = '•';
		if (status === 'accepted') {
			cls = 'nc-ai-chip-accepted';
			icon = '';
		} else if (status === 'rejected') {
			cls = 'nc-ai-chip-rejected';
			icon = '';
		}
		$batch.append(`<span class="nc-ai-chip ${cls}">${icon} ${escHtml(cat.name)}</span>`);
	}

	function appendLivePairLog(srcName, candName, isAccepted) {
		const $log = $('#nc-ai-live-log');
		const badge = isAccepted
			? `<span style="color:#059669; font-weight:700;"> Подходит в комплект</span>`
			: `<span style="color:#94a3b8;"> Не подходит</span>`;
		$log.prepend(`<div class="nc-ai-log-row"><strong>${escHtml(srcName)}</strong> ↔ ${escHtml(candName)} — ${badge}</div>`);
		const rows = $log.children('.nc-ai-log-row');
		if (rows.length > 40) {
			rows.slice(40).remove();
		}
	}

	// Универсальный стеммер/токенизатор (работает для русского и английского, без привязки к нише)
	function tokenizeUniversal(text) {
		const stop = new Set(['для', 'под', 'над', 'при', 'без', 'или', 'все', 'прочие', 'другие', 'товары', 'аксессуары', 'комплектующие', 'for', 'and', 'with', 'the', 'from']);
		const clean = String(text || '').toLowerCase().replace(/[^a-zа-яё0-9\s]/gi, ' ');
		return clean.split(/\s+/).filter(w => w.length >= 3 && !stop.has(w)).map(w => {
			if (w.length >= 7) return w.slice(0, -2);
			if (w.length >= 5) return w.slice(0, -1);
			return w;
		});
	}

	function trigrams(str) {
		const s = ' ' + String(str || '').toLowerCase().replace(/[^a-zа-яё0-9]/gi, ' ').replace(/\s+/g, ' ').trim() + ' ';
		const set = new Set();
		for (let i = 0; i <= s.length - 3; i++) {
			set.add(s.slice(i, i + 3));
		}
		return set;
	}

	function isReasoningModelId(modelId) {
		return /DeepSeek-R1|R1-Distill|QwQ|thinking/i.test(String(modelId || ''));
	}

	function stripThinkTags(raw) {
		let s = String(raw || '');
		// Удаляем завершённые блоки <think>...</think>
		s = s.replace(/<think>[\s\S]*?<\/think>/gi, '').trim();
		// Если <think> не успел закрыться из-за лимита токенов — обрезаем его
		if (/^<think>/i.test(s)) {
			s = s.replace(/^<think>[\s\S]*/i, '').trim();
		}
		return s;
	}

	// Сохранённые образы обучения (Step 3 категории + Step 4 атрибуты)
	let savedCatProfile = [];
	let savedAttrProfile = [];
	const userEditedAttrs = {};
	try {
		const rawCat = localStorage.getItem('nc_cat_training_profile_v3');
		if (rawCat) savedCatProfile = JSON.parse(rawCat) || [];
		const rawAttr = localStorage.getItem('nc_attr_training_profile_v3');
		if (rawAttr) savedAttrProfile = JSON.parse(rawAttr) || [];
	} catch (e) {}

	function updateTrainingBadges() {
		if (savedCatProfile.length > 0) {
			$('#nc-step3-profile-badge')
				.addClass('is-saved')
				.text(`Образ сохранён: ${savedCatProfile.length} этал.`);
			$('#nc-step3-sub1').removeClass('nc-substep-active').addClass('nc-substep-done');
			$('#nc-step3-sub2').addClass('nc-substep-active');
		}
		if (savedAttrProfile.length > 0) {
			$('#nc-step4-profile-badge')
				.addClass('is-saved')
				.text(`Образ сохранён: ${savedAttrProfile.length} этал.`);
			$('#nc-step4-sub1').removeClass('nc-substep-active').addClass('nc-substep-done');
			$('#nc-step4-sub2').addClass('nc-substep-active');
		}
	}
	setTimeout(updateTrainingBadges, 200);

	// Живое самообучение (Live Few-Shot): сначала берём сохранённый образ обучения, затем живые правки
	function collectUserFewShotExamples(excludeSrcId) {
		const seen = new Set();
		const out = [];
		const pushItem = (item) => {
			if (!item || !item.srcName || !Array.isArray(item.targets) || item.targets.length === 0) return;
			if (excludeSrcId && parseInt(item.srcId || 0, 10) === excludeSrcId) return;
			if (seen.has(item.srcName)) return;
			seen.add(item.srcName);
			out.push(item);
		};

		if (Array.isArray(savedCatProfile)) {
			savedCatProfile.forEach(pushItem);
		}

		const edited = [];
		const regular = [];
		currentMatrix.forEach(rule => {
			const sid = parseInt(rule.s, 10);
			if (!sid || sid === excludeSrcId) return;
			const targets = Array.isArray(rule.t) ? rule.t.map(Number).filter(Boolean) : [];
			if (targets.length === 0) return;
			const sCat = allCategories.find(c => parseInt(c.id, 10) === sid);
			if (!sCat) return;
			const tNames = targets
				.slice(0, 5)
				.map(tid => {
					const tc = allCategories.find(c => parseInt(c.id, 10) === tid);
					return tc ? tc.name : null;
				})
				.filter(Boolean);
			if (tNames.length === 0) return;
			const item = { srcId: sid, srcName: sCat.name, targets: tNames, edited: !!rule.userEdited };
			if (rule.userEdited) {
				edited.push(item);
			} else if (tNames.length >= 2) {
				regular.push(item);
			}
		});
		edited.forEach(pushItem);
		regular.forEach(pushItem);
		return out.slice(0, 4);
	}

	// Шаг А (Схема 1): универсальный few-shot запрос + самообучение по правкам пользователя
	async function brainstormKitIdeas(srcCat, goalHint, learnedExamples) {
		if (typeof llmEngine.resetChat === 'function') {
			await llmEngine.resetChat();
		}
		const isR1 = isReasoningModelId(loadedModelId);
		const srcPath = srcCat.ancestor_path ? ` (раздел: ${srcCat.ancestor_path})` : '';
		let examplesBlock = '';
		if (Array.isArray(learnedExamples) && learnedExamples.length > 0) {
			examplesBlock = `Эталонные примеры комплектов ИМЕННО ЭТОГО магазина (обязательно следуй этой же логике):\n\n`;
			learnedExamples.forEach((ex, i) => {
				examplesBlock += `Пример ${i + 1}:\nТовар: «${ex.srcName}»\nКомплект: ${ex.targets.join(', ')}\n\n`;
			});
		} else {
			examplesBlock = `Примеры правильного подбора комплекта (что докупают вместе с товаром для его установки, подключения и полноценного использования):\n\n`
				+ `Пример 1:\nТовар: «Ноутбук»\nКомплект: мышь, сумка для ноутбука, зарядное устройство, коврик для мыши, охлаждающая подставка, USB-хаб\n\n`
				+ `Пример 2:\nТовар: «Кровать двуспальная»\nКомплект: матрас, наматрасник, подушки, постельное бельё, прикроватная тумба, ортопедическое основание\n\n`;
		}
		const prompt = examplesBlock
			+ `Теперь выполни то же самое для товара ниже. Назови 6-10 ДРУГИХ категорий товаров на русском языке, которые идут В ОДИН КОМПЛЕКТ с этим товаром для установки и совместного использования.\n`
			+ `Используй только реальные категории товаров интернет-магазина. Исключи прямые аналоги того же товара и товары для других помещений.\n\n`
			+ `Товар: «${srcCat.name}»${srcPath}\n`
			+ `Комплект (только названия через запятую):`;

		const reply = await llmEngine.chat.completions.create({
			messages: [
				{ role: 'system', content: 'Ты опытный инженер-консультант и мерчандайзер интернет-магазина. Отвечай строго на русском языке, только списком комплектующих и парных товаров через запятую.' },
				{ role: 'user', content: prompt }
			],
			temperature: 0.15,
			max_tokens: isR1 ? 450 : 110
		});

		const rawText = (reply && reply.choices && reply.choices[0] && reply.choices[0].message)
			? String(reply.choices[0].message.content || '').trim()
			: '';
		const text = stripThinkTags(rawText).replace(/^Комплект\s*:\s*/i, '');

		// Отсекаем случайные ложные отказы (например, Llama 3.1: «Я не могу помочь вам с этой задачей»)
		if (/(?:не могу помочь|не могу выполнить|я не могу|к сожалению|извините|cannot help|i cannot|i'm sorry|as an ai)/i.test(text)) {
			return [];
		}

		const ideas = text
			.replace(/[\r\n]+/g, ', ')
			.split(/[,;•]+/)
			.map(s => s.replace(/^\d+[.)\-\s]+/, '').replace(/^[\-*•\s]+/, '').trim())
			.filter(s => s.length >= 3 && s.length <= 60 && !/<\/?think>/i.test(s))
			.slice(0, 12);

		return ideas;
	}

	// Универсальное извлечение «главного слова» (до предлогов для/под/на/с/из/к/for/with) — 100% без привязки к нише.
	// Позволяет строго отсекать прямые аналоги в Кросс-селлах:
	//   «Смесители для раковины» vs «Смесители для ванны» -> оба имеют главное слово «смесител» -> АНАЛОГ (отсечь!)
	//   «Смесители для раковины» vs «Раковины накладные» -> «смесител» vs «раковин» -> РАЗНЫЕ типы (допустить!)
	//   «Акриловые ванны» vs «Смесители для ванны» -> «ванн» vs «смесител» -> РАЗНЫЕ типы (допустить!)
	//   «Мойки из искусственного камня» vs «Кухонные мойки» -> оба «мойк» -> АНАЛОГ (отсечь!)
	//   «Мойки из искусственного камня» vs «Сифон для кухонной мойки» -> «мойк» vs «сифон» -> РАЗНЫЕ типы (допустить!)
	function extractHeadStems(name) {
		const raw = String(name || '').toLowerCase().replace(/[^a-zа-яё0-9\s\-]/gi, ' ').trim();
		const beforePrep = raw.split(/\b(?:для|под|над|при|без|из|со|на|к|с|в|for|with|of|to|on|in)\b/i)[0] || raw;
		// В JS \b не работает с кириллицей, поэтому режем по явным пробелам вокруг предлогов
		const tokens = raw.split(/\s+/).filter(Boolean);
		const preps = new Set(['для', 'под', 'над', 'при', 'без', 'из', 'со', 'на', 'к', 'с', 'в', 'во', 'от', 'for', 'with', 'of', 'to', 'on', 'in']);
		const headWords = [];
		for (let i = 0; i < tokens.length; i++) {
			if (i > 0 && preps.has(tokens[i])) break;
			if (!preps.has(tokens[i]) && tokens[i].length >= 3) {
				headWords.push(tokens[i]);
			}
		}
		const source = headWords.length ? headWords.join(' ') : beforePrep;
		return tokenizeUniversal(source).filter(st => st.length >= 4);
	}

	function isDirectSubstituteUniversal(srcCat, candCat) {
		const srcId = parseInt(srcCat.id, 10);
		const candId = parseInt(candCat.id, 10);
		if (srcId === candId) return true;

		// Если одна категория — прямой родитель/потомок другой (например, «Кухонные мойки» и «Мойки из камня»)
		if (parseInt(srcCat.parent_id || 0, 10) === candId || parseInt(candCat.parent_id || 0, 10) === srcId) {
			return true;
		}

		const srcHeads = extractHeadStems(srcCat.name);
		const candHeads = extractHeadStems(candCat.name);

		// Совпадение главного слова до предлога (например, «смесител» == «смесител», «мойк» == «мойк», «кроссовк» == «кроссовк»)
		for (let i = 0; i < srcHeads.length; i++) {
			const sh = srcHeads[i];
			for (let j = 0; j < candHeads.length; j++) {
				const ch = candHeads[j];
				if (sh === ch || (sh.length >= 5 && ch.length >= 5 && (sh.startsWith(ch.slice(0, 5)) || ch.startsWith(sh.slice(0, 5))))) {
					return true;
				}
			}
		}

		// Если обе категории лежат в одном корневом разделе и обе содержат его главное слово
		// (например, раздел «Смесители»: «Смесители для раковины» и «Универсальные смесители» / «Краны»)
		const srcRoot = parseInt(srcCat.root_parent_id || 0, 10);
		const candRoot = parseInt(candCat.root_parent_id || 0, 10);
		if (srcRoot > 0 && srcRoot === candRoot && srcCat.root_parent_name) {
			const rootHeads = extractHeadStems(srcCat.root_parent_name);
			const srcMatchesRoot = rootHeads.some(rh => srcHeads.some(sh => sh.startsWith(rh.slice(0, 4)) || rh.startsWith(sh.slice(0, 4))));
			const candMatchesRoot = rootHeads.some(rh => candHeads.some(ch => ch.startsWith(rh.slice(0, 4)) || rh.startsWith(ch.slice(0, 4))));
			if (srcMatchesRoot && candMatchesRoot) {
				return true;
			}
		}

		return false;
	}

	// Шаг Б (Схема 1): универсальный отбор топ-20 реальных категорий по идеям комплекта + совпадению целевого слова (без хардкода ниши)
	function selectTopCandidatesByKit(srcCat, kitIdeas, pool, scope) {
		const srcId = parseInt(srcCat.id, 10);
		const srcRoot = parseInt(srcCat.root_parent_id || srcCat.parent_id || 0, 10);
		const srcWords = (srcCat.name || '').toLowerCase().trim().split(/\s+/).filter(Boolean);
		const srcFirstWord = srcWords[0] || '';

		// Универсальные слова-модификаторы назначения из названия (например, «кухн» из «Смесители для кухни»,
		// «ванн» из «Акриловые ванны», «ноутбук» из «Чехлы для ноутбуков»)
		const srcStemsAll = tokenizeUniversal(srcCat.name);
		const srcFirstStem = tokenizeUniversal(srcFirstWord)[0] || '';
		const srcModifierStems = srcStemsAll.filter(st => st !== srcFirstStem && st.length >= 4);

		const ideaStems = new Set();
		const ideaTrigramsList = [];
		kitIdeas.forEach(idea => {
			tokenizeUniversal(idea).forEach(st => ideaStems.add(st));
			ideaTrigramsList.push(trigrams(idea));
		});

		const candidates = pool.filter(c => parseInt(c.id, 10) !== srcId && !isDirectSubstituteUniversal(srcCat, c));
		const scored = candidates.map(c => {
			const cText = `${c.name} ${c.ancestor_path || ''}`;
			const cStems = tokenizeUniversal(cText);
			const cTri = trigrams(c.name);
			const cRoot = parseInt(c.root_parent_id || c.parent_id || 0, 10);
			const cFirstWord = (c.name || '').toLowerCase().trim().split(/\s+/)[0] || '';
			const isSameFirstWord = (srcFirstWord.length >= 4 && srcFirstWord === cFirstWord);

			let score = 0;

			// 1. Совпадение стемов с идеями комплекта от ИИ
			cStems.forEach(st => {
				if (ideaStems.has(st)) {
					score += 24;
				} else {
					for (const ist of ideaStems) {
						if (ist.length >= 4 && st.length >= 4 && (st.startsWith(ist) || ist.startsWith(st))) {
							score += 15;
							break;
						}
					}
				}
			});

			// 2. Универсальное совпадение целевого объекта/назначения (например, «кухн» -> «Кухонные мойки», «Кухня»)
			// Работает для любой ниши и НЕ бустит прямые аналоги с тем же первым словом
			if (!isSameFirstWord && srcModifierStems.length > 0) {
				srcModifierStems.forEach(mst => {
					const matched = cStems.some(cst => cst.length >= 4 && (cst.startsWith(mst.slice(0, 4)) || mst.startsWith(cst.slice(0, 4))));
					if (matched) {
						score += 28;
					}
				});
			}

			// 3. Максимальное триграммное сходство с любой из идей комплекта
			let bestTri = 0;
			ideaTrigramsList.forEach(it => {
				let inter = 0;
				it.forEach(g => { if (cTri.has(g)) inter++; });
				const sim = inter / Math.max(1, Math.sqrt(it.size * cTri.size));
				if (sim > bestTri) bestTri = sim;
			});
			score += bestTri * 42;

			// 4. Небольшой универсальный бонус крупным категориям и другим разделам
			score += Math.log10((c.count || 1) + 1) * 2.5;
			if (scope === 'subcategories' && srcRoot > 0 && cRoot !== srcRoot) {
				score += 4;
			}
			// Понижаем прямые однословные аналоги
			if (isSameFirstWord) {
				score -= 26;
			}

			return { cat: c, score };
		});

		scored.sort((a, b) => b.score - a.score);
		return scored.slice(0, 20).map(x => x.cat);
	}

	// Шаг В (Схема 1): точечная проверка 1-на-1 с поддержкой обычных и R1-моделей (<think>)
	async function verifyOneOnOne(srcCat, candCat, learnedExamples) {
		if (typeof llmEngine.resetChat === 'function') {
			await llmEngine.resetChat();
		}

		const isR1 = isReasoningModelId(loadedModelId);
		const srcPath = srcCat.ancestor_path ? ` (раздел: ${srcCat.ancestor_path})` : '';
		const candPath = candCat.ancestor_path ? ` (раздел: ${candCat.ancestor_path})` : '';

		let learnedHint = '';
		if (Array.isArray(learnedExamples) && learnedExamples.length > 0) {
			const exStr = learnedExamples.slice(0, 3).map(ex => `«${ex.srcName}» -> [${ex.targets.slice(0, 4).join(', ')}]`).join('; ');
			learnedHint = `Одобренные владельцем магазина примеры правильных комплектов: ${exStr}.\n`;
		}

		const prompt = learnedHint + `Покупатель покупает товар из категории «${srcCat.name}»${srcPath}.\n`
			+ `Логично ли предложить ему докупить В ОДНОМ КОМПЛЕКТЕ товар из категории «${candCat.name}»${candPath}?\n`
			+ `Ответь ДА, если эти товары реально покупают вместе в комплект (даже из разных разделов). Ответь НЕТ, если это аналог/замена того же товара или товар для совсем другого назначения/комнаты.\n`
			+ `Ответь ТОЛЬКО одним словом: ДА или НЕТ.`;

		const reply = await llmEngine.chat.completions.create({
			messages: [
				{ role: 'system', content: 'Ты опытный мерчандайзер интернет-магазина. Отвечай строго одним словом на русском: ДА или НЕТ.' },
				{ role: 'user', content: prompt }
			],
			temperature: 0.05,
			max_tokens: isR1 ? 260 : 12
		});

		const rawAns = (reply && reply.choices && reply.choices[0] && reply.choices[0].message)
			? String(reply.choices[0].message.content || '').trim()
			: '';
		const cleanAns = stripThinkTags(rawAns).replace(/[*_`"«»]/g, '').trim().toUpperCase();
		const lastLine = cleanAns.split(/\r?\n/).map(s => s.trim()).filter(Boolean).pop() || '';

		// ВАЖНО: в JS \b не работает с кириллицей, поэтому используем явные границы!
		const hasYes = /(?:^|[\s.,!?;:\-—])(ДА|YES)(?:$|[\s.,!?;:\-—])/.test(lastLine);
		const hasNo  = /(?:^|[\s.,!?;:\-—])(НЕТ|NO)(?:$|[\s.,!?;:\-—])/.test(lastLine);
		if (hasYes && !hasNo) {
			return true;
		}
		if (hasYes && hasNo) {
			return /^(ДА|YES)(?:$|[\s.,!?;:\-—])/.test(lastLine);
		}
		return false;
	}

	function cosineSim(a, b) {
		let dot = 0, na = 0, nb = 0;
		for (let i = 0; i < a.length; i++) {
			dot += a[i] * b[i];
			na += a[i] * a[i];
			nb += b[i] * b[i];
		}
		return dot / (Math.sqrt(na) * Math.sqrt(nb) || 1);
	}

	async function runMatrixGeneration(isResume, testLimit) {
		const $btn = $('#nc-btn-step3-generate');
		const $resumeBtn = $('#nc-btn-step3-resume');
		const $stopBtn = $('#nc-btn-step3-stop');
		const $livePanel = $('#nc-ai-live-panel');
		const $liveIdeas = $('#nc-ai-live-ideas');
		stopMatrixAiRequested = false;

		$btn.prop('disabled', true);
		$resumeBtn.hide();
		$('#nc-step3-matrix-progress-wrap').show();

		const scope = $('input[name="nc_matrix_scope"]:checked').val() || currentMatrixScope || 'subcategories';
		currentMatrixScope = scope;

		try {
			if (!isResume) {
				$('#nc-step3-matrix-progress').css('width', '2%');
				$('#nc-step3-matrix-status').text(t.analyzing_matrix);
				aiResumeIndex = 0;
				$('#nc-ai-live-log').empty();
				$('#nc-ai-live-batch').empty();
				$liveIdeas.hide().empty();
				await reloadCategoriesForScope(scope, false);
			}

			if (!allCategories.length) {
				$('#nc-step3-matrix-status').text(' Категории для выбранного уровня не найдены.');
				$btn.prop('disabled', false);
				return;
			}

			const targetField = ($('#nc-global-target-field').val() === 'upsells' || $('input[name="pro_target_type"]:checked').val() === 'upsells')
				? 'upsells'
				: 'crosssells';
			const goalHint = 'кросс-селлы (комплектующие и сопутствующие товары из ДРУГИХ категорий в комплект)';

			// РЕЖИМ АПСЕЙЛЫ («То же самое, но дороже»): каждая категория связывается сама с собой,
			// а на Шаге №5 движок подбирает товары из ТОЙ ЖЕ категории строго дороже (+5%..+150%)
			if (targetField === 'upsells') {
				$livePanel.hide();
				currentMatrix = allCategories.map(c => ({
					s: parseInt(c.id, 10),
					t: [parseInt(c.id, 10)],
					mode: 'auto_smart'
				}));
				$('#nc-step3-matrix-progress').css('width', '100%');
				$('#nc-step3-matrix-status').html(` <strong>Режим Апсейлов («то же самое, но дороже»):</strong> сформировано <strong>${currentMatrix.length}</strong> правил по своим категориям. На Шаге №5 будут подобраны более дорогие модели (+5%…+150%) из той же категории.`);
				$('#nc-step3-matrix-editor').show();
				renderMatrixTable();
				$btn.prop('disabled', false);
				return;
			}

			// =========================================================================
			// СХЕМА 1: WebGPU ИИ (ИИ придумывает комплект -> Топ-18 -> Проверка 1-на-1)
			// =========================================================================
			if (workMode === 'gpu' && llmEngine && allCategories.length > 0) {
				$stopBtn.prop('disabled', false).text('Остановить ИИ').show();
				$livePanel.show();
				$('#nc-step3-matrix-editor').show();
				if (!isResume) {
					currentMatrix = [];
				}

				const maxPick = catCap;
				const totalCats = allCategories.length;
				const endIdx = (testLimit && testLimit > 0) ? Math.min(totalCats, aiResumeIndex + testLimit) : totalCats;
				$livePanel.addClass('nc-thinking-active');
				$('#nc-ai-live-stage').text(testLimit ? `ТЕСТ ${testLimit} КАТЕГОРИЙ · ОБУЧЕНИЕ ИИ` : `СХЕМА 1 · КОМПЛЕКТ + 1-НА-1 (ДО ${maxPick})`);

				for (let i = aiResumeIndex; i < endIdx; i++) {
					if (stopMatrixAiRequested) {
						aiResumeIndex = i;
						break;
					}

					const src = allCategories[i];
					const srcId = parseInt(src.id, 10);
					const pct = Math.min(99, Math.max(2, Math.round(((i + 1) / totalCats) * 100)));
					$('#nc-step3-matrix-progress').css('width', pct + '%');
					$('#nc-step3-matrix-status').html(` <strong>Категория ${i + 1} / ${totalCats}:</strong> «${escHtml(src.full_name || src.name)}»`);
					$('#nc-ai-live-batch').empty();
					$liveIdeas.show().html(`<span class="nc-radar-dot"></span> Думаю, что вообще покупают в комплекте с <strong>«${escHtml(src.name)}»</strong>...`);
					$('#nc-ai-live-current').html(`<span class="nc-radar-dot"></span> Формирую образ комплекта для «${escHtml(src.name)}»...`);

					const learnedExamples = collectUserFewShotExamples(srcId);
					if (learnedExamples.length > 0) {
						$('#nc-ai-live-learned').show().text(`Самообучение активно · эталонов: ${learnedExamples.length}`);
					} else {
						$('#nc-ai-live-learned').hide();
					}

					let kitIdeas = [];
					try {
						kitIdeas = await brainstormKitIdeas(src, goalHint, learnedExamples);
					} catch (e) {
						console.warn('[NeuroCross Brainstorm Error]', src.name, e);
					}

					if (stopMatrixAiRequested) {
						aiResumeIndex = i;
						break;
					}

					if (kitIdeas.length > 0) {
						$liveIdeas.show().html(` <strong>ИИ придумал комплект для «${escHtml(src.name)}»:</strong> ${escHtml(kitIdeas.join(', '))}`);
					} else {
						$liveIdeas.hide();
					}

					const topCandidates = selectTopCandidatesByKit(src, kitIdeas, allCategories, scope);
					const chosenSet = new Set();

					for (let k = 0; k < topCandidates.length; k++) {
						if (stopMatrixAiRequested) break;
						if (chosenSet.size >= maxPick) break;

						const cand = topCandidates[k];
						const candId = parseInt(cand.id, 10);

						$('#nc-ai-live-stats').text(`Категория ${i + 1}/${totalCats} · Проверка ${k + 1}/${topCandidates.length} · Найдено: ${chosenSet.size}/${maxPick}`);
						$('#nc-ai-live-current').html(`<span class="nc-radar-dot"></span> Думаю (1-на-1): <strong>«${escHtml(src.name)}»</strong> ↔ <strong>«${escHtml(cand.full_name || cand.name)}»</strong>...`);

						let isOk = false;
						try {
							isOk = await verifyOneOnOne(src, cand, learnedExamples);
						} catch (e) {
							console.warn('[NeuroCross 1-on-1 Error]', src.name, cand.name, e);
						}

						if (isOk) {
							chosenSet.add(candId);
							appendLiveChip(cand, 'accepted');
						} else {
							appendLiveChip(cand, 'rejected');
						}
						appendLivePairLog(src.name, cand.name, isOk);

						await new Promise(r => setTimeout(r, 60));
					}

					if (stopMatrixAiRequested) {
						aiResumeIndex = i;
						break;
					}

					// Добавляем строку в матрицу (даже если 0 — чтобы пользователь мог 1 кликом включить зелёные кнопки)
					const chosenArr = Array.from(chosenSet);
					const existingIdx = currentMatrix.findIndex(r => parseInt(r.s, 10) === srcId);
					if (existingIdx >= 0) {
						currentMatrix[existingIdx] = { s: srcId, t: chosenArr, mode: 'auto_smart' };
					} else {
						currentMatrix.push({ s: srcId, t: chosenArr, mode: 'auto_smart' });
					}
					renderMatrixTable();
					aiResumeIndex = i + 1;
				}

				$stopBtn.hide();
				$livePanel.removeClass('nc-thinking-active');
				if (stopMatrixAiRequested) {
					$('#nc-step3-matrix-status').html(`Остановлено на категории ${aiResumeIndex + 1} из ${allCategories.length}. Обработано: <strong>${currentMatrix.length}</strong>. Подправьте 2–3 строки и нажмите «Продолжить с обучением по правкам».`);
					if (aiResumeIndex < allCategories.length) {
						$resumeBtn.show();
					}
				} else if (testLimit && aiResumeIndex < allCategories.length) {
					$('#nc-step3-matrix-status').html(`<strong>Тест ${testLimit} категорий завершён!</strong> Подправьте зелёные кнопки в 2–3 строках ниже и нажмите <strong>«Продолжить с обучением по правкам»</strong> — ИИ подхватит вашу логику для остальных ${allCategories.length - aiResumeIndex} категорий.`);
					$('#nc-ai-live-current').html(`Тестовый прогон (${currentMatrix.length} категорий) готов. Отредактируйте нужные строки — они станут эталонами для ИИ.`);
					$resumeBtn.show();
				} else {
					aiResumeIndex = 0;
					$('#nc-step3-matrix-progress').css('width', '100%');
					$('#nc-step3-matrix-status').html(fmt(t.matrix_generated, currentMatrix.length));
					$('#nc-ai-live-current').html(`Анализ завершён! Проверьте и при необходимости подправьте зелёные кнопки категорий ниже.`);
				}
				renderMatrixTable();

			// =========================================================================
			// СХЕМА 3: Лёгкий Семантический ИИ в браузере (для слабых ПК без GPU)
			// =========================================================================
			} else if (workMode === 'embed' && embedExtractor && allCategories.length > 0) {
				$stopBtn.prop('disabled', false).text('Остановить ИИ').show();
				$livePanel.show();
				$liveIdeas.hide();
				$('#nc-step3-matrix-editor').show();
				$('#nc-ai-live-stage').text(' СХЕМА 3 · ЛЁГКИЙ СЕМАНТИЧЕСКИЙ ИИ (ДЛЯ СЛАБЫХ ПК, БЕЗ GPU)');

				const totalCats = allCategories.length;
				const vectors = {};

				for (let i = 0; i < totalCats; i++) {
					if (stopMatrixAiRequested) break;
					const c = allCategories[i];
					const pct = Math.max(3, Math.round(((i + 1) / totalCats) * 70));
					$('#nc-step3-matrix-progress').css('width', pct + '%');
					$('#nc-step3-matrix-status').html(` Векторизация смысла категорий: ${i + 1} / ${totalCats}...`);
					$('#nc-ai-live-current').html(`<span class="nc-radar-dot"></span> Анализирую смысл категории: <strong>«${escHtml(c.full_name || c.name)}»</strong>`);
					$('#nc-ai-live-stats').text(`Векторов: ${i + 1} / ${totalCats}`);

					const text = c.ancestor_path ? `${c.name} (${c.ancestor_path})` : c.name;
					const out = await embedExtractor(text, { pooling: 'mean', normalize: true });
					vectors[parseInt(c.id, 10)] = Array.from(out.data);
					if (i % 5 === 0) await new Promise(r => setTimeout(r, 15));
				}

				if (!stopMatrixAiRequested) {
					currentMatrix = [];
					const maxPick = Math.min(catCap, 6);

					for (let i = 0; i < totalCats; i++) {
						const src = allCategories[i];
						const srcId = parseInt(src.id, 10);
						const srcVec = vectors[srcId];
						const srcRoot = parseInt(src.root_parent_id || src.parent_id || 0, 10);
						const srcFirst = (src.name || '').toLowerCase().trim().split(/\s+/)[0] || '';
						if (!srcVec) continue;

						const scored = [];
						for (let j = 0; j < totalCats; j++) {
							if (i === j) continue;
							const cand = allCategories[j];
							if (isDirectSubstituteUniversal(src, cand)) continue;
							const cid = parseInt(cand.id, 10);
							const cVec = vectors[cid];
							if (!cVec) continue;

							let sim = cosineSim(srcVec, cVec);
							const cRoot = parseInt(cand.root_parent_id || cand.parent_id || 0, 10);
							const cFirst = (cand.name || '').toLowerCase().trim().split(/\s+/)[0] || '';

							// Штраф за прямые аналоги (одинаковое первое слово), бонус за соседние разделы
							if (srcFirst.length >= 4 && srcFirst === cFirst) {
								sim -= 0.16;
							} else if (scope === 'subcategories' && srcRoot > 0 && cRoot !== srcRoot) {
								sim += 0.04;
							}
							if (sim >= 0.42) {
								scored.push({ id: cid, sim });
							}
						}
						scored.sort((a, b) => b.sim - a.sim);
						const chosenArr = scored.slice(0, maxPick).map(x => x.id);
						currentMatrix.push({ s: srcId, t: chosenArr, mode: 'auto_smart' });
					}

					$('#nc-step3-matrix-progress').css('width', '100%');
					$('#nc-step3-matrix-status').html(fmt(t.matrix_generated, currentMatrix.length));
					$('#nc-ai-live-current').html(` Семантический подбор завершён! Подправьте зелёные кнопки при необходимости.`);
					renderMatrixTable();
				}
				$stopBtn.hide();

			// =========================================================================
			// ВАРИАНТ В: Серверный режим (без WebGPU и без браузерных моделей)
			// =========================================================================
			} else {
				$livePanel.hide();
				const baseRes = await $.post(NeuroCrossData.ajax_url, {
					action: 'nc_auto_generate_matrix',
					nonce: NeuroCrossData.nonce,
					scope: scope
				});
				const fallbackMap = {};
				if (baseRes && baseRes.success && Array.isArray(baseRes.data.matrix)) {
					baseRes.data.matrix.forEach(r => {
						fallbackMap[parseInt(r.s, 10)] = (r.t || []).slice(0, catCap).map(Number);
					});
				}
				const finalMatrix = [];
				Object.keys(fallbackMap).forEach(sKey => {
					const s = parseInt(sKey, 10);
					const targets = (fallbackMap[s] || []).slice(0, catCap);
					if (targets.length > 0) {
						finalMatrix.push({ s: s, t: targets, mode: 'auto_smart' });
					}
				});
				currentMatrix = finalMatrix;
				$('#nc-step3-matrix-progress').css('width', '100%');
				$('#nc-step3-matrix-status').html(fmt(t.matrix_generated, finalMatrix.length));
				$('#nc-step3-matrix-editor').show();
				renderMatrixTable();
			}
		} catch (e) {
			$('#nc-btn-step3-stop').hide();
			$('#nc-step3-matrix-status').text(fmt(t.matrix_gen_error, e.message));
			showAjaxNotice(fmt(t.matrix_gen_error, e.message), true);
		}
		$btn.prop('disabled', false);
	}

	$(document).on('click', '#nc-btn-step3-test10', function () {
		$('#nc-step3-sub1').addClass('nc-substep-active');
		runMatrixGeneration(false, 10);
	});

	$(document).on('click', '#nc-btn-step3-save-profile', function () {
		const collected = [];
		currentMatrix.forEach(rule => {
			const sid = parseInt(rule.s, 10);
			const targets = Array.isArray(rule.t) ? rule.t.map(Number).filter(Boolean) : [];
			if (!sid || targets.length === 0) return;
			const sCat = allCategories.find(c => parseInt(c.id, 10) === sid);
			if (!sCat) return;
			const tNames = targets.slice(0, 5).map(tid => {
				const tc = allCategories.find(c => parseInt(c.id, 10) === tid);
				return tc ? tc.name : null;
			}).filter(Boolean);
			if (tNames.length === 0) return;
			collected.push({ srcId: sid, srcName: sCat.name, targets: tNames, edited: !!rule.userEdited });
		});
		collected.sort((a, b) => (b.edited ? 1 : 0) - (a.edited ? 1 : 0));
		const snap = collected.slice(0, 4);
		if (snap.length === 0) {
			showAjaxNotice('Сначала запустите обучение на 10 категориях (или выберите связи в таблице), чтобы сохранить образ обучения.', true);
			return;
		}
		savedCatProfile = snap;
		try { localStorage.setItem('nc_cat_training_profile_v3', JSON.stringify(savedCatProfile)); } catch (e) {}
		updateTrainingBadges();
		showAjaxNotice(`Образ обучения сохранён (${savedCatProfile.length} этал.). Теперь запускайте связку на подшаге 3.2!`);
	});

	$(document).on('click', '#nc-btn-step3-skip-train', function () {
		$('#nc-step3-sub1').removeClass('nc-substep-active');
		$('#nc-step3-sub2').addClass('nc-substep-active');
		$('#nc-step3-run-badge').text('Обучение пропущено — можно запускать');
	});

	$(document).on('click', '#nc-btn-step3-generate', function () {
		runMatrixGeneration(false, 0);
	});

	$(document).on('click', '#nc-btn-step3-resume', function () {
		runMatrixGeneration(true, 0);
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
			scope: currentMatrixScope,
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
		if (storeAttributes.length === 0) {
			$container.html(`<div class="nc-glass-alert nc-alert-warning">${t.no_global_attrs}</div>`);
			return;
		}
		const roles = [
			{ k: 'strict_size', lbl: 'Размер' },
			{ k: 'boost_brand', lbl: 'Бренд' },
			{ k: 'style',       lbl: 'Стиль' },
			{ k: 'material',    lbl: 'Материал' },
			{ k: 'ignore',      lbl: 'Игнор' }
		];
		const html = [];
		storeAttributes.slice(0, attrCap).forEach(attr => {
			const role = currentAttrRules[attr.tax] || attr.default_role || 'style';
			const segs = roles.map(r => `<button type="button" class="nc-role-seg ${role === r.k ? 'is-on' : ''}" data-tax="${escHtml(attr.tax)}" data-role="${r.k}">${r.lbl}</button>`).join('');
			html.push(`
				<div class="nc-attr-row ${userEditedAttrs[attr.tax] ? 'nc-row-edited' : ''}">
					<div class="nc-attr-info">
						<strong>${escHtml(attr.label)}</strong> <code>pa_${escHtml(attr.tax)}</code>
						<small>${fmt(t.attr_records_count, attr.total_count)}</small>
					</div>
					<div class="nc-attr-samples">${escHtml(attr.samples || '—')}</div>
					<div class="nc-role-seg-group">${segs}</div>
				</div>
			`);
		});
		$container.html(html.join(''));
	}

	$(document).on('click', '.nc-role-seg', function () {
		const $btn = $(this);
		const tax  = $btn.data('tax');
		const role = $btn.data('role');
		if (!tax || !role) return;
		currentAttrRules[tax] = role;
		userEditedAttrs[tax] = true;
		$btn.siblings('.nc-role-seg').removeClass('is-on');
		$btn.addClass('is-on');
		$btn.closest('.nc-attr-row').addClass('nc-row-edited');
	});

	$(document).on('change', '.nc-attr-role-select', function () {
		const tax = $(this).data('tax');
		currentAttrRules[tax] = $(this).val();
		userEditedAttrs[tax] = true;
		$(this).closest('.ai-matrix-row').addClass('nc-row-edited');
	});

	async function runStep4Analysis(trainLimit) {
		const isTrain = (typeof trainLimit === 'number' && trainLimit > 0);
		const $btns = $('#nc-btn-step4-train, #nc-btn-step4-analyze');
		$btns.prop('disabled', true);
		$('#nc-step4-attrs-progress-wrap').show();
		$('#nc-step4-attrs-progress').css('width', '20%');
		$('#nc-step4-attrs-status').text(isTrain ? `Обучение ИИ: разбираю первые ${trainLimit} характеристик...` : t.analyzing_attrs);

		try {
			const res = await $.post(NeuroCrossData.ajax_url, {
				action: 'nc_get_attributes_for_ai',
				nonce: NeuroCrossData.nonce
			});

			if (res && res.success) {
				const allFetched = Array.isArray(res.data.attributes) ? res.data.attributes.slice(0, attrCap) : [];
				storeAttributes = isTrain ? allFetched.slice(0, trainLimit) : allFetched;
				const totalFound = Number(res.data.total_found || allFetched.length);

				if (!isPro && totalFound > attrCap) {
					$('#nc-step4-attrs-limit-notice')
						.addClass('nc-glass-alert nc-alert-info')
						.html(fmt(t.free_attr_limit_msg, attrCap, totalFound) + ` <a href="#tab-pro" class="nc-go-pro-tab" style="color:#10b981; font-weight:700;">PRO </a>`)
						.show();
				}

				storeAttributes.forEach(a => {
					if (!currentAttrRules[a.tax]) {
						currentAttrRules[a.tax] = a.default_role;
					}
				});

				// Подставляем сохранённый образ обучения атрибутов в промпт
				let fewShotAttrHint = '';
				if (!isTrain && Array.isArray(savedAttrProfile) && savedAttrProfile.length > 0) {
					const exLines = savedAttrProfile.slice(0, 6).map(x => `"${x.label}" => "${x.role}"`).join(', ');
					fewShotAttrHint = `\nStore owner calibration examples (follow this exact logic): ${exLines}\n`;
				}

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
						const prompt = `Product attributes:\n${lines}${fewShotAttrHint}\nAssign each key a role: "strict_size" (dimensions/compatibility/numbers), "boost_brand" (brand/series/collection), "style" (color/design/finish), "material" (material/composition/surface), or "ignore" (service/non-matching). Output ONLY JSON object: {"key":"role"}`;

						const reply = await llmEngine.chat.completions.create({
							messages: [
								{ role: 'system', content: 'Return only a valid JSON object mapping attribute keys to roles: strict_size, boost_brand, style, material, or ignore.' },
								{ role: 'user', content: prompt }
							],
							temperature: 0.1,
							max_tokens: 140
						});

						const aiText = (reply.choices && reply.choices[0]) ? reply.choices[0].message.content : '';
						const matchObj = aiText.match(/\{[\s\S]*\}/);
						if (matchObj) {
							try {
								const parsed = JSON.parse(matchObj[0]);
								Object.keys(parsed).forEach(k => {
									const val = parsed[k];
									if (['strict_size', 'boost_brand', 'style', 'material', 'ignore'].includes(val) && !userEditedAttrs[k]) {
										currentAttrRules[k] = val;
									}
								});
							} catch (e) {}
						}
						await new Promise(r => setTimeout(r, 180));
					}

					// Выгружаем VRAM только после ПОЛНОГО анализа (не после обучения на 8 атрибутах)
					if (!isTrain && typeof llmEngine.unload === 'function') {
						await llmEngine.unload();
						llmEngine = null;
					}
				}

				$('#nc-step4-attrs-progress').css('width', '100%');
				$('#nc-step4-attrs-status').html(
					isTrain
						? `Обучение завершено (${storeAttributes.length} характеристик). Подправьте 2–3 роли ниже и нажмите «2. Сохранить образ обучения»!`
						: t.attrs_analyzed
				);
				$('#nc-step4-attrs-editor').show();
				renderAttributesTable();
			}
		} catch (e) {
			showAjaxNotice(e.message, true);
		}
		$btns.prop('disabled', false);
	}

	$(document).on('click', '#nc-btn-step4-train', function () {
		$('#nc-step4-sub1').addClass('nc-substep-active');
		runStep4Analysis(8);
	});

	$(document).on('click', '#nc-btn-step4-save-profile', function () {
		const collected = [];
		storeAttributes.forEach(a => {
			const role = currentAttrRules[a.tax] || a.default_role;
			if (!role) return;
			collected.push({ tax: a.tax, label: a.label, role: role, edited: !!userEditedAttrs[a.tax] });
		});
		collected.sort((a, b) => (b.edited ? 1 : 0) - (a.edited ? 1 : 0));
		const snap = collected.slice(0, 6);
		if (snap.length === 0) {
			showAjaxNotice('Сначала запустите обучение на 8 характеристиках, чтобы сохранить образ обучения.', true);
			return;
		}
		savedAttrProfile = snap;
		try { localStorage.setItem('nc_attr_training_profile_v3', JSON.stringify(savedAttrProfile)); } catch (e) {}
		updateTrainingBadges();
		showAjaxNotice(`Образ характеристик сохранён (${savedAttrProfile.length} этал.). Теперь запускайте полный анализ на подшаге 4.2!`);
	});

	$(document).on('click', '#nc-btn-step4-skip-train', function () {
		$('#nc-step4-sub1').removeClass('nc-substep-active');
		$('#nc-step4-sub2').addClass('nc-substep-active');
		$('#nc-step4-run-badge').text('Обучение пропущено — можно запускать');
	});

	$(document).on('click', '#nc-btn-step4-analyze', function () {
		runStep4Analysis(0);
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
			const logsHtml = state.recent_logs.map(item => {
				const rawMatches = String(item.matches || '').split(/\s*[•|]\s*/).map(s => s.trim()).filter(Boolean);
				const chipsHtml = rawMatches.map(m => {
					const scoreMatch = m.match(/\[([^\]]+?)\s*[—-]\s*(\d+p)\]$/);
					if (scoreMatch) {
						const namePart = m.slice(0, scoreMatch.index).trim();
						return `<span class="nc-log-match-chip"><span class="nc-log-match-name">${escHtml(namePart)}</span><span class="nc-log-match-cat">${escHtml(scoreMatch[1])}</span><span class="nc-log-match-score">${escHtml(scoreMatch[2])}</span></span>`;
					}
					return `<span class="nc-log-match-chip"><span class="nc-log-match-name">${escHtml(m)}</span></span>`;
				}).join('');
				return `
					<div class="nc-log-card">
						<div class="nc-log-card-head">
							<div class="nc-log-card-title">
								<span class="nc-log-id">#${escHtml(String(item.id || ''))}</span>
								<strong>${escHtml(item.title || '')}</strong>
							</div>
							<div class="nc-log-card-meta">
								${item.cat ? `<span class="nc-log-cat-tag">${escHtml(item.cat)}</span>` : ''}
								<span class="nc-log-cnt-tag">${rawMatches.length} связ.</span>
							</div>
						</div>
						<div class="nc-log-matches-wrap">${chipsHtml || '<span class="nc-muted">Нет совпадений</span>'}</div>
					</div>
				`;
			}).join('');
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
		$(this).text(t.copied || ' Скопировано!');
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
			max_items: $('#nc-sc-limit').val() || 8,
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

		$btn.prop('disabled', true).text(t.btn_sending || 'Отправка...');

		$.ajax({
			url: NeuroCrossData.ajax_url,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success: function (res) {
				$btn.prop('disabled', false).text(t.btn_send_ticket || ' Отправить тикет');
				if (res && res.success) {
					showAjaxNotice(res.data.message || t.ticket_sent);
					$('#nc-ticket-message').val('');
					$('#nc-ticket-image').val('');
				} else {
					showAjaxNotice((res && res.data && res.data.message) ? res.data.message : t.op_error, true);
				}
			},
			error: function () {
				$btn.prop('disabled', false).text(t.btn_send_ticket || ' Отправить тикет');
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

	// === v3.0 LEFT RAIL, HERO CTA & RIGHT DOCS PANEL ===
	$(document).on('click', '.nc-rail-btn', function () {
		const target = $(this).data('tab');
		if (!target) return;
		$('.nc-rail-btn').removeClass('active');
		$(this).addClass('active');
		$(`.nc-tab[data-tab="${target}"]`).trigger('click');
	});

	$(document).on('click', '.nc-tab', function () {
		const target = $(this).data('tab');
		if (target) {
			$('.nc-rail-btn').removeClass('active');
			$(`.nc-rail-btn[data-tab="${target}"]`).addClass('active');
		}
	});

	$(document).on('click', '#nc-hero-go-wizard', function () {
		$('.nc-tab[data-tab="tab-ai"]').trigger('click');
		const el = document.getElementById('nc-wizard-step-1');
		if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
	});

	$(document).on('click', '.nc-kpi-cta-white', function () {
		const target = $(this).data('target') || 'tab-pro';
		$(`.nc-tab[data-tab="${target}"]`).trigger('click');
	});

	$(document).on('click', '#nc-toggle-docs-panel', function () {
		$('#nc-app-shell').toggleClass('nc-docs-collapsed');
		$(this).toggleClass('is-off');
	});

	$(document).on('input', '#nc-docs-search', function () {
		const q = String($(this).val() || '').trim().toLowerCase();
		$('#nc-right-docs .nc-doc-acc').each(function () {
			const txt = $(this).text().toLowerCase();
			if (!q) {
				$(this).show();
			} else if (txt.includes(q)) {
				$(this).show().attr('open', true);
			} else {
				$(this).hide();
			}
		});
	});


	
	// === v3.1.0 SIDEBAR TITLE SYNC, ZERO-FLICKER SELECT & STOP-CATS CHIPS ===
	$(document).on('click', '.nc-tab', function () {
		const title = $(this).data('title');
		if (title) $('#nc-topbar-title').text(title);
	});

	// Zero-flicker Custom Select (pure <div> items, isolated from WP button hover styles, zero MutationObserver loops!)
	let activeCSelect = null;
	function closeActiveCSelect() {
		if (!activeCSelect) return;
		activeCSelect.$wrap.removeClass('is-open');
		activeCSelect.$menu.remove();
		activeCSelect = null;
	}

	function upgradeSelectToCustom($sel) {
		if (!$sel.length || $sel.prop('multiple') || $sel.data('nc-csel')) return;
		$sel.data('nc-csel', true).addClass('nc-native-select-hidden');

		const $wrap = $('<div class="nc-cselect"><div class="nc-cselect-btn" tabindex="0"><span class="nc-cselect-val"></span><svg class="nc-cselect-arrow" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg></div></div>');
		$sel.after($wrap);

		function syncLabel() {
			const $opt = $sel.find('option:selected');
			$wrap.find('.nc-cselect-val').text($opt.length ? $opt.text().trim() : '');
		}
		syncLabel();
		$sel.on('change.nccsel', syncLabel);

		$wrap.find('.nc-cselect-btn').on('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			if (activeCSelect && activeCSelect.$wrap[0] === $wrap[0]) {
				closeActiveCSelect();
				return;
			}
			closeActiveCSelect();

			const curVal = String($sel.val() ?? '');
			const theme  = $('#nc-stage-root').attr('data-theme') || 'light';
			const $menu  = $('<div class="nc-cselect-menu"></div>').attr('data-theme', theme);

			$sel.find('option').each(function () {
				const val = String($(this).val() ?? '');
				const txt = $(this).text().trim();
				const dis = $(this).prop('disabled');
				const isSel = (val === curVal);
				const $item = $('<div class="nc-cselect-item"></div>')
					.attr('data-val', val)
					.toggleClass('is-selected', isSel)
					.toggleClass('is-disabled', !!dis)
					.text(txt);
				if (isSel) {
					$item.append('<span class="nc-cselect-tick"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>');
				}
				$menu.append($item);
			});

			const r = this.getBoundingClientRect();
			const spaceBelow = window.innerHeight - r.bottom;
			const openUp = spaceBelow < 210 && r.top > spaceBelow;
			$menu.css({
				left: Math.max(8, Math.min(r.left, window.innerWidth - Math.max(r.width, 240) - 8)) + 'px',
				width: Math.max(r.width, 220) + 'px',
				maxHeight: Math.min(300, Math.max(150, (openUp ? r.top : spaceBelow) - 16)) + 'px',
				top: openUp ? 'auto' : (r.bottom + 6) + 'px',
				bottom: openUp ? (window.innerHeight - r.top + 6) + 'px' : 'auto'
			});

			$menu.on('mousedown', '.nc-cselect-item:not(.is-disabled)', function (ev) {
				ev.preventDefault();
				ev.stopPropagation();
				const v = $(this).attr('data-val');
				$sel.val(v).trigger('change');
				syncLabel();
				closeActiveCSelect();
			});

			$('body').append($menu);
			$wrap.addClass('is-open');
			activeCSelect = { $wrap, $menu };
		});
	}

	function upgradeAllSelects() {
		$('#nc-stage-root select:not([multiple])').each(function () {
			upgradeSelectToCustom($(this));
		});
	}

	// Interactive Chip Picker for Stop-Categories (<select multiple name="excluded_cats[]">)
	function initStopCatsChipPicker() {
		const $sel = $('#nc-stage-root select[name="excluded_cats[]"]');
		if (!$sel.length || $sel.data('nc-stop-chips')) return;
		$sel.data('nc-stop-chips', true).hide();

		const $box = $('<div class="nc-stop-picker"><input type="text" class="nc-stop-search" placeholder="Поиск стоп-категорий..."><div class="nc-stop-chips"></div></div>');
		$sel.after($box);

		function renderStopChips() {
			const q = String($box.find('.nc-stop-search').val() || '').trim().toLowerCase();
			const selected = [];
			const rest = [];
			$sel.find('option').each(function () {
				const val = $(this).val();
				const txt = $(this).text().trim();
				const isOn = $(this).prop('selected');
				if (q && !txt.toLowerCase().includes(q) && !isOn) return;
				(isOn ? selected : rest).push({ val, txt, isOn });
			});
			const shown = selected.concat(q ? rest : rest.slice(0, 18));
			const html = shown.map(item =>
				`<button type="button" class="nc-cat-pill ${item.isOn ? 'nc-cat-pill-on' : 'nc-cat-pill-off'}" data-stop-val="${escHtml(item.val)}">${escHtml(item.txt)}</button>`
			).join('');
			$box.find('.nc-stop-chips').html(html || '<span class="nc-muted">Ничего не найдено</span>');
		}

		$box.on('input', '.nc-stop-search', renderStopChips);
		$box.on('click', '.nc-cat-pill', function () {
			const v = String($(this).data('stop-val'));
			const $opt = $sel.find(`option[value="${v.replace(/"/g, '\\"')}"]`);
			if ($opt.length) {
				$opt.prop('selected', !$opt.prop('selected'));
				$box.find('.nc-stop-search').val('');
				renderStopChips();
			}
		});
		renderStopChips();
	}

	$(document).on('mousedown', function (e) {
		if (activeCSelect && !$(e.target).closest('.nc-cselect, .nc-cselect-menu').length) {
			closeActiveCSelect();
		}
	});
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape') closeActiveCSelect();
	});
	$(window).on('resize', closeActiveCSelect);

	setTimeout(() => {
		upgradeAllSelects();
		initStopCatsChipPicker();
	}, 150);
	// Also upgrade selects whenever Step 2 models or Step 3 matrix updates
	$(document).on('click', '#nc-btn-step1-type-next, #nc-btn-step2-gpu, #nc-btn-step2-embed, #nc-btn-step2-server, #nc-btn-step3-test10, #nc-btn-step3-generate', function () {
		setTimeout(upgradeAllSelects, 250);
	});


	// =========================================================================
	// COLLAPSIBLE LEFT SIDEBAR (DEFAULT EXPANDED, COOKIE PERSISTED)
	// =========================================================================
	$(document).on('click', '#nc-toggle-sidebar', function () {
		const $shell = $('#nc-app-shell');
		const collapsed = $shell.toggleClass('nc-sb-collapsed').hasClass('nc-sb-collapsed');
		document.cookie = 'nc_sidebar_collapsed=' + (collapsed ? '1' : '0') + '; path=/; max-age=31536000; SameSite=Lax';
	});
});