<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NC_Logger {
	private static $log_file = '';

	public static function init() {
		$upload_dir = wp_upload_dir();
		$log_dir    = $upload_dir['basedir'] . '/neurocross-logs';

		if ( ! file_exists( $log_dir ) ) {
			wp_mkdir_p( $log_dir );
			file_put_contents( $log_dir . '/.htaccess', 'Deny from all' );
			file_put_contents( $log_dir . '/index.php', '<?php' );
		}

		self::$log_file = $log_dir . '/debug-' . gmdate( 'Y-m-d' ) . '.log';
	}

	public static function log( $message, $level = 'INFO', $context = [] ) {
		$settings = get_option( 'neurocross_settings', [] );
		if ( empty( $settings['enable_logging'] ) && 'ERROR' !== $level ) {
			return;
		}

		if ( empty( self::$log_file ) ) {
			self::init();
		}

		$mem  = round( memory_get_usage() / 1024 / 1024, 2 ) . 'MB';
		$time = current_time( 'Y-m-d H:i:s' );
		$ctx  = ! empty( $context ) ? ' | ' . wp_json_encode( $context, JSON_UNESCAPED_UNICODE ) : '';

		$line = sprintf( "[%s] [%s] [MEM: %s] %s%s" . PHP_EOL, $time, $level, $mem, $message, $ctx );
		error_log( $line, 3, self::$log_file );
	}

	public static function get_logs( $lines = 150 ) {
		if ( empty( self::$log_file ) ) {
			self::init();
		}

		if ( empty( self::$log_file ) || ! file_exists( self::$log_file ) ) {
			return __( 'Лог-файл за сегодня пуст.', 'neurocross-ai' );
		}

		$content = file( self::$log_file );
		if ( ! is_array( $content ) || empty( $content ) ) {
			return __( 'Лог-файл за сегодня пуст.', 'neurocross-ai' );
		}

		$slice = array_slice( $content, -$lines );
		return implode( '', $slice );
	}

	public static function clear_logs() {
		if ( empty( self::$log_file ) ) {
			self::init();
		}

		if ( file_exists( self::$log_file ) ) {
			wp_delete_file( self::$log_file );
		}
		self::log( 'Лог-файл очищен администратором.', 'SYSTEM' );
	}
}