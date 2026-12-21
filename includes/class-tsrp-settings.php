<?php
/**
 * Réglages du plugin (mode test/live, clés Stripe, apparence, textes).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_Settings {

	const OPTION = 'tsrp_options';

	public static function init() {
		add_action( 'admin_init', [ __CLASS__, 'maybe_upgrade' ], 5 );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_init', [ __CLASS__, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
		add_action( 'admin_notices', [ __CLASS__, 'show_flash' ] );
		add_action( 'admin_post_tsrp_test_connection', [ __CLASS__, 'action_test_connection' ] );
		add_action( 'admin_post_tsrp_test_email', [ __CLASS__, 'action_test_email' ] );
		add_action( 'wp_ajax_tsrp_preview', [ __CLASS__, 'ajax_preview' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Valeurs                                                             */
	/* ------------------------------------------------------------------ */

	public static function install_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * 1.2.0 : nouvelle charte par défaut. Les couleurs et polices restées sur les
	 * anciennes valeurs par défaut sont remplacées ; celles qui ont été personnalisées sont gardées.
	 */
	public static function maybe_upgrade() {
		$saved = get_option( self::OPTION, false );
		if ( ! is_array( $saved ) || version_compare( (string) get_option( 'tsrp_settings_v', '0' ), '1.2.0', '>=' ) ) {
			return;
		}
		$old = [
			'color_primary' => '#8C6E3F',
			'color_text'    => '#3A3532',
			'color_bg'      => '#FAF7F3',
			'color_card'    => '#FFFFFF',
			'color_soft'    => '#F3ECE3',
			'font_heading'  => '',
			'font_body'     => '',
		];
		$new = self::defaults();
		foreach ( $old as $key => $value ) {
			if ( ! isset( $saved[ $key ] ) || strtoupper( (string) $saved[ $key ] ) === strtoupper( $value ) ) {
				$saved[ $key ] = $new[ $key ];
			}
		}
		update_option( self::OPTION, $saved );
		update_option( 'tsrp_settings_v', '1.2.0' );
	}

	public static function defaults() {
		return [
			'mode'             => 'simulation',
			'caution_mode'     => 'empreinte',
			'acompte_pct'      => 30,
			'reminder_days'    => '3,7',
			'due_days'         => 0,
			'hold_warning'     => 1,
			'caution_default'  => 0,
			'currency'         => 'eur',
			'test_secret'      => '',
			'live_secret'      => '',
			'test_whsec'       => '',
			'live_whsec'       => '',
			'brand_name'       => get_bloginfo( 'name' ),
			'logo_url'         => '',
			'email_logo_url'   => '',
			'color_primary'    => '#121212',
			'color_accent'     => '#EBE3D8',
			'color_text'       => '#121212',
			'color_bg'         => '#F4F5F1',
			'color_card'       => '#FFFFFF',
			'color_soft'       => '#F7F3EE',
			'font_heading'     => "'Ethic Serif', 'Cormorant Garamond'",
			'font_body'        => "'Cormorant Garamond'",
			'font_ui'          => 'Raleway',
			'use_theme_layout' => 1,
			'contact_email'    => get_option( 'admin_email' ),
			'contact_phone'    => '',
			'from_name'        => get_bloginfo( 'name' ),
			'notify_email'     => get_option( 'admin_email' ),
			'notify_on_paid'   => 1,
			'email_on_refund'  => 1,
			'subject_acompte'  => 'Votre acompte – {brand}',
			'subject_caution'  => 'Votre caution – {brand}',
			'intro_acompte'    => 'Merci pour votre confiance ! Pour confirmer la réservation de notre prestation, nous vous invitons à régler l’acompte en toute sécurité grâce au lien ci-dessous.',
			'intro_caution'    => 'Pour finaliser votre réservation, une caution est demandée. Vous pouvez la régler en toute sécurité grâce au lien ci-dessous.',
			'note_acompte'     => 'Cet acompte est déduit du montant total de votre prestation, selon les conditions de votre devis.',
			'note_caution'     => 'Cette caution vous sera restituée selon les conditions prévues dans votre devis ou votre contrat.',
			'subject_solde'    => 'Le solde de votre prestation – {brand}',
			'intro_solde'      => 'Votre prestation approche ! Voici le solde restant à régler, en toute sécurité grâce au lien ci-dessous.',
			'note_solde'       => 'Ce solde tient compte des acomptes déjà réglés, selon les conditions de votre devis.',
			'subject_acompte_en' => 'Your deposit – {brand}',
			'intro_acompte_en'   => 'Thank you for your trust! To confirm your booking, please pay the deposit securely using the link below.',
			'note_acompte_en'    => 'This deposit is deducted from the total amount of your service, as per your quote.',
			'subject_solde_en'   => 'The balance for your service – {brand}',
			'intro_solde_en'     => 'Your event is getting close! Here is the remaining balance, to be paid securely using the link below.',
			'note_solde_en'      => 'This balance takes into account the deposits already paid, as per your quote.',
			'subject_caution_en' => 'Your security deposit – {brand}',
			'intro_caution_en'   => 'To finalise your booking, a security deposit is required. You can place it securely using the link below.',
			'note_caution_en'    => 'This security deposit will be returned under the conditions set out in your quote or contract.',
			'terms_label_en'     => 'Terms and conditions',
			'terms_url'        => '',
			'consent'          => 1,
			'terms_label'      => 'Conditions générales de vente',
			'footer_text'      => '',
		];
	}

	/** Réglages en cours de saisie, le temps d’un aperçu (jamais enregistrés). */
	private static $draft = null;

	public static function all() {
		if ( null !== self::$draft ) {
			return self::$draft;
		}
		$saved = get_option( self::OPTION, [] );
		return wp_parse_args( is_array( $saved ) ? $saved : [], self::defaults() );
	}

	public static function get( $key, $default = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	public static function mode() {
		$mode = self::get( 'mode' );
		return in_array( $mode, [ 'simulation', 'test', 'live' ], true ) ? $mode : 'simulation';
	}

	/** Vrai en simulation et en test : aucun argent réel. */
	public static function is_test() {
		return 'live' !== self::mode();
	}

	public static function is_simulation() {
		return 'simulation' === self::mode();
	}

	public static function mode_label( $mode ) {
		$labels = [ 'simulation' => 'SIMULATION', 'test' => 'TEST', 'live' => 'LIVE' ];
		return isset( $labels[ $mode ] ) ? $labels[ $mode ] : strtoupper( (string) $mode );
	}

	public static function constant_name( $mode, $kind ) {
		return 'TSRP_' . strtoupper( 'live' === $mode ? 'live' : 'test' ) . ( 'whsec' === $kind ? '_WEBHOOK_SECRET' : '_SECRET_KEY' );
	}

	/**
	 * Clé secrète Stripe (une constante du wp-config.php a la priorité).
	 */
	public static function secret_key( $mode = null ) {
		$mode = ( null === $mode ) ? self::mode() : $mode;
		if ( 'live' !== $mode && 'test' !== $mode ) {
			return '';
		}
		$const = self::constant_name( $mode, 'secret' );
		if ( defined( $const ) && constant( $const ) ) {
			return trim( (string) constant( $const ) );
		}
		return trim( (string) self::get( $mode . '_secret' ) );
	}

	public static function webhook_secret( $mode ) {
		$mode  = ( 'live' === $mode ) ? 'live' : 'test';
		$const = self::constant_name( $mode, 'whsec' );
		if ( defined( $const ) && constant( $const ) ) {
			return trim( (string) constant( $const ) );
		}
		return trim( (string) self::get( $mode . '_whsec' ) );
	}

	public static function webhook_url() {
		return add_query_arg( 'tsrp-webhook', '1', home_url( '/' ) );
	}

	public static function hex( $key ) {
		$value = sanitize_hex_color( self::get( $key ) );
		if ( $value ) {
			return $value;
		}
		$defaults = self::defaults();
		return $defaults[ $key ];
	}

	/**
	 * Éclaircit (+) ou assombrit (-) une couleur hexadécimale.
	 */
	public static function shade( $hex, $percent ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb = [ hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ];
		foreach ( $rgb as $i => $c ) {
			$c        = ( $percent < 0 ) ? $c * ( 1 + $percent / 100 ) : $c + ( 255 - $c ) * $percent / 100;
			$rgb[ $i ] = max( 0, min( 255, (int) round( $c ) ) );
		}
		return sprintf( '#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2] );
	}

	/**
	 * Couleur de texte lisible (blanc ou foncé) sur un fond donné.
	 */
	public static function contrast_text( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = ( 0.299 * hexdec( substr( $hex, 0, 2 ) ) + 0.587 * hexdec( substr( $hex, 2, 2 ) ) + 0.114 * hexdec( substr( $hex, 4, 2 ) ) ) / 255;
		return ( $lum > 0.62 ) ? '#2B2623' : '#FFFFFF';
	}

	/* ------------------------------------------------------------------ */
	/* Messages                                                            */
	/* ------------------------------------------------------------------ */

	public static function flash( $type, $message ) {
		set_transient( 'tsrp_flash_' . get_current_user_id(), [ 'type' => $type, 'message' => $message ], 120 );
	}

	public static function show_flash() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || TSRP_CPT !== $screen->post_type ) {
			return;
		}
		$key   = 'tsrp_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( ! $flash ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $flash['type'] ),
			wp_kses_post( $flash['message'] )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Menu, enregistrement, ressources                                    */
	/* ------------------------------------------------------------------ */

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . TSRP_CPT,
			'Réglages des paiements',
			'Réglages',
			'manage_options',
			'tsrp-settings',
			[ __CLASS__, 'render' ]
		);
	}

	public static function register() {
		register_setting(
			'tsrp_group',
			self::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ __CLASS__, 'sanitize' ],
				'default'           => self::defaults(),
			]
		);
	}

	public static function assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || TSRP_CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'tsrp-admin', TSRP_URL . 'assets/css/admin.css', [], TSRP_VERSION );
		// Accent du back office : la couleur principale de la marque.
		$accent = self::hex( 'color_primary' );
		wp_add_inline_style( 'tsrp-admin', '.tsrp-screen{--tsrp-accent:' . $accent . ';--tsrp-accent-dark:' . self::shade( $accent, -18 ) . ';--tsrp-accent-soft:' . self::shade( self::hex( 'color_accent' ), 55 ) . ';--tsrp-on-accent:' . self::contrast_text( $accent ) . ';}' );
		$deps = [ 'jquery' ];

		if ( isset( $_GET['page'] ) && 'tsrp-settings' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_media();
			$deps[] = 'wp-color-picker';
		}
		wp_enqueue_script( 'tsrp-admin', TSRP_URL . 'assets/js/admin.js', $deps, TSRP_VERSION, true );
	}

	public static function sanitize( $input ) {
		$out = self::all();
		if ( ! is_array( $input ) ) {
			return $out;
		}

		$currency        = isset( $input['currency'] ) ? strtolower( sanitize_key( $input['currency'] ) ) : 'eur';
		$out['currency'] = in_array( $currency, [ 'eur', 'chf', 'gbp', 'usd' ], true ) ? $currency : 'eur';

		// Clés et secrets : vide = on conserve l’ancienne valeur.
		$rules = [
			'test_secret' => [ '/^(sk|rk)_test_[A-Za-z0-9_]+$/', 'La clé secrète de test doit commencer par « sk_test_ » (ou « rk_test_ »).' ],
			'live_secret' => [ '/^(sk|rk)_live_[A-Za-z0-9_]+$/', 'La clé secrète live doit commencer par « sk_live_ » (ou « rk_live_ »).' ],
			'test_whsec'  => [ '/^whsec_[A-Za-z0-9_]+$/', 'Le secret du webhook (test) doit commencer par « whsec_ ».' ],
			'live_whsec'  => [ '/^whsec_[A-Za-z0-9_]+$/', 'Le secret du webhook (live) doit commencer par « whsec_ ».' ],
		];
		foreach ( $rules as $key => $rule ) {
			if ( ! empty( $input[ 'clear_' . $key ] ) ) {
				$out[ $key ] = '';
				continue;
			}
			$value = isset( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
			if ( '' === $value ) {
				continue;
			}
			if ( preg_match( $rule[0], $value ) ) {
				$out[ $key ] = $value;
			} else {
				add_settings_error( self::OPTION, 'tsrp_' . $key, $rule[1], 'error' );
			}
		}

		// Mode : on refuse « live » sans clé live.
		$out['mode'] = ( isset( $input['mode'] ) && in_array( $input['mode'], [ 'simulation', 'test', 'live' ], true ) ) ? $input['mode'] : 'simulation';
		if ( 'test' === $out['mode']
			&& '' === $out['test_secret']
			&& ! ( defined( 'TSRP_TEST_SECRET_KEY' ) && TSRP_TEST_SECRET_KEY ) ) {
			$out['mode'] = 'simulation';
			add_settings_error( self::OPTION, 'tsrp_mode_test', 'Le mode test n’a pas été activé : aucune clé secrète de test n’est enregistrée. Le mode simulation reste actif.', 'warning' );
		}
		if ( 'live' === $out['mode']
			&& '' === $out['live_secret']
			&& ! ( defined( 'TSRP_LIVE_SECRET_KEY' ) && TSRP_LIVE_SECRET_KEY ) ) {
			$out['mode'] = 'simulation';
			add_settings_error( self::OPTION, 'tsrp_mode', 'Le mode live n’a pas été activé : aucune clé secrète live n’est enregistrée. Le mode simulation reste actif.', 'warning' );
		}

		$cmode               = isset( $input['caution_mode'] ) ? sanitize_key( $input['caution_mode'] ) : 'empreinte';
		$out['caution_mode'] = array_key_exists( $cmode, TSRP_Payments::caution_modes() ) ? $cmode : 'empreinte';
		if ( isset( $input['acompte_pct'] ) ) {
			$pct                = (float) str_replace( ',', '.', (string) $input['acompte_pct'] );
			$out['acompte_pct'] = max( 0, min( 100, $pct ) );
		}
		if ( isset( $input['reminder_days'] ) ) {
			$days = array_filter( array_map( 'absint', preg_split( '/[^0-9]+/', (string) $input['reminder_days'] ) ) );
			sort( $days );
			$out['reminder_days'] = implode( ',', array_slice( array_unique( $days ), 0, 5 ) );
		}
		if ( isset( $input['due_days'] ) ) {
			$out['due_days'] = min( 365, absint( $input['due_days'] ) );
		}
		if ( isset( $input['caution_default'] ) ) {
			$out['caution_default'] = TSRP_Payments::parse_amount( $input['caution_default'] );
		}

		// Champs texte.
		foreach ( [ 'brand_name', 'from_name', 'contact_phone', 'subject_acompte', 'subject_caution', 'subject_solde', 'terms_label', 'subject_acompte_en', 'subject_solde_en', 'subject_caution_en', 'terms_label_en' ] as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( $input[ $key ] );
			}
		}
		foreach ( [ 'logo_url', 'email_logo_url', 'terms_url' ] as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = esc_url_raw( trim( $input[ $key ] ) );
			}
		}
		foreach ( [ 'contact_email', 'notify_email' ] as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$mail        = sanitize_email( $input[ $key ] );
				$out[ $key ] = is_email( $mail ) ? $mail : '';
			}
		}
		foreach ( [ 'intro_acompte', 'intro_caution', 'intro_solde', 'note_acompte', 'note_caution', 'note_solde', 'footer_text', 'intro_acompte_en', 'intro_solde_en', 'intro_caution_en', 'note_acompte_en', 'note_solde_en', 'note_caution_en' ] as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_textarea_field( $input[ $key ] );
			}
		}
		$defaults = self::defaults();
		foreach ( [ 'color_primary', 'color_accent', 'color_text', 'color_bg', 'color_card', 'color_soft' ] as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$color       = sanitize_hex_color( trim( $input[ $key ] ) );
				$out[ $key ] = $color ? $color : $defaults[ $key ];
			}
		}
		foreach ( [ 'font_heading', 'font_body', 'font_ui' ] as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = trim( preg_replace( '/[^A-Za-z0-9 ,\'"_\-]/', '', (string) $input[ $key ] ) );
			}
		}
		foreach ( [ 'use_theme_layout', 'notify_on_paid', 'email_on_refund', 'hold_warning', 'consent' ] as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Actions (tests)                                                     */
	/* ------------------------------------------------------------------ */

	private static function back_to_settings() {
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . TSRP_CPT . '&page=tsrp-settings' ) );
		exit;
	}

	public static function action_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Action non autorisée.', '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'tsrp_test_connection' );

		$mode = ( isset( $_POST['mode'] ) && 'live' === $_POST['mode'] ) ? 'live' : 'test';
		$res  = TSRP_Stripe::request( 'GET', 'account', [], $mode );

		if ( is_wp_error( $res ) ) {
			self::flash( 'error', 'Connexion à Stripe (mode ' . $mode . ') impossible : ' . esc_html( $res->get_error_message() ) );
		} else {
			$name = '';
			if ( ! empty( $res['settings']['dashboard']['display_name'] ) ) {
				$name = $res['settings']['dashboard']['display_name'];
			} elseif ( ! empty( $res['business_profile']['name'] ) ) {
				$name = $res['business_profile']['name'];
			} elseif ( ! empty( $res['id'] ) ) {
				$name = $res['id'];
			}
			self::flash(
				'success',
				'Connexion à Stripe réussie (mode ' . esc_html( $mode ) . ') — compte : <strong>' . esc_html( $name ) . '</strong>.'
			);
		}
		self::back_to_settings();
	}

	/**
	 * Aperçu d’un e-mail avec les réglages affichés à l’écran, même non enregistrés.
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'tsrp_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( isset( $_POST[ self::OPTION ] ) && is_array( $_POST[ self::OPTION ] ) ) {
			self::$draft = self::sanitize( wp_unslash( $_POST[ self::OPTION ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		$key  = isset( $_POST['email'] ) ? sanitize_key( wp_unslash( $_POST['email'] ) ) : '';
		$lang = ( isset( $_POST['lang'] ) && 'en' === $_POST['lang'] ) ? 'en' : 'fr';
		$mail = TSRP_Mailer::preview( $key, $lang );
		if ( ! $mail ) {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( $mail );
	}

	public static function action_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Action non autorisée.', '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'tsrp_test_email' );

		$user = wp_get_current_user();
		$ok   = TSRP_Mailer::send_sample( $user->user_email );
		if ( $ok ) {
			self::flash( 'success', 'E-mail d’essai envoyé à ' . esc_html( $user->user_email ) . '.' );
		} else {
			self::flash( 'error', 'L’e-mail d’essai n’a pas pu être envoyé. ' . esc_html( TSRP_Mailer::last_error() ) );
		}
		self::back_to_settings();
	}

	/* ------------------------------------------------------------------ */
	/* Page de réglages                                                    */
	/* ------------------------------------------------------------------ */

	private static function name( $key ) {
		return self::OPTION . '[' . $key . ']';
	}

	private static function row_text( $key, $label, $desc = '', $type = 'text', $placeholder = '' ) {
		echo '<tr><th scope="row"><label for="tsrp_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="' . esc_attr( $type ) . '" id="tsrp_' . esc_attr( $key ) . '" class="regular-text" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( self::get( $key ) ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function row_textarea( $key, $label, $desc = '', $rows = 3 ) {
		echo '<tr><th scope="row"><label for="tsrp_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<textarea id="tsrp_' . esc_attr( $key ) . '" class="large-text" rows="' . (int) $rows . '" name="' . esc_attr( self::name( $key ) ) . '">' . esc_textarea( self::get( $key ) ) . '</textarea>';
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function row_color( $key, $label, $desc = '' ) {
		echo '<tr><th scope="row"><label for="tsrp_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="text" id="tsrp_' . esc_attr( $key ) . '" class="tsrp-color" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( self::hex( $key ) ) . '">';
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function row_check( $key, $label, $desc = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label>';
		echo '<input type="checkbox" name="' . esc_attr( self::name( $key ) ) . '" value="1"' . checked( (int) self::get( $key ), 1, false ) . '> ';
		echo esc_html( $desc ) . '</label></td></tr>';
	}

	private static function row_media( $key, $label, $desc = '' ) {
		echo '<tr><th scope="row"><label for="tsrp_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="url" id="tsrp_' . esc_attr( $key ) . '" class="regular-text" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( self::get( $key ) ) . '"> ';
		echo '<button type="button" class="button tsrp-media-btn" data-target="#tsrp_' . esc_attr( $key ) . '">Choisir dans la médiathèque</button>';
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function mask( $value ) {
		return substr( $value, 0, 8 ) . '••••' . substr( $value, -4 );
	}

	private static function row_secret( $key, $label, $mode, $kind, $placeholder ) {
		$const  = self::constant_name( $mode, $kind );
		$locked = defined( $const ) && constant( $const );
		$value  = $locked ? (string) constant( $const ) : (string) self::get( $key );

		echo '<tr><th scope="row"><label for="tsrp_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( $locked ) {
			echo '<code>' . esc_html( self::mask( $value ) ) . '</code> <em>définie dans wp-config.php (' . esc_html( $const ) . ')</em>';
		} else {
			echo '<input type="password" id="tsrp_' . esc_attr( $key ) . '" class="regular-text code" autocomplete="new-password" name="' . esc_attr( self::name( $key ) ) . '" value="" placeholder="' . esc_attr( $placeholder ) . '">';
			if ( '' !== $value ) {
				echo '<p class="description">Enregistrée : <code>' . esc_html( self::mask( $value ) ) . '</code> — laissez vide pour la conserver. ';
				echo '<label><input type="checkbox" name="' . esc_attr( self::name( 'clear_' . $key ) ) . '" value="1"> Supprimer</label></p>';
			}
		}
		echo '</td></tr>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o       = self::all();
		$is_test = self::is_test();
		?>
		<div class="wrap tsrp-admin">
			<div class="tsrp-pagehead">
				<h1>Réglages des paiements</h1>
				<?php echo TSRP_Payments::mode_badge( self::mode() ) ? TSRP_Payments::mode_badge( self::mode() ) : ' <span class="tsrp-badge tsrp-badge-live">LIVE</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
			<?php settings_errors(); ?>

			<?php if ( self::is_simulation() ) : ?>
				<div class="tsrp-banner tsrp-banner-test"><strong>Mode simulation actif.</strong> Aucun appel à Stripe, aucun compte nécessaire : le client arrive sur une page de paiement de test du site (« Payer (simulation) » ou « Simuler un refus »). Tout le reste fonctionne comme en vrai : statuts, e-mails, empreinte, débit, libération, remboursement.</div>
			<?php elseif ( $is_test ) : ?>
				<div class="tsrp-banner tsrp-banner-test"><strong>Mode test Stripe actif.</strong> Aucun paiement réel n’est effectué : utilisez la carte <code>4242 4242 4242 4242</code>, une date d’expiration future et un CVC au choix.</div>
			<?php else : ?>
				<div class="tsrp-banner tsrp-banner-live"><strong>Mode live actif.</strong> Les paiements sont réels et les cartes sont débitées.</div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper tsrp-tabs" aria-label="Sections des réglages">
				<?php
				$tabs = [
					'general'   => 'Général',
					'stripe'    => 'Stripe',
					'apparence' => 'Apparence',
					'emails'    => 'Textes et e-mails',
					'apercu'    => 'Aperçu des e-mails',
					'outils'    => 'Vérifications',
				];
				foreach ( $tabs as $slug => $label ) {
					echo '<a href="#' . esc_attr( $slug ) . '" class="nav-tab" data-tab="' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</a>';
				}
				?>
			</nav>

			<div class="tsrp-settings-grid">
			<div class="tsrp-settings-main">
			<form method="post" action="options.php" class="tsrp-settings-form">
				<?php settings_fields( 'tsrp_group' ); ?>

				<div class="tsrp-box" data-tab="general">
					<h2>Mode de fonctionnement</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">Mode</th>
							<td>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="simulation" <?php checked( $o['mode'], 'simulation' ); ?>> <strong>Simulation</strong> – sans compte Stripe ni clé : fausse page de paiement sur le site, pour tout essayer.</label><br>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="test" <?php checked( $o['mode'], 'test' ); ?>> <strong>Test Stripe (bac à sable)</strong> – vraie page Stripe avec votre clé de test, cartes de test, aucun argent réel.</label><br>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="live" <?php checked( $o['mode'], 'live' ); ?>> <strong>Live</strong> – vrais paiements, à activer une fois les tests terminés.</label>
								<p class="description">Chaque demande de paiement mémorise le mode dans lequel elle a été créée et affiche un badge « TEST » quand c’est le cas.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="tsrp_currency">Devise</label></th>
							<td>
								<select id="tsrp_currency" name="<?php echo esc_attr( self::name( 'currency' ) ); ?>">
									<?php foreach ( [ 'eur' => 'Euro (€)', 'chf' => 'Franc suisse (CHF)', 'gbp' => 'Livre sterling (£)', 'usd' => 'Dollar US ($)' ] as $code => $name ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $o['currency'], $code ); ?>><?php echo esc_html( $name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					</table>
				</div>

				<div class="tsrp-box" data-tab="general">
					<h2>Acompte et caution</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="tsrp_acompte_pct">Acompte par défaut</label></th>
							<td><input type="text" inputmode="decimal" id="tsrp_acompte_pct" class="small-text" name="<?php echo esc_attr( self::name( 'acompte_pct' ) ); ?>" value="<?php echo esc_attr( str_replace( '.', ',', (string) $o['acompte_pct'] ) ); ?>"> % du total de la prestation
							<p class="description">Dans une demande d’acompte, il suffit de saisir le total de la prestation : le montant de l’acompte est calculé.</p></td>
						</tr>
						<tr>
							<th scope="row"><label for="tsrp_caution_default">Caution par défaut</label></th>
							<td><input type="text" inputmode="decimal" id="tsrp_caution_default" class="small-text" name="<?php echo esc_attr( self::name( 'caution_default' ) ); ?>" value="<?php echo $o['caution_default'] ? esc_attr( number_format( $o['caution_default'] / 100, 2, ',', '' ) ) : ''; ?>"> <?php echo esc_html( strtoupper( $o['currency'] ) ); ?>
							<p class="description">Montant proposé à la création d’une demande de caution (modifiable).</p></td>
						</tr>
						<tr>
							<th scope="row">Mode de caution par défaut</th>
							<td>
								<?php foreach ( TSRP_Payments::caution_modes() as $key => $label ) : ?>
									<label><input type="radio" name="<?php echo esc_attr( self::name( 'caution_mode' ) ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( $o['caution_mode'], $key ); ?>> <?php echo esc_html( $label ); ?></label><br>
								<?php endforeach; ?>
								<p class="description"><strong>Empreinte</strong> : le montant est bloqué sur la carte sans être débité, <strong>7 jours au maximum</strong> (au-delà, la banque le libère). À envoyer peu avant l’événement.<br><strong>Carte enregistrée</strong> : rien n’est bloqué ; vous pourrez débiter la casse plus tard. Si la banque exige alors une validation du client, le débit peut échouer : il faudra lui envoyer une nouvelle demande.<br><strong>Paiement remboursable</strong> : la caution est débitée, puis remboursée (les frais Stripe ne sont pas rendus).<br>Le mode se choisit aussi demande par demande.</p>
							</td>
						</tr>
					</table>
				</div>

				<div class="tsrp-box" data-tab="general">
					<h2>Relances et délais</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="tsrp_reminder_days">Relances automatiques</label></th>
							<td><input type="text" id="tsrp_reminder_days" class="regular-text" name="<?php echo esc_attr( self::name( 'reminder_days' ) ); ?>" value="<?php echo esc_attr( (string) $o['reminder_days'] ); ?>" placeholder="3,7">
							<p class="description">Nombre de jours après le premier e-mail, séparés par des virgules (ex. <code>3,7</code>). Le client reçoit un rappel tant que la demande n’est pas réglée. Laisser vide : aucune relance.</p></td>
						</tr>
						<tr>
							<th scope="row"><label for="tsrp_due_days">Date limite par défaut</label></th>
							<td><input type="number" min="0" max="365" id="tsrp_due_days" class="small-text" name="<?php echo esc_attr( self::name( 'due_days' ) ); ?>" value="<?php echo esc_attr( (string) $o['due_days'] ); ?>"> jours après la création
							<p class="description">Proposée dans chaque nouvelle demande (modifiable). Après cette date, le lien ne permet plus de payer et les pages Stripe ouvertes sont fermées. 0 : pas de date limite.</p></td>
						</tr>
						<?php self::row_check( 'hold_warning', 'Empreintes', 'M’avertir par e-mail 2 jours avant l’expiration d’une empreinte bancaire.' ); ?>
					</table>
				</div>

				<div class="tsrp-box" data-tab="stripe">
					<h2>Clés API Stripe</h2>
					<p class="description">Inutiles en mode simulation.</p>
					<p>Dans Stripe : <em>Développeurs → Clés API</em>. En mode test (ou dans un « bac à sable » Stripe), copiez la clé secrète qui commence par <code>sk_test_</code>. Une <strong>clé secrète restreinte</strong> (<code>rk_…</code>) avec uniquement les droits « Checkout Sessions », « PaymentIntents » et « Refunds » est encore plus sûre.</p>
					<table class="form-table" role="presentation">
						<?php
						self::row_secret( 'test_secret', 'Clé secrète – TEST', 'test', 'secret', 'sk_test_…' );
						self::row_secret( 'live_secret', 'Clé secrète – LIVE', 'live', 'secret', 'sk_live_…' );
						?>
					</table>
					<p class="description">Option plus sûre : définir ces clés dans <code>wp-config.php</code> (<code>TSRP_TEST_SECRET_KEY</code>, <code>TSRP_LIVE_SECRET_KEY</code>, <code>TSRP_TEST_WEBHOOK_SECRET</code>, <code>TSRP_LIVE_WEBHOOK_SECRET</code>) : elles n’apparaissent alors plus en base de données.</p>
				</div>

				<div class="tsrp-box" data-tab="stripe">
					<h2>Webhook Stripe <span class="tsrp-pill">recommandé</span></h2>
					<p>Le webhook permet à Stripe de prévenir le site dès qu’un paiement est réglé (même si le client ferme la page avant le retour). Sans lui, le statut est mis à jour au retour du client sur la page de paiement, ou avec le bouton « Actualiser depuis Stripe ».</p>
					<p>
						<input type="text" readonly class="large-text code" id="tsrp-webhook-url" value="<?php echo esc_attr( self::webhook_url() ); ?>">
						<button type="button" class="button tsrp-copy" data-target="#tsrp-webhook-url">Copier l’URL</button>
					</p>
					<ol>
						<li>Dans Stripe : <em>Développeurs → Webhooks → Ajouter un endpoint</em>.</li>
						<li>Collez l’URL ci-dessus et sélectionnez les événements : <code>checkout.session.completed</code>, <code>checkout.session.async_payment_succeeded</code>, <code>checkout.session.async_payment_failed</code>, <code>charge.refunded</code>, <code>payment_intent.succeeded</code>, <code>payment_intent.payment_failed</code> et <code>payment_intent.canceled</code>.</li>
						<li>Copiez le « secret de signature » (<code>whsec_…</code>) ci-dessous. Faites-le séparément pour le mode test et pour le mode live (deux endpoints, deux secrets).</li>
					</ol>
					<table class="form-table" role="presentation">
						<?php
						self::row_secret( 'test_whsec', 'Secret du webhook – TEST', 'test', 'whsec', 'whsec_…' );
						self::row_secret( 'live_whsec', 'Secret du webhook – LIVE', 'live', 'whsec', 'whsec_…' );
						?>
					</table>
				</div>

				<div class="tsrp-box" data-tab="apparence">
					<h2>Apparence (charte graphique)</h2>
					<p>Ces réglages s’appliquent à la page de paiement et aux e-mails envoyés aux clients.</p>
					<table class="form-table" role="presentation">
						<?php
						self::row_text( 'brand_name', 'Nom de la marque' );
						self::row_media( 'logo_url', 'Logo (page de paiement)', 'Les formats SVG, PNG ou JPG fonctionnent.' );
						self::row_media( 'email_logo_url', 'Logo (e-mails)', 'Utilisez un <strong>PNG ou JPG</strong> : Gmail et Outlook n’affichent pas les SVG. Si vide, le nom de la marque est affiché en texte.' );
						self::row_color( 'color_primary', 'Couleur des boutons', 'Boutons, montant et icônes. Le texte des boutons s’adapte automatiquement pour rester lisible.' );
						self::row_color( 'color_accent', 'Couleur d’accent', 'Filets, pastilles et bandeau d’en-tête.' );
						self::row_color( 'color_text', 'Couleur du texte' );
						self::row_color( 'color_bg', 'Couleur de fond de la page' );
						self::row_color( 'color_card', 'Couleur de la carte' );
						self::row_color( 'color_soft', 'Couleur douce (encadrés)' );
						self::row_text( 'font_heading', 'Police des titres', 'Un ou plusieurs noms séparés par des virgules, ex. <code>\'Cormorant Garamond\'</code>, à condition qu’ils soient déjà chargés par le site (thème ou constructeur de pages). Laisser vide pour reprendre la police du thème. Dans les e-mails, une police de secours est ajoutée.' );
						self::row_text( 'font_body', 'Police du texte', 'Idem. Laisser vide pour reprendre celle du thème.' );
						self::row_text( 'font_ui', 'Police des libellés et boutons', 'Petites capitales espacées : boutons, étiquettes, références. Ex. <code>Raleway</code>.' );
						self::row_check( 'use_theme_layout', 'Mise en page', 'Afficher la page de paiement dans l’en-tête et le pied de page du site (recommandé). Sinon, page autonome avec le logo.' );
						?>
					</table>
				</div>

				<div class="tsrp-box" data-tab="emails">
					<h2>Textes et e-mails</h2>
					<p>Variables disponibles : <code>{client_name}</code> <code>{type}</code> <code>{Type}</code> <code>{amount}</code> <code>{label}</code> <code>{reference}</code> <code>{brand}</code></p>
					<table class="form-table" role="presentation">
						<?php
						self::row_text( 'subject_acompte', 'Objet – acompte' );
						self::row_textarea( 'intro_acompte', 'Texte d’introduction – acompte', '', 4 );
						self::row_textarea( 'note_acompte', 'Mention sous le montant – acompte', 'Affichée sur la page de paiement et dans l’e-mail.', 2 );
						self::row_text( 'subject_caution', 'Objet – caution' );
						self::row_textarea( 'intro_caution', 'Texte d’introduction – caution', '', 4 );
						self::row_textarea( 'note_caution', 'Mention sous le montant – caution', 'Précisez ici les conditions de restitution.', 2 );
						self::row_text( 'subject_solde', 'Objet – solde' );
						self::row_textarea( 'intro_solde', 'Texte d’introduction – solde', '', 4 );
						self::row_textarea( 'note_solde', 'Mention sous le montant – solde', '', 2 );
						self::row_text( 'terms_label', 'Libellé du lien des conditions' );
						self::row_text( 'terms_url', 'Adresse des conditions générales', 'Recommandé : un lien est ajouté sur la page de paiement, dans les e-mails et dans la case d’acceptation.', 'url' );
						self::row_check( 'consent', 'Accord du client', 'Demander au client de cocher « J’accepte les conditions » avant de payer. La date et le texte accepté sont conservés dans la demande.' );
						self::row_textarea( 'footer_text', 'Texte de pied d’e-mail', 'Optionnel (adresse, mentions…).', 2 );
						?>
					</table>
				</div>

				<div class="tsrp-box" data-tab="emails">
					<h2>Textes en anglais</h2>
					<p>Utilisés pour les demandes dont la langue du client est l’anglais. Mêmes variables qu’en français.</p>
					<table class="form-table" role="presentation">
						<?php
						foreach ( [ 'acompte' => 'acompte', 'solde' => 'solde', 'caution' => 'caution' ] as $type => $label ) {
							self::row_text( 'subject_' . $type . '_en', 'Objet – ' . $label . ' (EN)' );
							self::row_textarea( 'intro_' . $type . '_en', 'Introduction – ' . $label . ' (EN)', '', 3 );
							self::row_textarea( 'note_' . $type . '_en', 'Mention – ' . $label . ' (EN)', '', 2 );
						}
						self::row_text( 'terms_label_en', 'Libellé du lien des conditions (EN)' );
						?>
					</table>
				</div>

				<div class="tsrp-box" data-tab="emails">
					<h2>Contact et notifications</h2>
					<table class="form-table" role="presentation">
						<?php
						self::row_text( 'from_name', 'Nom de l’expéditeur', 'L’adresse d’envoi est celle configurée dans votre extension SMTP (ex. WP Mail SMTP).' );
						self::row_text( 'contact_email', 'E-mail de contact', 'Affiché aux clients et utilisé comme adresse de réponse.', 'email' );
						self::row_text( 'contact_phone', 'Téléphone de contact' );
						self::row_text( 'notify_email', 'Recevoir les notifications à', '', 'email' );
						self::row_check( 'notify_on_paid', 'Notification', 'M’envoyer un e-mail à chaque paiement reçu.' );
						self::row_check( 'email_on_refund', 'Remboursement', 'Prévenir le client par e-mail lors d’un remboursement.' );
						?>
					</table>
				</div>

				<div class="tsrp-box" data-tab="apercu">
					<h2>Aperçu des e-mails</h2>
					<p>Avec les textes, couleurs et logo affichés dans les autres onglets, même si vous ne les avez pas encore enregistrés. Rien n’est envoyé.</p>
					<div class="tsrp-preview-bar">
						<label for="tsrp-preview-email">E-mail
							<select id="tsrp-preview-email">
								<?php foreach ( TSRP_Mailer::preview_choices() as $group => $choices ) : ?>
									<optgroup label="<?php echo esc_attr( $group ); ?>">
										<?php foreach ( $choices as $key => $label ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</optgroup>
								<?php endforeach; ?>
							</select>
						</label>
						<label for="tsrp-preview-lang">Langue
							<select id="tsrp-preview-lang"><option value="fr">Français</option><option value="en">Anglais</option></select>
						</label>
						<label for="tsrp-preview-width">Écran
							<select id="tsrp-preview-width"><option value="">Ordinateur</option><option value="mobile">Téléphone</option></select>
						</label>
					</div>
					<div id="tsrp-preview" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tsrp_preview' ) ); ?>">
						<p class="tsrp-preview-off" hidden>Cet e-mail est désactivé dans vos réglages : il ne sera pas envoyé.</p>
						<dl class="tsrp-preview-head"><dt>De</dt><dd class="tsrp-preview-from"></dd><dt>Objet</dt><dd class="tsrp-preview-subject"></dd></dl>
						<iframe title="Aperçu de l’e-mail" sandbox=""></iframe>
						<p class="tsrp-preview-status" role="status"></p>
					</div>
					<p class="description">Les messageries n’affichent pas toutes les polices du site : l’aperçu montre la police de secours si la vôtre n’est pas installée sur votre appareil.</p>
				</div>

				<div class="tsrp-savebar">
					<?php submit_button( 'Enregistrer les réglages', 'primary', 'submit', false ); ?>
					<span class="description">Les réglages de tous les onglets sont enregistrés ensemble.</span>
				</div>
			</form>

			<div class="tsrp-box" data-tab="outils">
				<h2>Outils de vérification</h2>
				<p>Enregistrez d’abord vos réglages, puis testez.</p>
				<div class="tsrp-tools">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="tsrp_test_connection">
						<?php wp_nonce_field( 'tsrp_test_connection' ); ?>
						<select name="mode">
							<option value="test">Mode test</option>
							<option value="live">Mode live</option>
						</select>
						<button type="submit" class="button">Tester la connexion à Stripe</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="tsrp_test_email">
						<?php wp_nonce_field( 'tsrp_test_email' ); ?>
						<button type="submit" class="button">M’envoyer un e-mail d’essai</button>
					</form>
				</div>
			</div>
			</div><!-- .tsrp-settings-main -->
			<?php self::render_checklist(); ?>
			</div><!-- .tsrp-settings-grid -->
		</div>
		<?php
	}

	/**
	 * État de la configuration (colonne de droite).
	 */
	private static function render_checklist() {
		$mode  = self::mode();
		$items = [];
		if ( 'simulation' === $mode ) {
			$items[] = [ 'info', 'Mode simulation', 'Aucun paiement réel. Passez en test, puis en live, une fois prêt.' ];
		} else {
			$items[] = [ '' !== self::secret_key( $mode ) ? 'ok' : 'ko', 'Clé secrète ' . $mode, '' !== self::secret_key( $mode ) ? 'Enregistrée.' : 'À renseigner dans l’onglet Stripe.' ];
			$items[] = [ '' !== self::webhook_secret( $mode ) ? 'ok' : 'warn', 'Webhook ' . $mode, '' !== self::webhook_secret( $mode ) ? 'Secret enregistré.' : 'Recommandé pour enregistrer les paiements même si le client ferme la page.' ];
		}
		$logo    = (string) self::get( 'email_logo_url' );
		$items[] = [ '' !== $logo ? 'ok' : 'warn', 'Logo des e-mails', '' !== $logo ? 'Défini.' : 'Le nom de la marque est affiché en texte.' ];
		$items[] = [ is_email( self::get( 'contact_email' ) ) ? 'ok' : 'warn', 'E-mail de contact', is_email( self::get( 'contact_email' ) ) ? (string) self::get( 'contact_email' ) : 'Aucun : les clients ne peuvent pas vous répondre.' ];
		$items[] = [ self::get( 'terms_url' ) ? 'ok' : 'warn', 'Conditions générales', self::get( 'terms_url' ) ? 'Lien affiché aux clients.' : 'Ajoutez leur adresse (onglet Textes et e-mails) : le client doit pouvoir lire ce qu’il accepte.' ];

		$labels = [ 'ok' => 'Fait', 'ko' => 'À faire', 'warn' => 'Conseillé', 'info' => 'Info' ];
		$icons  = [ 'ok' => 'yes-alt', 'ko' => 'dismiss', 'warn' => 'warning', 'info' => 'info-outline' ];
		echo '<aside class="tsrp-checklist" aria-label="État de la configuration"><h2>État de la configuration</h2><ul>';
		foreach ( $items as $item ) {
			echo '<li class="tsrp-check-' . esc_attr( $item[0] ) . '"><span class="dashicons dashicons-' . esc_attr( $icons[ $item[0] ] ) . '" aria-hidden="true"></span>';
			echo '<span><strong>' . esc_html( $item[1] ) . '</strong> <span class="screen-reader-text">(' . esc_html( $labels[ $item[0] ] ) . ')</span><br><span class="description">' . esc_html( $item[2] ) . '</span></span></li>';
		}
		echo '</ul>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . TSRP_CPT ) ) . '"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>Nouvelle demande</a></p>';
		echo '</aside>';
	}
}
