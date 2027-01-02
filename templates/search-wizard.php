<?php
/**
 * Search / checkout wizard shell.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
$tomorrow = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' );
$condo_id = is_singular( \RentByHosting\PostTypes\CondoUnit::SLUG ) ? (int) get_the_ID() : 0;
$limits   = $condo_id ? \RentByHosting\PostTypes\CondoUnit::occupancy_limits( $condo_id ) : array();
$max_nights = max( 0, (int) \RentByHosting\Settings::get( 'max_nights', 180 ) );
$max_date   = \RentByHosting\Settings::max_reservation_date();
$min_nights = $condo_id ? \RentByHosting\PostTypes\CondoUnit::min_nights( $condo_id ) : max( 1, (int) \RentByHosting\Settings::get( 'min_nights', 1 ) );
$calendar_units = array();
$gap_overrides  = array();
if ( $condo_id ) {
	$calendar_units[] = array(
		'id'    => $condo_id,
		'title' => \RentByHosting\PostTypes\CondoUnit::title_line( $condo_id ),
	);
	$gap_overrides[ $condo_id ] = \RentByHosting\Availability\GapOverrides::dates_for( $condo_id );
} else {
	foreach ( \RentByHosting\PostTypes\CondoUnit::query_published() as $unit ) {
		if ( ! \RentByHosting\PostTypes\CondoUnit::is_active( (int) $unit->ID ) ) {
			continue;
		}
		$calendar_units[] = array(
			'id'    => (int) $unit->ID,
			'title' => \RentByHosting\PostTypes\CondoUnit::title_line( (int) $unit->ID ),
		);
		$gap_overrides[ (int) $unit->ID ] = \RentByHosting\Availability\GapOverrides::dates_for( (int) $unit->ID );
	}
}
?>
<div class="rh-app" data-rh-wizard="search" data-condo-id="<?php echo (int) $condo_id; ?>" data-min-nights="<?php echo (int) $min_nights; ?>" data-max-nights="<?php echo (int) $max_nights; ?>" data-max-date="<?php echo esc_attr( $max_date ); ?>" data-gap-overrides="<?php echo esc_attr( wp_json_encode( $gap_overrides ) ); ?>"<?php echo $condo_id ? ' data-max-adults="' . (int) $limits['adults'] . '" data-max-children="' . (int) $limits['children'] . '" data-max-guests="' . (int) $limits['guests'] . '"' : ''; ?>>
	<form class="rh-search-form" novalidate>
		<div class="rh-field">
			<label for="rh-check-in"><?php esc_html_e( 'Check-in', 'rentbyhosting' ); ?></label>
			<input id="rh-check-in" type="date" name="check_in" required min="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $max_date ); ?>" value="<?php echo esc_attr( $today ); ?>" />
		</div>
		<div class="rh-field">
			<label for="rh-check-out"><?php esc_html_e( 'Check-out', 'rentbyhosting' ); ?></label>
			<input id="rh-check-out" type="date" name="check_out" required min="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $max_date ); ?>" value="<?php echo esc_attr( $tomorrow ); ?>" />
		</div>
		<div class="rh-field">
			<label for="rh-adults"><?php esc_html_e( 'Adults', 'rentbyhosting' ); ?></label>
			<input id="rh-adults" type="number" name="adults" min="1" max="20" step="1" value="2" />
		</div>
		<div class="rh-field">
			<label for="rh-children"><?php esc_html_e( 'Children', 'rentbyhosting' ); ?></label>
			<input id="rh-children" type="number" name="children" min="0" max="20" step="1" value="0" />
		</div>
		<?php if ( $calendar_units ) : ?>
			<div class="rh-availability-cals" data-rh-availability>
				<?php foreach ( $calendar_units as $calendar_unit ) : ?>
					<div class="rh-availability-cal" data-condo-id="<?php echo (int) $calendar_unit['id']; ?>" data-title="<?php echo esc_attr( $calendar_unit['title'] ); ?>"></div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<div class="rh-field rh-field-submit">
			<button type="submit" class="rh-btn rh-btn-primary"><?php echo $condo_id ? esc_html__( 'Check Availability', 'rentbyhosting' ) : esc_html__( 'Search condo units', 'rentbyhosting' ); ?></button>
		</div>
		<div class="rh-alert rh-search-alert" hidden></div>
	</form>
	<div class="rh-results" hidden></div>
	<div class="rh-checkout" hidden></div>
</div>
