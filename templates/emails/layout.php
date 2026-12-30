<?php
/**
 * Shared HTML email chrome.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 * @var string $body_html Inner HTML.
 * @var array|null $extra Extra template vars.
 */

defined( 'ABSPATH' ) || exit;

$site_url  = (string) home_url( '/' );
$site_host = preg_replace( '/^www\./i', '', (string) wp_parse_url( $site_url, PHP_URL_HOST ) );
?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8" />
	<title><?php echo esc_html( $reservation['code'] ?? '' ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f1ea;font-family:Georgia,serif;color:#1a1a1a;">
	<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f1ea;padding:24px 0;">
		<tr>
			<td align="center">
				<table role="presentation" width="560" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #e2d9c8;padding:32px;">
					<tr>
						<td>
							<p style="margin:0 0 8px;letter-spacing:.2em;text-transform:uppercase;font-size:11px;color:#8a734a;"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
							<?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</td>
					</tr>
					<?php if ( empty( $extra['for_admin'] ) ) : ?>
						<tr>
							<td style="padding-top:16px;">
								<p style="margin:0;padding-top:16px;border-top:1px solid #e2d9c8;text-align:center;font-size:14px;color:#5c5c5c;">
									<a href="<?php echo esc_url( $site_url ); ?>" style="color:#1b365d;text-decoration:underline;"><?php echo esc_html( sprintf( /* translators: %s: website address */ __( 'Visit %s', 'rentbyhosting' ), $site_host ? $site_host : get_bloginfo( 'name' ) ) ); ?></a>
								</p>
							</td>
						</tr>
					<?php endif; ?>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
