<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NC_I18n {

	public static function init() {
		add_action( 'init', [ __CLASS__, 'load_textdomain' ] );
		add_filter( 'gettext', [ __CLASS__, 'translate_strings' ], 10, 3 );
	}

	public static function load_textdomain() {
		load_plugin_textdomain( 'neurocross-ai', false, dirname( plugin_basename( NEUROCROSS_PATH . 'neurocross-ai.php' ) ) . '/languages' );
	}

	public static function translate_strings( $translated, $text, $domain ) {
		if ( 'neurocross-ai' !== $domain ) {
			return $translated;
		}

		$locale = determine_locale();
		$lang   = substr( $locale, 0, 2 );

		if ( 'ru' === $lang ) {
			return $translated;
		}

		$dict = self::get_dictionary( $lang );
		return $dict[ $text ] ?? $translated;
	}

	private static function get_dictionary( $lang ) {
		$en = [
			'NeuroCross AI — Сопутствующие товары' => 'NeuroCross AI — Cross-Sells & Upsells',
			'⚡ NeuroCross AI' => '⚡ NeuroCross AI',
			'Универсальный подбор сопутствующих товаров и комплектов WooCommerce' => 'Universal Cross-Sells & Upsells Matcher for WooCommerce',
			'☀️ Светлая тема' => '☀️ Light Theme',
			'🌙 Темная тема' => '🌙 Dark Theme',
			'FREE • До %d товаров' => 'FREE • Up to %d products',
			'FREE • До %d товаров • 2 кат. • 5 атр.' => 'FREE • Up to %d items • 2 cats • 5 attrs',
			'FREE LOCAL AI (ДО 500 ТОВАРОВ)' => 'FREE LOCAL AI (UP TO 500 PRODUCTS)',
			'Товаров в каталоге' => 'Products in catalog',
			'С комплектующими' => 'Linked products',
			'Точек отката' => 'Restore points',
			'Для работы требуется установленный и активированный базовый плагин NeuroCross AI.' => 'Requires the core NeuroCross AI plugin to be installed and activated.',
			'Внимание: версия дополнения NeuroCross PRO (%1$s) устарела! Для работы с базовым плагином v%2$s обновите PRO-модуль.' => 'Warning: NeuroCross PRO (%1$s) is outdated! Please update the PRO add-on to work with core plugin v%2$s.',
			'Внимание: вы обновили NeuroCross PRO, но базовый плагин NeuroCross AI (v%1$s) не обновлен! Пожалуйста, обновите базовую версию до v%2$s.' => 'Warning: You updated NeuroCross PRO, but the core NeuroCross AI plugin (v%1$s) is outdated! Please update the core plugin to v%2$s.',
			'В каталог добавлено новых товаров: %d шт. Сгенерируйте для них новые ИИ-рекомендации!' => 'New products added to catalog: %d. Generate new AI recommendations for them!',
			'⚡ Перейти к генерации' => '⚡ Go to Generator',
			'В вашем каталоге %1$d товаров. Бесплатная версия обрабатывает первые %2$d товаров.' => 'Your catalog has %1$d products. The Free version processes the first %2$d products.',
			'Перейдите на PRO' => 'Upgrade to PRO',
			'Перейдите на PRO ➔' => 'Upgrade to PRO ➔',
			'для снятия лимита в 500 товаров, доступа к 10+ флагманским моделям (Llama 3.1 8B, Qwen 2.5 14B) и автоматической фоновой перелинковки новых товаров.' => 'to remove the 500-product limit, unlock 10+ flagship AI models (Llama 3.1 8B, Qwen 2.5 14B), and enable automatic scheduled & import linking.',
			'Мастер ИИ-Пилота' => 'AI Pilot Wizard',
			'Вывод блока и Слайдер' => 'Display & Slider',
			'Откат и Очистка' => 'Rollback & Wipe',
			'Настройки и Автосинхронизация' => 'Settings & Auto-Sync',
			'PRO Возможности' => 'PRO Features',
			'Поддержка' => 'Support',
			'Логи' => 'Logs',
			'ШАГ №1' => 'STEP #1',
			'ШАГ №2' => 'STEP #2',
			'ШАГ №3' => 'STEP #3',
			'ШАГ №4' => 'STEP #4',
			'ШАГ №5' => 'STEP #5',
			'SmolLM2 360M (Ультра-легкая • ~350 МБ VRAM — Любые встройки)' => 'SmolLM2 360M (Ultra-light • ~350 MB VRAM — Any integrated GPU)',
			'Llama 3.2 1B (Быстрая базовая • ~800 МБ VRAM — Intel UHD / Vega)' => 'Llama 3.2 1B (Fast basic • ~800 MB VRAM — Intel UHD / Vega)',
			'Qwen 2.5 1.5B (Базовые характеристики • ~1.1 ГБ VRAM — Iris Xe)' => 'Qwen 2.5 1.5B (Basic specs • ~1.1 GB VRAM — Iris Xe)',
			'Google Gemma 2 2B (Средняя модель • ~1.6 ГБ VRAM — GTX / RTX / M1)' => 'Google Gemma 2 2B (Medium model • ~1.6 GB VRAM — GTX / RTX / M1)',
			'SmolLM2 1.7B Instruct (Быстрая логика • ~1.2 ГБ VRAM) [PRO]' => 'SmolLM2 1.7B Instruct (Fast Logic • ~1.2 GB VRAM) [PRO]',
			'Qwen 2.5 3B Instruct (Точные артикулы и размеры • ~2.1 ГБ VRAM) [PRO]' => 'Qwen 2.5 3B Instruct (Precise SKUs & Sizes • ~2.1 GB VRAM) [PRO]',
			'Llama 3.2 3B Instruct (Глубокое мышление • ~2.3 ГБ VRAM) [PRO]' => 'Llama 3.2 3B Instruct (Deep Reasoning • ~2.3 GB VRAM) [PRO]',
			'Microsoft Phi-3.5 Mini 3.8B (Строгий JSON и техданные • ~3.6 ГБ VRAM) [PRO]' => 'Microsoft Phi-3.5 Mini 3.8B (Strict JSON & Tech Specs • ~3.6 GB VRAM) [PRO]',
			'Mistral 7B Instruct v0.3 (Европейский стандарт • ~5.2 ГБ VRAM — RTX 6GB+) [PRO]' => 'Mistral 7B Instruct v0.3 (European Standard • ~5.2 GB VRAM — RTX 6GB+) [PRO]',
			'Qwen 2.5 7B Instruct (Технический эксперт • ~5.5 ГБ VRAM — RTX 8GB+) [PRO]' => 'Qwen 2.5 7B Instruct (Technical Expert • ~5.5 GB VRAM — RTX 8GB+) [PRO]',
			'DeepSeek-R1 Distill Qwen 7B (Аналитическое рассуждение • ~5.8 ГБ VRAM — RTX 8GB+) [PRO]' => 'DeepSeek-R1 Distill Qwen 7B (Analytical Reasoning • ~5.8 GB VRAM — RTX 8GB+) [PRO]',
			'Llama 3.1 8B Instruct (Флагман точности • ~6.4 ГБ VRAM — RTX 3070/4060+) [PRO]' => 'Llama 3.1 8B Instruct (Flagship Accuracy • ~6.4 GB VRAM — RTX 3070/4060+) [PRO]',
			'Google Gemma 2 9B Instruct (Экстремальный интеллект • ~7.5 ГБ VRAM — RTX 12GB+) [PRO]' => 'Google Gemma 2 9B Instruct (Extreme Intelligence • ~7.5 GB VRAM — RTX 12GB+) [PRO]',
			'Qwen 2.5 14B Instruct (Ультра-модель для 16GB VRAM • ~10.5 ГБ VRAM — RTX 4080/5060Ti 16GB+) [PRO]' => 'Qwen 2.5 14B Instruct (Ultra Model for 16GB VRAM • ~10.5 GB VRAM — RTX 4080/5060Ti 16GB+) [PRO]',
			'Пошаговый Мастер ИИ-Пилота (5 шагов)' => 'Step-by-Step AI Pilot Wizard (5 Steps)',
			'PRO-режим активен: безлимит товаров, до 10 смежных разделов, все характеристики и топовые нейросети до 14B.' => 'PRO Mode Active: unlimited products, up to 10 target categories, all attributes, and flagship AI models up to 14B.',
			'Бесплатный режим: до <strong>%1$d товаров</strong>, до <strong>%2$d целевых разделов</strong> на категорию и анализ <strong>топ-%3$d характеристик</strong>. <a href="#tab-pro" class="nc-go-pro-tab" style="color:#a855f7; font-weight:700;">Перейдите на PRO ➔</a>' => 'Free Mode: up to <strong>%1$d products</strong>, up to <strong>%2$d target categories</strong> per rule, and <strong>top-%3$d attributes</strong> analysis. <a href="#tab-pro" class="nc-go-pro-tab" style="color:#a855f7; font-weight:700;">Upgrade to PRO ➔</a>',
			'Сканирование GPU...' => 'Scanning GPU...',
			'Выберите тип рекомендаций: Кросс-сейлы или Апсейлы' => 'Select Recommendation Type: Cross-Sells or Upsells',
			'Кросс-сейлы (Cross-Sells)' => 'Cross-Sells',
			'Сопутствующие комплектующие и аксессуары из смежных разделов.' => 'Complementary components and accessories from related categories.',
			'Апсейлы (Upsells)' => 'Upsells',
			'Блок рекомендаций внутри карточки товара.' => 'Recommendations block on the single product page.',
			'Оба блока сразу (Upsells + Cross-Sells)' => 'Both Blocks (Upsells + Cross-Sells)',
			'Запись одновременно и в карточку товара, и в корзину.' => 'Save simultaneously to both product page and cart.',
			'Перейти к Шагу №2 (Диагностика ИИ) ➔' => 'Continue to Step #2 (AI Diagnostics) ➔',
			'Сначала выберите тип на Шаге №1' => 'Please select a recommendation type in Step #1 first',
			'Аппаратная диагностика: WebGPU ИИ или Динамический Сервер' => 'Hardware Diagnostics: WebGPU AI or Dynamic Server',
			'Назад' => 'Back',
			'Диагностика видеокарты:' => 'GPU Diagnostics:',
			'Определение модели GPU...' => 'Detecting GPU model...',
			'Модель нейросети WebLLM:' => 'WebLLM Neural Model:',
			'(10+ тяжелых моделей до 14B доступны в PRO ➔)' => '(10+ flagship models up to 14B available in PRO ➔)',
			'Показать все модели (отключить автофильтр по видеопамяти VRAM)' => 'Show all models (disable automatic VRAM hardware filter)',
			'Внимание (Дисклеймер):' => 'Warning (Disclaimer):',
			'Разработчик не несет ответственности за стабильность работы браузера, возможные зависания вкладки или сбои видеодрайвера при принудительном запуске тяжелых моделей ИИ на видеокарте с недостаточным объемом видеопамяти (VRAM).' => 'The developer is not responsible for browser stability, tab freezes, or GPU driver crashes when forcing heavy AI models on a graphics card with insufficient VRAM.',
			'Доступно VRAM / Буфер WebGPU: <strong>~%s МБ</strong> • ' => 'Available VRAM / WebGPU Buffer: <strong>~%s MB</strong> • ',
			'🔒 Скрыто тяжелых моделей (не проходят по VRAM ~%1$s МБ): %2$s шт.' => '🔒 Heavy models hidden (exceeding ~%1$s MB VRAM): %2$s',
			'⚠️ Показаны все модели без ограничений VRAM.' => '⚠️ Showing all models without VRAM limits.',
			'Обнаружена встроенная видеокарта <strong>%s</strong>. Модели автоматически отфильтрованы под ваш объем видеопамяти (выбрана легкая модель).' => 'Integrated GPU detected: <strong>%s</strong>. Models automatically filtered for your VRAM (light model selected).',
			'Обнаружена производительная видеокарта <strong>%1$s</strong>. Автоматически отфильтрованы совместимые модели и выбрана лучшая: <strong>%2$s</strong>.' => 'High-performance GPU detected: <strong>%1$s</strong>. Compatible models filtered and best selected: <strong>%2$s</strong>.',
			'Обнаружена видеокарта <strong>%1$s</strong>. Подобрана оптимальная совместимая модель: <strong>%2$s</strong>.' => 'GPU detected: <strong>%1$s</strong>. Optimal compatible model selected: <strong>%2$s</strong>.',
			'Буфер WebGPU и кэш браузера:' => 'WebGPU Buffer & Browser Cache:',
			'Проверка...' => 'Checking...',
			'Вариант А: Подключить ИИ в браузере (WebGPU)' => 'Option A: Connect Browser AI (WebGPU)',
			'Вариант Б: Динамический Серверный подбор' => 'Option B: Dynamic Server Matching',
			'Сначала выберите режим на Шаге №2' => 'Please select a mode in Step #2 first',
			'Динамическая матрица категорий' => 'Dynamic Category Matrix',
			'(В Free: до 2 целевых категорий на раздел)' => '(Free limit: up to 2 target categories per section)',
			'1. Сформировать карту связей разделов' => '1. Generate Category Links Map',
			'Сделать связи двусторонними (А ⇄ Б)' => 'Make Links Bidirectional (A ⇄ B)',
			'2. Сохранить карту и перейти к Шагу №4 ➔' => '2. Save Map & Go to Step #4 ➔',
			'Поиск по категории...' => 'Search category...',
			'Добавить раздел' => 'Add Category',
			'Сначала сохраните матрицу на Шаге №3' => 'Please save the matrix in Step #3 first',
			'Data-Driven анализ характеристик (атрибутов) по значениям в БД' => 'Data-Driven Attribute Analysis via DB Values',
			'(В Free: проверка топ-5 атрибутов)' => '(Free limit: top-5 store attributes)',
			'1. Проанализировать структуру характеристик' => '1. Analyze Attribute Structure',
			'2. Сохранить роли и открыть Шаг №5 ➔' => '2. Save Roles & Open Step #5 ➔',
			'Сначала сохраните характеристики на Шаге №4' => 'Please save attribute roles in Step #4 first',
			'Строгость подбора и фоновая синхронизация каталога' => 'Matching Strictness & Background Catalog Sync',
			'(В Free: первые %d товаров)' => '(Free limit: first %d products)',
			'Порог совместимости (баллы):' => 'Compatibility Threshold (score):',
			'Мягкий (от 15 б.)' => 'Soft (from 15p)',
			'Сбалансированный (от 25 б.)' => 'Balanced (from 25p)',
			'Строгий (от 40 б.)' => 'Strict (from 40p)',
			'Ультра-строгий (от 65 б.)' => 'Ultra-strict (from 65p)',
			'Если точная пара не найдена:' => 'If exact match is not found:',
			'Пропустить товар' => 'Skip product',
			'Дополнить подходящими из целевой рубрики' => 'Fill with relevant items from target category',
			'Запустить фоновую синхронизацию (Можно закрыть вкладку)' => 'Start Background Sync (Safe to close tab)',
			'Остановить' => 'Stop',
			'Снимите все ограничения с NeuroCross AI PRO' => 'Unlock Full Power with NeuroCross AI PRO',
			'Возможность' => 'Feature',
			'Бесплатная версия (Free)' => 'Free Version',
			'Лимит обрабатываемых товаров каталога' => 'Catalog Products Limit',
			'До 500 товаров' => 'Up to 500 products',
			'Без ограничений (10 000+ товаров)' => 'Unlimited (10,000+ products)',
			'Купить лицензию NeuroCross AI PRO ➔' => 'Get NeuroCross AI PRO License ➔',
			'Сохранить настройки' => 'Save Settings',
			'Предыдущий' => 'Previous',
			'Следующий' => 'Next',
		];

		$de = [
			'NeuroCross AI — Сопутствующие товары' => 'NeuroCross AI — Cross-Sells & Upsells',
			'☀️ Светлая тема' => '☀️ Helles Design',
			'🌙 Темная тема' => '🌙 Dunkles Design',
			'Мастер ИИ-Пилота' => 'KI-Pilot Assistent',
			'Вывод блока и Слайдер' => 'Anzeige & Slider',
			'Откат и Очистка' => 'Rollback & Bereinigung',
			'Настройки и Автосинхронизация' => 'Einstellungen & Auto-Sync',
			'PRO Возможности' => 'PRO Funktionen',
			'Поддержка' => 'Support',
			'Логи' => 'Protokolle',
			'Показать все модели (отключить автофильтр по видеопамяти VRAM)' => 'Alle Modelle anzeigen (VRAM-Hardwarefilter deaktivieren)',
			'Внимание (Дисклеймер):' => 'Hinweis (Haftungsausschluss):',
			'Разработчик не несет ответственности за стабильность работы браузера, возможные зависания вкладки или сбои видеодрайвера при принудительном запуске тяжелых моделей ИИ на видеокарте с недостаточным объемом видеопамяти (VRAM).' => 'Der Entwickler übernimmt keine Haftung für Browser-Stabilität oder Grafiktreiber-Abstürze beim Erzwingen großer KI-Modelle auf Grafikkarten mit unzureichendem VRAM.',
		];

		$es = [
			'NeuroCross AI — Сопутствующие товары' => 'NeuroCross AI — Ventas Cruzadas y Adicionales',
			'☀️ Светлая тема' => '☀️ Tema Claro',
			'🌙 Темная тема' => '🌙 Tema Oscuro',
			'Мастер ИИ-Пилота' => 'Asistente Piloto IA',
			'Вывод блока и Слайдер' => 'Diseño y Carrusel',
			'Откат и Очистка' => 'Restaurar y Limpiar',
			'Настройки и Автосинхронизация' => 'Ajustes y Auto-Sincronización',
			'PRO Возможности' => 'Funciones PRO',
			'Поддержка' => 'Soporte',
			'Логи' => 'Registros',
			'Показать все модели (отключить автофильтр по видеопамяти VRAM)' => 'Mostrar todos los modelos (desactivar filtro automático de VRAM)',
			'Внимание (Дисклеймер):' => 'Advertencia (Descargo de responsabilidad):',
			'Разработчик не несет ответственности за стабильность работы браузера, возможные зависания вкладки или сбои видеодрайвера при принудительном запуске тяжелых моделей ИИ на видеокарте с недостаточным объемом видеопамяти (VRAM).' => 'El desarrollador no se hace responsable de la estabilidad del navegador ni de fallos del controlador gráfico al forzar modelos pesados en tarjetas con VRAM insuficiente.',
		];

		if ( 'de' === $lang ) {
			return array_merge( $en, $de );
		}
		if ( 'es' === $lang ) {
			return array_merge( $en, $es );
		}
		return $en;
	}
}