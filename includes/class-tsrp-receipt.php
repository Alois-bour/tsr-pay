<?php
/**
 * Reçu de paiement au format PDF, sans bibliothèque : un PDF d’une page avec les
 * polices standard (Helvetica), encodage WinAnsi (accents français et signe €).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Receipt {

	/** Statuts pour lesquels un reçu existe (un montant a été encaissé). */
	public static function available( array $d ) {
		return in_array( $d['status'], [ 'paid', 'refunded' ], true ) || $d['debited'] > 0;
	}

	public static function filename( array $d ) {
		return ( 'en' === $d['lang'] ? 'receipt-' : 'recu-' ) . sanitize_file_name( $d['ref'] ) . '.pdf';
	}

	/**
	 * Écrit le reçu dans un fichier temporaire (pièce jointe d’e-mail) ; l’appelant le supprime.
	 *
	 * @return string Chemin du fichier, ou '' si aucun reçu.
	 */
	public static function write_temp( $id ) {
		$pdf = self::pdf( $id );
		if ( '' === $pdf ) {
			return '';
		}
		$file = trailingslashit( get_temp_dir() ) . wp_unique_filename( get_temp_dir(), self::filename( TSRP_Payments::data( $id ) ) );
		return ( false !== file_put_contents( $file, $pdf ) ) ? $file : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Envoie le reçu au navigateur (téléchargement). */
	public static function output( $id ) {
		$d   = TSRP_Payments::data( $id );
		$pdf = self::pdf( $id );
		if ( '' === $pdf ) {
			wp_die( esc_html( TSRP_I18n::t( 'Lien introuvable', $d['lang'] ) ), '', [ 'response' => 404 ] );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . self::filename( $d ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/**
	 * @return string Contenu du PDF, ou '' si la demande n’a rien encaissé.
	 */
	public static function pdf( $id ) {
		$d = TSRP_Payments::data( $id );
		if ( ! self::available( $d ) ) {
			return '';
		}
		$o    = TSRP_Settings::all();
		$l    = $d['lang'];
		$t    = function ( $s ) use ( $l ) {
			return TSRP_I18n::t( $s, $l );
		};
		$fmt  = function ( $cents ) use ( $d, $l ) {
			return TSRP_Payments::format_amount( $cents, $d['currency'], $l );
		};
		$paid = $d['debited'] ? $d['debited'] : $d['amount'];

		$rows = [
			$t( 'Client' )            => $d['client_name'],
			$t( 'E-mail' )            => $d['client_email'],
			$t( 'Prestation' )        => $d['label'],
			$t( 'Type' )              => TSRP_I18n::type_label( $d['type'], $l ),
			$t( 'Référence' )         => $d['ref'],
			$t( 'Payé le' )           => TSRP_I18n::date( $d['paid_at'] ? $d['paid_at'] : $d['secured_at'], $l, true ),
			$t( 'Moyen de paiement' ) => $t( 'Carte bancaire (Stripe)' ) . ( 'live' !== $d['mode'] ? ' – ' . TSRP_Settings::mode_label( $d['mode'] ) : '' ),
		];
		if ( $d['consent'] ) {
			$rows[ $t( 'Conditions acceptées le' ) ] = TSRP_I18n::date( $d['consent']['at'], $l, true );
		}
		if ( $d['debited'] ) {
			$rows[ $t( 'Montant' ) ] = $fmt( $d['amount'] );
		}
		if ( $d['refunded'] || 'refunded' === $d['status'] ) {
			$rows[ $t( 'Montant remboursé' ) ] = $fmt( $d['refunded'] ? $d['refunded'] : $paid );
		}

		$ink    = self::rgb( TSRP_Settings::hex( 'color_text' ) );
		$accent = self::rgb( TSRP_Settings::hex( 'color_accent' ) );
		$muted  = '0.42 0.42 0.42';
		$c      = [];

		// Bandeau d’accent.
		$c[] = $accent . ' rg 0 806 595 36 re f';

		// En-tête : marque, titre, numéro et date.
		$c[] = self::text( 56, 760, 18, $o['brand_name'], true, $ink );
		$c[] = self::text( 56, 730, 11, function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $t( 'Reçu de paiement' ) ) : strtoupper( $t( 'Reçu de paiement' ) ), true, $muted );
		$c[] = self::text( 400, 760, 10, $t( 'Reçu n°' ) . ' ' . $d['ref'], true, $ink );
		$c[] = self::text( 400, 745, 10, TSRP_I18n::date( current_time( 'mysql' ), $l ), false, $muted );

		// Montant réglé.
		$c[] = self::text( 56, 680, 10, $t( 'Montant réglé' ), false, $muted );
		$c[] = self::text( 56, 652, 26, $fmt( $paid ), true, $ink );
		$c[] = '0.85 0.85 0.85 RG 0.6 w 56 630 m 539 630 l S';

		// Détail.
		$y = 604;
		foreach ( $rows as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$c[]   = self::text( 56, $y, 10, $label, false, $muted );
			$lines = self::wrap( (string) $value, 58 );
			foreach ( $lines as $i => $line ) {
				$c[] = self::text( 200, $y - 14 * $i, 11, $line, false, $ink );
			}
			$y  -= 14 * max( 1, count( $lines ) ) + 12;
			$c[] = '0.92 0.92 0.92 RG 0.4 w 56 ' . ( $y + 18 ) . ' m 539 ' . ( $y + 18 ) . ' l S';
		}

		// Pied : mention et coordonnées.
		$foot = [ $t( 'Ce reçu atteste du paiement ci-dessus. Il ne constitue pas une facture.' ) ];
		$line = $o['brand_name'];
		if ( is_email( $o['contact_email'] ) ) {
			$line .= ' – ' . $o['contact_email'];
		}
		if ( ! empty( $o['contact_phone'] ) ) {
			$line .= ' – ' . $o['contact_phone'];
		}
		$foot[] = $line;
		foreach ( self::wrap( str_replace( [ "\r\n", "\n" ], ' – ', (string) $o['footer_text'] ), 95 ) as $extra ) {
			$foot[] = $extra;
		}
		$fy = 92;
		foreach ( $foot as $f ) {
			if ( '' !== trim( $f ) ) {
				$c[] = self::text( 56, $fy, 9, $f, false, $muted );
				$fy -= 13;
			}
		}

		return self::document( implode( "\n", $c ) );
	}

	/* ------------------------------------------------------------------ */
	/* Écriture PDF                                                        */
	/* ------------------------------------------------------------------ */

	private static function rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		return sprintf( '%.3F %.3F %.3F', hexdec( substr( $hex, 0, 2 ) ) / 255, hexdec( substr( $hex, 2, 2 ) ) / 255, hexdec( substr( $hex, 4, 2 ) ) / 255 );
	}

	/** Texte UTF-8 → WinAnsi (Windows-1252), échappé pour une chaîne PDF. */
	private static function encode( $s ) {
		$s = str_replace( [ "\u{00A0}", "\u{202F}", "\u{2009}" ], ' ', (string) $s );
		$s = str_replace( [ '’', '‘' ], "'", $s );
		if ( function_exists( 'iconv' ) ) {
			$conv = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $s ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false !== $conv ) {
				$s = $conv;
			}
		} elseif ( function_exists( 'mb_convert_encoding' ) ) {
			$s = mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		}
		return str_replace( [ '\\', '(', ')', "\r", "\n" ], [ '\\\\', '\\(', '\\)', '', ' ' ], $s );
	}

	private static function text( $x, $y, $size, $s, $bold, $color ) {
		return 'BT ' . $color . ' rg /' . ( $bold ? 'F2' : 'F1' ) . ' ' . $size . ' Tf ' . $x . ' ' . $y . ' Td (' . self::encode( $s ) . ') Tj ET';
	}

	private static function wrap( $s, $width ) {
		$s = trim( $s );
		if ( '' === $s ) {
			return [];
		}
		$out  = [];
		$line = '';
		foreach ( preg_split( '/\s+/u', $s ) as $word ) {
			$try = ( '' === $line ) ? $word : $line . ' ' . $word;
			if ( '' !== $line && ( function_exists( 'mb_strlen' ) ? mb_strlen( $try ) : strlen( $try ) ) > $width ) {
				$out[] = $line;
				$line  = $word;
			} else {
				$line = $try;
			}
		}
		$out[] = $line;
		return array_slice( $out, 0, 4 );
	}

	private static function document( $content ) {
		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
			'<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream",
		];
		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ( $objects as $i => $obj ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= ( $i + 1 ) . " 0 obj\n" . $obj . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $off ) {
			$pdf .= sprintf( "%010d 00000 n \n", $off );
		}
		$pdf .= "trailer\n<< /Size " . ( count( $objects ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $pdf;
	}
}
