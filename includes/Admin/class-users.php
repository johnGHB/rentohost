<?php
/**
 * WordPress Users screen role editing.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Accounts;

/**
 * Class Users
 */
class Users {

	/**
	 * Register user-role hooks.
	 */
	public static function register(): void {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_role_caps' ), 10, 4 );
		add_action( 'show_user_profile', array( __CLASS__, 'prepare_profile' ), 1 );
		add_action( 'edit_user_profile', array( __CLASS__, 'prepare_profile' ), 1 );
		add_action( 'show_user_profile', array( __CLASS__, 'render_role_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_role_field' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'render_confirmation_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_confirmation_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_confirmation' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_confirmation' ) );
		add_action( 'admin_footer-profile.php', array( __CLASS__, 'enable_role_field' ) );
		add_action( 'admin_footer-user-edit.php', array( __CLASS__, 'enable_role_field' ) );
		add_action( 'admin_footer-profile.php', array( __CLASS__, 'place_confirmation_field' ) );
		add_action( 'admin_footer-user-edit.php', array( __CLASS__, 'place_confirmation_field' ) );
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
	 * Drop the legacy Hotel Booking customer capability before the profile is rendered.
	 *
	 * @param \WP_User $user User being viewed.
	 */
	public static function prepare_profile( \WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			return;
		}
		self::remove_legacy_customer_cap( $user );
	}

	/**
	 * Confirmation checkbox, placed under Additional Capabilities in the footer script.
	 *
	 * @param \WP_User $user User being viewed.
	 */
	public static function render_confirmation_field( \WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			return;
		}

		$confirmed = Accounts::is_confirmed( (int) $user->ID );
		?>
		<table class="form-table" role="presentation" id="rh-account-confirmed-holder">
			<tr id="rh-account-confirmed-row">
				<th scope="row"><label for="rh-account-confirmed"><?php esc_html_e( 'User account confirmed', 'rentbyhosting' ); ?></label></th>
				<td>
					<input type="hidden" name="rh_account_confirmed_present" value="1" />
					<label for="rh-account-confirmed">
						<input type="checkbox" name="rh_account_confirmed" id="rh-account-confirmed" value="1" <?php checked( $confirmed ); ?> />
						<?php esc_html_e( 'Confirmed', 'rentbyhosting' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Check to mark the account confirmed. Clear the checkbox to mark the account unconfirmed.', 'rentbyhosting' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the confirmation checkbox from the user profile.
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_confirmation( int $user_id ): void {
		if ( $user_id <= 0 || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( empty( $_POST['rh_account_confirmed_present'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		self::remove_legacy_customer_cap( get_userdata( $user_id ) );

		if ( ! empty( $_POST['rh_account_confirmed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			Accounts::mark_confirmed( $user_id );
			return;
		}

		update_user_meta( $user_id, 'rh_email_confirmed', '0' );
	}

	/**
	 * Remove mphb_customer from the Capabilities list.
	 *
	 * @param \WP_User|false $user User.
	 */
	public static function remove_legacy_customer_cap( $user ): void {
		if ( ! $user instanceof \WP_User || ! array_key_exists( 'mphb_customer', (array) $user->caps ) ) {
			return;
		}

		$user->remove_cap( 'mphb_customer' );
		if ( ! array_key_exists( 'mphb_customer', (array) $user->caps ) ) {
			return;
		}

		unset( $user->caps['mphb_customer'] );
		update_user_meta( $user->ID, $user->cap_key, $user->caps );
	}

	/**
	 * Capabilities text with the legacy customer entry removed.
	 *
	 * @param string $text Comma-separated capabilities.
	 */
	public static function capabilities_text_without_customer( string $text ): string {
		$parts = array();
		foreach ( explode( ',', $text ) as $part ) {
			$part = trim( $part );
			if ( '' === $part || 'mphb_customer' === $part || 'Denied: mphb_customer' === $part ) {
				continue;
			}
			$parts[] = $part;
		}
		return implode( ', ', $parts );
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

	/**
	 * Move the confirmation checkbox under Additional Capabilities.
	 */
	public static function place_confirmation_field(): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			return;
		}
		?>
		<script>
		(function () {
			var row = document.getElementById('rh-account-confirmed-row');
			var holder = document.getElementById('rh-account-confirmed-holder');
			if (!row || !holder) {
				return;
			}

			function withoutCustomer(text) {
				return text.split(',').map(function (part) {
					return part.trim();
				}).filter(function (part) {
					return part && part !== 'mphb_customer' && part !== 'Denied: mphb_customer';
				}).join(', ');
			}

			var capRow = document.querySelector('#your-profile tr.user-capabilities-wrap');
			var table = capRow ? capRow.closest('table') : null;
			if (capRow) {
				var cell = capRow.querySelector('td');
				if (cell) {
					var cleaned = withoutCustomer(cell.textContent || '');
					cell.textContent = cleaned;
					if (!cleaned) {
						capRow.remove();
					}
				}
			}

			if (!table) {
				var headings = document.querySelectorAll('#your-profile h2');
				for (var i = 0; i < headings.length; i++) {
					if (headings[i].textContent.trim() === <?php echo wp_json_encode( __( 'Additional Capabilities' ) ); ?>) {
						table = headings[i].nextElementSibling;
						if (table && table.tagName !== 'TABLE') {
							table = null;
						}
						break;
					}
				}
			}

			if (!table) {
				var submit = document.querySelector('#your-profile p.submit');
				if (!submit || !submit.parentNode) {
					return;
				}
				var heading = document.createElement('h2');
				heading.textContent = <?php echo wp_json_encode( __( 'Additional Capabilities' ) ); ?>;
				table = document.createElement('table');
				table.className = 'form-table';
				table.setAttribute('role', 'presentation');
				submit.parentNode.insertBefore(heading, submit);
				submit.parentNode.insertBefore(table, submit);
			}

			table.appendChild(row);
			holder.remove();
		})();
		</script>
		<?php
	}
}
