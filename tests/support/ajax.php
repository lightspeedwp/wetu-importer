<?php
/**
 * Sends the importer screen's search and import requests to the real importers,
 * and describes what they printed and saved.
 *
 * @package LSX_WETU_Importer
 */

/**
 * Attaches images without downloading them.
 */
trait WETU_Test_Fake_Downloads {

	public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
		return wp_insert_post(
			array(
				'post_type'   => 'attachment',
				'post_parent' => $post_id,
				'post_title'  => pathinfo( $url, PATHINFO_FILENAME ),
				'guid'        => $url,
			) + $post_data
		);
	}
}

class WETU_Test_Tours extends LSX_WETU_Importer_Tours {
	use WETU_Test_Fake_Downloads;
}
class WETU_Test_Accommodation extends LSX_WETU_Importer_Accommodation {
	use WETU_Test_Fake_Downloads;
}
class WETU_Test_Destination extends LSX_WETU_Importer_Destination {
	use WETU_Test_Fake_Downloads;
}

/**
 * Sends a request as the importer screen does.
 *
 * @param string $type    Post type.
 * @param string $handler process_ajax_search or process_ajax_import.
 * @param array  $request What the screen sends, apart from the type and nonce.
 * @return string[] The elements it printed.
 */
function wetu_test_send( $type, $handler, array $request ) {
	$classes  = array(
		'tour'          => WETU_Test_Tours::class,
		'accommodation' => WETU_Test_Accommodation::class,
		'destination'   => WETU_Test_Destination::class,
	);
	$request += array(
		'action'   => 'process_ajax_search' === $handler ? 'lsx_tour_importer' : 'lsx_import_items',
		'type'     => $type,
		'security' => 'nonce-lsx_wetu_ajax_action',
	);

	$_POST    = $request;
	$_REQUEST = $request;
	mt_srand( 1 ); // Tours pick a destination image at random.
	ob_start();
	try {
		( new $classes[ $type ]() )->$handler();
		$html = ob_get_contents();
	} finally {
		ob_end_clean();
		$_POST    = array();
		$_REQUEST = array();
	}

	if ( false !== strpos( $html, '<tr' ) ) {
		$html = '<table>' . $html . '</table>';
	}
	return str_replace( gmdate( 'Y/m/d' ), 'TODAY', false === strpos( $html, '<' ) ? array( $html ) : wetu_test_list_elements( $html ) );
}

/**
 * Lists everything in the fake tables, with the requests sent and the jobs scheduled.
 *
 * @return array
 */
function wetu_test_describe_store() {
	$store = $GLOBALS['wetu_test_store'];
	$posts = array();
	foreach ( $store['posts'] as $id => $post ) {
		unset( $post['ID'] );
		ksort( $post );
		foreach ( $store['postmeta'] as $row ) {
			if ( $id === $row['post_id'] ) {
				$post['meta'][ $row['meta_key'] ] = get_post_meta( $id, $row['meta_key'] );
			}
		}
		foreach ( $store['object_terms'][ $id ] ?? array() as $taxonomy => $terms ) {
			foreach ( $terms as $term_id ) {
				$parent                         = $store['terms'][ $term_id ]['parent'];
				$post['terms'][ $taxonomy ][] = ( $parent ? $store['terms'][ $parent ]['name'] . ' > ' : '' ) . $store['terms'][ $term_id ]['name'];
			}
		}
		$posts[ "post $id" ] = $post;
	}

	// When the next placeholder title job may run. Like the jobs' own times, it depends on the clock.
	unset( $store['options']['lsx_wetu_title_next_slot'] );

	return array(
		'posts'    => $posts,
		'options'  => $store['options'],
		'requests' => $GLOBALS['wetu_test_http_urls'],
		'jobs'     => array_map( fn( $job ) => array( $job['hook'], $job['args'] ), $GLOBALS['wetu_test_actions'] ),
	);
}
