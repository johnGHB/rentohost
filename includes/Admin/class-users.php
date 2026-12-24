<?php
/**
 * WordPress Users screen role editing.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Users
 */
class Users {

	/**
	 * Register user-role hooks.
	 */
	public static function register(): void {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_role_caps' ), 10, 4 );
		add_action( 'show_user_profile', array( __CLASS__, 'render_role_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_role_field' ) );
		add_action( 'admin_footer-profile.php', array( __CLASS__, 'enable_role_field' ) );
		add_action( 'admin_footer-user-edit.php', array( __CLASS__, 'enable_role_field' ) );
	}

	/**
	 * Let site administrators change user roles.
	 *
	 * @param array    $allcaps All capabilities for the user.
	 * @param string[] $caps    Required primitive capabilities.
	 * @param array    $args    Capability arguments.
	 * @param \WP_User $user    User being checked.
	 * @return array
	 */
	public static function grant_role_caps( array $allcaps, array $caps, array $args, $user ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}

		$allcaps['list_users']    = true;
		$allcaps['edit_users']    = true;
		$allcaps['promote_users'] = true;

		return $allcaps;
	}

	/**
	 * Show the Role dropdown when WordPress hides it.
	 *
	 * @param \WP_User $user User being edited.
	 */
	public static function render_role_field( \WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			return;
		}

		$profile_page = defined( 'IS_PROFILE_PAGE' ) && IS_PROFILE_PAGE;
		if ( ! $profile_page && current_user_can( 'promote_user', $user->ID ) ) {
			return;
		}

		$user_roles = array_intersect( array_values( (array) $user->roles ), array_keys( get_editable_roles() ) );
		$user_role  = $user_roles ? (string) reset( $user_roles ) : '';
		?>
		<h2><?php esc_html_e( 'Role', 'rentbyhosting' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr class="user-role-wrap">
				<th><label for="role"><?php esc_html_e( 'Role', 'rentbyhosting' ); ?></label></th>
				<td>
					<select name="role" id="role">
						<?php wp_dropdown_roles( $user_role ); ?>
						<?php if ( $user_role ) : ?>
							<option value=""><?php esc_html_e( '— No role for this site —', 'rentbyhosting' ); ?></option>
						<?php else : ?>
							<option value="" selected="selected"><?php esc_html_e( '— No role for this site —', 'rentbyhosting' ); ?></option>
						<?php endif; ?>
					</select>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Keep the Role dropdown enabled on the user edit screen.
	 */
	public static function enable_role_field(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<script>
		(function () {
			var role = document.getElementById('role');
			if (!role) {
				return;
			}
			role.disabled = false;
			role.removeAttribute('disabled');
			role.removeAttribute('readonly');
			var row = role.closest('tr');
			if (row) {
				row.hidden = false;
				row.style.display = '';
			}
		})();
		</script>
		<?php
	}
}
