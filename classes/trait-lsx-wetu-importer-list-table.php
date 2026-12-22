<?php
/**
 * The results list on the import screens, shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the results list. Tours has its own rows, because they show a reference.
 *
 * Expects the using class to provide $tab_slug.
 */
trait LSX_WETU_Importer_List_Table {

	/**
	 * Describes an imported post in the way format_row() expects.
	 *
	 * @param string $cs_key The WETU ID.
	 * @param int    $ccs_id The post ID.
	 * @return array
	 */
	public function prepare_row_attributes( $cs_key, $ccs_id ) {
		return array(
			'id'            => $cs_key,
			'type'          => ucfirst( $this->tab_slug ),
			'name'          => get_the_title( $ccs_id ),
			'last_modified' => gmdate( 'Y-m-d', strtotime( 'now' ) ),
			'post_id'       => $ccs_id,
		);
	}

	/**
	 * Formats the row for output on the screen.
	 *
	 * @param array|false $row     The item to show.
	 * @param int|string  $row_key The item's position in the results, from 0.
	 * @return string|null The row's HTML, or null without an item.
	 */
	public function format_row( $row = false, $row_key = 0 ) {
		if ( false !== $row ) {

			$row_key = (int) $row_key;

			$status = 'import';
			if ( 0 !== $row['post_id'] ) {
				$status = '<a href="' . admin_url( '/post.php?post=' . $row['post_id'] . '&action=edit' ) . '" target="_blank">' . get_post_status( $row['post_id'] ) . '</a>';
			}

			$row_html = '
			<tr class="post-' . $row['post_id'] . ' type-tour" id="post-' . $row['post_id'] . '">
				<th class="check-column" scope="row">
					<label for="cb-select-' . $row['id'] . '" class="screen-reader-text">' . $row['name'] . '</label>
					<input type="checkbox" data-identifier="' . $row['id'] . '" value="' . $row['post_id'] . '" name="post[]" id="cb-select-' . $row['id'] . '">
				</th>
				<td class="column-order">
					' . ( $row_key + 1 ) . '
				</td>
				<td class="post-title page-title column-title">
					<strong>' . $row['post_title'] . '</strong> - ' . $status . '
				</td>
				<td class="date column-date">
					<abbr title="' . gmdate( 'Y/m/d', strtotime( $row['last_modified'] ) ) . '">' . gmdate( 'Y/m/d', strtotime( $row['last_modified'] ) ) . '</abbr><br>Last Modified
				</td>
				<td class="ssid column-ssid">
					' . $row['id'] . '
				</td>
			</tr>';
			return $row_html;
		}
	}

	/**
	 * The header of the item list
	 */
	public function table_header() {
		echo '<thead>';
		$this->render_table_row(
			array(
				array( 'column-order', 'order', __( 'Order', 'lsx-wetu-importer' ), '' ),
				array( 'column-title', 'title', __( 'Title', 'lsx-wetu-importer' ) ),
				array( 'column-date', 'date', __( 'Date', 'lsx-wetu-importer' ) ),
				array( 'column-ssid', 'ssid', __( 'WETU ID', 'lsx-wetu-importer' ) ),
			),
			'no-sort'
		);
		echo '</thead>';
	}

	/**
	 * The footer of the item list
	 */
	public function table_footer() {
		echo '<tfoot>';
		$this->render_table_row(
			array(
				array( 'column-order', '', __( 'Order', 'lsx-wetu-importer' ), '' ),
				array( 'column-title', '', __( 'Title', 'lsx-wetu-importer' ) ),
				array( 'column-date', '', __( 'Date', 'lsx-wetu-importer' ) ),
				array( 'column-ssid', '', __( 'WETU ID', 'lsx-wetu-importer' ) ),
			)
		);
		echo '</tfoot>';
	}

	/**
	 * Prints a header or footer row, starting with the "Select All" box.
	 *
	 * @param array[] $columns        Class, ID, label and scope of each column. The ID can be empty. The scope is "col" when left out.
	 * @param string  $checkbox_class An extra class for the "Select All" column.
	 * @return void
	 */
	protected function render_table_row( array $columns, $checkbox_class = '' ) {
		?>
		<tr>
			<th class="manage-column column-cb check-column <?php echo esc_attr( $checkbox_class ); ?>" id="cb" scope="col">
				<label for="cb-select-all-1" class="screen-reader-text"><?php esc_html_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
				<input type="checkbox" id="cb-select-all-1">
			</th>
			<?php
			foreach ( $columns as $column ) {
				list( $class, $id, $label, $scope ) = array_pad( $column, 4, 'col' );
				printf(
					'<th class="manage-column %1$s"%2$s%3$s>%4$s</th>',
					esc_attr( $class ),
					'' === $id ? '' : ' id="' . esc_attr( $id ) . '"',
					'' === $scope ? '' : ' scope="' . esc_attr( $scope ) . '"',
					esc_html( $label )
				);
			}
			?>
		</tr>
		<?php
	}
}
