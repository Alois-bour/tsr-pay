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

		add_action( 'admin_post_tsrp_send_email', [ __CLASS__, 'action_send_email' ] );
		add_action( 'admin_post_tsrp_sync', [ __CLASS__, 'action_sync' ] );
		add_action( 'admin_post_tsrp_refund', [ __CLASS__, 'action_refund' ] );
		add_action( 'admin_post_tsrp_cancel', [ __CLASS__, 'action_cancel' ] );
		add_action( 'admin_post_tsrp_release', [ __CLASS__, 'action_release' ] );
		add_action( 'admin_post_tsrp_debit', [ __CLASS__, 'action_debit' ] );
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
		];
	}

	public static function format_amount( $cents, $currency = 'eur' ) {
		$currency = strtolower( $currency );
		$number   = number_format_i18n( $cents / 100, 2 );
		$symbols  = [ 'eur' => '€', 'chf' => 'CHF', 'gbp' => '£', 'usd' => '$' ];
		$symbol   = isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : strtoupper( $currency );
		if ( in_array( $currency, [ 'eur', 'chf' ], true ) ) {
			return $number . "\u{00A0}" . $symbol;
		}
		return $symbol . $number;
	}

	/**
	 * Convertit « 1 250,50 » en centimes (125050).
	 */
	public static function parse_amount( $raw ) {
		$raw = preg_replace( '/[^0-9,\.]/', '', (string) $raw );
		$raw = str_replace( ',', '.', $raw );
		if ( '' === $raw || ! is_numeric( $raw ) ) {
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

	public static function mark_paid( $id, $intent = '' ) {
		$meta = [ '_tsrp_paid_at' => current_time( 'mysql' ) ];
		if ( $intent ) {
			$meta['_tsrp_payment_intent'] = $intent;
		}
		return self::complete( $id, 'paid', $meta );
	}

	public static function mark_refunded( $id ) {
		if ( ! self::transition( $id, 'paid', 'refunded' ) && ! self::transition( $id, 'debited', 'refunded' ) ) {
			return false;
		}
		update_post_meta( $id, '_tsrp_refunded_at', current_time( 'mysql' ) );
		self::log( $id, 'Paiement remboursé.' );
		do_action( 'tsrp_payment_refunded', $id );
		TSRP_Mailer::send_status_client( $id );
		return true;
	}

	/**
	 * Interroge Stripe pour mettre à jour le statut d’une demande.
	 *
	 * @param int    $id  Demande.
	 * @param string $sid Session précise (sinon la dernière session créée).
	 * @return array|WP_Error Session Stripe.
	 */
	public static function sync( $id, $sid = '' ) {
		if ( 'simulation' === self::mode_of( $id ) ) {
			return new WP_Error( 'tsrp_sim', 'Mode simulation : rien à actualiser auprès de Stripe.' );
		}
		$sid = $sid ? $sid : get_post_meta( $id, '_tsrp_session_id', true );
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
							'_tsrp_secured_at'     => $now,
						]
					);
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
			self::mark_paid( $id, $intent );
		} elseif ( 'requires_capture' === $pi_status ) {
			self::complete(
				$id,
				'authorized',
				[
					'_tsrp_payment_intent' => $intent,
					'_tsrp_secured_at'     => $now,
				]
			);
		}
		return $session;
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
				'supports'            => [],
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
		add_meta_box( 'tsrp_log', 'Historique', [ __CLASS__, 'box_log' ], TSRP_CPT, 'normal', 'default' );
	}

	public static function box_details( $post ) {
		$d      = self::data( $post->ID );
		$is_new = ( '' === $d['token'] );
		$locked = ( ! $is_new && 'pending' !== $d['status'] );
		$dis    = $locked ? ' disabled' : '';
		$amount = $d['amount'] ? number_format( $d['amount'] / 100, 2, ',', '' ) : '';
		$symbol = ( 'eur' === strtolower( $d['currency'] ) ) ? '€' : strtoupper( $d['currency'] );

		wp_nonce_field( 'tsrp_save', 'tsrp_nonce' );

		if ( $locked ) {
			echo '<p class="tsrp-lock">Cette demande n’est plus modifiable : son statut est « ' . esc_html( self::status_label( $d['status'] ) ) . ' ».</p>';
		}
		?>
		<table class="form-table tsrp-form" role="presentation">
			<tr>
				<th scope="row"><label for="tsrp_client_name">Nom du client</label></th>
				<td><input type="text" id="tsrp_client_name" name="tsrp_client_name" class="regular-text" value="<?php echo esc_attr( $d['client_name'] ); ?>" placeholder="ex. Camille Martin"<?php echo $dis; // phpcs:ignore ?>></td>
			</tr>
			<tr>
				<th scope="row"><label for="tsrp_client_email">E-mail du client</label></th>
				<td><input type="email" id="tsrp_client_email" name="tsrp_client_email" class="regular-text" value="<?php echo esc_attr( $d['client_email'] ); ?>"<?php echo $dis; // phpcs:ignore ?>></td>
			</tr>
			<tr>
				<th scope="row"><label for="tsrp_type">Type de paiement</label></th>
				<td>
					<select id="tsrp_type" name="tsrp_type"<?php echo $dis; // phpcs:ignore ?>>
						<?php foreach ( self::types() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $d['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr class="tsrp-only-caution">
				<th scope="row"><label for="tsrp_caution_mode">Mode de caution</label></th>
				<td>
					<select id="tsrp_caution_mode" name="tsrp_caution_mode"<?php echo $dis; // phpcs:ignore ?>>
						<?php foreach ( self::caution_modes() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $d['caution_mode'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description">Empreinte : à envoyer au plus 6 jours avant l’événement (elle expire au bout de 7 jours).</p>
				</td>
			</tr>
			<tr class="tsrp-only-acompte">
				<th scope="row"><label for="tsrp_total">Total de la prestation</label></th>
				<td>
					<input type="text" id="tsrp_total" name="tsrp_total" class="small-text" inputmode="decimal" value="<?php echo $d['total'] ? esc_attr( number_format( $d['total'] / 100, 2, ',', '' ) ) : ''; ?>" placeholder="1500,00"<?php echo $dis; // phpcs:ignore ?>> <?php echo esc_html( $symbol ); ?>
					× <input type="text" id="tsrp_pct" name="tsrp_pct" class="tiny-text" inputmode="decimal" value="<?php echo esc_attr( str_replace( '.', ',', (string) ( $d['pct'] ? $d['pct'] : TSRP_Settings::get( 'acompte_pct' ) ) ) ); ?>"<?php echo $dis; // phpcs:ignore ?>> %
					<p class="description">Optionnel : le montant de l’acompte est calculé automatiquement.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tsrp_amount">Montant</label></th>
				<td>
					<?php $cdef = (int) TSRP_Settings::get( 'caution_default' ); ?>
					<input type="text" id="tsrp_amount" name="tsrp_amount" class="small-text" inputmode="decimal" value="<?php echo esc_attr( $amount ); ?>" placeholder="500,00" data-caution-default="<?php echo $cdef ? esc_attr( number_format( $cdef / 100, 2, ',', '' ) ) : ''; ?>"<?php echo $dis; // phpcs:ignore ?>> <?php echo esc_html( $symbol ); ?>
					<p class="description">Minimum 0,50. La virgule ou le point sont acceptés.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tsrp_label">Prestation / événement</label></th>
				<td>
					<input type="text" id="tsrp_label" name="tsrp_label" class="large-text" value="<?php echo esc_attr( $d['label'] ); ?>" placeholder="ex. Prestation – lieu – 12 juin 2027"<?php echo $dis; // phpcs:ignore ?>>
					<p class="description">Affiché au client sur la page de paiement, dans l’e-mail et sur Stripe.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tsrp_message">Message personnel</label></th>
				<td>
					<textarea id="tsrp_message" name="tsrp_message" class="large-text" rows="3" placeholder="Optionnel – un petit mot ajouté dans l’e-mail"<?php echo $dis; // phpcs:ignore ?>><?php echo esc_textarea( $d['message'] ); ?></textarea>
				</td>
			</tr>
			<?php if ( ! $locked ) : ?>
			<tr>
				<th scope="row">E-mail au client</th>
				<td>
					<label><input type="checkbox" name="tsrp_send_email" value="1" <?php checked( $is_new ); ?>> Envoyer la demande par e-mail au client lors de l’enregistrement</label>
					<p class="description">Vous pourrez aussi (re)envoyer l’e-mail plus tard, ou copier le lien pour l’envoyer vous-même.</p>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	private static function action_url( $action, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . '&payment=' . (int) $id ), 'tsrp_action_' . (int) $id );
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

		echo '<p>' . self::status_badge( $d['status'] ) . self::mode_badge( $d['mode'] ) . '</p>'; // phpcs:ignore
		if ( 'caution' === $d['type'] ) {
			$modes = self::caution_modes();
			echo '<p class="description">' . esc_html( isset( $modes[ $d['caution_mode'] ] ) ? $modes[ $d['caution_mode'] ] : '' ) . '</p>';
		}

		$url = TSRP_Frontend::payment_url( $d['token'] );
		echo '<p><label for="tsrp-link"><strong>Lien de paiement</strong></label>';
		echo '<input type="text" readonly id="tsrp-link" class="widefat code" value="' . esc_attr( $url ) . '"></p>';
		echo '<p><button type="button" class="button tsrp-copy" data-target="#tsrp-link">Copier le lien</button> ';
		echo '<a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Ouvrir</a></p>';

		if ( $d['email_sent'] ) {
			echo '<p class="description">E-mail envoyé le ' . esc_html( mysql2date( 'j F Y à H\hi', $d['email_sent'] ) ) . '.</p>';
		}
		if ( $d['paid_at'] ) {
			echo '<p class="description">Payé le ' . esc_html( mysql2date( 'j F Y à H\hi', $d['paid_at'] ) ) . '.</p>';
		}
		if ( in_array( $d['status'], [ 'authorized', 'card_saved' ], true ) && $d['secured_at'] ) {
			echo '<p class="description">' . ( 'authorized' === $d['status'] ? 'Empreinte déposée' : 'Carte enregistrée' ) . ' le ' . esc_html( mysql2date( 'j F Y à H\hi', $d['secured_at'] ) ) . '.</p>';
		}
		if ( 'authorized' === $d['status'] ) {
			$exp  = self::hold_expires( $id );
			$late = $exp && strtotime( $exp ) - time() < 2 * DAY_IN_SECONDS;
			echo '<p class="tsrp-expiry' . ( $late ? ' tsrp-expiry-late' : '' ) . '">À débiter ou libérer avant le <strong>' . esc_html( mysql2date( 'j F Y à H\hi', $exp ) ) . '</strong> : passé ce délai, la banque libère l’empreinte.</p>';
		}
		if ( $d['debited'] ) {
			echo '<p class="description">Montant débité : ' . esc_html( self::format_amount( $d['debited'], $d['currency'] ) ) . '.</p>';
		}
		if ( $d['released_at'] ) {
			echo '<p class="description">Caution libérée le ' . esc_html( mysql2date( 'j F Y à H\hi', $d['released_at'] ) ) . '.</p>';
		}
		if ( $d['refunded_at'] ) {
			echo '<p class="description">Remboursé le ' . esc_html( mysql2date( 'j F Y à H\hi', $d['refunded_at'] ) ) . '.</p>';
		}

		echo '<hr><p class="tsrp-actions">';
		if ( 'pending' === $d['status'] ) {
			echo '<a class="button" href="' . esc_url( self::action_url( 'tsrp_send_email', $id ) ) . '">' . ( $d['email_sent'] ? 'Renvoyer' : 'Envoyer' ) . ' l’e-mail au client</a>';
		}
		if ( in_array( $d['status'], [ 'authorized', 'card_saved' ], true ) ) {
			echo '<a class="button button-primary" data-prompt-amount="Montant à débiter (casse, manquants…), au maximum ' . esc_attr( self::format_amount( $d['amount'], $d['currency'] ) ) . ' :" data-max="' . esc_attr( number_format( $d['amount'] / 100, 2, ',', '' ) ) . '" href="' . esc_url( self::action_url( 'tsrp_debit', $id ) ) . '">Débiter tout ou partie</a>';
			echo '<a class="button" data-confirm="Libérer la caution ? ' . ( 'authorized' === $d['status'] ? 'Le montant bloqué sera rendu disponible sur la carte du client.' : 'La carte du client sera retirée : plus aucun débit possible.' ) . '" href="' . esc_url( self::action_url( 'tsrp_release', $id ) ) . '">Libérer la caution</a>';
		}
		if ( 'debited' === $d['status'] ) {
			echo '<a class="button tsrp-danger" data-confirm="Rembourser au client les ' . esc_attr( self::format_amount( $d['debited'], $d['currency'] ) ) . ' débités ?" href="' . esc_url( self::action_url( 'tsrp_refund', $id ) ) . '">Rembourser le montant débité</a>';
		}
		if ( 'simulation' !== $d['mode'] && $d['session_id'] && in_array( $d['status'], [ 'pending', 'cancelled' ], true ) ) {
			echo '<a class="button" href="' . esc_url( self::action_url( 'tsrp_sync', $id ) ) . '">Actualiser depuis Stripe</a>';
		}
		if ( 'paid' === $d['status'] ) {
			echo '<a class="button tsrp-danger" data-confirm="Rembourser intégralement ' . esc_attr( self::format_amount( $d['amount'], $d['currency'] ) ) . ' au client ? Cette action est définitive." href="' . esc_url( self::action_url( 'tsrp_refund', $id ) ) . '">Rembourser le client</a>';
		}
		if ( 'pending' === $d['status'] ) {
			echo '<a class="button-link-delete" data-confirm="Annuler cette demande ? Le lien de paiement ne fonctionnera plus." href="' . esc_url( self::action_url( 'tsrp_cancel', $id ) ) . '">Annuler la demande</a>';
		}
		echo '</p>';

		if ( $d['intent'] && 'simulation' !== $d['mode'] ) {
			$dash = 'https://dashboard.stripe.com/' . ( 'test' === $d['mode'] ? 'test/' : '' ) . 'payments/' . rawurlencode( $d['intent'] );
			echo '<p class="description">Paiement Stripe : <a href="' . esc_url( $dash ) . '" target="_blank" rel="noopener">' . esc_html( $d['intent'] ) . '</a></p>';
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

			update_post_meta( $post_id, '_tsrp_client_name', $name );
			update_post_meta( $post_id, '_tsrp_client_email', $email );
			update_post_meta( $post_id, '_tsrp_type', $type );
			update_post_meta( $post_id, '_tsrp_amount', $amount );
			update_post_meta( $post_id, '_tsrp_label', $label );
			update_post_meta( $post_id, '_tsrp_message', $msg );
			if ( 'acompte' === $type && $total > 0 ) {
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

	public static function action_refund() {
		$id = self::guard();
		if ( ! in_array( self::status( $id ), [ 'paid', 'debited' ], true ) ) {
			TSRP_Settings::flash( 'error', 'Seule une demande payée (ou une caution débitée) peut être remboursée.' );
			self::back( $id );
		}
		$res = TSRP_Stripe::refund( $id );
		if ( is_wp_error( $res ) ) {
			self::log( $id, 'Échec du remboursement : ' . $res->get_error_message() );
			TSRP_Settings::flash( 'error', 'Remboursement refusé par Stripe : ' . esc_html( $res->get_error_message() ) );
			self::back( $id );
		}
		if ( ! empty( $res['id'] ) ) {
			update_post_meta( $id, '_tsrp_refund_id', sanitize_text_field( $res['id'] ) );
		}
		self::mark_refunded( $id );
		TSRP_Settings::flash( 'success', 'Remboursement effectué. Le client le verra sous quelques jours ouvrés selon sa banque.' );
		self::back( $id );
	}

	public static function action_cancel() {
		$id = self::guard();
		if ( self::transition( $id, 'pending', 'cancelled' ) ) {
			self::log( $id, 'Demande annulée.' );
			TSRP_Settings::flash( 'success', 'Demande annulée : le lien de paiement n’est plus actif.' );
		} else {
			TSRP_Settings::flash( 'error', 'Seule une demande en attente peut être annulée.' );
		}
		self::back( $id );
	}

	public static function action_release() {
		$id   = self::guard();
		$from = self::status( $id );
		if ( ! in_array( $from, [ 'authorized', 'card_saved' ], true ) || ! self::transition( $id, $from, 'processing' ) ) {
			TSRP_Settings::flash( 'error', 'Seule une caution en cours (empreinte ou carte enregistrée) peut être libérée.' );
			self::back( $id );
		}
		$res = TSRP_Stripe::release( $id, $from );
		if ( is_wp_error( $res ) && 'authorized' === $from ) {
			// L’empreinte a peut-être déjà expiré chez la banque : elle est alors libérée de fait.
			$intent = get_post_meta( $id, '_tsrp_payment_intent', true );
			$pi     = TSRP_Stripe::request( 'GET', 'payment_intents/' . rawurlencode( $intent ), [], self::mode_of( $id ) );
			if ( ! is_wp_error( $pi ) && isset( $pi['status'] ) && 'canceled' === $pi['status'] ) {
				$res = $pi;
			}
		}
		if ( is_wp_error( $res ) ) {
			self::transition( $id, 'processing', $from );
			self::log( $id, 'Échec de la libération : ' . $res->get_error_message() );
			TSRP_Settings::flash( 'error', 'Libération refusée par Stripe : ' . esc_html( $res->get_error_message() ) );
			self::back( $id );
		}
		self::transition( $id, 'processing', 'released' );
		update_post_meta( $id, '_tsrp_released_at', current_time( 'mysql' ) );
		self::log( $id, 'Caution libérée.' );
		do_action( 'tsrp_payment_released', $id );
		TSRP_Mailer::send_status_client( $id );
		TSRP_Settings::flash( 'success', 'Caution libérée.' );
		self::back( $id );
	}

	public static function action_debit() {
		$id    = self::guard();
		$from  = self::status( $id );
		$d     = self::data( $id );
		$cents = self::parse_amount( isset( $_GET['amount'] ) ? sanitize_text_field( wp_unslash( $_GET['amount'] ) ) : '' );

		if ( ! in_array( $from, [ 'authorized', 'card_saved' ], true ) ) {
			TSRP_Settings::flash( 'error', 'Seule une caution en cours (empreinte ou carte enregistrée) peut être débitée.' );
			self::back( $id );
		}
		if ( $cents < 50 || $cents > $d['amount'] ) {
			TSRP_Settings::flash( 'error', 'Montant invalide : il doit être compris entre 0,50 et ' . esc_html( self::format_amount( $d['amount'], $d['currency'] ) ) . '.' );
			self::back( $id );
		}
		if ( ! self::transition( $id, $from, 'processing' ) ) {
			TSRP_Settings::flash( 'error', 'Une opération est déjà en cours sur cette caution.' );
			self::back( $id );
		}

		$res = TSRP_Stripe::debit( $id, $from, $cents );
		if ( is_wp_error( $res ) ) {
			self::transition( $id, 'processing', $from );
			self::log( $id, 'Échec du débit de ' . self::format_amount( $cents, $d['currency'] ) . ' : ' . $res->get_error_message() );
			TSRP_Settings::flash( 'error', 'Débit refusé : ' . esc_html( $res->get_error_message() ) );
			self::back( $id );
		}

		if ( ! empty( $res['id'] ) ) {
			update_post_meta( $id, '_tsrp_payment_intent', sanitize_text_field( $res['id'] ) );
		}
		update_post_meta( $id, '_tsrp_debited', $cents );
		update_post_meta( $id, '_tsrp_paid_at', current_time( 'mysql' ) );
		self::transition( $id, 'processing', 'debited' );
		$rest = ( 'authorized' === $from && $cents < $d['amount'] ) ? ' Le reste de l’empreinte est libéré.' : '';
		self::log( $id, 'Caution débitée : ' . self::format_amount( $cents, $d['currency'] ) . '.' . $rest );
		do_action( 'tsrp_payment_debited', $id, $cents );
		TSRP_Mailer::send_status_client( $id );
		TSRP_Settings::flash( 'success', 'Caution débitée : ' . esc_html( self::format_amount( $cents, $d['currency'] ) ) . '.' . esc_html( $rest ) );
		self::back( $id );
	}
}
