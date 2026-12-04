<?php
/**
 * Pure-PHP ISO/IEC 18004 QR Encoder, 1/3 A4 Portrait Vector %PDF-1.4 Pass & iCalendar (.ics) Engine.
 *
 * @package FlexExt_Event_Tickets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Flexevtl_Qr_Pdf' ) ) {
	class Flexevtl_Qr_Pdf {

		/**
		 * Encode string into ISO/IEC 18004 QR matrix (Version 1-6, Error Correction M).
		 *
		 * @param string $text Payload to encode.
		 * @return array<int,array<int,int>>
		 */
		public static function encode_matrix( $text ) {
			$bytes = array_values( unpack( 'C*', (string) $text ) );
			$len   = count( $bytes );
			$specs = array(
				1 => array( 16, 10, 1, array() ),
				2 => array( 28, 16, 1, array( 6, 18 ) ),
				3 => array( 44, 26, 1, array( 6, 22 ) ),
				4 => array( 32, 18, 2, array( 6, 26 ) ),
				5 => array( 43, 24, 2, array( 6, 30 ) ),
				6 => array( 27, 16, 4, array( 6, 34 ) ),
			);
			$ver = 0;
			foreach ( $specs as $v => $sp ) {
				if ( $len <= ( $sp[0] * $sp[2] - 2 ) ) {
					$ver = $v;
					break;
				}
			}
			if ( 0 === $ver ) {
				$bytes = array_slice( $bytes, 0, 106 );
				$len   = count( $bytes );
				$ver   = 6;
			}
			list( $data_per_block, $ec_per_block, $num_blocks, $align ) = $specs[ $ver ];
			$total_data = $data_per_block * $num_blocks;

			$bits = array( 0, 1, 0, 0 );
			for ( $i = 7; $i >= 0; $i-- ) {
				$bits[] = ( $len >> $i ) & 1;
			}
			foreach ( $bytes as $b ) {
				for ( $i = 7; $i >= 0; $i-- ) {
					$bits[] = ( $b >> $i ) & 1;
				}
			}
			$max_bits = $total_data * 8;
			for ( $i = 0; $i < 4 && count( $bits ) < $max_bits; $i++ ) {
				$bits[] = 0;
			}
			while ( count( $bits ) % 8 !== 0 ) {
				$bits[] = 0;
			}
			$data_cw   = array();
			$bit_count = count( $bits );
			for ( $i = 0; $i < $bit_count; $i += 8 ) {
				$val = 0;
				for ( $j = 0; $j < 8; $j++ ) {
					$val = ( $val << 1 ) | $bits[ $i + $j ];
				}
				$data_cw[] = $val;
			}
			$pads  = array( 0xEC, 0x11 );
			$p_idx = 0;
			while ( count( $data_cw ) < $total_data ) {
				$data_cw[] = $pads[ $p_idx % 2 ];
				$p_idx++;
			}

			$exp = array_fill( 0, 512, 0 );
			$log = array_fill( 0, 256, 0 );
			$x   = 1;
			for ( $i = 0; $i < 255; $i++ ) {
				$exp[ $i ]       = $x;
				$exp[ $i + 255 ] = $x;
				$log[ $x ]       = $i;
				$x             <<= 1;
				if ( $x & 0x100 ) {
					$x ^= 0x11D;
				}
			}
			$gen = array( 1 );
			for ( $i = 0; $i < $ec_per_block; $i++ ) {
				$next = array_fill( 0, count( $gen ) + 1, 0 );
				$g_ct = count( $gen );
				for ( $j = 0; $j < $g_ct; $j++ ) {
					$next[ $j ] ^= $gen[ $j ];
					if ( 0 !== $gen[ $j ] ) {
						$next[ $j + 1 ] ^= $exp[ $log[ $gen[ $j ] ] + $i ];
					}
				}
				$gen = $next;
			}

			$data_blocks = array();
			$ec_blocks   = array();
			for ( $b = 0; $b < $num_blocks; $b++ ) {
				$block         = array_slice( $data_cw, $b * $data_per_block, $data_per_block );
				$data_blocks[] = $block;
				$rem           = array_fill( 0, $ec_per_block, 0 );
				foreach ( $block as $d ) {
					$factor = $d ^ array_shift( $rem );
					$rem[]  = 0;
					if ( 0 !== $factor ) {
						for ( $j = 0; $j < $ec_per_block; $j++ ) {
							if ( 0 !== $gen[ $j + 1 ] ) {
								$rem[ $j ] ^= $exp[ $log[ $gen[ $j + 1 ] ] + $log[ $factor ] ];
							}
						}
					}
				}
				$ec_blocks[] = $rem;
			}

			$final_cw = array();
			for ( $i = 0; $i < $data_per_block; $i++ ) {
				for ( $b = 0; $b < $num_blocks; $b++ ) {
					$final_cw[] = $data_blocks[ $b ][ $i ];
				}
			}
			for ( $i = 0; $i < $ec_per_block; $i++ ) {
				for ( $b = 0; $b < $num_blocks; $b++ ) {
					$final_cw[] = $ec_blocks[ $b ][ $i ];
				}
			}

			$size = 17 + 4 * $ver;
			$mat  = array_fill( 0, $size, array_fill( 0, $size, 0 ) );
			$resv = array_fill( 0, $size, array_fill( 0, $size, false ) );

			$place_finder = function ( $row, $col ) use ( &$mat, &$resv, $size ) {
				for ( $r = -1; $r <= 7; $r++ ) {
					for ( $c = -1; $c <= 7; $c++ ) {
						$rr = $row + $r;
						$cc = $col + $c;
						if ( $rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size ) {
							continue;
						}
						$in_outer           = ( $r >= 0 && $r <= 6 && $c >= 0 && $c <= 6 );
						$in_ring            = ( 0 === $r || 6 === $r || 0 === $c || 6 === $c );
						$in_core            = ( $r >= 2 && $r <= 4 && $c >= 2 && $c <= 4 );
						$mat[ $rr ][ $cc ]  = ( $in_outer && ( $in_ring || $in_core ) ) ? 1 : 0;
						$resv[ $rr ][ $cc ] = true;
					}
				}
			};
			$place_finder( 0, 0 );
			$place_finder( 0, $size - 7 );
			$place_finder( $size - 7, 0 );

			$a_count = count( $align );
			for ( $i = 0; $i < $a_count; $i++ ) {
				for ( $j = 0; $j < $a_count; $j++ ) {
					if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $j === $a_count - 1 ) || ( $i === $a_count - 1 && 0 === $j ) ) {
						continue;
					}
					$cr = $align[ $i ];
					$cc = $align[ $j ];
					for ( $r = -2; $r <= 2; $r++ ) {
						for ( $c = -2; $c <= 2; $c++ ) {
							$mat[ $cr + $r ][ $cc + $c ]  = ( -2 === $r || 2 === $r || -2 === $c || 2 === $c || ( 0 === $r && 0 === $c ) ) ? 1 : 0;
							$resv[ $cr + $r ][ $cc + $c ] = true;
						}
					}
				}
			}

			for ( $i = 8; $i < $size - 8; $i++ ) {
				if ( ! $resv[6][ $i ] ) {
					$mat[6][ $i ]  = ( 0 === $i % 2 ) ? 1 : 0;
					$resv[6][ $i ] = true;
				}
				if ( ! $resv[ $i ][6] ) {
					$mat[ $i ][6]  = ( 0 === $i % 2 ) ? 1 : 0;
					$resv[ $i ][6] = true;
				}
			}
			for ( $i = 0; $i < 9; $i++ ) {
				if ( $i < $size ) {
					$resv[8][ $i ] = true;
					$resv[ $i ][8] = true;
				}
			}
			for ( $i = 0; $i < 8; $i++ ) {
				$resv[8][ $size - 1 - $i ] = true;
				$resv[ $size - 1 - $i ][8] = true;
			}
			$mat[ $size - 8 ][8]  = 1;
			$resv[ $size - 8 ][8] = true;

			$stream_bits = array();
			foreach ( $final_cw as $cw ) {
				for ( $i = 7; $i >= 0; $i-- ) {
					$stream_bits[] = ( $cw >> $i ) & 1;
				}
			}
			$b_idx  = 0;
			$b_len  = count( $stream_bits );
			$upward = true;
			for ( $col = $size - 1; $col > 0; $col -= 2 ) {
				if ( 6 === $col ) {
					$col--;
				}
				for ( $step = 0; $step < $size; $step++ ) {
					$row = $upward ? ( $size - 1 - $step ) : $step;
					for ( $dx = 0; $dx < 2; $dx++ ) {
						$c = $col - $dx;
						if ( ! $resv[ $row ][ $c ] ) {
							$bit              = ( $b_idx < $b_len ) ? $stream_bits[ $b_idx++ ] : 0;
							$mask             = ( 0 === ( $row + $c ) % 2 ) ? 1 : 0;
							$mat[ $row ][ $c ] = $bit ^ $mask;
						}
					}
				}
				$upward = ! $upward;
			}

			$fmt = 0x5412;
			for ( $i = 0; $i < 15; $i++ ) {
				$bit = ( $fmt >> $i ) & 1;
				if ( $i < 6 ) {
					$mat[ $i ][8] = $bit;
				} elseif ( 6 === $i ) {
					$mat[7][8] = $bit;
				} elseif ( 7 === $i ) {
					$mat[8][8] = $bit;
				} elseif ( 8 === $i ) {
					$mat[8][7] = $bit;
				} else {
					$mat[8][ 14 - $i ] = $bit;
				}
				if ( $i < 8 ) {
					$mat[8][ $size - 1 - $i ] = $bit;
				} else {
					$mat[ $size - 15 + $i ][8] = $bit;
				}
			}
			return $mat;
		}

		/**
		 * Render crisp vector SVG QR code.
		 *
		 * @param string $text    Payload.
		 * @param int    $px_size Width/height in px.
		 * @return string
		 */
		public static function render_svg( $text, $px_size = 200 ) {
			$mat  = self::encode_matrix( $text );
			$n    = count( $mat );
			$qz   = 4;
			$full = $n + $qz * 2;
			$path = '';
			for ( $r = 0; $r < $n; $r++ ) {
				for ( $c = 0; $c < $n; $c++ ) {
					if ( $mat[ $r ][ $c ] ) {
						$x     = $c + $qz;
						$y     = $r + $qz;
						$path .= "M{$x},{$y}h1v1h-1z";
					}
				}
			}
			$px = max( 110, min( 600, (int) $px_size ) );
			return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $full . ' ' . $full . '" width="' . $px . '" height="' . $px . '" shape-rendering="crispEdges" role="img" aria-label="Ticket QR Code">'
				. '<rect width="' . $full . '" height="' . $full . '" fill="#ffffff"/>'
				. '<path d="' . $path . '" fill="#0f172a"/></svg>';
		}

		/**
		 * Convert UTF-8 string to single-byte CP1250/WinAnsi hybrid matching our PDF /Differences table.
		 *
		 * @param string $str Input UTF-8 string.
		 * @return string Single-byte string.
		 */
		public static function utf8_to_cp1250( $str ) {
			$str = html_entity_decode( (string) $str, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$str = str_replace( array( "\r", "\n", "\t" ), ' ', $str );
			$str = preg_replace( '/\s+/u', ' ', trim( $str ) );
			$map = array(
				'ą' => "\xB9", 'ć' => "\xE6", 'ę' => "\xEA", 'ł' => "\xB3", 'ń' => "\xF1",
				'ó' => "\xF3", 'ś' => "\x9C", 'ź' => "\x9F", 'ż' => "\xBF",
				'Ą' => "\xA5", 'Ć' => "\xC6", 'Ę' => "\xCA", 'Ł' => "\xA3", 'Ń' => "\xD1",
				'Ó' => "\xD3", 'Ś' => "\x8C", 'Ź' => "\x8F", 'Ż' => "\xAF",
				'ä' => "\xE4", 'ö' => "\xF6", 'ü' => "\xFC", 'ß' => "\xDF",
				'Ä' => "\xC4", 'Ö' => "\xD6", 'Ü' => "\xDC",
				'é' => "\xE9", 'è' => "\xE8", 'ê' => "\xEA", 'á' => "\xE1", 'à' => "\xE0",
				'ú' => "\xFA", 'ñ' => "\xF1", 'ç' => "\xE7",
				'€' => "\x80", '•' => "\x95", '–' => "\x96", '—' => "\x97",
				'„' => '"', '”' => '"', '“' => '"', '’' => "'", '‘' => "'",
				'→' => '->', '✂' => '*',
			);
			$out   = strtr( (string) $str, $map );
			$clean = '';
			$len   = strlen( $out );
			for ( $i = 0; $i < $len; $i++ ) {
				$ord = ord( $out[ $i ] );
				if ( $ord >= 32 && $ord <= 255 ) {
					$clean .= $out[ $i ];
				}
			}
			return $clean;
		}

		/**
		 * Escape single-byte CP1250 string for PDF literal string (...) operator.
		 *
		 * @param string $cp1250 Single-byte string.
		 * @return string
		 */
		public static function pdf_escape_cp( $cp1250 ) {
			return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), (string) $cp1250 );
		}

		/**
		 * Word-wrap single-byte CP1250 text into at most $max_lines lines without mid-UTF8 slicing.
		 *
		 * @param string $utf8      UTF-8 input text.
		 * @param int    $max_chars Max characters per line.
		 * @param int    $max_lines Max lines.
		 * @return array<int,string>
		 */
		public static function wrap_text_cp( $utf8, $max_chars = 60, $max_lines = 2 ) {
			$cp = self::utf8_to_cp1250( $utf8 );
			if ( '' === $cp ) {
				return array( '' );
			}
			$wrapped = wordwrap( $cp, max( 12, (int) $max_chars ), "\n", true );
			$lines   = explode( "\n", $wrapped );
			if ( count( $lines ) > $max_lines ) {
				$kept = array_slice( $lines, 0, $max_lines );
				$rest = implode( ' ', array_slice( $lines, $max_lines - 1 ) );
				if ( strlen( $rest ) > $max_chars ) {
					$rest = substr( $rest, 0, max( 4, $max_chars - 3 ) ) . '...';
				}
				$kept[ $max_lines - 1 ] = $rest;
				return $kept;
			}
			return $lines;
		}

		/**
		 * Compute WCAG 2.2 AA readable foreground color (#ffffff or #0f172a) against a hex background.
		 *
		 * @param string $hex Background hex color.
		 * @return string
		 */
		public static function readable_text_color( $hex ) {
			$clean = preg_replace( '/[^0-9A-Fa-f]/', '', (string) $hex );
			if ( 3 === strlen( $clean ) ) {
				$clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
			}
			if ( 6 !== strlen( $clean ) ) {
				return '#ffffff';
			}
			$channels = array(
				hexdec( substr( $clean, 0, 2 ) ) / 255.0,
				hexdec( substr( $clean, 2, 2 ) ) / 255.0,
				hexdec( substr( $clean, 4, 2 ) ) / 255.0,
			);
			foreach ( $channels as $idx => $c ) {
				$channels[ $idx ] = ( $c <= 0.03928 ) ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			$lum = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
			return ( $lum > 0.185 ) ? '#0f172a' : '#ffffff';
		}

		/**
		 * Build PDF stream operations for a single 1/3 A4 portrait slot (210 x 99 mm DL voucher).
		 *
		 * @param array<string,mixed>  $ticket   Ticket data.
		 * @param array<string,string> $labels   Localized labels.
		 * @param bool                 $cut_line Draw dashed scissor cut-line below slot.
		 * @return string
		 */
		public static function render_slot_ops( array $ticket, array $labels, $cut_line = true ) {
			$slot_h   = 280.63;
			$slot_top = 841.89;
			$slot_bot = $slot_top - $slot_h;

			$card_x = 24.0;
			$card_w = 547.28;
			$card_h = 246.0;
			$card_y = round( $slot_bot + ( ( $slot_h - $card_h ) / 2.0 ) + 2.0, 2 );
			$hdr_h  = 56.0;
			$hdr_y  = round( $card_y + $card_h - $hdr_h, 2 );
			$stub_x = 424.0;

			$hex = preg_replace( '/[^0-9A-Fa-f]/', '', isset( $ticket['accent_color'] ) ? (string) $ticket['accent_color'] : '0F56B3' );
			if ( 6 !== strlen( $hex ) ) {
				$hex = '0F56B3';
			}
			$accent_rgb = round( hexdec( substr( $hex, 0, 2 ) ) / 255, 3 ) . ' '
				. round( hexdec( substr( $hex, 2, 2 ) ) / 255, 3 ) . ' '
				. round( hexdec( substr( $hex, 4, 2 ) ) / 255, 3 );
			$hdr_fg_rgb = ( '#0f172a' === self::readable_text_color( $hex ) ) ? '0.059 0.090 0.165' : '1 1 1';

			$ops   = array();
			$ops[] = "0.980 0.986 0.994 rg {$card_x} {$card_y} {$card_w} {$card_h} re f";
			$ops[] = "1 1 1 rg {$stub_x} {$card_y} " . round( $card_x + $card_w - $stub_x, 2 ) . " {$card_h} re f";
			$ops[] = "0.780 0.824 0.878 RG 0.9 w {$card_x} {$card_y} {$card_w} {$card_h} re S";
			$ops[] = "{$accent_rgb} rg {$card_x} {$hdr_y} {$card_w} {$hdr_h} re f";

			$org    = trim( (string) ( isset( $ticket['organizer'] ) ? $ticket['organizer'] : 'Event Organizer' ) );
			$eye    = strtoupper( $org ) . '  •  ' . ( isset( $labels['pdf_official_pass'] ) ? $labels['pdf_official_pass'] : 'OFFICIAL EVENT PASS' );
			$eye_cp = substr( self::utf8_to_cp1250( $eye ), 0, 96 );
			$ops[]  = "{$hdr_fg_rgb} rg";
			$ops[]  = 'BT /F2 7.5 Tf ' . ( $card_x + 14 ) . ' ' . round( $hdr_y + 42, 2 ) . ' Td (' . self::pdf_escape_cp( $eye_cp ) . ') Tj ET';

			$raw_title    = trim( (string) ( isset( $ticket['event_title'] ) ? $ticket['event_title'] : 'Event Ticket' ) );
			$title_cp_len = strlen( self::utf8_to_cp1250( $raw_title ) );
			if ( $title_cp_len <= 56 ) {
				$t_font  = 13.5;
				$t_lines = self::wrap_text_cp( $raw_title, 58, 1 );
			} elseif ( $title_cp_len <= 68 ) {
				$t_font  = 11.6;
				$t_lines = self::wrap_text_cp( $raw_title, 70, 1 );
			} else {
				$t_font  = 10.4;
				$t_lines = self::wrap_text_cp( $raw_title, 76, 2 );
			}
			if ( 1 === count( $t_lines ) ) {
				$ops[] = 'BT /F2 ' . $t_font . ' Tf ' . ( $card_x + 14 ) . ' ' . round( $hdr_y + 16, 2 ) . ' Td (' . self::pdf_escape_cp( $t_lines[0] ) . ') Tj ET';
			} else {
				$ops[] = 'BT /F2 ' . $t_font . ' Tf ' . ( $card_x + 14 ) . ' ' . round( $hdr_y + 24, 2 ) . ' Td (' . self::pdf_escape_cp( $t_lines[0] ) . ') Tj ET';
				$ops[] = 'BT /F2 ' . $t_font . ' Tf ' . ( $card_x + 14 ) . ' ' . round( $hdr_y + 10, 2 ) . ' Td (' . self::pdf_escape_cp( $t_lines[1] ) . ') Tj ET';
			}

			$col1_x = $card_x + 14.0;
			$col2_x = $card_x + 206.0;

			$r1_top = $hdr_y - 16.0;
			$ops[]  = '0.320 0.380 0.460 rg';
			$ops[]  = 'BT /F2 7.2 Tf ' . $col1_x . ' ' . $r1_top . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( isset( $labels['pdf_date_time'] ) ? $labels['pdf_date_time'] : 'DATE & TIME' ) ) . ') Tj ET';
			$ops[]  = 'BT /F2 7.2 Tf ' . $col2_x . ' ' . $r1_top . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( isset( $labels['pdf_venue'] ) ? $labels['pdf_venue'] : 'VENUE' ) ) . ') Tj ET';

			$ops[]    = '0.059 0.090 0.165 rg';
			$date_str = trim( (string) ( isset( $ticket['event_date'] ) ? $ticket['event_date'] : '' ) );
			$date_l1  = self::wrap_text_cp( $date_str, 34, 1 )[0];
			$ops[]    = 'BT /F2 9.8 Tf ' . $col1_x . ' ' . ( $r1_top - 13 ) . ' Td (' . self::pdf_escape_cp( $date_l1 ) . ') Tj ET';

			$venue_name = trim( (string) ( isset( $ticket['venue'] ) ? $ticket['venue'] : '' ) );
			$v_lines    = self::wrap_text_cp( $venue_name, 38, 1 );
			$ops[]      = 'BT /F2 9.2 Tf ' . $col2_x . ' ' . ( $r1_top - 13 ) . ' Td (' . self::pdf_escape_cp( $v_lines[0] ) . ') Tj ET';

			$div1_y = $r1_top - 32.0;
			$ops[]  = '0.870 0.900 0.935 RG 0.5 w ' . $col1_x . ' ' . $div1_y . ' m ' . ( $stub_x - 14 ) . ' ' . $div1_y . ' l S';

			$r2_top = $div1_y - 11.0;
			$ops[]  = '0.320 0.380 0.460 rg';
			$ops[]  = 'BT /F2 7.0 Tf ' . $col1_x . ' ' . $r2_top . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( isset( $labels['pdf_attendee'] ) ? $labels['pdf_attendee'] : 'ATTENDEE' ) ) . ') Tj ET';
			$ops[]  = 'BT /F2 7.0 Tf ' . $col2_x . ' ' . $r2_top . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( isset( $labels['pdf_tier_seat'] ) ? $labels['pdf_tier_seat'] : 'TICKET TIER' ) ) . ') Tj ET';

			$ops[]    = '0.059 0.090 0.165 rg';
			$att_name = self::wrap_text_cp( (string) ( isset( $ticket['attendee_name'] ) ? $ticket['attendee_name'] : '' ), 38, 1 )[0];
			$ops[]    = 'BT /F2 9.5 Tf ' . $col1_x . ' ' . ( $r2_top - 12.5 ) . ' Td (' . self::pdf_escape_cp( $att_name ) . ') Tj ET';

			$att_sub = (string) ( isset( $ticket['attendee_email'] ) ? $ticket['attendee_email'] : '' );
			$ops[]   = '0.278 0.333 0.412 rg';
			$ops[]   = 'BT /F1 7.4 Tf ' . $col1_x . ' ' . ( $r2_top - 23.5 ) . ' Td (' . self::pdf_escape_cp( self::wrap_text_cp( $att_sub, 46, 1 )[0] ) . ') Tj ET';

			$ops[]    = "{$accent_rgb} rg";
			$tier_raw = (string) ( isset( $ticket['tier_name'] ) ? $ticket['tier_name'] : 'Standard RSVP' );
			$tier_str = self::wrap_text_cp( $tier_raw, 42, 1 )[0];
			$ops[]    = 'BT /F2 9.0 Tf ' . $col2_x . ' ' . ( $r2_top - 12.5 ) . ' Td (' . self::pdf_escape_cp( $tier_str ) . ') Tj ET';

			$price_lbl = trim( (string) ( isset( $ticket['price_label'] ) ? $ticket['price_label'] : '' ) );
			$ops[]     = '0.059 0.090 0.165 rg';
			$ops[]     = 'BT /F2 7.5 Tf ' . $col2_x . ' ' . ( $r2_top - 23.5 ) . ' Td (' . self::pdf_escape_cp( self::wrap_text_cp( $price_lbl, 46, 1 )[0] ) . ') Tj ET';

			$r3_y       = $card_y + 44.0;
			$is_checked = ! empty( $ticket['checked_in_at'] );
			if ( $is_checked ) {
				$badge_bg  = '0.996 0.886 0.886';
				$badge_fg  = '0.498 0.114 0.114';
				$badge_txt = isset( $labels['pdf_status_used'] ) ? $labels['pdf_status_used'] : 'CHECKED IN';
			} else {
				$badge_bg  = '0.863 0.988 0.906';
				$badge_fg  = '0.078 0.325 0.176';
				$badge_txt = isset( $labels['pdf_status_confirmed'] ) ? $labels['pdf_status_confirmed'] : 'CONFIRMED PASS';
			}
			$ops[] = "{$badge_bg} rg {$col1_x} {$r3_y} 142 17 re f";
			$ops[] = "{$badge_fg} rg";
			$ops[] = 'BT /F2 7.8 Tf ' . ( $col1_x + 8 ) . ' ' . ( $r3_y + 5.0 ) . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( $badge_txt ) ) . ') Tj ET';

			$note = trim( (string) ( isset( $ticket['ticket_note'] ) ? $ticket['ticket_note'] : '' ) );
			if ( '' !== $note ) {
				$note_lines = self::wrap_text_cp( $note, 94, 2 );
				$ops[]      = '0.200 0.255 0.333 rg';
				$ops[]      = 'BT /F1 7.1 Tf ' . $col1_x . ' ' . ( $card_y + 30 ) . ' Td (' . self::pdf_escape_cp( $note_lines[0] ) . ') Tj ET';
				if ( isset( $note_lines[1] ) ) {
					$ops[] = 'BT /F1 7.1 Tf ' . $col1_x . ' ' . ( $card_y + 20.5 ) . ' Td (' . self::pdf_escape_cp( $note_lines[1] ) . ') Tj ET';
				}
			}

			$sec_line = ( isset( $labels['pdf_security_line'] ) ? $labels['pdf_security_line'] : 'HMAC-SHA256 Signed Pass • 1/3 A4' ) . '  •  ' . (string) ( isset( $ticket['site_host'] ) ? $ticket['site_host'] : '' );
			$ops[]    = '0.420 0.475 0.545 rg';
			$ops[]    = 'BT /F1 6.8 Tf ' . $col1_x . ' ' . ( $card_y + 8.5 ) . ' Td (' . self::pdf_escape_cp( self::wrap_text_cp( $sec_line, 96, 1 )[0] ) . ') Tj ET';

			$ops[] = '[3 3] 0 d 0.72 0.78 0.85 RG 0.9 w ' . $stub_x . ' ' . ( $card_y + 6 ) . ' m ' . $stub_x . ' ' . ( $hdr_y - 4 ) . ' l S [] 0 d';

			$qr_payload = isset( $ticket['qr_payload'] ) ? (string) $ticket['qr_payload'] : 'FLXTKT1:PASS:0000';
			$mat        = self::encode_matrix( $qr_payload );
			$n          = count( $mat );
			$box_sz     = 114.0;
			$box_x      = round( $stub_x + ( 147.28 - $box_sz ) / 2.0, 2 );
			$box_y      = round( $card_y + 62.0, 2 );

			$ops[] = "1 1 1 rg {$box_x} {$box_y} {$box_sz} {$box_sz} re f";
			$ops[] = "0.82 0.86 0.91 RG 0.6 w {$box_x} {$box_y} {$box_sz} {$box_sz} re S";

			$qz    = 2;
			$full  = $n + $qz * 2;
			$cell  = $box_sz / $full;
			$ops[] = '0.059 0.090 0.165 rg';
			$rects = '';
			for ( $r = 0; $r < $n; $r++ ) {
				for ( $c = 0; $c < $n; $c++ ) {
					if ( $mat[ $r ][ $c ] ) {
						$rx     = round( $box_x + ( $c + $qz ) * $cell, 3 );
						$ry     = round( $box_y + $box_sz - ( $r + $qz + 1 ) * $cell, 3 );
						$rw     = round( $cell + 0.08, 3 );
						$rh     = round( $cell + 0.08, 3 );
						$rects .= "{$rx} {$ry} {$rw} {$rh} re ";
					}
				}
			}
			$ops[] = $rects . 'f';

			$code_str = (string) ( isset( $ticket['ticket_code'] ) ? $ticket['ticket_code'] : '' );
			$code_x   = max( $stub_x + 8, round( $stub_x + ( 147.28 - strlen( $code_str ) * 5.6 ) / 2.0, 2 ) );
			$ops[]    = '0.059 0.090 0.165 rg';
			$ops[]    = 'BT /F3 9.4 Tf ' . $code_x . ' ' . ( $card_y + 44 ) . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( $code_str ) ) . ') Tj ET';

			$scan_hint = self::wrap_text_cp( isset( $labels['pdf_scan_gate'] ) ? $labels['pdf_scan_gate'] : 'Scan QR at gate', 28, 2 );
			$ops[]     = '0.320 0.380 0.460 rg';
			$ops[]     = 'BT /F1 7.2 Tf ' . ( $stub_x + 14 ) . ' ' . ( $card_y + 29 ) . ' Td (' . self::pdf_escape_cp( $scan_hint[0] ) . ') Tj ET';
			if ( isset( $scan_hint[1] ) ) {
				$ops[] = 'BT /F1 7.2 Tf ' . ( $stub_x + 14 ) . ' ' . ( $card_y + 19 ) . ' Td (' . self::pdf_escape_cp( $scan_hint[1] ) . ') Tj ET';
			}

			if ( $cut_line ) {
				$cut_y = round( $slot_bot, 2 );
				$ops[] = '[5 4] 0 d 0.74 0.79 0.85 RG 0.6 w 18 ' . $cut_y . ' m 577 ' . $cut_y . ' l S [] 0 d';
				$ops[] = '0.52 0.58 0.66 rg';
				$ops[] = 'BT /F1 6.8 Tf 26 ' . round( $cut_y + 3.0, 2 ) . ' Td (' . self::pdf_escape_cp( self::utf8_to_cp1250( '-- ' . ( isset( $labels['pdf_cut_line'] ) ? $labels['pdf_cut_line'] : 'Cut / fold line (1/3 A4 • 210x99 mm)' ) ) ) . ') Tj ET';
			}

			return implode( "\n", $ops );
		}

		/**
		 * Assemble complete %PDF-1.4 document with embedded SIL OFL Montserrat TrueType fonts.
		 *
		 * @param array<int,string> $page_streams Content streams per A4 portrait page.
		 * @return string
		 */
		public static function assemble_pdf_document( array $page_streams ) {
			if ( empty( $page_streams ) ) {
				$page_streams = array( '' );
			}
			$objs    = array();
			$objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
			$objs[6] = '<< /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [ '
				. '128 /Euro 140 /Sacute 143 /Zacute 149 /bullet 150 /endash 151 /emdash '
				. '156 /sacute 159 /zacute 163 /Lslash 165 /Aogonek 175 /Zdotaccent '
				. '179 /lslash 185 /aogonek 191 /zdotaccent 198 /Cacute 202 /Eogonek '
				. '209 /Nacute 211 /Oacute 230 /cacute 234 /eogonek 241 /nacute 243 /oacute '
				. '] >>';

			$font_dir = dirname( __DIR__ ) . '/assets/fonts';
			$reg_ttf  = $font_dir . '/Montserrat-Regular.ttf';
			$bold_ttf = $font_dir . '/Montserrat-Bold.ttf';

			$objs[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding 6 0 R >>';
			$next_id = 7;

			if ( is_readable( $reg_ttf ) && is_readable( $bold_ttf ) && function_exists( 'gzcompress' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading bundled local read-only SIL OFL font files inside plugin directory.
				$reg_raw = (string) file_get_contents( $reg_ttf );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading bundled local read-only SIL OFL font files inside plugin directory.
				$bold_raw = (string) file_get_contents( $bold_ttf );
				$reg_z    = (string) gzcompress( $reg_raw, 6 );
				$bold_z   = (string) gzcompress( $bold_raw, 6 );

				$w_reg  = '262 260 373 696 615 829 669 202 329 329 386 575 212 382 212 335 662 361 568 564 661 566 609 589 638 609 212 212 575 575 575 567 1033 717 754 709 826 669 633 773 813 302 501 711 589 955 813 839 718 839 723 615 574 792 698 1111 656 635 651 318 335 318 576 500 600 590 678 563 678 604 339 685 676 269 274 598 269 1061 676 627 678 678 401 488 406 672 542 879 534 542 511 334 294 334 575 587 792 587 587 587 587 587 587 587 587 587 587 587 615 587 587 651 587 587 587 587 587 295 500 1000 587 587 587 587 488 587 587 511 262 260 563 594 700 717 294 490 600 809 401 477 575 587 809 651 419 575 430 279 600 678 632 252 600 590 414 477 1029 1029 1029 511 717 717 717 717 717 717 713 709 669 669 669 669 302 302 302 302 831 813 839 839 839 839 839 575 839 792 792 792 792 635 718 668 590 590 590 590 590 590 563 563 604 604 604 604 269 269 269 269 590 676 627 627 627 627 627 575 627 672 672 672 672 542 678 542';
				$w_bold = '283 289 437 720 638 877 728 230 357 358 434 599 262 386 262 392 679 392 590 592 689 595 637 620 660 637 262 262 599 599 599 589 1035 766 765 724 826 671 639 771 808 328 541 740 604 955 808 844 732 844 735 638 618 788 746 1163 714 676 671 368 392 368 600 500 600 617 690 591 692 631 387 700 691 301 307 655 301 1049 691 655 690 690 431 531 435 687 598 937 595 598 543 391 309 391 599 587 811 587 587 587 587 587 587 587 587 587 587 587 638 587 587 671 587 587 587 587 587 358 500 1000 587 587 587 587 531 587 587 543 283 289 591 618 700 766 309 522 600 785 412 568 599 587 785 671 418 599 430 327 600 690 686 302 600 617 427 568 1044 1044 1044 543 766 766 766 766 766 766 724 724 671 671 671 671 328 328 328 328 839 808 844 844 844 844 844 599 844 788 788 788 788 676 732 693 617 617 617 617 617 617 591 591 631 631 631 631 301 301 301 301 614 691 655 655 655 655 655 599 655 687 687 687 687 598 690 598';

				$fd_reg_id  = $next_id++;
				$ff_reg_id  = $next_id++;
				$fd_bold_id = $next_id++;
				$ff_bold_id = $next_id++;

				$objs[3]            = "<< /Type /Font /Subtype /TrueType /BaseFont /Montserrat-Regular /FirstChar 32 /LastChar 255 /Widths [{$w_reg}] /FontDescriptor {$fd_reg_id} 0 R /Encoding 6 0 R >>";
				$objs[ $fd_reg_id ] = "<< /Type /FontDescriptor /FontName /Montserrat-Regular /Flags 32 /FontBBox [-500 -300 1200 1000] /ItalicAngle 0 /Ascent 968 /Descent -251 /CapHeight 700 /StemV 80 /FontFile2 {$ff_reg_id} 0 R >>";
				$objs[ $ff_reg_id ] = '<< /Filter /FlateDecode /Length ' . strlen( $reg_z ) . ' /Length1 ' . strlen( $reg_raw ) . " >>\nstream\n" . $reg_z . "\nendstream";

				$objs[4]             = "<< /Type /Font /Subtype /TrueType /BaseFont /Montserrat-Bold /FirstChar 32 /LastChar 255 /Widths [{$w_bold}] /FontDescriptor {$fd_bold_id} 0 R /Encoding 6 0 R >>";
				$objs[ $fd_bold_id ] = "<< /Type /FontDescriptor /FontName /Montserrat-Bold /Flags 32 /FontBBox [-500 -300 1200 1000] /ItalicAngle 0 /Ascent 968 /Descent -251 /CapHeight 700 /StemV 120 /FontFile2 {$ff_bold_id} 0 R >>";
				$objs[ $ff_bold_id ] = '<< /Filter /FlateDecode /Length ' . strlen( $bold_z ) . ' /Length1 ' . strlen( $bold_raw ) . " >>\nstream\n" . $bold_z . "\nendstream";
			} else {
				$objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding 6 0 R >>';
				$objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding 6 0 R >>';
			}

			$page_kids = array();
			foreach ( $page_streams as $stream ) {
				$page_id     = $next_id++;
				$content_id  = $next_id++;
				$page_kids[] = "{$page_id} 0 R";

				$objs[ $page_id ]    = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents ' . $content_id . ' 0 R >>';
				$objs[ $content_id ] = '<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . "\nendstream";
			}

			$objs[2] = '<< /Type /Pages /Kids [' . implode( ' ', $page_kids ) . '] /Count ' . count( $page_kids ) . ' >>';
			ksort( $objs );

			$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
			$offsets = array();
			foreach ( $objs as $id => $body ) {
				$offsets[ $id ] = strlen( $pdf );
				$pdf           .= "{$id} 0 obj\n{$body}\nendobj\n";
			}
			$xref_pos = strlen( $pdf );
			$count    = count( $objs ) + 1;
			$pdf     .= "xref\n0 {$count}\n0000000000 65535 f \n";
			for ( $i = 1; $i < $count; $i++ ) {
				$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
			}
			$pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_pos}\n%%EOF";
			return $pdf;
		}

		/**
		 * Generate single 1/3 A4 portrait PDF pass.
		 *
		 * @param array<string,mixed>  $ticket Ticket record.
		 * @param array<string,string> $labels Optional localized labels.
		 * @return string
		 */
		public static function generate_pdf( array $ticket, array $labels = array() ) {
			if ( empty( $labels ) && class_exists( 'Flexevtl_I18n' ) ) {
				$labels = Flexevtl_I18n::pdf_labels();
			}
			$stream = self::render_slot_ops( $ticket, $labels, true );
			return self::assemble_pdf_document( array( $stream ) );
		}

		/**
		 * Generate RFC 5545 .ics calendar file.
		 *
		 * @param array<string,mixed> $event Event + ticket details.
		 * @return string
		 */
		public static function generate_ics( array $event ) {
			$ts_raw = isset( $event['event_date'] ) ? strtotime( (string) $event['event_date'] ) : false;
			$start  = $ts_raw ? gmdate( 'Ymd\THis\Z', $ts_raw ) : gmdate( 'Ymd\THis\Z', time() + 86400 * 7 );
			$end    = $ts_raw ? gmdate( 'Ymd\THis\Z', $ts_raw + 10800 ) : gmdate( 'Ymd\THis\Z', time() + 86400 * 7 + 10800 );
			$now    = gmdate( 'Ymd\THis\Z' );
			$uid    = md5( ( isset( $event['ticket_code'] ) ? $event['ticket_code'] : 'evt' ) . $start ) . '@flexext-event-tickets';
			$esc    = function ( $s ) {
				return str_replace( array( '\\', ';', ',', "\r", "\n" ), array( '\\\\', '\;', '\,', '', '\n' ), (string) $s );
			};
			$lines = array(
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//FlexExt Event Tickets//EN',
				'CALSCALE:GREGORIAN',
				'BEGIN:VEVENT',
				'UID:' . $uid,
				'DTSTAMP:' . $now,
				'DTSTART:' . $start,
				'DTEND:' . $end,
				'SUMMARY:' . $esc( isset( $event['event_title'] ) ? $event['event_title'] : 'Event Pass' ),
				'LOCATION:' . $esc( isset( $event['venue'] ) ? $event['venue'] : '' ),
				'DESCRIPTION:' . $esc( 'Ticket Code: ' . ( isset( $event['ticket_code'] ) ? $event['ticket_code'] : '' ) ),
				'END:VEVENT',
				'END:VCALENDAR',
			);
			return implode( "\r\n", $lines ) . "\r\n";
		}
	}
}
