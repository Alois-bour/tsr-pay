<?php
/**
 * Désinstallation : supprime les réglages du plugin.
 * Les demandes de paiement (historique comptable) sont volontairement conservées.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'tsrp_options' );
delete_option( 'tsrp_rewrite_v' );
delete_option( 'tsrp_settings_v' );
wp_clear_scheduled_hook( 'tsrp_hourly' );
