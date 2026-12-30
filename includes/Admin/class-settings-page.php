<?php
/**
 * Plugin settings screen.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\AboutMe;
use RentByHosting\Frontend\Messages;
use RentByHosting\Frontend\NavMenu;
use RentByHosting\Pricing\Promotion;
use RentByHosting\Settings;
use RentByHosting\Support\Dates;

/**
 * Class SettingsPage
 */
class SettingsPage {

	/**
	 * Persist settings.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_save_settings'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_save_settings' );

		$current  = Settings::all();
		$previous = $current;
		$posted   = isset( $_POST['rh'] ) ? wp_unslash( $_POST['rh'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$map      = array(
			'currency'          => 'sanitize_text_field',
			'currency_symbol'   => 'sanitize_text_field',
			'currency_position' => 'sanitize_key',
			'check_in_time'     => 'sanitize_text_field',
			'check_out_time'    => 'sanitize_text_field',
			'tax_rate'          => 'floatval',
			'payment_policy'    => 'sanitize_key',
			'deposit_amount'    => 'floatval',
			'deposit_percent'   => 'floatval',
			'hold_minutes'      => 'intval',
			'unconfirmed_account_days' => 'intval',
			'min_nights'        => 'intval',
			'max_nights'        => 'intval',
			'promotion_percent' => 'intval',
			'promotion_message' => 'sanitize_text_field',
			'about_me_photo'    => array( AboutMe::class, 'sanitize_photo' ),
			'about_me_name'     => 'sanitize_text_field',
			'about_me_page'     => array( AboutMe::class, 'sanitize_page' ),
			'admin_email'       => array( Settings::class, 'sanitize_email_list' ),
			'from_name'         => 'sanitize_text_field',
			'from_email'        => 'sanitize_email',
			'stripe_pk'         => 'sanitize_text_field',
			'stripe_sk'         => 'sanitize_text_field',
			'stripe_whsec'      => 'sanitize_text_field',
			'stripe_fee_percent' => 'floatval',
			'paypal_email'      => 'sanitize_email',
			'paypal_fee_percent' => 'floatval',
			'zelle_identity'    => 'sanitize_text_field',
			'venmo_id'          => array( \RentByHosting\Payments\Venmo::class, 'sanitize_identity' ),
			'venmo_fee_percent' => 'floatval',
			'damage_protection_fee' => 'floatval',
			'damage_protection_coverage' => 'floatval',
			'reservation_color' => 'sanitize_text_field',
		);

		foreach ( $map as $key => $cb ) {
			if ( isset( $posted[ $key ] ) ) {
				$current[ $key ] = $cb( $posted[ $key ] );
			}
		}

		if ( isset( $current['tax_rate'] ) ) {
			$current['tax_rate'] = max( 0, min( 100, round( (float) $current['tax_rate'], 4 ) ) );
		}

		$current['damage_protection_fee']        = max( 0, round( (float) ( $current['damage_protection_fee'] ?? 0 ), 2 ) );
		$current['damage_protection_coverage']   = max( 0, round( (float) ( $current['damage_protection_coverage'] ?? 0 ), 2 ) );
		$current['paypal_fee_percent']           = self::snap_fee_percent( $current['paypal_fee_percent'] ?? 3 );
		$current['stripe_fee_percent']           = self::snap_fee_percent( $current['stripe_fee_percent'] ?? 3 );
		$current['venmo_fee_percent']            = self::snap_fee_percent( $current['venmo_fee_percent'] ?? 3 );
		$current['venmo_deadline_minutes']       = \RentByHosting\Payments\Venmo::deadline_minutes( (int) ( $posted['venmo_deadline_minutes'] ?? ( $current['venmo_deadline_minutes'] ?? 60 ) ) );
		$current['venmo_reminder_hours']         = \RentByHosting\Payments\Venmo::reminder_hours( (int) ( $posted['venmo_reminder_hours'] ?? ( $current['venmo_reminder_hours'] ?? 12 ) ) );
		$current['venmo_cutoff_hours']           = \RentByHosting\Payments\Venmo::cutoff_hours( (int) ( $posted['venmo_cutoff_hours'] ?? ( $current['venmo_cutoff_hours'] ?? 24 ) ) );
		$current['promotion_percent'] = max( 0, min( 100, (int) ( $current['promotion_percent'] ?? 0 ) ) );
		$current['promotion_message'] = sanitize_text_field( (string) ( $current['promotion_message'] ?? '' ) );
		$current['promotion_period']  = Promotion::sanitize_period( $posted['promotion_period'] ?? ( $current['promotion_period'] ?? Promotion::DEFAULT_PERIOD ) );
		$current['promotion_start']   = Promotion::resolve_start( $previous, $current, ! empty( $posted['promotion_restart'] ) );
		$current['min_nights'] = max( 1, (int) ( $current['min_nights'] ?? 1 ) );
		$current['max_nights'] = max( 0, (int) ( $current['max_nights'] ?? 180 ) );
		$current['max_reservation_time'] = Dates::sanitize_reservation_time( (string) ( $posted['max_reservation_time'] ?? ( $current['max_reservation_time'] ?? '1y' ) ) );
		$current['unconfirmed_account_days'] = max( 1, min( 365, (int) ( $current['unconfirmed_account_days'] ?? 3 ) ) );
		$current['message_thread_retention'] = Messages::sanitize_thread_retention( (string) ( $posted['message_thread_retention'] ?? ( $current['message_thread_retention'] ?? '1y' ) ) );
		if ( $current['max_nights'] > 0 && $current['max_nights'] < $current['min_nights'] ) {
			$current['max_nights'] = $current['min_nights'];
		}

		$current['reservation_color']            = Settings::sanitize_hex_color_setting(
			$current['reservation_color'] ?? '',
			Settings::DEFAULT_RESERVATION_COLOR
		);

		$current['stripe_enabled']   = empty( $posted['stripe_enabled'] ) ? 0 : 1;
		$current['stripe_test_mode'] = empty( $posted['stripe_test_mode'] ) ? 0 : 1;
		$current['paypal_enabled']   = empty( $posted['paypal_enabled'] ) ? 0 : 1;
		$current['paypal_sandbox']   = empty( $posted['paypal_sandbox'] ) ? 0 : 1;

		if ( isset( $posted['admin_email'] ) && '' !== trim( (string) $posted['admin_email'] ) && '' === (string) $current['admin_email'] ) {
			$current['admin_email'] = (string) ( $previous['admin_email'] ?? '' );
			add_settings_error( 'rh_settings', 'admin_email', __( 'Enter a valid admin email, or several addresses separated by commas.', 'rentbyhosting' ), 'error' );
		}
		if ( isset( $posted['from_email'] ) && '' !== trim( (string) $posted['from_email'] ) && ! is_email( (string) $current['from_email'] ) ) {
			$current['from_email'] = (string) ( $previous['from_email'] ?? '' );
			add_settings_error( 'rh_settings', 'from_email', __( 'Enter a valid From email.', 'rentbyhosting' ), 'error' );
		}

		Settings::update( $current );
		foreach ( array( 'about_me_photo', 'about_me_name', 'about_me_page' ) as $key ) {
			if ( (string) ( $previous[ $key ] ?? '' ) !== (string) ( $current[ $key ] ?? '' ) ) {
				NavMenu::purge_page_caches();
				break;
			}
		}
		Messages::delete_old_threads();
		add_settings_error( 'rh_settings', 'saved', __( 'Settings saved.', 'rentbyhosting' ), 'updated' );
	}

	/**
	 * Render form.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		settings_errors( 'rh_settings' );
		$s = Settings::all();
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'RentByHosting Settings', 'rentbyhosting' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'rh_save_settings' ); ?>
				<input type="hidden" name="rh_save_settings" value="1" />

				<h2><?php esc_html_e( 'Property Defaults', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Currency Code', 'rentbyhosting' ); ?></th>
						<td><input name="rh[currency]" value="<?php echo esc_attr( $s['currency'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Currency Symbol', 'rentbyhosting' ); ?></th>
						<td><input name="rh[currency_symbol]" value="<?php echo esc_attr( $s['currency_symbol'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Symbol Position', 'rentbyhosting' ); ?></th>
						<td>
							<select name="rh[currency_position]">
								<option value="before" <?php selected( $s['currency_position'], 'before' ); ?>><?php esc_html_e( 'Before amount', 'rentbyhosting' ); ?></option>
								<option value="after" <?php selected( $s['currency_position'], 'after' ); ?>><?php esc_html_e( 'After amount', 'rentbyhosting' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Check-In / Check-Out', 'rentbyhosting' ); ?></th>
						<td>
							<input type="time" name="rh[check_in_time]" value="<?php echo esc_attr( $s['check_in_time'] ); ?>" />
							<input type="time" name="rh[check_out_time]" value="<?php echo esc_attr( $s['check_out_time'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Default check-in is 4:00 PM and default check-out is 10:00 AM Central Time (CST).', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Base Tax (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" max="100" name="rh[tax_rate]" value="<?php echo esc_attr( $s['tax_rate'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Applied to every reservation. Set to 0 to skip the base tax. State, county, and city rates from the Taxes screen are added on top when they are set.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Default Minimum Nights', 'rentbyhosting' ); ?></th>
						<td><input type="number" min="1" step="1" name="rh[min_nights]" value="<?php echo esc_attr( $s['min_nights'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Special Promotion', 'rentbyhosting' ); ?></th>
						<td>
							<?php
							$promo_period = Promotion::sanitize_period( $s['promotion_period'] ?? '' );
							$promo_start  = Promotion::resolve_start( $s, $s );
							$promo_ended  = Promotion::has_ended( $promo_period, $promo_start );
							$promo_start  = '' !== $promo_start ? $promo_start : Promotion::new_start( $promo_period );
							?>
							<span class="rh-promotion-fields">
								<select name="rh[promotion_percent]" aria-label="<?php esc_attr_e( 'Promotion Percent', 'rentbyhosting' ); ?>">
									<?php for ( $percent = 0; $percent <= 100; $percent++ ) : ?>
										<option value="<?php echo esc_attr( (string) $percent ); ?>" <?php selected( (int) ( $s['promotion_percent'] ?? 0 ), $percent ); ?>><?php echo esc_html( $percent . '%' ); ?></option>
									<?php endfor; ?>
								</select>
								<label class="rh-promotion-field">
									<span><?php esc_html_e( 'Time Period', 'rentbyhosting' ); ?></span>
									<select class="rh-promotion-period" name="rh[promotion_period]">
										<?php foreach ( Promotion::choices() as $value => $label ) : ?>
											<?php
											$option_start = Promotion::resolve_start(
												$s,
												array(
													'promotion_percent' => 1,
													'promotion_period'  => $value,
												)
											);
											$fresh_start  = Promotion::new_start( $value );
											?>
											<option value="<?php echo esc_attr( $value ); ?>" data-start="<?php echo esc_attr( $option_start ); ?>" data-end="<?php echo esc_attr( Promotion::end_date( $value, $option_start ) ); ?>" data-fresh-start="<?php echo esc_attr( $fresh_start ); ?>" data-fresh-end="<?php echo esc_attr( Promotion::end_date( $value, $fresh_start ) ); ?>" <?php selected( $promo_period, $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<span class="rh-promotion-field rh-promotion-dates" <?php echo '' === $promo_start ? 'hidden' : ''; ?>>
									<span><?php esc_html_e( 'Start Date', 'rentbyhosting' ); ?></span>
									<span class="rh-coupon-start-date rh-promotion-start"><?php echo esc_html( $promo_start ); ?></span>
								</span>
								<input class="regular-text" type="text" name="rh[promotion_message]" value="<?php echo esc_attr( (string) ( $s['promotion_message'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Promo Message', 'rentbyhosting' ); ?>" />
							</span>
							<p class="description rh-promotion-dates" <?php echo '' === $promo_start ? 'hidden' : ''; ?>><?php esc_html_e( 'Last Day Of This Promotion:', 'rentbyhosting' ); ?> <span class="rh-promotion-end"><?php echo esc_html( Promotion::end_date( $promo_period, $promo_start ) ); ?></span></p>
							<?php if ( $promo_ended ) : ?>
								<p class="rh-promotion-restart">
									<label><input type="checkbox" name="rh[promotion_restart]" value="1" /> <?php esc_html_e( 'This Promotion Has Ended. Restart It When Saving.', 'rentbyhosting' ); ?></label>
								</p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'The percent discounts the stay subtotal at checkout for bookings made during the Time Period. The message is shown by the [rbh_promotion] shortcode during that period only when it is not blank. Choosing a different Time Period sets a new start date. Choose None to turn off the discount and the banner.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Max Reservation Nights', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" min="0" step="1" name="rh[max_nights]" value="<?php echo esc_attr( (string) ( $s['max_nights'] ?? 180 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Longest stay allowed at checkout. Default is 180 nights. Set to 0 for no maximum.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Max Reservation Time', 'rentbyhosting' ); ?></th>
						<td>
							<select name="rh[max_reservation_time]">
								<?php foreach ( Dates::reservation_time_choices() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) ( $s['max_reservation_time'] ?? '1y' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'How far ahead a reservation may reach, counted from today. Stays that extend past this date are blocked.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Inventory Hold (Minutes)', 'rentbyhosting' ); ?></th>
						<td><input type="number" min="5" step="1" name="rh[hold_minutes]" value="<?php echo esc_attr( $s['hold_minutes'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="rh-unconfirmed-days"><?php esc_html_e( 'Unconfirmed Account Days', 'rentbyhosting' ); ?></label></th>
						<td>
							<input type="number" min="1" max="365" step="1" id="rh-unconfirmed-days" name="rh[unconfirmed_account_days]" value="<?php echo esc_attr( (string) ( $s['unconfirmed_account_days'] ?? 3 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Delete an unconfirmed guest account this many days after it is created. Default is 3 days.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="rh-message-thread-retention"><?php esc_html_e( 'Delete Old Message Threads', 'rentbyhosting' ); ?></label></th>
						<td>
							<select id="rh-message-thread-retention" name="rh[message_thread_retention]">
								<?php foreach ( Messages::thread_retention_choices() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) ( $s['message_thread_retention'] ?? '1y' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Delete every Messages thread for all users that was started before this period. Default is 1 year.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Calendar Color', 'rentbyhosting' ); ?></th>
						<td>
							<input type="color" name="rh[reservation_color]" value="<?php echo esc_attr( Settings::reservation_color() ); ?>" />
							<p class="description"><?php esc_html_e( 'Used on the calendar for reservations made in this RentByHosting application.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'About Me', 'rentbyhosting' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Enter [rbh_aboutme] as the Navigation Label of a menu item under Appearance → Menus to show a circular photo there. Add [rbh_aboutme] to a page to show a host card, or to the About Me page to show the full profile.', 'rentbyhosting' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Profile Photo', 'rentbyhosting' ); ?></th>
						<td>
							<?php
							$about_photo = (int) ( $s['about_me_photo'] ?? 0 );
							$about_src   = $about_photo > 0 ? (string) wp_get_attachment_image_url( $about_photo, 'thumbnail' ) : '';
							?>
							<div class="rh-aboutme-photo-field">
								<input type="hidden" class="rh-aboutme-photo-id" name="rh[about_me_photo]" value="<?php echo esc_attr( (string) ( '' !== $about_src ? $about_photo : 0 ) ); ?>" />
								<img class="rh-aboutme-photo-preview" alt="" <?php echo '' !== $about_src ? 'src="' . esc_url( $about_src ) . '"' : 'hidden'; ?> />
								<button type="button" class="button rh-aboutme-photo-select" data-title="<?php esc_attr_e( 'Select Profile Photo', 'rentbyhosting' ); ?>" data-button="<?php esc_attr_e( 'Use This Photo', 'rentbyhosting' ); ?>"><?php esc_html_e( 'Select Photo', 'rentbyhosting' ); ?></button>
								<button type="button" class="button-link rh-aboutme-photo-remove" <?php echo '' !== $about_src ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove Photo', 'rentbyhosting' ); ?></button>
							</div>
							<p class="description"><?php esc_html_e( 'A square photo works best. Without a photo, the first letter of the host name is shown.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="rh-aboutme-name"><?php esc_html_e( 'Host Name', 'rentbyhosting' ); ?></label></th>
						<td><input class="regular-text" type="text" id="rh-aboutme-name" name="rh[about_me_name]" value="<?php echo esc_attr( (string) ( $s['about_me_name'] ?? '' ) ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="rh-aboutme-page"><?php esc_html_e( 'About Me Page', 'rentbyhosting' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'rh[about_me_page]',
									'id'                => 'rh-aboutme-page',
									'selected'          => (int) ( $s['about_me_page'] ?? 0 ),
									'show_option_none'  => __( 'Use the menu item link', 'rentbyhosting' ),
									'option_none_value' => '0',
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'The page that opens when a visitor clicks the photo.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Payment Policy', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Collection Mode', 'rentbyhosting' ); ?></th>
						<td>
							<select name="rh[payment_policy]">
								<option value="full" <?php selected( $s['payment_policy'], 'full' ); ?>><?php esc_html_e( '100% full payment', 'rentbyhosting' ); ?></option>
								<option value="deposit_fixed" <?php selected( $s['payment_policy'], 'deposit_fixed' ); ?>><?php esc_html_e( 'Fixed deposit', 'rentbyhosting' ); ?></option>
								<option value="deposit_percent" <?php selected( $s['payment_policy'], 'deposit_percent' ); ?>><?php esc_html_e( 'Percentage deposit', 'rentbyhosting' ); ?></option>
								<option value="arrival" <?php selected( $s['payment_policy'], 'arrival' ); ?>><?php esc_html_e( 'Pay on arrival', 'rentbyhosting' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Fixed Deposit Amount', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="1" min="0" name="rh[deposit_amount]" value="<?php echo esc_attr( $s['deposit_amount'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Deposit Percent', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="1" min="0" max="100" name="rh[deposit_percent]" value="<?php echo esc_attr( $s['deposit_percent'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Damage Protection', 'rentbyhosting' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The damage protection fee is added to every checkout when it is greater than 0. Coverage is the amount protected. The same cancellation policy applies to this fee as to other fees.', 'rentbyhosting' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Damage Protection Fee', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" name="rh[damage_protection_fee]" value="<?php echo esc_attr( (string) ( $s['damage_protection_fee'] ?? 49 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Fixed amount charged per stay. Set to 0 to skip damage protection.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Coverage Amount', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" name="rh[damage_protection_coverage]" value="<?php echo esc_attr( (string) ( $s['damage_protection_coverage'] ?? 1000 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Shown at checkout as the damage protection coverage.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Stripe', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable Stripe', 'rentbyhosting' ); ?></th>
						<td>
							<label><input type="checkbox" name="rh[stripe_enabled]" value="1" <?php checked( $s['stripe_enabled'] ); ?> /> <?php esc_html_e( 'Accept Stripe Checkout', 'rentbyhosting' ); ?></label>
							<p class="description"><?php esc_html_e( 'Stripe is enabled by default. Add the publishable and secret keys to take card payments.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Test Mode', 'rentbyhosting' ); ?></th>
						<td><label><input type="checkbox" name="rh[stripe_test_mode]" value="1" <?php checked( $s['stripe_test_mode'] ); ?> /> <?php esc_html_e( 'Use Test Keys', 'rentbyhosting' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Publishable Key', 'rentbyhosting' ); ?></th>
						<td><input class="regular-text" name="rh[stripe_pk]" value="<?php echo esc_attr( $s['stripe_pk'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Secret Key', 'rentbyhosting' ); ?></th>
						<td><input class="regular-text" name="rh[stripe_sk]" value="<?php echo esc_attr( $s['stripe_sk'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Webhook Signing Secret', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[stripe_whsec]" value="<?php echo esc_attr( $s['stripe_whsec'] ); ?>" />
							<p class="description"><?php echo esc_html( rest_url( 'rentbyhosting/v1/webhooks/stripe' ) ); ?></p>
							<p class="description"><?php esc_html_e( 'Add this URL as a webhook in Stripe for the checkout.session.completed and checkout.session.async_payment_succeeded events, then paste its signing secret here. Without the secret, Stripe payments are confirmed only when the guest returns to this site.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Stripe Transaction Fee (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="0.5" min="0" max="100" name="rh[stripe_fee_percent]" value="<?php echo esc_attr( self::format_fee_percent( $s['stripe_fee_percent'] ?? 3 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to the reservation total after the guest chooses Stripe at checkout. Default is 3%.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'PayPal Standard', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable PayPal', 'rentbyhosting' ); ?></th>
						<td>
							<label><input type="checkbox" name="rh[paypal_enabled]" value="1" <?php checked( $s['paypal_enabled'] ); ?> /> <?php esc_html_e( 'Accept PayPal Standard', 'rentbyhosting' ); ?></label>
							<p class="description"><?php esc_html_e( 'PayPal is enabled by default. Add the PayPal email to take PayPal payments.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sandbox', 'rentbyhosting' ); ?></th>
						<td>
							<label><input type="checkbox" name="rh[paypal_sandbox]" value="1" <?php checked( $s['paypal_sandbox'] ); ?> /> <?php esc_html_e( 'Use PayPal Sandbox', 'rentbyhosting' ); ?></label>
							<p class="description"><?php esc_html_e( 'Unchecked by default so checkout uses live PayPal. Check this only when the PayPal email is a sandbox business account.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'PayPal Email', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[paypal_email]" value="<?php echo esc_attr( $s['paypal_email'] ); ?>" />
							<p class="description"><?php echo esc_html( rest_url( 'rentbyhosting/v1/webhooks/paypal' ) ); ?></p>
							<p class="description"><?php esc_html_e( 'PayPal payments are confirmed after PayPal notifies this URL. Make sure your firewall or security plugin allows PayPal to reach it.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'PayPal Transaction Fee (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="0.5" min="0" max="100" name="rh[paypal_fee_percent]" value="<?php echo esc_attr( self::format_fee_percent( $s['paypal_fee_percent'] ?? 3 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to the reservation total after the guest chooses PayPal at checkout. Default is 3%.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Zelle', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Zelle Identity', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[zelle_identity]" value="<?php echo esc_attr( $s['zelle_identity'] ?? '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Email or phone number guests should send Zelle payments to. Pay now (Zelle) is always shown at checkout. Guests see an error if this is blank. Confirm the reservation after the Zelle payment arrives.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Venmo', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Venmo ID', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[venmo_id]" value="<?php echo esc_attr( $s['venmo_id'] ?? '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Venmo username guests should pay, such as rentbyhosting. Do not add .com. Guests see an error if this is blank. Venmo does not report payments to this site, so these reservations stay pending. Confirm the reservation after the Venmo payment arrives, or cancel it if the guest did not pay.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Venmo Transaction Fee (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="0.5" min="0" max="100" name="rh[venmo_fee_percent]" value="<?php echo esc_attr( self::format_fee_percent( $s['venmo_fee_percent'] ?? 3 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to the reservation total after the guest chooses Venmo at checkout. Default is 3%.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="rh-venmo-deadline"><?php esc_html_e( 'Venmo Payment Deadline (Minutes)', 'rentbyhosting' ); ?></label></th>
						<td>
							<input type="number" step="1" min="15" max="1440" id="rh-venmo-deadline" name="rh[venmo_deadline_minutes]" value="<?php echo esc_attr( (string) \RentByHosting\Payments\Venmo::deadline_minutes() ); ?>" />
							<p class="description"><?php esc_html_e( 'Guests get an email with payment instructions and this deadline. The reservation expires if the guest does not report sending the payment in time. Default is 60.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="rh-venmo-reminder"><?php esc_html_e( 'Venmo Review Reminder (Hours)', 'rentbyhosting' ); ?></label></th>
						<td>
							<input type="number" step="1" min="0" max="168" id="rh-venmo-reminder" name="rh[venmo_reminder_hours]" value="<?php echo esc_attr( (string) \RentByHosting\Payments\Venmo::reminder_hours() ); ?>" />
							<p class="description"><?php esc_html_e( 'How often to email admins about reported Venmo payments that are still waiting for review, up to 3 reminders per reservation. Enter 0 to turn reminders off. Default is 12.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="rh-venmo-cutoff"><?php esc_html_e( 'Hide Venmo Before Check-in (Hours)', 'rentbyhosting' ); ?></label></th>
						<td>
							<input type="number" step="1" min="0" max="720" id="rh-venmo-cutoff" name="rh[venmo_cutoff_hours]" value="<?php echo esc_attr( (string) \RentByHosting\Payments\Venmo::cutoff_hours() ); ?>" />
							<p class="description"><?php esc_html_e( 'Venmo is hidden at checkout when check-in is less than this many hours away, so there is time to review the payment. Enter 0 to always offer Venmo. Default is 24.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Notifications', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><label for="rh-admin-email"><?php esc_html_e( 'Admin Email', 'rentbyhosting' ); ?></label></th>
						<td>
							<span class="rh-admin-email-field">
								<input class="regular-text" type="text" id="rh-admin-email" name="rh[admin_email]" value="<?php echo esc_attr( (string) ( $s['admin_email'] ?? '' ) ); ?>" autocomplete="off" />
								<span class="description"><?php esc_html_e( 'Separate multiple admin emails with commas.', 'rentbyhosting' ); ?></span>
							</span>
						</td>
					</tr>
					<tr>
						<th><label for="rh-from-name"><?php esc_html_e( 'From Name', 'rentbyhosting' ); ?></label></th>
						<td>
							<input class="regular-text" type="text" id="rh-from-name" name="rh[from_name]" value="<?php echo esc_attr( (string) ( $s['from_name'] ?? '' ) ); ?>" />
						</td>
					</tr>
					<tr>
						<th><label for="rh-from-email"><?php esc_html_e( 'From Email', 'rentbyhosting' ); ?></label></th>
						<td>
							<input class="regular-text" type="text" id="rh-from-email" name="rh[from_email]" value="<?php echo esc_attr( (string) ( $s['from_email'] ?? '' ) ); ?>" autocomplete="off" />
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'rentbyhosting' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Keep a transaction fee percent on a whole number or a 0.5 increment.
	 *
	 * @param mixed $value Raw percent.
	 */
	private static function snap_fee_percent( $value ): float {
		$rate = max( 0, min( 100, (float) $value ) );
		return round( $rate * 2 ) / 2;
	}

	/**
	 * Format a transaction fee percent for a number input using a period decimal.
	 *
	 * @param mixed $value Raw percent.
	 */
	private static function format_fee_percent( $value ): string {
		$rate = self::snap_fee_percent( $value );
		if ( abs( $rate - round( $rate ) ) < 0.001 ) {
			return (string) (int) round( $rate );
		}
		return number_format( $rate, 1, '.', '' );
	}
}
