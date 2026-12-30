<?php
/**
 * Guest account login and dashboard.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Cancellation;
use RentByHosting\Frontend\Accounts;
use RentByHosting\Settings;

$notice   = Accounts::notice();
$page_url = is_singular() ? (string) get_permalink() : home_url( '/' );
?>
<div class="rh-app rh-account">
	<?php if ( $notice ) : ?>
		<div class="rh-alert<?php echo 'error' === $notice['type'] ? '' : ' rh-alert-ok'; ?>"><?php echo esc_html( $notice['text'] ); ?></div>
	<?php else : ?>
		<div class="rh-alert" hidden></div>
	<?php endif; ?>

	<?php if ( is_user_logged_in() ) : ?>
		<?php
		$user         = wp_get_current_user();
		$reservations = Accounts::reservations_for_user( $user );
		?>
		<div class="rh-account-head">
			<div>
				<h2 class="rh-heading"><?php esc_html_e( 'My account', 'rentbyhosting' ); ?></h2>
				<p class="rh-muted"><?php echo esc_html( sprintf( /* translators: %s: guest display name */ __( 'Signed in as %s', 'rentbyhosting' ), $user->display_name ) ); ?></p>
			</div>
			<form method="post" action="<?php echo esc_url( $page_url ); ?>">
				<input type="hidden" name="rh_account_action" value="logout" />
				<?php wp_nonce_field( 'rh_account', 'rh_account_nonce' ); ?>
				<button type="submit" class="rh-btn rh-btn-ghost"><?php esc_html_e( 'Log out', 'rentbyhosting' ); ?></button>
			</form>
		</div>

		<div class="rh-account-card">
			<h3><?php esc_html_e( 'Account details', 'rentbyhosting' ); ?></h3>
			<p><?php echo esc_html( $user->display_name ); ?><br /><?php echo esc_html( $user->user_email ); ?></p>
		</div>

		<div class="rh-account-card">
			<h3><?php esc_html_e( 'Reservations', 'rentbyhosting' ); ?></h3>
			<?php if ( empty( $reservations ) ) : ?>
				<p class="rh-muted"><?php esc_html_e( 'You have no reservations yet.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<ul class="rh-stay-list">
					<?php foreach ( $reservations as $row ) : ?>
						<?php
						$cancellable = Cancellation::is_cancellable( $row );
						$quote       = $cancellable ? Cancellation::quote( $row ) : null;
						$pending     = 'pending' === (string) $row['status'];
						$in_review   = \RentByHosting\Booking\Engine::in_payment_review( $row );
						$venmo_sent  = \RentByHosting\Payments\Venmo::is_reported( $row );
						$reopened    = \RentByHosting\Booking\Engine::is_reopened( $row );
						if ( $in_review || $venmo_sent || $reopened ) {
							$pending = false;
						}
						?>
						<li>
							<strong><?php echo esc_html( $row['code'] ); ?></strong>
							<span><?php echo esc_html( $row['accommodation_title'] ); ?></span>
							<span><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] ); ?></span>
							<span><?php echo esc_html( ucfirst( (string) $row['status'] ) ); ?></span>
							<span><?php echo esc_html( Settings::format_money( (float) $row['grand_total'] ) ); ?></span>
							<?php if ( $in_review ) : ?>
								<span class="rh-stay-refund rh-muted"><?php esc_html_e( 'We received your payment and are reviewing this reservation.', 'rentbyhosting' ); ?></span>
							<?php elseif ( $reopened ) : ?>
								<span class="rh-stay-refund rh-muted"><?php esc_html_e( 'We are reviewing this reservation.', 'rentbyhosting' ); ?></span>
							<?php elseif ( $venmo_sent ) : ?>
								<span class="rh-stay-refund rh-muted"><?php esc_html_e( 'We are verifying your Venmo payment.', 'rentbyhosting' ); ?></span>
							<?php elseif ( \RentByHosting\Payments\Venmo::is_waiting( $row ) && ! empty( $row['venmo_deadline'] ) ) : ?>
								<span class="rh-stay-refund rh-muted">
									<?php echo esc_html( sprintf( /* translators: %s: payment deadline */ __( 'Report your Venmo payment by %s.', 'rentbyhosting' ), \RentByHosting\Payments\Venmo::format_time( (string) $row['venmo_deadline'] ) ) . ' ' ); ?>
									<a href="<?php echo esc_url( \RentByHosting\Payments\Venmo::handoff_url( $row ) ); ?>"><?php esc_html_e( 'Open Venmo payment page', 'rentbyhosting' ); ?></a>
								</span>
							<?php endif; ?>
							<?php if ( 'cancelled' === $row['status'] && Cancellation::is_payment_cancel( $row ) ) : ?>
								<span class="rh-stay-refund rh-muted"><?php esc_html_e( 'Payment cancelled', 'rentbyhosting' ); ?></span>
							<?php elseif ( 'cancelled' === $row['status'] ) : ?>
								<span class="rh-stay-refund">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: percent, 2: refund amount */
											__( 'Return %1$s%% · %2$s', 'rentbyhosting' ),
											rtrim( rtrim( number_format_i18n( (float) $row['cancel_percent'], 2 ), '0' ), '.' ),
											Settings::format_money( (float) $row['cancel_refund'] )
										)
									);
									?>
								</span>
							<?php elseif ( in_array( (string) $row['status'], array( 'pending', 'confirmed' ), true ) && Cancellation::is_post_check_in( $row, new \DateTimeImmutable( 'now', wp_timezone() ) ) ) : ?>
								<span class="rh-stay-refund rh-muted"><?php esc_html_e( 'After check-in, only an administrator can cancel this reservation.', 'rentbyhosting' ); ?></span>
								<?php if ( $pending ) : ?>
									<div class="rh-stay-cancel">
										<div class="rh-stay-actions">
											<button type="button" class="rh-btn rh-btn-primary rh-account-pay" data-code="<?php echo esc_attr( (string) $row['code'] ); ?>"><?php esc_html_e( 'Pay Now', 'rentbyhosting' ); ?></button>
										</div>
									</div>
								<?php endif; ?>
							<?php elseif ( $pending || ( $cancellable && $quote ) ) : ?>
								<div class="rh-stay-cancel">
									<?php if ( $cancellable && $quote ) : ?>
										<p class="rh-muted">
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: percent, 2: refund amount */
													__( 'Cancel now to return %1$s%% (%2$s).', 'rentbyhosting' ),
													rtrim( rtrim( number_format_i18n( (float) $quote['percent'], 2 ), '0' ), '.' ),
													Settings::format_money( (float) $quote['refund'] )
												)
											);
											?>
										</p>
									<?php endif; ?>
									<div class="rh-stay-actions">
										<?php if ( $pending ) : ?>
											<button type="button" class="rh-btn rh-btn-primary rh-account-pay" data-code="<?php echo esc_attr( (string) $row['code'] ); ?>"><?php esc_html_e( 'Pay Now', 'rentbyhosting' ); ?></button>
										<?php endif; ?>
										<?php if ( $cancellable && $quote ) : ?>
											<form method="post" action="<?php echo esc_url( $page_url ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Cancel this reservation?', 'rentbyhosting' ) ); ?>');">
												<input type="hidden" name="rh_account_action" value="cancel" />
												<input type="hidden" name="reservation_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
												<?php wp_nonce_field( 'rh_account', 'rh_account_nonce' ); ?>
												<button type="submit" class="rh-btn rh-btn-ghost"><?php esc_html_e( 'Cancel reservation', 'rentbyhosting' ); ?></button>
											</form>
										<?php endif; ?>
									</div>
								</div>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<div class="rh-checkout rh-account-checkout" hidden></div>
	<?php else : ?>
		<h2 class="rh-heading"><?php esc_html_e( 'My account', 'rentbyhosting' ); ?></h2>
		<p class="rh-muted"><?php esc_html_e( 'Log in to see your reservations, or create an account.', 'rentbyhosting' ); ?></p>

		<div class="rh-account-grid">
			<form class="rh-account-form" method="post" action="<?php echo esc_url( $page_url ); ?>">
				<h3><?php esc_html_e( 'Log in', 'rentbyhosting' ); ?></h3>
				<input type="hidden" name="rh_account_action" value="login" />
				<?php wp_nonce_field( 'rh_account', 'rh_account_nonce' ); ?>
				<div class="rh-field">
					<label for="rh-login"><?php esc_html_e( 'Email or username', 'rentbyhosting' ); ?></label>
					<input id="rh-login" type="text" name="rh_login" autocomplete="username" required />
				</div>
				<div class="rh-field">
					<label for="rh-password"><?php esc_html_e( 'Password', 'rentbyhosting' ); ?></label>
					<input id="rh-password" type="password" name="rh_password" autocomplete="current-password" required />
				</div>
				<label class="rh-remember">
					<input type="checkbox" name="rh_remember" value="1" />
					<?php esc_html_e( 'Remember me', 'rentbyhosting' ); ?>
				</label>
				<div class="rh-actions">
					<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Log in', 'rentbyhosting' ); ?></button>
					<a class="rh-btn rh-btn-ghost" href="<?php echo esc_url( wp_lostpassword_url( $page_url ) ); ?>"><?php esc_html_e( 'Lost password', 'rentbyhosting' ); ?></a>
				</div>
			</form>

			<form class="rh-account-form" method="post" action="<?php echo esc_url( $page_url ); ?>">
				<h3><?php esc_html_e( 'Create account', 'rentbyhosting' ); ?></h3>
				<input type="hidden" name="rh_account_action" value="register" />
				<?php wp_nonce_field( 'rh_account', 'rh_account_nonce' ); ?>
				<div class="rh-field">
					<label for="rh-first-name"><?php esc_html_e( 'First name', 'rentbyhosting' ); ?></label>
					<input id="rh-first-name" type="text" name="rh_first_name" autocomplete="given-name" required />
				</div>
				<div class="rh-field">
					<label for="rh-last-name"><?php esc_html_e( 'Last name', 'rentbyhosting' ); ?></label>
					<input id="rh-last-name" type="text" name="rh_last_name" autocomplete="family-name" required />
				</div>
				<div class="rh-field">
					<label for="rh-email"><?php esc_html_e( 'Email', 'rentbyhosting' ); ?></label>
					<input id="rh-email" type="email" name="rh_email" autocomplete="email" required />
				</div>
				<div class="rh-field">
					<label for="rh-new-password"><?php esc_html_e( 'Password', 'rentbyhosting' ); ?></label>
					<input id="rh-new-password" type="password" name="rh_password" autocomplete="new-password" minlength="8" required />
				</div>
				<div class="rh-field">
					<label for="rh-password-confirm"><?php esc_html_e( 'Confirm password', 'rentbyhosting' ); ?></label>
					<input id="rh-password-confirm" type="password" name="rh_password_confirm" autocomplete="new-password" minlength="8" required />
				</div>
				<div class="rh-actions">
					<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Create account', 'rentbyhosting' ); ?></button>
				</div>
			</form>
		</div>
	<?php endif; ?>
</div>
