<?php
/**
 * Records which import steps each content option runs, in what order and with
 * which arguments. These run the real import_row() of each importer. The steps
 * themselves are replaced, so what a step saves is not checked here.
 *
 * @package LSX_WETU_Importer
 */

if ( ! class_exists( 'LSX_WETU_Importer_Tours' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
}
if ( ! class_exists( 'LSX_WETU_Importer_Accommodation' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-accommodation.php';
}
if ( ! class_exists( 'LSX_WETU_Importer_Destination' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-destination.php';
}

/**
 * Replaces every import step with one that only records its call.
 */
trait Test_Records_Import_Steps {

	/** @var array[] Step name and arguments, in the order called. */
	public $steps = array();

	// phpcs:disable Generic.Formatting.DisallowMultipleStatements, Squiz.Commenting.FunctionComment.Missing
	public function find_attachments( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_team_member( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_safari_brands( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_map_data( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_reference_number( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_price( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_duration( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_group_size( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_travel_styles( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_start_end_point( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function process_itineraries( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function connect_destinations( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_taxonomy_style( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_room_data( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_rating( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_checkin_checkout( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_spoken_languages( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_friendly( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_special_interests( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_video_data( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_facilities( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_travel_info( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_continent( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function check_for_parent( $data = array(), $id = 0 ) { $this->steps[] = array( __FUNCTION__, array( $data, $id ) ); return 55; }
	public function set_featured_image( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function set_banner_image( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	public function create_main_gallery( ...$args ) { $this->steps[] = array( __FUNCTION__, $args ); }
	// phpcs:enable
}

class Test_Steps_Tours extends LSX_WETU_Importer_Tours {
	use Test_Records_Import_Steps;
}

class Test_Steps_Accommodation extends LSX_WETU_Importer_Accommodation {
	use Test_Records_Import_Steps;
}

class Test_Steps_Destination extends LSX_WETU_Importer_Destination {
	use Test_Records_Import_Steps;
}

class Test_Import_Steps extends PHPUnit\Framework\TestCase {

	/** Every content option each importer handles in import_row(). */
	const OPTIONS = array(
		'tour'          => array( 'title', 'description', 'price', 'duration', 'group_size', 'category', 'start_end_point', 'itineraries', 'map' ),
		'accommodation' => array( 'title', 'description', 'excerpt', 'destination', 'category', 'rooms', 'rating', 'checkin', 'spoken_languages', 'friendly', 'special_interests', 'videos', 'facilities', 'featured_image', 'banner_image', 'gallery' ),
		'destination'   => array( 'title', 'description', 'strip_tags', 'videos', 'electricity', 'cuisine', 'banking', 'transport', 'dress', 'climate', 'health', 'safety', 'visa', 'additional_info', 'featured_image', 'banner_image', 'gallery', 'continent', 'country' ),
	);

	protected function setUp(): void {
		wetu_test_reset_store();
		$GLOBALS['wetu_test_post_types'] = array( 'team', 'destination' );
	}

	/**
	 * What WETU sends for each type, with enough data to reach every step.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	private function wetu_data( $type ) {
		if ( 'tour' === $type ) {
			return array(
				'name'          => 'Test tour',
				'last_modified' => '2026-01-01',
				'legs'          => array( array( 'days' => array() ) ),
				'routes'        => array( array( 'points' => 'x' ) ),
			);
		}
		return array(
			array(
				'name'          => 'Test pin',
				'type'          => 'destination' === $type ? 'Destination' : 'Accommodation',
				'last_modified' => '2026-01-01',
				'content'       => array( 'general_description' => 'Text' ),
			),
		);
	}

	/**
	 * Runs import_row() and lists the steps it called, such as "set_price( data, id )".
	 *
	 * @param string      $type      Post type.
	 * @param array|false $selection Ticked content options.
	 * @param array       $changes   Overrides: data, team, brands, new.
	 * @return string[]
	 */
	private function steps( $type, $selection, $changes = array() ) {
		$classes  = array(
			'tour'          => Test_Steps_Tours::class,
			'accommodation' => Test_Steps_Accommodation::class,
			'destination'   => Test_Steps_Destination::class,
		);
		$importer = wetu_test_importer( $classes[ $type ] );
		$data     = $changes['data'] ?? $this->wetu_data( $type );
		$post_id  = empty( $changes['new'] ) ? wetu_test_insert_post( $type ) : '0';

		$id = $importer->import_row( $data, 'wetu-1', $post_id, $changes['team'] ?? false, $selection, $changes['brands'] ?? false );

		$lines = array();
		foreach ( $importer->steps as list( $step, $args ) ) {
			$shown = array();
			foreach ( $args as $arg ) {
				if ( $arg === $data ) {
					$shown[] = 'data';
				} elseif ( $arg === $id ) {
					$shown[] = 'id';
				} elseif ( $arg === $selection && ! empty( $selection ) ) {
					$shown[] = 'selection';
				} else {
					$shown[] = json_encode( $arg );
				}
			}
			$lines[] = $step . '( ' . implode( ', ', $shown ) . ' )';
		}
		return $lines;
	}

	public function test_each_option_runs_the_recorded_steps() {
		$actual = array();
		foreach ( self::OPTIONS as $type => $options ) {
			$actual[ $type ]['none'] = $this->steps( $type, array() );
			foreach ( $options as $option ) {
				$actual[ $type ][ 'only ' . $option ] = $this->steps( $type, array( $option ) );
			}
			$actual[ $type ]['all']                 = $this->steps( $type, $options );
			$actual[ $type ]['all, team and brand'] = $this->steps( $type, $options, array( 'team' => array( '7' ), 'brands' => array( '8' ) ) );
			$actual[ $type ]['all, new post']       = $this->steps( $type, $options, array( 'new' => true ) );
			$actual[ $type ]['false']               = $this->steps( $type, false );
		}

		$no_routes = $this->wetu_data( 'tour' );
		unset( $no_routes['legs'], $no_routes['routes'] );
		$actual['tour']['all, no legs or routes'] = $this->steps( 'tour', self::OPTIONS['tour'], array( 'data' => $no_routes ) );

		$GLOBALS['wetu_test_post_types']                    = array();
		$actual['accommodation']['all, no optional types'] = $this->steps( 'accommodation', self::OPTIONS['accommodation'], array( 'team' => array( '7' ) ) );

		wetu_test_assert_baseline( 'import-steps', $actual );
	}

	public function test_a_tour_with_no_boxes_ticked_runs_only_the_steps_without_an_option() {
		$this->assertSame(
			array( 'set_reference_number( data, id )', 'set_team_member( id, ["7"] )' ),
			$this->steps( 'tour', false, array( 'team' => array( '7' ) ) )
		);
	}

	public function test_a_destination_gets_its_parent_only_when_country_is_ticked() {
		foreach ( array( false, true ) as $new ) {
			$this->steps( 'destination', array( 'country' ), array( 'new' => $new ) );
			$this->assertSame( 55, end( $GLOBALS['wetu_test_store']['posts'] )['post_parent'] );

			$this->steps( 'destination', array( 'title' ), array( 'new' => $new ) );
			$this->assertSame( 0, end( $GLOBALS['wetu_test_store']['posts'] )['post_parent'] );
		}
	}

	public function test_the_order_of_the_selection_does_not_change_the_order_of_the_steps() {
		foreach ( self::OPTIONS as $type => $options ) {
			$this->assertSame( $this->steps( $type, $options ), $this->steps( $type, array_reverse( $options ) ), $type );
		}
	}
}
