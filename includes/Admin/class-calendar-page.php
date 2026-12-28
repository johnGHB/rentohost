<?php
/**
 * Airbnb-style occupancy calendar by condo unit.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\Booking\Store;
use RentByHosting\Channel\Importer;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Engine as PricingEngine;
use RentByHosting\Pricing\Repository;
use RentByHosting\Settings;

/**
 * Class CalendarPage
 */
class CalendarPage {

	/**
	 * Save a flat nightly rate for a selected calendar range.
	 */
	public static function ajax_set_rate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change rates.', 'rentbyhosting' ) ), 403 );
		}
		check_ajax_referer( 'rh_calendar_rate', 'nonce' );

		$unit_id = (int) ( $_POST['unit_id'] ?? 0 );
		$start   = sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) );
		$end     = sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) );
		$price     = round( (float) ( $_POST['price'] ?? 0 ), 0 );
		$flat_rate     = empty( $_POST['flat_rate'] ) ? 0 : 1;
		$repeat_yearly = array_key_exists( 'repeat_yearly', $_POST ) ? ( empty( $_POST['repeat_yearly'] ) ? 0 : 1 ) : 1;
		$priority      = Repository::sanitize_priority( array_key_exists( 'priority', $_POST ) ? $_POST['priority'] : 100, 100 );

		$unit = get_post( $unit_id );
		if ( ! $unit || CondoUnit::SLUG !== $unit->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Unknown condo unit.', 'rentbyhosting' ) ), 400 );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a valid date range.', 'rentbyhosting' ) ), 400 );
		}
		if ( $end < $start ) {
			$swap  = $start;
			$start = $end;
			$end   = $swap;
		}
		if ( $price < 0 ) {
			wp_send_json_error( array( 'message' => __( 'Enter a rate of 0 or more.', 'rentbyhosting' ) ), 400 );
		}
		if ( array_key_exists( 'priority', $_POST ) && ( ! is_numeric( $_POST['priority'] ) || (float) $_POST['priority'] < 0 || (float) $_POST['priority'] > 100 ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a priority from 0 to 100 in steps of 10.', 'rentbyhosting' ) ), 400 );
		}

		$rule_id = Repository::insert_rule(
			array(
				'accommodation_id' => $unit_id,
				'rule_type'        => 'range',
				'label'            => sprintf(
					/* translators: 1: start date, 2: end date */
					__( 'Calendar rate %1$s to %2$s', 'rentbyhosting' ),
					$start,
					$end
				),
				'start_date'       => $start,
				'end_date'         => $end,
				'days_of_week'     => 127,
				'price'            => $price,
				'flat_rate'        => $flat_rate,
				'repeat_yearly'    => $repeat_yearly,
				'priority'         => $priority,
			)
		);

		if ( ! $rule_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not save the rate.', 'rentbyhosting' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'unit_id'    => $unit_id,
				'start_date' => $start,
				'end_date'   => $end,
				'price'      => $price,
				'flat_rate'     => $flat_rate,
				'repeat_yearly' => $repeat_yearly,
				'priority'      => $priority,
				'formatted'  => Settings::format_money( $price, 0 ),
			)
		);
	}

	/**
	 * Sync every inbound channel feed from the Calendar screen.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_calendar_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_calendar' );
		$action = sanitize_key( wp_unslash( $_POST['rh_calendar_action'] ) );
		if ( 'sync_all' !== $action ) {
			return;
		}

		Importer::sync_all();

		$month = sanitize_text_field( wp_unslash( $_POST['month'] ?? wp_date( 'Y-m' ) ) );
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = wp_date( 'Y-m' );
		}

		wp_safe_redirect(
			admin_url( 'admin.php?page=rentbyhosting-calendar&month=' . rawurlencode( $month ) . '&rh_updated=feeds_synced' )
		);
		exit;
	}

	/**
	 * Render the Airbnb-style multi-unit calendar.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$units = CondoUnit::all();
		$month = sanitize_text_field( wp_unslash( $_GET['month'] ?? wp_date( 'Y-m' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = wp_date( 'Y-m' );
		}

		$tz        = wp_timezone();
		$month_dt  = \DateTimeImmutable::createFromFormat( 'Y-m-d', $month . '-01', $tz );
		if ( ! $month_dt ) {
			$month_dt = new \DateTimeImmutable( 'first day of this month', $tz );
			$month    = $month_dt->format( 'Y-m' );
		}
		$range_start = $month_dt->modify( '-1 month' );
		$range_end   = $month_dt->modify( '+11 months' )->modify( 'last day of this month' );
		$from        = $range_start->format( 'Y-m-d' );
		$to          = $range_end->format( 'Y-m-d' );
		$dates       = array();
		$months      = array();
		$cursor      = $range_start;
		while ( $cursor <= $range_end ) {
			$date = $cursor->format( 'Y-m-d' );
			$ym   = $cursor->format( 'Y-m' );
			$dates[] = $date;
			if ( ! isset( $months[ $ym ] ) ) {
				$months[ $ym ] = array(
					'label' => wp_date( 'F Y', $cursor->getTimestamp() ),
					'days'  => 0,
				);
			}
			++$months[ $ym ]['days'];
			$cursor = $cursor->modify( '+1 day' );
		}
		$days      = count( $dates );
		$rules_to  = $range_end->modify( '+1 day' )->format( 'Y-m-d' );
		$prev      = $month_dt->modify( '-1 month' )->format( 'Y-m' );
		$next      = $month_dt->modify( '+1 month' )->format( 'Y-m' );
		$today     = wp_date( 'Y-m-d' );

		$unit_ids = array_map(
			static function ( $unit ) {
				return (int) $unit->ID;
			},
			$units
		);

		$bookings          = self::bookings_for_month( $unit_ids, $from, $to );
		$channel_map       = Importer::color_map();
		$reservation_color = Settings::reservation_color();
		$updated           = sanitize_key( wp_unslash( $_GET['rh_updated'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap rh-admin rh-calendar-page">
			<h1><?php esc_html_e( 'Calendar', 'rentbyhosting' ); ?></h1>
			<?php if ( 'feeds_synced' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All inbound feeds synced.', 'rentbyhosting' ); ?></p></div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Direct reservations and synced channel stays for each condo unit. Click a date or drag a range on one unit to set a nightly rate, including reserved future dates. Drag to the left or right edge of the screen to scroll between months.', 'rentbyhosting' ); ?></p>

			<div class="rh-cal-toolbar">
				<a class="button rh-cal-prev" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-calendar&month=' . $prev ) ); ?>">&larr;</a>
				<strong class="rh-cal-month"><?php echo esc_html( wp_date( 'F Y', $month_dt->getTimestamp() ) ); ?></strong>
				<a class="button rh-cal-next" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-calendar&month=' . $next ) ); ?>">&rarr;</a>
				<a class="button rh-cal-today" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-calendar&month=' . wp_date( 'Y-m' ) . '&today=1' ) ); ?>" data-month="<?php echo esc_attr( wp_date( 'Y-m' ) ); ?>" data-date="<?php echo esc_attr( $today ); ?>"><?php esc_html_e( 'Today', 'rentbyhosting' ); ?></a>
				<form method="post" class="rh-cal-sync">
					<?php wp_nonce_field( 'rh_calendar' ); ?>
					<input type="hidden" name="rh_calendar_action" value="sync_all" />
					<input type="hidden" name="month" value="<?php echo esc_attr( $month ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Sync All Feeds', 'rentbyhosting' ); ?></button>
				</form>
			</div>

			<?php if ( empty( $units ) ) : ?>
				<p><?php esc_html_e( 'Add a condo unit to start using the calendar.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<div class="rh-airbnb-cal" id="rh-occupancy-calendar" style="--rh-cal-days: <?php echo (int) $days; ?>;" data-month="<?php echo esc_attr( $month ); ?>">
					<div class="rh-airbnb-scroll">
						<div class="rh-airbnb-head">
							<div class="rh-airbnb-corner"><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></div>
							<div class="rh-airbnb-head-dates">
								<div class="rh-airbnb-months">
									<?php foreach ( $months as $ym => $info ) : ?>
										<div class="rh-airbnb-month" data-month="<?php echo esc_attr( $ym ); ?>" data-label="<?php echo esc_attr( $info['label'] ); ?>" style="grid-column: span <?php echo (int) $info['days']; ?>;">
											<span><?php echo esc_html( $info['label'] ); ?></span>
										</div>
									<?php endforeach; ?>
								</div>
								<div class="rh-airbnb-dates">
									<?php foreach ( $dates as $date ) : ?>
										<?php
										$dow = wp_date( 'D', strtotime( $date . ' 12:00:00' ) );
										$cls = array( 'rh-airbnb-date' );
										if ( $date === $today ) {
											$cls[] = 'is-today';
										}
										if ( in_array( wp_date( 'w', strtotime( $date . ' 12:00:00' ) ), array( '0', '6' ), true ) ) {
											$cls[] = 'is-weekend';
										}
										if ( '01' === substr( $date, 8, 2 ) ) {
											$cls[] = 'is-month-start';
										}
										?>
										<div class="<?php echo esc_attr( implode( ' ', $cls ) ); ?>" data-date="<?php echo esc_attr( $date ); ?>" data-month="<?php echo esc_attr( substr( $date, 0, 7 ) ); ?>">
											<span class="rh-airbnb-dow"><?php echo esc_html( $dow ); ?></span>
											<span class="rh-airbnb-dom"><?php echo (int) substr( $date, 8, 2 ); ?></span>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
						</div>

						<?php foreach ( $units as $unit ) : ?>
							<?php
							$uid           = (int) $unit->ID;
							$spans         = $bookings[ $uid ] ?? array();
							$channel_stays = self::channel_stays_by_date( $spans );
							?>
							<div class="rh-airbnb-row" data-unit="<?php echo (int) $uid; ?>" data-unit-name="<?php echo esc_attr( get_the_title( $unit ) ); ?>">
								<div class="rh-airbnb-unit">
									<strong><?php echo esc_html( get_the_title( $unit ) ); ?></strong>
								</div>
								<div class="rh-airbnb-track">
									<div class="rh-airbnb-gridlines">
										<?php
										$base     = (float) get_post_meta( $uid, '_rh_base_price', true );
										$rules    = PricingEngine::rules_for( $uid, $from, $rules_to );
										$reserved = Ledger::range_map( $uid, $from, $to );
										?>
										<?php foreach ( $dates as $date ) : ?>
											<?php
											$price        = (float) round( PricingEngine::price_for_night( $date, $base, $rules ), 0 );
											$channel_stay = $channel_stays[ $date ] ?? null;
											$cls          = array( 'rh-airbnb-cell' );
											if ( $date === $today ) {
												$cls[] = 'is-today';
											}
											if ( isset( $reserved[ $date ] ) ) {
												$cls[] = 'is-reserved';
											}
											if ( $channel_stay ) {
												$cls[] = 'is-channel';
											}
											if ( '01' === substr( $date, 8, 2 ) ) {
												$cls[] = 'is-month-start';
											}
											?>
											<div
												class="<?php echo esc_attr( implode( ' ', $cls ) ); ?>"
												data-unit="<?php echo (int) $uid; ?>"
												data-date="<?php echo esc_attr( $date ); ?>"
												data-price="<?php echo esc_attr( (string) $price ); ?>"
												data-reserved="<?php echo isset( $reserved[ $date ] ) ? '1' : '0'; ?>"
												<?php echo $channel_stay ? self::channel_data_attrs( $channel_stay ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											>
												<span class="rh-airbnb-price"><?php echo esc_html( Settings::format_money( $price, 0 ) ); ?></span>
											</div>
										<?php endforeach; ?>
									</div>
									<?php foreach ( $spans as $span ) : ?>
										<?php
										$layout = self::bar_layout( $span['check_in'], $span['check_out'], $from, $days );
										if ( ! $layout ) {
											continue;
										}
										$classes = array( 'rh-airbnb-bar', 'is-' . sanitize_html_class( $span['status'] ) );
										if ( ! empty( $span['channel'] ) ) {
											$classes[] = 'is-channel';
										}
										$style = sprintf(
											'left:%s%%;width:%s%%;',
											esc_attr( (string) $layout['left'] ),
											esc_attr( (string) $layout['width'] )
										);
										if ( ! empty( $span['color'] ) ) {
											$style .= 'background:' . esc_attr( $span['color'] ) . ';color:' . esc_attr( Importer::text_color( (string) $span['color'] ) ) . ';';
										}
										$href = ! empty( $span['url'] ) ? $span['url'] : '';
										?>
										<?php if ( $href ) : ?>
											<a
												class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
												style="<?php echo esc_attr( $style ); ?>"
												title="<?php echo esc_attr( $span['title'] ); ?>"
												href="<?php echo esc_url( $href ); ?>"
											>
												<span class="rh-airbnb-bar-label"><?php echo esc_html( $span['label'] ); ?></span>
											</a>
										<?php else : ?>
											<div
												class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
												style="<?php echo esc_attr( $style ); ?>"
												title="<?php echo esc_attr( $span['title'] ); ?>"
												<?php echo ! empty( $span['channel'] ) ? self::channel_data_attrs( $span ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											>
												<span class="rh-airbnb-bar-label"><?php echo esc_html( $span['label'] ); ?></span>
											</div>
										<?php endif; ?>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<p class="description rh-cal-legend">
					<span class="rh-swatch is-booked" style="background:<?php echo esc_attr( $reservation_color ); ?>"></span> <?php esc_html_e( 'Confirmed / direct', 'rentbyhosting' ); ?>
					<?php if ( empty( $channel_map ) ) : ?>
						<span class="rh-swatch is-channel"></span> <?php esc_html_e( 'Synced channel', 'rentbyhosting' ); ?>
					<?php else : ?>
						<?php foreach ( $channel_map as $source ) : ?>
							<?php
							$legend = $source['label'] !== '' ? $source['label'] : __( 'Synced channel', 'rentbyhosting' );
							?>
							<span class="rh-swatch" style="background:<?php echo esc_attr( $source['color'] ); ?>"></span> <?php echo esc_html( $legend ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
					<span class="rh-swatch is-hold" style="background:<?php echo esc_attr( $reservation_color ); ?>"></span> <?php esc_html_e( 'Pending hold', 'rentbyhosting' ); ?>
				</p>

				<div class="rh-rate-modal" id="rh-rate-modal" hidden>
					<div class="rh-rate-dialog" role="dialog" aria-modal="true" aria-labelledby="rh-rate-title">
						<h2 id="rh-rate-title"><?php esc_html_e( 'Set Rate', 'rentbyhosting' ); ?></h2>
						<p class="rh-rate-unit"></p>
						<p class="rh-rate-range"></p>
						<label>
							<?php esc_html_e( 'Nightly price', 'rentbyhosting' ); ?>
							<input type="number" min="0" step="1" class="rh-rate-price rh-rate-input" />
						</label>
						<label class="rh-rate-flat">
							<input type="checkbox" class="rh-rate-flat-rate" value="1" />
							<?php esc_html_e( 'Flat Rate', 'rentbyhosting' ); ?>
						</label>
						<label class="rh-rate-flat">
							<input type="checkbox" class="rh-rate-repeat-yearly" value="1" checked />
							<?php esc_html_e( 'Recurs every year', 'rentbyhosting' ); ?>
						</label>
						<label>
							<?php esc_html_e( 'Priority', 'rentbyhosting' ); ?>
							<input type="number" min="0" max="100" step="10" class="rh-rate-priority rh-rate-input" value="100" />
						</label>
						<p class="rh-rate-error" hidden></p>
						<div class="rh-rate-actions">
							<button type="button" class="button rh-rate-cancel"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></button>
							<button type="button" class="button button-primary rh-rate-save"><?php esc_html_e( 'Save rate', 'rentbyhosting' ); ?></button>
						</div>
					</div>
				</div>

				<div class="rh-rate-modal rh-error-modal" id="rh-rate-error-modal" hidden>
					<div class="rh-rate-dialog" role="alertdialog" aria-modal="true" aria-labelledby="rh-rate-error-title">
						<h2 id="rh-rate-error-title"><?php esc_html_e( 'Cannot save rate', 'rentbyhosting' ); ?></h2>
						<p class="rh-error-text"><?php esc_html_e( 'These dates are already reserved. Rates cannot be changed for reserved dates.', 'rentbyhosting' ); ?></p>
						<div class="rh-rate-actions">
							<button type="button" class="button button-primary rh-error-close"><?php esc_html_e( 'OK', 'rentbyhosting' ); ?></button>
						</div>
					</div>
				</div>

				<div class="rh-rate-modal" id="rh-channel-modal" hidden>
					<div class="rh-rate-dialog" role="dialog" aria-modal="true" aria-labelledby="rh-channel-title">
						<h2 id="rh-channel-title"><?php esc_html_e( 'Reservation details', 'rentbyhosting' ); ?></h2>
						<dl class="rh-channel-details">
							<div>
								<dt><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-unit"></dd>
							</div>
							<div>
								<dt><?php esc_html_e( 'Channel', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-source"></dd>
							</div>
							<div>
								<dt><?php esc_html_e( 'Reservation', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-label"></dd>
							</div>
							<div>
								<dt><?php esc_html_e( 'Stay', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-stay"></dd>
							</div>
							<div>
								<dt><?php esc_html_e( 'Nights', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-nights"></dd>
							</div>
							<div class="rh-channel-uid-row">
								<dt><?php esc_html_e( 'External ID', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-uid"></dd>
							</div>
						</dl>
						<div class="rh-rate-actions">
							<button type="button" class="button button-primary rh-channel-close"><?php esc_html_e( 'OK', 'rentbyhosting' ); ?></button>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Merge reservation rows and channel ledger spans keyed by unit.
	 *
	 * @param int[]  $unit_ids Unit IDs.
	 * @param string $from     Month start.
	 * @param string $to       Month end.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private static function bookings_for_month( array $unit_ids, string $from, string $to ): array {
		$by_unit = array();
		foreach ( $unit_ids as $id ) {
			$by_unit[ (int) $id ] = array();
		}

		$seen_reservations = array();
		$channel_map       = Importer::color_map();
		$reservation_color = Settings::reservation_color();
		foreach ( Store::overlapping_stays( $unit_ids, $from, $to ) as $row ) {
			$unit_id = (int) ( $row['unit_id'] ?? 0 );
			if ( ! $unit_id || ! isset( $by_unit[ $unit_id ] ) ) {
				continue;
			}
			$seen_reservations[ (int) $row['id'] ] = true;
			$status = 'confirmed' === $row['status'] ? 'booked' : 'hold';
			$label  = $row['guest_name'] !== '' ? $row['guest_name'] : $row['code'];
			$by_unit[ $unit_id ][] = array(
				'check_in'  => $row['check_in'],
				'check_out' => $row['check_out'],
				'status'    => $status,
				'label'     => $label,
				'title'     => sprintf(
					'%s · %s → %s · %s',
					$label,
					$row['check_in'],
					$row['check_out'],
					$row['code']
				),
				'channel'   => false,
				'color'     => $reservation_color,
				'url'       => admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $row['id'] ),
			);
		}

		foreach ( Ledger::spans_in_range( $unit_ids, $from, $to ) as $span ) {
			$unit_id = (int) $span['unit_id'];
			if ( ! isset( $by_unit[ $unit_id ] ) ) {
				continue;
			}
			if ( ! empty( $span['reservation_id'] ) && isset( $seen_reservations[ (int) $span['reservation_id'] ] ) ) {
				continue;
			}

			$is_channel = 0 === strpos( (string) $span['source'], 'ical:' );
			$source_id  = $is_channel ? Importer::id_from_source( (string) $span['source'] ) : 0;
			$color      = $is_channel ? ( $channel_map[ $source_id ]['color'] ?? Importer::DEFAULT_COLOR ) : '';
			$label        = $span['label'] !== '' ? $span['label'] : ( $is_channel ? __( 'Channel booking', 'rentbyhosting' ) : __( 'Blocked', 'rentbyhosting' ) );
			$source_label = $is_channel ? (string) ( $channel_map[ $source_id ]['label'] ?? '' ) : '';
			$by_unit[ $unit_id ][] = array(
				'check_in'      => $span['check_in'],
				'check_out'     => $span['check_out'],
				'status'        => $is_channel ? 'channel' : $span['status'],
				'label'         => $label,
				'title'         => sprintf( '%s · %s → %s', $label, $span['check_in'], $span['check_out'] ),
				'channel'       => $is_channel,
				'channel_label' => $source_label !== '' ? $source_label : ( $is_channel ? __( 'Synced channel', 'rentbyhosting' ) : '' ),
				'external_uid'  => (string) ( $span['external_uid'] ?? '' ),
				'nights'        => count( $span['nights'] ?? array() ),
				'color'         => $color,
				'url'           => '',
			);
		}

		return $by_unit;
	}

	/**
	 * Channel stays keyed by occupied night.
	 *
	 * @param array<int, array<string, mixed>> $spans Unit booking spans.
	 * @return array<string, array<string, mixed>>
	 */
	private static function channel_stays_by_date( array $spans ): array {
		$map = array();
		foreach ( $spans as $span ) {
			if ( empty( $span['channel'] ) ) {
				continue;
			}
			$cursor = strtotime( (string) $span['check_in'] . ' 12:00:00' );
			$end    = strtotime( (string) $span['check_out'] . ' 12:00:00' );
			if ( ! $cursor || ! $end ) {
				continue;
			}
			while ( $cursor < $end ) {
				$map[ date( 'Y-m-d', $cursor ) ] = $span;
				$cursor = strtotime( '+1 day', $cursor );
			}
		}
		return $map;
	}

	/**
	 * Data attributes for a synced channel stay.
	 *
	 * @param array<string, mixed> $span Channel stay.
	 * @return string
	 */
	private static function channel_data_attrs( array $span ): string {
		return sprintf(
			'data-channel="1" data-channel-source="%s" data-channel-label="%s" data-check-in="%s" data-check-out="%s" data-nights="%s" data-uid="%s"',
			esc_attr( (string) ( $span['channel_label'] ?? '' ) ),
			esc_attr( (string) ( $span['label'] ?? '' ) ),
			esc_attr( (string) ( $span['check_in'] ?? '' ) ),
			esc_attr( (string) ( $span['check_out'] ?? '' ) ),
			esc_attr( (string) ( $span['nights'] ?? '' ) ),
			esc_attr( (string) ( $span['external_uid'] ?? '' ) )
		);
	}

	/**
	 * Pixel-free bar placement inside the date grid.
	 *
	 * @param string $check_in  Exclusive checkout stay start.
	 * @param string $check_out Exclusive checkout stay end.
	 * @param string $month_start Range first day.
	 * @param int    $days        Days in the visible range.
	 * @return array{left:float,width:float}|null
	 */
	private static function bar_layout( string $check_in, string $check_out, string $month_start, int $days ): ?array {
		$start = max( strtotime( $check_in ), strtotime( $month_start ) );
		$end   = min( strtotime( $check_out ), strtotime( $month_start . ' +' . $days . ' days' ) );
		if ( $end <= $start ) {
			return null;
		}

		$day_px   = 100 / $days;
		$offset   = (int) round( ( $start - strtotime( $month_start ) ) / DAY_IN_SECONDS );
		$length   = (int) round( ( $end - $start ) / DAY_IN_SECONDS );
		$offset   = max( 0, min( $days - 1, $offset ) );
		$length   = max( 1, min( $days - $offset, $length ) );

		return array(
			'left'  => round( $offset * $day_px, 4 ),
			'width' => round( $length * $day_px, 4 ),
		);
	}
}
