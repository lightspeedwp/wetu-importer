<?php
/**
 * The main plugin class.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2016 LightSpeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Image import helpers shared with the accommodation importer.
require_once __DIR__ . '/trait-lsx-wetu-importer-images.php';
// Team member import helpers.
require_once __DIR__ . '/trait-lsx-wetu-importer-team.php';

/**
 * The Main plugin class.
 */
class LSX_WETU_Importer {

	use LSX_WETU_Importer_Images;
	use LSX_WETU_Importer_Team;

	/**
	 * Holds class instance
	 *
	 * @since 1.0.0
	 *
	 * @var      object|Module_Template
	 */
	protected static $instance = null;

	/**
	 * The slug for this plugin
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $plugin_slug = 'lsx-wetu-importer';

	/**
	 * The current importer tab slug.
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $tab_slug = 'default';

	/**
	 * The options for the plugin
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $options = false;

	/**
	 * The url to import images from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $import_scaling_url = false;

	/**
	 * The image scaling URL built from settings.
	 *
	 * @var string|false
	 */
	public $image_scaling_url = false;

	/**
	 * scale the images on import or not
	 *
	 * @since 0.0.1
	 *
	 * @var      boolean
	 */
	public $scale_images = false;

	/**
	 * The WETU API Key
	 */
	public $api_key = false;

	/**
	 * The post types this works with.
	 */
	public $post_types = array();

	/**
	 * The current accommodation map used during an import.
	 *
	 * @var array|false
	 */
	public $current_accommodation = false;

	/**
	 * The current destinations map used during an import.
	 *
	 * @var array|false
	 */
	public $current_destinations = false;

	/**
	 * Destination images queued during an import.
	 *
	 * @var array
	 */
	public $destination_images = array();

	/**
	 * The previously attached images
	 *
	 * @var      array()
	 */
	public $found_attachments = array();

	/**
	 * Cache of WETU image IDs already used by tours.
	 *
	 * @var array
	 */
	public $image_usage_cache = array();

	/**
	 * The post ID the found attachments belong to.
	 *
	 * @var int|null
	 */
	public $found_attachments_post = null;

	/**
	 * The previously attached images
	 *
	 * @var      array()
	 */
	public $attachment_urls = array();

	/**
	 * The gallery ids for the found attachements
	 *
	 * @var      array()
	 */
	public $gallery_meta = array();

	/**
	 * The post ids to clean up (make sure the connected items are only singular)
	 *
	 * @var      array()
	 */
	public $cleanup_posts = array();

	/**
	 * Image Limit
	 *
	 * @var      int
	 */
	public $image_limit = false;

	/**
	 * the featured image id
	 *
	 * @var      int
	 */
	public $featured_image = false;

	/**
	 * the banner image
	 *
	 * @var      int
	 */
	public $banner_image = false;

	/**
	 * Holds the current import to display
	 *
	 * @var      int
	 */
	public $current_importer = false;

	/**
	 * if you ran a tour import then you will have accommodation and destination queued to sync as well.
	 *
	 * @var      int
	 */
	public $queued_imports = array();

	/**
	 * An Array to hold the items to queue
	 *
	 * @var      int
	 */
	public $import_queue = array();

	/**
	 * Holds the current post that is being imported. Use to check the content and excerpt.
	 *
	 * @var      int
	 */
	public $current_post = false;

	/**
	 * Holds the accommodation settings
	 *
	 * @var      int
	 */
	public $accommodation_settings = false;

	/**
	 * Holds the tour settings
	 *
	 * @var      int
	 */
	public $tour_settings = false;

	/**
	 * Holds the destination settings
	 *
	 * @var      int
	 */
	public $destination_settings = false;

	/**
	 * Hold the flag to let you know if the debug is enabled or not.
	 *
	 * @var      int
	 */
	public $debug_enabled = false;

	/**
	 * Hold the post columns object
	 *
	 * @var object LSX_WETU_Importer_Post_Columns()
	 */
	public $post_columns = false;

	/**
	 * Initialize the plugin by setting localization, filters, and administration functions.
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'compatible_version_check' ) );
		require_once LSX_WETU_IMPORTER_PATH . 'includes/helpers.php';

		// Don't run anything else in the plugin, if we're on an incompatible PHP version.
		if ( ! self::compatible_version() ) {
			return;
		}

		$this->set_variables();

		add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ), 11 );
		add_action( 'admin_menu', array( $this, 'register_importer_page' ), 200 );

		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-welcome.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-accommodation.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-destination.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-tours.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-settings.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-wetu-automation.php';

		if ( isset( $this->options ) && isset( $this->options['enable_tour_ref_column'] ) && '' !== $this->options['enable_tour_ref_column'] ) {
			require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-post-columns.php';
			$this->post_columns = LSX_WETU_Importer_Post_Columns::get_instance();
		}

		if ( is_admin() ) {
			add_action( 'init', array( $this, 'load_class' ) );

			if ( 'default' !== $this->tab_slug ) {
				add_action( 'wp_ajax_lsx_tour_importer', array( $this, 'process_ajax_search' ) );
				add_action( 'wp_ajax_lsx_import_items', array( $this, 'process_ajax_import' ) );
			}
		}
	}

	/**
	 * Return an instance of this class.
	 *
	 * @since 1.0.0
	 *
	 * @return    object LSX_WETU_Importer A single instance of this class.
	 */
	public static function get_instance() {
		// If the single instance hasn't been set, set it now.
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Sets the variables used throughout the plugin.
	 */
	public function set_variables() {
		$this->post_types = array( 'accommodation', 'destination', 'tour' );
		$options          = lsx_wetu_get_options();

		// Set the options.
		$this->options = $options;

		$temp_options = get_option( '_lsx-to_settings', false );
		if ( is_array( $temp_options ) ) {
			$this->accommodation_settings = isset( $temp_options['accommodation'] ) ? $temp_options['accommodation'] : false;
			$this->tour_settings          = isset( $temp_options['tour'] ) ? $temp_options['tour'] : false;
			$this->destination_settings   = isset( $temp_options['destination'] ) ? $temp_options['destination'] : false;
		}

		$this->api_key = false;

		if ( ! defined( 'WETU_API_KEY' ) ) {
			if ( isset( $options['api_key'] ) && '' !== $options['api_key'] ) {
				$this->api_key = $options['api_key'];
			}
		} else {
			$this->api_key = WETU_API_KEY;
		}

		// Set the tab slug.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab slug read on admin page load; no state change occurs.
		if ( isset( $_GET['tab'] ) || ( defined( 'DOING_AJAX' ) && isset( $_POST['type'] ) ) ) {
			if ( isset( $_GET['tab'] ) ) {
				$this->tab_slug = sanitize_text_field( wp_unslash( $_GET['tab'] ) );
			} else {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$this->tab_slug = sanitize_text_field( wp_unslash( $_POST['type'] ) );
			}
		}

		// If any tours were queued.
		$this->queued_imports = get_option( 'lsx_wetu_importer_que', array() );

		// Set the scaling options.
		if ( isset( $this->options ) && isset( $this->options['image_scaling'] ) ) {
			$this->scale_images = true;

			$width = '1024';
			if ( isset( $this->options['width'] ) && '' !== $this->options['width'] ) {
				$width = $this->options['width'];
			}

			$height = '768';
			if ( isset( $this->options['height'] ) && '' !== $this->options['height'] ) {
				$height = $this->options['height'];
			}

			$cropping = 'w';
			if ( isset( $this->options['scaling'] ) && '' !== $this->options['scaling'] ) {
				$cropping = $this->options['scaling'];
			} elseif ( isset( $this->options['cropping'] ) && '' !== $this->options['cropping'] ) {
				$cropping = $this->options['cropping'];
			}
			// Wetu's raw ImageHandler mode returns 500. Use the pre-1.5.4 height-scaled mode instead.
			if ( 'raw' === $cropping ) {
				$cropping = 'h';
			}

			$this->image_scaling_url = 'https://wetu.com/ImageHandler/' . $cropping . $width . 'x' . $height . '/';
		}

		if ( isset( $this->options ) && isset( $this->options['image_limit'] ) && '' !== $this->options['image_limit'] ) {
			$this->image_limit = $this->options['image_limit'];
		}
	}

	// COMPATABILITY FUNCTIONS.

	/**
	 * On plugin activation
	 *
	 * @since 1.0.0
	 */
	public static function register_activation_hook() {
		self::compatible_version_check_on_activation();
	}

	/**
	 * On plugin deactivation
	 *
	 * @since 1.0.0
	 */
	public static function register_deactivation_hook() {
		wp_clear_scheduled_hook( 'lsx_wetu_master_sync' );
	}

	/**
	 * Check if the PHP version is compatible.
	 *
	 * @since 1.0.0
	 */
	public static function compatible_version() {
		if ( version_compare( PHP_VERSION, '8.3', '<' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * The backup sanity check, in case the plugin is activated in a weird way,
	 * or the versions change after activation.
	 *
	 * @since 1.0.0
	 */
	public function compatible_version_check() {
		if ( ! self::compatible_version() ) {
			if ( is_plugin_active( plugin_basename( LSX_WETU_IMPORTER_CORE ) ) ) {
				deactivate_plugins( plugin_basename( LSX_WETU_IMPORTER_CORE ) );
				add_action( 'admin_notices', array( $this, 'compatible_version_notice' ) );

				if ( isset( $_GET['activate'] ) ) {
					unset( $_GET['activate'] );
				}
			}
		}
	}

	/**
	 * Display the notice related with the older version from PHP.
	 *
	 * @since 1.0.0
	 */
	public function compatible_version_notice() {
		$class   = 'notice notice-error';
		$message = __( 'Wetu Content Importer Plugin requires PHP 8.3 or higher.', 'lsx-wetu-importer' );
		printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
	}

	/**
	 * The primary sanity check, automatically disable the plugin on activation if it doesn't
	 * meet minimum requirements.
	 *
	 * @since 1.0.0
	 */
	public static function compatible_version_check_on_activation() {
		if ( ! self::compatible_version() ) {
			deactivate_plugins( plugin_basename( LSX_WETU_IMPORTER_CORE ) );
			wp_die( esc_html__( 'Wetu Content Importer Plugin requires PHP 8.3 or higher.', 'lsx-wetu-importer' ) );
		}
	}

	// DISPLAY FUNCTIONS.

	/**
	 * Load the importer class you want to use
	 */
	public function load_class() {
		switch ( $this->tab_slug ) {
			case 'accommodation':
				$this->current_importer = new LSX_WETU_Importer_Accommodation();
				break;

			case 'destination':
				$this->current_importer = new LSX_WETU_Importer_Destination();
				break;

			case 'tour':
				$this->current_importer = new LSX_WETU_Importer_Tours();
				break;

			case 'settings':
				$this->current_importer = LSX_WETU_Importer_Settings::get_instance();
				break;

			default:
				$this->current_importer = LSX_WETU_Importer_Welcome::get_instance();
				break;
		}
	}

	/**
	 * Registers the admin page which will house the importer form.
	 */
	public function register_importer_page() {
		//add_submenu_page( 'tools.php', esc_html__( 'WETU Importer', 'tour-operator' ), esc_html__( 'WETU Importer', 'tour-operator' ), 'manage_options', 'lsx-wetu-importer', array( $this, 'display_page' ) );

		register_importer(
			'lsx-wetu-importer', // A unique slug for your importer.
			__( 'Wetu Content Importer', 'lsx-wetu-importer' ), // The name of the importer as it appears on the Tools -> Import page.
			__( 'Import your tour itineraries from WETU and display them using the Tour Operator plugin.', 'lsx-wetu-importer' ), // A brief description of the importer.
			array( $this, 'display_page' ) // The callback function that handles the importing process.
		);
	}

	/**
	 * Enqueue the JS needed to contact wetu and return your result.
	 */
	public function admin_scripts() {
		// Load the canonical unminified assets; the bundled .min files are stale.
		$min = '';

		if ( is_admin() && isset( $_GET['import'] ) && $this->plugin_slug === $_GET['import'] ) {

			// wp_enqueue_style( 'datatables', LSX_WETU_IMPORTER_URL . 'assets/css/datatables' . $min . '.css', array(), LSX_WETU_IMPORTER_VER );
			wp_enqueue_style( 'lsx-wetu-importer-style', LSX_WETU_IMPORTER_URL . 'assets/css/lsx-wetu-importer.css', array(), LSX_WETU_IMPORTER_VER );

			if ( isset( $_GET['tab'] ) ) {
				wp_enqueue_script( 'datatables', LSX_WETU_IMPORTER_URL . 'assets/js/datatables' . $min . '.js', array( 'jquery' ), LSX_WETU_IMPORTER_VER, true );
				wp_enqueue_script( 'lsx-wetu-importers-script', LSX_WETU_IMPORTER_URL . 'assets/js/lsx-wetu-importer' . $min . '.js', array( 'jquery', 'datatables' ), LSX_WETU_IMPORTER_VER, true );

				wp_localize_script(
					'lsx-wetu-importers-script',
					'lsx_tour_importer_params',
					array(
						'ajax_url'   => admin_url( 'admin-ajax.php' ),
						'ajax_nonce' => wp_create_nonce( 'lsx_wetu_ajax_action' ),
					)
				);
			}
		}
	}

	/**
	 * Display the importer administration screen
	 */
	public function display_page() {
		?>
		<div class="wrap to-wrapper">
			<?php
			$this->navigation( $this->tab_slug );
			if ( 'default' !== $this->tab_slug && 'settings' !== $this->tab_slug ) {
				$this->wetu_status();
				$this->post_status_navigation();
			}
			$this->current_importer->display_page();
			?>
		</div>
		<?php
	}

	/**
	 * Outputs the post status navigation
	 *
	 * @return void
	 */
	public function post_status_navigation() {
		?>
		<ul class="subsubsub">
			<li class="searchform"><a class="current" href="#search"><?php esc_attr_e( 'Search', 'lsx-wetu-importer' ); ?></a> | </li>
			<li class="publish"><a href="#publish"><?php esc_attr_e( 'Published', 'lsx-wetu-importer' ); ?> <span class="count"> (<?php echo esc_attr( lsx_wetu_get_post_count( $this->tab_slug, 'publish ' ) ); ?>)</span></a> | </li>
			<li class="pending"><a href="#pending"><?php esc_attr_e( 'Pending', 'lsx-wetu-importer' ); ?> <span class="count"> (<?php echo esc_attr( lsx_wetu_get_post_count( $this->tab_slug, 'pending ' ) ); ?>)</span></a>| </li>
			<li class="draft"><a href="#draft"><?php esc_attr_e( 'Draft', 'lsx-wetu-importer' ); ?></a> <span class="count"> (<?php echo esc_attr( lsx_wetu_get_post_count( $this->tab_slug, 'draft ' ) ); ?>)</span></li>

			<?php if ( 'tour' === $this->tab_slug ) { ?>
				<li class="import"> | <a class="import search-toggle"  href="#import"><?php esc_attr_e( 'WETU', 'lsx-wetu-importer' ); ?> <span class="count"> (<?php echo esc_attr( lsx_wetu_get_tour_count() ); ?>)</span></a></li>
			<?php } elseif ( ! empty( $this->queued_imports ) ) { ?>
				<li class="import"> | <a class="import search-toggle"  href="#import"><?php esc_attr_e( 'WETU Queue', 'lsx-wetu-importer' ); ?> <span class="count"> (<?php echo esc_attr( lsx_wetu_get_queue_count( $this->tab_slug ) ); ?>)</span></a></li>
			<?php } ?>
		</ul>
		<a class="documentation" target="_blank"href="https://touroperator.solutions/docs-category/wetu-content-importer/"><?php esc_attr_e( 'Documentation', 'lsx-wetu-importer' ); ?></a>
		<?php
	}

	/**
	 * Search Form
	 */
	public function search_form() {
		?>
		<form class="ajax-form" id="<?php echo esc_attr( $this->plugin_slug ); ?>-search-form" method="get" action="tools.php" data-type="<?php echo esc_attr( $this->tab_slug ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( $this->tab_slug ); ?>" />

			<?php do_action( 'lsx_wetu_importer_search_form', $this ); ?>

			<div class="normal-search">
				<input pattern=".{3,}" placeholder="<?php esc_attr_e( '3 characters minimum', 'lsx-wetu-importer' ); ?>" class="keyword" name="keyword" value=""> <input class="button button-primary submit" type="submit" value="<?php esc_attr_e( 'Search', 'lsx-wetu-importer' ); ?>" />
			</div>

			<div class="advanced-search hidden" style="display:none;">
				<textarea rows="10" cols="40" name="bulk-keywords"></textarea>
				<input class="button button-primary submit" type="submit" value="<?php esc_attr_e( 'Search', 'lsx-wetu-importer' ); ?>" />
			</div>

			<div class="ajax-loader" style="display:none;width:100%;text-align:center;">
				<span class="spinner is-active"></span>
			</div>

			<div class="ajax-loader-small" style="display:none;width:100%;text-align:center;">
				<span class="spinner is-active"></span>
			</div>

			<a class="button advanced-search-toggle" href="#"><?php esc_html_e( 'Bulk Search', 'lsx-wetu-importer' ); ?></a>

			<br />
			<div class="search-logic">
				<label><input type="radio" name="search-logic" value="or" checked/> <?php esc_html_e( 'Match Any Keywords', 'lsx-wetu-importer' ); ?></label> &nbsp; &nbsp;
				<label><input type="radio" name="search-logic" value="and" /> <?php esc_html_e( 'Match All Keywords', 'lsx-wetu-importer' ); ?></label>
			</div>
		</form>
		<?php
	}

	/**
	 * The header of the item list
	 */
	public function table_header() {
		?>
		<thead>
		<tr>
			<th style="" class="manage-column column-cb check-column no-sort" id="cb" scope="col">
				<label for="cb-select-all-1" class="screen-reader-text"><?php esc_attr_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
				<input type="checkbox" id="cb-select-all-1">
			</th>
			<th style="" class="manage-column column-order " id="order"><?php esc_attr_e( 'Order', 'lsx-wetu-importer' ); ?></th>
			<th style="" class="manage-column column-title " id="title" style="width:50%;" scope="col"><?php esc_attr_e( 'Title', 'lsx-wetu-importer' ); ?></th>
			<th style="" class="manage-column column-date" id="date" scope="col"><?php esc_attr_e( 'Date', 'lsx-wetu-importer' ); ?></th>
			<th style="" class="manage-column column-ssid" id="ssid" scope="col"><?php esc_attr_e( 'WETU ID', 'lsx-wetu-importer' ); ?></th>
		</tr>
		</thead>
		<?php
	}

	/**
	 * The footer of the item list
	 */
	public function table_footer() {
		?>
		<tfoot>
		<tr>
			<th style="" class="manage-column column-cb check-column" id="cb" scope="col">
				<label for="cb-select-all-1" class="screen-reader-text"><?php esc_attr_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
				<input type="checkbox" id="cb-select-all-1">
			</th>
			<th style="" class="manage-column column-order "><?php esc_attr_e( 'Order', 'lsx-wetu-importer' ); ?></th>
			<th style="" class="manage-column column-title" scope="col"><?php esc_attr_e( 'Title', 'lsx-wetu-importer' ); ?></th>
			<th style="" class="manage-column column-date" scope="col"><?php esc_attr_e( 'Date', 'lsx-wetu-importer' ); ?></th>
			<th style="" class="manage-column column-ssid" scope="col"><?php esc_attr_e( 'WETU ID', 'lsx-wetu-importer' ); ?></th>
		</tr>
		</tfoot>
		<?php
	}

	/**
	 * Displays the importers navigation.
	 *
	 * @param $tab string
	 */
	public function navigation( $tab = '' ) {
		$post_types = array(
			'tour'          => esc_html__( 'Tours', 'lsx-wetu-importer' ),
			'accommodation' => esc_html__( 'Accommodation', 'lsx-wetu-importer' ),
			'destination'   => esc_html__( 'Destinations', 'lsx-wetu-importer' ),
		);

		echo wp_kses_post( '<div class="wp-filter">' );
		echo wp_kses_post( '<ul class="filter-links">' );
		echo wp_kses_post( '<li><a class="' . $this->itemd( $tab, 'default', 'current', false ) . '" href="' . admin_url( 'admin.php' ) . '?import=' . $this->plugin_slug . '">' . esc_html__( 'Home', 'lsx-wetu-importer' ) . '</a></li>' );

		foreach ( $post_types as $post_type => $label ) {
			echo wp_kses_post( ' | <li><a class="' . $this->itemd( $tab, $post_type, 'current', false ) . '" href="' . admin_url( 'admin.php' ) . '?import=' . $this->plugin_slug . '&tab=' . $post_type . '">' . $label . '</a></li>' );
		}

		echo wp_kses_post( ' | <li><a class="' . $this->itemd( $tab, 'settings', 'current', false ) . '" href="' . admin_url( 'admin.php' ) . '?import=' . $this->plugin_slug . '&tab=settings">' . esc_html__( 'Settings', 'lsx-wetu-importer' ) . '</a></li>' );
		echo wp_kses_post( '</ul> </div>' );
	}

	/**
	 * Wetu Status Bar.
	 */
	public function wetu_status() {
		$tours  = get_transient( 'lsx_ti_tours' );
		$error  = get_transient( 'lsx_ti_tours_error' );
		$result = true;

		if ( isset( $_GET['refresh_tours'] ) ) {
			$nonce = isset( $_GET['lsx_wetu_refresh_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['lsx_wetu_refresh_nonce'] ) ) : '';
			if ( wp_verify_nonce( $nonce, 'lsx_wetu_refresh_tours' ) ) {
				$result = $this->update_options();
			} else {
				$result = esc_html__( 'Refresh link expired, please reload the page and try again.', 'lsx-wetu-importer' );
			}
		} elseif ( ( '' === $tours || false === $tours ) && false === $error ) {
			$result = $this->update_options();
		} elseif ( false !== $error ) {
			$result = $error;
		}

		echo '<div class="wetu-status tour-wetu-status"><h3>' . esc_html__( 'Wetu Status', 'lsx-wetu-importer' ) . ' - ';

		if ( true === $result ) {
			echo '<span style="color:green;">' . esc_html__( 'Connected', 'lsx-wetu-importer' ) . '</span>';
			echo ' - <small><a href="#">' . esc_html__( 'Refresh', 'lsx-wetu-importer' ) . '</a></small>';
		} else {
			echo '<span style="color:red;">' . esc_html( (string) $result ) . '</span>';
		}
		echo '</h3>';
		echo '</div>';
	}

	/**
	 * Set_taxonomy with some terms
	 */
	public function team_member_checkboxes( $selected = array() ) {
		if ( post_type_exists( 'team' ) ) {
			?>
			<ul>
				<?php
					$team_args = array(
						'post_type'      => 'team',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'no_found_rows'  => true,
						'fields'         => 'ids',
					);

					$team_members = new WP_Query( $team_args );

					if ( $team_members->have_posts() ) {
						foreach ( $team_members->posts as $member ) {
							?>
							<li><input class="team" <?php $this->checked( $selected, $member ); ?> type="checkbox" value="<?php echo esc_attr( $member ); ?>" /> <?php echo wp_kses_post( get_the_title( $member ) ); ?></li>
							<?php
						}
					} else {
						?>
						<li><input class="team" type="checkbox" value="0" /> <?php esc_html_e( 'None', 'lsx-wetu-importer' ); ?></li>
						<?php
					}
					?>
			</ul>
			<?php
		}
	}


	// GENERAL FUNCTIONS.

	/**
	 * Checks to see if an item is checked.
	 *
	 * @param $haystack array|string
	 * @param $needle string
	 * @param $echo bool
	 */
	public function checked( $haystack = false, $needle = '', $echo = true ) {
		$return = $this->itemd( $haystack, $needle, 'checked', false );

		if ( '' !== $return ) {
			if ( true === $echo ) {
				echo wp_kses_post( $return );
			} else {
				return $return;
			}
		}
	}

	/**
	 * Checks to see if an item is checked.
	 *
	 * @param $haystack array|string
	 * @param $needle string
	 * @param $echo bool
	 */
	public function selected( $haystack = false, $needle = '', $echo = true ) {
		$return = $this->itemd( $haystack, $needle, 'selected' );

		if ( '' !== $return ) {
			if ( true === $echo ) {
				echo wp_kses_post( $return );
			} else {
				return $return;
			}
		}
	}

	/**
	 * Checks to see if an item is selected. If $echo is false,  it will return the $type if conditions are true.
	 *
	 * @param $haystack array|string
	 * @param $needle string
	 * @param $type string
	 * @param $wrap bool
	 * @return $html string
	 */
	public function itemd( $haystack = false, $needle = '', $type = '', $wrap = true ) {
		$html = '';

		if ( '' !== $type ) {
			if ( ! is_array( $haystack ) ) {
				$haystack = array( $haystack );
			}
			if ( in_array( $needle, $haystack ) ) {
				if ( true === $wrap || 'true' === $wrap ) {
					$html = $type . '="' . $type . '"';
				} else {
					$html = $type;
				}
			}
		}

		return $html;
	}

	/**
	 * Grabs any attachments for the current item
	 */
	public function find_attachments( $id = false ) {
		if ( false !== $id && $this->found_attachments_post !== $id ) {
			$this->found_attachments      = array();
			$this->found_attachments_post = $id;
			$attachments_args             = array(
				'post_parent'    => $id,
				'post_status'    => 'inherit',
				'post_type'      => 'attachment',
				'order'          => 'ASC',
				'posts_per_page' => -1,
			);

			$attachments = new WP_Query( $attachments_args );

			if ( $attachments->have_posts() ) {
				foreach ( $attachments->posts as $attachment ) {
					$this->found_attachments[ $attachment->ID ] = str_replace( array( '.jpg', '.png', '.jpeg' ), '', $attachment->post_title );
				}
			}
		}
	}

	// CUSTOM FIELD FUNCTIONS.

	/**
	 * Saves the room data
	 */
	public function save_custom_field( $value = false, $meta_key = '', $id = 0, $decrease = false, $unique = true ) {
		if ( false !== $value ) {
			if ( false !== $decrease ) {
				$value = intval( $value );
				$value--;
			}
			$prev = get_post_meta( $id, $meta_key, true );
			if ( false !== $id && '0' !== $id && false !== $prev ) {
				if ( true === $unique ) {
					// if its a post connection then merge the current destinations
					if ( in_array( $meta_key , tour_operator()->legacy->admin->connections ) ) {
						$this->save_merged_field( $id, $meta_key, $value, $prev );
					} else {
						update_post_meta( $id, $meta_key, $value, $prev );
					}
				} else {
					add_post_meta( $id, $meta_key, $value, $unique );
				}
			}
		}
	}

	public function save_merged_field( $post_id, $meta_key, $connected_id, $prev ) {
		// No Previous Accommodation detected.
		if ( false === $prev ) {
			add_post_meta( $post_id, $meta_key, array( $connected_id ), true );
		} else {
			if ( ! is_array( $prev ) ) {
				$new = array( $prev );
			} else {
				$new = $prev;
			}
			$new[] = $connected_id;
			$new   = array_unique( $new );
			update_post_meta( $post_id, $meta_key, $new, $prev );
		}
	}

	/**
	 * Grabs the custom fields,  and resaves an array of unique items.
	 */
	public function cleanup_posts() {
		if ( ! empty( $this->cleanup_posts ) ) {

			foreach ( $this->cleanup_posts as $id => $key ) {
				$prev_items = get_post_meta( $id, $key, false );
				if ( is_array( $prev_items ) && ! empty( $prev_items ) ) {
					$new_items  = array_unique( $prev_items );
					delete_post_meta( $id, $key );
	
					foreach ( $new_items as $new_item ) {
						add_post_meta( $id, $key, $new_item, false );
					}
				}
			}
		}
	}

	// TAXONOMY FUNCTIONS.

	/**
	 * Set_taxonomy with some terms
	 */
	public function set_taxonomy( $taxonomy, $terms, $id ) {
		$result = array();

		if ( ! empty( $terms ) && is_array( $terms ) ) {
			foreach ( $terms as $term_name ) {
				if ( $id ) {
					$term = term_exists( trim( $term_name ), $taxonomy );
					if ( ! $term ) {
						$term = $this->insert_term_with_nonce( $term_name, $taxonomy );

						if ( is_wp_error( $term ) ) {
							echo wp_kses_post( $term->get_error_message() );
						} else {
							wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );
						}
					} else {
						wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );
					}
				} else {
					$result[] = trim( $term_name );
				}
			}
		}
		return $result;
	}

	/**
	 * Inserts a term while satisfying Tour Operator's term-thumbnail nonce check.
	 *
	 * @param string            $name     Term name.
	 * @param string            $taxonomy Taxonomy.
	 * @param array|false       $args     Optional. Term args.
	 * @return array|WP_Error
	 */
	public function insert_term_with_nonce( $name, $taxonomy, $args = array() ) {
		$previous = isset( $_REQUEST['lsx_to_term_thumbnail_nonce'] ) ? $_REQUEST['lsx_to_term_thumbnail_nonce'] : null;
		$_REQUEST['lsx_to_term_thumbnail_nonce'] = wp_create_nonce( 'lsx_to_save_term_thumbnail' );
		$term = wp_insert_term( trim( $name ), $taxonomy, $args );
		if ( null === $previous ) {
			unset( $_REQUEST['lsx_to_term_thumbnail_nonce'] );
		} else {
			$_REQUEST['lsx_to_term_thumbnail_nonce'] = $previous;
		}
		return $term;
	}

	/**
	 * Sets the terms of the current post
	 *
	 * @param boolean $id
	 * @param boolean $name
	 * @param boolean $taxonomy
	 * @param boolean $parent
	 * @return int|false
	 */
	public function set_term( $id = false, $name = false, $taxonomy = false, $parent = false ) {
		$term = term_exists( $name, $taxonomy );
		if ( ! $term ) {
			if ( false !== $parent ) {
				$parent = array(
					'parent' => $parent,
				);
			}
			$term = $this->insert_term_with_nonce( $name, $taxonomy, $parent );

			if ( is_wp_error( $term ) ) {
				echo wp_kses_post( $term->get_error_message() );
				return false;
			} else {
				wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );
			}
		} else {
			wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );
		}

		return $term['term_id'];
	}

	/**
	 * set_taxonomy with some terms
	 */
	public function taxonomy_checkboxes( $taxonomy = false, $selected = array() ) {
		$return = '';

		if ( false !== $taxonomy ) {
			$return .= '<ul>';
			$terms   = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$return .= '<li><input class="' . $taxonomy . '" ' . $this->checked( $selected, $term->term_id, false ) . ' type="checkbox" value="' . $term->term_id . '" /> ' . $term->name . '</li>';
				}
			} else {
				$return .= '<li><input type="checkbox" value="" /> ' . __( 'None', 'lsx-wetu-importer' ) . '</li>';
			}

			$return .= '</ul>';
		}

		return $return;
	}

	// MAP FUNCTIONS

	/**
	 * Saves the longitude and lattitude, as well as sets the map marker.
	 */
	public function set_map_data( $data, $id, $zoom = '10' ) {
		$longitude = false;
		$latitude  = false;
		$address   = false;

		if ( isset( $data[0]['position'] ) ) {
			if ( isset( $data[0]['position']['driving_latitude'] ) ) {
				$latitude = $data[0]['position']['driving_latitude'];
			} elseif ( isset( $data[0]['position']['latitude'] ) ) {
				$latitude = $data[0]['position']['latitude'];
			}

			if ( isset( $data[0]['position']['driving_longitude'] ) ) {
				$longitude = $data[0]['position']['driving_longitude'];
			} elseif ( isset( $data[0]['position']['longitude'] ) ) {
				$longitude = $data[0]['position']['longitude'];
			}
		}

		if ( isset( $data[0]['content'] ) && isset( $data[0]['content']['contact_information'] ) ) {
			if ( isset( $data[0]['content']['contact_information']['address'] ) ) {
				$address = wp_strip_all_tags( $data[0]['content']['contact_information']['address'] );
				$address = explode( "\n", $address );

				foreach ( $address as $bitkey => $bit ) {
					$bit = ltrim( rtrim( $bit ) );

					if ( false === $bit || '' === $bit || null === $bit || empty( $bit ) ) {
						unset( $address[ $bitkey ] );
					}
				}

				$address = implode( ', ', $address );
				$address = str_replace( ', , ', ', ', $address );
			}
		}

		if ( false !== $longitude ) {
			$location_data = array(
				'address'   => (string) $address,
				'latitude'  => (string) $latitude,
				'longitude' => (string) $longitude,
				'zoom'      => (string) $zoom,
				'elevation' => '',
			);

			if ( false !== $id && '0' !== $id ) {
				$prev = get_post_meta( $id, 'location', true );
				update_post_meta( $id, 'location', $location_data, $prev );
			} else {
				add_post_meta( $id, 'location', $location_data, true );
			}
		}
	}

	// IMAGE FUNCTIONS

	/**
	 * Creates the main gallery data
	 */
	public function set_featured_image( $data, $id ) {
		if ( is_array( $data[0]['content']['images'] ) && ! empty( $data[0]['content']['images'] ) ) {
			$this->featured_image = $this->attach_image(
				$data[0]['content']['images'][0],
				$id,
				array(
					'width'    => '800',
					'height'   => '600',
					'cropping' => 'h',
				)
			);

			if ( false !== $this->featured_image ) {
				update_post_meta( $id, '_thumbnail_id', $this->featured_image );
			}
		}
	}

	/**
	 * Sets a banner image
	 */
	public function set_banner_image( $data, $id, $content = array( 'none' ) ) {
		if ( is_array( $data[0]['content']['images'] ) && ! empty( $data[0]['content']['images'] ) ) {
			if ( in_array( 'unique_banner_image', $content ) && isset( $data[0]['destination_image'] ) && is_array( $data[0]['destination_image'] ) ) {
				$temp_banner = $this->attach_image(
					$data[0]['destination_image'],
					$id,
					array(
						'width'    => '1920',
						'height'   => '600',
						'cropping' => 'c',
					)
				);
			} else {
				$temp_banner = $this->attach_image(
					$data[0]['content']['images'][1],
					$id,
					array(
						'width'    => '1920',
						'height'   => '600',
						'cropping' => 'c',
					)
				);
			}

			if ( false !== $temp_banner ) {
				$this->banner_image = $temp_banner;

				$new_banner = array(
					'banner_image' => array(
						'cmb-field-0' => $this->banner_image,
					),
				);

				update_post_meta( $id, 'image_group', $new_banner );
			}
		}
	}

	public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
		if ( ! $url || ! $post_id ) {
			return new WP_Error( 'missing', 'Need a valid URL and post ID...' ); }
		$att_id = false;

		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// Download file to temp location, returns full server path to temp file.

		// Initialise the filesystem.
		WP_Filesystem();

		$image = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( ! is_wp_error( $image ) && ! empty( $image ) && isset( $image['response'] ) && isset( $image['response']['code'] ) && 200 === (int) $image['response']['code'] ) {
			$body = wp_remote_retrieve_body( $image );
			$decoded = json_decode( $body, true );
			$error_message = $this->get_wetu_error_message( $decoded );
			if ( '' !== $error_message ) {
				$this->report_wetu_error( $error_message );
				return false;
			}
			$tmp = wp_tempnam( 'wetu-image' );
			if ( ! $tmp ) {
				return false;
			}
			$wp_filesystem->put_contents( $tmp, $body );
			$wp_filesystem->chmod( $tmp, FS_CHMOD_FILE );

			preg_match( '/[^\?]+\.(tif|TIFF|jpg|JPG|jpe|JPE|jpeg|JPEG|gif|GIF|png|PNG|pdf|PDF|bmp|BMP)/', $url, $matches );    // fix file filename for query strings
			$url_filename = basename( $matches[0] );
			$url_filename = str_replace( '%20', '_', $url_filename );
			// extract filename from url for title
			$url_type = wp_check_filetype( $url_filename );                                           // determine file type (ext and mime/type)

			// override filename if given, reconstruct server path.
			if ( ! empty( $filename ) && ' ' != $filename ) {
				$filename = sanitize_file_name( $filename );
				$tmppath  = pathinfo( $tmp );

				$extension = '';
				if ( isset( $tmppath['extension'] ) ) {
					$extension = $tmppath['extension'];
				}

				$new = $tmppath['dirname'] . '/' . $filename . '.' . $extension;
				$wp_filesystem->move( $tmp, $new );                                                                 // renames temp file on server
				$tmp = $new;                                                                        // push new filename (in path) to be used in file array later
			}

			// assemble file data (should be built like $_FILES since wp_handle_sideload() will be using).
			$file_array['tmp_name'] = $tmp;                                                         // full server path to temp file

			if ( ! empty( $filename ) && ' ' != $filename ) {
				$file_array['name'] = $filename . '.' . $url_type['ext'];                           // user given filename for title, add original URL extension
			} else {
				$file_array['name'] = $url_filename;                                                // just use original URL filename
			}

			// set additional wp_posts columns.
			if ( empty( $post_data['post_title'] ) ) {

				$url_filename = str_replace( '%20', ' ', $url_filename );

				$post_data['post_title'] = basename( $url_filename, '.' . $url_type['ext'] );         // just use the original filename (no extension)
			}

			// make sure gets tied to parent.
			if ( empty( $post_data['post_parent'] ) ) {
				$post_data['post_parent'] = $post_id;
			}

			// do the validation and storage stuff.
			$att_id = media_handle_sideload( $file_array, $post_id, null, $post_data );             // $post_data can override the items saved to wp_posts table, like post_mime_type, guid, post_parent, post_title, post_content, post_status

			// If error storing permanently, unlink.
			if ( is_wp_error( $att_id ) ) {
				wp_delete_file( $file_array['tmp_name'] );
				return false;
			}
		}
		return $att_id;
	}

	// AJAX FUNCTIONS
	/**
	 * Run through the accommodation grabbed from the DB.
	 */
	public function process_ajax_search() {
		$this->current_importer->process_ajax_search();
		wp_die();
	}

	/**
	 * Connect to wetu
	 */
	public function process_ajax_import() {
		$this->current_importer->process_ajax_import();
		wp_die();
	}

	/**
	 * Formats the row for the completed list.
	 */
	public function format_completed_row( $response ) {
		echo wp_kses_post( '<li class="post-' . $response . '"><span class="dashicons dashicons-yes"></span> <a target="_blank" href="' . get_permalink( $response ) . '">' . get_the_title( $response ) . '</a></li>' );
	}

	/**
	 * Formats the error.
	 */
	public function format_error( $response ) {
		echo wp_kses_post( '<li class="post-error"><span class="dashicons dashicons-no"></span>' . $response . '</li>' );
	}

	/**
	 * Returns the WETU API error message when the response is an error payload.
	 *
	 * @param mixed $data Decoded response.
	 * @return string
	 */
	public function get_wetu_error_message( $data ) {
		if ( is_array( $data ) ) {
			if ( isset( $data['error'] ) && '' !== trim( (string) $data['error'] ) ) {
				return (string) $data['error'];
			}
			if ( isset( $data[0] ) && is_array( $data[0] ) && isset( $data[0]['error'] ) && '' !== trim( (string) $data[0]['error'] ) ) {
				return (string) $data[0]['error'];
			}
		}
		return '';
	}

	/**
	 * Builds a user-facing message for a WETU API failure.
	 *
	 * @param string $reason Error reason.
	 * @return string
	 */
	public function get_wetu_error_user_message( $reason = '' ) {
		$reason = trim( (string) $reason );
		if ( '' === $reason ) {
			$reason = esc_html__( 'The WETU API returned an invalid response.', 'lsx-wetu-importer' );
		}
		return sprintf(
			/* translators: %s: WETU API error reason. */
			esc_html__( 'WETU API error: %s. The API key may not have access to this content.', 'lsx-wetu-importer' ),
			$reason
		);
	}

	/**
	 * Logs and stores a WETU API error for administrators.
	 *
	 * @param string $reason Error reason.
	 * @return string
	 */
	public function report_wetu_error( $reason = '' ) {
		$message = $this->get_wetu_error_user_message( $reason );
		$sanitized = preg_replace( '#https?://[^\s"\']+#i', '[url removed]', wp_strip_all_tags( $message ) );
		error_log( 'LSX WETU Importer: ' . $sanitized ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		set_transient( 'lsx_wetu_importer_last_error', $sanitized, 5 * MINUTE_IN_SECONDS );
		return $sanitized;
	}

	/**
	 * Normalises a WETU pin response (accommodation/destination) to a single record.
	 *
	 * @param mixed $data Decoded response.
	 * @return array|false
	 */
	public function normalize_wetu_pin_record( $data ) {
		if ( ! is_array( $data ) || empty( $data ) ) {
			return false;
		}
		if ( '' !== $this->get_wetu_error_message( $data ) ) {
			return false;
		}
		$record = $data;
		if ( isset( $data[0] ) && is_array( $data[0] ) ) {
			$record = $data[0];
		}
		if ( ! is_array( $record ) || empty( $record ) ) {
			return false;
		}
		if ( ! isset( $record['name'] ) && ! isset( $record['id'] ) && ! isset( $record['content'] ) && ! isset( $record['type'] ) ) {
			return false;
		}
		return $record;
	}

	/**
	 * Normalises a WETU tour/itinerary response to a single record.
	 *
	 * @param mixed $data Decoded response.
	 * @return array|false
	 */
	public function normalize_wetu_tour_record( $data ) {
		if ( ! is_array( $data ) || empty( $data ) ) {
			return false;
		}
		if ( '' !== $this->get_wetu_error_message( $data ) ) {
			return false;
		}
		$record = $data;
		if ( isset( $data[0] ) && is_array( $data[0] ) && ( isset( $data[0]['name'] ) || isset( $data[0]['identifier'] ) ) ) {
			$record = $data[0];
		}
		if ( ! is_array( $record ) || empty( $record ) ) {
			return false;
		}
		if ( ! isset( $record['name'] ) && ! isset( $record['identifier'] ) && ! isset( $record['legs'] ) ) {
			return false;
		}
		return $record;
	}

	/**
	 * Does a multine search
	 */
	public function multineedle_stripos( $haystack, $needles, $offset = 0 ) {
		$found        = false;
		$needle_count = count( $needles );

		foreach ( $needles as $needle ) {
			if ( false !== stripos( $haystack, $needle, $offset ) ) {
				$found[] = true;
			}
		}

		if ( false !== $found && count( $found ) === $needle_count ) {
			return true;
		} else {
			return false;
		}
	}

	/**
	 * Set the Video date
	 */
	public function set_video_data( $data, $id ) {
		if ( ! empty( $data[0]['content']['youtube_videos'] ) && is_array( $data[0]['content']['youtube_videos'] ) ) {
			$videos = false;

			foreach ( $data[0]['content']['youtube_videos'] as $video ) {
				$temp_video = array();

				if ( isset( $video['label'] ) ) {
					$temp_video['title'] = $video['label'];
				}
				if ( isset( $video['description'] ) ) {
					$temp_video['description'] = wp_strip_all_tags( $video['description'] );
				}
				if ( isset( $video['url'] ) ) {
					$temp_video['url'] = $video['url'];
				}

				$temp_video['thumbnail'] = '';
				$videos[]                = $temp_video;
			}

			if ( false !== $id && '0' !== $id ) {
				update_post_meta( $id, 'videos', $videos );
			} else {
				add_post_meta( $id, 'videos', $videos, true );
			}
		}
	}

	public function shuffle_assoc( &$array ) {
		$new  = array();
		$keys = array_keys( $array );

		shuffle( $keys );

		foreach ( $keys as $key ) {
			$new[ $key ] = $array[ $key ];
		}

		$array = $new;

		return true;
	}

	/**
	 * TOOL FUNCTIONS
	 */

	/**
	 * Grab all the current accommodation posts via the lsx_wetu_id field.
	 */
	public function find_current_accommodation( $post_type = 'accommodation' ) {
		global $wpdb;
		$return = array();

		if ( ! in_array( $post_type, array( 'accommodation', 'destination', 'tour' ), true ) ) {
			return $return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$current_accommodation = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT key1.post_id,key1.meta_value
				FROM {$wpdb->postmeta} key1

				INNER JOIN  {$wpdb->posts} key2
				ON key1.post_id = key2.ID

				WHERE key1.meta_key = 'lsx_wetu_id'
				AND key2.post_type = %s
				AND key2.post_status IN ('publish','draft','pending','private','future')

				ORDER BY ( key2.post_status = 'publish' ) DESC, key1.post_id DESC
				LIMIT 0,5000",
				$post_type
			)
		);

		if ( null !== $current_accommodation && ! empty( $current_accommodation ) ) {
			foreach ( $current_accommodation as $accom ) {
				if ( ! isset( $return[ $accom->meta_value ] ) ) {
					$return[ $accom->meta_value ] = $accom->post_id;
				}
			}
		}

		return $return;
	}

	/**
	 * Grab all the current accommodation posts via the lsx_wetu_id field.
	 *
	 * @return boolean / array
	 */
	public function find_current_destinations() {
		return $this->find_current_accommodation( 'destination' );
	}

	/**
	 * Connects the destinations post type
	 *
	 * @param $day array
	 * @param $id string
	 * @return boolean / string
	 */
	public function set_destination( $day, $id, $leg_counter ) {
		$dest_id    = false;
		$country_id = false;

		if ( false === $this->current_destinations ) {
			$this->current_destinations = $this->find_current_destinations();
		}

		if ( isset( $day['destination_content_entity_id'] ) && ! empty( $day['destination_content_entity_id'] ) ) {
			if ( false !== $this->current_destinations && ! empty( $this->current_destinations ) && array_key_exists( $day['destination_content_entity_id'], $this->current_destinations ) ) {
				$dest_id = $this->current_destinations[ $day['destination_content_entity_id'] ];

				// TODO Check for attachments here.
				$this->destination_images[ $id ][] = array( $dest_id, $day['destination_content_entity_id'] );

				// Check if there is a country asigned.
				$potential_id    = wp_get_post_parent_id( $dest_id );
				$country_wetu_id = get_post_meta( $potential_id, 'lsx_wetu_id', true );

				if ( false !== $country_wetu_id ) {
					$country_id = $this->set_country( $country_wetu_id, $id );
					// $this->destination_images[ $id ][] = array( $id, $country_wetu_id );
				}
			} elseif ( ! empty( $this->api_key ) ) {
				$destination_json = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key ) . '/Get?ids=' . rawurlencode( $day['destination_content_entity_id'] ), array( 'timeout' => 20 ) );

				if ( ! is_wp_error( $destination_json ) && ! empty( $destination_json ) && isset( $destination_json['response'] ) && isset( $destination_json['response']['code'] ) && 200 === $destination_json['response']['code'] ) {

					$destination_data = json_decode( $destination_json['body'], true );
					$error_message    = $this->get_wetu_error_message( $destination_data );

					if ( ! empty( $destination_data ) && '' === $error_message && false !== $this->normalize_wetu_pin_record( $destination_data ) ) {
						$destination_title = $day['destination_content_entity_id'];

						if ( isset( $destination_data[0]['name'] ) ) {
							$destination_title = $destination_data[0]['name'];
						}

						if ( isset( $destination_data[0]['map_object_id'] ) && isset( $destination_data[0]['position']['country_content_entity_id'] )
							&& $destination_data[0]['map_object_id'] !== $destination_data[0]['position']['country_content_entity_id'] ) {

							$country_id = $this->set_country( $destination_data[0]['position']['country_content_entity_id'], $id );
							// Save the destination so we can grab the tour featured image and banner from them.
						}

						$dest_post = array(
							'post_type'   => 'destination',
							'post_status' => 'draft',
							'post_title'  => $destination_title,
						);

						if ( false !== $country_id ) {
							$dest_post['post_parent'] = $country_id;
						}
						$dest_id = wp_insert_post( $dest_post );

						// Make sure we register the.
						$this->current_destinations[ $day['destination_content_entity_id'] ] = $dest_id;

						// If there are images attached then use the destination.
						if ( isset( $destination_data[0]['content']['images'] ) && ! empty( $destination_data[0]['content']['images'] ) ) {
							$this->destination_images[ $id ][] = array( $dest_id, $day['destination_content_entity_id'] );
						}

						$this->save_custom_field( $day['destination_content_entity_id'], 'lsx_wetu_id', $dest_id );
					} else {
						$this->report_wetu_error( $error_message );
					}
				} elseif ( is_wp_error( $destination_json ) ) {
					$this->report_wetu_error( $destination_json->get_error_message() );
				} else {
					/* translators: %d: HTTP response status code. */
					$this->report_wetu_error( sprintf( esc_html__( 'WETU API request failed with HTTP %d.', 'lsx-wetu-importer' ), (int) wp_remote_retrieve_response_code( $destination_json ) ) );
				}
			}
		}

		// Lets double check for a country before proceeding.
		if ( false === $country_id && isset( $day['country_content_entity_id'] ) ) {
			$country_id = $this->set_country( $day['country_content_entity_id'], $id );
		}

		// If there is a region, then save it.
		if ( '' !== $dest_id && false !== $dest_id ) {
			$post_type = get_post_type( $id );

			// Attach the destination to the current tour.
			$this->save_custom_field( $dest_id, 'destination_to_' . $post_type, $id, false, true );

			// Attach the tour to the related destination.
			$this->save_custom_field( $id, $post_type . '_to_destination', $dest_id, false, true );

			// Save the item to display in the queue
			$this->queue_item( $dest_id );

			// Save the item to clean up the amount of connections.
			//$this->cleanup_posts[ $dest_id ] = 'tour_to_destination';
		}

		return $dest_id;
	}

	/**
	 * Connects the destinations post type
	 *
	 * @param $dest_id string
	 * @param $country_id array
	 * @param $id string
	 *
	 * @return string
	 */
	public function set_country( $country_wetu_id, $id ) {
		$country_id                 = false;
		if ( false === $this->current_destinations ) {
			$this->current_destinations = $this->find_current_destinations();
		}

		if ( false !== $this->current_destinations && ! empty( $this->current_destinations ) && array_key_exists( $country_wetu_id, $this->current_destinations ) ) {
			$country_id                        = $this->current_destinations[ $country_wetu_id ];
			$this->destination_images[ $id ][] = array( $country_id, $country_wetu_id );
		} elseif ( ! empty( $this->api_key ) ) {
			$country_json = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key ) . '/Get?ids=' . rawurlencode( $country_wetu_id ), array( 'timeout' => 20 ) );

			if ( ! is_wp_error( $country_json ) && ! empty( $country_json ) && isset( $country_json['response'] ) && isset( $country_json['response']['code'] ) && 200 === $country_json['response']['code'] ) {
				$country_data  = json_decode( $country_json['body'], true );
				$error_message = $this->get_wetu_error_message( $country_data );
				$record        = $this->normalize_wetu_pin_record( $country_data );
				if ( false === $record ) {
					$this->report_wetu_error( $error_message );
				} else {
					$country_data = array( $record );

					// Format the title of the destination if its available,  otherwise default to the WETU ID.
					$country_title = $country_wetu_id;

					if ( ! empty( $country_data[0]['name'] ) ) {
						$country_title = $country_data[0]['name'];
					}

					$country_id = wp_insert_post(
						array(
							'post_type'   => 'destination',
							'post_status' => 'draft',
							'post_title'  => $country_title,
						)
					);

					// add the country to the current destination stack
					$this->current_destinations[ $country_wetu_id ] = $country_id;

					// Check if there are images and save fore use later.
					if ( isset( $country_data[0]['content']['images'] ) && ! empty( $country_data[0]['content']['images'] ) ) {
						$this->destination_images[ $id ][] = array( $country_id, $country_wetu_id );
					}

					// Save the wetu field
					$this->save_custom_field( $country_wetu_id, 'lsx_wetu_id', $country_id );
				}
			} elseif ( is_wp_error( $country_json ) ) {
				$this->report_wetu_error( $country_json->get_error_message() );
			} else {
				/* translators: %d: HTTP response status code. */
				$this->report_wetu_error( sprintf( esc_html__( 'WETU API request failed with HTTP %d.', 'lsx-wetu-importer' ), (int) wp_remote_retrieve_response_code( $country_json ) ) );
			}
		}

		if ( '' !== $country_id && false !== $country_id ) {
			$post_type = get_post_type( $id );
			if ( 'destination' !== $post_type ) {
				// Attach the tour to the country.
				$this->save_custom_field( $id, $post_type . '_to_destination', $country_id, false, true );

				// Save the destination to the current tour.
				$this->save_custom_field( $country_id, 'destination_to_' . $post_type, $id, false, true );
			}

			$this->queue_item( $country_id );
			return $country_id;
		}
		return false;
	}

	/**
	 * Decides the post status to use when importing into an existing or new post.
	 *
	 * Editors' chosen statuses are kept for posts that were already imported. Anything
	 * else (new posts, placeholders, trash) is published.
	 *
	 * @param int $id The post ID, or 0 for a new post.
	 * @return string
	 */
	public function get_import_post_status( $id = 0 ) {
		$id = (int) $id;
		if ( 0 >= $id ) {
			return 'publish';
		}
		$current_status = get_post_status( $id );
		if ( in_array( $current_status, array( 'draft', 'pending', 'private', 'future' ), true ) && '' !== (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) ) {
			return $current_status;
		}
		return 'publish';
	}

	/**
	 * Que an item to be saved.
	 *
	 * @param   $id     int
	 */
	public function queue_item( $id ) {
		if ( is_array( $this->import_queue ) && ! in_array( $id, $this->import_queue ) ) {
			$this->import_queue[] = $id;
		} else {
			$this->import_queue[] = $id;
		}
	}

	/**
	 * Saves the queue to the option.
	 */
	public function save_queue() {
		if ( empty( $this->import_queue ) ) {
			return;
		}
		$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
		if ( ! is_array( $queued_imports ) ) {
			$queued_imports = array();
		}
		$saved_imports         = array_values( array_unique( array_merge( $queued_imports, $this->import_queue ) ) );
		update_option( 'lsx_wetu_importer_que', $saved_imports, false );
		$this->queued_imports  = $saved_imports;
		$this->import_queue    = array();
	}

	/**
	 * SAVE OPTIONS
	 */

	/**
	 * Save the list of Tours into an option
	 */
	public function update_options() {
		$own     = '';
		$options = array();
		delete_option( 'lsx_ti_tours_api_options' );

		if ( isset( $_GET['own'] ) ) {
			$this->current_importer->url_qs .= '&own=true';
			$options[]                       = 'own';
		}

		$type = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '';
		if ( ! in_array( $type, array( 'personal', 'Personal', 'sample', 'allitineraries' ), true ) ) {
			$type = '';
		}
		if ( '' !== $type && 'allitineraries' !== $type ) {
			$this->current_importer->url_qs .= '&type=' . rawurlencode( $type );
			$options[]                       = $type;
		} else {
			$options[]                       = 'sample';
			$this->current_importer->url_qs .= '&type=sample';
		} 

		$url  = str_replace( 'Pins', 'Itinerary', $this->current_importer->url . '/V8/List?' . $this->current_importer->url_qs );
		$url .= '&results=2000';

		$url = apply_filters( 'lsx_wetu_tour_refresh_url', $url );

		add_option( 'lsx_ti_tours_api_options', $options );
		$data = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $data ) ) {
			$message = $data->get_error_message();
			set_transient( 'lsx_ti_tours_error', $message, 5 * MINUTE_IN_SECONDS );
			return $message;
		}
		if ( ! isset( $data['response'] ) || ! isset( $data['response']['code'] ) || 200 !== (int) $data['response']['code'] ) {
			$message = esc_html__( 'There was a problem connecting to WETU.', 'lsx-wetu-importer' );
			set_transient( 'lsx_ti_tours_error', $message, 5 * MINUTE_IN_SECONDS );
			return $message;
		}
		$tours = json_decode( wp_remote_retrieve_body( $data ), true );

		if ( isset( $tours['error'] ) ) {
			set_transient( 'lsx_ti_tours_error', $tours['error'], 5 * MINUTE_IN_SECONDS );
			return $tours['error'];
		} elseif ( isset( $tours['itineraries'] ) && ! empty( $tours['itineraries'] ) ) {
			delete_transient( 'lsx_ti_tours_error' );
			set_transient( 'lsx_ti_tours', $tours['itineraries'], 60 * 60 * 4 );
			return true;
		}
		$message = esc_html__( 'No tours were returned by WETU.', 'lsx-wetu-importer' );
		set_transient( 'lsx_ti_tours_error', $message, 5 * MINUTE_IN_SECONDS );
		return $message;
	}

	/**
	 * Gets the post_id from the key
	 *
	 * @param boolean $wetu_id
	 * @return string
	 */
	public function get_post_id_by_key_value( $wetu_id = false ) {
		global $wpdb;
		$id = false;
		if ( false !== $wetu_id && '' !== $wetu_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM `{$wpdb->postmeta}` WHERE `meta_key` = 'lsx_wetu_id' AND `meta_value` = %s", $wetu_id ) );
			if ( false !== $result && ! empty( $result ) ) {
				$id = $result;
			}
		}
		return $id;
	}
}

$lsx_wetu_importer = LSX_WETU_Importer::get_instance();
