<?php
/**
 * The layout of the import screens, shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the search results, the content options, the list to import and the completed list.
 *
 * Expects the using class to provide $tab_slug and $options, and the list table.
 */
trait LSX_WETU_Importer_Screen {

	/**
	 * Prints an import screen.
	 *
	 * @param callable[] $columns        Each prints a column of options.
	 * @param callable   $completed_note Prints what to do next, beside the "Completed" heading.
	 * @return void
	 */
	protected function render_import_screen( array $columns, callable $completed_note ) {
		?>
		<div class="wrap to-wrapper">
			<?php \lsx\wetu_importer\classes\WPML_Compat::render_notice(); ?>
			<div class="tablenav top">
				<?php $this->render_toolbar(); ?>
			</div>

			<form method="get" action="" id="posts-filter">
				<input type="hidden" name="post_type" class="post_type" value="<?php echo esc_attr( $this->tab_slug ); ?>" />

				<table class="wp-list-table widefat fixed posts">
					<?php $this->table_header(); ?>
					<tbody id="the-list">
						<tr class="post-0 type-tour status-none" id="post-0">
							<?php $this->render_empty_row(); ?>
						</tr>
					</tbody>
					<?php $this->table_footer(); ?>
				</table>

				<p><input class="button button-primary add" type="button" value="<?php esc_attr_e( 'Add to List', 'lsx-wetu-importer' ); ?>" />
					<input class="button button-primary clear" type="button" value="<?php esc_attr_e( 'Clear', 'lsx-wetu-importer' ); ?>" />
				</p>
			</form>

			<div style="display:none;" class="import-list-wrapper">
				<br />
				<form method="get" action="" id="import-list">
					<div class="row">
						<?php array_map( 'call_user_func', $columns ); ?>
						<br clear="both" />
					</div>

					<h3><?php esc_html_e( 'Your List', 'lsx-wetu-importer' ); ?></h3>
					<p><input class="button button-primary" type="submit" value="<?php esc_attr_e( 'Sync', 'lsx-wetu-importer' ); ?>" /></p>
					<table class="wp-list-table widefat fixed posts">
						<?php $this->table_header(); ?>
						<tbody>
						</tbody>
						<?php $this->table_footer(); ?>
					</table>

					<p><input class="button button-primary" type="submit" value="<?php esc_attr_e( 'Sync', 'lsx-wetu-importer' ); ?>" /></p>
				</form>
			</div>

			<div style="display:none;" class="completed-list-wrapper">
				<h3><?php esc_html_e( 'Completed', 'lsx-wetu-importer' ); ?> - <small><?php $completed_note(); ?></small></h3>
				<ul>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the forms above the search results.
	 *
	 * @return void
	 */
	protected function render_toolbar() {
		?>
		<div class="actions">
			<?php $this->search_form(); ?>
		</div>
		<?php
	}

	/**
	 * Prints the cells shown before the first search.
	 *
	 * @return void
	 */
	protected function render_empty_row() {
		?>
		<th class="check-column" scope="row">
			<label for="cb-select-0" class="screen-reader-text"><?php esc_html_e( 'Enter a title to search for and press enter', 'lsx-wetu-importer' ); ?></label>
		</th>
		<td class="post-title page-title column-title">
			<strong>
				<?php esc_html_e( 'Enter a title to search for', 'lsx-wetu-importer' ); ?>
			</strong>
		</td>
		<td class="date column-date">
		</td>
		<td class="ssid column-ssid">
		</td>
		<?php
	}

	/**
	 * Prints a column of content options.
	 *
	 * @param array<string, string[]> $lists    The label of each content option, by option name, under the heading of its list.
	 * @param string[]                $unticked The options that start unticked.
	 * @return void
	 */
	protected function render_content_column( array $lists, array $unticked = array() ) {
		$heading_tag = 'h3';

		echo '<div class="settings-all" style="width:30%;display:block;float:left;">';
		foreach ( $lists as $heading => $options ) {
			printf( '<%1$s>%2$s</%1$s><ul>', tag_escape( $heading_tag ), esc_html( $heading ) );
			foreach ( $options as $option => $label ) {
				printf(
					'<li><input class="content"%1$s type="checkbox" name="content[]" value="%2$s" /> %3$s</li>',
					in_array( $option, $unticked, true ) ? '' : ' checked="checked"',
					esc_attr( $option ),
					esc_html( $label )
				);
			}
			echo '</ul>';
			$heading_tag = 'h4';
		}
		echo '</div>';
	}

	/**
	 * Prints the column of team members.
	 *
	 * @param array|false $selected What was ticked last time.
	 * @return void
	 */
	protected function render_team_column( $selected ) {
		?>
		<div style="width:30%;display:block;float:left;">
			<h3><?php esc_html_e( 'Assign a Team Member', 'lsx-wetu-importer' ); ?></h3>
			<?php $this->team_member_checkboxes( $selected ); ?>
		</div>
		<?php
	}

	/**
	 * Prints a link to the next import screen to use.
	 *
	 * @param string $tab   The screen's tab.
	 * @param string $label The link text.
	 * @return void
	 */
	protected function render_next_import_link( $tab, $label ) {
		printf(
			'%1$s <a href="%2$s">%3$s</a> %4$s',
			esc_html__( 'Import your', 'lsx-wetu-importer' ),
			esc_url( admin_url( 'admin.php' ) . '?import=' . $this->plugin_slug . '&tab=' . $tab ),
			esc_html( $label ),
			esc_html__( 'next', 'lsx-wetu-importer' )
		);
	}

	/**
	 * Leaves out the content options that the plugin's settings turn off.
	 *
	 * @param string[] $options  Content options.
	 * @param string[] $settings The setting of each content option that has one, by option name.
	 * @return string[]
	 */
	protected function filter_content_options( array $options, array $settings ) {
		foreach ( $settings as $option => $setting ) {
			$value = isset( $this->options[ $setting ] ) ? $this->options[ $setting ] : null;
			if ( null === $value || 'on' === $value ) {
				unset( $options[ $option ] );
			}
		}
		return $options;
	}

	/**
	 * The title, as an option that starts unticked unless custom titles are on.
	 *
	 * @param string $setting The setting that turns on custom titles.
	 * @return string[]
	 */
	protected function get_unticked_title( $setting ) {
		return isset( $this->options[ $setting ] ) && 'on' === $this->options[ $setting ] ? array() : array( 'title' );
	}
}
