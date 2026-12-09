<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NC_Sync {

	public function __construct() {
		add_action( 'woocommerce_new_product', [ $this, 'on_new_product_created' ], 20, 1 );
		add_action( 'woocommerce_update_product', [ $this, 'queue_product_sync' ], 20, 1 );
		add_action( 'neurocross_supplier_product_synced', [ $this, 'queue_product_sync' ], 10, 1 );
		add_action( 'neurocross_async_match_single', [ $this, 'process_single_product' ], 10, 1 );

		add_filter( 'cron_schedules', [ $this, 'register_cron_intervals' ] );
		add_action( 'neurocross_scheduled_cron_sync', [ $this, 'run_scheduled_cron_sync' ] );
		add_action( 'init', [ $this, 'ensure_cron_schedule' ] );
	}

	public function register_cron_intervals( $schedules ) {
		$schedules['nc_every_6h'] = [
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Каждые 6 часов (NeuroCross AI PRO)', 'neurocross-ai' ),
		];
		$schedules['nc_every_12h'] = [
			'interval' => 12 * HOUR_IN_SECONDS,
			'display'  => __( 'Каждые 12 часов (NeuroCross AI PRO)', 'neurocross-ai' ),
		];
		return $schedules;
	}

	public function ensure_cron_schedule() {
		if ( ! neurocross_is_pro() ) {
			$timestamp = wp_next_scheduled( 'neurocross_scheduled_cron_sync' );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, 'neurocross_scheduled_cron_sync' );
			}
			return;
		}

		$settings = get_option( 'neurocross_settings', [] );
		$enabled  = ! empty( $settings['enable_cron_sync'] );
		$interval = $settings['cron_interval'] ?? 'nc_every_12h';

		if ( ! $enabled ) {
			$timestamp = wp_next_scheduled( 'neurocross_scheduled_cron_sync' );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, 'neurocross_scheduled_cron_sync' );
			}
			return;
		}

		if ( ! wp_next_scheduled( 'neurocross_scheduled_cron_sync' ) ) {
			wp_schedule_event( time() + 300, $interval, 'neurocross_scheduled_cron_sync' );
		}
	}

	public function run_scheduled_cron_sync() {
		if ( ! neurocross_is_pro() ) {
			return;
		}

		$settings = get_option( 'neurocross_settings', [] );
		if ( empty( $settings['enable_cron_sync'] ) ) {
			return;
		}

		update_option( 'neurocross_new_products_pending', 0, false );
		NC_Logger::log( 'Запущена плановая PRO CRON-синхронизация каталога.', 'CRON' );
		NC_Matcher::start_background_sync_job();
	}

	public function on_new_product_created( $product_id ) {
		$settings  = get_option( 'neurocross_settings', [] );
		$auto_sync = neurocross_is_pro() && ( ! empty( $settings['auto_sync_supplier'] ) || ! empty( $settings['enable_cron_sync'] ) );

		if ( ! $auto_sync ) {
			$pending = (int) get_option( 'neurocross_new_products_pending', 0 );
			update_option( 'neurocross_new_products_pending', $pending + 1, false );
		} else {
			update_option( 'neurocross_new_products_pending', 0, false );
		}

		if ( neurocross_is_pro() ) {
			$this->queue_product_sync( $product_id );
		}
	}

	public function queue_product_sync( $product_id ) {
		if ( ! neurocross_is_pro() ) {
			return;
		}

		if ( defined( 'NEUROCROSS_DOING_SYNC' ) && NEUROCROSS_DOING_SYNC ) {
			return;
		}

		$settings = get_option( 'neurocross_settings', [] );
		if ( empty( $settings['auto_sync_supplier'] ) ) {
			return;
		}

		if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_enqueue_async_action' ) ) {
			if ( ! as_has_scheduled_action( 'neurocross_async_match_single', [ 'product_id' => (int) $product_id ], 'neurocross-ai' ) ) {
				as_enqueue_async_action( 'neurocross_async_match_single', [ 'product_id' => (int) $product_id ], 'neurocross-ai' );
			}
		} else {
			$this->process_single_product( $product_id );
		}
	}

	public function process_single_product( $product_id ) {
		if ( ! neurocross_is_pro() ) {
			return;
		}

		if ( ! defined( 'NEUROCROSS_DOING_SYNC' ) ) {
			define( 'NEUROCROSS_DOING_SYNC', true );
		}

		NC_Matcher::match_single_by_matrix( (int) $product_id );
	}
}