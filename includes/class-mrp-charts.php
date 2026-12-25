<?php
/**
 * Generates email-safe HTML charts for the report (no JS, no SVG).
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Charts {

	const FONT  = "font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";
	const INK   = '#1b2430';
	const MUTED = '#5b6675';

	/**
	 * A number inside a colored ring, built from one table cell. The number is dark
	 * on white, so it stays readable whatever the color.
	 *
	 * @param int|string $value Value, e.g. 100.
	 * @param string     $color Ring color.
	 * @param string     $label Caption under the value.
	 * @return string HTML.
	 */
	public static function ring( $value, $color, $label ) {
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;"><tr>'
			. '<td align="center" valign="middle" width="96" height="96" style="' . self::FONT . 'width:96px;height:96px;border:9px solid ' . esc_attr( $color ) . ';border-radius:57px;color:' . self::INK . ';">'
			. '<div style="font-size:32px;font-weight:700;line-height:1.1;">' . esc_html( $value ) . '</div>'
			. '<div style="font-size:13px;line-height:1.3;color:' . self::MUTED . ';">' . esc_html( $label ) . '</div>'
			. '</td></tr></table>';
	}

	/**
	 * Horizontal bar chart. Rows without a value are left out.
	 *
	 * @param array  $data  Array of [ 'label' => string, 'value' => int, 'color' => string (optional) ].
	 * @param string $color Bar color for rows without their own.
	 * @return string HTML.
	 */
	public static function bar( $data, $color ) {
		$data = array_filter( $data, function ( $row ) {
			return (int) $row['value'] > 0;
		} );

		if ( ! $data ) {
			return '<div style="' . self::FONT . 'font-size:14px;line-height:1.5;color:' . self::MUTED . ';">' . esc_html__( 'No activity recorded for this period.', 'maintenance-report-pro' ) . '</div>';
		}

		$max   = max( array_column( $data, 'value' ) );
		$table = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';
		$html  = '';
		foreach ( $data as $row ) {
			$pct   = max( 3, (int) round( $row['value'] / $max * 100 ) );
			$cell  = self::FONT . 'padding-bottom:5px;font-size:14px;line-height:1.5;color:' . self::INK . ';';
			$html .= $table . '<tr><td style="' . $cell . '">' . esc_html( $row['label'] ) . '</td><td align="right" style="' . $cell . 'font-weight:600;">' . esc_html( number_format_i18n( $row['value'] ) ) . '</td></tr></table>'
				. '<table role="presentation" width="' . $pct . '%" cellpadding="0" cellspacing="0" border="0" style="width:' . $pct . '%;margin-bottom:14px;"><tr><td height="6" bgcolor="' . esc_attr( isset( $row['color'] ) ? $row['color'] : $color ) . '" style="height:6px;font-size:1px;line-height:6px;border-radius:3px;">&nbsp;</td></tr></table>';
		}
		return $html;
	}

	/**
	 * Whether white text is readable on a color (WCAG AA, 4.5:1).
	 *
	 * @param string $hex Color, #rgb or #rrggbb.
	 * @return bool
	 */
	public static function takes_white_text( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$linear = array();
		foreach ( str_split( $hex, 2 ) as $pair ) {
			$c        = hexdec( $pair ) / 255;
			$linear[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 1.05 / ( 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2] + 0.05 ) >= 4.5;
	}
}
