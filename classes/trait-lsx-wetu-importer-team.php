<?php
/**
 * Team member import helpers.
 *
 * @package LSX_WETU_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait LSX_WETU_Importer_Team
 */
trait LSX_WETU_Importer_Team {

	/**
	 * Set the team member on each item.
	 */
	public function set_team_member( $id, $team_members ) {
		if ( empty( $team_members ) ) {
			return;
		}
		delete_post_meta( $id, 'team_to_' . $this->tab_slug );

		foreach ( $team_members as $team ) {
			add_post_meta( $id, 'team_to_' . $this->tab_slug, \lsx\wetu_importer\classes\WPML_Compat::translate_id( $team, 'team' ) );
		}
	}
}
