<?php
/**
 * Generates self-contained inline SVG charts (work in email & PDF, no JS).
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Charts {

	/**
	 * Donut / ring chart showing a single percentage (e.g. health score).
	 *
	 * @param int    $percent 0-100.
	 * @param string $color   Hex color.
	 * @param string $label   Center label.
	 * @return string SVG markup.
	 */
	public static function donut( $percent, $color = '#2563eb', $label = '' ) {
		$percent = max( 0, min( 100, (int) $percent ) );

		// SVG (used for the dashboard / PDF preview — renders crisply in browsers).
		$radius = 54;
		$circ   = 2 * M_PI * $radius;
		$offset = $circ - ( $percent / 100 ) * $circ;
		$track  = '#e5e7eb';

		return '
		<svg width="140" height="140" viewBox="0 0 140 140" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . esc_attr( $percent . '%' ) . '">
			<circle cx="70" cy="70" r="' . $radius . '" fill="none" stroke="' . esc_attr( $track ) . '" stroke-width="14"/>
			<circle cx="70" cy="70" r="' . $radius . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="14"
				stroke-dasharray="' . round( $circ, 2 ) . '" stroke-dashoffset="' . round( $offset, 2 ) . '"
				stroke-linecap="round" transform="rotate(-90 70 70)"/>
			<text x="70" y="66" text-anchor="middle" font-family="Arial, sans-serif" font-size="30" font-weight="700" fill="#111827">' . $percent . '</text>
			<text x="70" y="88" text-anchor="middle" font-family="Arial, sans-serif" font-size="12" fill="#6b7280">' . esc_html( $label ) . '</text>
		</svg>';
	}

	/**
	 * Email-safe "donut" indicator.
	 *
	 * Many email clients (Gmail, Outlook) strip inline <svg>, which leaves a broken
	 * circle. This version uses a solid colored circle built from table cells &
	 * border-radius (widely supported), so the number/label always shows on a
	 * colored badge. Use this inside emails instead of donut().
	 *
	 * @param int|string $value Big value to show (e.g. 100 or "99.8%").
	 * @param string     $color Hex ring/background color.
	 * @param string     $label Caption under the value.
	 * @return string HTML.
	 */
	public static function donut_email( $value, $color = '#2563eb', $label = '' ) {
		return '
		<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;">
			<tr>
				<td align="center" valign="middle" width="120" height="120"
					style="width:120px;height:120px;background:' . esc_attr( $color ) . ';border-radius:60px;text-align:center;mso-padding-alt:0;">
					<div style="font-family:Arial,Helvetica,sans-serif;color:#ffffff;font-size:30px;font-weight:800;line-height:1;">' . esc_html( $value ) . '</div>
					<div style="font-family:Arial,Helvetica,sans-serif;color:#ffffff;font-size:12px;opacity:.92;margin-top:4px;">' . esc_html( $label ) . '</div>
				</td>
			</tr>
		</table>';
	}

	/**
	 * Horizontal bar chart.
	 *
	 * @param array  $data  Array of [ 'label' => string, 'value' => int ].
	 * @param string $color Bar color.
	 * @return string SVG markup.
	 */
	public static function bar( $data, $color = '#2563eb' ) {
		// Drop rows with no value so empty metrics are hidden entirely.
		$data = array_values( array_filter( $data, function ( $row ) {
			return isset( $row['value'] ) && (int) $row['value'] > 0;
		} ) );

		if ( empty( $data ) ) {
			return '<p style="color:#9ca3af;font-style:italic;margin:8px 0;font-family:Arial,Helvetica,sans-serif;">No activity recorded for this period.</p>';
		}

		$max = 1;
		foreach ( $data as $row ) {
			$max = max( $max, (int) $row['value'] );
		}

		// Email-safe bar chart built from nested tables (renders in Gmail/Outlook).
		$html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,Helvetica,sans-serif;">';
		foreach ( $data as $row ) {
			$value = (int) $row['value'];
			$pct   = max( 3, (int) round( ( $value / $max ) * 100 ) ); // % of track width.
			$rest  = 100 - $pct;

			$html .= '<tr><td style="padding:6px 0;">';
			// Label row.
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';
			$html .= '<td style="font-size:13px;color:#374151;padding-bottom:4px;">' . esc_html( $row['label'] ) . '</td>';
			$html .= '<td align="right" style="font-size:13px;font-weight:700;color:#111827;padding-bottom:4px;">' . $value . '</td>';
			$html .= '</tr></table>';
			// Track + fill row.
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f3f4f6;border-radius:6px;"><tr>';
			$html .= '<td height="14" width="' . $pct . '%" style="background:' . esc_attr( $color ) . ';border-radius:6px;font-size:1px;line-height:14px;height:14px;">&nbsp;</td>';
			if ( $rest > 0 ) {
				$html .= '<td height="14" width="' . $rest . '%" style="font-size:1px;line-height:14px;height:14px;">&nbsp;</td>';
			}
			$html .= '</tr></table>';
			$html .= '</td></tr>';
		}
		$html .= '</table>';
		return $html;
	}

	/**
	 * Stat "pill" badge (number + label) for the KPI grid (HTML, not SVG).
	 *
	 * @param string $number Big number.
	 * @param string $label  Caption.
	 * @param string $color  Accent.
	 * @param string $icon   Inline SVG icon markup.
	 * @return string HTML.
	 */
	public static function kpi_card( $number, $label, $color = '#2563eb', $icon = '', $width_percent = 20 ) {
		return '
		<td width="' . (int) $width_percent . '%" style="padding:8px;" valign="top">
			<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:18px 16px;text-align:center;height:120px;box-sizing:border-box;display:table-cell;vertical-align:middle;">
				<div style="margin-bottom:8px;color:' . esc_attr( $color ) . ';">' . $icon . '</div>
				<div style="font-size:30px;font-weight:800;color:#111827;line-height:1;">' . esc_html( $number ) . '</div>
				<div style="font-size:12px;color:#6b7280;margin-top:6px;text-transform:uppercase;letter-spacing:.04em;">' . esc_html( $label ) . '</div>
			</div>
		</td>';
	}

	/**
	 * A few simple inline SVG icons.
	 *
	 * @param string $name Icon name.
	 * @param string $color Hex.
	 * @return string
	 */
	public static function icon( $name, $color = '#2563eb' ) {
		$icons = array(
			'wordpress' => '<circle cx="12" cy="12" r="10"/>',
			'plugin'    => '<path d="M10 3v4M14 3v4M5 9h14v3a7 7 0 0 1-14 0V9z"/>',
			'theme'     => '<rect x="3" y="3" width="18" height="14" rx="2"/><path d="M3 8h18M8 21h8"/>',
			'doc'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
			'shield'    => '<path d="M12 2l8 4v6c0 5-3.5 8-8 10-4.5-2-8-5-8-10V6z"/>',
			'lock'      => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
			'comment'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
			'image'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/>',
			'pulse'     => '<path d="M3 12h4l2 6 4-14 2 8h6"/>',
			'refresh'   => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
		);
		$path = isset( $icons[ $name ] ) ? $icons[ $name ] : $icons['doc'];
		return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg">' . $path . '</svg>';
	}
}
