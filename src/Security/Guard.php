<?php
/**
 * Guard — بررسی مجوز/nonce برای مسیرهای حساس.
 * nonce جایگزین مجوز نیست؛ هر دو لازم‌اند.
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class Guard {

	/** نام هدر nonce برای REST. */
	public const NONCE_HEADER = 'X-WP-Nonce';

	/**
	 * بررسی کامل یک عملیات حساس: capability + nonce.
	 *
	 * @param string $capability قابلیت لازم (مثلاً Capabilities::RUN_SCAN)
	 * @param string $action    اکشن nonce
	 * @return array {ok: bool, code: string|null, message_fa: string|null}
	 */
	public static function check( string $capability, string $action ): array {
		if ( ! is_user_logged_in() ) {
			return self::deny( 'rest_forbidden', __('برای این عملیات باید وارد حساب کاربری شوید.', 'wp-doctor-toolkit') );
		}
		if ( ! current_user_can( $capability ) ) {
			return self::deny( 'wpdt_forbidden', __('دسترسی لازم برای این عملیات را ندارید.', 'wp-doctor-toolkit') );
		}
		$nonce = '';
		if ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) && is_string( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) );
		} elseif ( isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
		}
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) {
			return self::deny( 'wpdt_invalid_nonce', __('نشست شما منقضی شده است؛ صفحه را تازه‌سازی کنید و دوباره تلاش کنید.', 'wp-doctor-toolkit') );
		}
		return array( 'ok' => true, 'code' => null, 'message_fa' => null );
	}

	/**
	 * نرخ‌گذاری ساده بر مبنای transient — جلوگیری از آغاز اسکن‌های پشت‌سرهم.
	 *
	 * @param string $bucket   کلید باکت (مثلاً 'scan_start_' . user id)
	 * @param int    $max      حداکثر رویداد در پنجره
	 * @param int    $window   طول پنجره (ثانیه)
	 */
	public static function rate_limit( string $bucket, int $max = 12, int $window = 3600 ): bool {
		$now  = time();
		$data = get_transient( 'wpdt_rl_' . md5( $bucket ) );
		$list = is_array( $data ) ? $data : array();
		$list = array_values( array_filter( $list, static function ( $t ) use ( $now, $window ) {
			return is_numeric( $t ) && ( $now - (int) $t ) < $window;
		} ) );
		if ( count( $list ) >= $max ) {
			return false;
		}
		$list[] = $now;
		set_transient( 'wpdt_rl_' . md5( $bucket ), $list, $window );
		return true;
	}

	private static function deny( string $code, string $message ): array {
		return array(
			'ok'         => false,
			'code'       => $code,
			'message_fa' => $message,
		);
	}

	/**
	 * پاک‌سازی بردار (array of scalars) با تابع امن.
	 */
	public static function sanitize_vector( array $input, string $type ): array {
		$out = array();
		foreach ( $input as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			switch ( $type ) {
				case 'int':
					$out[] = (int) $item;
					break;
				case 'key':
					$out[] = sanitize_key( (string) $item );
					break;
				case 'url':
					$out[] = esc_url_raw( (string) $item );
					break;
				case 'text':
				default:
					$out[] = sanitize_text_field( wp_unslash( (string) $item ) );
					break;
			}
		}
		return $out;
	}
}
