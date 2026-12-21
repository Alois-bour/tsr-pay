<?php
/**
 * Demandes de paiement : type de contenu, formulaire, liste, actions d’administration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Payments {

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register_post_type' ] );
		add_action( 'add_meta_boxes_' . TSRP_CPT, [ __CLASS__, 'add_meta_boxes' ] );
		add_filter( 'wp_insert_post_data', [ __CLASS__, 'filter_post_data' ], 10, 2 );
		add_action( 'save_post_' . TSRP_CPT, [ __CLASS__, 'save' ], 10, 2 );
		add_filter( 'manage_' . TSRP_CPT . '_posts_columns', [ __CLASS__, 'columns' ] );
		add_action( 'manage_' . TSRP_CPT . '_posts_custom_column', [ __CLASS__, 'column_content' ], 10, 2 );
		add_filter( 'post_row_actions', [ __CLASS__, 'row_actions' ], 10, 2 );
		add_filter( 'post_updated_messages', [ __CLASS__, 'updated_messages' ] );
		add_action( 'restrict_manage_posts', [ __CLASS__, 'filters_ui' ] );
		add_action( 'pre_get_posts', [ __CLASS__, 'filters_query' ] );
		add_filter( 'views_edit-' . TSRP_CPT, [ __CLASS__, 'dashboard' ] );
		add_filter( 'posts_search', [ __CLASS__, 'search' ], 10, 2 );
		add_action( 'admin_post_tsrp_export', [ __CLASS__, 'action_export' ] );
		add_filter( 'admin_body_class', [ __CLASS__, 'admin_body_class' ] );

		add_action( 'admin_post_tsrp_send_email', [ __CLASS__, 'action_send_email' ] );
		add_action( 'admin_post_tsrp_sync', [ __CLASS__, 'action_sync' ] );
		add_action( 'admin_post_tsrp_refund', [ __CLASS__, 'action_refund' ] );
		add_action( 'admin_post_tsrp_cancel', [ __CLASS__, 'action_cancel' ] );
		add_action( 'admin_post_tsrp_release', [ __CLASS__, 'action_release' ] );
		add_action( 'admin_footer', [ __CLASS__, 'money_dialog' ] );
		add_action( 'admin_post_tsrp_debit', [ __CLASS__, 'action_debit' ] );
		add_action( 'admin_post_tsrp_resolve', [ __CLASS__, 'action_resolve' ] );
		add_action( 'admin_post_tsrp_remove_card', [ __CLASS__, 'action_remove_card' ] );
		add_action( 'admin_post_tsrp_receipt', [ __CLASS__, 'action_receipt' ] );
		add_action( 'admin_post_tsrp_new_solde', [ __CLASS__, 'action_new_solde' ] );
		add_action( 'admin_post_tsrp_new_caution', [ __CLASS__, 'action_new_caution' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Libellés et données                                                 */
	/* ------------------------------------------------------------------ */

	public static function statuses() {
		return [
			'pending'    => 'En attente de paiement',
			'paid'       => 'Payé',
			'authorized' => 'Empreinte déposée',
			'card_saved' => 'Carte enregistrée',
			'processing' => 'Traitement en cours',
			'debited'    => 'Caution débitée',
			'released'   => 'Caution libérée',
			'refunded'   => 'Remboursé',
			'cancelled'  => 'Annulé',
		];
	}

	public static function caution_modes() {
		return [
			'empreinte' => 'Empreinte bancaire (montant bloqué, non débité, 7 jours max.)',
			'carte'     => 'Carte enregistrée (débitée seulement en cas de casse)',
			'payment'   => 'Paiement remboursable (débité, puis remboursé)',
		];
	}

	public static function mode_badge( $mode ) {
		if ( 'live' === $mode ) {
			return '';
		}
		return ' <span class="tsrp-badge tsrp-badge-test">' . esc_html( TSRP_Settings::mode_label( $mode ) ) . '</span>';
	}

	public static function types() {
		return [
			'acompte' => 'Acompte',
			'solde'   => 'Solde',
			'caution' => 'Caution',
		];
	}

	public static function type_label( $type ) {
		$types = self::types();
		return isset( $types[ $type ] ) ? $types[ $type ] : 'Paiement';
	}

	public static function status_label( $status ) {
		$all = self::statuses();
		return isset( $all[ $status ] ) ? $all[ $status ] : $status;
	}

	public static function reference( $id ) {
		return 'TSR-' . str_pad( (string) (int) $id, 4, '0', STR_PAD_LEFT );
	}

	public static function status( $id ) {
		$status = get_post_meta( $id, '_tsrp_status', true );
		return $status ? $status : 'pending';
	}

	public static function mode_of( $id ) {
		$mode = get_post_meta( $id, '_tsrp_mode', true );
		return in_array( $mode, [ 'simulation', 'test', 'live' ], true ) ? $mode : 'test';
	}

	public static function data( $id ) {
		$m = function ( $key, $default = '' ) use ( $id ) {
			$value = get_post_meta( $id, '_tsrp_' . $key, true );
			return ( '' === $value || false === $value ) ? $default : $value;
		};
		return [
			'id'           => (int) $id,
			'ref'          => self::reference( $id ),
			'client_name'  => (string) $m( 'client_name' ),
			'client_email' => (string) $m( 'client_email' ),
			'type'         => (string) $m( 'type', 'acompte' ),
			'amount'       => (int) $m( 'amount', 0 ),
			'currency'     => (string) $m( 'currency', TSRP_Settings::get( 'currency' ) ),
			'label'        => (string) $m( 'label' ),
			'message'      => (string) $m( 'message' ),
			'token'        => (string) $m( 'token' ),
			'status'       => (string) $m( 'status', 'pending' ),
			'mode'         => self::mode_of( $id ),
			'session_id'   => (string) $m( 'session_id' ),
			'intent'       => (string) $m( 'payment_intent' ),
			'paid_at'      => (string) $m( 'paid_at' ),
			'refunded_at'  => (string) $m( 'refunded_at' ),
			'email_sent'   => (string) $m( 'email_sent_at' ),
			'caution_mode' => (string) $m( 'caution_mode', TSRP_Settings::get( 'caution_mode' ) ),
			'total'        => (int) $m( 'total', 0 ),
			'pct'          => (float) $m( 'pct', 0 ),
			'debited'      => (int) $m( 'debited', 0 ),
			'secured_at'   => (string) $m( 'secured_at' ),
			'released_at'  => (string) $m( 'released_at' ),
			'created'      => (string) get_post_field( 'post_date', $id ),
			'lang'         => ( 'en' === $m( 'lang' ) ) ? 'en' : 'fr',
			'due'          => (string) $m( 'due' ),
			'dossier'      => (int) $m( 'dossier', (int) $id ),
			'refunded'     => (int) $m( 'refunded_amount', 0 ),
			'debits'       => is_array( get_post_meta( $id, '_tsrp_debits', true ) ) ? get_post_meta( $id, '_tsrp_debits', true ) : [],
			'card_removed' => (bool) $m( 'card_removed', false ),
			'consent'      => is_array( $m( 'consent' ) ) ? $m( 'consent' ) : [], // at, text, url.
		];
	}

	public static function currency_symbol( $currency ) {
		$currency = strtolower( (string) $currency );
		$symbols  = [ 'eur' => '€', 'chf' => 'CHF', 'gbp' => '£', 'usd' => '$' ];
		return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : strtoupper( $currency );
	}

	/**
	 * Montant lisible : « 1 250,00 € » en français, « €1,250.00 » en anglais.
	 */
	public static function format_amount( $cents, $currency = 'eur', $lang = 'fr' ) {
		$currency = strtolower( (string) $currency );
		$symbol   = self::currency_symbol( $currency );
		if ( 'en' === $lang ) {
			return $symbol . ( 'chf' === $currency ? "\u{00A0}" : '' ) . number_format( $cents / 100, 2, '.', ',' );
		}
		$number = number_format_i18n( $cents / 100, 2 );
		if ( in_array( $currency, [ 'eur', 'chf' ], true ) ) {
			return $number . "\u{00A0}" . $symbol;
		}
		return $symbol . $number;
	}

	/**
	 * Convertit « 1 250,50 », « 1.250,50 », « 1,250.50 » ou « 1.250 » en centimes.
	 *
	 * Avec deux séparateurs, le dernier est la décimale ; un séparateur répété,
	 * ou un point suivi d’exactement 3 chiffres, sépare les milliers.
	 */
	public static function parse_amount( $raw ) {
		$raw = preg_replace( '/[^0-9,\.]/', '', (string) $raw );
		if ( '' === $raw ) {
			return 0;
		}
		$last_comma = strrpos( $raw, ',' );
		$last_dot   = strrpos( $raw, '.' );
		if ( false !== $last_comma && false !== $last_dot ) {
			$dec = max( $last_comma, $last_dot );
			$raw = preg_replace( '/[,\.]/', '', substr( $raw, 0, $dec ) ) . '.' . substr( $raw, $dec + 1 );
		} elseif ( false !== $last_comma || false !== $last_dot ) {
			$sep   = ( false !== $last_comma ) ? ',' : '.';
			$parts = explode( $sep, $raw );
			if ( count( $parts ) > 2 || ( '.' === $sep && 3 === strlen( $parts[1] ) ) ) {
				$raw = implode( '', $parts );
			} else {
				$raw = $parts[0] . '.' . $parts[1];
			}
		}
		if ( ! is_numeric( $raw ) ) {
			return 0;
		}
		return (int) round( (float) $raw * 100 );
	}

	public static function find_id_by_token( $token ) {
		$ids = get_posts(
			[
				'post_type'      => TSRP_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'   => '_tsrp_token',
						'value' => $token,
					],
				],
			]
		);
		return $ids ? (int) $ids[0] : 0;
	}

	public static function find_id_by_meta( $key, $value ) {
		$ids = get_posts(
			[
				'post_type'      => TSRP_CPT,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'   => $key,
						'value' => $value,
					],
				],
			]
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Accord du client, enregistré quand il part payer. Une seule page de paiement étant
	 * ouverte à la fois, le dernier accord est celui du paiement.
	 */
	public static function record_consent( $id, $text, $url ) {
		update_post_meta(
			$id,
			'_tsrp_consent',
			wp_slash(
				[
					'at'   => current_time( 'mysql' ),
					'text' => html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ),
					'url'  => esc_url_raw( $url ),
				]
			)
		);
		self::log( $id, 'Conditions acceptées par le client.' );
	}

	/** Caution débitée en plusieurs fois : retrouve la demande par l’un de ses paiements. */
	public static function find_id_by_debit( $intent ) {
		if ( '' === (string) $intent ) {
			return 0;
		}
		$ids = get_posts(
			[
				'post_type'      => TSRP_CPT,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'     => '_tsrp_debits',
						'value'   => '"' . $intent . '"',
						'compare' => 'LIKE',
					],
				],
			]
		);
		return $ids ? (int) $ids[0] : 0;
	}

	public static function log( $id, $message ) {
		$log = get_post_meta( $id, '_tsrp_log', true );
		if ( ! is_array( $log ) ) {
			$log = [];
		}
		$log[] = [
			'time' => time(),
			'msg'  => (string) $message,
		];
		update_post_meta( $id, '_tsrp_log', array_slice( $log, -60 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Dossiers (acompte, solde et caution d’une même prestation)          */
	/* ------------------------------------------------------------------ */

	/**
	 * Demandes du dossier, la demande d’origine en premier.
	 */
	public static function dossier_ids( $dossier ) {
		$dossier = (int) $dossier;
		$ids     = get_posts(
			[
				'post_type'      => TSRP_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'   => '_tsrp_dossier',
						'value' => $dossier,
					],
				],
			]
		);
		if ( TSRP_CPT === get_post_type( $dossier ) && 'publish' === get_post_status( $dossier ) ) {
			array_unshift( $ids, $dossier );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Somme déjà réglée sur la prestation (acomptes et soldes payés, remboursements déduits).
	 */
	public static function dossier_paid( $dossier, $exclude = 0 ) {
		$sum = 0;
		foreach ( self::dossier_ids( $dossier ) as $id ) {
			if ( (int) $exclude === $id ) {
				continue;
			}
			$d = self::data( $id );
			if ( 'caution' !== $d['type'] && in_array( $d['status'], [ 'paid', 'refunded' ], true ) ) {
				$sum += max( 0, $d['amount'] - $d['refunded'] );
			}
		}
		return $sum;
	}

	/**
	 * Total de la prestation : celui saisi sur une demande du dossier (le plus récent).
	 */
	public static function dossier_total( $dossier ) {
		$total = 0;
		foreach ( self::dossier_ids( $dossier ) as $id ) {
			$t = (int) get_post_meta( $id, '_tsrp_total', true );
			if ( $t > 0 ) {
				$total = $t;
			}
		}
		return $total;
	}

	/* ------------------------------------------------------------------ */
	/* Pages de paiement (sessions Checkout)                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Sessions de paiement encore susceptibles d’être réglées par le client.
	 */
	public static function sessions( $id ) {
		$list = get_post_meta( $id, '_tsrp_sessions', true );
		$list = is_array( $list ) ? array_values( $list ) : [];
		$last = (string) get_post_meta( $id, '_tsrp_session_id', true );
		if ( '' !== $last && ! in_array( $last, $list, true ) ) {
			$list[] = $last;
		}
		return $list;
	}

	public static function add_session( $id, $sid ) {
		$list   = self::sessions( $id );
		$list[] = (string) $sid;
		update_post_meta( $id, '_tsrp_sessions', array_slice( array_values( array_unique( $list ) ), -20 ) );
		update_post_meta( $id, '_tsrp_session_id', (string) $sid );
	}

	/**
	 * Ferme les pages de paiement encore ouvertes (nouvelle page, montant modifié, annulation…).
	 * Une session déjà réglée est enregistrée au passage.
	 *
	 * @param int    $id      Demande.
	 * @param bool   $running Mis à vrai si le client a déjà validé un paiement, en cours chez sa banque.
	 * @param string $skip    Session à laisser telle quelle (celle qui vient d’être réglée).
	 * @return bool Vrai si plus aucune session ne peut être réglée.
	 */
	public static function expire_sessions( $id, &$running = false, $skip = '' ) {
		$kept = [];
		$ok   = true;
		foreach ( self::sessions( $id ) as $sid ) {
			if ( $sid === $skip ) {
				$kept[] = $sid;
				continue;
			}
			$res = TSRP_Stripe::expire_session( $sid );
			if ( ! is_wp_error( $res ) ) {
				continue;
			}
			if ( 'tsrp_no_key' === $res->get_error_code() && 'live' !== TSRP_Stripe::session_mode( $sid ) ) {
				continue; // Clé de test retirée : aucun argent réel ne peut passer par cette page.
			}
			// Plus ouverte (payée ou expirée) ou Stripe injoignable : on relit la session.
			$session = self::sync( $id, $sid );
			$state   = ( ! is_wp_error( $session ) && isset( $session['status'] ) ) ? $session['status'] : '';
			if ( is_wp_error( $session ) || 'open' === $state ) {
				$ok     = false;
				$kept[] = $sid;
				self::log( $id, 'Impossible de fermer une page de paiement Stripe : ' . ( is_wp_error( $session ) ? $session->get_error_message() : $res->get_error_message() ) );
			} elseif ( 'complete' === $state && ! self::payment_failed( $session ) ) {
				// Réglée, ou validée par le client et en attente de la banque (SEPA) : à ne surtout pas oublier.
				$kept[] = $sid;
				if ( in_array( self::status( $id ), [ 'pending', 'cancelled' ], true ) ) {
					$ok      = false;
					$running = true;
				}
			}
		}
		update_post_meta( $id, '_tsrp_sessions', $kept );
		if ( $kept ) {
			update_post_meta( $id, '_tsrp_session_id', end( $kept ) );
		} else {
			delete_post_meta( $id, '_tsrp_session_id' );
		}
		return $ok;
	}

	/** Paiement validé par le client, puis refusé par sa banque (moyen de paiement différé). */
	private static function payment_failed( array $session ) {
		$pi = isset( $session['payment_intent'] ) ? $session['payment_intent'] : null;
		return is_array( $pi ) && isset( $pi['status'] ) && in_array( $pi['status'], [ 'requires_payment_method', 'canceled' ], true );
	}

	/* ------------------------------------------------------------------ */
	/* Paiements en double                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Paiements reçus en trop, encore à rembourser dans Stripe.
	 */
	public static function duplicates( $id ) {
		$list = get_post_meta( $id, '_tsrp_duplicates', true );
		return is_array( $list ) ? $list : [];
	}

	/**
	 * Session réglée alors que la demande l’était déjà : alerte l’équipe, une seule fois.
	 * Le remboursement reste une décision humaine.
	 */
	private static function note_duplicate( $id, $sid, $intent, $cents, $hold ) {
		// Le premier traitement (webhook ou retour du client) est peut-être encore en train d’écrire
		// quelle session a été réglée : sans cette attente, un paiement unique passerait pour un doublon.
		for ( $try = 0; $try < 5; $try++ ) {
			wp_cache_delete( (int) $id, 'post_meta' );
			$paid_sid = (string) get_post_meta( $id, '_tsrp_paid_session', true );
			$d        = self::data( $id );
			if ( '' !== $paid_sid || '' !== $d['intent'] ) {
				break;
			}
			sleep( 1 );
		}
		$known    = array_merge( [ $d['intent'] ], wp_list_pluck( self::debits( $d ), 'intent' ) );
		$smode    = TSRP_Stripe::session_mode( $sid );
		if ( '' === $intent || $sid === $paid_sid || in_array( $intent, $known, true ) || ( 'live' !== $smode && 'live' === $d['mode'] ) ) {
			return;
		}
		// Clé unique en base : le webhook et le retour du client peuvent arriver en même temps.
		if ( ! add_option( 'tsrp_dup_' . md5( $intent ), $id, '', false ) ) {
			return;
		}
		$list            = self::duplicates( $id );
		$list[ $intent ] = [
			'cents' => (int) $cents,
			'hold'  => (bool) $hold,
			'mode'  => $smode,
		];
		update_post_meta( $id, '_tsrp_duplicates', $list );
		$amount = self::format_amount( $cents, $d['currency'] );
		$text   = $hold
			? sprintf( 'Le client a déposé une deuxième empreinte de %1$s (%2$s). Annulez-la dans Stripe : rien n’a été débité, mais le montant est bloqué deux fois sur sa carte.', $amount, $intent )
			: sprintf( 'Le client a payé %1$s une deuxième fois (%2$s). Remboursez ce deuxième paiement dans Stripe.', $amount, $intent );
		self::log( $id, 'Paiement en double. ' . $text );
		TSRP_Mailer::send_admin_notice( $id, 'Paiement en double', $text );
	}

	/**
	 * Retire l’alerte quand le doublon est remboursé ou annulé dans Stripe.
	 *
	 * @return bool|WP_Error Vrai si ce paiement est un doublon connu.
	 */
	public static function check_duplicate( $id, $intent ) {
		$list = self::duplicates( $id );
		if ( ! isset( $list[ $intent ] ) ) {
			return false;
		}
		$dup = $list[ $intent ];
		$pi  = TSRP_Stripe::request( 'GET', 'payment_intents/' . rawurlencode( $intent ), [], $dup['mode'] );
		if ( is_wp_error( $pi ) ) {
			return $pi;
		}
		$settled = isset( $pi['status'] ) && 'canceled' === $pi['status'];
		if ( ! $settled && ! $dup['hold'] ) {
			$refunded = TSRP_Stripe::refunded_amount( $dup['mode'], $intent );
			if ( is_wp_error( $refunded ) ) {
				return $refunded;
			}
			$settled = $refunded >= (int) $dup['cents'];
		}
		if ( $settled ) {
			unset( $list[ $intent ] );
			update_post_meta( $id, '_tsrp_duplicates', $list );
			self::log( $id, 'Paiement en double réglé dans Stripe (' . $intent . ').' );
		}
		return true;
	}

	/** Demande dont ce paiement est un doublon (0 : aucune). */
	public static function find_id_by_duplicate( $intent ) {
		$id = (int) get_option( 'tsrp_dup_' . md5( $intent ) );
		return ( $id && TSRP_CPT === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * Change le statut de façon atomique (évite le double traitement
	 * quand le webhook et le retour du client arrivent en même temps).
	 */
	public static function transition( $id, $from, $to ) {
		global $wpdb;
		$rows = $wpdb->update(
			$wpdb->postmeta,
			[ 'meta_value' => $to ],
			[
				'post_id'    => (int) $id,
				'meta_key'   => '_tsrp_status',
				'meta_value' => $from,
			]
		);
		wp_cache_delete( (int) $id, 'post_meta' );
		return ( 1 === (int) $rows );
	}

	/**
	 * Fait passer une demande en attente à « payé », « empreinte déposée » ou « carte enregistrée ».
	 */
	public static function complete( $id, $to, array $meta = [] ) {
		$moved = self::transition( $id, 'pending', $to );
		if ( ! $moved && self::transition( $id, 'cancelled', $to ) ) {
			$moved = true;
			self::log( $id, 'Attention : le paiement est arrivé alors que la demande était annulée. Elle est réactivée.' );
		}
		if ( ! $moved ) {
			return false;
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, sanitize_text_field( (string) $value ) );
		}
		$messages = [
			'paid'       => 'Paiement reçu.',
			'authorized' => 'Empreinte bancaire déposée : montant bloqué, non débité.',
			'card_saved' => 'Carte enregistrée pour la caution : rien n’est débité.',
		];
		self::log( $id, isset( $messages[ $to ] ) ? $messages[ $to ] : 'Statut : ' . $to );
		do_action( 'tsrp_payment_' . $to, $id );

		TSRP_Mailer::send_status_client( $id );
		TSRP_Mailer::send_paid_admin( $id );
		return true;
	}

	public static function mark_paid( $id, $intent = '', array $extra = [] ) {
		$meta = $extra + [ '_tsrp_paid_at' => current_time( 'mysql' ) ];
		if ( $intent ) {
			$meta['_tsrp_payment_intent'] = $intent;
		}
		return self::complete( $id, 'paid', $meta );
	}

	/**
	 * Débits d’une caution (un par débit ; ancien format : un seul débit sans liste).
	 */
	public static function debits( array $d ) {
		if ( $d['debits'] ) {
			return $d['debits'];
		}
		return $d['debited'] ? [ [ 'intent' => $d['intent'], 'cents' => $d['debited'], 'refunded' => $d['refunded'] ] ] : [];
	}

	/** Montant encore remboursable. */
	public static function refundable( array $d ) {
		if ( 'paid' === $d['status'] ) {
			return max( 0, $d['amount'] - $d['refunded'] );
		}
		if ( 'debited' === $d['status'] ) {
			return max( 0, $d['debited'] - $d['refunded'] );
		}
		return 0;
	}

	/** Une carte enregistrée peut-elle encore être débitée ? */
	public static function can_debit_more( array $d ) {
		if ( in_array( $d['status'], [ 'authorized', 'card_saved' ], true ) ) {
			return true;
		}
		return 'debited' === $d['status'] && 'caution' === $d['type'] && 'carte' === $d['caution_mode'] && ! $d['card_removed'] && $d['debited'] < $d['amount'];
	}

	/**
	 * Interroge Stripe pour mettre à jour le statut d’une demande.
	 *
	 * @param int    $id  Demande.
	 * @param string $sid Session précise (sinon la dernière session créée).
	 * @return array|WP_Error Session Stripe.
	 */
	public static function sync( $id, $sid = '' ) {
		$sid = $sid ? $sid : (string) get_post_meta( $id, '_tsrp_session_id', true );
		if ( 0 === strpos( $sid, 'cs_sim_' ) ) {
			return new WP_Error( 'tsrp_sim', 'Mode simulation : rien à actualiser auprès de Stripe.' );
		}
		if ( ! $sid || ! preg_match( '/^cs_(test|live)_[A-Za-z0-9]+$/', $sid ) ) {
			return new WP_Error( 'tsrp_no_session', 'Aucune session de paiement Stripe n’est associée à cette demande.' );
		}

		$session = TSRP_Stripe::retrieve_session( $sid );
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$meta_id = isset( $session['metadata']['tsrp_payment_id'] ) ? (int) $session['metadata']['tsrp_payment_id'] : 0;
		if ( (int) $id !== $meta_id ) {
			return new WP_Error( 'tsrp_mismatch', 'Cette session Stripe ne correspond pas à la demande.' );
		}

		$now = current_time( 'mysql' );
		// Le paiement a eu lieu dans le mode de la session, qui devient celui de la demande.
		$smode = TSRP_Stripe::session_mode( $sid );

		// Carte enregistrée (mode « setup ») : aucun montant.
		if ( isset( $session['mode'] ) && 'setup' === $session['mode'] ) {
			if ( isset( $session['status'] ) && 'complete' === $session['status'] ) {
				$si       = isset( $session['setup_intent'] ) ? $session['setup_intent'] : null;
				$pm       = is_array( $si ) && isset( $si['payment_method'] ) ? $si['payment_method'] : '';
				$pm       = is_array( $pm ) ? ( isset( $pm['id'] ) ? $pm['id'] : '' ) : (string) $pm;
				$customer = isset( $session['customer'] ) ? $session['customer'] : '';
				$customer = is_array( $customer ) ? ( isset( $customer['id'] ) ? $customer['id'] : '' ) : (string) $customer;
				if ( '' !== $pm ) {
					self::complete(
						$id,
						'card_saved',
						[
							'_tsrp_payment_method' => $pm,
							'_tsrp_customer'       => $customer,
							'_tsrp_customer_mode'  => $smode,
							'_tsrp_secured_at'     => $now,
							'_tsrp_mode'           => $smode,
							'_tsrp_paid_session'   => $sid,
						]
					) && self::close_others( $id, $sid );
				}
			}
			return $session;
		}

		$d = self::data( $id );
		if ( (int) ( isset( $session['amount_total'] ) ? $session['amount_total'] : -1 ) !== $d['amount']
			|| strtolower( (string) ( isset( $session['currency'] ) ? $session['currency'] : '' ) ) !== strtolower( $d['currency'] ) ) {
			self::log( $id, 'Montant ou devise différents de la demande : paiement non enregistré automatiquement. Vérifiez dans Stripe.' );
			return $session;
		}

		$pi        = isset( $session['payment_intent'] ) ? $session['payment_intent'] : null;
		$intent    = is_array( $pi ) ? (string) ( isset( $pi['id'] ) ? $pi['id'] : '' ) : (string) $pi;
		$pi_status = is_array( $pi ) && isset( $pi['status'] ) ? $pi['status'] : '';

		if ( isset( $session['payment_status'] ) && 'paid' === $session['payment_status'] ) {
			$done = self::mark_paid( $id, $intent, [ '_tsrp_mode' => $smode, '_tsrp_paid_session' => $sid ] );
		} elseif ( 'requires_capture' === $pi_status ) {
			$done = self::complete(
				$id,
				'authorized',
				[
					'_tsrp_payment_intent' => $intent,
					'_tsrp_secured_at'     => $now,
					'_tsrp_mode'           => $smode,
					'_tsrp_paid_session'   => $sid,
				]
			);
		} else {
			return $session;
		}
		if ( $done ) {
			self::close_others( $id, $sid );
		} else {
			self::note_duplicate( $id, $sid, $intent, (int) $session['amount_total'], 'requires_capture' === $pi_status );
		}
		return $session;
	}

	/** Demande réglée : les autres pages de paiement ouvertes (autre onglet, autre appareil) sont fermées. */
	private static function close_others( $id, $sid ) {
		$running = false;
		self::expire_sessions( $id, $running, $sid );
	}

	/**
	 * Simulation : imite le résultat d’un paiement réussi (aucun appel à Stripe).
	 */
	public static function simulate_success( $id ) {
		$d    = self::data( $id );
		$now  = current_time( 'mysql' );
		$fake = 'sim_' . wp_generate_password( 14, false, false );
		$mode = ( 'caution' === $d['type'] ) ? $d['caution_mode'] : 'payment';
		if ( 'empreinte' === $mode ) {
			return self::complete( $id, 'authorized', [ '_tsrp_payment_intent' => 'pi_' . $fake, '_tsrp_secured_at' => $now ] );
		}
		if ( 'carte' === $mode ) {
			return self::complete( $id, 'card_saved', [ '_tsrp_payment_method' => 'pm_' . $fake, '_tsrp_customer' => 'cus_' . $fake, '_tsrp_secured_at' => $now ] );
		}
		return self::mark_paid( $id, 'pi_' . $fake );
	}

	/**
	 * Demande en attente dont la date limite de paiement est passée.
	 */
	public static function is_overdue( array $d ) {
		return 'pending' === $d['status'] && '' !== $d['due'] && wp_date( 'Y-m-d' ) > $d['due'];
	}

	/**
	 * Empreinte arrivée au bout de ses 7 jours : si Stripe l’a annulée, la caution est libérée de fait.
	 */
	public static function check_expired_hold( $id ) {
		$mode = self::mode_of( $id );
		if ( 'simulation' !== $mode ) {
			$intent = (string) get_post_meta( $id, '_tsrp_payment_intent', true );
			if ( '' === $intent ) {
				return false;
			}
			$pi = TSRP_Stripe::request( 'GET', 'payment_intents/' . rawurlencode( $intent ), [], $mode );
			if ( is_wp_error( $pi ) || ! isset( $pi['status'] ) || 'canceled' !== $pi['status'] ) {
				return false; // Encore débitable (certaines banques gardent l’empreinte un peu plus) ou Stripe injoignable.
			}
		}
		if ( ! self::transition( $id, 'authorized', 'released' ) ) {
			return false;
		}
		update_post_meta( $id, '_tsrp_released_at', current_time( 'mysql' ) );
		self::log( $id, 'L’empreinte a expiré : la banque a libéré le montant, rien n’a été débité.' );
		do_action( 'tsrp_payment_released', $id );
		TSRP_Mailer::send_status_client( $id );
		return true;
	}

	/**
	 * Date limite d’une empreinte (7 jours après son dépôt).
	 */
	public static function hold_expires( $id ) {
		$at = get_post_meta( $id, '_tsrp_secured_at', true );
		return $at ? gmdate( 'Y-m-d H:i:s', strtotime( $at ) + 7 * DAY_IN_SECONDS ) : '';
	}

	/**
	 * Montant saisi, ou calculé depuis le total et le pourcentage (acompte).
	 */
	public static function amount_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification
		$amount = self::parse_amount( isset( $_POST['tsrp_amount'] ) ? wp_unslash( $_POST['tsrp_amount'] ) : '' );
		$type   = isset( $_POST['tsrp_type'] ) ? sanitize_key( wp_unslash( $_POST['tsrp_type'] ) ) : 'acompte';
		$total  = self::parse_amount( isset( $_POST['tsrp_total'] ) ? wp_unslash( $_POST['tsrp_total'] ) : '' );
		$pct    = isset( $_POST['tsrp_pct'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['tsrp_pct'] ) ) ) : 0;
		// phpcs:enable
		if ( 'acompte' === $type && $amount <= 0 && $total > 0 && $pct > 0 ) {
			$amount = (int) round( $total * min( 100, $pct ) / 100 );
		}
		if ( 'solde' === $type && $amount <= 0 && $total > 0 ) {
			$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			$amount  = max( 0, $total - ( $post_id ? self::dossier_paid( self::data( $post_id )['dossier'], $post_id ) : 0 ) );
		}
		return $amount;
	}

	/* ------------------------------------------------------------------ */
	/* Type de contenu                                                     */
	/* ------------------------------------------------------------------ */

	public static function register_post_type() {
		$cap = 'manage_options';
		register_post_type(
			TSRP_CPT,
			[
				'labels'              => [
					'name'               => 'Paiements',
					'singular_name'      => 'Demande de paiement',
					'menu_name'          => 'Paiements',
					'all_items'          => 'Toutes les demandes',
					'add_new'            => 'Nouvelle demande',
					'add_new_item'       => 'Nouvelle demande de paiement',
					'edit_item'          => 'Demande de paiement',
					'new_item'           => 'Nouvelle demande',
					'view_item'          => 'Voir la demande',
					'search_items'       => 'Rechercher une demande',
					'not_found'          => 'Aucune demande de paiement.',
					'not_found_in_trash' => 'Aucune demande dans la corbeille.',
				],
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'menu_icon'           => 'dashicons-money-alt',
				'menu_position'       => 56,
				'supports'            => false, // Un tableau vide ajouterait le titre et l’éditeur de texte.
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'capabilities'        => [
					'edit_post'              => 'edit_post',
					'read_post'              => 'read_post',
					'delete_post'            => 'delete_post',
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'create_posts'           => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
				],
			]
		);
	}

	public static function updated_messages( $messages ) {
		$messages[ TSRP_CPT ] = [
			0  => '',
			1  => 'Demande enregistrée.',
			4  => 'Demande enregistrée.',
			6  => 'Demande créée.',
			7  => 'Demande enregistrée.',
			10 => 'Demande enregistrée.',
		];
		return $messages;
	}

	/* ------------------------------------------------------------------ */
	/* Formulaire                                                          */
	/* ------------------------------------------------------------------ */

	public static function add_meta_boxes() {
		add_meta_box( 'tsrp_details', 'Demande de paiement', [ __CLASS__, 'box_details' ], TSRP_CPT, 'normal', 'high' );
		add_meta_box( 'tsrp_status', 'Statut et actions', [ __CLASS__, 'box_status' ], TSRP_CPT, 'side', 'high' );
		add_meta_box( 'tsrp_dossier', 'Dossier de la prestation', [ __CLASS__, 'box_dossier' ], TSRP_CPT, 'normal', 'default' );
		add_meta_box( 'tsrp_log', 'Historique', [ __CLASS__, 'box_log' ], TSRP_CPT, 'normal', 'default' );
	}

	public static function box_details( $post ) {
		$d      = self::data( $post->ID );
		$is_new = ( '' === $d['token'] );
		$locked = ( ! $is_new && 'pending' !== $d['status'] );
		$dis    = $locked ? ' disabled' : '';
		$money  = function ( $cents ) {
			return $cents ? number_format( $cents / 100, 2, ',', '' ) : '';
		};
		$symbol = ( 'eur' === strtolower( $d['currency'] ) ) ? '€' : strtoupper( $d['currency'] );
		$pct    = $d['pct'] ? $d['pct'] : (float) TSRP_Settings::get( 'acompte_pct' );
		$cdef   = (int) TSRP_Settings::get( 'caution_default' );
		$due    = $d['due'];
		if ( $is_new && '' === $due && (int) TSRP_Settings::get( 'due_days' ) > 0 ) {
			$due = wp_date( 'Y-m-d', time() + (int) TSRP_Settings::get( 'due_days' ) * DAY_IN_SECONDS );
		}

		wp_nonce_field( 'tsrp_save', 'tsrp_nonce' );

		if ( $locked ) {
			echo '<p class="tsrp-lock"><span class="dashicons dashicons-lock" aria-hidden="true"></span>Cette demande n’est plus modifiable : son statut est « ' . esc_html( self::status_label( $d['status'] ) ) . ' ».</p>';
		}
		?>
		<div class="tsrp-form">
			<fieldset class="tsrp-fieldset">
				<legend>Client</legend>
				<div class="tsrp-grid">
					<p class="tsrp-field">
						<label for="tsrp_client_name">Nom du client</label>
						<input type="text" id="tsrp_client_name" name="tsrp_client_name" value="<?php echo esc_attr( $d['client_name'] ); ?>" placeholder="ex. Camille Martin" autocomplete="off"<?php echo $dis; // phpcs:ignore ?>>
					</p>
					<p class="tsrp-field">
						<label for="tsrp_client_email">E-mail du client</label>
						<input type="email" id="tsrp_client_email" name="tsrp_client_email" value="<?php echo esc_attr( $d['client_email'] ); ?>" placeholder="ex. camille@exemple.fr" autocomplete="off"<?php echo $dis; // phpcs:ignore ?>>
					</p>
					<p class="tsrp-field tsrp-field-narrow">
						<label for="tsrp_lang">Langue du client</label>
						<select id="tsrp_lang" name="tsrp_lang"<?php echo $dis; // phpcs:ignore ?>>
							<option value="fr" <?php selected( $d['lang'], 'fr' ); ?>>Français</option>
							<option value="en" <?php selected( $d['lang'], 'en' ); ?>>Anglais</option>
						</select>
						<span class="description">Page de paiement, e-mails et page Stripe.</span>
					</p>
				</div>
			</fieldset>

			<fieldset class="tsrp-fieldset">
				<legend>Paiement</legend>
				<div class="tsrp-grid">
					<p class="tsrp-field tsrp-field-narrow">
						<label for="tsrp_type">Type de paiement</label>
						<select id="tsrp_type" name="tsrp_type"<?php echo $dis; // phpcs:ignore ?>>
							<?php foreach ( self::types() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $d['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="tsrp-field tsrp-only-caution">
						<label for="tsrp_caution_mode">Mode de caution</label>
						<select id="tsrp_caution_mode" name="tsrp_caution_mode"<?php echo $dis; // phpcs:ignore ?>>
							<?php foreach ( self::caution_modes() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $d['caution_mode'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<span class="description">Empreinte : à envoyer au plus 6 jours avant l’événement (elle expire au bout de 7 jours).</span>
					</p>
				</div>

				<div class="tsrp-grid tsrp-only-total">
					<p class="tsrp-field tsrp-field-narrow">
						<label for="tsrp_total">Total de la prestation</label>
						<span class="tsrp-input-group">
							<input type="text" id="tsrp_total" name="tsrp_total" class="tsrp-money" inputmode="decimal" value="<?php echo esc_attr( $money( $d['total'] ) ); ?>" placeholder="1 500,00"<?php echo $dis; // phpcs:ignore ?>>
							<span class="tsrp-suffix"><?php echo esc_html( $symbol ); ?></span>
						</span>
					</p>
					<p class="tsrp-field tsrp-field-narrow tsrp-only-acompte">
						<label for="tsrp_pct">Pourcentage d’acompte</label>
						<span class="tsrp-input-group">
							<input type="text" id="tsrp_pct" name="tsrp_pct" class="tsrp-pct" inputmode="decimal" value="<?php echo esc_attr( str_replace( '.', ',', (string) $pct ) ); ?>"<?php echo $dis; // phpcs:ignore ?>>
							<span class="tsrp-suffix">%</span>
						</span>
					</p>
				</div>
				<p class="description tsrp-only-total">Optionnel. Acompte : le montant est calculé depuis le total. Solde : le total moins les acomptes déjà payés du dossier.</p>

				<div class="tsrp-grid">
					<p class="tsrp-field tsrp-field-narrow">
						<label for="tsrp_amount">Montant demandé</label>
						<span class="tsrp-input-group tsrp-input-group-lg">
							<input type="text" id="tsrp_amount" name="tsrp_amount" class="tsrp-money" inputmode="decimal" value="<?php echo esc_attr( $money( $d['amount'] ) ); ?>" placeholder="500,00" data-caution-default="<?php echo esc_attr( $money( $cdef ) ); ?>"<?php echo $dis; // phpcs:ignore ?>>
							<span class="tsrp-suffix"><?php echo esc_html( $symbol ); ?></span>
						</span>
						<span class="description">Minimum 0,50. Virgule ou point acceptés, ex. « 1 250,50 ».</span>
					</p>
					<p class="tsrp-field tsrp-field-narrow">
						<label for="tsrp_due">Date limite de paiement</label>
						<input type="date" id="tsrp_due" name="tsrp_due" value="<?php echo esc_attr( $due ); ?>"<?php echo $dis; // phpcs:ignore ?>>
						<span class="description">Optionnel. Après cette date, le lien ne permet plus de payer.</span>
					</p>
				</div>
			</fieldset>

			<fieldset class="tsrp-fieldset">
				<legend>Présentation au client</legend>
				<p class="tsrp-field tsrp-field-wide">
					<label for="tsrp_label">Prestation / événement</label>
					<input type="text" id="tsrp_label" name="tsrp_label" value="<?php echo esc_attr( $d['label'] ); ?>" placeholder="ex. Prestation – lieu – 12 juin 2027"<?php echo $dis; // phpcs:ignore ?>>
					<span class="description">Affiché sur la page de paiement, dans l’e-mail et sur Stripe.</span>
				</p>
				<p class="tsrp-field tsrp-field-wide">
					<label for="tsrp_message">Message personnel</label>
					<textarea id="tsrp_message" name="tsrp_message" rows="4" placeholder="Optionnel – un petit mot ajouté dans l’e-mail"<?php echo $dis; // phpcs:ignore ?>><?php echo esc_textarea( $d['message'] ); ?></textarea>
				</p>
			</fieldset>

			<?php if ( ! $locked ) : ?>
			<fieldset class="tsrp-fieldset tsrp-fieldset-last">
				<legend>Envoi</legend>
				<label class="tsrp-check"><input type="checkbox" name="tsrp_send_email" value="1" <?php checked( $is_new ); ?>> Envoyer la demande par e-mail au client lors de l’enregistrement</label>
				<p class="description">Vous pourrez aussi (re)envoyer l’e-mail plus tard, ou copier le lien pour l’envoyer vous-même.<?php echo TSRP_Settings::get( 'reminder_days' ) ? ' Relances automatiques : J+' . esc_html( str_replace( ',', ', J+', (string) TSRP_Settings::get( 'reminder_days' ) ) ) . ' si la demande n’est pas réglée.' : ''; ?></p>
			</fieldset>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function action_url( $action, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . '&payment=' . (int) $id ), 'tsrp_action_' . (int) $id );
	}

	private static function action_button( $action, $id, $icon, $label, $class = 'button', $attrs = '' ) {
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( self::action_url( $action, $id ) ) . '"' . $attrs . '><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</a>';
	}

	/**
	 * Bouton qui ouvre la fenêtre de débit ou de remboursement (voir money_dialog()).
	 *
	 * Ce n’est pas un lien : sans JavaScript, rien ne part.
	 */
	private static function money_button( $kind, array $d, $max ) {
		$debit = ( 'debit' === $kind );
		$label = $debit
			? ( $d['debited'] ? 'Débiter à nouveau' : 'Débiter tout ou partie' )
			: ( $d['refunded'] ? 'Rembourser à nouveau' : 'Rembourser' );
		$data  = [
			'kind'   => $kind,
			'url'    => html_entity_decode( self::action_url( 'tsrp_' . $kind, $d['id'] ), ENT_QUOTES ),
			'max'    => (int) $max,
			'symbol' => self::currency_symbol( $d['currency'] ),
			'who'    => $d['client_name'] . ' · ' . $d['ref'],
			'hold'   => 'authorized' === $d['status'] ? 1 : 0,
			'live'   => 'live' === $d['mode'] ? 1 : 0,
		];
		$attrs = '';
		foreach ( $data as $key => $value ) {
			$attrs .= ' data-' . $key . '="' . esc_attr( (string) $value ) . '"';
		}
		return '<button type="button" class="button tsrp-money-btn ' . ( $debit ? 'button-primary' : 'tsrp-danger' ) . '" aria-haspopup="dialog"' . $attrs . '><span class="dashicons dashicons-' . ( $debit ? 'money-alt' : 'undo' ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</button>';
	}

	/** Motifs proposés pour un débit (traduits pour le client). */
	public static function debit_reasons() {
		return [
			'casse'     => 'Casse',
			'manquant'  => 'Éléments manquants',
			'nettoyage' => 'Nettoyage',
			'autre'     => 'Autre',
		];
	}

	/** Motif lisible : « Casse : 2 vases ». */
	public static function reason_text( $reason, $lang = 'fr' ) {
		if ( ! is_array( $reason ) ) {
			return '';
		}
		$all    = self::debit_reasons();
		$key    = isset( $reason['key'], $all[ $reason['key'] ] ) ? $reason['key'] : '';
		$detail = isset( $reason['detail'] ) ? (string) $reason['detail'] : '';
		if ( '' === $key || ( 'autre' === $key && '' !== $detail ) ) {
			return $detail;
		}
		$label = TSRP_I18n::t( $all[ $key ], $lang );
		return '' === $detail ? $label : $label . ( 'en' === $lang ? ': ' : ' : ' ) . $detail;
	}

	private static function reason_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification
		$key    = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$detail = isset( $_POST['detail'] ) ? sanitize_text_field( wp_unslash( $_POST['detail'] ) ) : '';
		// phpcs:enable
		$detail = str_replace( '\\', '', $detail );
		return [
			'key'    => array_key_exists( $key, self::debit_reasons() ) ? $key : '',
			'detail' => function_exists( 'mb_substr' ) ? mb_substr( $detail, 0, 300 ) : substr( $detail, 0, 300 ),
		];
	}

	/**
	 * Fenêtre de débit et de remboursement, remplie par admin.js selon le bouton cliqué.
	 * Placée en bas de page : un formulaire ne peut pas être imbriqué dans celui de la fiche.
	 */
	public static function money_dialog() {
		$screen = get_current_screen();
		if ( ! $screen || TSRP_CPT !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		?>
		<dialog id="tsrp-money" class="tsrp-dialog" aria-labelledby="tsrp-money-title">
			<form method="post" action="">
				<h2 id="tsrp-money-title"></h2>
				<p class="tsrp-dialog-who"></p>
				<p class="tsrp-dialog-mode"></p>
				<div class="tsrp-form">
					<div class="tsrp-field">
						<label for="tsrp-money-amount">Montant</label>
						<div class="tsrp-dialog-amount">
							<span class="tsrp-input-group tsrp-input-group-lg">
								<input type="text" id="tsrp-money-amount" class="tsrp-money" inputmode="decimal" autocomplete="off" aria-describedby="tsrp-money-help">
								<span class="tsrp-suffix"></span>
							</span>
							<button type="button" class="button tsrp-dialog-all"></button>
						</div>
						<input type="hidden" name="cents" value="">
						<span id="tsrp-money-help" class="description" role="status"></span>
					</div>
					<div class="tsrp-field tsrp-dialog-reason">
						<label for="tsrp-money-reason">Motif</label>
						<select id="tsrp-money-reason" name="reason">
							<option value="">Choisir un motif…</option>
							<?php foreach ( self::debit_reasons() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="tsrp-field">
						<label for="tsrp-money-detail"></label>
						<input type="text" id="tsrp-money-detail" name="detail" maxlength="300" autocomplete="off">
						<span class="description">Le client le lira dans son e-mail. Conservé dans l’historique.</span>
					</div>
				</div>
				<div class="tsrp-dialog-actions">
					<button type="button" class="button tsrp-dialog-close">Annuler</button>
					<button type="submit" class="button button-primary tsrp-dialog-submit"></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	public static function status_badge( $status ) {
		return '<span class="tsrp-badge tsrp-badge-' . esc_attr( $status ) . '">' . esc_html( self::status_label( $status ) ) . '</span>';
	}

	public static function box_status( $post ) {
		$d  = self::data( $post->ID );
		$id = (int) $post->ID;

		if ( '' === $d['token'] ) {
			echo '<p>Enregistrez la demande pour obtenir le lien de paiement du client.</p>';
			return;
		}

		echo '<div class="tsrp-summary">';
		echo '<div class="tsrp-summary-top">' . self::status_badge( $d['status'] ) . self::mode_badge( $d['mode'] ) . '<span class="tsrp-summary-ref">' . esc_html( $d['ref'] ) . '</span></div>'; // phpcs:ignore
		echo '<div class="tsrp-summary-amount">' . esc_html( self::format_amount( $d['amount'], $d['currency'] ) ) . '</div>';
		$sub = self::type_label( $d['type'] );
		if ( 'caution' === $d['type'] ) {
			$labels = [ 'empreinte' => 'empreinte bancaire', 'carte' => 'carte enregistrée', 'payment' => 'paiement remboursable' ];
			$sub   .= ' · ' . ( isset( $labels[ $d['caution_mode'] ] ) ? $labels[ $d['caution_mode'] ] : '' );
		}
		if ( '' !== $d['client_name'] ) {
			$sub .= ' · ' . $d['client_name'];
		}
		echo '<div class="tsrp-summary-sub">' . esc_html( $sub ) . '</div>';
		echo '</div>';

		foreach ( self::duplicates( $id ) as $intent => $dup ) {
			$link = 'https://dashboard.stripe.com/' . ( 'live' === $dup['mode'] ? '' : 'test/' ) . 'payments/' . rawurlencode( $intent );
			echo '<p class="tsrp-expiry tsrp-expiry-late"><strong>' . ( $dup['hold'] ? 'Empreinte en double' : 'Paiement en double' ) . '</strong> : ' . esc_html( self::format_amount( $dup['cents'], $d['currency'] ) ) . ' en trop. <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . ( $dup['hold'] ? 'Annuler' : 'Rembourser' ) . ' dans Stripe</a></p>';
		}

		$url = TSRP_Frontend::payment_url( $d['token'] );
		echo '<div class="tsrp-link"><label for="tsrp-link">Lien de paiement du client</label>';
		echo '<div class="tsrp-link-row"><input type="text" readonly id="tsrp-link" class="code" value="' . esc_attr( $url ) . '">';
		echo '<button type="button" class="button tsrp-copy" data-target="#tsrp-link" aria-label="Copier le lien de paiement"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span>Copier</button>';
		echo '<a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" aria-label="Ouvrir la page de paiement dans un nouvel onglet"><span class="dashicons dashicons-external" aria-hidden="true"></span></a></div></div>';
		echo '<dl class="tsrp-facts">';

		if ( $d['email_sent'] ) {
			echo '<dt>E-mail envoyé</dt><dd>' . esc_html( mysql2date( 'j F Y à H\hi', $d['email_sent'] ) ) . '</dd>';
		}
		if ( $d['paid_at'] ) {
			echo '<dt>' . ( $d['debited'] ? 'Débité le' : 'Payé le' ) . '</dt><dd>' . esc_html( mysql2date( 'j F Y à H\hi', $d['paid_at'] ) ) . '</dd>';
		}
		if ( in_array( $d['status'], [ 'authorized', 'card_saved' ], true ) && $d['secured_at'] ) {
			echo '<dt>' . ( 'authorized' === $d['status'] ? 'Empreinte déposée' : 'Carte enregistrée' ) . '</dt><dd>' . esc_html( mysql2date( 'j F Y à H\hi', $d['secured_at'] ) ) . '</dd>';
		}
		if ( $d['debited'] ) {
			echo '<dt>Montant débité</dt><dd>' . esc_html( self::format_amount( $d['debited'], $d['currency'] ) ) . '</dd>';
			$texts = [];
			foreach ( self::debits( $d ) as $debit ) {
				$texts[] = isset( $debit['reason'] ) ? self::reason_text( $debit['reason'] ) : ''; // Absent des débits d’avant la version 1.6.
			}
			$texts = array_filter( $texts );
			if ( $texts ) {
				echo '<dt>Motif</dt><dd>' . implode( '<br>', array_map( 'esc_html', $texts ) ) . '</dd>';
			}
		}
		if ( $d['released_at'] ) {
			echo '<dt>Caution libérée</dt><dd>' . esc_html( mysql2date( 'j F Y à H\hi', $d['released_at'] ) ) . '</dd>';
		}
		if ( $d['refunded'] ) {
			echo '<dt>Montant remboursé</dt><dd>' . esc_html( self::format_amount( $d['refunded'], $d['currency'] ) ) . '</dd>';
		}
		if ( $d['refunded_at'] ) {
			echo '<dt>Remboursé le</dt><dd>' . esc_html( mysql2date( 'j F Y à H\hi', $d['refunded_at'] ) ) . '</dd>';
		}
		if ( 'pending' === $d['status'] && '' !== $d['due'] ) {
			echo '<dt>Date limite</dt><dd>' . esc_html( mysql2date( 'j F Y', $d['due'] ) ) . ( self::is_overdue( $d ) ? ' (dépassée)' : '' ) . '</dd>';
		}
		$reminders = (int) get_post_meta( $id, '_tsrp_reminders', true );
		if ( 'pending' === $d['status'] && $reminders ) {
			echo '<dt>Relances envoyées</dt><dd>' . (int) $reminders . '</dd>';
		}
		if ( 'en' === $d['lang'] ) {
			echo '<dt>Langue</dt><dd>Anglais</dd>';
		}
		if ( $d['consent'] ) {
			echo '<dt>Conditions acceptées</dt><dd>' . esc_html( mysql2date( 'j F Y à H\hi', $d['consent']['at'] ) ) . '</dd>';
		}
		echo '</dl>';
		if ( $d['consent'] ) {
			echo '<details class="tsrp-consent-proof"><summary>Voir le texte accepté</summary><p>« ' . esc_html( $d['consent']['text'] ) . ' »</p>';
			if ( $d['consent']['url'] ) {
				echo '<p><a href="' . esc_url( $d['consent']['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $d['consent']['url'] ) . '</a></p>';
			}
			echo '</details>';
		}
		if ( 'authorized' === $d['status'] ) {
			$exp  = self::hold_expires( $id );
			$late = $exp && strtotime( $exp ) - time() < 2 * DAY_IN_SECONDS;
			echo '<p class="tsrp-expiry' . ( $late ? ' tsrp-expiry-late' : '' ) . '">À débiter ou libérer avant le <strong>' . esc_html( mysql2date( 'j F Y à H\hi', $exp ) ) . '</strong> : passé ce délai, la banque libère l’empreinte.</p>';
		}
		if ( 'processing' === $d['status'] ) {
			$op = self::current_op( $id );
			if ( $op ) {
				$whats = [
					'debit'  => 'Débit de ' . self::format_amount( $op['cents'], $d['currency'] ),
					'refund' => 'Remboursement de ' . self::format_amount( $op['cents'], $d['currency'] ),
				];
				$what  = isset( $whats[ $op['type'] ] ) ? $whats[ $op['type'] ] : 'Libération de la caution';
				echo '<p class="tsrp-expiry tsrp-expiry-late">' . esc_html( $what ) . ' lancé le ' . esc_html( wp_date( 'j F Y à H\\hi', (int) $op['at'] ) ) . ', sans confirmation de Stripe pour l’instant.</p>';
			}
		}

		echo '<div class="tsrp-actions">';
		if ( 'pending' === $d['status'] ) {
			echo self::action_button( 'tsrp_send_email', $id, 'email-alt', ( $d['email_sent'] ? 'Renvoyer' : 'Envoyer' ) . ' l’e-mail au client', 'button button-primary' ); // phpcs:ignore
		}
		if ( self::can_debit_more( $d ) ) {
			$left = $d['amount'] - $d['debited'];
			echo self::money_button( 'debit', $d, $left ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( in_array( $d['status'], [ 'authorized', 'card_saved' ], true ) ) {
			echo self::action_button( 'tsrp_release', $id, 'unlock', 'Libérer la caution', 'button', ' data-confirm="' . esc_attr( 'Libérer la caution ? ' . ( 'authorized' === $d['status'] ? 'Le montant bloqué sera rendu disponible sur la carte du client.' : 'La carte du client sera retirée : plus aucun débit possible.' ) ) . '"' ); // phpcs:ignore
		}
		if ( 'debited' === $d['status'] && 'carte' === $d['caution_mode'] && ! $d['card_removed'] ) {
			echo self::action_button( 'tsrp_remove_card', $id, 'unlock', 'Retirer la carte (clore la caution)', 'button', ' data-confirm="La carte du client sera retirée : plus aucun débit possible."' ); // phpcs:ignore
		}
		if ( 'processing' === $d['status'] ) {
			echo self::action_button( 'tsrp_resolve', $id, 'update', 'Vérifier auprès de Stripe', 'button button-primary' ); // phpcs:ignore
		}
		if ( 'simulation' !== $d['mode'] && $d['session_id'] && in_array( $d['status'], [ 'pending', 'cancelled' ], true ) ) {
			echo self::action_button( 'tsrp_sync', $id, 'update', 'Actualiser depuis Stripe' ); // phpcs:ignore
		}
		if ( TSRP_Receipt::available( $d ) ) {
			echo '<a class="button" href="' . esc_url( self::action_url( 'tsrp_receipt', $id ) ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-media-document" aria-hidden="true"></span>Reçu PDF</a>';
		}
		$refundable = self::refundable( $d );
		if ( $refundable > 0 ) {
			echo self::money_button( 'refund', $d, $refundable ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( 'pending' === $d['status'] ) {
			echo self::action_button( 'tsrp_cancel', $id, 'dismiss', 'Annuler la demande', 'button-link-delete', ' data-confirm="Annuler cette demande ? Le lien de paiement ne fonctionnera plus."' ); // phpcs:ignore
		}
		echo '</div>';

		if ( $d['intent'] && 'simulation' !== $d['mode'] ) {
			$dash = 'https://dashboard.stripe.com/' . ( 'test' === $d['mode'] ? 'test/' : '' ) . 'payments/' . rawurlencode( $d['intent'] );
			echo '<p class="description">Paiement Stripe : <a href="' . esc_url( $dash ) . '" target="_blank" rel="noopener">' . esc_html( $d['intent'] ) . '</a></p>';
		}
	}

	/**
	 * Toutes les demandes d’une même prestation : acompte(s), solde, caution, et ce qu’il reste à régler.
	 */
	public static function box_dossier( $post ) {
		$d = self::data( $post->ID );
		if ( '' === $d['token'] ) {
			echo '<p class="description">Enregistrez la demande pour pouvoir lui ajouter un solde ou une caution.</p>';
			return;
		}
		$ids   = self::dossier_ids( $d['dossier'] );
		$total = self::dossier_total( $d['dossier'] );
		$paid  = self::dossier_paid( $d['dossier'] );
		$held  = 0;
		$solde = false;

		echo '<table class="tsrp-dossier-table"><thead><tr><th>Référence</th><th>Type</th><th>Statut</th><th class="num">Montant</th></tr></thead><tbody>';
		foreach ( $ids as $mid ) {
			$m = self::data( $mid );
			if ( 'caution' === $m['type'] && in_array( $m['status'], [ 'authorized', 'card_saved' ], true ) ) {
				$held += $m['amount'];
			}
			if ( 'solde' === $m['type'] && 'cancelled' !== $m['status'] ) {
				$solde = true;
			}
			echo '<tr' . ( $mid === (int) $post->ID ? ' class="is-current"' : '' ) . '>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $mid ) ) . '">' . esc_html( $m['ref'] ) . '</a></td>';
			echo '<td>' . esc_html( self::type_label( $m['type'] ) ) . '</td>';
			echo '<td>' . self::status_badge( $m['status'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td class="num">' . esc_html( self::format_amount( $m['amount'], $m['currency'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<div class="tsrp-dossier-totals">';
		if ( $total ) {
			echo '<div><span>Total de la prestation</span><strong>' . esc_html( self::format_amount( $total, $d['currency'] ) ) . '</strong></div>';
		}
		echo '<div><span>Déjà réglé</span><strong>' . esc_html( self::format_amount( $paid, $d['currency'] ) ) . '</strong></div>';
		if ( $total ) {
			echo '<div><span>Reste à régler</span><strong>' . esc_html( self::format_amount( max( 0, $total - $paid ), $d['currency'] ) ) . '</strong></div>';
		}
		if ( $held ) {
			echo '<div><span>Cautions en cours</span><strong>' . esc_html( self::format_amount( $held, $d['currency'] ) ) . '</strong></div>';
		}
		echo '</div>';

		echo '<div class="tsrp-dossier-actions">';
		if ( ! $solde && $total && $total - $paid >= 50 ) {
			echo self::action_button( 'tsrp_new_solde', (int) $post->ID, 'plus-alt2', 'Créer la demande de solde (' . self::format_amount( $total - $paid, $d['currency'] ) . ')', 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo self::action_button( 'tsrp_new_caution', (int) $post->ID, 'shield', 'Ajouter une caution au dossier' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
		if ( ! $total ) {
			echo '<p class="description">Renseignez le « Total de la prestation » dans l’acompte pour calculer automatiquement le solde.</p>';
		}
	}

	public static function box_log( $post ) {
		$log = get_post_meta( $post->ID, '_tsrp_log', true );
		if ( ! is_array( $log ) || ! $log ) {
			echo '<p class="description">Aucun événement pour le moment.</p>';
			return;
		}
		echo '<ul class="tsrp-log">';
		foreach ( array_reverse( $log ) as $entry ) {
			echo '<li><span>' . esc_html( wp_date( 'j M Y, H:i', (int) $entry['time'] ) ) . '</span> ' . esc_html( $entry['msg'] ) . '</li>';
		}
		echo '</ul>';
	}

	/* ------------------------------------------------------------------ */
	/* Enregistrement                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Titre automatique et statut « publié » (le statut de paiement est géré à part).
	 */
	public static function filter_post_data( $data, $postarr ) {
		if ( TSRP_CPT !== $data['post_type'] || ! isset( $_POST['tsrp_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return $data;
		}
		if ( in_array( $data['post_status'], [ 'draft', 'pending', 'auto-draft', 'future' ], true ) ) {
			$data['post_status'] = 'publish';
		}
		if ( isset( $_POST['tsrp_client_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$type   = isset( $_POST['tsrp_type'] ) ? sanitize_key( wp_unslash( $_POST['tsrp_type'] ) ) : 'acompte'; // phpcs:ignore
			$name   = sanitize_text_field( wp_unslash( $_POST['tsrp_client_name'] ) ); // phpcs:ignore
			$amount = self::amount_from_post();
			$title  = self::type_label( $type ) . ' – ' . ( '' !== $name ? $name : 'client sans nom' );
			if ( $amount > 0 ) {
				$title .= ' – ' . self::format_amount( $amount, TSRP_Settings::get( 'currency' ) );
			}
			$data['post_title'] = wp_slash( $title );
		}
		return $data;
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['tsrp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tsrp_nonce'] ) ), 'tsrp_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || 'trash' === $post->post_status ) {
			return;
		}

		if ( ! get_post_meta( $post_id, '_tsrp_token', true ) ) {
			update_post_meta( $post_id, '_tsrp_token', wp_generate_password( 32, false, false ) );
			update_post_meta( $post_id, '_tsrp_status', 'pending' );
			update_post_meta( $post_id, '_tsrp_currency', TSRP_Settings::get( 'currency' ) );
			self::log( $post_id, 'Demande créée.' );
		}

		$status = self::status( $post_id );
		$errors = [];

		if ( 'pending' === $status ) {
			$name   = isset( $_POST['tsrp_client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['tsrp_client_name'] ) ) : '';
			$email  = isset( $_POST['tsrp_client_email'] ) ? sanitize_email( wp_unslash( $_POST['tsrp_client_email'] ) ) : '';
			$type   = isset( $_POST['tsrp_type'] ) ? sanitize_key( wp_unslash( $_POST['tsrp_type'] ) ) : 'acompte';
			$type   = array_key_exists( $type, self::types() ) ? $type : 'acompte';
			$amount = self::amount_from_post();
			$total  = self::parse_amount( isset( $_POST['tsrp_total'] ) ? wp_unslash( $_POST['tsrp_total'] ) : '' );
			$pct    = isset( $_POST['tsrp_pct'] ) ? max( 0, min( 100, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['tsrp_pct'] ) ) ) ) ) : 0;
			$cmode  = isset( $_POST['tsrp_caution_mode'] ) ? sanitize_key( wp_unslash( $_POST['tsrp_caution_mode'] ) ) : TSRP_Settings::get( 'caution_mode' );
			$cmode  = array_key_exists( $cmode, self::caution_modes() ) ? $cmode : 'empreinte';
			$label  = isset( $_POST['tsrp_label'] ) ? sanitize_text_field( wp_unslash( $_POST['tsrp_label'] ) ) : '';
			$lang   = ( isset( $_POST['tsrp_lang'] ) && 'en' === $_POST['tsrp_lang'] ) ? 'en' : 'fr';
			$due    = isset( $_POST['tsrp_due'] ) ? sanitize_text_field( wp_unslash( $_POST['tsrp_due'] ) ) : '';
			$due    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ? $due : '';
			$msg    = isset( $_POST['tsrp_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tsrp_message'] ) ) : '';

			if ( '' === $name ) {
				$errors[] = 'le nom du client est vide';
			}
			if ( ! is_email( $email ) ) {
				$errors[] = 'l’adresse e-mail du client est invalide';
			}
			if ( $amount < 50 ) {
				$errors[] = 'le montant doit être d’au moins 0,50';
			}

			// Une page de paiement déjà ouverte garde l’ancien montant : on la ferme avant de changer.
			$old     = self::data( $post_id );
			$changed = $amount !== $old['amount'] || $type !== $old['type'] || ( 'caution' === $type && $cmode !== $old['caution_mode'] );
			if ( $changed && self::sessions( $post_id ) ) {
				$closed = self::expire_sessions( $post_id );
				if ( 'pending' !== self::status( $post_id ) ) {
					TSRP_Settings::flash( 'warning', 'Le client a réglé la demande pendant la modification : elle n’a pas été changée.' );
					return;
				}
				if ( ! $closed ) {
					TSRP_Settings::flash( 'error', 'Modification non enregistrée : une page de paiement Stripe est encore ouverte, ou le client vient de payer et sa banque n’a pas encore confirmé. Réessayez plus tard.' );
					return;
				}
				self::log( $post_id, 'Demande modifiée : les pages de paiement déjà ouvertes ont été fermées.' );
			}

			update_post_meta( $post_id, '_tsrp_client_name', $name );
			update_post_meta( $post_id, '_tsrp_client_email', $email );
			update_post_meta( $post_id, '_tsrp_type', $type );
			update_post_meta( $post_id, '_tsrp_amount', $amount );
			update_post_meta( $post_id, '_tsrp_label', $label );
			update_post_meta( $post_id, '_tsrp_message', $msg );
			update_post_meta( $post_id, '_tsrp_lang', $lang );
			if ( $due !== (string) get_post_meta( $post_id, '_tsrp_due', true ) ) {
				delete_post_meta( $post_id, '_tsrp_due_closed' ); // Nouvelle date : la tâche automatique la surveillera à nouveau.
			}
			update_post_meta( $post_id, '_tsrp_due', $due );
			if ( in_array( $type, [ 'acompte', 'solde' ], true ) && $total > 0 ) {
				update_post_meta( $post_id, '_tsrp_total', $total );
				update_post_meta( $post_id, '_tsrp_pct', $pct );
			} else {
				delete_post_meta( $post_id, '_tsrp_total' );
				delete_post_meta( $post_id, '_tsrp_pct' );
			}
			if ( ! get_post_meta( $post_id, '_tsrp_session_id', true ) ) {
				update_post_meta( $post_id, '_tsrp_caution_mode', $cmode );
			}

			// Tant qu’aucune session n’a été ouverte, la demande suit le mode courant.
			if ( ! get_post_meta( $post_id, '_tsrp_session_id', true ) ) {
				update_post_meta( $post_id, '_tsrp_mode', TSRP_Settings::mode() );
				update_post_meta( $post_id, '_tsrp_currency', TSRP_Settings::get( 'currency' ) );
			}
		}

		if ( $errors ) {
			TSRP_Settings::flash( 'warning', 'Demande enregistrée, mais ' . esc_html( implode( ', ', $errors ) ) . '. Le lien de paiement ne fonctionnera qu’une fois corrigé.' );
			return;
		}

		if ( 'pending' === $status && ! empty( $_POST['tsrp_send_email'] ) ) {
			if ( TSRP_Mailer::send_request( $post_id ) ) {
				TSRP_Settings::flash( 'success', 'Demande enregistrée et e-mail envoyé au client.' );
			} else {
				TSRP_Settings::flash( 'error', 'Demande enregistrée, mais l’e-mail n’a pas pu être envoyé. ' . esc_html( TSRP_Mailer::last_error() ) . ' Vous pouvez copier le lien de paiement et l’envoyer vous-même.' );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Liste                                                               */
	/* ------------------------------------------------------------------ */

	public static function columns( $cols ) {
		$new = [];
		if ( isset( $cols['cb'] ) ) {
			$new['cb'] = $cols['cb'];
		}
		$new['tsrp_ref']    = 'Référence';
		$new['tsrp_client'] = 'Client';
		$new['tsrp_type']   = 'Type';
		$new['tsrp_amount'] = 'Montant';
		$new['tsrp_status'] = 'Statut';
		$new['tsrp_dates']  = 'Dates';
		return $new;
	}

	public static function column_content( $column, $post_id ) {
		$d = self::data( $post_id );
		switch ( $column ) {
			case 'tsrp_ref':
				echo '<strong><a href="' . esc_url( get_edit_post_link( $post_id ) ) . '">' . esc_html( $d['ref'] ) . '</a></strong>';
				if ( $d['label'] ) {
					echo '<br><span class="description">' . esc_html( $d['label'] ) . '</span>';
				}
				break;
			case 'tsrp_client':
				echo esc_html( $d['client_name'] );
				if ( $d['client_email'] ) {
					echo '<br><a href="mailto:' . esc_attr( $d['client_email'] ) . '">' . esc_html( $d['client_email'] ) . '</a>';
				}
				break;
			case 'tsrp_type':
				echo esc_html( self::type_label( $d['type'] ) );
				break;
			case 'tsrp_amount':
				echo esc_html( self::format_amount( $d['amount'], $d['currency'] ) );
				break;
			case 'tsrp_status':
				echo self::status_badge( $d['status'] ) . self::mode_badge( $d['mode'] ); // phpcs:ignore
				break;
			case 'tsrp_dates':
				echo 'Demande : ' . esc_html( mysql2date( 'j M Y', $d['created'] ) );
				if ( $d['paid_at'] ) {
					echo '<br>Payé : ' . esc_html( mysql2date( 'j M Y', $d['paid_at'] ) );
				}
				break;
		}
	}

	public static function admin_body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return ( $screen && TSRP_CPT === $screen->post_type ) ? $classes . ' tsrp-screen' : $classes;
	}

	/**
	 * Chiffres clés affichés au-dessus de la liste des demandes (mode courant uniquement).
	 */
	public static function dashboard_stats() {
		$mode  = TSRP_Settings::mode();
		$ids   = get_posts(
			[
				'post_type'      => TSRP_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'   => '_tsrp_mode',
						'value' => $mode,
					],
				],
			]
		);
		$since = strtotime( '-30 days', current_time( 'timestamp' ) );
		$stats = [
			'pending'   => [ 0, 0 ],
			'collected' => [ 0, 0 ],
			'held'      => [ 0, 0 ],
			'todo'      => 0,
		];
		foreach ( $ids as $id ) {
			$d = self::data( $id );
			switch ( $d['status'] ) {
				case 'pending':
					++$stats['pending'][0];
					$stats['pending'][1] += $d['amount'];
					break;
				case 'paid':
				case 'debited':
					if ( $d['paid_at'] && strtotime( $d['paid_at'] ) >= $since ) {
						++$stats['collected'][0];
						$stats['collected'][1] += ( 'debited' === $d['status'] ) ? $d['debited'] : $d['amount'];
					}
					break;
				case 'authorized':
				case 'card_saved':
					++$stats['held'][0];
					$stats['held'][1] += $d['amount'];
					if ( 'authorized' === $d['status'] ) {
						$exp = self::hold_expires( $id );
						if ( $exp && strtotime( $exp ) - current_time( 'timestamp' ) < 2 * DAY_IN_SECONDS ) {
							++$stats['todo'];
						}
					}
					break;
				case 'processing':
					++$stats['todo'];
					break;
			}
		}
		return $stats;
	}

	public static function dashboard( $views ) {
		$s        = self::dashboard_stats();
		$currency = TSRP_Settings::get( 'currency' );
		$mode     = TSRP_Settings::mode();
		$cards    = [
			[ 'clock', 'En attente de paiement', self::format_amount( $s['pending'][1], $currency ), sprintf( _n( '%d demande', '%d demandes', $s['pending'][0] ), $s['pending'][0] ), 'pending' ],
			[ 'yes-alt', 'Encaissé sur 30 jours', self::format_amount( $s['collected'][1], $currency ), sprintf( _n( '%d paiement', '%d paiements', $s['collected'][0] ), $s['collected'][0] ), 'paid' ],
			[ 'shield', 'Cautions en cours', self::format_amount( $s['held'][1], $currency ), sprintf( _n( '%d caution', '%d cautions', $s['held'][0] ), $s['held'][0] ), 'authorized' ],
			[ 'warning', 'À traiter', (string) $s['todo'], $s['todo'] ? 'empreinte bientôt expirée ou opération à vérifier' : 'rien d’urgent', $s['todo'] ? 'late' : 'ok' ],
		];
		echo '<div class="tsrp-dashboard" role="region" aria-label="Chiffres clés">';
		foreach ( $cards as $c ) {
			echo '<div class="tsrp-kpi tsrp-kpi-' . esc_attr( $c[4] ) . '">';
			echo '<span class="dashicons dashicons-' . esc_attr( $c[0] ) . '" aria-hidden="true"></span>';
			echo '<span class="tsrp-kpi-label">' . esc_html( $c[1] ) . '</span>';
			echo '<strong class="tsrp-kpi-value">' . esc_html( $c[2] ) . '</strong>';
			echo '<span class="tsrp-kpi-meta">' . esc_html( $c[3] ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
		echo '<form class="tsrp-export" method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tsrp_export">';
		wp_nonce_field( 'tsrp_export', '_wpnonce', false );
		echo '<span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span><strong>Export comptable</strong>';
		echo '<label>du <input type="date" name="from" value="' . esc_attr( wp_date( 'Y-m-01' ) ) . '"></label>';
		echo '<label>au <input type="date" name="to" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label>';
		echo '<button type="submit" class="button">Télécharger le CSV</button>';
		echo '</form>';
		if ( 'live' !== $mode ) {
			echo '<p class="tsrp-dashboard-note">' . self::mode_badge( $mode ) . ' Chiffres des demandes créées en mode ' . esc_html( strtolower( TSRP_Settings::mode_label( $mode ) ) ) . '.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		return $views;
	}

	/**
	 * Recherche dans la liste : nom, e-mail, prestation du client, et référence (TSR-0012).
	 */
	public static function search( $search, $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || TSRP_CPT !== $query->get( 'post_type' ) ) {
			return $search;
		}
		$term = trim( (string) $query->get( 's' ) );
		if ( '' === $term ) {
			return $search;
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $term ) . '%';
		$ref  = preg_match( '/^(?:tsr-?)?0*(\d+)$/i', $term, $m ) ? (int) $m[1] : 0;
		return $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.ID = %d OR {$wpdb->posts}.ID IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( '_tsrp_client_email', '_tsrp_client_name', '_tsrp_label' ) AND meta_value LIKE %s ) ) ",
			$like,
			$ref,
			$like
		);
	}

	/**
	 * Export CSV (séparateur « ; », UTF-8 avec BOM : s’ouvre directement dans Excel).
	 */
	public static function action_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Action non autorisée.', '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'tsrp_export' );
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		$args = [
			'post_type'      => TSRP_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		];
		$range = [];
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$range['after'] = $from;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			$range['before'] = $to;
		}
		if ( $range ) {
			$range['inclusive'] = true;
			$args['date_query'] = [ $range ];
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="paiements-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$num = function ( $cents ) {
			return number_format( $cents / 100, 2, ',', '' );
		};
		fputcsv( $out, [ 'Référence', 'Dossier', 'Date de la demande', 'Client', 'E-mail', 'Type', 'Prestation', 'Devise', 'Montant demandé', 'Statut', 'Mode', 'Payé / débité le', 'Montant encaissé', 'Montant remboursé', 'Paiement Stripe', 'Conditions acceptées le' ], ';' );
		foreach ( get_posts( $args ) as $id ) {
			$d         = self::data( $id );
			$collected = 0;
			if ( in_array( $d['status'], [ 'paid', 'refunded' ], true ) ) {
				$collected = $d['amount'];
			} elseif ( $d['debited'] ) {
				$collected = $d['debited'];
			}
			fputcsv(
				$out,
				[
					$d['ref'],
					self::reference( $d['dossier'] ),
					mysql2date( 'd/m/Y', $d['created'] ),
					$d['client_name'],
					$d['client_email'],
					self::type_label( $d['type'] ),
					$d['label'],
					strtoupper( $d['currency'] ),
					$num( $d['amount'] ),
					self::status_label( $d['status'] ),
					TSRP_Settings::mode_label( $d['mode'] ),
					$d['paid_at'] ? mysql2date( 'd/m/Y H:i', $d['paid_at'] ) : '',
					$num( $collected ),
					$num( 'refunded' === $d['status'] && ! $d['refunded'] ? $collected : $d['refunded'] ),
					$d['intent'],
					$d['consent'] ? mysql2date( 'd/m/Y H:i', $d['consent']['at'] ) : '',
				],
				';'
			);
		}
		fclose( $out );
		exit;
	}

	public static function row_actions( $actions, $post ) {
		if ( TSRP_CPT === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'], $actions['view'] );
		}
		return $actions;
	}

	public static function filters_ui( $post_type ) {
		if ( TSRP_CPT !== $post_type ) {
			return;
		}
		$status = isset( $_GET['tsrp_f_status'] ) ? sanitize_key( wp_unslash( $_GET['tsrp_f_status'] ) ) : ''; // phpcs:ignore
		$type   = isset( $_GET['tsrp_f_type'] ) ? sanitize_key( wp_unslash( $_GET['tsrp_f_type'] ) ) : ''; // phpcs:ignore

		echo '<select name="tsrp_f_status"><option value="">Tous les statuts</option>';
		foreach ( self::statuses() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $status, $key, false ), esc_html( $label ) );
		}
		echo '</select> <select name="tsrp_f_type"><option value="">Tous les types</option>';
		foreach ( self::types() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $type, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public static function filters_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || TSRP_CPT !== $query->get( 'post_type' ) ) {
			return;
		}
		$meta   = [];
		$status = isset( $_GET['tsrp_f_status'] ) ? sanitize_key( wp_unslash( $_GET['tsrp_f_status'] ) ) : ''; // phpcs:ignore
		$type   = isset( $_GET['tsrp_f_type'] ) ? sanitize_key( wp_unslash( $_GET['tsrp_f_type'] ) ) : ''; // phpcs:ignore
		if ( array_key_exists( $status, self::statuses() ) ) {
			$meta[] = [ 'key' => '_tsrp_status', 'value' => $status ];
		}
		if ( array_key_exists( $type, self::types() ) ) {
			$meta[] = [ 'key' => '_tsrp_type', 'value' => $type ];
		}
		if ( $meta ) {
			$query->set( 'meta_query', $meta );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	private static function guard() {
		$id = isset( $_GET['payment'] ) ? absint( $_GET['payment'] ) : 0;
		if ( ! $id || TSRP_CPT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Action non autorisée.', '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'tsrp_action_' . $id );
		return $id;
	}

	/**
	 * Montant confirmé dans la fenêtre, en centimes. Uniquement en POST : ni un lien, ni un
	 * rechargement de page ne peut débiter ou rembourser.
	 */
	private static function confirmed_cents( $id ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '';
		if ( 'POST' !== $method || ! isset( $_POST['cents'] ) || ! ctype_digit( (string) $_POST['cents'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			TSRP_Settings::flash( 'error', 'Aucun montant confirmé : rien n’a été fait. Rechargez la page, puis réessayez.' );
			self::back( $id );
		}
		return (int) $_POST['cents']; // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function back( $id ) {
		wp_safe_redirect( get_edit_post_link( $id, 'url' ) );
		exit;
	}

	public static function action_send_email() {
		$id = self::guard();
		if ( 'pending' !== self::status( $id ) ) {
			TSRP_Settings::flash( 'error', 'L’e-mail ne peut être envoyé que pour une demande en attente de paiement.' );
		} elseif ( TSRP_Mailer::send_request( $id ) ) {
			TSRP_Settings::flash( 'success', 'E-mail envoyé au client.' );
		} else {
			TSRP_Settings::flash( 'error', 'L’e-mail n’a pas pu être envoyé. Vérifiez le nom, l’adresse du client et le montant. ' . esc_html( TSRP_Mailer::last_error() ) );
		}
		self::back( $id );
	}

	public static function action_sync() {
		$id  = self::guard();
		$res = self::sync( $id );
		if ( is_wp_error( $res ) ) {
			TSRP_Settings::flash( 'error', 'Actualisation impossible : ' . esc_html( $res->get_error_message() ) );
		} elseif ( 'paid' === self::status( $id ) ) {
			TSRP_Settings::flash( 'success', 'Le paiement est bien reçu : le statut est passé à « Payé ».' );
		} else {
			TSRP_Settings::flash( 'info', 'Stripe n’indique pas encore de paiement pour cette demande.' );
		}
		self::back( $id );
	}

	/**
	 * Remboursement total ou partiel. Pour une caution débitée en plusieurs fois,
	 * le montant est réparti sur les débits, du plus récent au plus ancien.
	 */
	public static function action_refund() {
		$id  = self::guard();
		$d   = self::data( $id );
		$max = self::refundable( $d );
		if ( $max <= 0 ) {
			TSRP_Settings::flash( 'error', 'Rien à rembourser sur cette demande.' );
			self::back( $id );
		}
		$cents = self::confirmed_cents( $id );
		if ( $cents < 1 || $cents > $max ) {
			TSRP_Settings::flash( 'error', 'Montant invalide : il doit être compris entre 0,01 et ' . esc_html( self::format_amount( $max, $d['currency'] ) ) . '.' );
			self::back( $id );
		}
		// Verrou : double clic, webhook ou autre opération en même temps.
		$from = $d['status'];
		if ( ! self::transition( $id, $from, 'processing' ) ) {
			TSRP_Settings::flash( 'error', 'Une opération est déjà en cours sur cette demande.' );
			self::back( $id );
		}
		$op      = self::start_op( $id, 'refund', $from, $cents, self::reason_from_post() );
		$entries = self::refund_entries( $d, $from );
		$done    = 0;
		$error   = null;

		for ( $i = count( $entries ) - 1; $i >= 0 && $done < $cents; $i-- ) {
			$left = (int) $entries[ $i ]['cents'] - (int) $entries[ $i ]['refunded'];
			if ( $left <= 0 ) {
				continue;
			}
			$part = min( $left, $cents - $done );
			$res  = TSRP_Stripe::refund_intent( $id, (string) $entries[ $i ]['intent'], $part, $op['key'] . '-' . $i );
			if ( is_wp_error( $res ) ) {
				$error = $res;
				break;
			}
			$entries[ $i ]['refunded'] = (int) $entries[ $i ]['refunded'] + $part;
			$done                     += $part;
			if ( ! empty( $res['id'] ) ) {
				update_post_meta( $id, '_tsrp_refund_id', sanitize_text_field( $res['id'] ) );
			}
		}

		if ( $error && ! TSRP_Stripe::is_refusal( $error ) ) {
			// Pas de réponse : le remboursement a peut-être eu lieu. La demande reste verrouillée le temps de vérifier.
			self::log( $id, 'Remboursement de ' . self::format_amount( $cents, $d['currency'] ) . ' sans réponse de Stripe : ' . $error->get_error_message() );
			self::flash_resolved( self::resolve_op( $id ) );
			self::back( $id );
		}

		if ( $done ) {
			self::finish_refund( $id, $entries );
		}
		if ( $error ) {
			if ( $done ) {
				self::log( $id, 'Remboursement incomplet : ' . $error->get_error_message() );
			} else {
				self::op_failed( $id, $op, 'Échec du remboursement : ' . $error->get_error_message() );
			}
			TSRP_Settings::flash( 'error', ( $done ? 'Remboursement incomplet : ' . esc_html( self::format_amount( $done, $d['currency'] ) ) . ' remboursés. ' : '' ) . 'Stripe a refusé : ' . esc_html( $error->get_error_message() ) );
		} else {
			TSRP_Settings::flash( 'success', 'Remboursement de ' . esc_html( self::format_amount( $done, $d['currency'] ) ) . ' effectué. Le client le verra sous quelques jours ouvrés selon sa banque.' );
		}
		self::back( $id );
	}

	/** Retire la carte enregistrée d’une caution déjà débitée : plus aucun débit possible. */
	public static function action_remove_card() {
		$id = self::guard();
		$d  = self::data( $id );
		if ( 'debited' !== $d['status'] || $d['card_removed'] ) {
			TSRP_Settings::flash( 'error', 'Aucune carte à retirer sur cette demande.' );
			self::back( $id );
		}
		$res = TSRP_Stripe::release( $id, 'card_saved' );
		if ( is_wp_error( $res ) ) {
			TSRP_Settings::flash( 'error', 'Stripe a refusé : ' . esc_html( $res->get_error_message() ) );
			self::back( $id );
		}
		update_post_meta( $id, '_tsrp_card_removed', 1 );
		self::log( $id, 'Carte du client retirée : plus aucun débit possible.' );
		TSRP_Settings::flash( 'success', 'Carte retirée : la caution est close.' );
		self::back( $id );
	}

	public static function action_receipt() {
		TSRP_Receipt::output( self::guard() );
	}

	/**
	 * Nouvelle demande dans le même dossier (solde ou caution), préremplie.
	 */
	private static function create_linked( $from_id, $type ) {
		$d       = self::data( $from_id );
		$dossier = $d['dossier'];
		$amount  = 0;
		$total   = 0;
		if ( 'solde' === $type ) {
			$total  = self::dossier_total( $dossier );
			$amount = max( 0, $total - self::dossier_paid( $dossier ) );
		} else {
			$amount = (int) TSRP_Settings::get( 'caution_default' );
		}
		$name = self::type_label( $type ) . ' – ' . ( '' !== $d['client_name'] ? $d['client_name'] : 'client sans nom' ) . ( $amount ? ' – ' . self::format_amount( $amount, $d['currency'] ) : '' );
		$id   = wp_insert_post(
			[
				'post_type'   => TSRP_CPT,
				'post_status' => 'publish',
				'post_title'  => wp_slash( $name ),
			],
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$meta = [
			'_tsrp_token'        => wp_generate_password( 32, false, false ),
			'_tsrp_status'       => 'pending',
			'_tsrp_mode'         => TSRP_Settings::mode(),
			'_tsrp_currency'     => $d['currency'],
			'_tsrp_type'         => $type,
			'_tsrp_amount'       => $amount,
			'_tsrp_client_name'  => $d['client_name'],
			'_tsrp_client_email' => $d['client_email'],
			'_tsrp_lang'         => $d['lang'],
			'_tsrp_label'        => $d['label'],
			'_tsrp_dossier'      => $dossier,
			'_tsrp_caution_mode' => TSRP_Settings::get( 'caution_mode' ),
		];
		if ( $total ) {
			$meta['_tsrp_total'] = $total;
		}
		if ( (int) TSRP_Settings::get( 'due_days' ) > 0 ) {
			$meta['_tsrp_due'] = wp_date( 'Y-m-d', time() + (int) TSRP_Settings::get( 'due_days' ) * DAY_IN_SECONDS );
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		self::log( $id, 'Demande créée depuis le dossier ' . self::reference( $dossier ) . '.' );
		return $id;
	}

	private static function action_new_linked( $type ) {
		$from = self::guard();
		$id   = self::create_linked( $from, $type );
		if ( is_wp_error( $id ) ) {
			TSRP_Settings::flash( 'error', 'Création impossible : ' . esc_html( $id->get_error_message() ) );
			self::back( $from );
		}
		TSRP_Settings::flash( 'success', ( 'solde' === $type ? 'Demande de solde créée' : 'Demande de caution créée' ) . ' : vérifiez le montant, puis cochez « Envoyer la demande par e-mail » et enregistrez.' );
		self::back( $id );
	}

	public static function action_new_solde() {
		self::action_new_linked( 'solde' );
	}

	public static function action_new_caution() {
		self::action_new_linked( 'caution' );
	}

	public static function action_cancel() {
		$id = self::guard();
		if ( 'pending' !== self::status( $id ) ) {
			TSRP_Settings::flash( 'error', 'Seule une demande en attente peut être annulée.' );
			self::back( $id );
		}
		// On ferme d’abord les pages Stripe ouvertes : sinon le client pourrait encore payer.
		$closed = self::expire_sessions( $id );
		if ( 'pending' !== self::status( $id ) ) {
			TSRP_Settings::flash( 'warning', 'Le client vient de régler la demande : elle n’a pas été annulée.' );
			self::back( $id );
		}
		if ( ! $closed ) {
			TSRP_Settings::flash( 'error', 'Annulation impossible pour l’instant : une page de paiement Stripe est encore ouverte, ou le client vient de payer et sa banque n’a pas encore confirmé. Réessayez plus tard.' );
			self::back( $id );
		}
		if ( self::transition( $id, 'pending', 'cancelled' ) ) {
			self::log( $id, 'Demande annulée.' );
			TSRP_Settings::flash( 'success', 'Demande annulée : le lien de paiement n’est plus actif.' );
		} else {
			TSRP_Settings::flash( 'error', 'Seule une demande en attente peut être annulée.' );
		}
		self::back( $id );
	}

	/* ------------------------------------------------------------------ */
	/* Opérations sur une caution (débit, libération)                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Note l’opération avant d’appeler Stripe : si la requête s’interrompt, on sait quoi vérifier.
	 */
	private static function start_op( $id, $type, $from, $cents = 0, array $reason = [] ) {
		$n = (int) get_post_meta( $id, '_tsrp_op_count', true ) + 1;
		update_post_meta( $id, '_tsrp_op_count', $n );
		$op = [
			'type'   => $type,
			'from'   => $from,
			'cents'  => (int) $cents,
			'before' => (int) get_post_meta( $id, '_tsrp_refunded_amount', true ),
			'at'     => time(),
			'key'    => 'tsrp-' . $type . '-' . (int) $id . '-' . $n,
			'intent' => '',
			'reason' => $reason,
		];
		update_post_meta( $id, '_tsrp_op', $op );
		return $op;
	}

	private static function reason_log( $reason ) {
		$text = self::reason_text( $reason );
		return '' === $text ? '' : ' Motif : ' . $text . '.';
	}

	public static function current_op( $id ) {
		$op = get_post_meta( $id, '_tsrp_op', true );
		return is_array( $op ) ? $op : [];
	}

	/** L’opération n’a pas eu lieu : la caution revient à son état précédent. */
	private static function op_failed( $id, array $op, $message ) {
		self::transition( $id, 'processing', $op['from'] );
		delete_post_meta( $id, '_tsrp_op' );
		self::log( $id, $message );
	}

	private static function finish_debit( $id, $intent, $cents ) {
		if ( ! self::transition( $id, 'processing', 'debited' ) ) {
			return false;
		}
		$op       = self::current_op( $id );
		$d        = self::data( $id );
		$reason   = isset( $op['reason'] ) ? $op['reason'] : [];
		$debits   = self::debits( $d );
		$debits[] = [
			'intent'   => sanitize_text_field( (string) $intent ),
			'cents'    => (int) $cents,
			'refunded' => 0,
			'at'       => current_time( 'mysql' ),
			'reason'   => $reason,
		];
		$total = array_sum( wp_list_pluck( $debits, 'cents' ) );
		if ( $intent ) {
			update_post_meta( $id, '_tsrp_payment_intent', sanitize_text_field( $intent ) );
		}
		update_post_meta( $id, '_tsrp_debits', $debits );
		update_post_meta( $id, '_tsrp_debited', (int) $total );
		update_post_meta( $id, '_tsrp_paid_at', current_time( 'mysql' ) );
		delete_post_meta( $id, '_tsrp_op' );
		$rest = ( isset( $op['from'] ) && 'authorized' === $op['from'] && $cents < $d['amount'] ) ? ' Le reste de l’empreinte est libéré.' : '';
		self::log( $id, 'Caution débitée : ' . self::format_amount( $cents, $d['currency'] ) . ( count( $debits ) > 1 ? ' (total débité : ' . self::format_amount( $total, $d['currency'] ) . ')' : '' ) . '.' . $rest . self::reason_log( $reason ) );
		do_action( 'tsrp_payment_debited', $id, (int) $cents );
		TSRP_Mailer::send_status_client( $id, [ 'cents' => (int) $cents, 'reason' => $reason ] );
		return true;
	}

	/**
	 * Paiements remboursables de la demande, avec la part déjà remboursée de chacun.
	 *
	 * @param string $from Statut hors opération : paid|debited|refunded.
	 */
	private static function refund_entries( array $d, $from ) {
		if ( 'debited' === $from || ( 'paid' !== $from && $d['debited'] ) ) {
			return self::debits( $d );
		}
		return [ [ 'intent' => $d['intent'], 'cents' => $d['amount'], 'refunded' => $d['refunded'] ] ];
	}

	/**
	 * Relit chez Stripe la part remboursée de chaque paiement.
	 *
	 * @return array|WP_Error Les mêmes paiements, « refunded » à jour.
	 */
	private static function read_refunds( array $d, array $entries ) {
		// Débit partiel d’une empreinte : la part jamais débitée peut figurer comme un
		// remboursement sans mouvement d’argent. Elle n’a pas été rendue au client.
		$partial_hold = 'caution' === $d['type'] && 'empreinte' === $d['caution_mode'] && $d['debited'] < $d['amount'];
		foreach ( $entries as $i => $entry ) {
			$sum = TSRP_Stripe::refunded_amount( $d['mode'], (string) $entry['intent'], $partial_hold );
			if ( is_wp_error( $sum ) ) {
				return $sum;
			}
			$entries[ $i ]['refunded'] = min( (int) $entry['cents'], max( (int) $entry['refunded'], $sum ) );
		}
		return $entries;
	}

	/**
	 * Enregistre un remboursement constaté : montants, statut, historique, e-mail au client.
	 *
	 * Les montants sont écrits avant de lever le verrou, pour ne jamais proposer de
	 * rembourser à nouveau ce qui l’a déjà été.
	 */
	private static function finish_refund( $id, array $entries ) {
		$op      = self::current_op( $id );
		$running = 'processing' === self::status( $id );
		$from    = $running ? $op['from'] : self::status( $id );
		$d       = self::data( $id );
		$before  = $running && isset( $op['before'] ) ? (int) $op['before'] : $d['refunded'];
		$total   = (int) array_sum( wp_list_pluck( $entries, 'refunded' ) );
		$diff    = $total - $before;
		if ( $diff <= 0 ) {
			return false;
		}
		$debited = ( 'debited' === $from );
		if ( $debited ) {
			update_post_meta( $id, '_tsrp_debits', $entries );
		}
		update_post_meta( $id, '_tsrp_refunded_amount', $total );

		$full = $total >= ( $debited ? $d['debited'] : $d['amount'] );
		$to   = $full ? 'refunded' : $from;
		if ( ( $running || $full ) && ! self::transition( $id, $running ? 'processing' : $from, $to ) ) {
			return false; // Déjà terminé par le webhook ou la tâche automatique.
		}
		if ( $running ) {
			delete_post_meta( $id, '_tsrp_op' );
		}

		$amount = self::format_amount( $diff, $d['currency'] );
		$reason = ( $running && isset( $op['reason'] ) ) ? $op['reason'] : [];
		if ( $full ) {
			update_post_meta( $id, '_tsrp_refunded_at', current_time( 'mysql' ) );
			self::log( $id, 'Paiement remboursé (dernier remboursement : ' . $amount . ').' . self::reason_log( $reason ) );
			do_action( 'tsrp_payment_refunded', $id );
			TSRP_Mailer::send_status_client( $id, [ 'cents' => $diff, 'reason' => $reason ] );
		} else {
			self::log( $id, 'Remboursement partiel : ' . $amount . ' (total remboursé : ' . self::format_amount( $total, $d['currency'] ) . ').' . self::reason_log( $reason ) );
			do_action( 'tsrp_payment_refunded_partial', $id, $diff );
			TSRP_Mailer::send_status_client(
				$id,
				[
					'event'  => 'refund_partial',
					'cents'  => $diff,
					'reason' => $reason,
				]
			);
		}
		return true;
	}

	/**
	 * Remboursement signalé par Stripe (fait depuis le site ou depuis le tableau de bord Stripe).
	 *
	 * @return string|WP_Error
	 */
	public static function sync_refunds( $id ) {
		$status = self::status( $id );
		if ( 'processing' === $status ) {
			$op = self::current_op( $id );
			if ( ! $op || 'refund' !== $op['type'] ) {
				return new WP_Error( 'tsrp_busy', 'Une autre opération est en cours sur cette demande.' );
			}
			$res = self::resolve_op( $id );
			return is_wp_error( $res ) ? $res : 'ok : ' . $res['state'];
		}
		if ( ! in_array( $status, [ 'paid', 'debited' ], true ) ) {
			return 'ok : rien à enregistrer';
		}
		$d       = self::data( $id );
		$entries = self::read_refunds( $d, self::refund_entries( $d, $status ) );
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}
		return self::finish_refund( $id, $entries ) ? 'ok' : 'ok : déjà enregistré';
	}

	private static function finish_release( $id, $message = 'Caution libérée.' ) {
		if ( ! self::transition( $id, 'processing', 'released' ) ) {
			return false;
		}
		update_post_meta( $id, '_tsrp_released_at', current_time( 'mysql' ) );
		delete_post_meta( $id, '_tsrp_op' );
		self::log( $id, $message );
		do_action( 'tsrp_payment_released', $id );
		TSRP_Mailer::send_status_client( $id );
		return true;
	}

	/**
	 * PaymentIntent concerné par l’opération (null : aucun paiement n’a été créé).
	 *
	 * @return array|null|WP_Error
	 */
	private static function op_intent( $id, array $op, $mode ) {
		$intent = ( 'authorized' === $op['from'] ) ? (string) get_post_meta( $id, '_tsrp_payment_intent', true ) : (string) $op['intent'];
		if ( '' !== $intent ) {
			return TSRP_Stripe::request( 'GET', 'payment_intents/' . rawurlencode( $intent ), [], $mode );
		}
		// Débit sur carte enregistrée resté sans réponse : on cherche le paiement créé avec la clé de l’opération.
		$list = TSRP_Stripe::request(
			'GET',
			'payment_intents',
			[
				'customer' => (string) get_post_meta( $id, '_tsrp_customer', true ),
				'limit'    => 20,
			],
			$mode
		);
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		foreach ( isset( $list['data'] ) && is_array( $list['data'] ) ? $list['data'] : [] as $pi ) {
			if ( isset( $pi['metadata']['tsrp_op'] ) && $op['key'] === $pi['metadata']['tsrp_op'] ) {
				return $pi;
			}
		}
		return null;
	}

	/**
	 * Termine une opération restée « en cours » d’après l’état réel chez Stripe.
	 *
	 * @return array|WP_Error [ state => done|reverted|waiting|none, message ].
	 */
	public static function resolve_op( $id ) {
		if ( 'processing' !== self::status( $id ) ) {
			return [ 'state' => 'none', 'message' => 'Aucune opération en cours.' ];
		}
		$op = self::current_op( $id );
		if ( ! $op ) {
			return new WP_Error( 'tsrp_no_op', 'Opération inconnue : vérifiez la demande dans Stripe.' );
		}
		$mode = self::mode_of( $id );

		if ( 'simulation' === $mode ) {
			self::op_failed( $id, $op, 'Opération interrompue (simulation) : statut rétabli.' );
			return [ 'state' => 'reverted', 'message' => 'Opération interrompue : la demande est revenue à son état précédent.' ];
		}

		// Remboursement : Stripe fait foi sur ce qui a été rendu.
		if ( 'refund' === $op['type'] ) {
			$d       = self::data( $id );
			$entries = self::read_refunds( $d, self::refund_entries( $d, $op['from'] ) );
			if ( is_wp_error( $entries ) ) {
				return $entries;
			}
			$diff = (int) array_sum( wp_list_pluck( $entries, 'refunded' ) ) - (int) $op['before'];
			if ( $diff < (int) $op['cents'] && time() - (int) $op['at'] < 120 ) {
				return [ 'state' => 'waiting', 'message' => 'Stripe n’a pas encore enregistré tout le remboursement. Vérifiez de nouveau dans deux minutes.' ];
			}
			if ( $diff > 0 ) {
				self::finish_refund( $id, $entries );
				$short = $diff < (int) $op['cents'] ? ' sur les ' . self::format_amount( $op['cents'], $d['currency'] ) . ' demandés' : '';
				return [ 'state' => 'done', 'message' => 'Remboursement effectué : ' . self::format_amount( $diff, $d['currency'] ) . $short . '.' ];
			}
			self::op_failed( $id, $op, 'Le remboursement n’a pas eu lieu.' );
			return [ 'state' => 'reverted', 'message' => 'Le remboursement n’a pas eu lieu : vous pouvez le relancer.' ];
		}

		// Libération d’une carte enregistrée : la carte est-elle encore rattachée au client ?
		if ( 'release' === $op['type'] && 'card_saved' === $op['from'] ) {
			$pm  = (string) get_post_meta( $id, '_tsrp_payment_method', true );
			$res = TSRP_Stripe::request( 'GET', 'payment_methods/' . rawurlencode( $pm ), [], $mode );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			if ( empty( $res['customer'] ) ) {
				self::finish_release( $id );
				return [ 'state' => 'done', 'message' => 'Caution libérée.' ];
			}
			self::op_failed( $id, $op, 'La carte est toujours enregistrée : la libération n’a pas eu lieu.' );
			return [ 'state' => 'reverted', 'message' => 'La libération n’a pas eu lieu : la carte est toujours enregistrée.' ];
		}

		$pi = self::op_intent( $id, $op, $mode );
		if ( is_wp_error( $pi ) ) {
			return $pi;
		}
		$status = ( is_array( $pi ) && isset( $pi['status'] ) ) ? (string) $pi['status'] : '';

		if ( null === $pi && time() - (int) $op['at'] < 120 ) {
			return [ 'state' => 'waiting', 'message' => 'Stripe n’a pas encore enregistré ce débit. Vérifiez de nouveau dans une ou deux minutes.' ];
		}

		if ( 'release' === $op['type'] ) {
			if ( 'canceled' === $status ) {
				self::finish_release( $id );
				return [ 'state' => 'done', 'message' => 'Caution libérée.' ];
			}
			if ( 'requires_capture' === $status ) {
				self::op_failed( $id, $op, 'L’empreinte est toujours active : la libération n’a pas eu lieu.' );
				return [ 'state' => 'reverted', 'message' => 'La libération n’a pas eu lieu : l’empreinte est toujours active.' ];
			}
			return new WP_Error( 'tsrp_unexpected', 'État Stripe inattendu (' . $status . ') : vérifiez la caution dans Stripe.' );
		}

		// Débit.
		if ( 'succeeded' === $status ) {
			$cents = isset( $pi['amount_received'] ) ? (int) $pi['amount_received'] : (int) $op['cents'];
			self::finish_debit( $id, $pi['id'], $cents );
			return [ 'state' => 'done', 'message' => 'Caution débitée : ' . self::format_amount( $cents, self::data( $id )['currency'] ) . '.' ];
		}
		if ( 'processing' === $status ) {
			return [ 'state' => 'waiting', 'message' => 'La banque confirme encore le débit. Vérifiez de nouveau un peu plus tard.' ];
		}
		if ( 'authorized' === $op['from'] && 'canceled' === $status ) {
			self::finish_release( $id, 'L’empreinte a expiré chez la banque : rien n’a pu être débité.' );
			return [ 'state' => 'reverted', 'message' => 'L’empreinte a expiré chez la banque : rien n’a pu être débité.' ];
		}
		self::op_failed( $id, $op, 'Le débit n’a pas abouti' . ( '' !== $status ? ' (statut Stripe : ' . $status . ')' : '' ) . '.' );
		return [ 'state' => 'reverted', 'message' => 'Le débit n’a pas abouti : la caution est revenue à son état précédent.' ];
	}

	private static function flash_resolved( $res ) {
		if ( is_wp_error( $res ) ) {
			TSRP_Settings::flash( 'warning', 'Résultat inconnu : Stripe n’a pas pu être interrogé (' . esc_html( $res->get_error_message() ) . '). Cliquez sur « Vérifier auprès de Stripe » dans un instant.' );
			return;
		}
		$types = [ 'done' => 'success', 'reverted' => 'error', 'waiting' => 'info', 'none' => 'info' ];
		TSRP_Settings::flash( $types[ $res['state'] ], esc_html( $res['message'] ) );
	}

	public static function action_resolve() {
		$id = self::guard();
		self::flash_resolved( self::resolve_op( $id ) );
		self::back( $id );
	}

	public static function action_release() {
		$id   = self::guard();
		$from = self::status( $id );
		if ( ! in_array( $from, [ 'authorized', 'card_saved' ], true ) || ! self::transition( $id, $from, 'processing' ) ) {
			TSRP_Settings::flash( 'error', 'Seule une caution en cours (empreinte ou carte enregistrée) peut être libérée.' );
			self::back( $id );
		}
		self::start_op( $id, 'release', $from );

		$res = TSRP_Stripe::release( $id, $from );
		if ( ! is_wp_error( $res ) ) {
			self::finish_release( $id );
			TSRP_Settings::flash( 'success', 'Caution libérée.' );
			self::back( $id );
		}

		// Échec ou réponse perdue : l’empreinte a peut-être déjà expiré, ou la libération a eu lieu.
		self::log( $id, 'Libération : ' . $res->get_error_message() );
		self::flash_resolved( self::resolve_op( $id ) );
		self::back( $id );
	}

	public static function action_debit() {
		$id    = self::guard();
		$from  = self::status( $id );
		$d     = self::data( $id );
		$cents = self::confirmed_cents( $id );

		if ( ! self::can_debit_more( $d ) ) {
			TSRP_Settings::flash( 'error', 'Seule une caution en cours (empreinte ou carte enregistrée) peut être débitée.' );
			self::back( $id );
		}
		$max = $d['amount'] - $d['debited'];
		if ( $cents < 50 || $cents > $max ) {
			TSRP_Settings::flash( 'error', 'Montant invalide : il doit être compris entre 0,50 et ' . esc_html( self::format_amount( $max, $d['currency'] ) ) . '.' );
			self::back( $id );
		}
		$reason = self::reason_from_post();
		if ( '' === $reason['key'] || ( 'autre' === $reason['key'] && '' === $reason['detail'] ) ) {
			TSRP_Settings::flash( 'error', 'Indiquez le motif du débit : le client le recevra par e-mail.' );
			self::back( $id );
		}
		if ( ! self::transition( $id, $from, 'processing' ) ) {
			TSRP_Settings::flash( 'error', 'Une opération est déjà en cours sur cette caution.' );
			self::back( $id );
		}
		$op  = self::start_op( $id, 'debit', $from, $cents, $reason );
		$res = TSRP_Stripe::debit( $id, $from, $cents, $op['key'] );

		if ( is_wp_error( $res ) ) {
			if ( TSRP_Stripe::is_refusal( $res ) ) {
				// Stripe a répondu par un refus : rien n’a été débité.
				self::op_failed( $id, $op, 'Échec du débit de ' . self::format_amount( $cents, $d['currency'] ) . ' : ' . $res->get_error_message() );
				TSRP_Settings::flash( 'error', 'Débit refusé : ' . esc_html( $res->get_error_message() ) );
				self::back( $id );
			}
			// Pas de réponse : le débit a peut-être eu lieu. La caution reste verrouillée le temps de vérifier.
			self::log( $id, 'Débit de ' . self::format_amount( $cents, $d['currency'] ) . ' sans réponse de Stripe : ' . $res->get_error_message() );
			self::flash_resolved( self::resolve_op( $id ) );
			self::back( $id );
		}

		$status = isset( $res['status'] ) ? (string) $res['status'] : '';
		if ( ! empty( $res['id'] ) && 'authorized' !== $from ) {
			$op['intent'] = sanitize_text_field( $res['id'] );
			update_post_meta( $id, '_tsrp_op', $op );
		}

		if ( 'succeeded' === $status ) {
			self::finish_debit( $id, isset( $res['id'] ) ? $res['id'] : '', $cents );
			$rest = ( 'authorized' === $from && $cents < $d['amount'] ) ? ' Le reste de l’empreinte est libéré.' : '';
			TSRP_Settings::flash( 'success', 'Caution débitée : ' . esc_html( self::format_amount( $cents, $d['currency'] ) ) . '.' . esc_html( $rest ) );
		} elseif ( 'processing' === $status ) {
			// La banque n’a pas encore confirmé : surtout pas de nouveau débit en attendant.
			self::log( $id, 'Débit de ' . self::format_amount( $cents, $d['currency'] ) . ' en cours de confirmation par la banque.' );
			TSRP_Settings::flash( 'info', 'Débit en cours de confirmation par la banque. La caution reste verrouillée ; « Vérifier auprès de Stripe » mettra le statut à jour.' );
		} else {
			self::op_failed( $id, $op, 'Le débit n’a pas abouti (statut Stripe : ' . $status . ').' );
			TSRP_Settings::flash( 'error', 'Le débit n’a pas abouti (statut Stripe : ' . esc_html( $status ) . '). La banque demande peut-être une authentification du client : contactez-le.' );
		}
		self::back( $id );
	}
}
