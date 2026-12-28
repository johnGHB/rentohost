<?php
/**
 * Message thread and conversation storage.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Messages;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;

/**
 * Class Store
 */
class Store {

	/**
	 * Threads visible to the current viewer, newest first.
	 *
	 * @param int  $user_id  Viewer user ID.
	 * @param bool $is_admin Whether the viewer can see every guest thread.
	 * @return array<int, array<string, mixed>>
	 */
	public static function threads( int $user_id, bool $is_admin ): array {
		global $wpdb;

		$table = Schema::table( 'message_threads' );
		if ( $is_admin ) {
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY last_message_at DESC, id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE guest_user_id = %d ORDER BY last_message_at DESC, id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id
				),
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One thread.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<string, mixed>|null
	 */
	public static function thread( int $thread_id ): ?array {
		global $wpdb;

		if ( $thread_id <= 0 ) {
			return null;
		}

		$table = Schema::table( 'message_threads' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $thread_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Latest thread for a guest, creating one when the guest has none.
	 *
	 * @param int    $user_id Guest user ID.
	 * @param string $name    Guest display name.
	 * @return array<string, mixed>|null
	 */
	public static function ensure_guest_thread( int $user_id, string $name ): ?array {
		$thread = self::latest_guest_thread( $user_id );
		if ( $thread ) {
			return $thread;
		}
		return self::create_guest_thread( $user_id, $name );
	}

	/**
	 * Start a new thread for a guest.
	 *
	 * @param int    $user_id Guest user ID.
	 * @param string $name    Guest display name.
	 * @return array<string, mixed>|null
	 */
	public static function create_guest_thread( int $user_id, string $name ): ?array {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return null;
		}

		$now = current_time( 'mysql' );
		$wpdb->insert(
			Schema::table( 'message_threads' ),
			array(
				'guest_user_id'   => $user_id,
				'guest_name'      => $name,
				'last_message_at' => $now,
				'last_preview'    => '',
				'last_sender'     => '',
				'created_at'      => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return self::thread( (int) $wpdb->insert_id );
	}

	/**
	 * Newest thread for a guest.
	 *
	 * @param int $user_id Guest user ID.
	 * @return array<string, mixed>|null
	 */
	public static function latest_guest_thread( int $user_id ): ?array {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return null;
		}

		$table = Schema::table( 'message_threads' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE guest_user_id = %d ORDER BY last_message_at DESC, id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Newest blank thread for a guest, if one exists.
	 *
	 * @param int $user_id Guest user ID.
	 * @return array<string, mixed>|null
	 */
	public static function latest_empty_guest_thread( int $user_id ): ?array {
		foreach ( self::threads( $user_id, false ) as $thread ) {
			if ( self::thread_is_empty( (int) ( $thread['id'] ?? 0 ) ) ) {
				return $thread;
			}
		}
		return null;
	}

	/**
	 * Delete every guest thread, its messages, and message attachments.
	 *
	 * @param int $user_id Guest user ID.
	 */
	public static function delete_guest_conversation( int $user_id ): void {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return;
		}

		$table = Schema::table( 'message_threads' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE guest_user_id = %d", $user_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			self::delete_thread( (int) ( $row['id'] ?? 0 ) );
		}
	}

	/**
	 * Delete one thread, its messages, and message attachments.
	 *
	 * @param int $thread_id Thread ID.
	 */
	public static function delete_thread( int $thread_id ): void {
		global $wpdb;

		if ( $thread_id <= 0 ) {
			return;
		}

		foreach ( self::messages( $thread_id ) as $message ) {
			$attachment_id = (int) ( $message['attachment_id'] ?? 0 );
			if ( $attachment_id > 0 && function_exists( 'wp_delete_attachment' ) ) {
				wp_delete_attachment( $attachment_id, true );
			}
		}
		$wpdb->delete( Schema::table( 'messages' ), array( 'thread_id' => $thread_id ), array( '%d' ) );
		$wpdb->delete( Schema::table( 'message_threads' ), array( 'id' => $thread_id ), array( '%d' ) );
	}

	/**
	 * Whether a thread has no saved conversation.
	 *
	 * @param int $thread_id Thread ID.
	 */
	public static function thread_is_empty( int $thread_id ): bool {
		return $thread_id > 0 && ! self::messages( $thread_id );
	}

	/**
	 * Delete blank threads. Pass a guest ID to limit the cleanup to that guest.
	 *
	 * @param int $guest_user_id Guest user ID, or 0 for every empty thread.
	 */
	public static function delete_empty_threads( int $guest_user_id = 0 ): void {
		global $wpdb;

		$table = Schema::table( 'message_threads' );
		if ( $guest_user_id > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE guest_user_id = %d", $guest_user_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$thread_id = (int) ( $row['id'] ?? 0 );
			if ( self::thread_is_empty( $thread_id ) ) {
				self::delete_thread( $thread_id );
			}
		}
	}

	/**
	 * Delete every thread started before the cutoff, for every user.
	 *
	 * @param string $cutoff MySQL datetime.
	 */
	public static function delete_threads_before( string $cutoff ): void {
		global $wpdb;

		$cutoff = trim( $cutoff );
		if ( '' === $cutoff ) {
			return;
		}

		$table = Schema::table( 'message_threads' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE created_at < %s", $cutoff ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			self::delete_thread( (int) ( $row['id'] ?? 0 ) );
		}
	}

	/**
	 * Messages in a thread, oldest first.
	 *
	 * @param int $thread_id Thread ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function messages( int $thread_id ): array {
		global $wpdb;

		if ( $thread_id <= 0 ) {
			return array();
		}

		$table = Schema::table( 'messages' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE thread_id = %d ORDER BY created_at ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$thread_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Save a conversation message and refresh the thread preview.
	 *
	 * @param int    $thread_id       Thread ID.
	 * @param int    $sender_user_id  Sender user ID.
	 * @param string $sender_role     guest or admin.
	 * @param string $body            Message text.
	 * @param int    $attachment_id   Attachment ID.
	 * @param string $attachment_type image or video.
	 * @return int Message ID.
	 */
	public static function add_message( int $thread_id, int $sender_user_id, string $sender_role, string $body, int $attachment_id = 0, string $attachment_type = '' ): int {
		global $wpdb;

		$now = current_time( 'mysql' );
		$wpdb->insert(
			Schema::table( 'messages' ),
			array(
				'thread_id'       => $thread_id,
				'sender_user_id'  => $sender_user_id,
				'sender_role'     => $sender_role,
				'body'            => $body,
				'attachment_id'   => $attachment_id,
				'attachment_type' => $attachment_type,
				'created_at'      => $now,
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		$message_id = (int) $wpdb->insert_id;
		if ( $message_id <= 0 ) {
			return 0;
		}

		$preview = self::preview( $body, $attachment_type );
		$read    = 'admin' === $sender_role ? array( 'admin_read_at' => $now ) : array( 'guest_read_at' => $now );
		$wpdb->update(
			Schema::table( 'message_threads' ),
			array_merge(
				array(
					'last_message_at' => $now,
					'last_preview'    => $preview,
					'last_sender'     => $sender_role,
				),
				$read
			),
			array( 'id' => $thread_id ),
			null,
			array( '%d' )
		);

		return $message_id;
	}

	/**
	 * Mark a thread read for the viewer.
	 *
	 * @param int  $thread_id Thread ID.
	 * @param bool $is_admin  Whether the viewer is an administrator.
	 */
	public static function mark_read( int $thread_id, bool $is_admin ): void {
		global $wpdb;

		if ( $thread_id <= 0 ) {
			return;
		}

		$column = $is_admin ? 'admin_read_at' : 'guest_read_at';
		$wpdb->update(
			Schema::table( 'message_threads' ),
			array( $column => current_time( 'mysql' ) ),
			array( 'id' => $thread_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Whether the viewer has any unread conversation.
	 *
	 * @param int  $user_id  Viewer user ID.
	 * @param bool $is_admin Whether the viewer is an administrator.
	 */
	public static function has_unread( int $user_id, bool $is_admin ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		foreach ( self::threads( $user_id, $is_admin ) as $thread ) {
			if ( self::is_unread( $thread, $is_admin ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the viewer has not opened the latest message from the other party.
	 *
	 * @param array<string, mixed> $thread   Thread row.
	 * @param bool                 $is_admin Whether the viewer is an administrator.
	 */
	public static function is_unread( array $thread, bool $is_admin ): bool {
		$sender = (string) ( $thread['last_sender'] ?? '' );
		if ( '' === $sender ) {
			return false;
		}
		if ( $is_admin && 'guest' !== $sender ) {
			return false;
		}
		if ( ! $is_admin && 'admin' !== $sender ) {
			return false;
		}

		$read_at = (string) ( $is_admin ? ( $thread['admin_read_at'] ?? '' ) : ( $thread['guest_read_at'] ?? '' ) );
		$last_at = (string) ( $thread['last_message_at'] ?? '' );
		if ( '' === $read_at ) {
			return true;
		}

		return $last_at > $read_at;
	}

	/**
	 * Short thread preview.
	 *
	 * @param string $body            Message text.
	 * @param string $attachment_type image or video.
	 */
	public static function preview( string $body, string $attachment_type = '' ): string {
		$text = trim( preg_replace( '/\s+/', ' ', $body ) ?? '' );
		if ( '' === $text && 'video' === $attachment_type ) {
			$text = __( 'Video', 'rentbyhosting' );
		} elseif ( '' === $text && 'image' === $attachment_type ) {
			$text = __( 'Photo', 'rentbyhosting' );
		}
		if ( strlen( $text ) > 80 ) {
			$text = substr( $text, 0, 77 ) . '...';
		}
		return $text;
	}
}
