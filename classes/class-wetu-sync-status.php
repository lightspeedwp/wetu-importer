<?php
/**
 * Where admins see the automatic WETU sync: a "WETU Sync" column on the Tours
 * list and a "Sync Status" panel on the importer settings, with Retry links
 * for failed syncs.
 *
 * @package lsx\wetu_importer\classes
 */

namespace lsx\wetu_importer\classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WETU_Sync_Status class.
 */
class WETU_Sync_Status {

	/**
	 * The admin-post.php action of the Retry links.
	 *
	 * @var string
	 */
	const RETRY_ACTION = 'lsx_wetu_retry_sync';

	/**
	 * Holds class instance.
	 *
	 * @var WETU_Sync_Status|null
	 */
	protected static $instance = null;

	/**
	 * Register the hooks.
	 */
	private function __construct() {
		add_filter( 'manage_tour_posts_columns', array( $this, 'add_column' ) );
		add_action( 'manage_tour_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'lsx_wetu_importer_settings_before', array( $this, 'render_panel' ) );
		add_action( 'admin_post_' . self::RETRY_ACTION, array( $this, 'handle_retry' ) );
		add_action( 'admin_notices', array( $this, 'retry_notice' ) );
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return WETU_Sync_Status
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Add the "WETU Sync" column to the Tours list.
	 *
	 * @param array<string, string> $columns The columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ) {
		$columns['lsx_wetu_sync'] = __( 'WETU Sync', 'lsx-wetu-importer' );
		return $columns;
	}

	/**
	 * Show a tour's sync status: last synced, status and error.
	 *
	 * @param string $column  The column.
	 * @param int    $post_id The tour ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'lsx_wetu_sync' !== $column ) {
			return;
		}

		if ( '' === (string) get_post_meta( $post_id, 'lsx_wetu_id', true ) ) {
			echo '&mdash;';
			return;
		}

		echo wp_kses_post( $this->status_html( $post_id ) );
	}

	/**
	 * A post's sync status as HTML.
	 *
	 * @param int $post_id The post ID.
	 * @return string
	 */
	public function status_html( $post_id ) {
		$status = (string) get_post_meta( $post_id, WETU_Automation::META_STATUS, true );
		$error  = (string) get_post_meta( $post_id, WETU_Automation::META_ERROR, true );
		$synced = (int) get_post_meta( $post_id, WETU_Automation::META_SYNCED, true );

		$labels = array(
			WETU_Sync_Rules::STATUS_OK       => array( __( 'OK', 'lsx-wetu-importer' ), '#00a32a' ),
			WETU_Sync_Rules::STATUS_FAILED   => array( __( 'Failed', 'lsx-wetu-importer' ), '#d63638' ),
			WETU_Sync_Rules::STATUS_QUEUED   => array( __( 'Queued', 'lsx-wetu-importer' ), '#646970' ),
			WETU_Sync_Rules::STATUS_REMOVED  => array( __( 'Not in WETU', 'lsx-wetu-importer' ), '#dba617' ),
			WETU_Sync_Rules::STATUS_UNTAGGED => array( __( 'Not tagged', 'lsx-wetu-importer' ), '#dba617' ),
		);

		$html = '';

		if ( isset( $labels[ $status ] ) ) {
			$html .= sprintf( '<strong style="color:%1$s">%2$s</strong>', esc_attr( $labels[ $status ][1] ), esc_html( $labels[ $status ][0] ) );
		} else {
			$html .= esc_html__( 'Not synced yet', 'lsx-wetu-importer' );
		}

		if ( $synced > 0 ) {
			$html .= '<br><small>' . esc_html(
				sprintf(
					/* translators: %s: date and time. */
					__( 'Last synced %s', 'lsx-wetu-importer' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $synced )
				)
			) . '</small>';
		}

		if ( '' !== $error ) {
			$html .= '<br><small>' . esc_html( $error ) . '</small>';
		}

		if ( WETU_Sync_Rules::STATUS_UNTAGGED === $status ) {
			$html .= '<br><small>' . esc_html( $this->untagged_note() ) . '</small>';
		}

		if ( WETU_Sync_Rules::STATUS_FAILED === $status && current_user_can( 'manage_options' ) ) {
			$html .= '<br><a href="' . esc_url( $this->retry_url( (string) $post_id ) ) . '">' . esc_html__( 'Retry', 'lsx-wetu-importer' ) . '</a>';
		}

		return $html;
	}

	/**
	 * Why a tour without a sync tag is not synced, naming the tags.
	 *
	 * @return string
	 */
	public function untagged_note() {
		$options = function_exists( 'lsx_wetu_get_options' ) ? (array) lsx_wetu_get_options() : array();
		$tags    = WETU_Sync_Rules::parse_tags( isset( $options['sync_tags'] ) ? $options['sync_tags'] : '' );

		if ( empty( $tags ) ) {
			return __( 'Its itinerary has no sync tag in WETU, so the automatic sync leaves this tour as it is.', 'lsx-wetu-importer' );
		}

		return sprintf(
			/* translators: %s: the sync tags, such as "Website". */
			_n(
				'Its itinerary is not tagged %s in WETU, so the automatic sync leaves this tour as it is. Add the tag in WETU to sync it.',
				'Its itinerary has none of the tags %s in WETU, so the automatic sync leaves this tour as it is. Add a tag in WETU to sync it.',
				count( $tags ),
				'lsx-wetu-importer'
			),
			'"' . implode( '", "', $tags ) . '"'
		);
	}

	/**
	 * Show the "Sync Status" panel at the top of the importer settings.
	 *
	 * It sits inside the settings form, so it uses links, not forms.
	 *
	 * @return void
	 */
	public function render_panel() {
		$automation = WETU_Automation::get_instance();
		$last_run   = $automation->get_last_run();
		$next_run   = wp_next_scheduled( WETU_Automation::MASTER_HOOK );
		$failed     = $automation->get_failed_items();
		$failed_new = $automation->get_failed_new_tours();
		$format     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<h1><?php esc_html_e( 'Sync Status', 'lsx-wetu-importer' ); ?></h1>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Next Sync', 'lsx-wetu-importer' ); ?></th>
					<td>
						<?php
						if ( false !== $next_run ) {
							echo esc_html( wp_date( $format, $next_run ) );
						} else {
							esc_html_e( 'Not scheduled. Tick Enable Sync and add at least one sync tag below to turn the automatic sync on.', 'lsx-wetu-importer' );
						}
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Last Sync', 'lsx-wetu-importer' ); ?></th>
					<td>
						<?php
						if ( ! empty( $last_run['time'] ) ) {
							$status    = isset( $last_run['status'] ) ? (string) $last_run['status'] : '';
							$is_failed = WETU_Sync_Rules::STATUS_FAILED === $status;
							$is_off    = 'off' === $status;
							printf(
								'%1$s: <strong style="color:%2$s">%3$s</strong><br>%4$s',
								esc_html( wp_date( $format, (int) $last_run['time'] ) ),
								esc_attr( $is_failed ? '#d63638' : ( $is_off ? '#646970' : '#00a32a' ) ),
								esc_html( $is_failed ? __( 'Failed', 'lsx-wetu-importer' ) : ( $is_off ? __( 'Off', 'lsx-wetu-importer' ) : __( 'OK', 'lsx-wetu-importer' ) ) ),
								esc_html( isset( $last_run['message'] ) ? $last_run['message'] : '' )
							);
						} else {
							esc_html_e( 'The automatic sync has not run yet.', 'lsx-wetu-importer' );
						}
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Failed Syncs', 'lsx-wetu-importer' ); ?></th>
					<td>
						<?php if ( empty( $failed ) && empty( $failed_new ) ) : ?>
							<?php esc_html_e( 'None.', 'lsx-wetu-importer' ); ?>
						<?php else : ?>
							<?php if ( current_user_can( 'manage_options' ) ) : ?>
								<p><a class="button" href="<?php echo esc_url( $this->retry_url( 'all' ) ); ?>"><?php esc_html_e( 'Retry All', 'lsx-wetu-importer' ); ?></a></p>
							<?php endif; ?>
							<table class="widefat striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Item', 'lsx-wetu-importer' ); ?></th>
										<th><?php esc_html_e( 'Type', 'lsx-wetu-importer' ); ?></th>
										<th><?php esc_html_e( 'Error', 'lsx-wetu-importer' ); ?></th>
										<th></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $failed as $post_id ) : ?>
										<tr>
											<td><a href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></td>
											<td><?php echo esc_html( (string) get_post_type( $post_id ) ); ?></td>
											<td><?php echo esc_html( (string) get_post_meta( $post_id, WETU_Automation::META_ERROR, true ) ); ?></td>
											<td>
												<?php if ( current_user_can( 'manage_options' ) ) : ?>
													<a href="<?php echo esc_url( $this->retry_url( (string) $post_id ) ); ?>"><?php esc_html_e( 'Retry', 'lsx-wetu-importer' ); ?></a>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
									<?php foreach ( $failed_new as $wetu_id => $failure ) : ?>
										<tr>
											<td>
												<?php
												/* translators: %s: WETU itinerary ID. */
												echo esc_html( sprintf( __( 'New tour (WETU ID %s)', 'lsx-wetu-importer' ), $wetu_id ) );
												?>
											</td>
											<td><?php esc_html_e( 'tour', 'lsx-wetu-importer' ); ?></td>
											<td><?php echo esc_html( isset( $failure['error'] ) ? (string) $failure['error'] : '' ); ?></td>
											<td>
												<?php if ( current_user_can( 'manage_options' ) ) : ?>
													<a href="<?php echo esc_url( $this->retry_url( 'wetu:' . $wetu_id ) ); ?>"><?php esc_html_e( 'Retry', 'lsx-wetu-importer' ); ?></a>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * A Retry link.
	 *
	 * @param string $item A post ID, "wetu:<WETU ID>" for a new tour, or "all".
	 * @return string
	 */
	public function retry_url( $item ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::RETRY_ACTION,
					'item'   => $item,
				),
				admin_url( 'admin-post.php' )
			),
			self::RETRY_ACTION
		);
	}

	/**
	 * Handle a Retry link: queue the sync again and go back.
	 *
	 * @return void
	 */
	public function handle_retry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to retry WETU syncs.', 'lsx-wetu-importer' ), 403 );
		}

		check_admin_referer( self::RETRY_ACTION );

		$item       = isset( $_GET['item'] ) ? sanitize_text_field( wp_unslash( $_GET['item'] ) ) : '';
		$automation = WETU_Automation::get_instance();
		$queued     = 0;

		if ( 'all' === $item ) {
			foreach ( $automation->get_failed_items() as $post_id ) {
				$queued += $automation->retry_item( $post_id ) ? 1 : 0;
			}
			foreach ( array_keys( $automation->get_failed_new_tours() ) as $wetu_id ) {
				$queued += $automation->retry_new_tour( (string) $wetu_id ) ? 1 : 0;
			}
		} elseif ( 0 === strpos( $item, 'wetu:' ) ) {
			$queued += $automation->retry_new_tour( substr( $item, 5 ) ) ? 1 : 0;
		} elseif ( absint( $item ) > 0 ) {
			$queued += $automation->retry_item( absint( $item ) ) ? 1 : 0;
		}

		$back = wp_get_referer();
		if ( false === $back ) {
			$back = admin_url( 'admin.php?import=lsx-wetu-importer&tab=settings' );
		}

		wp_safe_redirect( add_query_arg( 'lsx_wetu_retried', $queued, $back ) );
		exit;
	}

	/**
	 * Say how many syncs a Retry queued.
	 *
	 * @return void
	 */
	public function retry_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( ! isset( $_GET['lsx_wetu_retried'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$count = absint( $_GET['lsx_wetu_retried'] );

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $count > 0 ? 'success' : 'warning' ),
			esc_html(
				$count > 0
					/* translators: %d: number of syncs. */
					? sprintf( _n( '%d WETU sync queued. It runs in the background in the next few minutes.', '%d WETU syncs queued. They run in the background in the next few minutes.', $count, 'lsx-wetu-importer' ), $count )
					: __( 'No WETU sync could be queued. Check that Action Scheduler is active.', 'lsx-wetu-importer' )
			)
		);
	}
}
