<?php
/**
 * Tâche automatique (toutes les heures, via WP-Cron) :
 * relances des clients, date limite, empreintes qui expirent, opérations à vérifier.
 *
 * WP-Cron se déclenche aux visites du site. Pour un horaire fiable, programmez un
 * vrai cron serveur qui appelle wp-cron.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Cron {

	const HOOK = 'tsrp_hourly';

	public static function init() {
		add_action( self::HOOK, [ __CLASS__, 'run' ] );
		add_action( 'init', [ __CLASS__, 'schedule' ] );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	private static function ids_with_status( array $statuses ) {
		return get_posts(
			[
				'post_type'      => TSRP_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [
					[
						'key'     => '_tsrp_status',
						'value'   => $statuses,
						'compare' => 'IN',
					],
				],
			]
		);
	}

	public static function run() {
		// Un seul passage à la fois (deux visites simultanées peuvent déclencher WP-Cron).
		if ( get_transient( 'tsrp_cron_lock' ) ) {
			return;
		}
		set_transient( 'tsrp_cron_lock', 1, 10 * MINUTE_IN_SECONDS );

		foreach ( self::ids_with_status( [ 'pending' ] ) as $id ) {
			self::pending( (int) $id );
		}
		foreach ( self::ids_with_status( [ 'authorized' ] ) as $id ) {
			self::hold( (int) $id );
		}
		foreach ( self::ids_with_status( [ 'processing' ] ) as $id ) {
			$op = TSRP_Payments::current_op( $id );
			if ( $op && time() - (int) $op['at'] > 10 * MINUTE_IN_SECONDS ) {
				$res = TSRP_Payments::resolve_op( $id );
				if ( is_wp_error( $res ) ) {
					TSRP_Payments::log( $id, 'Vérification automatique impossible : ' . $res->get_error_message() );
				}
			}
		}

		delete_transient( 'tsrp_cron_lock' );
	}

	/**
	 * Demande en attente : date limite, puis relances.
	 */
	private static function pending( $id ) {
		$d = TSRP_Payments::data( $id );

		if ( TSRP_Payments::is_overdue( $d ) ) {
			if ( ! get_post_meta( $id, '_tsrp_due_closed', true ) ) {
				if ( TSRP_Payments::expire_sessions( $id ) ) {
					update_post_meta( $id, '_tsrp_due_closed', 1 );
					TSRP_Payments::log( $id, 'Date limite dépassée : le lien de paiement ne permet plus de payer.' );
				}
			}
			return;
		}

		$days  = array_filter( array_map( 'absint', explode( ',', (string) TSRP_Settings::get( 'reminder_days' ) ) ) );
		$first = (string) get_post_meta( $id, '_tsrp_first_sent_at', true );
		$sent  = (int) get_post_meta( $id, '_tsrp_reminders', true );
		if ( ! $days || '' === $first || $sent >= count( $days ) ) {
			return;
		}
		$days    = array_values( $days );
		$elapsed = ( current_time( 'timestamp' ) - strtotime( $first ) ) / DAY_IN_SECONDS;
		if ( $elapsed < $days[ $sent ] ) {
			return;
		}
		// Le compteur avance même en cas d’échec d’envoi, pour ne pas renvoyer en boucle.
		update_post_meta( $id, '_tsrp_reminders', $sent + 1 );
		TSRP_Mailer::send_request( $id, true );
	}

	/**
	 * Empreinte bancaire : avertissement 2 jours avant l’expiration, puis constat d’expiration.
	 */
	private static function hold( $id ) {
		$exp = TSRP_Payments::hold_expires( $id );
		if ( '' === $exp ) {
			return;
		}
		$left = strtotime( $exp ) - current_time( 'timestamp' );

		if ( $left > 0 && $left < 2 * DAY_IN_SECONDS && TSRP_Settings::get( 'hold_warning' ) && ! get_post_meta( $id, '_tsrp_hold_warned', true ) ) {
			update_post_meta( $id, '_tsrp_hold_warned', 1 );
			$d = TSRP_Payments::data( $id );
			TSRP_Mailer::send_admin_notice(
				$id,
				'Empreinte bientôt expirée',
				sprintf(
					'L’empreinte bancaire de %1$s (%2$s) expire le %3$s. Débitez la casse ou libérez la caution avant cette date : ensuite, la banque libère le montant d’elle-même.',
					TSRP_Payments::format_amount( $d['amount'], $d['currency'] ),
					$d['client_name'],
					mysql2date( 'j F Y à H\hi', $exp )
				)
			);
			TSRP_Payments::log( $id, 'Avertissement envoyé : l’empreinte expire dans moins de 2 jours.' );
		}

		if ( $left <= 0 ) {
			TSRP_Payments::check_expired_hold( $id );
		}
	}
}
