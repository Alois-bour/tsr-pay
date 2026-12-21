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
		$lang = isset( $d['lang'] ) ? $d['lang'] : 'fr';
		$type = TSRP_I18n::type_label( $d['type'], $lang );
		return [
			'{client_name}' => $d['client_name'],
			'{type}'        => function_exists( 'mb_strtolower' ) ? mb_strtolower( $type ) : strtolower( $type ),
			'{Type}'        => $type,
			'{amount}'      => TSRP_Payments::format_amount( $d['amount'], $d['currency'], $lang ),
			'{label}'       => $d['label'],
			'{reference}'   => $d['ref'],
			'{brand}'       => TSRP_Settings::get( 'brand_name' ),
		];
	}

	/**
	 * Texte modifiable des réglages (subject|intro|note) pour un type et une langue ;
	 * le texte français sert de secours.
	 */
	public static function setting_text( $key, $type, $lang ) {
		$o    = TSRP_Settings::all();
		$type = in_array( $type, [ 'acompte', 'solde', 'caution' ], true ) ? $type : 'acompte';
		$base = $key . '_' . $type;
		if ( 'en' === $lang && ! empty( $o[ $base . '_en' ] ) ) {
			return (string) $o[ $base . '_en' ];
		}
		return isset( $o[ $base ] ) ? (string) $o[ $base ] : '';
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
	private static function deliver( $to, $subject, array $parts, array $attachments = [] ) {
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

		$sent = wp_mail( $to, $subject, $parts['html'], $headers, $attachments );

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
		$lang  = isset( $d['lang'] ) ? $d['lang'] : 'fr';
		$notes = [];
		if ( $with_terms && ! empty( $o['terms_url'] ) ) {
			$label   = ( 'en' === $lang && ! empty( $o['terms_label_en'] ) ) ? $o['terms_label_en'] : $o['terms_label'];
			$notes[] = '<a href="' . esc_url( $o['terms_url'] ) . '" style="color:inherit;">' . esc_html( $label ) . '</a>';
		}
		return $notes;
	}

	private static function subject_prefix( array $d ) {
		return ( 'live' !== $d['mode'] ) ? '[' . TSRP_Settings::mode_label( $d['mode'] ) . '] ' : '';
	}

	/** Lignes du récapitulatif communes à tous les e-mails client. */
	private static function base_rows( array $d ) {
		$l    = $d['lang'];
		$rows = [
			TSRP_I18n::t( 'Prestation', $l ) => $d['label'],
			TSRP_I18n::t( 'Type', $l )       => TSRP_I18n::type_label( $d['type'], $l ),
		];
		if ( 'acompte' === $d['type'] && $d['total'] > 0 && $d['pct'] > 0 ) {
			$rows[ TSRP_I18n::t( 'Calcul', $l ) ] = TSRP_I18n::f( '%1$s %% de %2$s', $l, ( 'en' === $l ? (string) $d['pct'] : str_replace( '.', ',', (string) $d['pct'] ) ), TSRP_Payments::format_amount( $d['total'], $d['currency'], $l ) );
		}
		$rows[ TSRP_I18n::t( 'Montant', $l ) ] = TSRP_Payments::format_amount( $d['amount'], $d['currency'], $l );
		return $rows;
	}

	/* ------------------------------------------------------------------ */
	/* Envois                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Demande de paiement envoyée au client (ou relance).
	 */
	public static function send_request( $id, $reminder = false ) {
		$d = TSRP_Payments::data( $id );
		if ( ! is_email( $d['client_email'] ) || $d['amount'] < 50 || '' === $d['token'] ) {
			self::$last_error = 'Informations client ou montant incomplets.';
			return false;
		}
		$mail = self::compose_request( $d, $reminder );
		$sent = self::deliver( $d['client_email'], $mail['subject'], $mail['parts'] );

		if ( $sent ) {
			update_post_meta( $id, '_tsrp_email_sent_at', current_time( 'mysql' ) );
			if ( ! get_post_meta( $id, '_tsrp_first_sent_at', true ) ) {
				update_post_meta( $id, '_tsrp_first_sent_at', current_time( 'mysql' ) );
			}
			TSRP_Payments::log( $id, ( $reminder ? 'Relance envoyée à ' : 'E-mail de demande envoyé à ' ) . $d['client_email'] . '.' );
		} else {
			TSRP_Payments::log( $id, 'Échec de l’envoi de l’e-mail à ' . $d['client_email'] . '. ' . self::$last_error );
		}
		return $sent;
	}

	/**
	 * Les fonctions compose_* construisent un e-mail sans l’envoyer : l’envoi et l’aperçu
	 * des réglages partagent le même code.
	 *
	 * @return array [ subject, parts ].
	 */
	private static function compose_request( array $d, $reminder ) {
		$l      = $d['lang'];
		$tk     = self::tokens( $d );
		$type   = $d['type'];
		$amount = TSRP_Payments::format_amount( $d['amount'], $d['currency'], $l );
		$url    = TSRP_Frontend::payment_url( $d['token'] );

		$cmode   = ( 'caution' === $type ) ? $d['caution_mode'] : 'payment';
		$notes   = [];
		$explain = self::caution_explain( $cmode, $amount, $l );
		if ( '' !== $explain ) {
			$notes[] = esc_html( $explain );
		}
		$notes[] = esc_html( strtr( self::setting_text( 'note', $type, $l ), $tk ) );
		$notes[] = esc_html( TSRP_I18n::t( 'Ce lien est personnel et sécurisé. Le paiement par carte est traité par Stripe : nous ne conservons jamais vos coordonnées bancaires.', $l ) );
		foreach ( self::common_notes( $d ) as $n ) {
			$notes[] = $n;
		}

		$titles = [
			'caution' => 'Votre demande de caution',
			'solde'   => 'Votre demande de solde',
			'acompte' => 'Votre demande d’acompte',
		];
		$title  = TSRP_I18n::t( isset( $titles[ $type ] ) ? $titles[ $type ] : $titles['acompte'], $l );
		$paras  = self::lines( strtr( self::setting_text( 'intro', $type, $l ), $tk ) );
		if ( $reminder ) {
			$title = TSRP_I18n::f( 'Rappel : %s', $l, $title );
			array_unshift( $paras, TSRP_I18n::t( 'Petit rappel : cette demande n’est pas encore réglée.', $l ) );
		}

		$rows = self::base_rows( $d );
		if ( '' !== $d['due'] ) {
			$rows[ TSRP_I18n::t( 'À régler avant le', $l ) ] = TSRP_I18n::date( $d['due'], $l );
		}
		$rows[ TSRP_I18n::t( 'Référence', $l ) ] = $d['ref'];

		$parts = self::build(
			[
				'title'      => $title,
				'preheader'  => TSRP_I18n::f( '%1$s de %2$s – lien de paiement sécurisé', $l, TSRP_I18n::type_label( $type, $l ), $amount ),
				'greeting'   => TSRP_I18n::f( 'Bonjour %s,', $l, $d['client_name'] ),
				'paragraphs' => $paras,
				'quote'      => $reminder ? '' : $d['message'],
				'rows'       => $rows,
				'cta'        => [
					'label' => self::cta_label( $type, $cmode, $amount, $l ),
					'url'   => $url,
				],
				'notes'      => $notes,
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);

		$subject = strtr( self::setting_text( 'subject', $type, $l ), $tk );
		if ( $reminder ) {
			$subject = TSRP_I18n::f( 'Rappel : %s', $l, $subject );
		}
		return [
			'subject' => self::subject_prefix( $d ) . $subject,
			'parts'   => $parts,
		];
	}

	/**
	 * Explication de la caution selon son mode (page de paiement et e-mail).
	 */
	public static function caution_explain( $cmode, $amount, $lang = 'fr' ) {
		if ( 'empreinte' === $cmode ) {
			return TSRP_I18n::f( 'Empreinte bancaire : le montant de %s est bloqué sur votre carte, mais pas débité. Il est libéré après la prestation, sauf casse ou éléments manquants.', $lang, $amount );
		}
		if ( 'carte' === $cmode ) {
			return TSRP_I18n::f( 'Votre carte est simplement enregistrée : rien n’est débité ni bloqué. Seuls la casse ou les éléments manquants constatés pourront l’être, dans la limite de %s.', $lang, $amount );
		}
		return '';
	}

	public static function cta_label( $type, $cmode, $amount, $lang = 'fr' ) {
		if ( 'solde' === $type ) {
			return TSRP_I18n::f( 'Régler le solde – %s', $lang, $amount );
		}
		if ( 'caution' !== $type ) {
			return TSRP_I18n::f( 'Régler l’acompte – %s', $lang, $amount );
		}
		if ( 'empreinte' === $cmode ) {
			return TSRP_I18n::f( 'Déposer l’empreinte bancaire – %s', $lang, $amount );
		}
		if ( 'carte' === $cmode ) {
			return TSRP_I18n::t( 'Enregistrer ma carte pour la caution', $lang );
		}
		return TSRP_I18n::f( 'Régler la caution – %s', $lang, $amount );
	}

	/**
	 * E-mail au client à chaque étape : paiement reçu, empreinte déposée, carte enregistrée,
	 * caution débitée ou libérée, remboursement (total ou partiel).
	 *
	 * @param array $ctx cents : montant du dernier débit ou remboursement ; event : refund_partial ; reason : motif.
	 */
	public static function send_status_client( $id, array $ctx = [] ) {
		$o = TSRP_Settings::all();
		$d = TSRP_Payments::data( $id );
		if ( ! is_email( $d['client_email'] ) ) {
			return false;
		}
		$event = isset( $ctx['event'] ) ? $ctx['event'] : $d['status'];
		if ( in_array( $event, [ 'refunded', 'refund_partial' ], true ) && empty( $o['email_on_refund'] ) ) {
			return false;
		}
		$file = in_array( $event, [ 'paid', 'debited' ], true ) ? TSRP_Receipt::write_temp( $id ) : '';
		$mail = self::compose_status( $d, $event, isset( $ctx['cents'] ) ? (int) $ctx['cents'] : 0, '' !== $file, isset( $ctx['reason'] ) ? $ctx['reason'] : [] );
		$sent = $mail && self::deliver( $d['client_email'], $mail['subject'], $mail['parts'], $file ? [ $file ] : [] );
		if ( $file ) {
			wp_delete_file( $file );
		}
		return $sent;
	}

	/**
	 * @param string $event   Étape (statut de la demande, ou refund_partial).
	 * @param int    $cents   Montant du dernier débit ou remboursement.
	 * @param bool   $receipt Le reçu est joint : l’e-mail l’annonce.
	 * @param array  $reason  Motif du débit ou du remboursement.
	 * @return array|false [ subject, parts ], ou faux si cette étape n’a pas d’e-mail.
	 */
	private static function compose_status( array $d, $event, $cents, $receipt, $reason = [] ) {
		$l       = $d['lang'];
		$tk      = self::tokens( $d );
		$fmt     = function ( $cents ) use ( $d, $l ) {
			return TSRP_Payments::format_amount( $cents, $d['currency'], $l );
		};
		$amount  = $fmt( $d['amount'] );
		$notes   = [];

		switch ( $event ) {
			case 'paid':
				$title   = TSRP_I18n::t( 'Paiement bien reçu', $l );
				$keys    = [
					'caution' => 'Nous avons bien reçu votre caution de %s. Merci !',
					'solde'   => 'Nous avons bien reçu votre règlement du solde de %s. Merci pour votre confiance !',
					'acompte' => 'Nous avons bien reçu votre acompte de %s. Merci pour votre confiance !',
				];
				$paras   = [ TSRP_I18n::f( isset( $keys[ $d['type'] ] ) ? $keys[ $d['type'] ] : $keys['acompte'], $l, $amount ) ];
				if ( $receipt ) {
					$paras[] = TSRP_I18n::t( 'Votre reçu est joint à cet e-mail (PDF).', $l );
				}
				$notes[] = esc_html( strtr( self::setting_text( 'note', $d['type'], $l ), $tk ) );
				$subject = $title;
				break;
			case 'authorized':
				$title   = TSRP_I18n::t( 'Empreinte bancaire enregistrée', $l );
				$paras   = [ TSRP_I18n::f( 'Merci ! Votre empreinte bancaire de %s est bien enregistrée. Ce montant est bloqué sur votre carte, mais il n’est pas débité.', $l, $amount ), TSRP_I18n::t( 'Il sera libéré après la prestation, sauf casse ou éléments manquants.', $l ) ];
				$notes[] = esc_html( strtr( self::setting_text( 'note', 'caution', $l ), $tk ) );
				$subject = TSRP_I18n::t( 'Votre caution est enregistrée', $l );
				break;
			case 'card_saved':
				$title   = TSRP_I18n::t( 'Carte enregistrée pour la caution', $l );
				$paras   = [ TSRP_I18n::t( 'Merci ! Votre carte est bien enregistrée pour la caution. Rien n’a été débité.', $l ), TSRP_I18n::f( 'Seuls la casse ou les éléments manquants constatés après la prestation pourraient l’être, dans la limite de %s. Nous vous préviendrons dans ce cas.', $l, $amount ) ];
				$notes[] = esc_html( strtr( self::setting_text( 'note', 'caution', $l ), $tk ) );
				$subject = TSRP_I18n::t( 'Votre caution est enregistrée', $l );
				break;
			case 'debited':
				$title   = TSRP_I18n::t( 'Débit de la caution', $l );
				$paras   = [ TSRP_I18n::f( 'Suite à la prestation, nous avons débité %1$s sur votre caution de %2$s (casse ou éléments manquants).', $l, $fmt( $cents ? $cents : $d['debited'] ), $amount ), TSRP_I18n::t( 'N’hésitez pas à nous contacter pour toute question.', $l ) ];
				$subject = TSRP_I18n::t( 'Débit de votre caution', $l );
				break;
			case 'released':
				$title   = TSRP_I18n::t( 'Caution libérée', $l );
				$paras   = [ TSRP_I18n::f( 'Bonne nouvelle : votre caution de %s est libérée. Aucun montant n’a été débité.', $l, $amount ), TSRP_I18n::t( 'Merci encore pour votre confiance !', $l ) ];
				$subject = TSRP_I18n::t( 'Votre caution est libérée', $l );
				break;
			case 'refunded':
			case 'refund_partial':
				$back    = $cents ? $cents : ( $d['refunded'] ? $d['refunded'] : ( $d['debited'] ? $d['debited'] : $d['amount'] ) );
				$title   = TSRP_I18n::t( 'Remboursement effectué', $l );
				$paras   = [ TSRP_I18n::f( 'Nous avons remboursé %s sur le moyen de paiement utilisé. Selon votre banque, le crédit apparaît sur votre compte sous quelques jours ouvrés.', $l, $fmt( $back ) ) ];
				$subject = $title;
				break;
			default:
				return false;
		}
		$why = TSRP_Payments::reason_text( $reason, $l );
		if ( '' !== $why ) {
			array_splice( $paras, 1, 0, [ TSRP_I18n::f( 'Motif : %s', $l, $why ) ] );
		}

		$rows = self::base_rows( $d );
		if ( $d['debited'] ) {
			$rows[ TSRP_I18n::t( 'Montant débité', $l ) ] = $fmt( $d['debited'] );
		}
		if ( $d['refunded'] ) {
			$rows[ TSRP_I18n::t( 'Montant remboursé', $l ) ] = $fmt( $d['refunded'] );
		}
		$rows[ TSRP_I18n::t( 'Référence', $l ) ] = $d['ref'];

		$parts = self::build(
			[
				'title'      => $title,
				'preheader'  => $paras[0],
				'greeting'   => TSRP_I18n::f( 'Bonjour %s,', $l, $d['client_name'] ),
				'paragraphs' => $paras,
				'rows'       => $rows,
				'notes'      => $notes,
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);

		return [
			'subject' => self::subject_prefix( $d ) . $subject . ' – ' . TSRP_Settings::get( 'brand_name' ),
			'parts'   => $parts,
		];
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
		$mail = self::compose_admin( TSRP_Payments::data( $id ) );
		return self::deliver( $o['notify_email'], $mail['subject'], $mail['parts'] );
	}

	private static function compose_admin( array $d ) {
		$amount = TSRP_Payments::format_amount( $d['amount'], $d['currency'] );
		$status = TSRP_Payments::status_label( $d['status'] );
		$type   = TSRP_Payments::type_label( $d['type'] );

		$parts = self::build(
			[
				'title'      => $status,
				'preheader'  => $type . ' de ' . $amount . ' – ' . $d['client_name'],
				'paragraphs' => [ $type . ' de ' . $amount . ' – ' . $d['client_name'] . ' : ' . ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $status ) : strtolower( $status ) ) . '.' ],
				'rows'       => [
					'Client'     => $d['client_name'],
					'E-mail'     => $d['client_email'],
					'Prestation' => $d['label'],
					'Type'       => $type,
					'Montant'    => $amount,
					'Référence'  => $d['ref'],
				],
				'cta'        => [
					'label' => 'Voir la demande',
					'url'   => admin_url( 'post.php?post=' . (int) $d['id'] . '&action=edit' ),
				],
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);

		return [
			'subject' => self::subject_prefix( $d ) . $status . ' – ' . $type . ' ' . $amount . ' – ' . $d['client_name'],
			'parts'   => $parts,
		];
	}

	/* ------------------------------------------------------------------ */
	/* Aperçu dans les réglages                                            */
	/* ------------------------------------------------------------------ */

	/** E-mails proposés dans l’aperçu, par groupe. */
	public static function preview_choices() {
		return [
			'Demandes'      => [
				'request_acompte' => 'Demande d’acompte',
				'request_solde'   => 'Demande de solde',
				'request_caution' => 'Demande de caution',
				'reminder'        => 'Relance',
			],
			'Confirmations' => [
				'paid'       => 'Paiement reçu',
				'authorized' => 'Empreinte bancaire déposée',
				'card_saved' => 'Carte enregistrée',
			],
			'Après l’événement' => [
				'released'       => 'Caution libérée',
				'debited'        => 'Caution débitée',
				'refund_partial' => 'Remboursement partiel',
				'refunded'       => 'Remboursement total',
			],
			'Pour vous'     => [
				'admin' => 'Notification de paiement',
			],
		];
	}

	/**
	 * E-mail d’exemple, tel que le recevrait un client en mode live. Rien n’est envoyé.
	 *
	 * @return array|false [ subject, html, from, off ].
	 */
	public static function preview( $key, $lang ) {
		$o = TSRP_Settings::all();
		$d = array_merge(
			TSRP_Payments::data( 0 ), // Toutes les clés, avec leurs valeurs par défaut.
			[
				'client_name'  => 'Camille Martin',
				'client_email' => 'camille@example.com',
				'label'        => ( 'en' === $lang ) ? 'Demonstration service – June 12, 2027' : 'Prestation de démonstration – 12 juin 2027',
				'message'      => ( 'en' === $lang ) ? 'Looking forward to preparing this day with you.' : 'Au plaisir de préparer cette journée avec vous.',
				'type'         => 'acompte',
				'amount'       => 45000,
				'mode'         => 'live',
				'lang'         => ( 'en' === $lang ) ? 'en' : 'fr',
				'total'        => 150000,
				'pct'          => 30,
				'due'          => wp_date( 'Y-m-d', time() + 14 * DAY_IN_SECONDS ),
				'status'       => 'paid',
			]
		);
		$caution = [
			'type'   => 'caution',
			'amount' => 50000,
		];
		$off     = false;
		switch ( $key ) {
			case 'request_acompte':
			case 'reminder':
				$mail = self::compose_request( $d, 'reminder' === $key );
				$off  = 'reminder' === $key && '' === (string) $o['reminder_days'];
				break;
			case 'request_solde':
				$mail = self::compose_request( array_merge( $d, [ 'type' => 'solde', 'amount' => 105000 ] ), false );
				break;
			case 'request_caution':
				$mail = self::compose_request( array_merge( $d, $caution ), false );
				break;
			case 'paid':
				$mail = self::compose_status( $d, $key, 0, true );
				break;
			case 'authorized':
			case 'card_saved':
			case 'released':
				$mail = self::compose_status( array_merge( $d, $caution ), $key, 0, false );
				break;
			case 'debited':
				$mail = self::compose_status( array_merge( $d, $caution, [ 'debited' => 12000 ] ), $key, 12000, true, [ 'key' => 'casse', 'detail' => 'en' === $lang ? '2 glass vases' : '2 vases en verre' ] );
				break;
			case 'refund_partial':
			case 'refunded':
				$back = ( 'refunded' === $key ) ? $d['amount'] : 10000;
				$mail = self::compose_status( array_merge( $d, [ 'refunded' => $back ] ), $key, $back, false );
				$off  = empty( $o['email_on_refund'] );
				break;
			case 'admin':
				$mail = self::compose_admin( $d );
				$off  = empty( $o['notify_on_paid'] ) || ! is_email( $o['notify_email'] );
				break;
			default:
				return false;
		}
		return [
			'subject' => $mail['subject'],
			'html'    => $mail['parts']['html'],
			'from'    => (string) $o['from_name'],
			'off'     => $off,
		];
	}

	/**
	 * Avertissement à l’administrateur (empreinte bientôt expirée…).
	 */
	public static function send_admin_notice( $id, $title, $text ) {
		$o = TSRP_Settings::all();
		if ( ! is_email( $o['notify_email'] ) ) {
			return false;
		}
		$d     = TSRP_Payments::data( $id );
		$parts = self::build(
			[
				'title'      => $title,
				'preheader'  => $text,
				'paragraphs' => [ $text ],
				'rows'       => [
					'Client'     => $d['client_name'],
					'Prestation' => $d['label'],
					'Montant'    => TSRP_Payments::format_amount( $d['amount'], $d['currency'] ),
					'Référence'  => $d['ref'],
				],
				'cta'        => [
					'label' => 'Ouvrir la demande',
					'url'   => admin_url( 'post.php?post=' . (int) $id . '&action=edit' ),
				],
				'test'       => ( 'live' !== $d['mode'] ),
			]
		);
		return self::deliver( $o['notify_email'], self::subject_prefix( $d ) . $title . ' – ' . $d['ref'] . ' – ' . $d['client_name'], $parts );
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
			'lang'        => 'fr',
		];
		$tk     = self::tokens( $sample );
		$amount = TSRP_Payments::format_amount( 50000, $o['currency'] );

		$notes = [ esc_html( strtr( $o['note_acompte'], $tk ) ), 'Ce lien est personnel et sécurisé. Le paiement par carte est traité par Stripe : nous ne conservons jamais vos coordonnées bancaires.' ];
		$notes = array_merge( $notes, self::common_notes( [] ) );
		$parts = self::build(
			[
				'title'      => 'Votre demande d’acompte',
				'preheader'  => 'Exemple d’e-mail de demande de paiement',
				'greeting'   => 'Bonjour ' . $sample['client_name'] . ',',
				'paragraphs' => self::lines( strtr( $o['intro_acompte'], $tk ) ),
				'quote'      => 'Au plaisir de préparer cette journée avec vous.',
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
