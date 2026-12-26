<?php
/**
 * Create-post form and published posts.
 *
 * @package RentByHosting
 *
 * @var string                           $title       Optional heading.
 * @var string                           $category    Locked category slug.
 * @var array<string, mixed>|null        $guest       Logged-in guest profile.
 * @var array{type:string,text:string}|null $notice   Notice.
 * @var array<int, string>               $categories  Category choices.
 * @var array<int, array<string, mixed>> $posts       Published posts.
 * @var string                           $page_url    Current page URL.
 * @var bool                             $can_publish Whether the user can publish immediately.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="rh-app rh-posts">
	<?php if ( '' !== $title ) : ?>
		<h2 class="rh-heading"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<?php if ( $notice ) : ?>
		<div class="rh-alert<?php echo 'error' === $notice['type'] ? '' : ' rh-alert-ok'; ?>"><?php echo esc_html( $notice['text'] ); ?></div>
	<?php endif; ?>

	<form class="rh-comment-form rh-post-form" method="post" action="<?php echo esc_url( $page_url ); ?>">
		<h3><?php esc_html_e( 'Add a post', 'rentbyhosting' ); ?></h3>
		<p class="rh-muted">
			<?php
			echo esc_html(
				$can_publish
					? __( 'Published posts appear on this site and in the WordPress Posts list.', 'rentbyhosting' )
					: __( 'Submitted posts are saved as pending in the WordPress Posts list until an administrator publishes them.', 'rentbyhosting' )
			);
			?>
		</p>
		<input type="hidden" name="rh_post_action" value="submit" />
		<?php wp_nonce_field( 'rh_post', 'rh_post_nonce' ); ?>
		<div class="rh-comment-hp" hidden aria-hidden="true">
			<label for="rh-post-website"><?php esc_html_e( 'Website', 'rentbyhosting' ); ?></label>
			<input id="rh-post-website" type="text" name="rh_post_website" tabindex="-1" autocomplete="off" />
		</div>

		<?php if ( $guest ) : ?>
			<p class="rh-muted"><?php echo esc_html( sprintf( /* translators: %s: guest display name */ __( 'Posting as %s', 'rentbyhosting' ), (string) $guest['name'] ) ); ?></p>
		<?php else : ?>
			<div class="rh-comment-identity">
				<div class="rh-field">
					<label for="rh-post-name"><?php esc_html_e( 'Name', 'rentbyhosting' ); ?></label>
					<input id="rh-post-name" type="text" name="rh_post_name" autocomplete="name" required />
				</div>
				<div class="rh-field">
					<label for="rh-post-email"><?php esc_html_e( 'Email', 'rentbyhosting' ); ?></label>
					<input id="rh-post-email" type="email" name="rh_post_email" autocomplete="email" required />
				</div>
			</div>
		<?php endif; ?>

		<div class="rh-field">
			<label for="rh-post-title"><?php esc_html_e( 'Title', 'rentbyhosting' ); ?></label>
			<input id="rh-post-title" type="text" name="rh_post_title" required />
		</div>

		<?php if ( $categories ) : ?>
			<div class="rh-field">
				<label for="rh-post-category"><?php esc_html_e( 'Category', 'rentbyhosting' ); ?></label>
				<select id="rh-post-category" name="rh_post_category">
					<?php foreach ( $categories as $id => $label ) : ?>
						<option value="<?php echo (int) $id; ?>" <?php selected( $category, sanitize_title( $label ) ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<div class="rh-field">
			<label for="rh-post-content"><?php esc_html_e( 'Content', 'rentbyhosting' ); ?></label>
			<textarea id="rh-post-content" name="rh_post_content" rows="7" required></textarea>
		</div>

		<div class="rh-actions">
			<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Submit post', 'rentbyhosting' ); ?></button>
		</div>
	</form>

	<div class="rh-comments-list">
		<h3><?php esc_html_e( 'Published posts', 'rentbyhosting' ); ?></h3>
		<?php include RENTBYHOSTING_PATH . 'templates/post-list.php'; ?>
	</div>
</div>
