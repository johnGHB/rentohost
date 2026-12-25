<?php
/**
 * Contact form.
 *
 * @package RentByHosting
 *
 * @var string                              $title    Optional heading.
 * @var array<string, mixed>|null           $guest    Logged-in guest profile.
 * @var array{type:string,text:string}|null $notice   Notice.
 * @var string                              $page_url Current page URL.
 */

defined( 'ABSPATH' ) || exit;

$first = $guest ? (string) ( $guest['first_name'] ?? '' ) : '';
$last  = $guest ? (string) ( $guest['last_name'] ?? '' ) : '';
$email = $guest ? (string) ( $guest['email'] ?? '' ) : '';
?>
<div class="rh-app rh-contact">
	<?php if ( '' !== $title ) : ?>
		<h2 class="rh-heading"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<?php if ( $notice ) : ?>
		<div class="rh-alert<?php echo 'error' === $notice['type'] ? '' : ' rh-alert-ok'; ?>"><?php echo esc_html( $notice['text'] ); ?></div>
	<?php endif; ?>

	<form class="rh-comment-form rh-contact-form" method="post" action="<?php echo esc_url( $page_url ); ?>">
		<h3><?php esc_html_e( 'Send a message', 'rentbyhosting' ); ?></h3>
		<p class="rh-muted"><?php esc_html_e( 'Use this form to send a comment or message to the site admin.', 'rentbyhosting' ); ?></p>
		<input type="hidden" name="rh_contact_action" value="submit" />
		<?php wp_nonce_field( 'rh_contact', 'rh_contact_nonce' ); ?>
		<div class="rh-comment-hp" hidden aria-hidden="true">
			<label for="rh-contact-website"><?php esc_html_e( 'Website', 'rentbyhosting' ); ?></label>
			<input id="rh-contact-website" type="text" name="rh_contact_website" tabindex="-1" autocomplete="off" />
		</div>

		<div class="rh-comment-identity">
			<div class="rh-field">
				<label for="rh-contact-first"><?php esc_html_e( 'First name', 'rentbyhosting' ); ?></label>
				<input id="rh-contact-first" type="text" name="rh_contact_first" autocomplete="given-name" value="<?php echo esc_attr( $first ); ?>" required />
			</div>
			<div class="rh-field">
				<label for="rh-contact-last"><?php esc_html_e( 'Last name', 'rentbyhosting' ); ?></label>
				<input id="rh-contact-last" type="text" name="rh_contact_last" autocomplete="family-name" value="<?php echo esc_attr( $last ); ?>" required />
			</div>
		</div>

		<div class="rh-field">
			<label for="rh-contact-email"><?php esc_html_e( 'Email', 'rentbyhosting' ); ?></label>
			<input id="rh-contact-email" type="email" name="rh_contact_email" autocomplete="email" value="<?php echo esc_attr( $email ); ?>" required />
		</div>

		<div class="rh-field">
			<label for="rh-contact-message"><?php esc_html_e( 'Comment or message', 'rentbyhosting' ); ?></label>
			<textarea id="rh-contact-message" name="rh_contact_message" rows="6" required></textarea>
		</div>

		<div class="rh-actions">
			<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Submit', 'rentbyhosting' ); ?></button>
		</div>
	</form>
</div>
