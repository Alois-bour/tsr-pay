<?php
/**
 * Appels à l’API Stripe (sans SDK : uniquement l’API HTTP de WordPress).
 * En mode simulation, aucun appel n’est fait : les opérations sont imitées localement.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Stripe {

	const API_BASE    = 'https://api.stripe.com/v1/';
	const API_VERSION = '2024-06-20';

	/**
	 * Requête vers l’API Stripe.
	 *
	 * @param string      $method GET|POST.
	 * @param string      $path   Chemin, ex. checkout/sessions.
	 * @param array       $params Paramètres.
	 * @param string|null $mode   test|live (mode courant par défaut).
	 * @param string      $idem   Clé d’idempotence (évite un double débit).
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, array $params = [], $mode = null, $idem = '' ) {
		if ( null === $mode ) {
			$mode = TSRP_Settings::mode();
		}
		if ( 'live' !== $mode && 'test' !== $mode ) {
			return new WP_Error( 'tsrp_sim', 'Mode simulation : aucun appel à Stripe.' );
		}
		$key = TSRP_Settings::secret_key( $mode );
		if ( '' === $key ) {
			return new WP_Error( 'tsrp_no_key', sprintf( 'Aucune clé secrète Stripe n’est enregistrée pour le mode %s.', $mode ) );
		}

		$url  = self::API_BASE . ltrim( $path, '/' );
		$args = [
			'method'  => $method,
			'timeout' => 30,
			'headers' => [
				'Authorization'  => 'Bearer ' . $key,
				'Stripe-Version' => self::API_VERSION,
				'User-Agent'     => 'TSR-Paiements/' . TSRP_VERSION . '; ' . home_url(),
			],
		];
		if ( '' !== $idem && 'POST' === $method ) {
			$args['headers']['Idempotency-Key'] = substr( $idem, 0, 255 );
		}

		$query = self::build_query( $params );
		if ( 'GET' === $method ) {
			if ( '' !== $query ) {
				$url .= '?' . $query;
			}
		} else {
			$args['body']                    = $query;
			$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'tsrp_http', 'Impossible de joindre Stripe : ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 || ! is_array( $data ) ) {
			$message = ( is_array( $data ) && isset( $data['error']['message'] ) )
				? $data['error']['message']
				: 'Réponse inattendue de Stripe (HTTP ' . $code . ').';
			return new WP_Error( 'tsrp_stripe', $message, [ 'status' => $code ] );
		}

		return $data;
	}

	/**
	 * Vrai si Stripe a clairement refusé (rien n’a eu lieu). Sans réponse, ou avec une
	 * erreur de son côté, l’opération a pu avoir lieu : il faut vérifier.
	 */
	public static function is_refusal( WP_Error $error ) {
		if ( in_array( $error->get_error_code(), [ 'tsrp_no_key', 'tsrp_no_pi', 'tsrp_no_pm' ], true ) ) {
			return true; // Aucune requête n’est partie.
		}
		$data = (array) $error->get_error_data();
		$http = isset( $data['status'] ) ? (int) $data['status'] : 0;
		return 'tsrp_stripe' === $error->get_error_code() && $http >= 400 && $http < 500 && 409 !== $http;
	}

	/**
	 * Total remboursé sur un paiement, d’après Stripe.
	 *
	 * @param bool $settled_only Ignore les lignes sans mouvement d’argent (part non débitée d’une empreinte).
	 * @return int|WP_Error Centimes.
	 */
	public static function refunded_amount( $mode, $intent, $settled_only = false ) {
		if ( '' === $intent ) {
			return new WP_Error( 'tsrp_no_pi', 'Aucun paiement Stripe n’est associé à cette demande.' );
		}
		$list = self::request( 'GET', 'refunds', [ 'payment_intent' => $intent, 'limit' => 100 ], $mode );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		if ( ! isset( $list['data'] ) || ! is_array( $list['data'] ) ) {
			return new WP_Error( 'tsrp_http', 'Réponse inattendue de Stripe.' );
		}
		$sum = 0;
		foreach ( $list['data'] as $refund ) {
			$status = isset( $refund['status'] ) ? $refund['status'] : '';
			if ( in_array( $status, [ 'failed', 'canceled' ], true ) || ( $settled_only && empty( $refund['balance_transaction'] ) ) ) {
				continue;
			}
			$sum += (int) $refund['amount'];
		}
		return $sum;
	}

	private static function build_query( array $params ) {
		array_walk_recursive(
			$params,
			function ( &$value ) {
				if ( is_bool( $value ) ) {
					$value = $value ? 'true' : 'false';
				}
			}
		);
		return http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	private static function sim_id( $prefix ) {
		return $prefix . '_sim_' . wp_generate_password( 20, false, false );
	}

	/**
	 * Mode d’une session d’après son identifiant (cs_live_…, cs_test_…, cs_sim_…).
	 */
	public static function session_mode( $session_id ) {
		if ( 0 === strpos( $session_id, 'cs_live_' ) ) {
			return 'live';
		}
		if ( 0 === strpos( $session_id, 'cs_test_' ) ) {
			return 'test';
		}
		return 'simulation';
	}

	/**
	 * Ferme une page de paiement Stripe encore ouverte.
	 *
	 * @return array|WP_Error Erreur si la session n’est plus ouverte (payée, expirée) ou injoignable.
	 */
	public static function expire_session( $session_id ) {
		$mode = self::session_mode( $session_id );
		if ( 'simulation' === $mode ) {
			return [ 'id' => $session_id, 'status' => 'expired' ];
		}
		return self::request( 'POST', 'checkout/sessions/' . rawurlencode( $session_id ) . '/expire', [], $mode );
	}

	/**
	 * Crée une session de paiement (Stripe Checkout, ou page de simulation du site).
	 *
	 * @return array|WP_Error Avec au moins « id » et « url ».
	 */
	public static function create_checkout_session( $payment_id ) {
		$mode = TSRP_Settings::mode();

		// Pages ouvertes dans un autre mode (le site est passé de test à live, par ex.) : on les ferme
		// avant de changer le mode de la demande, sinon leur paiement ne serait plus reconnu.
		$other = false;
		foreach ( TSRP_Payments::sessions( $payment_id ) as $sid ) {
			if ( self::session_mode( $sid ) !== $mode ) {
				$other = true;
			}
		}
		if ( $other ) {
			$closed = TSRP_Payments::expire_sessions( $payment_id, $mode );
			if ( 'pending' !== TSRP_Payments::status( $payment_id ) ) {
				return new WP_Error( 'tsrp_not_pending', 'Cette demande a déjà été réglée.' );
			}
			if ( ! $closed ) {
				return new WP_Error( 'tsrp_open_session', 'Une page de paiement ouverte dans un autre mode n’a pas pu être fermée. Merci de réessayer dans un instant.' );
			}
		}

		$d     = TSRP_Payments::data( $payment_id );
		$page  = TSRP_Frontend::payment_url( $d['token'] );
		$sep   = ( false === strpos( $page, '?' ) ) ? '?' : '&';
		$cmode = ( 'caution' === $d['type'] ) ? $d['caution_mode'] : 'payment';

		update_post_meta( $payment_id, '_tsrp_mode', $mode );

		if ( 'simulation' === $mode ) {
			$session = [
				'id'  => self::sim_id( 'cs' ),
				'url' => $page . $sep . 'tsrp_sim=1',
			];
			TSRP_Payments::add_session( $payment_id, $session['id'] );
			TSRP_Payments::log( $payment_id, 'Page de paiement de simulation ouverte.' );
			return $session;
		}

		$lang       = $d['lang'];
		$type_label = TSRP_I18n::type_label( $d['type'], $lang );
		$name       = $type_label . ' – ' . ( '' !== $d['label'] ? $d['label'] : TSRP_Settings::get( 'brand_name' ) );
		$name       = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 200 ) : substr( $name, 0, 200 );
		$metadata   = [
			'tsrp_payment_id' => (string) $payment_id,
			'tsrp_type'       => $d['type'],
			'tsrp_ref'        => $d['ref'],
		];

		$params = [
			'locale'              => TSRP_I18n::checkout_locale( $lang ),
			'client_reference_id' => (string) $payment_id,
			'success_url'         => $page . $sep . 'tsrp_return=success&sid={CHECKOUT_SESSION_ID}',
			'cancel_url'          => $page . $sep . 'tsrp_return=cancel',
			'metadata'            => $metadata,
		];

		if ( 'carte' === $cmode ) {
			// Carte enregistrée : rien n’est débité maintenant.
			$cparams  = [
				'email'    => $d['client_email'],
				'name'     => $d['client_name'],
				'metadata' => $metadata,
			];
			$customer = new WP_Error( 'tsrp_no_customer', '' );
			$existing = (string) get_post_meta( $payment_id, '_tsrp_customer', true );
			if ( '' !== $existing && get_post_meta( $payment_id, '_tsrp_customer_mode', true ) === $mode ) {
				// Client déjà créé pour cette demande : on met simplement ses coordonnées à jour.
				$customer = self::request( 'POST', 'customers/' . rawurlencode( $existing ), $cparams, $mode );
			}
			if ( is_wp_error( $customer ) ) {
				// La clé dépend de toutes les données envoyées : une correction du nom ne la réutilise pas.
				$customer = self::request( 'POST', 'customers', $cparams, $mode, 'tsrp-customer-' . $payment_id . '-' . md5( $mode . wp_json_encode( $cparams ) ) );
			}
			if ( is_wp_error( $customer ) ) {
				return $customer;
			}
			update_post_meta( $payment_id, '_tsrp_customer', sanitize_text_field( $customer['id'] ) );
			update_post_meta( $payment_id, '_tsrp_customer_mode', $mode );
			$params += [
				'mode'                 => 'setup',
				'customer'             => $customer['id'],
				'currency'             => strtolower( $d['currency'] ),
				'payment_method_types' => [ 'card' ],
				'setup_intent_data'    => [ 'metadata' => $metadata ],
				'custom_text'          => [
					'submit' => [
						'message' => TSRP_I18n::f(
							'J’autorise %1$s à débiter cette carte du montant de la casse ou des éléments manquants constatés après la prestation, dans la limite de %2$s.',
							$lang,
							TSRP_Settings::get( 'brand_name' ),
							TSRP_Payments::format_amount( $d['amount'], $d['currency'], $lang )
						),
					],
				],
			];
		} else {
			$pi_data = [
				'description' => $type_label . ' – ' . $d['ref'] . ( '' !== $d['client_name'] ? ' – ' . $d['client_name'] : '' ),
				'metadata'    => $metadata,
			];
			if ( 'empreinte' === $cmode ) {
				$pi_data['capture_method'] = 'manual'; // Montant bloqué, pas débité.
			}
			// Pas de « payment_method_types » : Stripe propose les moyens activés dans le tableau
			// de bord (carte, Apple Pay, Google Pay, SEPA…) compatibles avec ce paiement.
			$params += [
				'mode'                => 'payment',
				'line_items'          => [
					[
						'quantity'   => 1,
						'price_data' => [
							'currency'     => strtolower( $d['currency'] ),
							'unit_amount'  => (int) $d['amount'],
							'product_data' => [
								'name'        => $name,
								'description' => TSRP_I18n::t( 'Référence', $lang ) . ' ' . $d['ref'],
							],
						],
					],
				],
				'payment_intent_data' => $pi_data,
			];
			if ( is_email( $d['client_email'] ) ) {
				$params['customer_email'] = $d['client_email'];
			}
		}

		$session = self::request( 'POST', 'checkout/sessions', $params, $mode );

		if ( ! is_wp_error( $session ) && ! empty( $session['id'] ) ) {
			TSRP_Payments::add_session( $payment_id, sanitize_text_field( $session['id'] ) );
			update_post_meta( $payment_id, '_tsrp_caution_used', $cmode );
			TSRP_Payments::log( $payment_id, 'Session de paiement Stripe créée (mode ' . $mode . ').' );
		}

		return $session;
	}

	/**
	 * Récupère une session Checkout (avec son paiement ou son enregistrement de carte).
	 *
	 * @return array|WP_Error
	 */
	public static function retrieve_session( $session_id ) {
		$mode = ( 'live' === self::session_mode( $session_id ) ) ? 'live' : 'test';
		return self::request( 'GET', 'checkout/sessions/' . rawurlencode( $session_id ), [ 'expand' => [ 'payment_intent', 'setup_intent' ] ], $mode );
	}

	/**
	 * Rembourse tout ou partie d’un paiement Stripe.
	 *
	 * @param string $intent PaymentIntent remboursé.
	 * @param int    $cents  Montant.
	 * @param string $key    Clé d’idempotence propre à cette tentative.
	 * @return array|WP_Error Remboursement.
	 */
	public static function refund_intent( $payment_id, $intent, $cents, $key ) {
		$mode = TSRP_Payments::mode_of( $payment_id );
		if ( 'simulation' === $mode ) {
			return [ 'id' => self::sim_id( 're' ) ];
		}
		if ( '' === (string) $intent ) {
			return new WP_Error( 'tsrp_no_pi', 'Aucun paiement Stripe n’est associé à cette demande.' );
		}
		return self::request(
			'POST',
			'refunds',
			[
				'payment_intent' => $intent,
				'amount'         => (int) $cents,
				'reason'         => 'requested_by_customer',
				'metadata'       => [ 'tsrp_payment_id' => (string) $payment_id ],
			],
			$mode,
			$key
		);
	}

	/**
	 * Libère une caution : annule l’empreinte, ou retire la carte enregistrée.
	 *
	 * @param string $from authorized|card_saved.
	 * @return array|WP_Error
	 */
	public static function release( $payment_id, $from ) {
		$mode = TSRP_Payments::mode_of( $payment_id );
		if ( 'simulation' === $mode ) {
			return [ 'id' => 'sim' ];
		}
		if ( 'authorized' === $from ) {
			$intent = get_post_meta( $payment_id, '_tsrp_payment_intent', true );
			return $intent
				? self::request( 'POST', 'payment_intents/' . rawurlencode( $intent ) . '/cancel', [], $mode )
				: new WP_Error( 'tsrp_no_pi', 'Aucune empreinte Stripe n’est associée à cette demande.' );
		}
		$pm = get_post_meta( $payment_id, '_tsrp_payment_method', true );
		return $pm
			? self::request( 'POST', 'payment_methods/' . rawurlencode( $pm ) . '/detach', [], $mode )
			: new WP_Error( 'tsrp_no_pm', 'Aucune carte enregistrée n’est associée à cette demande.' );
	}

	/**
	 * Débite tout ou partie d’une caution.
	 *
	 * Le PaymentIntent est renvoyé tel quel, quel que soit son statut : c’est à l’appelant
	 * de traiter « succeeded », « processing » ou un échec.
	 *
	 * @param string $from  authorized|card_saved.
	 * @param int    $cents Montant à débiter.
	 * @param string $key   Clé propre à cette tentative (idempotence et repérage dans Stripe).
	 * @return array|WP_Error PaymentIntent.
	 */
	public static function debit( $payment_id, $from, $cents, $key ) {
		$d    = TSRP_Payments::data( $payment_id );
		$mode = $d['mode'];
		if ( 'simulation' === $mode ) {
			return [ 'id' => self::sim_id( 'pi' ), 'status' => 'succeeded' ];
		}

		if ( 'authorized' === $from ) {
			// Le reste de l’empreinte est libéré automatiquement par Stripe.
			$res = self::request(
				'POST',
				'payment_intents/' . rawurlencode( $d['intent'] ) . '/capture',
				[ 'amount_to_capture' => (int) $cents ],
				$mode,
				$key
			);
		} else {
			$res = self::request(
				'POST',
				'payment_intents',
				[
					'amount'         => (int) $cents,
					'currency'       => strtolower( $d['currency'] ),
					'customer'       => get_post_meta( $payment_id, '_tsrp_customer', true ),
					'payment_method' => get_post_meta( $payment_id, '_tsrp_payment_method', true ),
					'off_session'    => true,
					'confirm'        => true,
					'description'    => 'Caution (casse / manquants) – ' . $d['ref'] . ' – ' . $d['client_name'],
					'metadata'       => [
						'tsrp_payment_id' => (string) $payment_id,
						'tsrp_ref'        => $d['ref'],
						'tsrp_op'         => $key,
					],
				],
				$mode,
				$key
			);
		}

		return $res;
	}
}
