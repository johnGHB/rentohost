<?php
/**
 * Search / checkout wizard shell.
 *
 * @package RentoHost
 */

defined( 'ABSPATH' ) || exit;

$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
$tomorrow = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' );
?>
<div class="rh-app" data-rh-wizard="search">
	<form class="rh-search-form" novalidate>
		<div class="rh-field">
			<label for="rh-check-in"><?php esc_html_e( 'Check-in', 'rentohost' ); ?></label>
			<input id="rh-check-in" type="date" name="check_in" required min="<?php echo esc_attr( $today ); ?>" value="<?php echo esc_attr( $today ); ?>" />
		</div>
		<div class="rh-field">
			<label for="rh-check-out"><?php esc_html_e( 'Check-out', 'rentohost' ); ?></label>
			<input id="rh-check-out" type="date" name="check_out" required min="<?php echo esc_attr( $tomorrow ); ?>" value="<?php echo esc_attr( $tomorrow ); ?>" />
		</div>
		<div class="rh-field">
			<label for="rh-adults"><?php esc_html_e( 'Adults', 'rentohost' ); ?></label>
			<input id="rh-adults" type="number" name="adults" min="1" max="20" value="2" />
		</div>
		<div class="rh-field">
			<label for="rh-children"><?php esc_html_e( 'Children', 'rentohost' ); ?></label>
			<input id="rh-children" type="number" name="children" min="0" max="20" value="0" />
		</div>
		<div class="rh-field rh-field-submit">
			<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Search rooms', 'rentohost' ); ?></button>
		</div>
	</form>
	<div class="rh-alert" hidden></div>
	<div class="rh-results" hidden></div>
	<div class="rh-checkout" hidden></div>
</div>
