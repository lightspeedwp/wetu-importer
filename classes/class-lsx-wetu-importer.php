<?php
/**
 * The main plugin class.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0+
 * @link
 * @copyright 2016 LightSpeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-lsx-wetu-importer-images.php';

/**
 * The Main plugin class.
 */
class LSX_WETU_Importer {

	use LSX_WETU_Importer_Images;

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
	 * The url to list items from WETU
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
	 * The WETU API Key
	 */
	public $api_key = false;

	/**
	 * The post types this works with.
	 */
	public $post_types = array();

	/**
	 * The previously attached images
	 *
	 * @var      array()
	 */
	public $found_attachments = array();

	/**
	 * The gallery ids for the found attachements
	 *
	 * @var      array()
	 */
	public $gallery_meta = array();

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
	 * Holds a list of any current destinations.
	 *
	 * @var      array|false
	 */
	public $current_destinations = false;

	/**
	 * Holds a list of the destination and the image it needs to grab.
	 *
	 * @var      array|false
	 */
	public $destination_images = array();

	/**
	 * Per-request cache of current accommodation/destination lookups.
	 *
	 * @var array<string, array>
	 */
	protected $current_items_cache = array();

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

		add_action( 'init', array( $this, 'load_plugin_textdomain' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ), 11 );
		add_action( 'admin_menu', array( $this, 'register_importer_page' ), 200 );

		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-welcome.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-accommodation.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-destination.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-tours.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-wetu-sync-rules.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-settings.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-wetu-automation.php';
		require_once LSX_WETU_IMPORTER_PATH . 'classes/class-wetu-placeholder-titles.php';
		\lsx\wetu_importer\classes\WETU_Placeholder_Titles::register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once LSX_WETU_IMPORTER_PATH . 'classes/class-wetu-cli.php';
			\WP_CLI::add_command( 'wetu', '\lsx\wetu_importer\classes\WETU_CLI' );
		}

		if ( is_admin() ) {
			require_once LSX_WETU_IMPORTER_PATH . 'classes/class-wetu-sync-status.php';
			\lsx\wetu_importer\classes\WETU_Sync_Status::get_instance();
		}

		if ( isset( $this->options ) && isset( $this->options['enable_tour_ref_column'] ) && '' !== $this->options['enable_tour_ref_column'] ) {
			require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer-post-columns.php';
			$this->post_columns = LSX_WETU_Importer_Post_Columns::get_instance();
		}

		add_action( 'init', array( $this, 'load_class' ) );

		if ( 'default' !== $this->tab_slug ) {
			add_action( 'wp_ajax_lsx_tour_importer', array( $this, 'process_ajax_search' ) );
			add_action( 'wp_ajax_lsx_import_items', array( $this, 'process_ajax_import' ) );
		}
	}

	/**
	 * Return an instance of this class.
	 *
	 * @since 1.0.0
	 *
	 * @return    object \tsp_child\classes\WETU_Automation()    A single instance of this class.
	 */
	public static function get_instance() {
		// If the single instance hasn't been set, set it now.
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Load the plugin text domain for translation.
	 *
	 * @since 1.0.0
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain( 'lsx-wetu-importer' );
	}

	/**
	 * Sets the variables used throughout the plugin.
	 */
	public function set_variables() {
		$this->post_types = array( 'accommodation', 'destination', 'tour' );
		$options          = lsx_wetu_get_options();

		// Set the options.
		$this->options = $options;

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
		$message = esc_html__( 'Wetu Content Importer Plugin requires PHP 8.3 or higher.', 'lsx-wetu-importer' );
		printf( '<div class="%1$s"><p>%2$s</p></div>', esc_html( $class ), esc_html( $message ) );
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
		register_importer(
			'lsx-wetu-importer', // A unique slug for your importer.
			'Wetu Content Importer', // The name of the importer as it appears on the Tools -> Import page.
			'Import your tour itineraries from WETU and display them using the Tour Operator plugin.', // A brief description of the importer.
			array( $this, 'display_page' ) // The callback function that handles the importing process.
		);
	}

	/**
	 * Enqueue the JS needed to contact wetu and return your result.
	 */
	public function admin_scripts() {
		if ( is_admin() && isset( $_GET['import'] ) && $this->plugin_slug === $_GET['import'] ) {
			wp_enqueue_style( 'lsx-wetu-importer-style', LSX_WETU_IMPORTER_URL . 'assets/css/lsx-wetu-importer.css', array(), LSX_WETU_IMPORTER_VER );

			if ( isset( $_GET['tab'] ) ) {
				wp_enqueue_script( 'datatables', LSX_WETU_IMPORTER_URL . 'assets/js/datatables.js', array( 'jquery' ), LSX_WETU_IMPORTER_VER, true );
				wp_enqueue_script( 'lsx-wetu-importers-script', LSX_WETU_IMPORTER_URL . 'assets/js/lsx-wetu-importer.js', array( 'jquery', 'datatables' ), LSX_WETU_IMPORTER_VER, true );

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
				if ( 'tour' === $this->tab_slug ) {
					$this->wetu_status();
				}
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
				<input pattern=".{3,}" placeholder="<?php esc_attr_e( '3 characters minimum', 'lsx-wetu-importer' ); ?>" class="keyword" name="keyword" value=""> <input class="button button-primary submit" type="submit" value="<?php esc_html_e( 'Search', 'lsx-wetu-importer' ); ?>" />
			</div>

			<div class="advanced-search hidden" style="display:none;">
				<textarea rows="10" cols="40" name="bulk-keywords"></textarea>
				<input class="button button-primary submit" type="submit" value="<?php esc_attr_e( 'Search', 'lsx-wetu-importer' ); ?>" />
			</div>

			<div class="ajax-loader" style="display:none;width:100%;text-align:center;">
				<img style="width:64px;" src="<?php echo esc_url( LSX_WETU_IMPORTER_URL . 'assets/images/ajaxloader.gif' ); ?>" />
			</div>

			<div class="ajax-loader-small" style="display:none;width:100%;text-align:center;">
				<img style="width:32px;" src="<?php echo esc_url( LSX_WETU_IMPORTER_URL . 'assets/images/ajaxloader.gif' ); ?>" />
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
		echo wp_kses_post( '<li><a class="' . esc_attr( $this->itemd( $tab, 'default', 'current', false ) ) . '" href="' . esc_url( admin_url( 'admin.php?import=' . $this->plugin_slug ) ) . '">' . esc_html__( 'Home', 'lsx-wetu-importer' ) . '</a></li>' );

		foreach ( $post_types as $post_type => $label ) {
			echo wp_kses_post( ' | <li><a class="' . esc_attr( $this->itemd( $tab, $post_type, 'current', false ) ) . '" href="' . esc_url( admin_url( 'admin.php?import=' . $this->plugin_slug . '&tab=' . $post_type ) ) . '">' . $label . '</a></li>' );
		}

		echo wp_kses_post( ' | <li><a class="' . esc_attr( $this->itemd( $tab, 'settings', 'current', false ) ) . '" href="' . esc_url( admin_url( 'admin.php?import=' . $this->plugin_slug . '&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'lsx-wetu-importer' ) . '</a></li>' );
		echo wp_kses_post( '</ul> </div>' );
	}

	/**
	 * Wetu Status Bar.
	 */
	public function wetu_status() {
		$tours        = get_transient( 'lsx_ti_tours' );
		$refresh_args = array(
			'import'        => $this->plugin_slug,
			'tab'           => $this->tab_slug,
			'refresh_tours' => 'true',
		);
		$type         = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '';
		if ( '' !== $type ) {
			$refresh_args['type'] = $type;
		}
		if ( isset( $_GET['own'] ) ) {
			$refresh_args['own'] = sanitize_text_field( wp_unslash( $_GET['own'] ) );
		}
		$refresh_url = wp_nonce_url(
			add_query_arg( $refresh_args, admin_url( 'admin.php' ) ),
			'lsx_wetu_refresh_tours'
		);
		$refresh     = isset( $_GET['refresh_tours'], $_GET['_wpnonce'] )
			&& 'true' === sanitize_text_field( wp_unslash( $_GET['refresh_tours'] ) )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'lsx_wetu_refresh_tours' );
		$refresh_link = ' - <small><a href="' . esc_url( $refresh_url ) . '">' . esc_html__( 'Refresh', 'lsx-wetu-importer' ) . '</a></small>';

		echo '<div class="wetu-status tour-wetu-status"><h3>' . esc_html__( 'Wetu Status', 'lsx-wetu-importer' ) . ' - ';

		if ( empty( $tours ) || $refresh ) {
			$result = $this->update_options();
			if ( true === $result ) {
				echo '<span style="color:green;">' . esc_html__( 'Connected', 'lsx-wetu-importer' ) . '</span>' . $refresh_link;
			} else {
				echo '<span style="color:red;">' . esc_html( (string) $result ) . '</span>' . $refresh_link;
			}
		} else {
			echo '<span style="color:green;">' . esc_html__( 'Connected', 'lsx-wetu-importer' ) . '</span>' . $refresh_link;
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
						'post_type'   => 'team',
						'post_status' => 'publish',
						'nopagin'     => true,
						'fields'      => 'ids',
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
		if ( false !== $id ) {
			if ( empty( $this->found_attachments ) ) {
				$attachments_args = array(
					'post_parent'    => $id,
					'post_status'    => 'inherit',
					'post_type'      => 'attachment',
					'order'          => 'ASC',
					'nopagin'        => 'true',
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
	}

	// CUSTOM FIELD FUNCTIONS.

	/**
	 * Tour Operator's post connection meta keys, such as destination_to_tour.
	 *
	 * The legacy admin class only fills its list in wp-admin, so the list on
	 * the legacy class itself is read first. That way imports also work from
	 * WP-Cron, Action Scheduler and WP-CLI.
	 *
	 * @return string[]
	 */
	public function get_post_connections() {
		if ( ! function_exists( 'tour_operator' ) ) {
			return array();
		}

		$legacy = isset( tour_operator()->legacy ) ? tour_operator()->legacy : null;

		if ( isset( $legacy->connections ) && is_array( $legacy->connections ) ) {
			return $legacy->connections;
		}

		if ( isset( $legacy->admin->connections ) && is_array( $legacy->admin->connections ) ) {
			return $legacy->admin->connections;
		}

		return array();
	}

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
					if ( in_array( $meta_key, $this->get_post_connections(), true ) ) {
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

	public function save_merged_field( $value, $meta_key, $id , $prev ) {
		// $value is the post ID and $id is the new connection ID; the names are kept for compatibility.
		$post_id  = $value;
		$new_item = $id;

		if ( empty( $prev ) ) {
			update_post_meta( $post_id, $meta_key, array( $new_item ) );
			return;
		}

		$new = is_array( $prev ) ? $prev : array( $prev );
		$new[] = $new_item;
		$new   = array_values( array_unique( array_filter( $new ) ) );
		update_post_meta( $post_id, $meta_key, $new );
	}

	// TAXONOMY FUNCTIONS.

	/**
	 * Sets the terms of the current post
	 *
	 * @param boolean $id
	 * @param boolean $name
	 * @param boolean $taxonomy
	 * @param boolean $parent
	 * @return void
	 */
	public function set_term( $id = false, $name = false, $taxonomy = false, $parent = false ) {
		$term = term_exists( $name, $taxonomy );
		if ( ! $term ) {
			if ( false !== $parent ) {
				$parent = array(
					'parent' => $parent,
				);
			}
			$term = wp_insert_term( trim( $name ), $taxonomy, $parent );

			if ( is_wp_error( $term ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log term creation errors instead of echoing them into AJAX responses.
				error_log( '[lsx-wetu-importer] Could not create term: ' . $term->get_error_message() );
				return 0;
			}
		}

		wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );

		return intval( $term['term_id'] );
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
					$return .= '<li><input class="' . esc_attr( $taxonomy ) . '" ' . $this->checked( $selected, $term->term_id, false ) . ' type="checkbox" value="' . (int) $term->term_id . '" /> ' . esc_html( $term->name ) . '</li>';
				}
			} else {
				$return .= '<li><input type="checkbox" value="" /> ' . esc_html__( 'None', 'lsx-wetu-importer' ) . '</li>';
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
		$images = isset( $data[0]['content']['images'] ) && is_array( $data[0]['content']['images'] ) ? $data[0]['content']['images'] : array();
		if ( ! empty( $images ) ) {
			$this->featured_image = $this->attach_image(
				$images[0],
				$id,
				array(
					'width'    => '800',
					'height'   => '600',
					'cropping' => 'h',
				)
			);

			if ( ! empty( $this->featured_image ) && ! is_wp_error( $this->featured_image ) ) {
				delete_post_meta( $id, '_thumbnail_id' );
				add_post_meta( $id, '_thumbnail_id', $this->featured_image, true );
			}
		}
	}

	/**
	 * Sets a banner image
	 */
	public function set_banner_image( $data, $id, $content = array( 'none' ) ) {
		$images = isset( $data[0]['content']['images'] ) && is_array( $data[0]['content']['images'] ) ? $data[0]['content']['images'] : array();
		if ( ! empty( $images ) ) {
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
			} elseif ( isset( $images[1] ) ) {
				$temp_banner = $this->attach_image(
					$images[1],
					$id,
					array(
						'width'    => '1920',
						'height'   => '600',
						'cropping' => 'c',
					)
				);
			} else {
				$temp_banner = false;
			}

			if ( false !== $temp_banner && ! is_wp_error( $temp_banner ) ) {
				$this->banner_image = $temp_banner;

				delete_post_meta( $id, 'image_group' );

				$new_banner = array(
					'banner_image' => array(
						'cmb-field-0' => $this->banner_image,
					),
				);

				add_post_meta( $id, 'image_group', $new_banner, true );
			}
		}
	}

	/**
	 * Creates the main gallery data
	 */
	public function create_main_gallery( $data, $id ) {
		$images = isset( $data[0]['content']['images'] ) && is_array( $data[0]['content']['images'] ) ? $data[0]['content']['images'] : array();
		if ( ! empty( $images ) ) {
			$this->gallery_meta = array();
			$old_attachments     = array();
			if ( isset( $this->options['image_replacing'] ) && 'on' === $this->options['image_replacing'] ) {
				$current_gallery = get_post_meta( $id, 'gallery', true );

				if ( is_array( $current_gallery ) && ! empty( $current_gallery ) ) {
					foreach ( $current_gallery as $gallery_key => $gallery_value ) {
						$attachment_id = is_numeric( $gallery_key ) ? (int) $gallery_key : ( is_numeric( $gallery_value ) ? (int) $gallery_value : 0 );
						if ( $attachment_id > 0 ) {
							$old_attachments[ $attachment_id ] = $attachment_id;
						}
					}
				}
			}

			$counter = 0;

			foreach ( $images as $image_data ) {

				if ( ( 0 === $counter && false !== $this->featured_image ) || ( 1 === $counter && false !== $this->banner_image ) ) {
					$counter++;

					if ( false !== $this->image_limit && false !== $this->image_limit ) {
						$this->image_limit++;
					}

					continue;
				}

				if ( false !== $this->image_limit && $counter >= $this->image_limit ) {
					continue;
				}

				$attach_id  = $this->attach_image( $image_data, $id );
				$temp_image = wp_get_attachment_image_src( $attach_id, 'full' );
				if ( false !== $temp_image && is_array( $temp_image ) ) {
					$this->gallery_meta[ $attach_id ] = $temp_image[0];
				}
				
				$counter++;
			}

			if ( ! empty( $this->gallery_meta ) ) {
				delete_post_meta( $id, 'gallery' );
				add_post_meta( $id, 'gallery', $this->gallery_meta, true );

				foreach ( $old_attachments as $attachment_id ) {
					if ( isset( $this->gallery_meta[ $attachment_id ] ) ) {
						continue;
					}
					if ( 'attachment' === get_post_type( $attachment_id )
						&& (int) $id === (int) wp_get_post_parent_id( $attachment_id )
						&& '' !== (string) get_post_meta( $attachment_id, 'lsx_wetu_id', true )
						&& false === $this->is_image_being_used_excluding( $attachment_id, $id, 'gallery' ) ) {
						wp_delete_attachment( $attachment_id, true );
					}
				}
			}
		}
	}

	/**
	 * search_form
	 */
	public function get_scaling_url( $args = array() ) {
		$defaults = array(
			'width'    => '1024',
			'height'   => '768',
			// 'cropping' => 'w',
			'cropping' => 'h',
		);

		if ( false !== $this->options ) {
			if ( isset( $this->options['width'] ) && '' !== $this->options['width'] ) {
				$defaults['width'] = $this->options['width'];
			}

			if ( isset( $this->options['height'] ) && '' !== $this->options['height'] ) {
				$defaults['height'] = $this->options['height'];
			}

			if ( isset( $this->options['scaling'] ) && '' !== $this->options['scaling'] ) {
				$defaults['cropping'] = $this->options['scaling'];
			}
		}

		$args     = wp_parse_args( $args, $defaults );
		$cropping = $args['cropping'];
		$width    = $args['width'];
		$height   = $args['height'];

		return 'https://wetu.com/ImageHandler/' . $cropping . $width . 'x' . $height . '/';
	}

	public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
		if ( ! $url || ! $post_id ) {
			return false;
		}
		$att_id = false;

		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// Download file to temp location, returns full server path to temp file.

		// Initialise the filesystem.
		if ( ! WP_Filesystem() || ! is_object( $wp_filesystem ) ) {
			return false;
		}

		$image = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( ! is_wp_error( $image ) && ! empty( $image ) && isset( $image['response'] ) && isset( $image['response']['code'] ) && 200 === $image['response']['code'] ) {
			$tmp = $this->save_temp_image( $url, $image['body'] );
			if ( is_wp_error( $tmp ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log image download failures.
				error_log( '[lsx-wetu-importer] ' . $tmp->get_error_message() );
				return false;
			}

			$wp_filesystem->chmod( $tmp, FS_CHMOD_FILE );

			if ( 1 !== preg_match( '/[^\?]+\.(tif|TIFF|jpg|JPG|jpe|JPE|jpeg|JPEG|gif|GIF|png|PNG|pdf|PDF|bmp|BMP)/', $url, $matches ) ) {    // fix file filename for query strings
				wp_delete_file( $tmp );
				return false;
			}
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
				if ( ! $wp_filesystem->move( $tmp, $new ) ) {
					wp_delete_file( $tmp );
					return false;
				}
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
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log the discarded sideload error.
				error_log( '[lsx-wetu-importer] WETU image sideload failed: ' . $att_id->get_error_message() );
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
		if ( ! current_user_can( 'import' ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Audit denied import requests.
			error_log( sprintf( '[lsx-wetu-importer] Denied search AJAX request for user %d.', get_current_user_id() ) );
			wp_die( esc_html__( 'You are not allowed to search WETU content.', 'lsx-wetu-importer' ), 403 );
		}
		$this->current_importer->process_ajax_search();
		die();
	}

	/**
	 * Connect to wetu
	 */
	public function process_ajax_import() {
		if ( ! current_user_can( 'import' ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Audit denied import requests.
			error_log( sprintf( '[lsx-wetu-importer] Denied import AJAX request for user %d.', get_current_user_id() ) );
			wp_die( esc_html__( 'You are not allowed to import WETU content.', 'lsx-wetu-importer' ), 403 );
		}
		$this->current_importer->process_ajax_import();
		die();
	}

	/**
	 * Formats the row for the completed list.
	 */
	public function format_completed_row( $response ) {
		echo '<li class="post-' . esc_attr( (string) $response ) . '"><span class="dashicons dashicons-yes"></span> <a target="_blank" href="' . esc_url( (string) get_permalink( $response ) ) . '">' . esc_html( (string) get_the_title( $response ) ) . '</a></li>';
	}

	/**
	 * Formats the error.
	 */
	public function format_error( $response ) {
		echo '<li class="post-error"><span class="dashicons dashicons-no"></span>' . esc_html( (string) $response ) . '</li>';
	}

	/**
	 * Does a multine search
	 */
	public function multineedle_stripos( $haystack, $needles, $offset = 0 ) {
		$found        = array();
		$needle_count = count( $needles );

		foreach ( $needles as $needle ) {
			if ( false !== stripos( $haystack, $needle, $offset ) ) {
				$found[] = true;
			}
		}

		if ( $needle_count > 0 && count( $found ) === $needle_count ) {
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
				delete_post_meta( $id, 'videos' );
			}

			add_post_meta( $id, 'videos', $videos, true );
		}
	}

	/**
	 * Set the team memberon each item.
	 */
	public function set_team_member( $id, $team_members ) {
		delete_post_meta( $id, 'team_to_' . $this->tab_slug );

		foreach ( $team_members as $team ) {
			add_post_meta( $id, 'team_to_' . $this->tab_slug, $team );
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
	 *
	 * When several posts share a WETU ID, the published one is used, then the newest.
	 */
	public function find_current_accommodation( $post_type = 'accommodation', $refresh = false ) {
		global $wpdb;

		$post_type = in_array( $post_type, array( 'accommodation', 'destination' ), true ) ? $post_type : 'accommodation';

		if ( ! $refresh && isset( $this->current_items_cache[ $post_type ] ) ) {
			return $this->current_items_cache[ $post_type ];
		}

		$return = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Importer lookup, memoised per request.
		$current_accommodation = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT key1.post_id, key1.meta_value
				FROM {$wpdb->postmeta} key1
				INNER JOIN {$wpdb->posts} key2 ON key1.post_id = key2.ID
				WHERE key1.meta_key = 'lsx_wetu_id'
				AND key2.post_type = %s
				AND key2.post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' )
				ORDER BY ( key2.post_status = 'publish' ) DESC, key1.post_id DESC
				LIMIT 0, 5000",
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

		$this->current_items_cache[ $post_type ] = $return;
		return $return;
	}

	/**
	 * Adds a newly created item to the per-request lookup cache.
	 *
	 * @param string $post_type accommodation or destination.
	 * @param string $wetu_id   WETU ID.
	 * @param int    $post_id   WordPress post ID.
	 * @return void
	 */
	public function remember_current_item( $post_type, $wetu_id, $post_id ) {
		if ( ! isset( $this->current_items_cache[ $post_type ] ) || ! is_array( $this->current_items_cache[ $post_type ] ) ) {
			$this->current_items_cache[ $post_type ] = array();
		}
		$this->current_items_cache[ $post_type ][ $wetu_id ] = (int) $post_id;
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

		$this->current_destinations = $this->find_current_destinations();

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
				}
			} else {
				$destination_json = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( (string) $this->api_key ) . '/Get?ids=' . rawurlencode( (string) $day['destination_content_entity_id'] ), array( 'timeout' => 60 ) );

				if ( ! is_wp_error( $destination_json ) && ! empty( $destination_json ) && isset( $destination_json['response'] ) && isset( $destination_json['response']['code'] ) && 200 === $destination_json['response']['code'] ) {

					$destination_data = json_decode( $destination_json['body'], true );

					if ( ! empty( $destination_data ) && ! isset( $destination_data['error'] ) ) {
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
						$this->remember_current_item( 'destination', $day['destination_content_entity_id'], $dest_id );

						// If there are images attached then use the destination.
						if ( isset( $destination_data[0]['content']['images'] ) && ! empty( $destination_data[0]['content']['images'] ) ) {
							$this->destination_images[ $id ][] = array( $dest_id, $day['destination_content_entity_id'] );
						}

						$this->save_custom_field( $day['destination_content_entity_id'], 'lsx_wetu_id', $dest_id );

						if ( $destination_title === $day['destination_content_entity_id'] ) {
							\lsx\wetu_importer\classes\WETU_Placeholder_Titles::schedule( $dest_id );
						}
					}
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
		$this->current_destinations = $this->find_current_destinations();

		if ( false !== $this->current_destinations && ! empty( $this->current_destinations ) && array_key_exists( $country_wetu_id, $this->current_destinations ) ) {
			$country_id                        = $this->current_destinations[ $country_wetu_id ];
			$this->destination_images[ $id ][] = array( $country_id, $country_wetu_id );
		} else {
			$country_json = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( (string) $this->api_key ) . '/Get?ids=' . rawurlencode( (string) $country_wetu_id ), array( 'timeout' => 60 ) );

			if ( ! is_wp_error( $country_json ) && ! empty( $country_json ) && isset( $country_json['response'] ) && isset( $country_json['response']['code'] ) && 200 === $country_json['response']['code'] ) {
				$country_data = json_decode( $country_json['body'], true );

				// Format the title of the destination if its available,  otherwise default to the WETU ID.
				$country_title = $country_wetu_id;

				if ( isset( $country_data[0]['name'] ) ) {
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
				$this->remember_current_item( 'destination', $country_wetu_id, $country_id );

				// Check if there are images and save fore use later.
				if ( isset( $country_data[0]['content']['images'] ) && ! empty( $country_data[0]['content']['images'] ) ) {
					$this->destination_images[ $id ][] = array( $country_id, $country_wetu_id );
				}

				// Save the wetu field
				$this->save_custom_field( $country_wetu_id, 'lsx_wetu_id', $country_id );

				if ( \lsx\wetu_importer\classes\WETU_Placeholder_Titles::is_placeholder( $country_title, $country_wetu_id ) ) {
					\lsx\wetu_importer\classes\WETU_Placeholder_Titles::schedule( $country_id );
				}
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

		return $country_id;
	}

	/**
	 * Que an item to be saved.
	 *
	 * @param   $id     int
	 */
	public function queue_item( $id ) {
		if ( ! in_array( $id, $this->import_queue, true ) ) {
			$this->import_queue[] = $id;
		}
	}

	/**
	 * Takes a short option-based lock.
	 *
	 * @param string $name    Option name.
	 * @param int    $timeout Seconds after which a lock is treated as abandoned.
	 * @return string|false The lock token when the lock was taken, or false.
	 */
	protected function acquire_import_lock( $name, $timeout = 30 ) {
		$token = $this->create_import_lock_token();

		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && isset( $wpdb->options ) ) {
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
					$name,
					$token,
					'off'
				)
			);
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
			}
			if ( false !== $inserted && 0 < (int) $inserted ) {
				return $token;
			}
		} elseif ( add_option( $name, $token, '', false ) ) {
			return $token;
		}

		$current   = (string) get_option( $name, '' );
		$locked_at = (int) $current;
		if ( 0 < $locked_at && ( time() - $locked_at ) < $timeout ) {
			return false;
		}

		if ( $this->replace_import_lock_value( $name, $current, $token ) ) {
			return $token;
		}

		return false;
	}

	/**
	 * Atomically replaces an expired lock value.
	 *
	 * @param string $name Option name.
	 * @param string $old  Expected current value.
	 * @param string $new  New lock value.
	 * @return bool Whether the value was replaced.
	 */
	protected function replace_import_lock_value( $name, $old, $new ) {
		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && isset( $wpdb->options ) ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
					$new,
					$name,
					$old
				)
			);
			// The row changed behind the options API, so drop its cached value.
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
			}
			return false !== $updated && 0 < (int) $updated;
		}

		$current = (string) get_option( $name, '' );
		if ( $current !== $old ) {
			return false;
		}
		update_option( $name, $new, false );
		return (string) get_option( $name, '' ) === $new;
	}

	/**
	 * Creates a lock token that embeds the acquisition time.
	 *
	 * @return string
	 */
	protected function create_import_lock_token() {
		return time() . '|' . uniqid( 'lsx_wetu_lock_', true );
	}

	/**
	 * Releases an option-based lock.
	 *
	 * @param string      $name  Option name.
	 * @param string|false $token Lock token returned by acquire_import_lock().
	 * @return void
	 */
	protected function release_import_lock( $name, $token = false ) {
		if ( false === $token || '' === (string) $token ) {
			return;
		}

		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && isset( $wpdb->options ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
					$name,
					(string) $token
				)
			);
			// The row changed behind the options API, so drop its cached value.
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
			}
			return;
		}

		if ( (string) get_option( $name, '' ) === (string) $token ) {
			delete_option( $name );
		}
	}

	/**
	 * Saves the queue to the option.
	 *
	 * @return bool Whether the queue was saved or there was nothing to save.
	 */
	public function save_queue() {
		if ( empty( $this->import_queue ) ) {
			return true;
		}

		$acquired = $this->acquire_import_lock( 'lsx_wetu_import_queue_lock' );
		$attempts = 0;
		while ( false === $acquired && $attempts < 2 ) {
			usleep( 200000 );
			$acquired = $this->acquire_import_lock( 'lsx_wetu_import_queue_lock' );
			$attempts++;
		}

		if ( false === $acquired ) {
			return false;
		}

		try {
			$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
			$queued_imports = is_array( $queued_imports ) ? $queued_imports : array();
			$saved_imports  = array_unique( array_merge( $queued_imports, $this->import_queue ) );

			delete_option( 'lsx_wetu_importer_que' );
			if ( ! empty( $saved_imports ) ) {
				update_option( 'lsx_wetu_importer_que', array_values( $saved_imports ) );
			}
			$this->queued_imports = array_values( $saved_imports );
		} finally {
			$this->release_import_lock( 'lsx_wetu_import_queue_lock', $acquired );
		}

		return true;
	}

	/**
	 * SAVE OPTIONS
	 */

	/**
	 * Save the list of Tours into an option
	 */
	public function update_options() {
		$options = array();
		delete_option( 'lsx_ti_tours_api_options' );

		if ( isset( $_GET['own'] ) ) {
			$this->current_importer->url_qs .= '&own=true';
			$options[]                       = 'own';
		}

		$type = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : '';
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
		$data = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $data ) ) {
			return sprintf(
				/* translators: %s: the error. */
				__( 'Could not contact WETU: %s', 'lsx-wetu-importer' ),
				$data->get_error_message()
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $data );
		if ( 200 !== $code ) {
			/* translators: %d: the HTTP status code. */
			return sprintf( __( 'WETU returned HTTP %d.', 'lsx-wetu-importer' ), $code );
		}
		$tours = json_decode( wp_remote_retrieve_body( $data ), true );
		if ( ! is_array( $tours ) ) {
			return __( 'WETU returned an invalid response.', 'lsx-wetu-importer' );
		}

		if ( isset( $tours['error'] ) ) {
			return is_scalar( $tours['error'] ) ? (string) $tours['error'] : wp_json_encode( $tours['error'] );
		} elseif ( isset( $tours['itineraries'] ) && ! empty( $tours['itineraries'] ) ) {
			$keep = array( 'identifier', 'name', 'reference_number', 'identifier_key', 'last_modified' );
			$minimal = array();
			foreach ( $tours['itineraries'] as $tour ) {
				if ( is_array( $tour ) ) {
					$minimal[] = array_intersect_key( $tour, array_flip( $keep ) );
				}
			}
			set_transient( 'lsx_ti_tours', $minimal, 60 * 60 * 4 );
			return true;
		}

		return __( 'WETU returned no itineraries.', 'lsx-wetu-importer' );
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
