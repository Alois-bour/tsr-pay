<?php
/**
 * Plugin Name:       Paiements Stripe – acomptes et cautions
 * Description:       Demandes de paiement (acomptes et cautions) par Stripe Checkout : mode test, page de paiement et e-mails aux couleurs du site, suivi et remboursement depuis l’administration.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Text Domain:       tsr-paiements
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TSRP_VERSION', '1.4.0' );
define( 'TSRP_FILE', __FILE__ );
define( 'TSRP_DIR', plugin_dir_path( __FILE__ ) );
define( 'TSRP_URL', plugin_dir_url( __FILE__ ) );
define( 'TSRP_CPT', 'tsrp_payment' );

require_once TSRP_DIR . 'includes/class-tsrp-settings.php';
require_once TSRP_DIR . 'includes/class-tsrp-stripe.php';
require_once TSRP_DIR . 'includes/class-tsrp-payments.php';
require_once TSRP_DIR . 'includes/class-tsrp-mailer.php';
require_once TSRP_DIR . 'includes/class-tsrp-frontend.php';
require_once TSRP_DIR . 'includes/class-tsrp-webhook.php';
require_once TSRP_DIR . 'includes/class-tsrp-cron.php';
require_once TSRP_DIR . 'includes/class-tsrp-receipt.php';
require_once TSRP_DIR . 'includes/class-tsrp-i18n.php';

add_action(
	'plugins_loaded',
	function () {
		TSRP_Settings::init();
		TSRP_Payments::init();
		TSRP_Frontend::init();
		TSRP_Webhook::init();
		TSRP_Cron::init();
	}
);

register_activation_hook(
	__FILE__,
	function () {
		TSRP_Settings::install_defaults();
		TSRP_Payments::register_post_type();
		TSRP_Frontend::add_rewrite_rules();
		flush_rewrite_rules();
		update_option( 'tsrp_rewrite_v', TSRP_VERSION );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		TSRP_Cron::unschedule();
		flush_rewrite_rules();
	}
);
