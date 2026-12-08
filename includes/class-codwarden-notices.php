<?php
/**
 * Review request notice.
 *
 * Asks for a review only after CODWarden has proven itself: at least
 * 7 days after install and at least 5 stopped COD orders. Shown only on
 * CODWarden's own screen, the Dashboard and the Plugins screen, to users
 * who manage the store. It first asks whether CODWarden is helping: "Not
 * really" leads to the support forum instead. "Ask me later" hides it for
 * 7 days; "I already did" and "Write a review" hide it for good.
 *
 * @package CODWarden
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Review notice.
 */
class CODWarden_Notices {

	const OPTION      = 'codwarden_review';
	const INSTALLED   = 'codwarden_installed';
	const MIN_DAYS    = 7;
	const MIN_STOPPED = 5;
	const SNOOZE_DAYS = 7;
	const REVIEW_URL  = 'https://wordpress.org/support/plugin/codwarden/reviews/#new-post';
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/codwarden/';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'installed_at' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show' ) );
		add_action( 'admin_post_codwarden_review', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Install time, recorded the first time it is needed.
	 *
	 * @return int
	 */
	public static function installed_at() {
		$time = (int) get_option( self::INSTALLED );
		if ( ! $time ) {
			$time = time();
			update_option( self::INSTALLED, $time, false );
		}
		return $time;
	}

	/**
	 * Whether the notice should show now.
	 *
	 * @return bool
	 */
	private static function should_show() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids    = array( 'dashboard', 'plugins', 'toplevel_page_codwarden' );
		if ( ! $screen || ! in_array( $screen->id, $ids, true ) ) {
			return false;
		}

		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		if ( ! empty( $state['done'] ) ) {
			return false;
		}
		if ( ! empty( $state['snooze_until'] ) && time() < (int) $state['snooze_until'] ) {
			return false;
		}

		if ( ( time() - self::installed_at() ) < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}

		$lifetime = CODWarden_Store::lifetime();
		return (int) $lifetime['stopped'] >= self::MIN_STOPPED;
	}

	/**
	 * Action link for one of the buttons.
	 *
	 * @param string $choice yes | no | rate | later | done.
	 * @return string
	 */
	private static function link( $choice ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'codwarden_review',
					'choice' => $choice,
				),
				admin_url( 'admin-post.php' )
			),
			'codwarden_review'
		);
	}

	/**
	 * Render the notice.
	 *
	 * @return void
	 */
	public static function maybe_show() {
		if ( ! self::should_show() ) {
			return;
		}
		$lifetime = CODWarden_Store::lifetime();
		$stopped  = (int) $lifetime['stopped'];
		$state    = get_option( self::OPTION, array() );
		$helpful  = is_array( $state ) && ! empty( $state['helpful'] );
		$headline = sprintf(
			/* translators: %s: number of stopped orders */
			_n( 'CODWarden has stopped %s fake or risky cash on delivery order on your store.', 'CODWarden has stopped %s fake or risky cash on delivery orders on your store.', $stopped, 'codwarden' ),
			number_format_i18n( $stopped )
		);
		?>
		<div class="notice notice-info codwarden-review">
			<?php if ( ! $helpful ) : ?>
				<p>
					<strong><?php echo esc_html( $headline ); ?></strong>
					<?php esc_html_e( 'Is CODWarden helping your store?', 'codwarden' ); ?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( self::link( 'yes' ) ); ?>"><?php esc_html_e( 'Yes, it helps', 'codwarden' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::link( 'no' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Not really', 'codwarden' ); ?></a>
					<a class="button-link" href="<?php echo esc_url( self::link( 'later' ) ); ?>" style="margin-left:8px"><?php esc_html_e( 'Ask me later', 'codwarden' ); ?></a>
				</p>
			<?php else : ?>
				<p>
					<strong><?php esc_html_e( 'Glad to hear it.', 'codwarden' ); ?></strong>
					<?php esc_html_e( 'A short review on WordPress.org helps other store owners find CODWarden. It takes a minute.', 'codwarden' ); ?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( self::link( 'rate' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'codwarden' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::link( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'codwarden' ); ?></a>
					<a class="button-link" href="<?php echo esc_url( self::link( 'done' ) ); ?>" style="margin-left:8px"><?php esc_html_e( 'I already did', 'codwarden' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle a button click.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'codwarden' ) );
		}
		check_admin_referer( 'codwarden_review' );

		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		$state  = get_option( self::OPTION, array() );
		$state  = is_array( $state ) ? $state : array();

		if ( 'later' === $choice ) {
			$state['snooze_until'] = time() + self::SNOOZE_DAYS * DAY_IN_SECONDS;
		} elseif ( 'yes' === $choice ) {
			$state['helpful'] = time();
		} else {
			$state['done'] = time();
		}
		update_option( self::OPTION, $state, false );

		if ( 'no' === $choice ) {
			wp_redirect( self::SUPPORT_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL.
			exit;
		}
		if ( 'rate' === $choice ) {
			wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL.
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
