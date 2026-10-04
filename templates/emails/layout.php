<?php
/**
 * Shared HTML email chrome.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 * @var string $body_html Inner HTML.
 */

defined( 'ABSPATH' ) || exit;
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
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
