<?php
/**
 * E-mails HTML aux couleurs du site (demande de paiement, confirmation, remboursement…).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Mailer {

	private static $alt_body   = '';
	private static $from_name  = '';
	private static $last_error = '';

	public static function last_error() {
		return self::$last_error ? 'Détail : ' . self::$last_error : '';
	}

	/* ------------------------------------------------------------------ */
	/* Outils                                                              */
	/* ------------------------------------------------------------------ */

	public static function tokens( array $d ) {
		$type = TSRP_Payments::type_label( $d['type'] );
		return [
			'{client_name}' => $d['client_name'],
			'{type}'        => function_exists( 'mb_strtolower' ) ? mb_strtolower( $type ) : strtolower( $type ),
			'{Type}'        => $type,
			'{amount}'      => TSRP_Payments::format_amount( $d['amount'], $d['currency'] ),
			'{label}'       => $d['label'],
			'{reference}'   => $d['ref'],
			'{brand}'       => TSRP_Settings::get( 'brand_name' ),
		];
	}

	private static function lines( $text ) {
		$out = [];
		foreach ( preg_split( '/\R+/', trim( (string) $text ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Pile de polices pour les e-mails : celle des réglages, puis une police
	 * présente partout (la plupart des messageries n’affichent pas les polices web).
	 *
	 * @param string $which heading|body|ui.
	 */
	private static function font( $which ) {
		$keys     = [ 'heading' => 'font_heading', 'body' => 'font_body', 'ui' => 'font_ui' ];
		$custom   = trim( (string) TSRP_Settings::get( isset( $keys[ $which ] ) ? $keys[ $which ] : 'font_body' ) );
		$fallback = ( 'ui' === $which ) ? "'Helvetica Neue', Helvetica, Arial, sans-serif" : "Georgia, 'Times New Roman', serif";
		return $custom ? $custom . ', ' . $fallback : $fallback;
	}

	public static function set_alt_body( $phpmailer ) {
		if ( '' !== self::$alt_body ) {
			$phpmailer->AltBody = self::$alt_body; // phpcs:ignore WordPress.NamingConventions
		}
	}

	public static function filter_from_name( $name ) {
		return '' !== self::$from_name ? self::$from_name : $name;
	}

	public static function capture_error( $error ) {
		if ( $error instanceof WP_Error ) {
			self::$last_error = $error->get_error_message();
		}
	}

	/**
	 * Envoi via wp_mail (donc via votre extension SMTP).
	 */
	private static function deliver( $to, $subject, array $parts ) {
		$o = TSRP_Settings::all();

		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( is_email( $o['contact_email'] ) ) {
			$headers[] = 'Reply-To: ' . wp_specialchars_decode( $o['brand_name'], ENT_QUOTES ) . ' <' . $o['contact_email'] . '>';
		}

		self::$last_error = '';
		self::$alt_body   = $parts['text'];
		self::$from_name  = wp_specialchars_decode( (string) $o['from_name'], ENT_QUOTES );

		add_action( 'phpmailer_init', [ __CLASS__, 'set_alt_body' ] );
		add_filter( 'wp_mail_from_name', [ __CLASS__, 'filter_from_name' ] );
		add_action( 'wp_mail_failed', [ __CLASS__, 'capture_error' ] );

		$sent = wp_mail( $to, $subject, $parts['html'], $headers );

		remove_action( 'phpmailer_init', [ __CLASS__, 'set_alt_body' ] );
		remove_filter( 'wp_mail_from_name', [ __CLASS__, 'filter_from_name' ] );
		remove_action( 'wp_mail_failed', [ __CLASS__, 'capture_error' ] );
		self::$alt_body = '';

		return (bool) $sent;
	}

	/* ------------------------------------------------------------------ */
	/* Gabarit                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Construit le HTML et la version texte d’un e-mail.
	 *
	 * Clés : title, preheader, greeting, paragraphs[], quote, rows[label=>valeur],
	 * cta[label,url], notes[] (HTML sûr), test (bool).
	 */
	public static function build( array $a ) {
		$o       = TSRP_Settings::all();
		$primary = TSRP_Settings::hex( 'color_primary' );
		$accent  = TSRP_Settings::hex( 'color_accent' );
		$text    = TSRP_Settings::hex( 'color_text' );
		$bg      = TSRP_Settings::hex( 'color_bg' );
		$card    = TSRP_Settings::hex( 'color_card' );
		$soft    = TSRP_Settings::hex( 'color_soft' );
		$line    = TSRP_Settings::shade( $accent, -10 );
		$btn_txt = TSRP_Settings::contrast_text( $primary );
		$muted   = TSRP_Settings::shade( $text, 38 );
		$fh      = self::font( 'heading' );
		$fb      = self::font( 'body' );
		$fu      = self::font( 'ui' );
		$caps    = 'font-family:' . $fu . ';letter-spacing:.16em;text-transform:uppercase;';
		$brand   = $o['brand_name'];

		$title     = isset( $a['title'] ) ? $a['title'] : '';
		$preheader = isset( $a['preheader'] ) ? $a['preheader'] : '';
		$greeting  = isset( $a['greeting'] ) ? $a['greeting'] : '';
		$paras     = isset( $a['paragraphs'] ) ? $a['paragraphs'] : [];
		$quote     = isset( $a['quote'] ) ? trim( $a['quote'] ) : '';
		$rows      = isset( $a['rows'] ) ? array_filter( $a['rows'], 'strlen' ) : [];
		$cta       = isset( $a['cta'] ) ? $a['cta'] : null;
		$notes     = isset( $a['notes'] ) ? $a['notes'] : [];
		$is_test   = ! empty( $a['test'] );

		$html  = '<!doctype html><html lang="fr"><head><meta charset="utf-8">';
		$html .= '<meta name="viewport" content="width=device-width,initial-scale=1">';
		$html .= '<meta name="x-apple-disable-message-reformatting">';
		$html .= '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">';
		$html .= '<title>' . esc_html( $title ) . '</title></head>';
		$html .= '<body style="margin:0;padding:0;background:' . $bg . ';">';
		$html .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:' . $bg . ';">' . esc_html( $preheader ) . '</div>';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $bg . ';"><tr><td align="center" style="padding:40px 12px;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">';

		// Logo ou nom de la marque.
		$html .= '<tr><td align="center" style="padding:0 0 28px;">';
		if ( ! empty( $o['email_logo_url'] ) ) {
			$html .= '<img src="' . esc_url( $o['email_logo_url'] ) . '" alt="' . esc_attr( $brand ) . '" width="200" style="display:block;border:0;outline:none;max-width:200px;height:auto;margin:0 auto;">';
		} else {
			$html .= '<div style="font-family:' . $fh . ';font-size:24px;letter-spacing:.22em;text-transform:uppercase;color:' . $text . ';">' . esc_html( $brand ) . '</div>';
		}
		$html .= '</td></tr>';

		// Bandeau d’accent, puis carte.
		$html .= '<tr><td style="height:6px;line-height:6px;font-size:0;background:' . $accent . ';">&nbsp;</td></tr>';
		$html .= '<tr><td style="background:' . $card . ';border:1px solid ' . $line . ';border-top:0;padding:44px 40px 40px;font-family:' . $fb . ';font-size:17px;line-height:1.6;color:' . $text . ';">';

		if ( $is_test ) {
			$html .= '<div style="' . $caps . 'border:1px dashed ' . $line . ';color:' . $text . ';font-size:11px;text-align:center;padding:9px 10px;margin:0 0 28px;">E-mail de test – aucun paiement réel</div>';
		}

		$html .= '<h1 style="margin:0 0 26px;font-family:' . $fh . ';font-size:32px;line-height:1.2;font-weight:normal;color:' . $text . ';text-align:center;">' . esc_html( $title ) . '</h1>';

		if ( $greeting ) {
			$html .= '<p style="margin:0 0 14px;">' . esc_html( $greeting ) . '</p>';
		}
		foreach ( $paras as $p ) {
			$html .= '<p style="margin:0 0 14px;">' . esc_html( $p ) . '</p>';
		}
		if ( '' !== $quote ) {
			$html .= '<div style="margin:22px 0;padding:16px 20px;border-left:2px solid ' . $line . ';background:' . $soft . ';font-style:italic;">' . nl2br( esc_html( $quote ) ) . '</div>';
		}

		if ( $rows ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0;border-top:1px solid ' . $line . ';">';
			foreach ( $rows as $label => $value ) {
				$html .= '<tr><td style="' . $caps . 'padding:13px 4px;border-bottom:1px solid ' . $line . ';font-size:11px;color:' . $muted . ';width:42%;vertical-align:baseline;">' . esc_html( $label ) . '</td>';
				$html .= '<td style="padding:13px 4px;border-bottom:1px solid ' . $line . ';font-size:17px;text-align:right;vertical-align:baseline;color:' . $text . ';">' . esc_html( $value ) . '</td></tr>';
			}
			$html .= '</table>';
		}

		if ( $cta && ! empty( $cta['url'] ) ) {
			$html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:32px auto 8px;"><tr>';
			$html .= '<td align="center" bgcolor="' . $primary . '" style="background:' . $primary . ';">';
			$html .= '<a href="' . esc_url( $cta['url'] ) . '" style="' . $caps . 'display:inline-block;padding:18px 36px;border:1px solid ' . $primary . ';font-size:13px;font-weight:500;line-height:1.4;color:' . $btn_txt . ';text-decoration:none;background:' . $primary . ';">' . esc_html( $cta['label'] ) . '</a>';
			$html .= '</td></tr></table>';
		}

		foreach ( $notes as $note_html ) {
			$html .= '<p style="margin:18px 0 0;font-size:15px;line-height:1.55;font-style:italic;color:' . $muted . ';text-align:center;">' . $note_html . '</p>';
		}
		$html .= '</td></tr>';

		// Pied.
		$footer = '<span style="' . $caps . 'font-size:11px;color:' . $text . ';">' . esc_html( $brand ) . '</span>';
		if ( is_email( $o['contact_email'] ) ) {
			$footer .= '<br><a href="mailto:' . esc_attr( $o['contact_email'] ) . '" style="color:' . $muted . ';">' . esc_html( $o['contact_email'] ) . '</a>';
		}
		if ( ! empty( $o['contact_phone'] ) ) {
			$footer .= '<br>' . esc_html( $o['contact_phone'] );
		}
		if ( ! empty( $o['footer_text'] ) ) {
			$footer .= '<br>' . nl2br( esc_html( $o['footer_text'] ) );
		}
		$html .= '<tr><td align="center" style="padding:28px 12px 0;font-family:' . $fb . ';font-size:14px;line-height:1.7;color:' . $muted . ';">' . $footer . '</td></tr>';
		$html .= '</table></td></tr></table></body></html>';

		// Version texte.
		$t = [ $title, str_repeat( '-', 30 ) ];
		if ( $greeting ) {
			$t[] = $greeting;
		}
		foreach ( $paras as $p ) {
			$t[] = $p;
		}
		if ( '' !== $quote ) {
			$t[] = '« ' . $quote . ' »';
		}
		foreach ( $rows as $label => $value ) {
			$t[] = $label . ' : ' . $value;
		}
		if ( $cta && ! empty( $cta['url'] ) ) {
			$t[] = $cta['label'] . ' : ' . $cta['url'];
		}
		foreach ( $notes as $note_html ) {
			$t[] = trim( wp_strip_all_tags( str_replace( [ '<br>', '<br/>', '<br />' ], "\n", $note_html ) ) );
		}
		$t[] = $brand . ( is_email( $o['contact_email'] ) ? ' – ' . $o['contact_email'] : '' ) . ( $o['contact_phone'] ? ' – ' . $o['contact_phone'] : '' );

		return [
			'html' => $html,
			'text' => implode( "\n\n", array_filter( $t, 'strlen' ) ),
		];
	}

	private static function common_notes( array $d, $with_terms = true ) {
		$o     = TSRP_Settings::all();
		$notes = [];
		if ( $with_terms && ! empty( $o['terms_url'] ) ) {
			$notes[] = '<a href="' . esc_url( $o['terms_url'] ) . '" style="color:inherit;">' . esc_html( $o['terms_label'] ) . '</a>';
		}
		return $notes;
	}

	private static function subject_prefix( array $d ) {
		return ( 'live' !== $d['mode'] ) ? '[' . TSRP_Settings::mode_label( $d['mode'] ) . '] ' : '';
	}

	/* ------------------------------------------------------------------ */
	/* Envois                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Demande de paiement envoyée au client.
	 */
	public static function send_request( $id ) {
		$d = TSRP_Payments::data( $id );
		if ( ! is_email( $d['client_email'] ) || $d['amount'] < 50 || '' === $d['token'] ) {
			self::$last_error = 'Informations client ou montant incomplets.';
			return false;
		}

		$o      = TSRP_Settings::all();
		$tk     = self::tokens( $d );
		$type   = ( 'caution' === $d['type'] ) ? 'caution' : 'acompte';
		$amount = TSRP_Payments::format_amount( $d['amount'], $d['currency'] );
		$url    = TSRP_Frontend::payment_url( $d['token'] );

		$cmode   = ( 'caution' === $type ) ? $d['caution_mode'] : 'payment';
		$notes   = [];
		$explain = self::caution_explain( $cmode, $amount );
		if ( '' !== $explain ) {
			$notes[] = esc_html( $explain );
		}
		$notes[] = esc_html( strtr( $o[ 'note_' . $type ], $tk ) );
		$notes[] = 'Ce lien est personnel et sécurisé. Le paiement par carte est traité par Stripe : nous ne conservons jamais vos coordonnées bancaires.';
		foreach ( self::common_notes( $d ) as $n ) {
			$notes[] = $n;
		}

		$parts = self::build(
			[
				'title'      => ( 'caution' === $type ) ? 'Votre demande de caution' : 'Votre demande d’acompte',
				'preheader'  => $d['type'] ? TSRP_Payments::type_label( $d['type'] ) . ' de ' . $amount . ' – lien de paiement sécurisé' : '',
				'greeting'   => 'Bonjour ' . $d['client_name'] . ',',
				'paragraphs' => self::lines( strtr( $o[ 'intro_' . $type ], $tk ) ),
				'quote'      => $d['message'],
				'rows'       => [
					'Prestation' => $d['label'],
					'Type'       => TSRP_Payments::type_label( $d['type'] ),
					'Calcul'     => ( 'acompte' === $d['type'] && $d['total'] > 0 && $d['pct'] > 0 ) ? str_replace( '.', ',', (string) $d['pct'] ) . ' % de ' . TSRP_Payments::format_amount( $d['total'], $d['currency'] ) : '',
					'Montant'    => $amount,
					'Référence'  => $d['ref'],
				],
				'cta'        => [
					'label' => self::cta_label( $type, $cmode, $amount ),
					'url'   => $url,
				],
				'notes'      => $notes,
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);

		$subject = self::subject_prefix( $d ) . strtr( $o[ 'subject_' . $type ], $tk );
		$sent    = self::deliver( $d['client_email'], $subject, $parts );

		if ( $sent ) {
			update_post_meta( $id, '_tsrp_email_sent_at', current_time( 'mysql' ) );
			TSRP_Payments::log( $id, 'E-mail de demande envoyé à ' . $d['client_email'] . '.' );
		} else {
			TSRP_Payments::log( $id, 'Échec de l’envoi de l’e-mail à ' . $d['client_email'] . '. ' . self::$last_error );
		}
		return $sent;
	}

	/**
	 * Explication de la caution selon son mode (page de paiement et e-mail).
	 */
	public static function caution_explain( $cmode, $amount ) {
		if ( 'empreinte' === $cmode ) {
			return 'Empreinte bancaire : le montant de ' . $amount . ' est bloqué sur votre carte, mais pas débité. Il est libéré après la prestation, sauf casse ou éléments manquants.';
		}
		if ( 'carte' === $cmode ) {
			return 'Votre carte est simplement enregistrée : rien n’est débité ni bloqué. Seuls la casse ou les éléments manquants constatés pourront l’être, dans la limite de ' . $amount . '.';
		}
		return '';
	}

	public static function cta_label( $type, $cmode, $amount ) {
		if ( 'caution' !== $type ) {
			return 'Régler l’acompte – ' . $amount;
		}
		if ( 'empreinte' === $cmode ) {
			return 'Déposer l’empreinte bancaire – ' . $amount;
		}
		if ( 'carte' === $cmode ) {
			return 'Enregistrer ma carte pour la caution';
		}
		return 'Régler la caution – ' . $amount;
	}

	/**
	 * E-mail au client à chaque étape : paiement reçu, empreinte déposée, carte enregistrée,
	 * caution débitée ou libérée, remboursement.
	 */
	public static function send_status_client( $id ) {
		$o = TSRP_Settings::all();
		$d = TSRP_Payments::data( $id );
		if ( ! is_email( $d['client_email'] ) ) {
			return false;
		}
		if ( 'refunded' === $d['status'] && empty( $o['email_on_refund'] ) ) {
			return false;
		}
		$tk      = self::tokens( $d );
		$type    = ( 'caution' === $d['type'] ) ? 'caution' : 'acompte';
		$amount  = TSRP_Payments::format_amount( $d['amount'], $d['currency'] );
		$debited = TSRP_Payments::format_amount( $d['debited'], $d['currency'] );
		$notes   = [];

		switch ( $d['status'] ) {
			case 'paid':
				$title   = 'Paiement bien reçu';
				$paras   = [ ( 'caution' === $type ) ? 'Nous avons bien reçu votre caution de ' . $amount . '. Merci !' : 'Nous avons bien reçu votre acompte de ' . $amount . '. Merci pour votre confiance !' ];
				$notes[] = esc_html( strtr( $o[ 'note_' . $type ], $tk ) );
				$subject = 'Paiement bien reçu';
				break;
			case 'authorized':
				$title   = 'Empreinte bancaire enregistrée';
				$paras   = [ 'Merci ! Votre empreinte bancaire de ' . $amount . ' est bien enregistrée. Ce montant est bloqué sur votre carte, mais il n’est pas débité.', 'Il sera libéré après la prestation, sauf casse ou éléments manquants.' ];
				$notes[] = esc_html( strtr( $o['note_caution'], $tk ) );
				$subject = 'Votre caution est enregistrée';
				break;
			case 'card_saved':
				$title   = 'Carte enregistrée pour la caution';
				$paras   = [ 'Merci ! Votre carte est bien enregistrée pour la caution. Rien n’a été débité.', 'Seuls la casse ou les éléments manquants constatés après la prestation pourraient l’être, dans la limite de ' . $amount . '. Nous vous préviendrons dans ce cas.' ];
				$notes[] = esc_html( strtr( $o['note_caution'], $tk ) );
				$subject = 'Votre caution est enregistrée';
				break;
			case 'debited':
				$title   = 'Débit de la caution';
				$paras   = [ 'Suite à la prestation, nous avons débité ' . $debited . ' sur votre caution de ' . $amount . ' (casse ou éléments manquants).', 'N’hésitez pas à nous contacter pour toute question.' ];
				$subject = 'Débit de votre caution';
				break;
			case 'released':
				$title   = 'Caution libérée';
				$paras   = [ 'Bonne nouvelle : votre caution de ' . $amount . ' est libérée. Aucun montant n’a été débité.', 'Merci encore pour votre confiance !' ];
				$subject = 'Votre caution est libérée';
				break;
			case 'refunded':
				$back    = $d['debited'] ? $debited : $amount;
				$title   = 'Remboursement effectué';
				$paras   = [ 'Nous avons remboursé ' . $back . ' sur le moyen de paiement utilisé. Selon votre banque, le crédit apparaît sur votre compte sous quelques jours ouvrés.' ];
				$subject = 'Remboursement effectué';
				break;
			default:
				return false;
		}

		$rows = [
			'Prestation' => $d['label'],
			'Type'       => TSRP_Payments::type_label( $d['type'] ),
			'Montant'    => $amount,
		];
		if ( $d['debited'] ) {
			$rows['Montant débité'] = $debited;
		}
		$rows['Référence'] = $d['ref'];

		$parts = self::build(
			[
				'title'      => $title,
				'preheader'  => $paras[0],
				'greeting'   => 'Bonjour ' . $d['client_name'] . ',',
				'paragraphs' => $paras,
				'rows'       => $rows,
				'notes'      => $notes,
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);
		return self::deliver( $d['client_email'], self::subject_prefix( $d ) . $subject . ' – ' . $o['brand_name'], $parts );
	}

	/** Compatibilité avec la version 1.0. */
	public static function send_paid_client( $id ) {
		return self::send_status_client( $id );
	}

	/**
	 * Notification envoyée à l’administrateur.
	 */
	public static function send_paid_admin( $id ) {
		$o = TSRP_Settings::all();
		if ( empty( $o['notify_on_paid'] ) || ! is_email( $o['notify_email'] ) ) {
			return false;
		}
		$d      = TSRP_Payments::data( $id );
		$amount = TSRP_Payments::format_amount( $d['amount'], $d['currency'] );

		$parts = self::build(
			[
				'title'      => TSRP_Payments::status_label( $d['status'] ),
				'preheader'  => TSRP_Payments::type_label( $d['type'] ) . ' de ' . $amount . ' – ' . $d['client_name'],
				'paragraphs' => [ TSRP_Payments::type_label( $d['type'] ) . ' de ' . $amount . ' – ' . $d['client_name'] . ' : ' . ( function_exists( 'mb_strtolower' ) ? mb_strtolower( TSRP_Payments::status_label( $d['status'] ) ) : strtolower( TSRP_Payments::status_label( $d['status'] ) ) ) . '.' ],
				'rows'       => [
					'Client'     => $d['client_name'],
					'E-mail'     => $d['client_email'],
					'Prestation' => $d['label'],
					'Type'       => TSRP_Payments::type_label( $d['type'] ),
					'Montant'    => $amount,
					'Référence'  => $d['ref'],
				],
				'cta'        => [
					'label' => 'Voir la demande',
					'url'   => admin_url( 'post.php?post=' . (int) $id . '&action=edit' ),
				],
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);

		return self::deliver(
			$o['notify_email'],
			self::subject_prefix( $d ) . TSRP_Payments::status_label( $d['status'] ) . ' – ' . TSRP_Payments::type_label( $d['type'] ) . ' ' . $amount . ' – ' . $d['client_name'],
			$parts
		);
	}

	/**
	 * E-mail d’essai pour visualiser le rendu (réglages).
	 */
	public static function send_sample( $to ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$o      = TSRP_Settings::all();
		$sample = [
			'client_name' => 'Camille Martin',
			'type'        => 'acompte',
			'amount'      => 50000,
			'currency'    => $o['currency'],
			'label'       => 'Prestation de démonstration – 12 juin 2027',
			'ref'         => 'TSR-0000',
		];
		$tk     = self::tokens( $sample );
		$amount = TSRP_Payments::format_amount( 50000, $o['currency'] );

		$notes   = [ esc_html( strtr( $o['note_acompte'], $tk ) ), 'Ce lien est personnel et sécurisé. Le paiement par carte est traité par Stripe : nous ne conservons jamais vos coordonnées bancaires.' ];
		$notes   = array_merge( $notes, self::common_notes( [] ) );
		$parts   = self::build(
			[
				'title'      => 'Votre demande d’acompte',
				'preheader'  => 'Exemple d’e-mail de demande de paiement',
				'greeting'   => 'Bonjour ' . $sample['client_name'] . ',',
				'paragraphs' => self::lines( strtr( $o['intro_acompte'], $tk ) ),
				'quote'      => 'Nous sommes ravis de préparer ce beau jour avec vous !',
				'rows'       => [
					'Prestation' => $sample['label'],
					'Type'       => 'Acompte',
					'Montant'    => $amount,
					'Référence'  => $sample['ref'],
				],
				'cta'        => [
					'label' => 'Régler l’acompte – ' . $amount,
					'url'   => home_url( '/' ),
				],
				'notes'      => $notes,
				'test'       => true,
			]
		);

		return self::deliver( $to, '[TEST] ' . strtr( $o['subject_acompte'], $tk ), $parts );
	}
}
