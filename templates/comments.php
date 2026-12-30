<?php
/**
 * Guest comment form and approved comments.
 *
 * @package RentByHosting
 *
 * @var int                              $unit_id  Locked condo unit ID.
 * @var string                           $title    Optional heading.
 * @var array<int, string>               $units    Condo unit choices.
 * @var array<string, mixed>|null        $guest    Logged-in guest profile.
 * @var array{type:string,text:string}|null $notice Notice.
 * @var array<int, array<string, mixed>> $reviews  Approved comments.
 * @var array<string, string>            $filters  Condo units for the review filter.
 * @var int                              $limit    Number of reviews shown at once, or 0 for all.
 * @var string                           $page_url Current page URL.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="rh-app rh-comments">
	<?php if ( '' !== $title ) : ?>
		<h2 class="rh-heading"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<?php if ( $notice ) : ?>
		<div class="rh-alert<?php echo 'error' === $notice['type'] ? '' : ' rh-alert-ok'; ?>"><?php echo esc_html( $notice['text'] ); ?></div>
	<?php endif; ?>

	<form class="rh-comment-form" method="post" action="<?php echo esc_url( $page_url ); ?>">
		<h3><?php esc_html_e( 'Add a Review', 'rentbyhosting' ); ?></h3>
		<p class="rh-muted"><?php esc_html_e( 'Please keep your comments focused on your short term rental experience.', 'rentbyhosting' ); ?></p>
		<input type="hidden" name="rh_comment_action" value="submit" />
		<?php wp_nonce_field( 'rh_comment', 'rh_comment_nonce' ); ?>
		<div class="rh-comment-hp" hidden aria-hidden="true">
			<label for="rh-comment-website"><?php esc_html_e( 'Website', 'rentbyhosting' ); ?></label>
			<input id="rh-comment-website" type="text" name="rh_comment_website" tabindex="-1" autocomplete="off" />
		</div>

		<?php if ( $units ) : ?>
			<div class="rh-field">
				<label for="rh-unit-id"><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></label>
				<?php if ( $unit_id && isset( $units[ $unit_id ] ) ) : ?>
					<input type="hidden" name="rh_unit_id" value="<?php echo (int) $unit_id; ?>" />
					<input id="rh-unit-id" type="text" value="<?php echo esc_attr( $units[ $unit_id ] ); ?>" readonly />
				<?php else : ?>
					<select id="rh-unit-id" name="rh_unit_id" required>
						<option value=""><?php esc_html_e( 'Select a condo unit', 'rentbyhosting' ); ?></option>
						<?php foreach ( $units as $id => $label ) : ?>
							<option value="<?php echo (int) $id; ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $guest ) : ?>
			<p class="rh-muted"><?php echo esc_html( sprintf( /* translators: %s: guest display name */ __( 'Commenting as %s', 'rentbyhosting' ), (string) $guest['name'] ) ); ?></p>
		<?php else : ?>
			<div class="rh-comment-identity">
				<div class="rh-field">
					<label for="rh-comment-name"><?php esc_html_e( 'Name', 'rentbyhosting' ); ?></label>
					<input id="rh-comment-name" type="text" name="rh_comment_name" autocomplete="name" required />
				</div>
				<div class="rh-field">
					<label for="rh-comment-email"><?php esc_html_e( 'Email', 'rentbyhosting' ); ?></label>
					<input id="rh-comment-email" type="email" name="rh_comment_email" autocomplete="email" required />
				</div>
			</div>
		<?php endif; ?>

		<div class="rh-field">
			<label for="rh-comment-rating"><?php esc_html_e( 'Rating', 'rentbyhosting' ); ?></label>
			<select id="rh-comment-rating" name="rh_comment_rating">
				<option value="0"><?php esc_html_e( 'No rating', 'rentbyhosting' ); ?></option>
				<option value="5"><?php esc_html_e( '5 stars', 'rentbyhosting' ); ?></option>
				<option value="4"><?php esc_html_e( '4 stars', 'rentbyhosting' ); ?></option>
				<option value="3"><?php esc_html_e( '3 stars', 'rentbyhosting' ); ?></option>
				<option value="2"><?php esc_html_e( '2 stars', 'rentbyhosting' ); ?></option>
				<option value="1"><?php esc_html_e( '1 star', 'rentbyhosting' ); ?></option>
			</select>
		</div>

		<div class="rh-field">
			<label for="rh-comment-content"><?php esc_html_e( 'Review', 'rentbyhosting' ); ?></label>
			<textarea id="rh-comment-content" name="rh_comment_content" rows="5" required></textarea>
		</div>

		<div class="rh-actions">
			<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Post Review', 'rentbyhosting' ); ?></button>
		</div>
	</form>

	<?php if ( $filters ) : ?>
		<div class="rh-comments-list" data-rh-review-limit="<?php echo (int) $limit; ?>">
			<div class="rh-reviews-head">
				<h3><?php esc_html_e( 'Guest Reviews', 'rentbyhosting' ); ?></h3>
				<select class="rh-review-filter" aria-label="<?php esc_attr_e( 'Filter reviews by condo unit', 'rentbyhosting' ); ?>">
					<option value="" selected><?php esc_html_e( 'All Condo Units', 'rentbyhosting' ); ?></option>
					<?php foreach ( $filters as $key => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php include RENTBYHOSTING_PATH . 'templates/review-list.php'; ?>
			<p class="rh-muted rh-review-filter-empty" role="status" hidden><?php esc_html_e( 'No reviews for this condo unit yet.', 'rentbyhosting' ); ?></p>
		</div>
	<?php else : ?>
		<div class="rh-comments-list">
			<h3><?php esc_html_e( 'Guest Reviews', 'rentbyhosting' ); ?></h3>
			<?php include RENTBYHOSTING_PATH . 'templates/review-list.php'; ?>
		</div>
	<?php endif; ?>
</div>
