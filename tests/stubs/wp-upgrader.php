<?php
/**
 * Test double for WP_Upgrader::create_lock() / release_lock().
 *
 * The plugin uses the core lock API (wp-admin/includes/class-wp-upgrader.php). In
 * WorDBless the wpdb double answers every query with true, so core's
 * "INSERT IGNORE INTO wp_options" lock always succeeds and the "lock is already
 * held" path cannot be exercised. This double implements the documented core
 * semantics against the WorDBless option store instead (a lock is the option
 * "{name}.lock" holding the timestamp of the last acquisition, valid for
 * $release_timeout seconds), and records the calls so tests can assert on them.
 *
 * The plugin only loads the core class `if ( ! class_exists( 'WP_Upgrader' ) )`, so
 * defining it here keeps the core file from being loaded.
 *
 * @package rzp-woocommerce
 */

if ( ! class_exists( 'WP_Upgrader' ) ) {

	/**
	 * Lock double.
	 */
	class WP_Upgrader {

		/**
		 * Recorded calls: [ 'create'|'release', lock name, timeout|null ].
		 *
		 * @var array
		 */
		public static $calls = [];

		/**
		 * Acquire a lock.
		 *
		 * @param string   $lock_name       Lock name.
		 * @param int|null $release_timeout Seconds the lock stays valid.
		 * @return bool
		 */
		public static function create_lock( $lock_name, $release_timeout = null ) {
			self::$calls[] = [ 'create', $lock_name, $release_timeout ];

			if ( ! $release_timeout ) {
				$release_timeout = HOUR_IN_SECONDS;
			}

			$lock_option = $lock_name . '.lock';
			$existing    = get_option( $lock_option );

			if ( $existing && (int) $existing > ( time() - $release_timeout ) ) {
				return false;
			}

			update_option( $lock_option, time(), false );
			return true;
		}

		/**
		 * Release a lock.
		 *
		 * @param string $lock_name Lock name.
		 * @return bool
		 */
		public static function release_lock( $lock_name ) {
			self::$calls[] = [ 'release', $lock_name, null ];
			return delete_option( $lock_name . '.lock' );
		}
	}
}
