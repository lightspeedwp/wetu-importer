<?php
/**
 * Recorded baselines: the importer's behaviour before a refactor, saved as JSON
 * in tests/fixtures, so the same behaviour can be checked afterwards.
 *
 * To record them again after an intended change:
 *
 *     WETU_UPDATE_BASELINES=1 vendor/bin/phpunit
 *
 * @package LSX_WETU_Importer
 */

/**
 * Checks a value against its recorded baseline, or records it.
 *
 * @param string $name   Fixture file name, without .json.
 * @param array  $actual Today's behaviour.
 */
function wetu_test_assert_baseline( $name, array $actual ) {
	$file = dirname( __DIR__ ) . '/fixtures/' . $name . '.json';
	$json = json_encode( $actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) . "\n";

	if ( getenv( 'WETU_UPDATE_BASELINES' ) ) {
		file_put_contents( $file, $json );
	}

	PHPUnit\Framework\Assert::assertFileExists( $file );
	PHPUnit\Framework\Assert::assertSame( json_decode( file_get_contents( $file ), true ), json_decode( $json, true ) );
}

/**
 * Lists the elements of some HTML in order, with their attributes and own text.
 *
 * Differences a browser ignores are left out: spacing, attribute order, empty
 * style attributes, repeated attributes, and how a ticked box is written.
 *
 * @param string $html HTML.
 * @return string[] One line per element.
 */
function wetu_test_list_elements( $html ) {
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	$lines = array();
	$xpath = new DOMXPath( $document );
	foreach ( $xpath->query( '//body//*' ) as $element ) {
		$attributes = array();
		foreach ( $element->attributes as $attribute ) {
			$value = trim( preg_replace( '/\s+/', ' ', $attribute->value ) );
			if ( in_array( $attribute->name, array( 'checked', 'selected' ), true ) ) {
				$attributes[] = $attribute->name;
			} elseif ( 'style' !== $attribute->name || '' !== $value ) {
				$attributes[] = $attribute->name . '="' . $value . '"';
			}
		}
		sort( $attributes );

		$text = '';
		foreach ( $element->childNodes as $child ) {
			$text .= XML_TEXT_NODE === $child->nodeType ? $child->nodeValue : ' ';
		}
		$text    = trim( preg_replace( '/\s+/', ' ', $text ) );
		$lines[] = '<' . implode( ' ', array_merge( array( $element->nodeName ), $attributes ) ) . '>' . ( '' !== $text ? ' ' . $text : '' );
	}
	return $lines;
}

/**
 * Runs something that prints, and lists the elements it printed.
 *
 * @param callable $callback Prints HTML.
 * @return string[]
 */
function wetu_test_list_printed_elements( callable $callback ) {
	ob_start();
	try {
		$callback();
	} finally {
		$html = ob_get_clean();
	}
	return wetu_test_list_elements( $html );
}

/**
 * An importer without its constructor, which needs a full WordPress.
 *
 * @param string $class_name Importer class.
 * @return LSX_WETU_Importer
 */
function wetu_test_importer( $class_name ) {
	$importer          = ( new ReflectionClass( $class_name ) )->newInstanceWithoutConstructor();
	$importer->options = array();
	return $importer;
}
