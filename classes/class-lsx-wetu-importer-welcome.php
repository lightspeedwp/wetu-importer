<?php
/**
 * The Welcome Screen for the Importer Plugin
 *
 * @package   lsx_wetu_importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2019 LightSpeed
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Welcome Screen for the Importer Plugin
 */
class LSX_WETU_Importer_Welcome {

	/**
	 * Holds instance of the class
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Initialize the plugin by setting localization, filters, and administration functions.
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 */
	public function __construct() {
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return  object
	 */
	public static function get_instance() {
		// If the single instance hasn't been set, set it now.
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Display the importer welcome screen
	 */
	public function display_page() {
		?>
		<div class="row section">
			<h1><?php esc_html_e( 'Welcome to the Wetu Content Importer', 'lsx-wetu-importer' ); ?></h1>
			<p><?php esc_html_e( 'If this is the first time running the import, please follow the steps below.', 'lsx-wetu-importer' ); ?></p>
		</div>
		<?php
		$this->importer_steps();
		$this->welcome_blocks();
	}

	/**
	 * Undocumented function
	 *
	 * @return void
	 */
	public function importer_steps() {
		?>
		<div class="row section postbox">
			<div class="welcome-block-header">
				<p class="heading"><a href="<?php echo esc_attr( admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=tour' ); ?>"><?php esc_html_e( 'Import your tours', 'lsx-wetu-importer' ); ?></a></p>
				<p class="value"><a href="<?php echo esc_attr( admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=tour' ); ?>"><span>1</span></a></p>
			</div>
			<div class="welcome-block-header">
				<p class="heading"><a href="<?php echo esc_attr( admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=accommodation' ); ?>"><?php esc_html_e( 'Import accommodation', 'lsx-wetu-importer' ); ?></a></p>
				<p class="value"><a href="<?php echo esc_attr( admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=accommodation' ); ?>"><span>2</span></a></p>
			</div>
			<div class="welcome-block-header">
				<p class="heading"><a href="<?php echo esc_attr( admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=destination' ); ?>"><?php esc_html_e( 'Import destination', 'lsx-wetu-importer' ); ?></a></p>
				<p class="value"><a href="<?php echo esc_attr( admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=destination' ); ?>"><span>3</span></a></p>
			</div>
			<div class="welcome-block-header">
				<p class="heading"><?php esc_html_e( 'Done', 'lsx-wetu-importer' ); ?></p>
				<p class="value"><span class="dashicons dashicons-yes"></span></p>
			</div>
			<div class="spacer"></div>
		</div>
		<?php
	}

	/**
	 * Outputs the welcome blocks on the welcome screen
	 *
	 * @return void
	 */
	public function welcome_blocks() {
		?>
		<div class="row section">
			<div class="welcome-block postbox">
				<?php $this->tour_block(); ?>
			</div>
			<div class="welcome-block postbox">
				<?php $this->accommodation_block(); ?>
			</div>
			<div class="welcome-block postbox">
				<?php $this->destination_block(); ?>
			</div>
			<div class="welcome-block postbox">
				<?php $this->end_block(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Outputs the Tour Block.
	 *
	 * @return void
	 */
	public function tour_block() {
		$this->render_content_block(
			'tour',
			__( 'Importing tours', 'lsx-wetu-importer' ),
			__( 'Search for tours, select the ones you want to import and choose the data you want to sync on import. All connected accommodadtions will be imported as drafts to be pubished after completing the tour import.', 'lsx-wetu-importer' ),
			__( 'Sync tours', 'lsx-wetu-importer' )
		);
	}

	/**
	 * Outputs the Accommodation Block.
	 *
	 * @return void
	 */
	public function accommodation_block() {
		$this->render_content_block(
			'accommodation',
			__( 'Import and publish accommodation', 'lsx-wetu-importer' ),
			__( 'All accommodations connnected to your tours have been imported as drafts. Review the imported accommodations, sync selected data and publish.', 'lsx-wetu-importer' ),
			__( 'Sync accommodation', 'lsx-wetu-importer' ),
			true
		);
	}

	/**
	 * Outputs the Destination Block.
	 *
	 * @return void
	 */
	public function destination_block() {
		$this->render_content_block(
			'destination',
			__( 'Import and publish destinations', 'lsx-wetu-importer' ),
			__( 'All destinations and regions connnected to your tours & accommodations have been imported as drafts. Review the imported accommodations, sync selected data and publish.', 'lsx-wetu-importer' ),
			__( 'Sync destinations', 'lsx-wetu-importer' ),
			true
		);
	}

	/**
	 * Outputs a block with a sync button, and the number of posts with each status.
	 *
	 * @param string $post_type The post type, which is also the name of its import tab.
	 * @param string $title     The translated title.
	 * @param string $excerpt   The translated description.
	 * @param string $button    The translated button text.
	 * @param bool   $has_queue Whether to link to the items waiting in the WETU queue.
	 * @return void
	 */
	private function render_content_block( $post_type, $title, $excerpt, $button, $has_queue = false ) {
		$url   = admin_url( 'admin.php' ) . '?import=lsx-wetu-importer&tab=' . $post_type;
		$links = array(
			'publish' => array( __( 'Published', 'lsx-wetu-importer' ), lsx_wetu_get_post_count( $post_type, 'publish ' ) ),
			'pending' => array( __( 'Pending', 'lsx-wetu-importer' ), lsx_wetu_get_post_count( $post_type, 'pending ' ) ),
			'draft'   => array( __( 'Draft', 'lsx-wetu-importer' ), lsx_wetu_get_post_count( $post_type, 'draft ' ) ),
		);
		if ( $has_queue ) {
			$links['import'] = array( __( 'Wetu Queue', 'lsx-wetu-importer' ), lsx_wetu_get_queue_count( $post_type ) );
		}
		?>
			<h2 class="title"><?php echo esc_html( $title ); ?></h2>
			<p class="excerpt"><?php echo esc_html( $excerpt ); ?></p>
			<p><a href="<?php echo esc_attr( $url ); ?>" class="button button-primary"><?php echo esc_html( $button ); ?></a></p>
			<p>
				<ul class="link-list">
					<?php foreach ( $links as $anchor => list( $label, $count ) ) : ?>
						<li><a href="<?php echo esc_attr( $url . '#' . $anchor ); ?>"><?php echo esc_html( $label ); ?> (<?php echo esc_attr( $count ); ?>)</a></li>
					<?php endforeach; ?>
				</ul>
			</p>
		<?php
	}

	/**
	 * Outputs the last welcome block
	 *
	 * @return void
	 */
	public function end_block() {
		?>
			<h2 class="title"><?php esc_html_e( 'Done! Check out your imported content', 'lsx-wetu-importer' ); ?></h2>
			<p><?php esc_html_e( 'If you’ve updated your content on Wetu then you can return to these steps at any stage to import and re-sync any updates', 'lsx-wetu-importer' ); ?></p>
		<?php
	}
}
