<?php
/**
 * Page de paiement vue par le client : https://votre-site.fr/paiement/{jeton}/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Frontend {

	private static $standalone = false;

	public static function init() {
		add_action( 'init', [ __CLASS__, 'add_rewrite_rules' ] );
		add_action( 'init', [ __CLASS__, 'maybe_flush_rules' ], 99 );
		add_filter( 'query_vars', [ __CLASS__, 'query_vars' ] );
		add_action( 'template_redirect', [ __CLASS__, 'maybe_render' ], 1 );
	}

	public static function add_rewrite_rules() {
		add_rewrite_rule( '^paiement/([A-Za-z0-9]{32})/?$', 'index.php?tsrp_token=$matches[1]', 'top' );
	}

	public static function maybe_flush_rules() {
		if ( get_option( 'tsrp_rewrite_v' ) !== TSRP_VERSION ) {
			flush_rewrite_rules();
			update_option( 'tsrp_rewrite_v', TSRP_VERSION );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = 'tsrp_token';
		return $vars;
	}

	public static function payment_url( $token ) {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( user_trailingslashit( 'paiement/' . $token ) );
		}
		return add_query_arg( 'tsrp_token', $token, home_url( '/' ) );
	}

	private static function is_payable( array $d ) {
		return '' !== $d['token'] && $d['amount'] >= 50 && is_email( $d['client_email'] );
	}

	/* ------------------------------------------------------------------ */
	/* Traitement de la requête                                            */
	/* ------------------------------------------------------------------ */

	public static function maybe_render() {
		$token = get_query_var( 'tsrp_token' );
		if ( ! $token ) {
			return;
		}
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );

		self::prepare_page();

		$id = ( 32 === strlen( $token ) ) ? TSRP_Payments::find_id_by_token( $token ) : 0;
		if ( ! $id ) {
			status_header( 404 );
			self::output( self::view( 'notfound', [] ), 'Lien introuvable' );
			exit;
		}

		$d      = TSRP_Payments::data( $id );
		$return = isset( $_GET['tsrp_return'] ) ? sanitize_key( wp_unslash( $_GET['tsrp_return'] ) ) : ''; // phpcs:ignore
		$error  = '';

		// Retour de Stripe après un paiement : on vérifie directement auprès de Stripe.
		if ( 'success' === $return && 'pending' === $d['status'] ) {
			$sid = isset( $_GET['sid'] ) ? sanitize_text_field( wp_unslash( $_GET['sid'] ) ) : ''; // phpcs:ignore
			if ( preg_match( '/^cs_(test|live)_[A-Za-z0-9]+$/', $sid ) ) {
				TSRP_Payments::sync( $id, $sid );
				$d = TSRP_Payments::data( $id );
			}
		}

		// Mode simulation : fausse page de paiement du site.
		$sim_ok = isset( $_GET['tsrp_sim'] ) && 'pending' === $d['status'] && 'simulation' === $d['mode'] // phpcs:ignore
			&& TSRP_Settings::is_simulation() && 0 === strpos( $d['session_id'], 'cs_sim_' ) && self::is_payable( $d );
		if ( $sim_ok ) {
			$sim_action = isset( $_POST['tsrp_sim_action'] ) ? sanitize_key( wp_unslash( $_POST['tsrp_sim_action'] ) ) : ''; // phpcs:ignore
			if ( $sim_action ) {
				$nonce = isset( $_POST['_tsrp_sim'] ) ? sanitize_text_field( wp_unslash( $_POST['_tsrp_sim'] ) ) : '';
				if ( ! wp_verify_nonce( $nonce, 'tsrp_sim_' . $id ) ) {
					$error = 'La page a expiré : merci de recommencer.';
				} elseif ( 'pay' === $sim_action ) {
					TSRP_Payments::simulate_success( $id );
					wp_safe_redirect( self::payment_url( $d['token'] ) );
					exit;
				} else {
					TSRP_Payments::log( $id, 'Paiement refusé (simulation).' );
					$error = 'Paiement refusé par la banque (simulation). Vous pouvez réessayer.';
				}
			}
			if ( '' === $error ) {
				self::output( self::view( 'simulate', $d ), 'Paiement (simulation) – ' . TSRP_Settings::get( 'brand_name' ) );
				exit;
			}
		}

		// Clic sur « Payer ».
		$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		if ( $is_post && isset( $_POST['tsrp_pay'] ) && 'pending' === $d['status'] && self::is_payable( $d ) ) { // phpcs:ignore
			$session = TSRP_Stripe::create_checkout_session( $id );
			if ( is_wp_error( $session ) && 'tsrp_not_pending' === $session->get_error_code() ) {
				// Réglée entre-temps sur une autre page : on affiche le nouveau statut.
				wp_safe_redirect( self::payment_url( $d['token'] ) );
				exit;
			}
			if ( is_wp_error( $session ) || empty( $session['url'] ) ) {
				$detail = is_wp_error( $session ) ? $session->get_error_message() : 'Réponse Stripe sans adresse de paiement.';
				TSRP_Payments::log( $id, 'Impossible d’ouvrir le paiement : ' . $detail );
				if ( TSRP_Settings::is_test() || current_user_can( 'manage_options' ) ) {
					$error = 'Paiement indisponible (visible uniquement en mode test ou pour un administrateur) : ' . $detail;
				} else {
					$error = 'Le paiement est momentanément indisponible. Merci de réessayer dans un instant ou de nous contacter.';
				}
			} else {
				wp_redirect( $session['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect
				exit;
			}
		}

		// Choix de la vue.
		switch ( $d['status'] ) {
			case 'paid':
				$view = 'paid';
				break;
			case 'refunded':
				$view = 'refunded';
				break;
			case 'cancelled':
				$view = 'cancelled';
				break;
			case 'authorized':
			case 'card_saved':
			case 'debited':
			case 'released':
				$view = $d['status'];
				break;
			case 'processing':
				$view = 'busy';
				break;
			default:
				if ( ! self::is_payable( $d ) ) {
					$view = 'incomplete';
				} elseif ( 'success' === $return ) {
					$view = 'processing';
				} else {
					$view = 'pay';
				}
		}

		$notice = ( 'cancel' === $return && 'pay' === $view ) ? 'Le paiement a été interrompu. Vous pouvez réessayer quand vous le souhaitez.' : '';

		self::output( self::view( $view, $d, $notice, $error ), 'Paiement – ' . TSRP_Settings::get( 'brand_name' ) );
		exit;
	}

	private static function prepare_page() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter(
			'pre_get_document_title',
			function () {
				return 'Paiement – ' . TSRP_Settings::get( 'brand_name' );
			}
		);
		status_header( 200 );
		global $wp_query;
		if ( $wp_query ) {
			$wp_query->is_404 = false;
		}
		// Les blocs d’un thème « bloc » (FSE) ne se chargent pas via get_header() : page autonome.
		self::$standalone = ! ( TSRP_Settings::get( 'use_theme_layout' ) && ! wp_is_block_theme() );
	}

	/* ------------------------------------------------------------------ */
	/* Mise en page                                                        */
	/* ------------------------------------------------------------------ */

	public static function css_vars() {
		$o       = TSRP_Settings::all();
		$primary = TSRP_Settings::hex( 'color_primary' );
		$clean   = function ( $font ) {
			$font = trim( preg_replace( '/[^A-Za-z0-9 ,\'"_\-]/', '', (string) $font ) );
			return '' !== $font ? $font : 'inherit';
		};
		return ':root{'
			. '--tsrp-primary:' . $primary . ';'
			. '--tsrp-primary-dark:' . TSRP_Settings::shade( $primary, -14 ) . ';'
			. '--tsrp-primary-text:' . TSRP_Settings::contrast_text( $primary ) . ';'
			. '--tsrp-text:' . TSRP_Settings::hex( 'color_text' ) . ';'
			. '--tsrp-muted:' . TSRP_Settings::shade( TSRP_Settings::hex( 'color_text' ), 38 ) . ';'
			. '--tsrp-bg:' . TSRP_Settings::hex( 'color_bg' ) . ';'
			. '--tsrp-card:' . TSRP_Settings::hex( 'color_card' ) . ';'
			. '--tsrp-soft:' . TSRP_Settings::hex( 'color_soft' ) . ';'
			. '--tsrp-accent:' . TSRP_Settings::hex( 'color_accent' ) . ';'
			. '--tsrp-accent-text:' . TSRP_Settings::contrast_text( TSRP_Settings::hex( 'color_accent' ) ) . ';'
			. '--tsrp-line:' . TSRP_Settings::shade( TSRP_Settings::hex( 'color_accent' ), -10 ) . ';'
			. '--tsrp-font-heading:' . $clean( $o['font_heading'] ) . ';'
			. '--tsrp-font-body:' . $clean( $o['font_body'] ) . ';'
			. '--tsrp-font-ui:' . $clean( $o['font_ui'] ) . ';'
			. '}';
	}

	private static function output( $content, $title ) {
		if ( ! self::$standalone ) {
			wp_enqueue_style( 'tsrp-front', TSRP_URL . 'assets/css/frontend.css', [], TSRP_VERSION );
			wp_add_inline_style( 'tsrp-front', self::css_vars() );
			get_header();
			echo '<div class="tsrp-page">' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			get_footer();
			return;
		}

		// Page autonome : on régénère le contenu avec l’en-tête de marque.
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php echo esc_html( $title ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( TSRP_URL . 'assets/css/frontend.css?ver=' . TSRP_VERSION ); ?>">
	<style><?php echo self::css_vars(); // phpcs:ignore WordPress.Security.EscapeOutput ?></style>
</head>
<body class="tsrp-standalone">
		<?php echo '<div class="tsrp-page">' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput ?>
</body>
</html>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Vues                                                                */
	/* ------------------------------------------------------------------ */

	private static function brand_header() {
		$o = TSRP_Settings::all();
		if ( ! empty( $o['logo_url'] ) ) {
			return '<div class="tsrp-brand"><img src="' . esc_url( $o['logo_url'] ) . '" alt="' . esc_attr( $o['brand_name'] ) . '"></div>';
		}
		return '<div class="tsrp-brand tsrp-brand-text">' . esc_html( $o['brand_name'] ) . '</div>';
	}

	private static function help_html() {
		$o     = TSRP_Settings::all();
		$parts = [];
		if ( is_email( $o['contact_email'] ) ) {
			$parts[] = '<a href="mailto:' . esc_attr( $o['contact_email'] ) . '">' . esc_html( $o['contact_email'] ) . '</a>';
		}
		if ( ! empty( $o['contact_phone'] ) ) {
			$parts[] = esc_html( $o['contact_phone'] );
		}
		$html = '';
		if ( $parts ) {
			$html .= '<p class="tsrp-help">Une question ? Contactez-nous : ' . implode( ' · ', $parts ) . '</p>';
		}
		if ( ! empty( $o['terms_url'] ) ) {
			$html .= '<p class="tsrp-help"><a href="' . esc_url( $o['terms_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $o['terms_label'] ) . '</a></p>';
		}
		return $html;
	}

	private static function row( $label, $value ) {
		if ( '' === (string) $value ) {
			return '';
		}
		return '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	private static function lock_icon() {
		return '<svg class="tsrp-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Z"/></svg>';
	}

	private static function check_icon() {
		return '<div class="tsrp-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/></svg></div>';
	}

	private static function view( $view, $d, $notice = '', $error = '' ) {
		$o = TSRP_Settings::all();

		$simple = [
			'notfound'   => [ 'Lien introuvable', 'Ce lien de paiement n’existe pas ou n’est plus valide. Si vous pensez qu’il s’agit d’une erreur, merci de nous contacter.' ],
			'incomplete' => [ 'Demande en cours de préparation', 'Cette demande de paiement n’est pas encore prête. Merci de nous contacter pour la finaliser.' ],
			'cancelled'  => [ 'Cette demande n’est plus active', 'Cette demande de paiement a été annulée. Merci de nous contacter si vous pensez qu’il s’agit d’une erreur.' ],
		];

		ob_start();
		echo '<div class="tsrp-wrap">';

		$shown_mode = '';
		if ( isset( $d['status'], $d['mode'] ) ) {
			$shown_mode = ( 'pending' === $d['status'] ) ? TSRP_Settings::mode() : $d['mode'];
		}
		if ( 'simulation' === $shown_mode ) {
			echo '<div class="tsrp-testbar"><strong>Mode simulation</strong> – aucun compte Stripe, aucun débit : tout est imité sur le site.</div>';
		} elseif ( 'test' === $shown_mode ) {
			echo '<div class="tsrp-testbar"><strong>Mode test</strong> – aucun débit réel. Carte de test : <code>4242 4242 4242 4242</code>, date d’expiration future, CVC au choix.</div>';
		}

		echo '<div class="tsrp-card">';
		if ( self::$standalone ) {
			echo self::brand_header(); // phpcs:ignore WordPress.Security.EscapeOutput
		}

		if ( isset( $simple[ $view ] ) ) {
			echo '<h1 class="tsrp-title">' . esc_html( $simple[ $view ][0] ) . '</h1>';
			echo '<p class="tsrp-lead">' . esc_html( $simple[ $view ][1] ) . '</p>';
			echo self::help_html(); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</div></div>';
			return ob_get_clean();
		}

		$type_label = TSRP_Payments::type_label( $d['type'] );
		$type_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $type_label ) : strtolower( $type_label );
		$amount     = TSRP_Payments::format_amount( $d['amount'], $d['currency'] );
		$tk         = TSRP_Mailer::tokens( $d );
		$note_key   = ( 'caution' === $d['type'] ) ? 'note_caution' : 'note_acompte';
		$note       = strtr( $o[ $note_key ], $tk );
		$greeting   = 'Bonjour ' . $d['client_name'] . ',';

		$cmode   = ( 'caution' === $d['type'] ) ? $d['caution_mode'] : 'payment';
		$explain = TSRP_Mailer::caution_explain( $cmode, $amount );
		$debited = TSRP_Payments::format_amount( $d['debited'], $d['currency'] );

		$table  = '<table class="tsrp-table"><tbody>';
		$table .= self::row( 'Prestation', $d['label'] );
		$table .= self::row( 'Type', $type_label );
		if ( 'acompte' === $d['type'] && $d['total'] > 0 && $d['pct'] > 0 ) {
			$table .= self::row( 'Calcul', str_replace( '.', ',', (string) $d['pct'] ) . ' % de ' . TSRP_Payments::format_amount( $d['total'], $d['currency'] ) );
		}
		$table .= self::row( 'Référence', $d['ref'] );
		$table .= self::row( 'Date de la demande', mysql2date( 'j F Y', $d['created'] ) );
		if ( 'paid' === $view && $d['paid_at'] ) {
			$table .= self::row( 'Payé le', mysql2date( 'j F Y', $d['paid_at'] ) );
		}
		$table .= '</tbody></table>';

		switch ( $view ) {
			case 'paid':
				echo self::check_icon(); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<h1 class="tsrp-title">Merci, paiement bien reçu</h1>';
				echo '<p class="tsrp-lead">' . esc_html( $greeting ) . ' nous avons bien reçu votre ' . esc_html( $type_lower ) . ' de <strong>' . esc_html( $amount ) . '</strong>. Une confirmation vous a été envoyée par e-mail.</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				if ( $note ) {
					echo '<p class="tsrp-note">' . esc_html( $note ) . '</p>';
				}
				break;

			case 'processing':
				echo self::check_icon(); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<h1 class="tsrp-title">Merci !</h1>';
				echo '<p class="tsrp-lead">Votre paiement est en cours de confirmation. Vous recevrez un e-mail dès qu’il sera validé : vous pouvez fermer cette page.</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'refunded':
				echo '<h1 class="tsrp-title">Paiement remboursé</h1>';
				echo '<p class="tsrp-lead">' . esc_html( $greeting ) . ' nous vous avons remboursé <strong>' . esc_html( $d['debited'] ? $debited : $amount ) . '</strong>. Selon votre banque, le crédit apparaît sous quelques jours ouvrés.</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'authorized':
			case 'card_saved':
				echo self::check_icon(); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<h1 class="tsrp-title">' . ( 'authorized' === $view ? 'Empreinte bancaire enregistrée' : 'Carte enregistrée' ) . '</h1>';
				echo '<p class="tsrp-lead">' . esc_html( $greeting ) . ' merci, votre caution est bien en place. Une confirmation vous a été envoyée par e-mail.</p>';
				echo '<p class="tsrp-note">' . esc_html( $explain ) . '</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'released':
				echo self::check_icon(); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<h1 class="tsrp-title">Caution libérée</h1>';
				echo '<p class="tsrp-lead">' . esc_html( $greeting ) . ' votre caution de <strong>' . esc_html( $amount ) . '</strong> est libérée : aucun montant n’a été débité.</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'debited':
				echo '<h1 class="tsrp-title">Caution débitée</h1>';
				echo '<p class="tsrp-lead">' . esc_html( $greeting ) . ' <strong>' . esc_html( $debited ) . '</strong> ont été débités sur votre caution de ' . esc_html( $amount ) . ' (casse ou éléments manquants). Contactez-nous pour toute question.</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'busy':
				echo '<h1 class="tsrp-title">Opération en cours</h1>';
				echo '<p class="tsrp-lead">Votre demande est en cours de traitement. Merci de revenir dans un instant.</p>';
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'simulate':
				echo '<span class="tsrp-badge">Simulation</span>';
				echo '<h1 class="tsrp-title">Page de paiement de test</h1>';
				echo '<p class="tsrp-lead">Cette page remplace la page Stripe en mode simulation. Aucune carte n’est demandée et rien n’est débité.</p>';
				echo '<div class="tsrp-amount">' . esc_html( $amount ) . '</div>';
				if ( '' !== $explain ) {
					echo '<p class="tsrp-note">' . esc_html( $explain ) . '</p>';
				}
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<form method="post" action="">' . wp_nonce_field( 'tsrp_sim_' . $d['id'], '_tsrp_sim', false, false );
				echo '<button type="submit" name="tsrp_sim_action" value="pay" class="tsrp-btn">' . esc_html( 'carte' === $cmode ? 'Enregistrer la carte (simulation)' : ( 'empreinte' === $cmode ? 'Déposer l’empreinte (simulation)' : 'Payer (simulation)' ) ) . '</button>';
				echo '<button type="submit" name="tsrp_sim_action" value="refuse" class="tsrp-btn tsrp-btn-secondary">Simuler un refus de la banque</button>';
				echo '</form>';
				break;

			default: // pay.
				echo '<span class="tsrp-badge">' . esc_html( $type_label ) . '</span>';
				echo '<h1 class="tsrp-title">' . ( 'caution' === $d['type'] ? 'Votre caution' : 'Règlement de votre acompte' ) . '</h1>';
				echo '<p class="tsrp-lead">' . esc_html( $greeting ) . ' voici le détail de votre demande.</p>';
				if ( $notice ) {
					echo '<div class="tsrp-alert tsrp-alert-info">' . esc_html( $notice ) . '</div>';
				}
				if ( $error ) {
					echo '<div class="tsrp-alert tsrp-alert-error">' . esc_html( $error ) . '</div>';
				}
				echo '<div class="tsrp-amount">' . esc_html( $amount ) . '</div>';
				if ( '' !== $explain ) {
					echo '<p class="tsrp-note">' . esc_html( $explain ) . '</p>';
				}
				if ( $note ) {
					echo '<p class="tsrp-note">' . esc_html( $note ) . '</p>';
				}
				if ( $d['message'] ) {
					echo '<blockquote class="tsrp-quote">' . nl2br( esc_html( $d['message'] ) ) . '</blockquote>';
				}
				echo $table; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<form method="post" action="">';
				echo '<input type="hidden" name="tsrp_pay" value="1">';
				$label = ( 'payment' === $cmode ) ? 'Payer ' . $amount . ' en toute sécurité' : TSRP_Mailer::cta_label( 'caution', $cmode, $amount );
				echo '<button type="submit" class="tsrp-btn">' . esc_html( $label ) . '</button>';
				echo '</form>';
				echo '<p class="tsrp-secure">' . self::lock_icon() . ' Paiement sécurisé par carte bancaire via Stripe. Nous ne conservons jamais vos coordonnées bancaires.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		echo self::help_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div></div>';
		return ob_get_clean();
	}
}
