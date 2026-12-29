<?php
/**
 * Single-unit monthly calendar for rates and synced stays.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\GapOverrides;
use RentByHosting\Availability\Ledger;
use RentByHosting\Channel\Importer;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\CalendarRates;
use RentByHosting\Pricing\Engine as PricingEngine;
use RentByHosting\Settings;

/**
 * Class MonthCalendarPage
 */
class MonthCalendarPage {

	/**
	 * Handle Month Calendar feed sync and calendar price import.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_month_calendar_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_month_calendar' );
		$action  = sanitize_key( wp_unslash( $_POST['rh_month_calendar_action'] ) );
		$unit_id = (int) ( $_POST['accommodation_id'] ?? 0 );
		$month   = sanitize_text_field( wp_unslash( $_POST['month'] ?? wp_date( 'Y-m' ) ) );
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = wp_date( 'Y-m' );
		}

		if ( 'sync_all' === $action ) {
			Importer::sync_all();
			self::redirect_unit( $unit_id, $month, 'feeds_synced' );
		}

		if ( 'import' === $action ) {
			$source_id = (int) ( $_POST['source_unit_id'] ?? 0 );
			$unit      = get_post( $unit_id );
			$source    = get_post( $source_id );
			if ( $unit && CondoUnit::SLUG === $unit->post_type && $source && CondoUnit::SLUG === $source->post_type && $source_id !== $unit_id ) {
				CalendarRates::replace_from_unit( $unit_id, $source_id );
			}
			self::redirect_unit( $unit_id, $month, 'prices_imported' );
		}
	}

	/**
	 * Return to the Month Calendar for a condo unit.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $month   Visible month.
	 * @param string $updated Status flag.
	 */
	private static function redirect_unit( int $unit_id, string $month, string $updated ): void {
		wp_safe_redirect(
			admin_url(
				'admin.php?page=rentbyhosting-month-calendar&accommodation_id=' . $unit_id . '&month=' . rawurlencode( $month ) . '&rh_updated=' . rawurlencode( $updated )
			)
		);
		exit;
	}

	/**
	 * Render the single-unit month calendar.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$units = CondoUnit::all();
		$aid   = UnitMemory::resolve( $units, UnitMemory::MONTH_CALENDAR );
		$month = sanitize_text_field( wp_unslash( $_GET['month'] ?? wp_date( 'Y-m' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = wp_date( 'Y-m' );
		}

		$tz       = wp_timezone();
		$month_dt = \DateTimeImmutable::createFromFormat( 'Y-m-d', $month . '-01', $tz );
		if ( ! $month_dt ) {
			$month_dt = new \DateTimeImmutable( 'first day of this month', $tz );
			$month    = $month_dt->format( 'Y-m' );
		}

		$range_start = $month_dt->modify( '-1 month' );
		$range_end   = $month_dt->modify( '+11 months' )->modify( 'last day of this month' );
		$from        = $range_start->format( 'Y-m-d' );
		$to          = $range_end->format( 'Y-m-d' );
		$rules_to    = $range_end->modify( '+1 day' )->format( 'Y-m-d' );
		$prev        = $month_dt->modify( '-1 month' )->format( 'Y-m' );
		$next        = $month_dt->modify( '+1 month' )->format( 'Y-m' );
		$today       = wp_date( 'Y-m-d' );
		$updated     = sanitize_key( wp_unslash( $_GET['rh_updated'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$weekdays    = array(
			__( 'Sun', 'rentbyhosting' ),
			__( 'Mon', 'rentbyhosting' ),
			__( 'Tue', 'rentbyhosting' ),
			__( 'Wed', 'rentbyhosting' ),
			__( 'Thu', 'rentbyhosting' ),
			__( 'Fri', 'rentbyhosting' ),
			__( 'Sat', 'rentbyhosting' ),
		);

		$unit = null;
		foreach ( $units as $candidate ) {
			if ( (int) $candidate->ID === $aid ) {
				$unit = $candidate;
				break;
			}
		}
		if ( ! $unit && ! empty( $units ) ) {
			$unit = $units[0];
			$aid  = (int) $unit->ID;
		}

		$bookings          = $aid ? CalendarPage::bookings_for_month( array( $aid ), $from, $to ) : array();
		$spans             = $bookings[ $aid ] ?? array();
		$channel_stays     = CalendarPage::channel_stays_by_date( $spans );
		$channel_map       = Importer::color_map();
		$reservation_color = Settings::reservation_color();
		$base              = $aid ? (float) get_post_meta( $aid, '_rh_base_price', true ) : 0.0;
		$rules             = $aid ? PricingEngine::rules_for( $aid, $from, $rules_to ) : array();
		$day_prices        = $aid ? CalendarRates::map_for( $aid, $from, $to ) : array();
		$reserved_from     = $range_start->modify( '-1 day' )->format( 'Y-m-d' );
		$reserved_to       = $range_end->modify( '+1 day' )->format( 'Y-m-d' );
		$reserved          = $aid ? Ledger::range_map( $aid, $reserved_from, $reserved_to ) : array();
		$min_nights        = max( 1, (int) Settings::get( 'min_nights', 1 ) );
		$short_gaps        = self::short_gap_dates( $reserved, $from, $to, $min_nights );
		$gap_overrides     = $aid ? GapOverrides::map_for( $aid, $from, $to ) : array();
		$page_url          = admin_url( 'admin.php?page=rentbyhosting-month-calendar&accommodation_id=' . $aid );
		?>
		<div class="wrap rh-admin rh-month-calendar-page">
			<h1><?php esc_html_e( 'Month Calendar', 'rentbyhosting' ); ?></h1>
			<?php if ( 'feeds_synced' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All inbound feeds synced.', 'rentbyhosting' ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'prices_imported' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Calendar prices imported.', 'rentbyhosting' ); ?></p></div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'View one condo unit at a time. Click dates to select them individually, or hold Shift to select a range. The price on the right applies to every selected date. Prices stay in sync with the Unit Calendar screen.', 'rentbyhosting' ); ?></p>

			<h2 class="rh-month-cal-heading"><?php esc_html_e( 'Monthly Calendar', 'rentbyhosting' ); ?></h2>
			<div class="rh-month-cal-unit-row">
				<form method="get" class="rh-inline rh-month-cal-unit">
					<input type="hidden" name="page" value="rentbyhosting-month-calendar" />
					<input type="hidden" name="month" value="<?php echo esc_attr( $month ); ?>" />
					<label>
						<?php esc_html_e( 'Condo Unit', 'rentbyhosting' ); ?>
						<select name="accommodation_id" onchange="this.form.submit()">
							<?php foreach ( $units as $type ) : ?>
								<option value="<?php echo (int) $type->ID; ?>" <?php selected( $aid, $type->ID ); ?>><?php echo esc_html( $type->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</form>
				<?php if ( $aid ) : ?>
					<button type="button" class="button" id="rh-month-cal-import"><?php esc_html_e( 'Import', 'rentbyhosting' ); ?></button>
				<?php endif; ?>
			</div>

			<?php if ( ! $aid ) : ?>
				<p><?php esc_html_e( 'Add a condo unit to start using the Month Calendar.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<div class="rh-cal-toolbar">
					<a class="button rh-month-cal-prev" href="<?php echo esc_url( $page_url . '&month=' . $prev ); ?>" data-month="<?php echo esc_attr( $prev ); ?>">&larr;</a>
					<strong class="rh-cal-month"><?php echo esc_html( wp_date( 'F Y', $month_dt->getTimestamp() ) ); ?></strong>
					<a class="button rh-month-cal-next" href="<?php echo esc_url( $page_url . '&month=' . $next ); ?>" data-month="<?php echo esc_attr( $next ); ?>">&rarr;</a>
					<a class="button rh-month-cal-today" href="<?php echo esc_url( $page_url . '&month=' . wp_date( 'Y-m' ) . '&today=1' ); ?>" data-month="<?php echo esc_attr( wp_date( 'Y-m' ) ); ?>" data-date="<?php echo esc_attr( $today ); ?>"><?php esc_html_e( 'Today', 'rentbyhosting' ); ?></a>
					<form method="post" class="rh-cal-sync">
						<?php wp_nonce_field( 'rh_month_calendar' ); ?>
						<input type="hidden" name="rh_month_calendar_action" value="sync_all" />
						<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
						<input type="hidden" name="month" value="<?php echo esc_attr( $month ); ?>" />
						<button type="submit" class="button"><?php esc_html_e( 'Sync All Feeds', 'rentbyhosting' ); ?></button>
					</form>
				</div>

				<div class="rh-month-cal-layout">
					<div class="rh-month-cal-scroll" id="rh-month-calendar" data-unit="<?php echo (int) $aid; ?>" data-month="<?php echo esc_attr( $month ); ?>">
						<?php
						$cursor = $range_start;
						while ( $cursor <= $range_end ) :
							$ym         = $cursor->format( 'Y-m' );
							$month_end  = $cursor->modify( 'last day of this month' );
							$first_dow  = (int) $cursor->format( 'w' );
							?>
							<section class="rh-month-cal-month" data-month="<?php echo esc_attr( $ym ); ?>" data-label="<?php echo esc_attr( wp_date( 'F Y', $cursor->getTimestamp() ) ); ?>">
								<h2><?php echo esc_html( wp_date( 'F Y', $cursor->getTimestamp() ) ); ?></h2>
								<div class="rh-month-cal-weekdays">
									<?php foreach ( $weekdays as $weekday ) : ?>
										<span><?php echo esc_html( $weekday ); ?></span>
									<?php endforeach; ?>
								</div>
								<div class="rh-month-cal-grid">
									<?php for ( $pad = 0; $pad < $first_dow; $pad++ ) : ?>
										<div class="rh-month-day is-empty" aria-hidden="true"></div>
									<?php endfor; ?>
									<?php
									$day = $cursor;
									while ( $day <= $month_end ) :
										$date         = $day->format( 'Y-m-d' );
										$price        = (float) round( PricingEngine::price_for_night( $date, $base, $rules, $day_prices ), 0 );
										$is_reserved  = isset( $reserved[ $date ] );
										$is_short_gap = isset( $short_gaps[ $date ] );
										$is_override  = $is_short_gap && isset( $gap_overrides[ $date ] );
										$channel_stay = $channel_stays[ $date ] ?? null;
										$cls          = array( 'rh-month-day' );
										if ( $date === $today ) {
											$cls[] = 'is-today';
										}
										if ( $is_reserved ) {
											$cls[] = 'is-reserved';
										}
										if ( $is_short_gap ) {
											$cls[] = 'is-short-gap';
										}
										if ( $is_override ) {
											$cls[] = 'is-gap-override';
										}
										if ( $channel_stay ) {
											$cls[] = 'is-channel';
										}
										$bar_color = '';
										if ( $channel_stay && ! empty( $channel_stay['color'] ) ) {
											$bar_color = (string) $channel_stay['color'];
										} elseif ( $is_reserved ) {
											$bar_color = $reservation_color;
										}
										?>
										<button
											type="button"
											class="<?php echo esc_attr( implode( ' ', $cls ) ); ?>"
											data-date="<?php echo esc_attr( $date ); ?>"
											data-price="<?php echo esc_attr( (string) $price ); ?>"
											data-reserved="<?php echo $is_reserved ? '1' : '0'; ?>"
											data-short-gap="<?php echo $is_short_gap ? '1' : '0'; ?>"
											data-override="<?php echo $is_override ? '1' : '0'; ?>"
											<?php echo $channel_stay ? CalendarPage::channel_data_attrs( $channel_stay ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										>
											<span class="rh-month-dom"><?php echo (int) $day->format( 'j' ); ?></span>
											<span class="rh-month-price"><?php echo esc_html( Settings::format_money( $price, 0 ) ); ?></span>
											<?php if ( $is_override ) : ?>
												<span class="rh-month-override"><?php esc_html_e( 'Override Gap Day', 'rentbyhosting' ); ?></span>
											<?php endif; ?>
											<?php if ( $is_reserved ) : ?>
												<span class="rh-month-status"><?php esc_html_e( 'Reserved', 'rentbyhosting' ); ?></span>
											<?php endif; ?>
											<?php if ( $bar_color ) : ?>
												<span class="rh-month-feed" style="background:<?php echo esc_attr( $bar_color ); ?>"></span>
											<?php endif; ?>
										</button>
										<?php
										$day = $day->modify( '+1 day' );
									endwhile;
									?>
								</div>
							</section>
							<?php
							$cursor = $month_end->modify( '+1 day' );
						endwhile;
						?>
					</div>

					<aside class="rh-month-cal-panel">
						<h2><?php esc_html_e( 'Set price', 'rentbyhosting' ); ?></h2>
						<p class="rh-month-cal-selected"><?php esc_html_e( 'Select one or more dates on the calendar.', 'rentbyhosting' ); ?></p>
						<label>
							<?php esc_html_e( 'Price', 'rentbyhosting' ); ?>
							<input type="number" min="0" step="1" class="rh-month-cal-price rh-rate-input" />
						</label>
						<p class="rh-rate-error rh-month-cal-error" hidden></p>
						<p class="rh-month-cal-actions">
							<button type="button" class="button button-primary rh-month-cal-submit"><?php esc_html_e( 'Submit', 'rentbyhosting' ); ?></button>
							<button type="button" class="button rh-month-cal-clear"><?php esc_html_e( 'Clear', 'rentbyhosting' ); ?></button>
						</p>
						<p class="rh-month-cal-override" hidden>
							<button type="button" class="button rh-month-cal-override-toggle" aria-pressed="false"><?php esc_html_e( 'Override Gap Day', 'rentbyhosting' ); ?></button>
						</p>
					</aside>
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

				<div class="rh-rate-modal" id="rh-month-cal-import-modal" hidden>
					<div class="rh-rate-dialog" role="dialog" aria-modal="true" aria-labelledby="rh-month-cal-import-title">
						<h2 id="rh-month-cal-import-title"><?php esc_html_e( 'Import', 'rentbyhosting' ); ?></h2>
						<p><?php esc_html_e( 'Select a condo unit to copy all of its calendar prices onto the current unit. This replaces the current unit\'s calendar prices.', 'rentbyhosting' ); ?></p>
						<form method="post">
							<?php wp_nonce_field( 'rh_month_calendar' ); ?>
							<input type="hidden" name="rh_month_calendar_action" value="import" />
							<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
							<input type="hidden" name="month" value="<?php echo esc_attr( $month ); ?>" />
							<label>
								<?php esc_html_e( 'Copy from', 'rentbyhosting' ); ?>
								<select name="source_unit_id" required>
									<option value=""><?php esc_html_e( 'Select a condo unit', 'rentbyhosting' ); ?></option>
									<?php foreach ( $units as $type ) : ?>
										<?php if ( (int) $type->ID === $aid ) : ?>
											<?php continue; ?>
										<?php endif; ?>
										<option value="<?php echo (int) $type->ID; ?>"><?php echo esc_html( $type->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<div class="rh-rate-actions">
								<button type="button" class="button" id="rh-month-cal-import-cancel"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></button>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Import', 'rentbyhosting' ); ?></button>
							</div>
						</form>
					</div>
				</div>

				<div class="rh-rate-modal" id="rh-channel-modal" hidden>
					<div class="rh-rate-dialog" role="dialog" aria-modal="true" aria-labelledby="rh-channel-title">
						<h2 id="rh-channel-title"><?php esc_html_e( 'Reservation details', 'rentbyhosting' ); ?></h2>
						<dl class="rh-channel-details">
							<div>
								<dt><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></dt>
								<dd class="rh-channel-unit"><?php echo esc_html( get_the_title( $unit ) ); ?></dd>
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
	 * Save gap-day minimum-night overrides for selected Month Calendar dates.
	 */
	public static function ajax_set_override(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change gap day overrides.', 'rentbyhosting' ) ), 403 );
		}
		check_ajax_referer( 'rh_calendar_rate', 'nonce' );

		$unit_id = (int) ( $_POST['unit_id'] ?? 0 );
		$enabled = ! empty( $_POST['enabled'] );
		$posted  = isset( $_POST['dates'] ) ? (array) wp_unslash( $_POST['dates'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$dates   = array();
		foreach ( $posted as $date ) {
			$date = sanitize_text_field( (string) $date );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$dates[] = $date;
			}
		}
		$dates = array_values( array_unique( $dates ) );
		sort( $dates );

		$unit = get_post( $unit_id );
		if ( ! $unit || CondoUnit::SLUG !== $unit->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Unknown condo unit.', 'rentbyhosting' ) ), 400 );
		}
		if ( empty( $dates ) ) {
			wp_send_json_error( array( 'message' => __( 'Select one or more gap days on the calendar.', 'rentbyhosting' ) ), 400 );
		}

		$gaps  = self::short_gaps_for_unit( $unit_id, $dates[0], $dates[ count( $dates ) - 1 ] );
		$allow = array();
		foreach ( $dates as $date ) {
			if ( isset( $gaps[ $date ] ) ) {
				$allow[] = $date;
			}
		}
		if ( empty( $allow ) ) {
			wp_send_json_error( array( 'message' => __( 'Select one or more gap days on the calendar.', 'rentbyhosting' ) ), 400 );
		}

		$saved = GapOverrides::set_dates( $unit_id, $allow, $enabled );
		if ( ! $saved ) {
			wp_send_json_error( array( 'message' => __( 'Could not save the gap day override.', 'rentbyhosting' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'unit_id' => $unit_id,
				'dates'   => $allow,
				'enabled' => $enabled ? 1 : 0,
			)
		);
	}

	/**
	 * Short reservation-gap dates for a unit around a selected range.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $from    Inclusive start Y-m-d.
	 * @param string $to      Inclusive end Y-m-d.
	 * @return array<string, true>
	 */
	private static function short_gaps_for_unit( int $unit_id, string $from, string $to ): array {
		$min_nights = max( 1, (int) Settings::get( 'min_nights', 1 ) );
		$start      = \DateTimeImmutable::createFromFormat( 'Y-m-d', $from );
		$end        = \DateTimeImmutable::createFromFormat( 'Y-m-d', $to );
		if ( ! $start || ! $end ) {
			return array();
		}

		$pad           = max( 1, $min_nights );
		$range_from    = $start->modify( '-' . $pad . ' days' )->format( 'Y-m-d' );
		$range_to      = $end->modify( '+' . $pad . ' days' )->format( 'Y-m-d' );
		$reserved_from = $start->modify( '-' . ( $pad + 1 ) . ' days' )->format( 'Y-m-d' );
		$reserved_to   = $end->modify( '+' . ( $pad + 1 ) . ' days' )->format( 'Y-m-d' );
		$reserved      = Ledger::range_map( $unit_id, $reserved_from, $reserved_to );

		return self::short_gap_dates( $reserved, $range_from, $range_to, $min_nights );
	}

	/**
	 * Unreserved dates that sit between two reserved stays and are shorter than the default minimum nights.
	 *
	 * @param array<string, mixed> $reserved   Occupied stay dates, including the day before $from and the day after $to.
	 * @param string               $from       Inclusive start Y-m-d.
	 * @param string               $to         Inclusive end Y-m-d.
	 * @param int                  $min_nights Default minimum nights from Settings.
	 * @return array<string, true>
	 */
	private static function short_gap_dates( array $reserved, string $from, string $to, int $min_nights ): array {
		if ( $min_nights <= 1 ) {
			return array();
		}

		$start = \DateTimeImmutable::createFromFormat( 'Y-m-d', $from );
		$end   = \DateTimeImmutable::createFromFormat( 'Y-m-d', $to );
		if ( ! $start || ! $end || $end < $start ) {
			return array();
		}

		$gaps   = array();
		$cursor = $start->setTime( 0, 0, 0 );
		$end    = $end->setTime( 0, 0, 0 );

		while ( $cursor <= $end ) {
			if ( isset( $reserved[ $cursor->format( 'Y-m-d' ) ] ) ) {
				$cursor = $cursor->modify( '+1 day' );
				continue;
			}

			$run_start = $cursor;
			$run       = array();
			while ( $cursor <= $end && ! isset( $reserved[ $cursor->format( 'Y-m-d' ) ] ) ) {
				$run[]  = $cursor->format( 'Y-m-d' );
				$cursor = $cursor->modify( '+1 day' );
			}

			$before = $run_start->modify( '-1 day' )->format( 'Y-m-d' );
			$after  = $cursor->format( 'Y-m-d' );
			if ( isset( $reserved[ $before ] ) && isset( $reserved[ $after ] ) && count( $run ) < $min_nights ) {
				foreach ( $run as $gap_date ) {
					$gaps[ $gap_date ] = true;
				}
			}
		}

		return $gaps;
	}
}
