<?php
/**
 * Réception des événements Stripe (webhook).
 *
 * URL : https://votre-site.fr/?tsrp-webhook=1
 * (volontairement hors de l’API REST, souvent restreinte par les extensions de sécurité)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Webhook {

	public static function init() {
		add_action( 'init', [ __CLASS__, 'maybe_handle' ], 20 );
	}

	public static function maybe_handle() {
		if ( ! isset( $_GET['tsrp-webhook'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '';
		if ( 'POST' !== $method ) {
			nocache_headers();
			status_header( 405 );
			header( 'Allow: POST' );
			echo 'Ce point d’entrée est réservé à Stripe (POST).';
			exit;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		$payload   = file_get_contents( 'php://input' );
		$signature = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? $_SERVER['HTTP_STRIPE_SIGNATURE'] : '';
		$event     = self::verify( $payload, $signature );

		if ( is_wp_error( $event ) ) {
			status_header( 400 );
			echo esc_html( $event->get_error_message() );
			exit;
		}

		$result = self::process( $event );

		if ( is_wp_error( $result ) ) {
			// Problème passager : une réponse en erreur fait renvoyer l’événement par Stripe
			// (pendant 3 jours en mode live). Répondre 200 ferait perdre le paiement.
			$retry = self::is_temporary( $result );
			status_header( $retry ? 500 : 200 );
			echo esc_html( 'erreur : ' . $result->get_error_message() );
			exit;
		}

		status_header( 200 );
		echo esc_html( $result );
		exit;
	}

	/**
	 * Vérifie la signature Stripe (HMAC SHA-256, tolérance 5 minutes).
	 *
	 * @return array|WP_Error Événement décodé.
	 */
	private static function verify( $payload, $header ) {
		$secrets = array_filter(
			[
				TSRP_Settings::webhook_secret( 'test' ),
				TSRP_Settings::webhook_secret( 'live' ),
			]
		);
		if ( ! $secrets ) {
			return new WP_Error( 'tsrp_no_secret', 'Aucun secret de webhook configuré.' );
		}
		if ( '' === $header ) {
			return new WP_Error( 'tsrp_no_sig', 'Signature absente.' );
		}

		$timestamp  = 0;
		$signatures = [];
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$timestamp = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$signatures[] = $kv[1];
			}
		}
		if ( ! $timestamp || ! $signatures ) {
			return new WP_Error( 'tsrp_bad_sig', 'Signature illisible.' );
		}
		if ( abs( time() - $timestamp ) > 300 ) {
			return new WP_Error( 'tsrp_old_sig', 'Signature trop ancienne.' );
		}

		$valid = false;
		foreach ( $secrets as $secret ) {
			$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
			foreach ( $signatures as $sig ) {
				if ( hash_equals( $expected, $sig ) ) {
					$valid = true;
					break 2;
				}
			}
		}
		if ( ! $valid ) {
			return new WP_Error( 'tsrp_invalid_sig', 'Signature invalide.' );
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) ) {
			return new WP_Error( 'tsrp_bad_payload', 'Données invalides.' );
		}
		return $event;
	}

	/**
	 * L’erreur peut-elle disparaître toute seule, ou une fois la clé Stripe corrigée ?
	 */
	private static function is_temporary( WP_Error $error ) {
		if ( in_array( $error->get_error_code(), [ 'tsrp_mismatch', 'tsrp_no_session', 'tsrp_sim', 'tsrp_no_op', 'tsrp_no_pi', 'tsrp_unexpected' ], true ) ) {
			return false;
		}
		$data = (array) $error->get_error_data();
		return ! isset( $data['status'] ) || ! in_array( (int) $data['status'], [ 400, 404 ], true );
	}

	/**
	 * @return string|WP_Error Résultat, ou erreur si l’événement n’a pas pu être traité.
	 */
	private static function process( array $event ) {
		$type   = $event['type'];
		$object = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : [];
		$live   = ! empty( $event['livemode'] );

		switch ( $type ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				return self::session_paid( $object, $live );

			case 'checkout.session.async_payment_failed':
				$id = self::payment_id_from_session( $object );
				if ( $id ) {
					TSRP_Payments::log( $id, 'Le paiement a échoué (moyen de paiement différé refusé).' );
				}
				return 'ok';

			case 'charge.refunded':
				return self::charge_refunded( $object );

			case 'payment_intent.succeeded':
			case 'payment_intent.payment_failed':
			case 'payment_intent.canceled':
				return self::intent_changed( $object );
		}
		return 'ignoré';
	}

	private static function payment_id_from_session( array $session ) {
		$id = 0;
		if ( isset( $session['metadata']['tsrp_payment_id'] ) ) {
			$id = absint( $session['metadata']['tsrp_payment_id'] );
		} elseif ( ! empty( $session['client_reference_id'] ) ) {
			$id = absint( $session['client_reference_id'] );
		}
		return ( $id && TSRP_CPT === get_post_type( $id ) ) ? $id : 0;
	}

	private static function session_paid( array $session, $live ) {
		$id = self::payment_id_from_session( $session );
		if ( ! $id ) {
			return 'ignoré : demande introuvable';
		}
		$sid = isset( $session['id'] ) ? (string) $session['id'] : '';
		// La page doit venir de cette demande : connue du site, ou portant son lien secret dans
		// l’adresse de retour (deux clics simultanés peuvent faire oublier une page).
		$token = (string) get_post_meta( $id, '_tsrp_token', true );
		$ours  = '' !== $token && isset( $session['success_url'] ) && false !== strpos( (string) $session['success_url'], $token );
		if ( '' === $sid || ( ! $ours && ! in_array( $sid, TSRP_Payments::sessions( $id ), true ) ) ) {
			TSRP_Payments::log( $id, 'Événement Stripe ignoré : page de paiement inconnue ou fermée.' );
			return 'ignoré : session inconnue';
		}
		if ( $live !== ( 'live' === TSRP_Stripe::session_mode( $sid ) ) ) {
			return 'ignoré : mode différent';
		}
		// On relit la session auprès de Stripe : montant, empreinte ou carte enregistrée y sont vérifiés.
		$res = TSRP_Payments::sync( $id, $sid );
		if ( is_wp_error( $res ) ) {
			TSRP_Payments::log( $id, 'Paiement signalé par Stripe, mais vérification impossible : ' . $res->get_error_message() );
			return $res;
		}
		return 'ok';
	}

	/**
	 * Débit ou libération de caution resté « en cours » : on le termine d’après Stripe.
	 */
	private static function intent_changed( array $intent ) {
		$pi  = isset( $intent['id'] ) ? (string) $intent['id'] : '';
		$dup = '' !== $pi ? TSRP_Payments::find_id_by_duplicate( $pi ) : 0;
		if ( $dup ) {
			$res = TSRP_Payments::check_duplicate( $dup, $pi );
			return is_wp_error( $res ) ? $res : 'ok : doublon';
		}
		$id = isset( $intent['metadata']['tsrp_payment_id'] ) ? absint( $intent['metadata']['tsrp_payment_id'] ) : 0;
		if ( ! $id || TSRP_CPT !== get_post_type( $id ) || 'processing' !== TSRP_Payments::status( $id ) || ! TSRP_Payments::current_op( $id ) ) {
			return 'ignoré';
		}
		$res = TSRP_Payments::resolve_op( $id );
		return is_wp_error( $res ) ? $res : 'ok : ' . $res['state'];
	}

	/**
	 * Remboursement constaté chez Stripe (depuis le site ou depuis le tableau de bord Stripe).
	 */
	private static function charge_refunded( array $charge ) {
		$intent = isset( $charge['payment_intent'] ) ? (string) $charge['payment_intent'] : '';
		if ( '' === $intent ) {
			return 'ignoré';
		}
		$id = TSRP_Payments::find_id_by_duplicate( $intent );
		if ( $id ) {
			$res = TSRP_Payments::check_duplicate( $id, $intent );
			return is_wp_error( $res ) ? $res : 'ok : doublon';
		}
		$id = TSRP_Payments::find_id_by_meta( '_tsrp_payment_intent', $intent );
		if ( ! $id ) {
			$id = TSRP_Payments::find_id_by_debit( $intent );
		}
		if ( ! $id ) {
			return 'ignoré : demande introuvable';
		}

		// Le montant est relu chez Stripe, comme pour les paiements.
		return TSRP_Payments::sync_refunds( $id );
	}
}
