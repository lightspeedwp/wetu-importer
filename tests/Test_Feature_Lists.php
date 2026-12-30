<?php
/**
 * Records what the accommodation importer saves for spoken languages, suggested
 * visitor types and special interests.
 *
 * @package LSX_WETU_Importer
 */

class Test_Feature_Lists_Importer extends LSX_WETU_Importer_Accommodation {

	/** @var array[] */
	public $saved = array();

	public function save_custom_field( ...$args ) {
		$this->saved[] = $args;
	}
}

class Test_Feature_Lists extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	public function test_feature_lists_save_the_recorded_fields() {
		$cases = array(
			'full'        => array(
				array(
					'features' => array(
						'spoken_languages'        => array( 'English', 'isiZulu' ),
						'suggested_visitor_types' => array( 'Families with Children', 'Couples' ),
						'special_interests'       => array( 'Bird Watching', 'Hiking' ),
					),
				),
			),
			'empty lists' => array(
				array(
					'features' => array(
						'spoken_languages'        => array(),
						'suggested_visitor_types' => array(),
						'special_interests'       => array(),
					),
				),
			),
			'other data'  => array( array( 'features' => array( 'stars' => 5 ) ) ),
			'no features' => array( array( 'name' => 'Lodge' ) ),
		);

		$actual = array();
		foreach ( $cases as $case => $data ) {
			foreach ( array( 'set_spoken_languages', 'set_friendly', 'set_special_interests' ) as $method ) {
				$importer = wetu_test_importer( Test_Feature_Lists_Importer::class );
				$importer->$method( $data, 42 );
				$actual[ $case ][ $method ] = $importer->saved;
			}
		}

		wetu_test_assert_baseline( 'feature-lists', $actual );
	}
}
