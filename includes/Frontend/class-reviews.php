<?php
/**
 * Guest comments and reviews.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Reviews
 */
class Reviews {

	/**
	 * Render the reviews shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'count' => 0,
				'id'    => 0,
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'rbh_reviews'
		);

		Assets::enqueue();

		$reviews = self::query(
			array(
				'count'   => max( 0, (int) $atts['count'] ),
				'unit_id' => max( 0, (int) $atts['id'] ),
			)
		);
		$title   = sanitize_text_field( (string) $atts['title'] );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/reviews.php';
		return (string) ob_get_clean();
	}

	/**
	 * Approved guest comments for display.
	 *
	 * @param array{count?:int,unit_id?:int} $args Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query( array $args = array() ): array {
		$count   = max( 0, (int) ( $args['count'] ?? 0 ) );
		$unit_id = max( 0, (int) ( $args['unit_id'] ?? 0 ) );

		$comments = get_comments(
			array(
				'status'  => 'approve',
				'parent'  => 0,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
				'number'  => '',
			)
		);

		$reviews = array();
		foreach ( (array) $comments as $comment ) {
			if ( ! $comment instanceof \WP_Comment ) {
				continue;
			}
			if ( in_array( (string) $comment->comment_type, array( 'pingback', 'trackback' ), true ) ) {
				continue;
			}
			$item = self::normalize( $comment );
			if ( ! $item ) {
				continue;
			}
			if ( $unit_id && (int) $item['unit_id'] !== $unit_id ) {
				continue;
			}
			$reviews[] = $item;
			if ( $count && count( $reviews ) >= $count ) {
				break;
			}
		}

		return $reviews;
	}

	/**
	 * Average star rating of a condo unit's approved comments. Comments without a rating are left out.
	 *
	 * @param int $unit_id Condo unit ID.
	 * @return array{average:float,count:int}
	 */
	public static function average_rating( int $unit_id ): array {
		return self::summarize( $unit_id > 0 ? self::query( array( 'unit_id' => $unit_id ) ) : array() );
	}

	/**
	 * Average star rating of a list of reviews. Reviews without a rating are left out.
	 *
	 * @param array<int, array<string, mixed>> $reviews Review rows.
	 * @return array{average:float,count:int}
	 */
	public static function summarize( array $reviews ): array {
		$total = 0.0;
		$count = 0;
		foreach ( $reviews as $review ) {
			if ( (float) $review['rating'] > 0 ) {
				$total += (float) $review['rating'];
				++$count;
			}
		}

		return array(
			'average' => $count ? round( $total / $count, 1 ) : 0.0,
			'count'   => $count,
		);
	}

	/**
	 * Key that groups a review under its condo unit in the review filter.
	 *
	 * @param array<string, mixed> $review Review row.
	 * @return string
	 */
	public static function filter_key( array $review ): string {
		if ( (int) $review['unit_id'] > 0 ) {
			return (string) (int) $review['unit_id'];
		}
		$title = trim( (string) $review['unit_title'] );
		return '' !== $title ? 'legacy-' . strtolower( $title ) : '';
	}

	/**
	 * Convert a WordPress comment into a display row.
	 *
	 * @param \WP_Comment $comment Comment.
	 * @return array<string, mixed>|null
	 */
	public static function normalize( \WP_Comment $comment ): ?array {
		$content = trim( wp_strip_all_tags( (string) $comment->comment_content ) );
		if ( '' === $content ) {
			return null;
		}

		if ( (int) $comment->comment_parent > 0 ) {
			return null;
		}

		$unit = self::unit_for_comment( $comment );
		if ( ! $unit && ! self::is_guest_comment( $comment ) ) {
			return null;
		}

		$author = trim( (string) $comment->comment_author );
		if ( '' === $author ) {
			$author = __( 'Guest', 'rentbyhosting' );
		}

		$author_url = trim( (string) $comment->comment_author_url );
		if ( $author_url && ! wp_http_validate_url( $author_url ) ) {
			$author_url = '';
		}

		return array(
			'id'         => (int) $comment->comment_ID,
			'author'     => $author,
			'author_url' => $author_url,
			'date'       => (string) $comment->comment_date,
			'date_gmt'   => (string) $comment->comment_date_gmt,
			'content'    => $content,
			'rating'     => self::rating( (int) $comment->comment_ID ),
			'unit_id'    => $unit ? (int) $unit['id'] : 0,
			'unit_title' => $unit ? (string) $unit['title'] : '',
			'unit_url'   => $unit ? (string) $unit['url'] : '',
		);
	}

	/**
	 * Whether a WordPress comment belongs on the guest comment lists.
	 *
	 * @param \WP_Comment $comment Comment.
	 * @return bool
	 */
	public static function is_guest_comment( \WP_Comment $comment ): bool {
		if ( in_array( (string) $comment->comment_type, array( 'pingback', 'trackback' ), true ) ) {
			return false;
		}
		if ( (int) $comment->comment_parent > 0 ) {
			return false;
		}
		if ( self::is_review_comment( $comment ) ) {
			return true;
		}
		if ( get_comment_meta( (int) $comment->comment_ID, '_rh_guest_comment', true ) ) {
			return true;
		}
		if ( self::rating( (int) $comment->comment_ID ) > 0 ) {
			return true;
		}

		$post = get_post( (int) $comment->comment_post_ID );
		if ( ! $post ) {
			return false;
		}

		return CondoUnit::SLUG === $post->post_type || self::is_legacy_unit_post( $post );
	}

	/**
	 * Resolve a comment to a condo unit when possible.
	 *
	 * @param \WP_Comment $comment Comment.
	 * @return array{id:int,title:string,url:string}|null
	 */
	public static function unit_for_comment( \WP_Comment $comment ): ?array {
		$unit_id = (int) get_comment_meta( (int) $comment->comment_ID, '_rh_unit_id', true );
		if ( $unit_id > 0 ) {
			$unit = get_post( $unit_id );
			if ( $unit && CondoUnit::SLUG === $unit->post_type ) {
				return self::condo_row( $unit );
			}
		}

		return self::unit_for_post( (int) $comment->comment_post_ID );
	}

	/**
	 * Resolve a comment post to a condo unit when possible.
	 *
	 * @param int $post_id Comment post ID.
	 * @return array{id:int,title:string,url:string}|null
	 */
	public static function unit_for_post( int $post_id ): ?array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}

		if ( CondoUnit::SLUG === $post->post_type ) {
			return self::condo_row( $post );
		}

		if ( ! self::is_legacy_unit_post( $post ) ) {
			return null;
		}

		$legacy_title = trim( (string) get_the_title( $post ) );
		$legacy_slug  = (string) $post->post_name;
		$match        = self::match_condo( $legacy_title, $legacy_slug );
		if ( $match ) {
			return $match;
		}

		if ( '' !== $legacy_title ) {
			return array(
				'id'    => 0,
				'title' => $legacy_title,
				'url'   => '',
			);
		}

		return null;
	}

	/**
	 * Star rating stored on a comment, or 0 when none is set.
	 *
	 * @param int $comment_id Comment ID.
	 * @return float
	 */
	public static function rating( int $comment_id ): float {
		foreach ( array( '_rh_rating', 'mphb_rating', 'mphbr_rating', 'rating' ) as $key ) {
			$value = get_comment_meta( $comment_id, $key, true );
			if ( is_numeric( $value ) && (float) $value > 0 ) {
				return max( 0, min( 5, round( (float) $value, 1 ) ) );
			}
		}
		return 0.0;
	}

	/**
	 * Date label matching the homepage comment list.
	 *
	 * @param string $date MySQL datetime.
	 * @return string
	 */
	public static function format_date( string $date ): string {
		$timestamp = strtotime( $date );
		if ( ! $timestamp ) {
			return '';
		}
		return date_i18n( 'm/d/Y', $timestamp );
	}

	/**
	 * Whether the comment is a stored unit review.
	 *
	 * @param \WP_Comment $comment Comment.
	 * @return bool
	 */
	private static function is_review_comment( \WP_Comment $comment ): bool {
		$type = (string) $comment->comment_type;
		return in_array( $type, array( 'review', 'mphbr_review', 'mphb_review' ), true );
	}

	/**
	 * Whether a post is a legacy accommodation listing.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_legacy_unit_post( \WP_Post $post ): bool {
		return in_array( (string) $post->post_type, array( 'mphb_room_type', 'accommodation' ), true );
	}

	/**
	 * Match a legacy listing to a published condo unit.
	 *
	 * @param string $title Legacy title.
	 * @param string $slug  Legacy slug.
	 * @return array{id:int,title:string,url:string}|null
	 */
	private static function match_condo( string $title, string $slug ): ?array {
		$units = CondoUnit::query_published();
		foreach ( $units as $unit ) {
			$unit_slug  = (string) $unit->post_name;
			$unit_title = (string) $unit->post_title;
			$unit_line  = CondoUnit::title_line( (int) $unit->ID );
			if ( $slug && 0 === strcasecmp( $slug, $unit_slug ) ) {
				return self::condo_row( $unit );
			}
			if ( $title && ( 0 === strcasecmp( $title, $unit_title ) || 0 === strcasecmp( $title, $unit_line ) ) ) {
				return self::condo_row( $unit );
			}
		}

		$number = self::unit_number( $slug . ' ' . $title );
		if ( '' === $number ) {
			return null;
		}

		$matches = array();
		foreach ( $units as $unit ) {
			$haystack = $unit->post_name . ' ' . $unit->post_title . ' ' . CondoUnit::title_line( (int) $unit->ID );
			if ( self::unit_number( $haystack ) === $number ) {
				$matches[] = $unit;
			}
		}

		return 1 === count( $matches ) ? self::condo_row( $matches[0] ) : null;
	}

	/**
	 * Display row for a condo unit.
	 *
	 * @param \WP_Post $unit Condo unit.
	 * @return array{id:int,title:string,url:string}
	 */
	public static function condo_row( \WP_Post $unit ): array {
		return array(
			'id'    => (int) $unit->ID,
			'title' => CondoUnit::title_line( (int) $unit->ID ),
			'url'   => (string) get_permalink( $unit ),
		);
	}

	/**
	 * Trailing unit number from a slug or title.
	 *
	 * @param string $value Slug or title.
	 * @return string
	 */
	private static function unit_number( string $value ): string {
		if ( preg_match( '/(\d{3,5})\b/', $value, $match ) ) {
			return $match[1];
		}
		return '';
	}
}
