<?php
/**
 * Message board.
 *
 * @package RentByHosting
 *
 * @var bool                               $logged_in Whether the viewer is logged in.
 * @var bool                               $is_admin  Whether the viewer is an administrator.
 * @var array<int, array<string, mixed>>   $threads   Visible threads.
 * @var array<string, mixed>|null          $selected  Selected thread.
 * @var array<int, array<string, mixed>>   $messages  Selected conversation.
 * @var string                             $notice    Error notice.
 * @var string                             $page_url  Messages page URL.
 * @var string                             $login_url Account login URL.
 * @var int                                $viewer_id Current user ID.
 * @var string                             $search_query Admin guest search text.
 * @var array<int, array{id:int,name:string,email:string}> $search_results Matching guests.
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Messages;
?>
<div class="rh-app rh-messages">
	<?php if ( ! $logged_in ) : ?>
		<div class="rh-messages-login">
			<p><?php esc_html_e( 'Please log in to see your messages', 'rentbyhosting' ); ?></p>
			<p><a class="rh-btn rh-btn-primary" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'rentbyhosting' ); ?></a></p>
		</div>
	<?php else : ?>
		<?php if ( '' !== $notice ) : ?>
			<div class="rh-alert"><?php echo esc_html( $notice ); ?></div>
		<?php endif; ?>
		<div class="rh-messages-board" id="rh-messages-board">
			<aside class="rh-message-sidebar" aria-label="<?php esc_attr_e( 'Message threads', 'rentbyhosting' ); ?>">
				<?php if ( $is_admin ) : ?>
					<form class="rh-message-search" method="get" action="<?php echo esc_url( $page_url ) . '#rh-messages-board'; ?>">
						<label for="rh-message-guest-search">
							<span class="screen-reader-text"><?php esc_html_e( 'Search for a user', 'rentbyhosting' ); ?></span>
							<input id="rh-message-guest-search" type="search" name="rh_guest_search" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search for a user', 'rentbyhosting' ); ?>" autocomplete="off" />
						</label>
					</form>
					<div class="rh-message-search-results" id="rh-message-search-results"<?php echo '' === $search_query ? ' hidden' : ''; ?>>
						<?php if ( '' !== $search_query && ! $search_results ) : ?>
							<p class="rh-muted rh-message-empty"><?php esc_html_e( 'No matching users or guests.', 'rentbyhosting' ); ?></p>
						<?php else : ?>
							<?php foreach ( $search_results as $guest ) : ?>
								<a class="rh-message-search-result" href="<?php echo esc_url( Messages::start_url( (int) $guest['id'] ) ) . '#rh-messages-board'; ?>">
									<span class="rh-message-thread-name"><?php echo esc_html( (string) $guest['name'] ); ?></span>
									<span class="rh-message-thread-preview"><?php echo esc_html( (string) $guest['email'] ); ?></span>
								</a>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div class="rh-message-threads" id="rh-message-thread-list"<?php echo ( $is_admin && '' !== $search_query ) ? ' hidden' : ''; ?>>
					<?php if ( ! $threads ) : ?>
						<p class="rh-muted rh-message-empty"><?php esc_html_e( 'No messages yet.', 'rentbyhosting' ); ?></p>
					<?php else : ?>
						<?php foreach ( $threads as $thread ) : ?>
							<?php
							$thread_id = (int) $thread['id'];
							$active    = $selected && (int) $selected['id'] === $thread_id;
							$classes   = 'rh-message-thread';
							if ( $active ) {
								$classes .= ' is-active';
							}
							if ( ! empty( $thread['unread'] ) ) {
								$classes .= ' is-unread';
							}
							$url = add_query_arg( 'rh_thread', $thread_id, $page_url );
							?>
							<a class="<?php echo esc_attr( $classes ); ?>" href="<?php echo esc_url( $url ) . '#rh-messages-board'; ?>">
								<span class="rh-message-thread-top">
									<span class="rh-message-thread-name"><?php echo esc_html( (string) $thread['name'] ); ?></span>
									<span class="rh-message-thread-date"><?php echo esc_html( Messages::format_date( (string) $thread['last_message_at'] ) ); ?></span>
								</span>
								<span class="rh-message-thread-preview"><?php echo esc_html( (string) ( $thread['last_preview'] ?? '' ) ); ?></span>
							</a>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<form class="rh-message-new" method="post" action="<?php echo esc_url( $page_url ) . '#rh-messages-board'; ?>">
					<input type="hidden" name="rh_message_action" value="new_thread" />
					<?php if ( $selected ) : ?>
						<input type="hidden" name="rh_thread_id" value="<?php echo (int) $selected['id']; ?>" />
						<input type="hidden" name="rh_guest_id" value="<?php echo (int) ( $selected['guest_user_id'] ?? 0 ); ?>" />
					<?php endif; ?>
					<?php wp_nonce_field( 'rh_new_thread', 'rh_new_thread_nonce' ); ?>
					<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'New Conversation', 'rentbyhosting' ); ?></button>
				</form>
			</aside>
			<section class="rh-message-conversation">
				<?php if ( ! $selected ) : ?>
					<p class="rh-muted rh-message-empty"><?php esc_html_e( 'Select a conversation.', 'rentbyhosting' ); ?></p>
				<?php else : ?>
					<header class="rh-message-header">
						<h2><?php echo esc_html( (string) $selected['name'] ); ?></h2>
					</header>
					<div class="rh-message-history" id="rh-message-history">
						<?php if ( ! $messages ) : ?>
							<p class="rh-muted"><?php esc_html_e( 'No messages yet.', 'rentbyhosting' ); ?></p>
						<?php else : ?>
							<?php
							$last_stamp = '';
							foreach ( $messages as $message ) :
								$stamp = Messages::format_datetime( (string) $message['created_at'] );
								$mine  = (int) $message['sender_user_id'] === (int) $viewer_id;
								$attachment_id = (int) ( $message['attachment_id'] ?? 0 );
								$attachment_url = $attachment_id ? (string) wp_get_attachment_url( $attachment_id ) : '';
								?>
								<?php if ( $stamp !== $last_stamp ) : ?>
									<p class="rh-message-stamp"><?php echo esc_html( $stamp ); ?></p>
									<?php $last_stamp = $stamp; ?>
								<?php endif; ?>
								<article class="rh-message<?php echo $mine ? ' is-mine' : ''; ?>">
									<?php if ( '' !== trim( (string) $message['body'] ) ) : ?>
										<p class="rh-message-body"><?php echo esc_html( (string) $message['body'] ); ?></p>
									<?php endif; ?>
									<?php if ( $attachment_url && 'image' === (string) $message['attachment_type'] ) : ?>
										<a href="<?php echo esc_url( $attachment_url ); ?>" target="_blank" rel="noopener noreferrer">
											<img src="<?php echo esc_url( $attachment_url ); ?>" alt="" />
										</a>
									<?php elseif ( $attachment_url && 'video' === (string) $message['attachment_type'] ) : ?>
										<video src="<?php echo esc_url( $attachment_url ); ?>" controls></video>
									<?php endif; ?>
									<time class="rh-message-time" datetime="<?php echo esc_attr( (string) $message['created_at'] ); ?>"><?php echo esc_html( $stamp ); ?></time>
								</article>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
					<form class="rh-message-composer" method="post" action="<?php echo esc_url( add_query_arg( 'rh_thread', (int) $selected['id'], $page_url ) ) . '#rh-messages-board'; ?>" enctype="multipart/form-data">
						<input type="hidden" name="rh_message_action" value="send" />
						<input type="hidden" name="rh_thread_id" value="<?php echo (int) $selected['id']; ?>" />
						<?php wp_nonce_field( 'rh_message', 'rh_message_nonce' ); ?>
						<label class="rh-message-plus" for="rh-message-file">
							<span aria-hidden="true">+</span>
							<span class="screen-reader-text"><?php esc_html_e( 'Add a photo or video', 'rentbyhosting' ); ?></span>
						</label>
						<input id="rh-message-file" class="rh-message-file" type="file" name="rh_message_file" accept="image/*,video/*" />
						<input class="rh-message-input" type="text" name="rh_message_body" placeholder="<?php esc_attr_e( 'Write a message ...', 'rentbyhosting' ); ?>" autocomplete="off" />
						<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'Send', 'rentbyhosting' ); ?></button>
						<span class="rh-message-file-name" id="rh-message-file-name"></span>
					</form>
				<?php endif; ?>
			</section>
		</div>
	<?php endif; ?>
</div>
