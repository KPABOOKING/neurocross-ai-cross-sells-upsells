<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'NEUROCROSS_FREE_LIMIT' ) ) {
	define( 'NEUROCROSS_FREE_LIMIT', 500 );
}
if ( ! defined( 'NEUROCROSS_FREE_CAT_CAP' ) ) {
	define( 'NEUROCROSS_FREE_CAT_CAP', 2 );
}
if ( ! defined( 'NEUROCROSS_FREE_ATTR_CAP' ) ) {
	define( 'NEUROCROSS_FREE_ATTR_CAP', 5 );
}
if ( ! defined( 'NEUROCROSS_CRON_DOCS_URL' ) ) {
	define( 'NEUROCROSS_CRON_DOCS_URL', 'https://neurocross.ru/docs/#doc-sync-cron' );
}

class NC_Admin {

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );

		add_action( 'wp_ajax_nc_save_settings', [ $this, 'ajax_save_settings' ] );
		add_action( 'wp_ajax_nc_rollback_batch', [ $this, 'ajax_rollback_batch' ] );
		add_action( 'wp_ajax_nc_manage_logs', [ $this, 'ajax_manage_logs' ] );
		add_action( 'wp_ajax_nc_toggle_theme', [ $this, 'ajax_toggle_theme' ] );
		add_action( 'wp_ajax_nc_save_ui_theme', [ $this, 'ajax_toggle_theme' ] );
		add_action( 'wp_ajax_nc_dismiss_new_products', [ $this, 'ajax_dismiss_new_products' ] );
		add_action( 'wp_ajax_nc_send_support_ticket', [ $this, 'ajax_send_support_ticket' ] );

		add_action( 'wp_ajax_nc_get_categories_for_ai', [ $this, 'ajax_get_categories_for_ai' ] );
		add_action( 'wp_ajax_nc_auto_generate_matrix', [ $this, 'ajax_auto_generate_matrix' ] );
		add_action( 'wp_ajax_nc_save_ai_matrix', [ $this, 'ajax_save_ai_matrix' ] );
		add_action( 'wp_ajax_nc_clear_ai_matrix', [ $this, 'ajax_clear_ai_matrix' ] );
		add_action( 'wp_ajax_nc_get_attributes_for_ai', [ $this, 'ajax_get_attributes_for_ai' ] );
		add_action( 'wp_ajax_nc_save_attr_rules', [ $this, 'ajax_save_attr_rules' ] );
		add_action( 'wp_ajax_nc_start_bg_linking', [ $this, 'ajax_start_bg_linking' ] );
		add_action( 'wp_ajax_nc_stop_bg_linking', [ $this, 'ajax_stop_bg_linking' ] );
		add_action( 'wp_ajax_nc_get_bg_status', [ $this, 'ajax_get_bg_status' ] );

		add_action( 'wp_ajax_nc_bg_worker_tick', [ $this, 'ajax_bg_worker_tick' ] );
		add_action( 'wp_ajax_nopriv_nc_bg_worker_tick', [ $this, 'ajax_bg_worker_tick' ] );
		add_action( 'nc_bg_matrix_worker', [ 'NC_Matcher', 'process_bg_batch_internal' ] );
	}

	public static function get_caps() {
		if ( function_exists( 'neurocross_get_capabilities' ) ) {
			return neurocross_get_capabilities();
		}
		$is_pro = function_exists( 'neurocross_is_pro' ) && neurocross_is_pro();
		return [
			'is_pro'        => $is_pro,
			'product_limit' => $is_pro ? 999999 : 500,
			'matrix_cap'    => $is_pro ? 12 : 2,
			'attr_cap'      => $is_pro ? 100 : 5,
			'batch_limit'   => $is_pro ? 25 : 20,
			'sku_weight'    => $is_pro ? 80.0 : 60.0,
			'size_weight'   => $is_pro ? 45.0 : 40.0,
			'brand_weight'  => $is_pro ? 35.0 : 25.0,
			'style_weight'  => $is_pro ? 15.0 : 10.0,
			'conflict_pen'  => $is_pro ? -100.0 : -80.0,
		];
	}

	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'NeuroCross AI — Сопутствующие товары', 'neurocross-ai' ),
			__( 'NeuroCross AI', 'neurocross-ai' ),
			'manage_woocommerce',
			'neurocross-ai',
			[ $this, 'render_page' ]
		);
	}

	public static function get_ai_models_list() {
		$free_models = [
			'SmolLM2-360M-Instruct-q4f16_1-MLC' => [
				'label'   => __( 'SmolLM2 360M (Ультра-легкая • ~350 МБ VRAM — Любые встройки)', 'neurocross-ai' ),
				'tier'    => 'light',
				'vram_mb' => 350,
			],
			'Llama-3.2-1B-Instruct-q4f16_1-MLC' => [
				'label'   => __( 'Llama 3.2 1B (Быстрая базовая • ~800 МБ VRAM — Intel UHD / Vega)', 'neurocross-ai' ),
				'tier'    => 'light',
				'vram_mb' => 800,
			],
			'Qwen2.5-1.5B-Instruct-q4f16_1-MLC' => [
				'label'   => __( 'Qwen 2.5 1.5B (Базовые характеристики • ~1.1 ГБ VRAM — Iris Xe)', 'neurocross-ai' ),
				'tier'    => 'light',
				'vram_mb' => 1150,
			],
			'gemma-2-2b-it-q4f16_1-MLC' => [
				'label'   => __( 'Google Gemma 2 2B (Средняя модель • ~1.6 ГБ VRAM — GTX / RTX / M1)', 'neurocross-ai' ),
				'tier'    => 'medium',
				'vram_mb' => 1650,
			],
		];

		if ( function_exists( 'neurocross_is_pro' ) && neurocross_is_pro() ) {
			return apply_filters( 'neurocross_ai_models_list', $free_models );
		}

		return $free_models;
	}

	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'neurocross-ai' ) ) {
			return;
		}

		$caps = self::get_caps();

		wp_enqueue_style( 'neurocross-admin', NEUROCROSS_URL . 'assets/css/admin.css', [], NEUROCROSS_VERSION );
		wp_enqueue_script( 'neurocross-admin-core', NEUROCROSS_URL . 'assets/js/admin-core.js', [ 'jquery' ], NEUROCROSS_VERSION, true );

		wp_localize_script( 'neurocross-admin-core', 'NeuroCrossData', [
			'ajax_url'   => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'neurocross_nonce' ),
			'is_pro'     => $caps['is_pro'] ? 1 : 0,
			'free_limit' => (int) $caps['product_limit'],
			'cat_cap'    => (int) $caps['matrix_cap'],
			'attr_cap'   => (int) $caps['attr_cap'],
			'models'     => self::get_ai_models_list(),
			'i18n'       => [
				'theme_light'         => __( 'Светлая тема', 'neurocross-ai' ),
				'theme_dark'          => __( 'Темная тема', 'neurocross-ai' ),
				'saved'               => __( 'Настройки успешно сохранены!', 'neurocross-ai' ),
				'error'               => __( 'Ошибка сохранения настроек', 'neurocross-ai' ),
				'copied'              => __( 'Скопировано!', 'neurocross-ai' ),
				'default_title'       => __( 'С этим товаром покупают', 'neurocross-ai' ),
				'free_cat_limit'      => __( 'В бесплатной версии можно привязать не более 2-х целевых категорий к одному разделу. Перейдите на PRO для снятия лимита.', 'neurocross-ai' ),
				'free_attr_limit_msg' => __( 'В бесплатной версии анализируются топ-5 характеристик магазина (%1$s из %2$s). В PRO анализируются все характеристики без ограничений.', 'neurocross-ai' ),
				'wipe_label'          => __( 'Полная очистка', 'neurocross-ai' ),
				'rollback_label'      => __( 'Восстановление из точек отката', 'neurocross-ai' ),
				'counting_items'      => __( 'подсчет товаров...', 'neurocross-ai' ),
				'op_error'            => __( 'Ошибка при выполнении операции.', 'neurocross-ai' ),
				'no_backups'          => __( 'Нет затронутых товаров для отката (точки отката пусты).', 'neurocross-ai' ),
				'processed_of'        => __( 'обработано %1$s из %2$s товаров (%3$s%%)', 'neurocross-ai' ),
				'op_done'             => __( '%1$s успешно завершена! Обработано товаров: %2$s (100%%)', 'neurocross-ai' ),
				'confirm_rollback'    => __( 'Восстановить исходные связки товаров из резервных точек отката?', 'neurocross-ai' ),
				'confirm_wipe'        => __( 'ВНИМАНИЕ: Это полностью очистит комплектующие (Upsells и Cross-Sells) у всех товаров. Продолжить?', 'neurocross-ai' ),
				'logs_cleared'        => __( 'Лог-файл успешно очищен.', 'neurocross-ai' ),
				'ticket_sent'         => __( 'Тикет успешно отправлен в поддержку!', 'neurocross-ai' ),
				'invalid_img'         => __( 'Разрешены только изображения (JPG, PNG, WEBP) до 5 МБ.', 'neurocross-ai' ),
				'fill_all_fields'     => __( 'Пожалуйста, заполните имя, почту, контакт мессенджера и сообщение.', 'neurocross-ai' ),
				'conn_error'          => __( 'Ошибка соединения с сервером.', 'neurocross-ai' ),
				'btn_send_ticket'     => __( 'Отправить тикет', 'neurocross-ai' ),
				'btn_sending'         => __( 'Отправка...', 'neurocross-ai' ),
				'std_gpu'             => __( 'Стандартный графический адаптер', 'neurocross-ai' ),
				'webgpu_buffer'       => __( 'Доступно VRAM / Буфер WebGPU: <strong>~%s МБ</strong> • ', 'neurocross-ai' ),
				'free_cache'          => __( 'Свободно в кэше: <strong>%1$s ГБ</strong> • Защита: <strong>%2$s</strong>', 'neurocross-ai' ),
				'persisted_yes'       => __( 'Активна ', 'neurocross-ai' ),
				'persisted_no'        => __( 'Стандартная', 'neurocross-ai' ),
				'server_mode_badge'   => __( 'Активен Серверный режим (WebGPU не поддерживается)', 'neurocross-ai' ),
				'no_webgpu_msg'       => __( 'Обнаружено устройство без поддержки WebGPU (<strong>%s</strong>). <strong>Рекомендуется Вариант Б: Динамический Серверный подбор.</strong>', 'neurocross-ai' ),
				'gpu_unavailable_btn' => __( 'Видеокарта WebGPU недоступна', 'neurocross-ai' ),
				'igpu_badge'          => __( 'Встроенная графика: %s', 'neurocross-ai' ),
				'igpu_msg'            => __( 'Обнаружена встроенная видеокарта <strong>%s</strong>. Модели автоматически отфильтрованы под ваш объем видеопамяти (выбрана легкая модель).', 'neurocross-ai' ),
				'dgpu_badge'          => __( 'Дискретная GPU: %s', 'neurocross-ai' ),
				'dgpu_msg'            => __( 'Обнаружена производительная видеокарта <strong>%1$s</strong>. Автоматически отфильтрованы совместимые модели и выбрана лучшая: <strong>%2$s</strong>.', 'neurocross-ai' ),
				'gpu_badge'           => __( 'Видеокарта: %s', 'neurocross-ai' ),
				'gpu_msg'             => __( 'Обнаружена видеокарта <strong>%1$s</strong>. Подобрана оптимальная совместимая модель: <strong>%2$s</strong>.', 'neurocross-ai' ),
				'vram_filtered_info'  => __( 'Скрыто тяжелых моделей (не проходят по VRAM ~%1$s МБ): %2$s шт.', 'neurocross-ai' ),
				'vram_all_shown'      => __( 'Показаны все модели без ограничений VRAM.', 'neurocross-ai' ),
				'loading_model'       => __( 'Загрузка модели %s в память видеокарты...', 'neurocross-ai' ),
				'webgpu_ready'        => __( '<strong>Модель ИИ успешно подключена!</strong> Открыт Шаг №3 (Динамическое сопоставление категорий).', 'neurocross-ai' ),
				'webgpu_fallback'     => __( 'Видеокарта не справилась (%s). Автоматически переключаемся на Динамический Серверный режим...', 'neurocross-ai' ),
				'server_mode_ready'   => __( '<strong>Включен Динамический Серверный режим!</strong> Нагрузка на видеокарту отключена. Открыт Шаг №3.', 'neurocross-ai' ),
				'add_target_cat'      => __( '+ Добавить целевой раздел...', 'neurocross-ai' ),
				'products_count'      => __( 'Товаров: %s', 'neurocross-ai' ),
				'no_linked_cats'      => __( 'Нет привязанных разделов', 'neurocross-ai' ),
				'mode_auto_smart'     => __( 'Размер + Бренд + Серия', 'neurocross-ai' ),
				'mode_strict_size'    => __( 'Строго по размеру', 'neurocross-ai' ),
				'mode_any_in_cat'     => __( 'Универсальные из раздела', 'neurocross-ai' ),
				'remove_row'          => __( 'Удалить строку', 'neurocross-ai' ),
				'analyzing_matrix'    => __( 'Динамический анализ категорий, общих характеристик и артикулов магазина...', 'neurocross-ai' ),
				'ai_checking_cats'    => __( 'ИИ проверяет связки разделов (пакет %1$s): %2$s–%3$s из %4$s...', 'neurocross-ai' ),
				'matrix_generated'    => __( '<strong>Динамически сформировано %s связок разделов!</strong> Проверьте список ниже и нажмите «Сохранить карту и перейти к Шагу №4».', 'neurocross-ai' ),
				'matrix_gen_error'    => __( 'Ошибка при построении карты разделов: %s', 'neurocross-ai' ),
				'matrix_empty'        => __( 'Сначала сформируйте карту разделов на Шаге №3.', 'neurocross-ai' ),
				'matrix_saved'        => __( 'Карта разделов сохранена! Открыт Шаг №4.', 'neurocross-ai' ),
				'no_global_attrs'     => __( 'В магазине нет глобальных атрибутов. Сервер автоматически будет извлекать размеры, бренды и артикулы напрямую из названий и описаний товаров!', 'neurocross-ai' ),
				'attr_records_count'  => __( 'Записей в товарах: %s', 'neurocross-ai' ),
				'attr_samples_label'  => __( 'Значения на сайте:', 'neurocross-ai' ),
				'role_strict_size'    => __( 'Строгий размер / Совместимость (+45 б.)', 'neurocross-ai' ),
				'role_boost_brand'    => __( 'Бренд / Серия / Коллекция (+35 б.)', 'neurocross-ai' ),
				'role_style'          => __( 'Цвет / Стиль / Дизайн (+10 б.)', 'neurocross-ai' ),
				'role_material'       => __( 'Материал / Состав (+20 б.)', 'neurocross-ai' ),
				'role_ignore'         => __( 'Не учитывать при подборе', 'neurocross-ai' ),
				'analyzing_attrs'     => __( 'Выгрузка характеристик и их значений из базы...', 'neurocross-ai' ),
				'ai_checking_attrs'   => __( 'ИИ изучает значения характеристик: %1$s–%2$s из %3$s...', 'neurocross-ai' ),
				'attrs_analyzed'      => __( '<strong>Характеристики классифицированы по структуре данных в БД!</strong> Проверьте роли ниже и нажмите «Сохранить роли и открыть Шаг №5».', 'neurocross-ai' ),
				'attrs_saved'         => __( 'Правила характеристик сохранены! Открыт Шаг №5.', 'neurocross-ai' ),
				'bg_running'          => __( '<strong>Сервер собирает комплекты в фоне (вкладку можно закрыть):</strong> проверено %1$s из %2$s товаров (%3$s%%) • Собрано комплектов: <strong>%4$s</strong>', 'neurocross-ai' ),
				'bg_completed'        => __( '<strong>Готово! Синхронизация успешно завершена:</strong> проверено %1$s из %2$s (100%%) • Товаров с комплектами: <strong>%3$s</strong>', 'neurocross-ai' ),
				'bg_stopped_status'   => __( 'Остановлено пользователем на %1$s из %2$s товаров (собрано комплектов: %3$s).', 'neurocross-ai' ),
				'matched_prefix'      => __( '↳ Подобрано:', 'neurocross-ai' ),
				'bg_started'          => __( 'Фоновая синхронизация запущена на сервере!', 'neurocross-ai' ),
				'bg_stopped'          => __( 'Фоновый процесс остановлен.', 'neurocross-ai' ),
			],
		] );
	}

	private function verify_admin_ajax() {
		check_ajax_referer( 'neurocross_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Нет прав доступа', 'neurocross-ai' ) );
		}
	}

	public function ajax_get_categories_for_ai() {
		$this->verify_admin_ajax();
		$req_scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		if ( in_array( $req_scope, [ 'parents', 'subcategories' ], true ) ) {
			update_option( 'neurocross_matrix_scope', $req_scope, false );
		}
		$scope        = NC_Matcher::get_matrix_scope( $req_scope ?: null );
		$leaf_cats    = NC_Matcher::get_leaf_categories_data( $scope );
		$parent_cats  = ( 'parents' === $scope ) ? $leaf_cats : NC_Matcher::get_leaf_categories_data( 'parents' );
		$saved_matrix = get_option( 'neurocross_ai_matrix', [] );
		$saved_attrs  = get_option( 'neurocross_ai_attr_rules', [] );

		wp_send_json_success( [
			'scope'             => $scope,
			'categories'        => $leaf_cats,
			'parent_categories' => $parent_cats,
			'saved_matrix'      => is_array( $saved_matrix ) ? $saved_matrix : [],
			'saved_attrs'       => is_array( $saved_attrs ) ? $saved_attrs : [],
		] );
	}

	public function ajax_auto_generate_matrix() {
		$this->verify_admin_ajax();
		$req_scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		if ( in_array( $req_scope, [ 'parents', 'subcategories' ], true ) ) {
			update_option( 'neurocross_matrix_scope', $req_scope, false );
		}
		$scope  = NC_Matcher::get_matrix_scope( $req_scope ?: null );
		$matrix = NC_Matcher::generate_category_matrix( $scope );
		if ( empty( $matrix ) ) {
			wp_send_json_error( __( 'Категории не найдены', 'neurocross-ai' ) );
		}
		wp_send_json_success( [
			'scope'  => $scope,
			'matrix' => $matrix,
			'count'  => count( $matrix ),
		] );
	}

	public function ajax_save_ai_matrix() {
		$this->verify_admin_ajax();
		$caps        = self::get_caps();
		$max_targets = ! empty( $caps['is_pro'] ) ? (int) $caps['matrix_cap'] : 2;

		$raw_matrix = isset( $_POST['matrix'] ) ? json_decode( wp_unslash( $_POST['matrix'] ), true ) : [];
		$clean      = [];

		if ( is_array( $raw_matrix ) ) {
			foreach ( $raw_matrix as $row ) {
				$s    = isset( $row['s'] ) ? (int) $row['s'] : 0;
				$t    = isset( $row['t'] ) && is_array( $row['t'] ) ? array_values( array_unique( array_filter( array_map( 'intval', $row['t'] ) ) ) ) : [];
				$t    = array_slice( $t, 0, $max_targets );
				$mode = isset( $row['mode'] ) ? sanitize_text_field( $row['mode'] ) : 'auto_smart';

				if ( $s > 0 && ! empty( $t ) ) {
					$clean[] = [
						's'    => $s,
						't'    => $t,
						'mode' => $mode,
					];
				}
			}
		}

		$req_scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		if ( in_array( $req_scope, [ 'parents', 'subcategories' ], true ) ) {
			update_option( 'neurocross_matrix_scope', $req_scope, false );
		}
		update_option( 'neurocross_ai_matrix', $clean, false );
		NC_Logger::log( sprintf( 'Сохранена матрица категорий (%d направлений, лимит целей: %d).', count( $clean ), $max_targets ), 'MATRIX' );

		wp_send_json_success( [
			'saved_count' => count( $clean ),
			'message'     => __( 'Матрица категорий сохранена!', 'neurocross-ai' ),
		] );
	}

	public function ajax_clear_ai_matrix() {
		$this->verify_admin_ajax();
		delete_option( 'neurocross_ai_matrix' );
		NC_Logger::log( 'Матрица сопоставления категорий полностью очищена пользователем.', 'MATRIX' );
		wp_send_json_success( [
			'message' => __( 'Матрица категорий полностью очищена!', 'neurocross-ai' ),
		] );
	}

	public function ajax_get_attributes_for_ai() {
		$this->verify_admin_ajax();
		$data = NC_Matcher::get_attributes_for_wizard();
		wp_send_json_success( $data );
	}

	public function ajax_save_attr_rules() {
		$this->verify_admin_ajax();
		$caps      = self::get_caps();
		$max_attrs = ! empty( $caps['is_pro'] ) ? (int) $caps['attr_cap'] : 5;

		$raw_rules = isset( $_POST['attr_rules'] ) ? json_decode( wp_unslash( $_POST['attr_rules'] ), true ) : [];
		$clean     = [];

		if ( is_array( $raw_rules ) ) {
			foreach ( $raw_rules as $tax_slug => $role ) {
				if ( count( $clean ) >= $max_attrs ) {
					break;
				}
				$clean[ sanitize_text_field( $tax_slug ) ] = sanitize_text_field( $role );
			}
		}

		update_option( 'neurocross_ai_attr_rules', $clean, false );
		NC_Logger::log( sprintf( 'Сохранены роли характеристик (%d шт., квота: %d).', count( $clean ), $max_attrs ), 'ATTR_RULES' );

		wp_send_json_success( [ 'saved_count' => count( $clean ) ] );
	}

	public function ajax_start_bg_linking() {
		$this->verify_admin_ajax();

		$matrix = get_option( 'neurocross_ai_matrix', [] );
		if ( empty( $matrix ) || ! is_array( $matrix ) ) {
			wp_send_json_error( __( 'Матрица категорий пуста! Сначала сформируйте связи разделов на Шаге №3.', 'neurocross-ai' ) );
		}

		$settings = get_option( 'neurocross_settings', [] );
		if ( isset( $_POST['min_match_score'] ) ) {
			$settings['min_match_score'] = max( 5, min( 100, (int) $_POST['min_match_score'] ) );
		}
		if ( isset( $_POST['orphan_mode'] ) ) {
			$settings['orphan_mode'] = sanitize_text_field( $_POST['orphan_mode'] );
		}
		if ( isset( $_POST['target_field'] ) ) {
			$settings['target_field'] = sanitize_text_field( $_POST['target_field'] );
		}
		update_option( 'neurocross_settings', $settings );

		$state = NC_Matcher::start_background_sync_job();
		wp_send_json_success( $state );
	}

	public function ajax_stop_bg_linking() {
		$this->verify_admin_ajax();

		$state           = get_option( 'neurocross_bg_state', [] );
		$state['status'] = 'stopped';
		update_option( 'neurocross_bg_state', $state, false );
		delete_transient( 'neurocross_bg_lock' );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'nc_bg_matrix_worker', [], 'neurocross-ai' );
		}

		wp_send_json_success( $state );
	}

	public function ajax_get_bg_status() {
		$this->verify_admin_ajax();
		$state = get_option( 'neurocross_bg_state', [
			'status'      => 'idle',
			'offset'      => 0,
			'total'       => 0,
			'matched'     => 0,
			'recent_logs' => [],
		] );

		if ( isset( $state['status'] ) && 'running' === $state['status'] ) {
			$last_update = isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0;
			if ( ( time() - $last_update ) >= 4 && ! get_transient( 'neurocross_bg_lock' ) ) {
				NC_Matcher::process_bg_batch_internal();
				$state = get_option( 'neurocross_bg_state', $state );
			}
		}

		wp_send_json_success( $state );
	}

	public function ajax_bg_worker_tick() {
		$state = get_option( 'neurocross_bg_state', [] );
		$token = isset( $_POST['token'] ) ? sanitize_text_field( $_POST['token'] ) : '';

		if ( empty( $state['token'] ) || $token !== $state['token'] || 'running' !== ( $state['status'] ?? '' ) ) {
			wp_die();
		}

		NC_Matcher::process_bg_batch_internal();
		wp_die();
	}

	public function ajax_toggle_theme() {
		$this->verify_admin_ajax();
		$theme                = ( isset( $_POST['theme'] ) && 'light' === $_POST['theme'] ) ? 'light' : 'dark';
		$settings             = get_option( 'neurocross_settings', [] );
		$settings['ui_theme'] = $theme;
		update_option( 'neurocross_settings', $settings );
		wp_send_json_success( [ 'theme' => $theme ] );
	}

	public function ajax_dismiss_new_products() {
		$this->verify_admin_ajax();
		delete_option( 'neurocross_new_products_pending' );
		wp_send_json_success();
	}

	public function ajax_save_settings() {
		$this->verify_admin_ajax();

		$is_pro        = function_exists( 'neurocross_is_pro' ) && neurocross_is_pro();
		$existing      = get_option( 'neurocross_settings', [] );
		$raw_stop_cats = isset( $_POST['stop_cats'] ) ? json_decode( wp_unslash( $_POST['stop_cats'] ), true ) : null;
		$stop_cats     = is_array( $raw_stop_cats ) ? array_map( 'intval', $raw_stop_cats ) : ( $existing['stop_cats'] ?? [] );

		$auto_sync_supplier = ( $is_pro && ! empty( $_POST['auto_sync_supplier'] ) ) ? 1 : 0;
		$enable_cron_sync   = ( $is_pro && ! empty( $_POST['enable_cron_sync'] ) ) ? 1 : 0;
		$cron_interval      = sanitize_text_field( $_POST['cron_interval'] ?? ( $existing['cron_interval'] ?? 'nc_every_12h' ) );

		$settings = [
			'ui_theme'            => sanitize_text_field( $_POST['ui_theme'] ?? ( $existing['ui_theme'] ?? 'light' ) ),
			'enable_logging'      => isset( $_POST['enable_logging'] ) ? ( ! empty( $_POST['enable_logging'] ) ? 1 : 0 ) : ( $existing['enable_logging'] ?? 1 ),
			'auto_sync_supplier'  => $auto_sync_supplier,
			'enable_cron_sync'    => $enable_cron_sync,
			'cron_interval'       => $cron_interval,
			'show_on_single'      => isset( $_POST['show_on_single'] ) ? ( ! empty( $_POST['show_on_single'] ) ? 1 : 0 ) : ( $existing['show_on_single'] ?? 0 ),
			'only_instock'        => isset( $_POST['only_instock'] ) ? ( ! empty( $_POST['only_instock'] ) ? 1 : 0 ) : ( $existing['only_instock'] ?? 1 ),
			'max_items'           => max( 1, min( 24, (int) ( $_POST['max_items'] ?? ( $existing['max_items'] ?? 8 ) ) ) ),
			'min_match_score'     => max( 5, min( 100, (int) ( $_POST['min_match_score'] ?? ( $existing['min_match_score'] ?? 25 ) ) ) ),
			'orphan_mode'         => sanitize_text_field( $_POST['orphan_mode'] ?? ( $existing['orphan_mode'] ?? 'skip' ) ),
			'columns'             => max( 2, min( 6, (int) ( $_POST['columns'] ?? ( $existing['columns'] ?? 4 ) ) ) ),
			'target_field'        => sanitize_text_field( $_POST['target_field'] ?? ( $existing['target_field'] ?? 'both' ) ),
			'overwrite_mode'      => sanitize_text_field( $_POST['overwrite_mode'] ?? ( $existing['overwrite_mode'] ?? 'replace' ) ),
			'block_title'         => sanitize_text_field( $_POST['block_title'] ?? ( $existing['block_title'] ?? __( 'С этим товаром покупают', 'neurocross-ai' ) ) ),
			'display_layout'      => sanitize_text_field( $_POST['display_layout'] ?? ( $existing['display_layout'] ?? 'slider' ) ),
			'display_source'      => sanitize_text_field( $_POST['display_source'] ?? ( $existing['display_source'] ?? 'auto' ) ),
			'display_hook'        => sanitize_text_field( $_POST['display_hook'] ?? ( $existing['display_hook'] ?? 'auto_theme' ) ),
			'display_priority'    => (int) ( $_POST['display_priority'] ?? ( $existing['display_priority'] ?? 18 ) ),
			'theme_list_selector' => sanitize_text_field( $_POST['theme_list_selector'] ?? ( $existing['theme_list_selector'] ?? '' ) ),
			'arrow_color'         => sanitize_hex_color( $_POST['arrow_color'] ?? ( $existing['arrow_color'] ?? '#ffffff' ) ) ?: '#ffffff',
			'arrow_bg'            => sanitize_hex_color( $_POST['arrow_bg'] ?? ( $existing['arrow_bg'] ?? '#0f172a' ) ) ?: '#0f172a',
			'arrow_size'          => max( 10, min( 48, (int) ( $_POST['arrow_size'] ?? ( $existing['arrow_size'] ?? 18 ) ) ) ),
			'arrow_pad'           => max( 4, min( 40, (int) ( $_POST['arrow_pad'] ?? ( $existing['arrow_pad'] ?? 12 ) ) ) ),
			'arrow_radius'        => max( 0, min( 100, (int) ( $_POST['arrow_radius'] ?? ( $existing['arrow_radius'] ?? 50 ) ) ) ),
			'stop_cats'           => $stop_cats,
		];

		update_option( 'neurocross_settings', $settings );
		wp_clear_scheduled_hook( 'neurocross_scheduled_cron_sync' );
		if ( $is_pro && ! empty( $settings['enable_cron_sync'] ) ) {
			wp_schedule_event( time() + 300, $settings['cron_interval'], 'neurocross_scheduled_cron_sync' );
		}

		NC_Logger::log( 'Настройки плагина обновлены.', 'CONFIG' );
		wp_send_json_success( [ 'message' => __( 'Настройки сохранены', 'neurocross-ai' ) ] );
	}

	public function ajax_rollback_batch() {
		$this->verify_admin_ajax();
		$mode   = sanitize_text_field( $_POST['mode'] ?? 'rollback' );
		$offset = (int) ( $_POST['offset'] ?? 0 );
		$total  = (int) ( $_POST['total'] ?? 0 );

		$res = NC_Matcher::process_rollback_batch( $mode, $offset, $total );
		wp_send_json_success( $res );
	}

	public function ajax_send_support_ticket() {
		$this->verify_admin_ajax();

		$name      = sanitize_text_field( wp_unslash( $_POST['client_name'] ?? '' ) );
		$messenger = in_array( $_POST['messenger'] ?? '', [ 'telegram', 'max' ], true ) ? sanitize_text_field( $_POST['messenger'] ) : 'telegram';
		$contact   = sanitize_text_field( wp_unslash( $_POST['contact_handle'] ?? '' ) );
		$email     = sanitize_email( wp_unslash( $_POST['client_email'] ?? '' ) );
		$message   = sanitize_textarea_field( wp_unslash( $_POST['ticket_message'] ?? '' ) );

		if ( empty( $name ) || empty( $contact ) || empty( $email ) || empty( $message ) ) {
			wp_send_json_error( [ 'message' => __( 'Заполните все обязательные поля формы.', 'neurocross-ai' ) ] );
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Введите корректный Email.', 'neurocross-ai' ) ] );
		}

		$attachment_b64  = '';
		$attachment_mime = '';
		$attachment_name = '';

		if ( ! empty( $_FILES['ticket_image']['tmp_name'] ) ) {
			$file = $_FILES['ticket_image'];

			if ( $file['size'] > 5 * 1024 * 1024 ) {
				wp_send_json_error( [ 'message' => __( 'Файл превышает 5 МБ.', 'neurocross-ai' ) ] );
			}

			$allowed = [
				'jpg|jpeg|jpe' => 'image/jpeg',
				'png'          => 'image/png',
				'webp'         => 'image/webp',
			];

			$filetype = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed );
			$img_size = @getimagesize( $file['tmp_name'] );

			if ( empty( $filetype['ext'] ) || empty( $filetype['type'] ) || false === $img_size ) {
				wp_send_json_error( [ 'message' => __( 'Разрешена загрузка исключительно изображений (JPG, PNG, WEBP). Архивы (.rar, .zip) и другие форматы запрещены.', 'neurocross-ai' ) ] );
			}

			$attachment_b64  = base64_encode( file_get_contents( $file['tmp_name'] ) );
			$attachment_mime = $filetype['type'];
			$attachment_name = sanitize_file_name( $file['name'] );
		}

		$lic_data = class_exists( 'NC_Pro_License' ) ? NC_Pro_License::get_data() : [];
		$domain   = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );

		$response = wp_remote_post(
			NEUROCROSS_CONTROL_API_URL . '/support-ticket',
			[
				'timeout'   => 15,
				'sslverify' => false,
				'body'      => [
					'domain'            => $domain,
					'license_key'       => $lic_data['key'] ?? '',
					'is_pro'            => ( function_exists( 'neurocross_is_pro' ) && neurocross_is_pro() ) ? 1 : 0,
					'free_version'      => NEUROCROSS_VERSION,
					'pro_version'       => defined( 'NEUROCROSS_PRO_VERSION' ) ? NEUROCROSS_PRO_VERSION : 'none',
					'client_name'       => $name,
					'messenger'         => $messenger,
					'contact_handle'    => $contact,
					'client_email'      => $email,
					'message'           => $message,
					'attachment_name'   => $attachment_name,
					'attachment_mime'   => $attachment_mime,
					'attachment_base64' => $attachment_b64,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( [ 'message' => sprintf( __( 'Ошибка соединения с сервером поддержки: %s', 'neurocross-ai' ), $response->get_error_message() ) ] );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['success'] ) ) {
			wp_send_json_error( [ 'message' => sanitize_text_field( $body['message'] ?? __( 'Не удалось зарегистрировать тикет.', 'neurocross-ai' ) ) ] );
		}

		NC_Logger::log( 'Отправлен тикет в поддержку #' . ( $body['ticket_id'] ?? 'OK' ), 'SUPPORT' );

		wp_send_json_success( [
			'message' => sprintf( __( 'Обращение #%s отправлено! Мы ответим вам в %s.', 'neurocross-ai' ), $body['ticket_id'] ?? '1', strtoupper( $messenger ) ),
		] );
	}

	public function ajax_manage_logs() {
		$this->verify_admin_ajax();
		$cmd = sanitize_text_field( $_POST['cmd'] ?? 'get' );
		if ( 'clear' === $cmd ) {
			NC_Logger::clear_logs();
		}
		wp_send_json_success( [ 'logs' => NC_Logger::get_logs( 200 ) ] );
	}

	public function render_page() {
		global $wpdb;
		$categories    = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' =>false ] );
		$theme_profile = NC_Frontend::detect_theme_profile();

		$settings = get_option( 'neurocross_settings', [] );
		$settings = wp_parse_args( $settings, [
			'ui_theme'            => 'light',
			'enable_logging'      =>1,
			'auto_sync_supplier'  =>0,
			'enable_cron_sync'    =>0,
			'cron_interval'       => 'nc_every_12h',
			'show_on_single'      =>0,
			'only_instock'        =>1,
			'max_items'           =>8,
			'min_match_score'     =>25,
			'orphan_mode'         => 'skip',
			'columns'             =>4,
			'target_field'        => 'crosssells',
			'overwrite_mode'      => 'replace',
			'block_title'         => __( 'С этим товаром покупают', 'neurocross-ai' ),
			'display_layout'      => 'slider',
			'display_source'      => 'auto',
			'display_hook'        => 'auto_theme',
			'display_priority'    => $theme_profile['priority'],
			'theme_list_selector' => $theme_profile['list_selector'],
			'arrow_color'         => '#ffffff',
			'arrow_bg'            => '#0f172a',
			'arrow_size'          =>18,
			'arrow_pad'           =>12,
			'arrow_radius'        =>50,
			'stop_cats'           => [],
		] );

		$total_products = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'product'AND post_status = 'publish'" );
		$linked_count   = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ('_upsell_ids', '_crosssell_ids') AND meta_value != ''AND meta_value != 'a:0:{}'" );
		$backup_count   = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_nc_modified'AND meta_value = '1'" );

		$stop_cats        = is_array( $settings['stop_cats'] ) ? array_map( 'intval', $settings['stop_cats'] ) : [];
		$is_pro           = function_exists( 'neurocross_is_pro' ) && neurocross_is_pro();
		$ui_theme         = ( 'light' === $settings['ui_theme'] ) ? 'light' : 'dark';
		$version_mismatch = function_exists( 'neurocross_get_version_mismatch_Warning' ) ? neurocross_get_version_mismatch_Warning() : '';
		$pending_new      = (int) get_option( 'neurocross_new_products_pending', 0 );
		$ai_models        = self::get_ai_models_list();
		$cron_cmd         = sprintf( '*/30 * * * * wget -q -O - %s >/dev/null 2>&1', esc_url( site_url( 'wp-cron.php?doing_wp_cron' ) ) );
		?>
		<style>
			#nc-ai-live-panel {
				margin-top: 14px;
				padding: 14px 16px;
				border-radius: 14px;
				background: rgba(139, 92, 246, 0.07);
				border: 1px solid rgba(139, 92, 246, 0.28);
			}
			.nc-ai-live-head {
				display: flex;
				align-items: center;
				justify-content: space-between;
				flex-wrap: wrap;
				gap: 8px;
				margin-bottom: 10px;
			}
			.nc-ai-live-badge {
				display: inline-block;
				padding: 3px 10px;
				border-radius: 999px;
				font-size: 11px;
				font-weight: 700;
				letter-spacing: 0.03em;
				background: rgba(139, 92, 246, 0.18);
				color: #059669;
			}
			.nc-ai-live-current {
				font-size: 14px;
				font-weight: 700;
				margin-bottom: 10px;
			}
			.nc-ai-live-batch {
				display: flex;
				flex-wrap: wrap;
				gap: 8px;
				margin-bottom: 12px;
			}
			.nc-ai-chip {
				display: inline-flex;
				align-items: center;
				gap: 5px;
				padding: 5px 11px;
				border-radius: 9px;
				font-size: 12px;
				font-weight: 600;
				transition: all 0.2s ease;
			}
			.nc-ai-chip-thinking {
				background: rgba(245, 158, 11, 0.14);
				border: 1px solid rgba(245, 158, 11, 0.4);
				color: #b45309;
			}
			.nc-ai-chip-accepted {
				background: rgba(16, 185, 129, 0.15);
				border: 1px solid rgba(21, 23, 26, 0.16);
				color: #15171a;
			}
			.nc-ai-chip-rejected {
				background: rgba(148, 163, 184, 0.14);
				border: 1px solid rgba(148, 163, 184, 0.3);
				color: #64748b;
				text-decoration: line-through;
				opacity: 0.78;
			}
			#nc-ai-live-log {
				max-height: 125px;
				overflow-y: auto;
				font-size: 12px;
				line-height: 1.45;
				padding: 8px 10px;
				border-radius: 10px;
				background: rgba(15, 23, 42, 0.05);
				border: 1px solid rgba(148, 163, 184, 0.2);
			}
			.nc-ai-log-row {
				padding: 3px 0;
				border-bottom: 1px dashed rgba(148, 163, 184, 0.2);
			}
			.nc-ai-log-row:last-child {
				border-bottom: none;
			}
			@keyframes ncSpin {
				0% { transform: rotate(0deg); }
				100% { transform: rotate(360deg); }
			}
			.nc-spinner {
				display: inline-block;
				width: 14px;
				height: 14px;
				border: 2px solid rgba(139, 92, 246, 0.25);
				border-top-color: #059669;
				border-radius: 50%;
				animation: ncSpin 0.7s linear infinite;
				vertical-align: -2px;
				margin-right: 6px;
			}
			.nc-ai-live-ideas {
				font-size: 12px;
				padding: 7px 11px;
				border-radius: 9px;
				background: rgba(59, 130, 246, 0.09);
				border: 1px solid rgba(59, 130, 246, 0.25);
				margin-bottom: 10px;
				line-height: 1.4;
			}
			.nc-pills-toolbar {
				display: flex;
				align-items: center;
				gap: 8px;
				margin-bottom: 8px;
				flex-wrap: wrap;
			}
			.nc-row-pill-filter {
				padding: 4px 10px !important;
				font-size: 12px !important;
				border-radius: 8px !important;
				max-width: 210px;
				height: 28px !important;
			}
			.nc-pills-wrap {
				display: flex;
				flex-wrap: wrap;
				gap: 6px;
				max-height: 155px;
				overflow-y: auto;
				padding: 2px 2px 4px;
			}
			.nc-cat-pill {
				display: inline-flex;
				align-items: center;
				gap: 5px;
				padding: 4px 10px;
				border-radius: 999px;
				font-size: 12px;
				font-weight: 600;
				cursor: pointer;
				transition: all 0.15s ease;
				line-height: 1.3;
				text-align: left;
			}
			.nc-cat-pill-dot {
				width: 8px;
				height: 8px;
				border-radius: 50%;
				display: inline-block;
				flex-shrink: 0;
			}
			.nc-cat-pill-on {
				background: rgba(16, 185, 129, 0.18);
				border: 1px solid #10b981;
				color: #15171a;
			}
			[data-theme="dark"] .nc-cat-pill-on {
				background: rgba(16, 185, 129, 0.24);
				color: #6ee7b7;
			}
			.nc-cat-pill-on .nc-cat-pill-dot {
				background: #10b981;
				box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.28);
			}
			.nc-cat-pill-off {
				background: rgba(148, 163, 184, 0.1);
				border: 1px solid rgba(148, 163, 184, 0.28);
				color: #64748b;
			}
			[data-theme="dark"] .nc-cat-pill-off {
				color: #94a3b8;
			}
			.nc-cat-pill-off .nc-cat-pill-dot {
				border: 1.5px solid #94a3b8;
				background: transparent;
			}
			.nc-cat-pill-off:hover {
				border-color: #10b981;
				color: #059669;
				background: rgba(16, 185, 129, 0.08);
			}
			.nc-pill-expand-btn {
				padding: 3px 9px;
				border-radius: 8px;
				font-size: 11px;
				font-weight: 700;
				cursor: pointer;
				border: 1px dashed rgba(139, 92, 246, 0.45);
				background: rgba(139, 92, 246, 0.08);
				color: #059669;
			}
			#nc-cat-search-popover {
				position: fixed;
				z-index: 999999;
				width: 360px;
				max-width: calc(100vw - 24px);
				border-radius: 14px;
				background: #ffffff;
				border: 1px solid #cbd5e1;
				box-shadow: 0 18px 42px rgba(15, 23, 42, 0.22);
				display: none;
				flex-direction: column;
				overflow: hidden;
				font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
			}
			#nc-cat-search-popover.is-dark {
				background: #161926;
				border-color: rgba(255, 255, 255, 0.16);
				box-shadow: 0 20px 48px rgba(0, 0, 0, 0.65);
				color: #f8fafc;
			}
			.nc-csp-head {
				padding: 10px;
				border-bottom: 1px solid #e2e8f0;
				background: #f8fafc;
			}
			#nc-cat-search-popover.is-dark .nc-csp-head {
				background: #0f131f;
				border-bottom-color: rgba(255, 255, 255, 0.1);
			}
			.nc-csp-input {
				width: 100%;
				padding: 8px 12px;
				border-radius: 9px;
				border: 1.5px solid #cbd5e1 !important;
				background: #ffffff !important;
				color: #0f172a !important;
				font-size: 13px;
				outline: none;
				box-sizing: border-box;
			}
			#nc-cat-search-popover.is-dark .nc-csp-input {
				background: #1e2336 !important;
				border-color: rgba(255, 255, 255, 0.2) !important;
				color: #f8fafc !important;
			}
			.nc-csp-input:focus {
				border-color: #10b981 !important;
				box-shadow: 0 0 0 3px rgba(91, 123, 66, 0.18) !important;
			}
			.nc-csp-list {
				max-height: 270px;
				overflow-y: auto;
				padding: 6px;
				margin: 0;
				list-style: none;
			}
			.nc-csp-item {
				padding: 8px 11px;
				border-radius: 8px;
				font-size: 13px;
				line-height: 1.35;
				color: #1e293b;
				cursor: pointer;
				display: flex;
				justify-content: space-between;
				align-items: center;
				gap: 8px;
				transition: background 0.12s ease, color 0.12s ease;
			}
			#nc-cat-search-popover.is-dark .nc-csp-item {
				color: #e2e8f0;
			}
			.nc-csp-item:hover,
			.nc-csp-item.is-active {
				background: rgba(16, 185, 129, 0.12);
				color: #059669;
				font-weight: 600;
			}
			#nc-cat-search-popover.is-dark .nc-csp-item:hover,
			#nc-cat-search-popover.is-dark .nc-csp-item.is-active {
				background: rgba(16, 185, 129, 0.24);
				color: #6ee7b7;
			}
			.nc-csp-empty {
				padding: 14px 12px;
				text-align: center;
				font-size: 12.5px;
				color: #64748b;
			}
		</style>

		<?php
		$linked_pct       = $total_products > 0 ? min( 100, (int) round( ( $linked_count / $total_products ) * 100 ) ) : 0;
		$unlinked_count   = max( 0, $total_products - $linked_count );
		$saved_matrix_raw = get_option( 'neurocross_ai_matrix', [] );
		$mapped_cats_cnt  = is_array( $saved_matrix_raw ) ? count( $saved_matrix_raw ) : 0;
		$total_cats_raw   = wp_count_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => true ] );
		$total_cats_cnt   = is_wp_error( $total_cats_raw ) ? 0 : (int) $total_cats_raw;
		$matrix_pct       = $total_cats_cnt > 0 ? min( 100, (int) round( ( $mapped_cats_cnt / $total_cats_cnt ) * 100 ) ) : 0;

		// Top 7 product categories for live SVG Bar Chart
		$top_cats_chart = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 7,
		] );
		if ( is_wp_error( $top_cats_chart ) || ! is_array( $top_cats_chart ) ) {
			$top_cats_chart = [];
		}
		$max_cat_count = 1;
		foreach ( $top_cats_chart as $tc ) {
			if ( (int) $tc->count > $max_cat_count ) {
				$max_cat_count = (int) $tc->count;
			}
		}

		// SVG icons for theme toggle
		$nc_sun_svg  = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>';
		$nc_moon_svg = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
		$donut_circ  = 2 * 3.14159 * 42;
		$donut_dash  = round( ( $linked_pct / 100 ) * $donut_circ, 1 );
		$sb_collapsed = isset( $_COOKIE['nc_sidebar_collapsed'] ) && '1' === $_COOKIE['nc_sidebar_collapsed'];
		?>
		<div class="nc-studio-root" id="nc-stage-root" data-theme="<?php echo esc_attr( $ui_theme ); ?>">
			<div class="nc-studio-shell nc-docs-collapsed<?php echo $sb_collapsed ? ' nc-sb-collapsed' : ''; ?>" id="nc-app-shell">

				<!-- SINGLE CLEAN LEFT SIDEBAR (COLLAPSIBLE, COOKIE-PERSISTED) -->
				<aside class="nc-sidebar" aria-label="<?php esc_attr_e( 'Навигация', 'neurocross-ai' ); ?>">
					<div class="nc-sb-brand">
						<div class="nc-sb-brand-left">
							<div class="nc-sb-logo">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 2.5L14.5 9.5L21.5 12L14.5 14.5L12 21.5L9.5 14.5L2.5 12L9.5 9.5L12 2.5Z" fill="#FFFFFF"/></svg>
							</div>
							<div class="nc-sb-brand-txt">
								<span class="nc-sb-name">NeuroCross</span>
								<span class="nc-sb-sub">NC · v<?php echo esc_html( NEUROCROSS_VERSION ); ?></span>
							</div>
						</div>
						<button type="button" class="nc-sb-collapse-btn" id="nc-toggle-sidebar" title="<?php esc_attr_e( 'Свернуть / развернуть меню', 'neurocross-ai' ); ?>" aria-label="<?php esc_attr_e( 'Свернуть меню', 'neurocross-ai' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
						</button>
					</div>

					<div class="nc-sb-group-label"><?php esc_html_e( 'Рабочая зона', 'neurocross-ai' ); ?></div>
					<nav class="nc-sb-nav">
						<button type="button" class="nc-nav-item nc-tab active" title="Дашборд и Мастер" data-tab="tab-ai" data-title="<?php esc_attr_e( 'Дашборд и Мастер ИИ', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
							<span><?php esc_html_e( 'Дашборд и Мастер', 'neurocross-ai' ); ?></span>
						</button>
						<button type="button" class="nc-nav-item nc-tab" title="Вывод и Слайдер" data-tab="tab-display" data-title="<?php esc_attr_e( 'Вывод блока и Слайдер', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2.5"/><line x1="9" y1="4" x2="9" y2="20"/></svg>
							<span><?php esc_html_e( 'Вывод и Слайдер', 'neurocross-ai' ); ?></span>
						</button>
						<button type="button" class="nc-nav-item nc-tab" title="Откат и Очистка" data-tab="tab-rollback" data-title="<?php esc_attr_e( 'Откат и Очистка', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
							<span><?php esc_html_e( 'Откат и Очистка', 'neurocross-ai' ); ?></span>
						</button>
						<button type="button" class="nc-nav-item nc-tab" title="Автосинхронизация" data-tab="tab-radar" data-title="<?php esc_attr_e( 'Автосинхронизация', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
							<span><?php esc_html_e( 'Автосинхронизация', 'neurocross-ai' ); ?></span>
						</button>
					</nav>

					<div class="nc-sb-group-label"><?php esc_html_e( 'Система', 'neurocross-ai' ); ?></div>
					<nav class="nc-sb-nav">
						<button type="button" class="nc-nav-item nc-tab" title="PRO Лицензия" data-tab="tab-pro" data-title="<?php esc_attr_e( 'PRO Лицензия и Возможности', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
							<span><?php esc_html_e( 'PRO Лицензия', 'neurocross-ai' ); ?></span>
							<?php if ( $is_pro ) : ?><em class="nc-sb-pill">PRO</em><?php endif; ?>
						</button>
						<button type="button" class="nc-nav-item nc-tab" title="Поддержка" data-tab="tab-support" data-title="<?php esc_attr_e( 'Поддержка', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
							<span><?php esc_html_e( 'Поддержка', 'neurocross-ai' ); ?></span>
						</button>
						<button type="button" class="nc-nav-item nc-tab" title="Логи" data-tab="tab-logs" data-title="<?php esc_attr_e( 'Журнал работы', 'neurocross-ai' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
							<span><?php esc_html_e( 'Логи', 'neurocross-ai' ); ?></span>
						</button>
					</nav>

					<div class="nc-sb-footer">
						<button type="button" class="nc-sb-util-btn" id="nc-toggle-docs-panel" title="Справка и Доки">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
							<span><?php esc_html_e( 'Справка и Доки', 'neurocross-ai' ); ?></span>
						</button>
					</div>
				</aside>

				<!-- MAIN CONTENT WORKSPACE -->
				<div class="nc-workspace">
					<header class="nc-topbar">
						<div class="nc-topbar-left">
							<h1 class="nc-topbar-title" id="nc-topbar-title"><?php esc_html_e( 'Дашборд и Мастер ИИ', 'neurocross-ai' ); ?></h1>
						</div>
						<div class="nc-topbar-right">
							<span class="nc-badge-pro-active" id="nc-webgpu-status"><?php esc_html_e( 'Сканирование GPU...', 'neurocross-ai' ); ?></span>
							<button type="button" id="nc-theme-switcher" class="nc-icon-circle-btn" data-theme="<?php echo esc_attr( $ui_theme ); ?>" title="<?php esc_attr_e( 'Переключить тему', 'neurocross-ai' ); ?>">
								<?php echo 'dark' === $ui_theme ? $nc_sun_svg : $nc_moon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						</div>
					</header>

					<?php if ( ! empty( $version_mismatch ) ) : ?>
						<div class="nc-glass-alert nc-alert-danger" style="margin-bottom:16px;">
							<strong><?php echo esc_html( $version_mismatch ); ?></strong>
						</div>
					<?php endif; ?>

					<?php $nc_auto_sync_on = $is_pro && ( ! empty( $settings['auto_sync_supplier'] ) || ! empty( $settings['enable_cron_sync'] ) ); if ( $nc_auto_sync_on && $pending_new > 0 ) { update_option( 'neurocross_new_products_pending', 0, false ); $pending_new = 0; } if ( $pending_new > 0 ) : ?>
						<div class="nc-glass-alert nc-alert-info" id="nc-new-prod-banner" style="margin-bottom:16px; justify-content:space-between;">
							<span><?php echo esc_html( sprintf( __( 'В каталог добавлено новых товаров: %d шт. Сгенерируйте для них новые ИИ-рекомендации.', 'neurocross-ai' ), $pending_new ) ); ?></span>
							<div style="display:flex; gap:8px;">
								<button type="button" class="nc-btn nc-btn-primary nc-btn-sm" id="nc-jump-to-ai"><?php esc_html_e( 'Перейти к генерации', 'neurocross-ai' ); ?></button>
								<button type="button" class="nc-btn nc-btn-glass nc-btn-sm" id="nc-dismiss-new-prod" title="Скрыть"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
							</div>
						</div>
					<?php endif; ?>

					<?php if ( ! $is_pro && $total_products > NEUROCROSS_FREE_LIMIT ) : ?>
						<div class="nc-glass-alert nc-alert-warning" style="margin-bottom:16px;">
							<span><strong><?php echo esc_html( sprintf( __( 'В каталоге %1$d товаров (Free обрабатывает первые %2$d).', 'neurocross-ai' ), $total_products, NEUROCROSS_FREE_LIMIT ) ); ?></strong>
							<a href="#tab-pro" class="nc-go-pro-tab" style="color:var(--nc-olive); font-weight:700; text-decoration:underline; cursor:pointer; margin-left:6px;"><?php esc_html_e( 'Снять лимиты в PRO →', 'neurocross-ai' ); ?></a></span>
						</div>
					<?php endif; ?>

					<div id="nc-ajax-notice" class="nc-ajax-notice" style="display:none;"></div>

					<form id="nc-settings-form">
						<input type="hidden" name="target_field" id="nc-global-target-field" value="<?php echo esc_attr( 'upsells' === $settings['target_field'] ? 'upsells' : 'crosssells' ); ?>">
						<input type="hidden" name="ui_theme" id="nc-global-ui-theme" value="<?php echo esc_attr( $ui_theme ); ?>">

						<section id="tab-ai" class="nc-panel active">
							<!-- 4 GROCIFY-STYLE KPI CARDS -->
							<div class="nc-kpi-grid-4">
								<div class="nc-metric-card">
									<div class="nc-metric-top">
										<span class="nc-metric-ico nc-ico-olive">
											<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
										</span>
										<span class="nc-metric-lbl"><?php esc_html_e( 'Товаров в каталоге', 'neurocross-ai' ); ?></span>
									</div>
									<div class="nc-metric-val"><?php echo esc_html( number_format_i18n( $total_products ) ); ?></div>
									<div class="nc-metric-foot">
										<span class="nc-trend-up"><?php echo $is_pro ? esc_html__( 'Безлимит PRO', 'neurocross-ai' ) : esc_html( sprintf( __( 'Лимит Free: %d', 'neurocross-ai' ), NEUROCROSS_FREE_LIMIT ) ); ?></span>
									</div>
								</div>

								<div class="nc-metric-card">
									<div class="nc-metric-top">
										<span class="nc-metric-ico nc-ico-emerald">
											<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
										</span>
										<span class="nc-metric-lbl"><?php esc_html_e( 'Связано товаров', 'neurocross-ai' ); ?></span>
									</div>
									<div class="nc-metric-val"><?php echo esc_html( number_format_i18n( $linked_count ) ); ?></div>
									<div class="nc-metric-foot">
										<span class="nc-trend-up">▲ <?php echo (int) $linked_pct; ?>%</span>
										<span><?php esc_html_e( 'охват каталога', 'neurocross-ai' ); ?></span>
									</div>
								</div>

								<div class="nc-metric-card">
									<div class="nc-metric-top">
										<span class="nc-metric-ico nc-ico-amber">
											<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
										</span>
										<span class="nc-metric-lbl"><?php esc_html_e( 'Категорий в матрице', 'neurocross-ai' ); ?></span>
									</div>
									<div class="nc-metric-val"><?php echo esc_html( number_format_i18n( $mapped_cats_cnt ) ); ?> <small>/ <?php echo esc_html( number_format_i18n( $total_cats_cnt ) ); ?></small></div>
									<div class="nc-metric-foot">
										<span class="nc-trend-up"><?php echo (int) $matrix_pct; ?>%</span>
										<span><?php esc_html_e( 'настроено связей', 'neurocross-ai' ); ?></span>
									</div>
								</div>

								<div class="nc-metric-card">
									<div class="nc-metric-top">
										<span class="nc-metric-ico nc-ico-slate">
											<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
										</span>
										<span class="nc-metric-lbl"><?php esc_html_e( 'Точек отката', 'neurocross-ai' ); ?></span>
									</div>
									<div class="nc-metric-val" id="nc-backup-counter"><?php echo esc_html( number_format_i18n( $backup_count ) ); ?></div>
									<div class="nc-metric-foot">
										<span><?php echo $is_pro ? esc_html__( 'PRO активен', 'neurocross-ai' ) : esc_html__( 'Базовый режим', 'neurocross-ai' ); ?></span>
									</div>
								</div>
							</div>

							<!-- LIVE ANALYTICS & CHARTS ROW -->
							<div class="nc-charts-row">
								<div class="nc-chart-card">
									<div class="nc-chart-head">
										<div>
											<h3><?php esc_html_e( 'Топ разделов каталога', 'neurocross-ai' ); ?></h3>
											<p class="nc-muted"><?php esc_html_e( 'Распределение товаров по крупнейшим категориям WooCommerce', 'neurocross-ai' ); ?></p>
										</div>
										<span class="nc-chart-tag"><?php echo esc_html( sprintf( __( 'Всего %d разд.', 'neurocross-ai' ), $total_cats_cnt ) ); ?></span>
									</div>
									<div class="nc-bar-chart">
										<?php if ( empty( $top_cats_chart ) ) : ?>
											<div class="nc-muted" style="padding:24px 0;"><?php esc_html_e( 'Категории товаров пока не найдены.', 'neurocross-ai' ); ?></div>
										<?php else : ?>
											<?php foreach ( $top_cats_chart as $idx_c => $tc ) :
												$bar_h = max( 14, (int) round( ( (int) $tc->count / $max_cat_count ) * 100 ) );
												$short_name = mb_strlen( $tc->name ) > 15 ? mb_substr( $tc->name, 0, 14 ) . '…' : $tc->name;
												?>
												<div class="nc-bar-col" title="<?php echo esc_attr( $tc->name . ' — ' . $tc->count ); ?>">
													<span class="nc-bar-num"><?php echo (int) $tc->count; ?></span>
													<div class="nc-bar-track">
														<div class="nc-bar-fill <?php echo 0 === $idx_c ? 'is-top' : ''; ?>" style="height:<?php echo (int) $bar_h; ?>%;"></div>
													</div>
													<span class="nc-bar-lbl"><?php echo esc_html( $short_name ); ?></span>
												</div>
											<?php endforeach; ?>
										<?php endif; ?>
									</div>
								</div>

								<div class="nc-chart-card nc-donut-card">
									<div class="nc-chart-head">
										<div>
											<h3><?php esc_html_e( 'Охват рекомендациями', 'neurocross-ai' ); ?></h3>
											<p class="nc-muted"><?php esc_html_e( 'Доля товаров с заполненными связями', 'neurocross-ai' ); ?></p>
										</div>
									</div>
									<div class="nc-donut-body">
										<div class="nc-donut-svg-wrap">
											<svg viewBox="0 0 110 110" width="128" height="128">
												<circle cx="55" cy="55" r="42" fill="none" stroke="var(--nc-ring-track)" stroke-width="11"/>
												<circle cx="55" cy="55" r="42" fill="none" stroke="var(--nc-olive)" stroke-width="11" stroke-linecap="round"
													stroke-dasharray="<?php echo esc_attr( $donut_dash . ' ' . round( $donut_circ, 1 ) ); ?>"
													transform="rotate(-90 55 55)"/>
											</svg>
											<div class="nc-donut-center">
												<strong><?php echo (int) $linked_pct; ?>%</strong>
												<span><?php esc_html_e( 'связано', 'neurocross-ai' ); ?></span>
											</div>
										</div>
										<div class="nc-donut-legend">
											<div class="nc-leg-row">
												<span class="nc-leg-dot is-olive"></span>
												<span><?php esc_html_e( 'С рекомендациями', 'neurocross-ai' ); ?></span>
												<strong><?php echo esc_html( number_format_i18n( $linked_count ) ); ?></strong>
											</div>
											<div class="nc-leg-row">
												<span class="nc-leg-dot is-muted"></span>
												<span><?php esc_html_e( 'Без связей', 'neurocross-ai' ); ?></span>
												<strong><?php echo esc_html( number_format_i18n( $unlinked_count ) ); ?></strong>
											</div>
											<div class="nc-leg-row">
												<span class="nc-leg-dot is-soft"></span>
												<span><?php esc_html_e( 'Автосинхронизация', 'neurocross-ai' ); ?></span>
												<strong><?php echo $nc_auto_sync_on ? esc_html__( 'Вкл.', 'neurocross-ai' ) : esc_html__( 'Выкл.', 'neurocross-ai' ); ?></strong>
											</div>
										</div>
									</div>
								</div>
							</div>

							<!-- HORIZONTAL 5-STEP WIZARD STUDIO -->
							<div class="nc-glass-card nc-pro-container nc-wizard-studio">
								<div class="nc-hstepper" id="nc-hstepper" role="tablist">
									<button type="button" class="nc-hstep is-current" data-step="1">
										<span class="nc-hstep-num">1</span>
										<span class="nc-hstep-txt"><?php esc_html_e( 'Тип связей', 'neurocross-ai' ); ?></span>
									</button>
									<span class="nc-hstep-line"></span>
									<button type="button" class="nc-hstep is-locked" data-step="2">
										<span class="nc-hstep-num">2</span>
										<span class="nc-hstep-txt"><?php esc_html_e( 'ИИ-движок', 'neurocross-ai' ); ?></span>
									</button>
									<span class="nc-hstep-line"></span>
									<button type="button" class="nc-hstep is-locked" data-step="3">
										<span class="nc-hstep-num">3</span>
										<span class="nc-hstep-txt"><?php esc_html_e( 'Матрица категорий', 'neurocross-ai' ); ?></span>
									</button>
									<span class="nc-hstep-line"></span>
									<button type="button" class="nc-hstep is-locked" data-step="4">
										<span class="nc-hstep-num">4</span>
										<span class="nc-hstep-txt"><?php esc_html_e( 'Характеристики', 'neurocross-ai' ); ?></span>
									</button>
									<span class="nc-hstep-line"></span>
									<button type="button" class="nc-hstep is-locked" data-step="5">
										<span class="nc-hstep-num">5</span>
										<span class="nc-hstep-txt"><?php esc_html_e( 'Генерация', 'neurocross-ai' ); ?></span>
									</button>
								</div>

								<!-- STEP 1 -->
								<div class="nc-step-box nc-step-active" id="nc-wizard-step-1">
									<div class="nc-step-header">
										<div>
											<h3><?php esc_html_e( 'Выберите тип рекомендаций', 'neurocross-ai' ); ?></h3>
											<p class="nc-muted"><?php esc_html_e( 'Определите сценарий подбора для вашего каталога — комплекты или более дорогие аналоги.', 'neurocross-ai' ); ?></p>
										</div>
									</div>
									<?php $active_target = ( 'upsells' === ( $settings['target_field'] ?? 'crosssells' ) ) ? 'upsells' : 'crosssells'; ?>
									<div class="nc-type-cards">
										<label class="nc-type-card <?php echo 'crosssells' === $active_target ? 'active' : ''; ?>">
											<div class="nc-type-head">
												<input type="radio" name="pro_target_type" value="crosssells" <?php checked( $active_target, 'crosssells' ); ?>>
												<span class="nc-type-badge"><?php esc_html_e( 'Комплектующие', 'neurocross-ai' ); ?></span>
											</div>
											<span class="nc-type-title"><?php esc_html_e( 'Кросс-сейлы (Cross-Sells)', 'neurocross-ai' ); ?></span>
											<span class="nc-type-desc"><?php esc_html_e( 'Дополняющие товары из других категорий, которые покупают в комплекте. Прямые аналоги автоматически исключаются.', 'neurocross-ai' ); ?></span>
											<div class="nc-type-diagram"><span>Товар</span><i>→</i><span>+ Аксессуар</span><i>+</i><span>Комплектующие</span></div>
										</label>
										<label class="nc-type-card <?php echo 'upsells' === $active_target ? 'active' : ''; ?>">
											<div class="nc-type-head">
												<input type="radio" name="pro_target_type" value="upsells" <?php checked( $active_target, 'upsells' ); ?>>
												<span class="nc-type-badge"><?php esc_html_e( 'Средний чек', 'neurocross-ai' ); ?></span>
											</div>
											<span class="nc-type-title"><?php esc_html_e( 'Апсейлы (Upsells)', 'neurocross-ai' ); ?></span>
											<span class="nc-type-desc"><?php esc_html_e( 'Более дорогие и премиальные аналоги из той же категории (+5%…+150% к цене текущего товара).', 'neurocross-ai' ); ?></span>
											<div class="nc-type-diagram"><span>Базовая модель</span><i>→</i><span>↑ Премиум-аналог</span></div>
										</label>
									</div>
									<div class="nc-actions-row">
										<button type="button" id="nc-btn-step1-type-next" class="nc-btn nc-btn-primary"><?php esc_html_e( 'Далее: Выбор ИИ-движка →', 'neurocross-ai' ); ?></button>
									</div>
								</div>

								<!-- STEP 2 -->
								<div class="nc-step-box nc-step-locked" id="nc-wizard-step-2">
									<div class="nc-step-header">
										<div>
											<h3><?php esc_html_e( 'Аппаратная диагностика и выбор ИИ-движка', 'neurocross-ai' ); ?></h3>
											<p class="nc-muted"><?php esc_html_e( 'Нейросеть работает локально в вашем браузере без сторонних API-ключей и подписок.', 'neurocross-ai' ); ?></p>
										</div>
										<button type="button" class="nc-btn nc-btn-glass nc-btn-sm nc-back-btn" data-goto="1">← <?php esc_html_e( 'Назад', 'neurocross-ai' ); ?></button>
									</div>

									<div id="nc-gpu-hardware-box" class="nc-glass-alert nc-alert-success" style="margin:12px 0 16px;">
										<span><strong><?php esc_html_e( 'Диагностика видеокарты:', 'neurocross-ai' ); ?></strong> <span id="nc-gpu-model-text"><?php esc_html_e( 'Определение модели GPU...', 'neurocross-ai' ); ?></span></span>
									</div>

									<div class="nc-grid-2" style="margin-bottom:16px;">
										<div class="nc-field">
											<label>
												<?php esc_html_e( 'Модель нейросети WebLLM', 'neurocross-ai' ); ?>
												<?php if ( ! $is_pro ) : ?>
													<a href="#tab-pro" class="nc-go-pro-tab" style="font-size:11.5px; color:var(--nc-olive); margin-left:6px;"><?php esc_html_e( '(10+ моделей до 14B в PRO)', 'neurocross-ai' ); ?></a>
												<?php endif; ?>
											</label>
											<select name="ai_model" id="nc-ai-model">
												<?php foreach ( $ai_models as $m_id => $m_info ) : ?>
													<option value="<?php echo esc_attr( $m_id ); ?>" data-vram="<?php echo (int) ( $m_info['vram_mb'] ?? 1000 ); ?>">
														<?php echo esc_html( $m_info['label'] ); ?>
													</option>
												<?php endforeach; ?>
											</select>
											<div style="margin-top:10px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
												<label class="nc-toggle" style="margin-bottom:0; font-size:12px;">
													<input type="checkbox" id="nc-show-all-models" value="1">
													<span><?php esc_html_e( 'Показать все модели (отключить автофильтр VRAM)', 'neurocross-ai' ); ?></span>
												</label>
												<span id="nc-vram-filter-badge" style="font-size:11.5px; color:var(--nc-text-muted);"></span>
											</div>
											<div id="nc-vram-disclaimer" class="nc-glass-alert nc-alert-warning" style="display:none; margin-top:10px; margin-bottom:0; font-size:12px;">
												<span><strong><?php esc_html_e( 'Внимание:', 'neurocross-ai' ); ?></strong> <?php esc_html_e( 'Запуск тяжёлой модели при нехватке видеопамяти (VRAM) может замедлить вкладку браузера.', 'neurocross-ai' ); ?></span>
											</div>
										</div>
										<div class="nc-field">
											<label><?php esc_html_e( 'Буфер WebGPU и кэш браузера', 'neurocross-ai' ); ?></label>
											<div id="nc-storage-quota-info" class="nc-quota-box"><?php esc_html_e( 'Проверка...', 'neurocross-ai' ); ?></div>
										</div>
									</div>

									<div class="nc-engine-grid">
										<div class="nc-engine-card">
											<span class="nc-engine-tag"><?php esc_html_e( 'Максимальная точность', 'neurocross-ai' ); ?></span>
											<h4><?php esc_html_e( 'ИИ в браузере (WebGPU)', 'neurocross-ai' ); ?></h4>
											<p><?php esc_html_e( 'Схема «Комплект + проверка 1-на-1» на вашей видеокарте. Поддерживает самообучение по правкам.', 'neurocross-ai' ); ?></p>
											<button type="button" id="nc-btn-step2-gpu" class="nc-btn nc-btn-primary nc-btn-sm"><?php esc_html_e( 'Запустить WebGPU ИИ', 'neurocross-ai' ); ?></button>
										</div>
										<div class="nc-engine-card">
											<span class="nc-engine-tag"><?php esc_html_e( 'Для слабых ПК · ~120 МБ', 'neurocross-ai' ); ?></span>
											<h4><?php esc_html_e( 'Лёгкий Семантический ИИ', 'neurocross-ai' ); ?></h4>
											<p><?php esc_html_e( 'Работает на любом процессоре без видеокарты. Быстро сопоставляет категории по смыслу.', 'neurocross-ai' ); ?></p>
											<button type="button" id="nc-btn-step2-embed" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( 'Запустить Лёгкий ИИ', 'neurocross-ai' ); ?></button>
										</div>
										<div class="nc-engine-card">
											<span class="nc-engine-tag"><?php esc_html_e( 'Мгновенно · Без загрузки', 'neurocross-ai' ); ?></span>
											<h4><?php esc_html_e( 'Серверный подбор', 'neurocross-ai' ); ?></h4>
											<p><?php esc_html_e( 'Использует алгоритмы сервера без нагрузки на браузер. Подходит для ручной сборки матрицы.', 'neurocross-ai' ); ?></p>
											<button type="button" id="nc-btn-step2-server" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( 'Серверный режим', 'neurocross-ai' ); ?></button>
										</div>
									</div>

									<div class="nc-progress-wrap" id="nc-step2-mode-progress-wrap" style="display:none;">
										<div class="nc-progress-bar"><div class="nc-progress-fill" id="nc-step2-mode-progress" style="width:0%"></div></div>
										<div class="nc-progress-text" id="nc-step2-mode-status"></div>
									</div>
								</div>

							<div class="nc-step-box nc-step-locked" id="nc-wizard-step-3">
								<div class="nc-step-header">
									<div>
										<span class="nc-step-badge"><?php esc_html_e( 'ШАГ №3', 'neurocross-ai' ); ?></span>
										<h3>
											<?php esc_html_e( 'Динамическая матрица категорий', 'neurocross-ai' ); ?>
											<?php if ( ! $is_pro ) : ?>
												<small style="font-size:12px; color:#10b981; font-weight:600; margin-left:6px;"><?php esc_html_e( '(В Free: до 2 целевых категорий на раздел)', 'neurocross-ai' ); ?></small>
											<?php endif; ?>
										</h3>
									</div>
									<button type="button" class="nc-btn nc-btn-glass nc-btn-sm nc-back-btn" data-goto="2">← <?php esc_html_e( 'Назад', 'neurocross-ai' ); ?></button>
								</div>

								<?php $saved_scope = NC_Matcher::get_matrix_scope(); ?>
								<div class="nc-scope-switcher" style="display:flex; flex-wrap:wrap; gap:10px; margin:12px 0 14px; padding:12px 14px; border-radius:14px; background:var(--nc-bg-step); border:1px solid var(--nc-border-card); align-items:center;">
									<span style="font-weight:700; font-size:13px; margin-right:6px; color:var(--nc-text-label);"><?php esc_html_e( 'Уровень связывания:', 'neurocross-ai' ); ?></span>
									<label style="display:inline-flex; align-items:center; gap:7px; cursor:pointer; font-size:13px; font-weight:600; padding:7px 14px; border-radius:10px; background:var(--nc-bg-input); border:1px solid var(--nc-border-input);">
										<input type="radio" name="nc_matrix_scope" value="parents" <?php checked( $saved_scope, 'parents' ); ?>>
										<span><?php esc_html_e( 'Родительские разделы', 'neurocross-ai' ); ?></span>
									</label>
									<label style="display:inline-flex; align-items:center; gap:7px; cursor:pointer; font-size:13px; font-weight:600; padding:7px 14px; border-radius:10px; background:var(--nc-bg-input); border:1px solid var(--nc-border-input);">
										<input type="radio" name="nc_matrix_scope" value="subcategories" <?php checked( $saved_scope, 'subcategories' ); ?>>
										<span><?php esc_html_e( 'Подкатегории (включая подразделы)', 'neurocross-ai' ); ?></span>
									</label>
								</div>

								<div class="nc-substeps-grid">
									<div class="nc-substep-card nc-substep-active" id="nc-step3-sub1">
										<div class="nc-substep-head">
											<span class="nc-substep-num">3.1</span>
											<div>
												<h4 class="nc-substep-title"><?php esc_html_e( 'Обучение ИИ (калибровка на 10 категориях)', 'neurocross-ai' ); ?></h4>
												<span class="nc-substep-status" id="nc-step3-profile-badge"><?php esc_html_e( 'Образ ещё не сохранён', 'neurocross-ai' ); ?></span>
											</div>
										</div>
										<p class="nc-substep-desc">
											<?php esc_html_e( '1) Нажмите «Запустить обучение» — ИИ разберёт первые 10 разделов. 2) Ниже в таблице кликами по пилюлям поправьте 2–3 строки так, как должно быть в вашем магазине. 3) Нажмите «Сохранить образ обучения» — ИИ запомнит ваш стиль и применит его ко всему каталогу.', 'neurocross-ai' ); ?>
										</p>
										<div class="nc-actions-row" style="flex-wrap:wrap; gap:8px; margin-top:12px;">
											<button type="button" id="nc-btn-step3-test10" class="nc-btn nc-btn-primary nc-btn-sm"><?php esc_html_e( '1. Запустить обучение (10 категорий)', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-save-profile" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( '2. Сохранить образ обучения', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-skip-train" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( 'Пропустить обучение →', 'neurocross-ai' ); ?></button>
										</div>
									</div>

									<div class="nc-substep-card" id="nc-step3-sub2">
										<div class="nc-substep-head">
											<span class="nc-substep-num">3.2</span>
											<div>
												<h4 class="nc-substep-title"><?php esc_html_e( 'Запуск связки всего каталога', 'neurocross-ai' ); ?></h4>
												<span class="nc-substep-status" id="nc-step3-run-badge"><?php esc_html_e( 'Готово к запуску', 'neurocross-ai' ); ?></span>
											</div>
										</div>
										<p class="nc-substep-desc">
											<?php esc_html_e( 'Запустите полную генерацию карты связей (или продолжите с 11-й категории после обучения) с опорой на сохранённый образ. Затем при желании включите двусторонние связи и сохраните карту.', 'neurocross-ai' ); ?>
										</p>
										<div class="nc-actions-row" style="flex-wrap:wrap; gap:8px; margin-top:12px;">
											<button type="button" id="nc-btn-step3-generate" class="nc-btn nc-btn-accent nc-btn-sm"><?php esc_html_e( 'Запустить связку всего каталога', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-resume" class="nc-btn nc-btn-primary nc-btn-sm" style="display:none;"><?php esc_html_e( 'Продолжить по образу обучения', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-stop" class="nc-btn nc-btn-del nc-btn-sm" style="display:none;"><?php esc_html_e( 'Остановить ИИ', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-symmetrize" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( 'Двусторонние (А ⇄ Б)', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-clear" class="nc-btn nc-btn-del nc-btn-sm"><?php esc_html_e( 'Очистить', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step3-save" class="nc-btn nc-btn-primary nc-btn-sm"><?php esc_html_e( 'Сохранить карту → Шаг №4', 'neurocross-ai' ); ?></button>
										</div>
									</div>
								</div>

								<div class="nc-progress-wrap" id="nc-step3-matrix-progress-wrap" style="display:none;">
									<div class="nc-progress-bar"><div class="nc-progress-fill" id="nc-step3-matrix-progress" style="width:0%"></div></div>
									<div class="nc-progress-text" id="nc-step3-matrix-status"></div>
								</div>

								<div id="nc-ai-live-panel" style="display:none;">
									<div class="nc-ai-live-head">
										<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
											<span class="nc-ai-live-badge" id="nc-ai-live-stage">WebGPU ИИ</span>
											<span class="nc-ai-learned-pill" id="nc-ai-live-learned" style="display:none;"></span>
										</div>
										<span style="font-size:12px; opacity:0.85; font-weight:600;" id="nc-ai-live-stats"></span>
									</div>
									<div class="nc-ai-live-ideas" id="nc-ai-live-ideas" style="display:none;"></div>
									<div class="nc-ai-live-current" id="nc-ai-live-current"></div>
									<div class="nc-ai-live-batch" id="nc-ai-live-batch"></div>
									<div id="nc-ai-live-log"></div>
								</div>

								<div id="nc-step3-matrix-editor" style="display:none; margin-top:16px;">
									<div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:12px; flex-wrap:wrap;">
										<div class="nc-global-search-box"><input type="text" id="nc-matrix-search" placeholder=" <?php esc_attr_e( 'Поиск по категории...', 'neurocross-ai' ); ?><button type="button" class="nc-global-search-clear" id="nc-matrix-search-clear" title="Очистить поиск" style="display:none;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button></div>" style="flex:1; min-width:240px; padding:8px 12px; border-radius:10px;">
										<div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
											<select id="nc-new-matrix-source" style="max-width:240px;"></select>
											<button type="button" id="nc-btn-add-matrix-row" class="nc-btn nc-btn-glass">+ <?php esc_html_e( 'Добавить раздел', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-matrix-fullscreen" class="nc-btn nc-btn-glass" title="<?php esc_attr_e( 'Развернуть матрицу на весь экран (Esc для выхода)', 'neurocross-ai' ); ?>">⤢ <?php esc_html_e( 'На весь экран', 'neurocross-ai' ); ?></button>
										</div>
									</div>
									<div id="nc-ai-matrix-rows"></div>
								</div>
							</div>

							<div class="nc-step-box nc-step-locked" id="nc-wizard-step-4">
								<div class="nc-step-header">
									<div>
										<span class="nc-step-badge"><?php esc_html_e( 'ШАГ №4', 'neurocross-ai' ); ?></span>
										<h3>
											<?php esc_html_e( 'Data-Driven анализ характеристик (атрибутов) по значениям в БД', 'neurocross-ai' ); ?>
											<?php if ( ! $is_pro ) : ?>
												<small style="font-size:12px; color:#10b981; font-weight:600; margin-left:6px;"><?php esc_html_e( '(В Free: проверка топ-5 атрибутов)', 'neurocross-ai' ); ?></small>
											<?php endif; ?>
										</h3>
									</div>
									<button type="button" class="nc-btn nc-btn-glass nc-btn-sm nc-back-btn" data-goto="3">← <?php esc_html_e( 'Назад', 'neurocross-ai' ); ?></button>
								</div>

								<div class="nc-substeps-grid">
									<div class="nc-substep-card nc-substep-active" id="nc-step4-sub1">
										<div class="nc-substep-head">
											<span class="nc-substep-num">4.1</span>
											<div>
												<h4 class="nc-substep-title"><?php esc_html_e( 'Обучение ИИ на первых 8 характеристиках', 'neurocross-ai' ); ?></h4>
												<span class="nc-substep-status" id="nc-step4-profile-badge"><?php esc_html_e( 'Образ ещё не сохранён', 'neurocross-ai' ); ?></span>
											</div>
										</div>
										<p class="nc-substep-desc">
											<?php esc_html_e( '1) Нажмите «Обучить на 8 характеристиках» — ИИ распределит роли (размер, бренд, стиль, материал, игнорировать). 2) Подправьте 2–3 роли в списке ниже под логику вашего каталога. 3) Нажмите «Сохранить образ обучения» — нейросеть применит ваши правила к остальным атрибутам.', 'neurocross-ai' ); ?>
										</p>
										<div class="nc-actions-row" style="flex-wrap:wrap; gap:8px; margin-top:12px;">
											<button type="button" id="nc-btn-step4-train" class="nc-btn nc-btn-primary nc-btn-sm"><?php esc_html_e( '1. Обучить на 8 характеристиках', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step4-save-profile" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( '2. Сохранить образ обучения', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step4-skip-train" class="nc-btn nc-btn-glass nc-btn-sm"><?php esc_html_e( 'Пропустить обучение →', 'neurocross-ai' ); ?></button>
										</div>
									</div>

									<div class="nc-substep-card" id="nc-step4-sub2">
										<div class="nc-substep-head">
											<span class="nc-substep-num">4.2</span>
											<div>
												<h4 class="nc-substep-title"><?php esc_html_e( 'Полный анализ характеристик и сохранение', 'neurocross-ai' ); ?></h4>
												<span class="nc-substep-status" id="nc-step4-run-badge"><?php esc_html_e( 'Готово к запуску', 'neurocross-ai' ); ?></span>
											</div>
										</div>
										<p class="nc-substep-desc">
											<?php esc_html_e( 'Запустите анализ всех характеристик каталога с учётом сохранённого образа обучения, проверьте итоговые роли и переходите к генерации связей товаров на Шаге №5.', 'neurocross-ai' ); ?>
										</p>
										<div class="nc-actions-row" style="flex-wrap:wrap; gap:8px; margin-top:12px;">
											<button type="button" id="nc-btn-step4-analyze" class="nc-btn nc-btn-accent nc-btn-sm"><?php esc_html_e( 'Запустить анализ всех характеристик', 'neurocross-ai' ); ?></button>
											<button type="button" id="nc-btn-step4-save" class="nc-btn nc-btn-primary nc-btn-sm"><?php esc_html_e( 'Сохранить роли → Шаг №5', 'neurocross-ai' ); ?></button>
										</div>
									</div>
								</div>

								<div class="nc-progress-wrap" id="nc-step4-attrs-progress-wrap" style="display:none;">
									<div class="nc-progress-bar"><div class="nc-progress-fill" id="nc-step4-attrs-progress" style="width:0%"></div></div>
									<div class="nc-progress-text" id="nc-step4-attrs-status"></div>
								</div>

								<div id="nc-step4-attrs-limit-notice" style="display:none; margin-top:12px;"></div>

								<div id="nc-step4-attrs-editor" style="display:none; margin-top:16px;">
									<div id="nc-ai-attrs-rows" style="max-height: 380px; overflow-y: auto; padding-right: 6px;"></div>
								</div>
							</div>

							<div class="nc-step-box nc-step-locked" id="nc-wizard-step-5">
								<div class="nc-step-header">
									<div>
										<span class="nc-step-badge"><?php esc_html_e( 'ШАГ №5', 'neurocross-ai' ); ?></span>
										<h3>
											<?php esc_html_e( 'Строгость подбора и фоновая синхронизация каталога', 'neurocross-ai' ); ?>
											<?php if ( ! $is_pro ) : ?>
												<small style="font-size:12px; color:#10b981; font-weight:600; margin-left:6px;"><?php echo esc_html( sprintf( __( '(В Free: первые %d товаров)', 'neurocross-ai' ), NEUROCROSS_FREE_LIMIT ) ); ?></small>
											<?php endif; ?>
										</h3>
									</div>
									<button type="button" class="nc-btn nc-btn-glass nc-btn-sm nc-back-btn" data-goto="4">← <?php esc_html_e( 'Назад', 'neurocross-ai' ); ?></button>
								</div>

								<div class="nc-grid-2" style="margin-top:14px;">
									<div class="nc-field">
										<label><?php esc_html_e( 'Порог совместимости (баллы):', 'neurocross-ai' ); ?></label>
										<select name="min_match_score" id="nc-step5-min-score">
											<option value="15" <?php selected( (int) ( $settings['min_match_score'] ?? 25 ), 15 ); ?>><?php esc_html_e( 'Мягкий (от 15 б.)', 'neurocross-ai' ); ?></option>
											<option value="25" <?php selected( (int) ( $settings['min_match_score'] ?? 25 ), 25 ); ?>><?php esc_html_e( 'Сбалансированный (от 25 б.)', 'neurocross-ai' ); ?></option>
											<option value="40" <?php selected( (int) ( $settings['min_match_score'] ?? 25 ), 40 ); ?>><?php esc_html_e( 'Строгий (от 40 б.)', 'neurocross-ai' ); ?></option>
											<option value="65" <?php selected( (int) ( $settings['min_match_score'] ?? 25 ), 65 ); ?>><?php esc_html_e( 'Ультра-строгий (от 65 б.)', 'neurocross-ai' ); ?></option>
										</select>
									</div>
									<div class="nc-field">
										<label><?php esc_html_e( 'Если точная пара не найдена:', 'neurocross-ai' ); ?></label>
										<select name="orphan_mode" id="nc-step5-orphan-mode">
											<option value="skip" <?php selected( $settings['orphan_mode'] ?? 'skip', 'skip' ); ?>><?php esc_html_e( 'Пропустить товар', 'neurocross-ai' ); ?></option>
											<option value="fill_popular" <?php selected( $settings['orphan_mode'] ?? 'skip', 'fill_popular' ); ?>><?php esc_html_e( 'Дополнить подходящими из целевой рубрики', 'neurocross-ai' ); ?></option>
										</select>
									</div>
								</div>

								<div class="nc-actions-row">
									<button type="button" id="nc-btn-run-autopilot" class="nc-btn nc-btn-primary"> <?php esc_html_e( 'Запустить фоновую синхронизацию (Можно закрыть вкладку)', 'neurocross-ai' ); ?></button>
									<button type="button" id="nc-btn-stop-autopilot" class="nc-btn nc-btn-del" style="display:none;"><?php esc_html_e( 'Остановить', 'neurocross-ai' ); ?></button>
								</div>

								<div class="nc-progress-wrap" id="nc-ai-run-progress-wrap" style="display:none; margin-top:14px;">
									<div class="nc-progress-bar"><div class="nc-progress-fill" id="nc-ai-run-progress" style="width:0%"></div></div>
									<div class="nc-progress-text" id="nc-ai-run-status"></div>
								</div>

								<div id="nc-ai-preview" class="nc-ai-results" style="margin-top:14px;"></div>
							</div>
						</div>
					</section>

					<section id="tab-display" class="nc-panel">
						<div class="nc-glass-card">
							<h2> <?php esc_html_e( 'Конструктор вывода: Шорткод и Слайдер Swiper', 'neurocross-ai' ); ?></h2>
							<p class="nc-muted"><?php esc_html_e( 'Настройте отображение блока сопутствующих товаров:', 'neurocross-ai' ); ?></p>

							<div class="nc-glass-alert nc-alert-success">
								 <strong><?php esc_html_e( 'Обнаружена тема:', 'neurocross-ai' ); ?> <code><?php echo esc_html( $theme_profile['detected_name'] ); ?></code></strong>
							</div>

							<div class="nc-grid-3">
								<div class="nc-field">
									<label><?php esc_html_e( 'Формат вывода:', 'neurocross-ai' ); ?></label>
									<select name="display_layout" id="nc-sc-layout">
										<option value="slider" <?php selected( $settings['display_layout'], 'slider' ); ?>> <?php esc_html_e( 'Слайдер Swiper', 'neurocross-ai' ); ?></option>
										<option value="grid" <?php selected( $settings['display_layout'], 'grid' ); ?>> <?php esc_html_e( 'Сетка', 'neurocross-ai' ); ?></option>
									</select>
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Источник товаров:', 'neurocross-ai' ); ?></label>
									<select name="display_source" id="nc-sc-source">
										<option value="auto" <?php selected( $settings['display_source'], 'auto' ); ?>><?php esc_html_e( 'Авто (Кросс-сейлы + Апсейлы)', 'neurocross-ai' ); ?></option>
										<option value="crosssells" <?php selected( $settings['display_source'], 'crosssells' ); ?>><?php esc_html_e( 'Только Кросс-сейлы', 'neurocross-ai' ); ?></option>
										<option value="upsells" <?php selected( $settings['display_source'], 'upsells' ); ?>><?php esc_html_e( 'Только Апсейлы', 'neurocross-ai' ); ?></option>
									</select>
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Заголовок блока:', 'neurocross-ai' ); ?></label>
									<input type="text" name="block_title" id="nc-sc-title" value="<?php echo esc_attr( $settings['block_title'] ); ?>">
								</div>
							</div>

							<div class="nc-grid-3" style="margin-top:16px;">
								<div class="nc-field">
									<label><?php esc_html_e( 'Лимит товаров:', 'neurocross-ai' ); ?></label>
									<input type="number" name="max_items" id="nc-sc-limit" value="<?php echo (int) $settings['max_items']; ?>" min="1" max="24">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Колонок на ПК:', 'neurocross-ai' ); ?></label>
									<input type="number" name="columns" id="nc-sc-columns" value="<?php echo (int) $settings['columns']; ?>" min="2" max="6">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'CSS селектор:', 'neurocross-ai' ); ?></label>
									<input type="text" name="theme_list_selector" id="nc-sc-selector" value="<?php echo esc_attr( $settings['theme_list_selector'] ); ?>">
								</div>
							</div>

							<hr style="border:none; border-top:1px solid rgba(255,255,255,0.1); margin:22px 0;">

							<h3> <?php esc_html_e( 'Настройка стрелок Swiper-слайдера', 'neurocross-ai' ); ?></h3>
							<div class="nc-grid-5" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:16px;">
								<div class="nc-field">
									<label><?php esc_html_e( 'Цвет иконки:', 'neurocross-ai' ); ?></label>
									<input type="color" name="arrow_color" id="nc-sc-arrow-color" value="<?php echo esc_attr( $settings['arrow_color'] ); ?>" style="height:40px; width:100%; border-radius:10px; cursor:pointer;">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Фон кнопки:', 'neurocross-ai' ); ?></label>
									<input type="color" name="arrow_bg" id="nc-sc-arrow-bg" value="<?php echo esc_attr( $settings['arrow_bg'] ); ?>" style="height:40px; width:100%; border-radius:10px; cursor:pointer;">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Размер иконки (px):', 'neurocross-ai' ); ?></label>
									<input type="number" name="arrow_size" id="nc-sc-arrow-size" value="<?php echo (int) $settings['arrow_size']; ?>" min="10" max="48">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Padding (px):', 'neurocross-ai' ); ?></label>
									<input type="number" name="arrow_pad" id="nc-sc-arrow-pad" value="<?php echo (int) $settings['arrow_pad']; ?>" min="4" max="40">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Скругление (px):', 'neurocross-ai' ); ?></label>
									<input type="number" name="arrow_radius" id="nc-sc-arrow-radius" value="<?php echo (int) $settings['arrow_radius']; ?>" min="0" max="100">
								</div>
							</div>

							<hr style="border:none; border-top:1px solid rgba(255,255,255,0.1); margin:22px 0;">

							<h3> <?php esc_html_e( 'Автоматический вывод блока в теме', 'neurocross-ai' ); ?></h3>
							<label class="nc-toggle">
								<input type="checkbox" name="show_on_single" value="1" <?php checked( ! empty( $settings['show_on_single'] ) ); ?>>
								<span><strong><?php esc_html_e( 'Включить автоматический вывод блока в карточке товара', 'neurocross-ai' ); ?></strong></span>
							</label>

							<div class="nc-grid-2" style="margin-top:12px;">
								<div class="nc-field">
									<label><?php esc_html_e( 'Позиция вывода (Hook):', 'neurocross-ai' ); ?></label>
									<select name="display_hook">
										<option value="auto_theme" <?php selected( $settings['display_hook'], 'auto_theme' ); ?>> <?php echo esc_html( $theme_profile['label'] . ' (' . $theme_profile['hook'] . ')' ); ?></option>
										<option value="woocommerce_after_single_product_summary" <?php selected( $settings['display_hook'], 'woocommerce_after_single_product_summary' ); ?>>woocommerce_after_single_product_summary</option>
										<option value="woocommerce_after_single_product" <?php selected( $settings['display_hook'], 'woocommerce_after_single_product' ); ?>>woocommerce_after_single_product</option>
										<option value="woocommerce_single_product_summary" <?php selected( $settings['display_hook'], 'woocommerce_single_product_summary' ); ?>>woocommerce_single_product_summary</option>
										<option value="woocommerce_after_add_to_cart_form" <?php selected( $settings['display_hook'], 'woocommerce_after_add_to_cart_form' ); ?>>woocommerce_after_add_to_cart_form</option>
										<option value="woocommerce_after_cart" <?php selected( $settings['display_hook'], 'woocommerce_after_cart' ); ?>>woocommerce_after_cart</option>
									</select>
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Приоритет:', 'neurocross-ai' ); ?></label>
									<input type="number" name="display_priority" value="<?php echo (int) $settings['display_priority']; ?>" min="1" max="99">
								</div>
							</div>

							<hr style="border:none; border-top:1px solid rgba(255,255,255,0.1); margin:22px 0;">

							<h3> <?php esc_html_e( 'Коды для вставки', 'neurocross-ai' ); ?></h3>
							<div class="nc-grid-2">
								<div class="nc-field">
									<label><?php esc_html_e( 'Шорткод:', 'neurocross-ai' ); ?></label>
									<div class="nc-copy-row">
										<input type="text" id="nc-shortcode-plain" readonly value="">
										<button type="button" class="nc-btn nc-btn-glass nc-copy-btn" data-target="#nc-shortcode-plain"><?php esc_html_e( 'Копировать', 'neurocross-ai' ); ?></button>
									</div>
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'PHP код:', 'neurocross-ai' ); ?></label>
									<div class="nc-copy-row">
										<input type="text" id="nc-shortcode-php" readonly value="">
										<button type="button" class="nc-btn nc-btn-glass nc-copy-btn" data-target="#nc-shortcode-php"><?php esc_html_e( 'Копировать PHP', 'neurocross-ai' ); ?></button>
									</div>
								</div>
							</div>

							<button type="submit" class="nc-btn nc-btn-primary" style="margin-top:20px;"> <?php esc_html_e( 'Сохранить настройки', 'neurocross-ai' ); ?></button>
						</div>
					</section>

					<section id="tab-rollback" class="nc-panel">
						<div class="nc-glass-card">
							<h2><?php esc_html_e( 'Откат изменений и Очистка', 'neurocross-ai' ); ?></h2>
							<p class="nc-muted"><?php esc_html_e( 'Управление точками восстановления каталога:', 'neurocross-ai' ); ?></p>

							<div class="nc-progress-wrap" id="nc-rollback-progress-wrap" style="display:none;">
								<div class="nc-progress-bar">
									<div class="nc-progress-fill nc-fill-amber" id="nc-rollback-progress" style="width:0%"></div>
								</div>
								<div class="nc-progress-text" id="nc-rollback-status"><?php esc_html_e( 'Подготовка...', 'neurocross-ai' ); ?></div>
							</div>

							<div class="nc-actions-row">
								<button type="button" id="nc-btn-rollback" class="nc-btn nc-btn-warning">
									<?php esc_html_e( 'Откатить изменения', 'neurocross-ai' ); ?>
								</button>
								<button type="button" id="nc-btn-wipe-all" class="nc-btn nc-btn-del">
									 <?php esc_html_e( 'Очистить все связи', 'neurocross-ai' ); ?>
								</button>
							</div>
						</div>
					</section>

					<section id="tab-radar" class="nc-panel">
						<div class="nc-glass-card">
							<h2> <?php esc_html_e( 'Общие настройки и Автосинхронизация (2 пути)', 'neurocross-ai' ); ?></h2>
							<div class="nc-grid-2">
								<div style="<?php echo ! $is_pro ? 'opacity:0.78;' : ''; ?>">
									<div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
										<h3 style="margin:0;">1. <?php esc_html_e( 'Путь №1: Автоподбор при добавлении / импорте товара', 'neurocross-ai' ); ?></h3>
										<span class="nc-pill-pro"><?php echo $is_pro ? 'PRO ACTIVE' : 'PRO'; ?></span>
									</div>

									<?php if ( ! $is_pro ) : ?>
										<div class="nc-glass-alert nc-alert-info" style="font-size:12.5px; margin-bottom:12px;">
											<?php esc_html_e( 'Автоматическая перелинковка по расписанию CRON и при добавлении/импорте новых товаров доступна только в версии PRO.', 'neurocross-ai' ); ?>
											<a href="#tab-pro" class="nc-go-pro-tab" style="color:#10b981; font-weight:700; margin-left:4px;"><?php esc_html_e( 'Перейдите на PRO ', 'neurocross-ai' ); ?></a>
										</div>
									<?php endif; ?>

									<label class="nc-toggle">
										<input type="checkbox" name="auto_sync_supplier" value="1" <?php checked( $is_pro && ! empty( $settings['auto_sync_supplier'] ) ); ?> <?php disabled( ! $is_pro, true ); ?>>
										<span><strong><?php esc_html_e( 'Автоматически подбирать комплектующие при добавлении нового товара (вручную или после импорта)', 'neurocross-ai' ); ?></strong></span>
									</label>
									<div class="nc-glass-alert nc-alert-warning" style="font-size:12.5px; margin:8px 0 18px;">
										 <strong><?php esc_html_e( 'Важно при массовом импорте:', 'neurocross-ai' ); ?></strong>
										<?php esc_html_e( 'При загрузке больших прайс-листов (WP All Import, 1С, RS API, WasserKraft) мгновенный пересчет связей на каждый новый товар может замедлять скорость импорта. Для крупных выгрузок отключайте эту галочку и используйте Путь №2 (CRON) или запуск Мастера после окончания импорта.', 'neurocross-ai' ); ?>
									</div>

									<div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
										<h3 style="margin:0;">2. <?php esc_html_e( 'Путь №2: Автосинхронизация по расписанию CRON', 'neurocross-ai' ); ?></h3>
										<span class="nc-pill-pro"><?php echo $is_pro ? 'PRO ACTIVE' : 'PRO'; ?></span>
									</div>

									<label class="nc-toggle">
										<input type="checkbox" name="enable_cron_sync" value="1" <?php checked( $is_pro && ! empty( $settings['enable_cron_sync'] ) ); ?> <?php disabled( ! $is_pro, true ); ?>>
										<span><strong><?php esc_html_e( 'Включить периодическую фоновую синхронизацию по CRON', 'neurocross-ai' ); ?></strong></span>
									</label>

									<div class="nc-field" style="margin-top:10px;">
										<label><?php esc_html_e( 'Интервал запуска:', 'neurocross-ai' ); ?></label>
										<select name="cron_interval" <?php disabled( ! $is_pro, true ); ?>>
											<option value="nc_every_6h" <?php selected( $settings['cron_interval'], 'nc_every_6h' ); ?>><?php esc_html_e( 'Каждые 6 часов', 'neurocross-ai' ); ?></option>
											<option value="nc_every_12h" <?php selected( $settings['cron_interval'], 'nc_every_12h' ); ?>><?php esc_html_e( 'Каждые 12 часов (Рекомендуется)', 'neurocross-ai' ); ?></option>
											<option value="daily" <?php selected( $settings['cron_interval'], 'daily' ); ?>><?php esc_html_e( 'Раз в сутки (24 часа)', 'neurocross-ai' ); ?></option>
										</select>
									</div>

									<div class="nc-field" style="margin-top:12px;">
										<label><?php esc_html_e( 'Готовая команда для серверного планировщика (crontab / ISPmanager / FastPanel):', 'neurocross-ai' ); ?></label>
										<div class="nc-copy-row">
											<input type="text" id="nc-cron-cmd-input" readonly value="<?php echo esc_attr( $cron_cmd ); ?>">
											<button type="button" class="nc-btn nc-btn-glass nc-copy-btn" data-target="#nc-cron-cmd-input"><?php esc_html_e( 'Копировать', 'neurocross-ai' ); ?></button>
										</div>
										<small style="display:block; margin-top:6px;">
											 <a href="<?php echo esc_url( NEUROCROSS_CRON_DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer" style="color:#10b981; font-weight:600;">
												<?php esc_html_e( 'Инструкция по настройке серверного CRON на хостинге / VPS ', 'neurocross-ai' ); ?>
											</a>
										</small>
									</div>
								</div>

								<div>
									<h3><?php esc_html_e( 'Фильтры каталога и запись', 'neurocross-ai' ); ?></h3>
									<label class="nc-toggle">
										<input type="checkbox" name="only_instock" value="1" <?php checked( ! empty( $settings['only_instock'] ) ); ?>>
										<span><?php esc_html_e( 'Только товары в наличии', 'neurocross-ai' ); ?></span>
									</label>
									<label class="nc-toggle">
										<input type="checkbox" name="enable_logging" value="1" <?php checked( ! empty( $settings['enable_logging'] ) ); ?>>
										<span><?php esc_html_e( 'Записывать системный лог', 'neurocross-ai' ); ?></span>
									</label>

									<div class="nc-field" style="margin-top:16px;">
										<label><?php esc_html_e( 'Режим записи:', 'neurocross-ai' ); ?></label>
										<select name="overwrite_mode">
											<option value="replace" <?php selected( $settings['overwrite_mode'], 'replace' ); ?>><?php esc_html_e( 'Обновлять старые рекомендации', 'neurocross-ai' ); ?></option>
											<option value="append" <?php selected( $settings['overwrite_mode'], 'append' ); ?>><?php esc_html_e( 'Добавлять к существующим', 'neurocross-ai' ); ?></option>
											<option value="skip_if_exists" <?php selected( $settings['overwrite_mode'], 'skip_if_exists' ); ?>><?php esc_html_e( 'Не трогать заполненные', 'neurocross-ai' ); ?></option>
										</select>
									</div>

									<div class="nc-field" style="margin-top:16px;">
										<label><?php esc_html_e( 'Стоп-категории:', 'neurocross-ai' ); ?></label>
										<select id="nc-stop-cats" multiple style="height: 130px; padding: 8px;">
											<?php foreach ( $categories as $cat ) : ?>
												<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php selected( in_array( (int) $cat->term_id, $stop_cats, true ) ); ?>>
													 <?php echo esc_html( $cat->name ); ?> (<?php echo (int) $cat->count; ?>)
												</option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>
							</div>
							<button type="submit" class="nc-btn nc-btn-primary" style="margin-top:16px;"> <?php esc_html_e( 'Сохранить настройки', 'neurocross-ai' ); ?></button>
						</div>
					</section>

					<section id="tab-pro" class="nc-panel">
						<?php if ( has_action( 'neurocross_render_pro_license_box' ) ) : ?>
							<?php do_action( 'neurocross_render_pro_license_box', $settings ); ?>
						<?php endif; ?>

						<div class="nc-glass-card">
							<span class="nc-badge-pro-active">NEUROCROSS AI PRO</span>
							<h2 style="font-size: 24px; margin: 14px 0 8px;"><?php esc_html_e( 'Снимите все ограничения с NeuroCross AI PRO', 'neurocross-ai' ); ?></h2>
							<p class="nc-muted" style="max-width: 820px;">
								<?php esc_html_e( 'Версия PRO создана для полноразмерных интернет-магазинов WooCommerce: безлимитное число товаров, глубокая матрица категорий, анализ всех характеристик БД и физическое подключение 10+ флагманских ИИ-моделей (вплоть до видеокарт уровня RTX 5060 Ti 16GB / RTX 4090).', 'neurocross-ai' ); ?>
							</p>

							<table class="nc-glass-table" style="margin: 22px 0;">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Возможность', 'neurocross-ai' ); ?></th>
										<th><?php esc_html_e( 'Бесплатная версия (Free)', 'neurocross-ai' ); ?></th>
										<th>NeuroCross AI PRO</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td><strong><?php esc_html_e( 'Лимит обрабатываемых товаров каталога', 'neurocross-ai' ); ?></strong></td>
										<td><?php esc_html_e( 'До 500 товаров', 'neurocross-ai' ); ?></td>
										<td><strong style="color:#34d399;"><?php esc_html_e( 'Без ограничений (10 000+ товаров)', 'neurocross-ai' ); ?></strong></td>
									</tr>
									<tr>
										<td><strong><?php esc_html_e( 'Целевых категорий для перелинковки (Шаг №3)', 'neurocross-ai' ); ?></strong></td>
										<td><?php esc_html_e( 'Не более 2-х категорий на раздел', 'neurocross-ai' ); ?></td>
										<td><strong style="color:#34d399;"><?php esc_html_e( 'До 10 смежных разделов', 'neurocross-ai' ); ?></strong></td>
									</tr>
									<tr>
										<td><strong><?php esc_html_e( 'Data-Driven анализ характеристик (Шаг №4)', 'neurocross-ai' ); ?></strong></td>
										<td><?php esc_html_e( 'Топ-5 атрибутов магазина', 'neurocross-ai' ); ?></td>
										<td><strong style="color:#34d399;"><?php esc_html_e( 'Все характеристики без лимитов', 'neurocross-ai' ); ?></strong></td>
									</tr>
									<tr>
										<td><strong><?php esc_html_e( 'Доступные локальные модели ИИ (WebGPU)', 'neurocross-ai' ); ?></strong></td>
										<td><?php esc_html_e( '3 простые + 1 средняя (до 2B)', 'neurocross-ai' ); ?></td>
										<td><strong style="color:#34d399;"><?php esc_html_e( '12+ моделей (Llama 3.1 8B, DeepSeek-R1 7B, Qwen 2.5 14B для 16GB VRAM)', 'neurocross-ai' ); ?></strong></td>
									</tr>
									<tr>
										<td><strong><?php esc_html_e( 'Автосинхронизация (CRON и при импорте)', 'neurocross-ai' ); ?></strong></td>
										<td><span style="color:#f87171;"> <?php esc_html_e( 'Недоступно (Только ручной запуск)', 'neurocross-ai' ); ?></span></td>
										<td><strong style="color:#34d399;"> <?php esc_html_e( 'Полная фоновая автоматизация (CRON + Хуки импорта)', 'neurocross-ai' ); ?></strong></td>
									</tr>
								</tbody>
							</table>

							<div class="nc-actions-row">
								<a href="https://neurocross.ru/#pricing" target="_blank" rel="noopener noreferrer" class="nc-btn nc-btn-primary" style="display:inline-block; text-decoration:none;">
									 <?php esc_html_e( 'Купить лицензию NeuroCross AI PRO ', 'neurocross-ai' ); ?>
								</a>
							</div>
						</div>
					</section>

					<section id="tab-support" class="nc-panel">
						<div class="nc-glass-card" style="max-width: 720px;">
							<h2> <?php esc_html_e( 'Служба поддержки (Тикет-система NeuroCross Control)', 'neurocross-ai' ); ?></h2>
							<p class="nc-muted">
								<?php
								echo wp_kses_post(
									sprintf(
										__( 'Отправьте вопрос или сообщение об ошибке напрямую разработчику. Переписка по тикетам в тех.поддержку доступна в <a target="_blank" href="%s">Личном кабинете</a>', 'neurocross-ai' ),
										esc_url( 'https://neurocross.ru/cabinet/' )
									)
								);
								?>
							</p>

							<div class="nc-grid-2">
								<div class="nc-field">
									<label><?php esc_html_e( 'Ваше имя *', 'neurocross-ai' ); ?></label>
									<input type="text" id="nc-ticket-name" placeholder="<?php esc_attr_e( 'Иван', 'neurocross-ai' ); ?>">
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Ваша Почта (Email) *', 'neurocross-ai' ); ?></label>
									<input type="email" id="nc-ticket-email" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>">
								</div>
							</div>

							<div class="nc-grid-2" style="margin-top:12px;">
								<div class="nc-field">
									<label><?php esc_html_e( 'Где удобнее связаться? *', 'neurocross-ai' ); ?></label>
									<select id="nc-ticket-messenger">
										<option value="telegram">Telegram</option>
										<option value="max">MAX (Мессенджер)</option>
									</select>
								</div>
								<div class="nc-field">
									<label><?php esc_html_e( 'Логин или номер в мессенджере *', 'neurocross-ai' ); ?></label>
									<input type="text" id="nc-ticket-contact" placeholder="@username / +79990000000">
								</div>
							</div>

							<div class="nc-field" style="margin-top:12px;">
								<label><?php esc_html_e( 'Сообщение *', 'neurocross-ai' ); ?></label>
								<textarea id="nc-ticket-message" rows="4" style="width:100%;" placeholder="<?php esc_attr_e( 'Опишите ваш вопрос...', 'neurocross-ai' ); ?>"></textarea>
							</div>

							<div class="nc-field" style="margin-top:12px;">
								<label><?php esc_html_e( 'Прикрепить скриншот (Только изображения JPG, PNG, WEBP до 5 МБ):', 'neurocross-ai' ); ?></label>
								<input type="file" id="nc-ticket-image" accept="image/jpeg,image/png,image/webp">
							</div>

							<div class="nc-actions-row">
								<button type="button" id="nc-btn-send-ticket" class="nc-btn nc-btn-primary"> <?php esc_html_e( 'Отправить тикет', 'neurocross-ai' ); ?></button>
							</div>
						</div>
					</section>

					<section id="tab-logs" class="nc-panel">
						<div class="nc-glass-card">
							<div class="nc-log-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
								<h2 style="margin:0;"><?php esc_html_e( 'Журнал работы', 'neurocross-ai' ); ?></h2>
								<div style="display:flex; gap:10px;">
									<button type="button" id="nc-refresh-logs" class="nc-btn nc-btn-glass">↻ <?php esc_html_e( 'Обновить', 'neurocross-ai' ); ?></button>
									<button type="button" id="nc-clear-logs" class="nc-btn nc-btn-del"> <?php esc_html_e( 'Очистить', 'neurocross-ai' ); ?></button>
								</div>
							</div>
							<pre id="nc-log-viewer" class="nc-terminal"><?php echo esc_html( NC_Logger::get_logs( 150 ) ); ?></pre>
						</div>
					</section>
				</form>
				</div><!-- /.nc-workspace -->

				<!-- RIGHT DOCUMENTATION ACCORDIONS PANEL -->
				<aside class="nc-right-docs" id="nc-right-docs" aria-label="<?php esc_attr_e( 'Документация NeuroCross AI', 'neurocross-ai' ); ?>">
					<div class="nc-docs-search-wrap">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
						<input type="search" id="nc-docs-search" placeholder="<?php esc_attr_e( 'Поиск по справке...', 'neurocross-ai' ); ?>">
					</div>

					<div class="nc-docs-box">
						<details class="nc-doc-acc" open>
							<summary class="nc-doc-sum"><?php esc_html_e( 'Быстрый старт (5 шагов)', 'neurocross-ai' ); ?></summary>
							<div class="nc-doc-body">
								<div class="nc-doc-item">
									<span class="nc-doc-ico">1</span>
									<div>
										<strong><?php esc_html_e( 'Тип связей', 'neurocross-ai' ); ?></strong>
										<p><?php esc_html_e( 'Выберите Cross-Sells (комплектующие) или Upsells (более дорогие аналоги).', 'neurocross-ai' ); ?></p>
									</div>
								</div>
								<div class="nc-doc-item">
									<span class="nc-doc-ico">2</span>
									<div>
										<strong><?php esc_html_e( 'Выбор ИИ-движка', 'neurocross-ai' ); ?></strong>
										<p><?php esc_html_e( 'WebGPU для видеокарт, Лёгкий ИИ для слабых ПК или Серверный режим.', 'neurocross-ai' ); ?></p>
									</div>
								</div>
								<div class="nc-doc-item">
									<span class="nc-doc-ico">3</span>
									<div>
										<strong><?php esc_html_e( 'Обучение + Матрица', 'neurocross-ai' ); ?></strong>
										<p><?php esc_html_e( 'Подшаг 3.1: обучите ИИ на 10 категориях и сохраните образ. Подшаг 3.2: свяжите весь каталог.', 'neurocross-ai' ); ?></p>
									</div>
								</div>
								<div class="nc-doc-item">
									<span class="nc-doc-ico">4</span>
									<div>
										<strong><?php esc_html_e( 'Атрибуты и запуск', 'neurocross-ai' ); ?></strong>
										<p><?php esc_html_e( 'Задайте роли характеристик (размер, бренд, стиль) и запустите пакетную генерацию.', 'neurocross-ai' ); ?></p>
									</div>
								</div>
							</div>
						</details>

						<details class="nc-doc-acc">
							<summary class="nc-doc-sum"><?php esc_html_e( 'Обучение ИИ (образ)', 'neurocross-ai' ); ?></summary>
							<div class="nc-doc-body">
								<p class="nc-doc-text"><?php esc_html_e( 'После разбора первых 10 категорий кликами по зелёным/серым пилюлям оставьте в 2–3 строках только идеальные комплектующие и нажмите «Сохранить образ обучения».', 'neurocross-ai' ); ?></p>
								<p class="nc-doc-text"><?php esc_html_e( 'Нейросеть подставит ваши эталоны в каждый следующий запрос (Live Few-Shot) и будет подбирать связи в точности в стиле вашего магазина.', 'neurocross-ai' ); ?></p>
							</div>
						</details>

						<details class="nc-doc-acc">
							<summary class="nc-doc-sum"><?php esc_html_e( 'Cross-Sells vs Upsells', 'neurocross-ai' ); ?></summary>
							<div class="nc-doc-body">
								<p class="nc-doc-text"><strong>Cross-Sells:</strong> <?php esc_html_e( 'дополняющие товары из других разделов (сифоны, крепления, аксессуары). Однотипные товары-заменители отсеиваются автоматически.', 'neurocross-ai' ); ?></p>
								<p class="nc-doc-text"><strong>Upsells:</strong> <?php esc_html_e( 'аналоги из той же категории, но дороже (+5%…+250%) — для повышения среднего чека.', 'neurocross-ai' ); ?></p>
							</div>
						</details>

						<details class="nc-doc-acc">
							<summary class="nc-doc-sum"><?php esc_html_e( 'Движки: WebGPU / CPU', 'neurocross-ai' ); ?></summary>
							<div class="nc-doc-body">
								<p class="nc-doc-text"><strong>WebGPU (Вариант А):</strong> <?php esc_html_e( 'максимальная точность (Phi-3.5, Qwen 2.5, Llama 3.1, DeepSeek-R1) прямо в браузере без API-ключей.', 'neurocross-ai' ); ?></p>
								<p class="nc-doc-text"><strong>Семантический ИИ (Вариант Б):</strong> <?php esc_html_e( 'всего ~120 МБ, работает на любом ноутбуке без видеокарты.', 'neurocross-ai' ); ?></p>
							</div>
						</details>

						<details class="nc-doc-acc">
							<summary class="nc-doc-sum"><?php esc_html_e( 'Откат и Автосинхронизация', 'neurocross-ai' ); ?></summary>
							<div class="nc-doc-body">
								<p class="nc-doc-text"><?php esc_html_e( 'Перед перезаписью связей плагин сохраняет точку отката — вернуть старые связи можно в 1 клик на вкладке «Откат и Очистка». В PRO новые товары после импорта связываются автоматически по CRON.', 'neurocross-ai' ); ?></p>
							</div>
						</details>

						<div class="nc-docs-footer">
							<a href="<?php echo esc_url( NEUROCROSS_CRON_DOCS_URL ); ?>" target="_blank" rel="noopener" class="nc-ai-help-pill">
								<span>AI  Docs</span>
								<span class="nc-help-badge">v<?php echo esc_html( NEUROCROSS_VERSION ); ?></span>
							</a>
						</div>
					</div>
				</aside>
			</div><!-- /.nc-app-shell -->
		</div>

		<script>
		jQuery(document).ready(function($) {
			// 1. Кнопка полной очистки матрицы категорий
			$('#nc-btn-step3-clear').on('click', function(e) {
				e.preventDefault();
				if (!confirm('Очистить матрицу сопоставления категорий? Все текущие привязки разделов будут сброшены, и вы сможете пересобрать их заново.')) {
					return;
				}
				var $btn = $(this);
				$btn.prop('disabled', true);

				$.post(NeuroCrossData.ajax_url, {
					action: 'nc_clear_ai_matrix',
					nonce: NeuroCrossData.nonce
				}, function() {
					$btn.prop('disabled', false);
					$('#nc-ai-matrix-rows .nc-matrix-chip-remove, #nc-ai-matrix-rows .nc-remove-target, #nc-ai-matrix-rows .nc-matrix-row-del').trigger('click');
					$('#nc-ai-matrix-rows').empty();
					$('#nc-step3-matrix-status').html(' <strong>Матрица категорий полностью очищена!</strong>Нажмите «1. Сформировать карту связей разделов» или добавьте нужные разделы вручную.');
					$('#nc-step3-matrix-progress-wrap').show();
					$('#nc-step3-matrix-progress').css('width', '0%');
				});
			});

			// 2. Поиск по целевым категориям в выпадающих списках матрицы (Шаг №3)
			var $popover = $(
				'<div id="nc-cat-search-popover">' +
					'<div class="nc-csp-head">' +
						'<input type="text" class="nc-csp-input" placeholder=" Быстрый поиск категории...">' +
					'</div>' +
					'<ul class="nc-csp-list"></ul>' +
				'</div>'
			).appendTo('body');

			var $searchInput = $popover.find('.nc-csp-input');
			var $list        = $popover.find('.nc-csp-list');
			var activeSelect = null;

			function isCategorySelect(el) {
				if (!el || el.tagName !== 'SELECT') return false;
				if (el.id === 'nc-new-matrix-source') return true;
				if (!el.closest('#nc-ai-matrix-rows')) return false;
				var firstOpt = el.options && el.options[0];
				if (firstOpt && (firstOpt.value === '' || firstOpt.value === '0' || firstOpt.text.indexOf('+') !== -1)) {
					return true;
				}
				return false;
			}

			function syncPopoverPosition() {
				if (!activeSelect || !document.body.contains(activeSelect)) {
					closePopover();
					return;
				}
				var rect      = activeSelect.getBoundingClientRect();
				var popHeight = $popover.outerHeight() || 310;
				var popWidth  = Math.max(rect.width, 350);
				var spaceDown = window.innerHeight - rect.bottom;
				var topPos    = (spaceDown < popHeight && rect.top >popHeight)
					? (rect.top - popHeight - 6)
					: (rect.bottom + 6);
				var leftPos   = Math.min(rect.left, window.innerWidth - popWidth - 16);

				$popover.css({
					top: Math.max(8, topPos) + 'px',
					left: Math.max(8, leftPos) + 'px',
					width: popWidth + 'px'
				});
			}

			function renderOptions(query) {
				if (!activeSelect) return;
				var q = $.trim(query || '').toLowerCase();
				$list.empty();

				var opts  = activeSelect.options;
				var count = 0;

				for (var i = 0; i < opts.length; i++) {
					var opt = opts[i];
					var val = opt.value;
					var txt = $.trim(opt.text);

					if (!val || val === '0' || txt.indexOf('+ Добавить') === 0) {
						continue;
					}
					if (q && txt.toLowerCase().indexOf(q) === -1) {
						continue;
					}

					var $li = $('<li class="nc-csp-item"></li>')
						.attr('data-val', val)
						.text(txt);

					if (count === 0) {
						$li.addClass('is-active');
					}
					$list.append($li);
					count++;
				}

				if (count === 0) {
					$list.append('<li class="nc-csp-empty">Категории не найдены</li>');
				}
			}

			function selectValue(val) {
				if (!activeSelect || !val) return;
				var targetSel = activeSelect;
				closePopover();

				targetSel.value = val;
				$(targetSel).val(val).trigger('change');
				try {
					targetSel.dispatchEvent(new Event('change', { bubbles: true }));
				} catch (err) {}
			}

			function openPopoverForSelect(sel) {
				activeSelect = sel;
				var isDark = $('#nc-stage-root').attr('data-theme') === 'dark';
				$popover.toggleClass('is-dark', isDark);

				renderOptions('');
				$popover.css('display', 'flex');
				syncPopoverPosition();

				$searchInput.val('');
				setTimeout(function() {
					$searchInput.trigger('focus');
				}, 15);
			}

			function closePopover() {
				$popover.hide();
				activeSelect = null;
			}

			// Перехватываем открытие стандартного <select>категорий и показываем окно с поиском
			$(document).on('mousedown', '#nc-ai-matrix-rows select, #nc-new-matrix-source', function(e) {
				if (!isCategorySelect(this)) return;
				e.preventDefault();
				e.stopPropagation();

				if (activeSelect === this && $popover.is(':visible')) {
					closePopover();
				} else {
					openPopoverForSelect(this);
				}
			});

			$(document).on('keydown', '#nc-ai-matrix-rows select, #nc-new-matrix-source', function(e) {
				if (!isCategorySelect(this)) return;
				if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
					e.preventDefault();
					openPopoverForSelect(this);
				}
			});

			$searchInput.on('input', function() {
				renderOptions($(this).val());
				syncPopoverPosition();
			});

			$searchInput.on('keydown', function(e) {
				var $items  = $list.find('.nc-csp-item');
				var $active = $items.filter('.is-active');
				var idx     = $items.index($active);

				if (e.key === 'ArrowDown') {
					e.preventDefault();
					if ($items.length) {
						var nextIdx = (idx + 1) < $items.length ? (idx + 1) : 0;
						$items.removeClass('is-active');
						var $next = $items.eq(nextIdx).addClass('is-active');
						$next[0].scrollIntoView({ block: 'nearest' });
					}
				} else if (e.key === 'ArrowUp') {
					e.preventDefault();
					if ($items.length) {
						var prevIdx = (idx - 1) >= 0 ? (idx - 1) : ($items.length - 1);
						$items.removeClass('is-active');
						var $prev = $items.eq(prevIdx).addClass('is-active');
						$prev[0].scrollIntoView({ block: 'nearest' });
					}
				} else if (e.key === 'Enter') {
					e.preventDefault();
					if ($active.length) {
						selectValue($active.attr('data-val'));
					}
				} else if (e.key === 'Escape') {
					e.preventDefault();
					closePopover();
				}
			});

			$list.on('mousedown', '.nc-csp-item', function(e) {
				e.preventDefault();
				e.stopPropagation();
				selectValue($(this).attr('data-val'));
			});

			$(document).on('mousedown', function(e) {
				if (!$popover.is(':visible')) return;
				if ($(e.target).closest('#nc-cat-search-popover').length) return;
				if (activeSelect && (e.target === activeSelect || $.contains(activeSelect, e.target))) return;
				closePopover();
			});

			$('#nc-ai-matrix-rows').on('scroll', function() {
				if ($popover.is(':visible')) {
					syncPopoverPosition();
				}
			});

			$(window).on('resize scroll', function(e) {
				if (!$popover.is(':visible')) return;
				if (e.target && $(e.target).closest('#nc-cat-search-popover').length) return;
				syncPopoverPosition();
			});
		});
		</script>
		<?php
	}
}