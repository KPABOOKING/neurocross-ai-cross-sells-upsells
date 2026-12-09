<?php
/**
 * Plugin Name: NeuroCross AI — Cross-Sells & Upsells
 * Plugin URI:  https://neurocross.ru
 * Description: 5-шаговый Мастер ИИ-Пилота (WebGPU) и умный серверный генератор сопутствующих товаров (Cross-Sells и Upsells) для WooCommerce.
 * Version: 3.1.1
 * Author:      Артем Федоров (NeuroLocal)
 * Author URI:  https://neurocross.ru
 * Text Domain: neurocross-ai
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NEUROCROSS_VERSION', '3.1.1' );
define( 'NEUROCROSS_MIN_PRO_VERSION', '3.0.0' );
define( 'NEUROCROSS_FREE_LIMIT', 500 );
define( 'NEUROCROSS_FREE_CAT_CAP', 2 );
define( 'NEUROCROSS_FREE_ATTR_CAP', 5 );
define( 'NEUROCROSS_FILE', __FILE__ );
define( 'NEUROCROSS_PATH', plugin_dir_path( __FILE__ ) );
define( 'NEUROCROSS_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'NEUROCROSS_CONTROL_API_URL' ) ) {
	define( 'NEUROCROSS_CONTROL_API_URL', 'https://neurocross.ru/wp-json/neurocontrol/v1' );
}

if ( ! defined( 'NEUROCROSS_CRON_DOCS_URL' ) ) {
	define( 'NEUROCROSS_CRON_DOCS_URL', 'https://neurocross.ru/docs/#doc-sync-cron' );
}

if ( ! function_exists( 'neurocross_is_pro' ) ) {
	function neurocross_is_pro() {
		if ( ! class_exists( 'NC_Pro_License' ) || ! method_exists( 'NC_Pro_License', 'get_verified_capabilities' ) ) {
			return false;
		}
		$caps = NC_Pro_License::get_verified_capabilities();
		return ( is_array( $caps ) && ! empty( $caps['sku_weight'] ) && ! empty( $caps['matrix_cap'] ) && (int) $caps['matrix_cap'] > 2 );
	}
}

if ( ! function_exists( 'neurocross_get_capabilities' ) ) {
	function neurocross_get_capabilities() {
		if ( neurocross_is_pro() ) {
			$pro_caps = NC_Pro_License::get_verified_capabilities();
			return [
				'is_pro'        => true,
				'product_limit' => 999999,
				'matrix_cap'    => max( 12, (int) ( $pro_caps['matrix_cap'] ?? 12 ) ),
				'attr_cap'      => 100,
				'batch_limit'   => (int) ( $pro_caps['batch_limit'] ?? 50 ),
				'sku_weight'    => (float) ( $pro_caps['sku_weight'] ?? 80.0 ),
				'size_weight'   => (float) ( $pro_caps['size_weight'] ?? 45.0 ),
				'brand_weight'  => (float) ( $pro_caps['brand_weight'] ?? 35.0 ),
				'style_weight'  => (float) ( $pro_caps['style_weight'] ?? 15.0 ),
				'conflict_pen'  => (float) ( $pro_caps['conflict_pen'] ?? -100.0 ),
			];
		}

		return [
			'is_pro'        => false,
			'product_limit' => 500,
			'matrix_cap'    => 2,
			'attr_cap'      => 5,
			'batch_limit'   => 25,
			'sku_weight'    => 60.0,
			'size_weight'   => 40.0,
			'brand_weight'  => 25.0,
			'style_weight'  => 10.0,
			'conflict_pen'  => -80.0,
		];
	}
}

if ( ! function_exists( 'neurocross_get_version_mismatch_Warning' ) ) {
	function neurocross_get_version_mismatch_Warning() {
		if ( defined( 'NEUROCROSS_PRO_VERSION' ) ) {
			$min_pro = defined( 'NEUROCROSS_MIN_PRO_VERSION' ) ? NEUROCROSS_MIN_PRO_VERSION : '2.0.0';
			if ( version_compare( NEUROCROSS_PRO_VERSION, $min_pro, '<' ) ) {
				return sprintf(
					__( 'Внимание: версия дополнения NeuroCross PRO (%1$s) устарела! Для работы с базовым плагином v%2$s обновите PRO-модуль.', 'neurocross-ai' ),
					NEUROCROSS_PRO_VERSION,
					NEUROCROSS_VERSION
				);
			}
		}

		if ( defined( 'NEUROCROSS_PRO_REQUIRED_FREE' ) ) {
			if ( version_compare( NEUROCROSS_VERSION, NEUROCROSS_PRO_REQUIRED_FREE, '<' ) ) {
				return sprintf(
					__( 'Внимание: вы обновили NeuroCross PRO, но базовый плагин NeuroCross AI (v%1$s) не обновлен! Пожалуйста, обновите базовую версию до v%2$s.', 'neurocross-ai' ),
					NEUROCROSS_VERSION,
					NEUROCROSS_PRO_REQUIRED_FREE
				);
			}
		}

		return '';
	}
}

if ( ! class_exists( 'NeuroCross_AI_Core' ) ) {
	class NeuroCross_AI_Core {}
}

require_once NEUROCROSS_PATH . 'includes/class-nc-i18n.php';
require_once NEUROCROSS_PATH . 'includes/class-nc-logger.php';
require_once NEUROCROSS_PATH . 'includes/class-nc-matcher.php';
require_once NEUROCROSS_PATH . 'includes/class-nc-sync.php';
require_once NEUROCROSS_PATH . 'includes/class-nc-frontend.php';
require_once NEUROCROSS_PATH . 'includes/class-nc-admin.php';

add_action( 'plugins_loaded', function() {
	NC_I18n::init();
	NC_Logger::init();

	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	new NC_Sync();
	new NC_Frontend();

	if ( is_admin() ) {
		new NC_Admin();
	}
}, 15 );

add_action( 'admin_notices', function() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$warn = neurocross_get_version_mismatch_Warning();
	if ( ! empty( $warn ) ) {
		echo '<div class="notice notice-warning" style="border-left-color:#9333ea;"><p><strong>NeuroCross AI:</strong> ' . esc_html( $warn ) . '</p></div>';
	}
} );