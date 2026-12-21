<?php
/**
 * Textes vus par le client en français ou en anglais (langue choisie dans chaque demande).
 *
 * Le français est la langue source : t() renvoie la traduction anglaise d’une phrase
 * française, ou la phrase telle quelle. Les phrases avec des valeurs utilisent sprintf.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TSRP_I18n {

	public static function t( $fr, $lang ) {
		if ( 'en' !== $lang ) {
			return $fr;
		}
		$map = self::en();
		return isset( $map[ $fr ] ) ? $map[ $fr ] : $fr;
	}

	/** Phrase avec valeurs : f( 'Bonjour %s,', 'en', $nom ). */
	public static function f( $fr, $lang, ...$args ) {
		return vsprintf( self::t( $fr, $lang ), $args );
	}

	public static function type_label( $type, $lang ) {
		$labels = [
			'acompte' => [ 'Acompte', 'Deposit' ],
			'solde'   => [ 'Solde', 'Balance' ],
			'caution' => [ 'Caution', 'Security deposit' ],
		];
		$i = ( 'en' === $lang ) ? 1 : 0;
		return isset( $labels[ $type ] ) ? $labels[ $type ][ $i ] : ( $i ? 'Payment' : 'Paiement' );
	}

	/** Date lisible (« 12 juin 2027 » / « June 12, 2027 »), depuis une date MySQL ou AAAA-MM-JJ. */
	public static function date( $value, $lang, $with_time = false ) {
		if ( '' === (string) $value ) {
			return '';
		}
		if ( 'en' === $lang ) {
			$ts = strtotime( $value );
			return $ts ? gmdate( $with_time ? 'F j, Y \a\t g:i a' : 'F j, Y', $ts ) : '';
		}
		return mysql2date( $with_time ? 'j F Y à H\hi' : 'j F Y', $value );
	}

	public static function checkout_locale( $lang ) {
		return ( 'en' === $lang ) ? 'en' : 'fr';
	}

	private static function en() {
		return [
			// Page de paiement.
			'Lien introuvable'                                => 'Link not found',
			'Ce lien de paiement n’existe pas ou n’est plus valide. Si vous pensez qu’il s’agit d’une erreur, merci de nous contacter.' => 'This payment link does not exist or is no longer valid. If you think this is a mistake, please contact us.',
			'Demande en cours de préparation'                 => 'Request being prepared',
			'Cette demande de paiement n’est pas encore prête. Merci de nous contacter pour la finaliser.' => 'This payment request is not ready yet. Please contact us to finalise it.',
			'Cette demande n’est plus active'                 => 'This request is no longer active',
			'Cette demande de paiement a été annulée. Merci de nous contacter si vous pensez qu’il s’agit d’une erreur.' => 'This payment request has been cancelled. Please contact us if you think this is a mistake.',
			'Date limite dépassée'                            => 'Payment deadline passed',
			'La date limite de paiement de cette demande est dépassée. Merci de nous contacter pour en recevoir une nouvelle.' => 'The payment deadline for this request has passed. Please contact us to receive a new one.',
			'Paiement'                                        => 'Payment',
			'Paiement (simulation)'                           => 'Payment (simulation)',
			'Mode simulation'                                 => 'Simulation mode',
			'aucun compte Stripe, aucun débit : tout est imité sur le site.' => 'no Stripe account, no charge: everything is simulated on the site.',
			'Mode test'                                       => 'Test mode',
			'aucun débit réel. Carte de test : %s, date d’expiration future, CVC au choix.' => 'no real charge. Test card: %s, any future expiry date, any CVC.',
			'Une question ? Contactez-nous : %s'              => 'Any questions? Contact us: %s',
			'Prestation'                                      => 'Service',
			'Type'                                            => 'Type',
			'Calcul'                                          => 'Calculation',
			'%1$s %% de %2$s'                                 => '%1$s%% of %2$s',
			'Référence'                                       => 'Reference',
			'Date de la demande'                              => 'Request date',
			'Payé le'                                         => 'Paid on',
			'À régler avant le'                               => 'Payable by',
			'Montant'                                         => 'Amount',
			'Montant débité'                                  => 'Amount charged',
			'Montant remboursé'                               => 'Amount refunded',
			'Bonjour %s,'                                     => 'Hello %s,',
			'Merci, paiement bien reçu'                       => 'Thank you, payment received',
			'%1$s nous avons bien reçu votre %2$s de %3$s. Une confirmation vous a été envoyée par e-mail.' => '%1$s we have received your %2$s of %3$s. A confirmation has been sent to you by email.',
			'Télécharger le reçu (PDF)'                       => 'Download the receipt (PDF)',
			'Merci !'                                         => 'Thank you!',
			'Votre paiement est en cours de confirmation. Vous recevrez un e-mail dès qu’il sera validé : vous pouvez fermer cette page.' => 'Your payment is being confirmed. You will receive an email as soon as it is approved: you can close this page.',
			'Paiement remboursé'                              => 'Payment refunded',
			'%1$s nous vous avons remboursé %2$s. Selon votre banque, le crédit apparaît sous quelques jours ouvrés.' => '%1$s we have refunded %2$s to you. Depending on your bank, the credit appears within a few business days.',
			'Empreinte bancaire enregistrée'                  => 'Card authorisation registered',
			'Carte enregistrée'                               => 'Card saved',
			'%s merci, votre caution est bien en place. Une confirmation vous a été envoyée par e-mail.' => '%s thank you, your security deposit is in place. A confirmation has been sent to you by email.',
			'Caution libérée'                                 => 'Security deposit released',
			'%1$s votre caution de %2$s est libérée : aucun montant n’a été débité.' => '%1$s your security deposit of %2$s has been released: nothing was charged.',
			'Caution débitée'                                 => 'Security deposit charged',
			'%1$s %2$s ont été débités sur votre caution de %3$s (casse ou éléments manquants). Contactez-nous pour toute question.' => '%1$s %2$s has been charged against your security deposit of %3$s (breakage or missing items). Please contact us with any questions.',
			'Opération en cours'                              => 'Operation in progress',
			'Votre demande est en cours de traitement. Merci de revenir dans un instant.' => 'Your request is being processed. Please come back in a moment.',
			'Votre caution'                                   => 'Your security deposit',
			'Règlement de votre acompte'                      => 'Your deposit payment',
			'Règlement du solde'                              => 'Balance payment',
			'%s voici le détail de votre demande.'            => '%s here are the details of your request.',
			'Payer %s en toute sécurité'                      => 'Pay %s securely',
			'Paiement sécurisé par carte bancaire via Stripe. Nous ne conservons jamais vos coordonnées bancaires.' => 'Secure card payment via Stripe. We never store your card details.',
			'Le paiement a été interrompu. Vous pouvez réessayer quand vous le souhaitez.' => 'The payment was interrupted. You can try again whenever you like.',
			'Le paiement est momentanément indisponible. Merci de réessayer dans un instant ou de nous contacter.' => 'Payment is temporarily unavailable. Please try again in a moment or contact us.',
			'Paiement refusé par la banque (simulation). Vous pouvez réessayer.' => 'Payment declined by the bank (simulation). You can try again.',
			'La page a expiré : merci de recommencer.'        => 'The page has expired: please try again.',
			'Simulation'                                      => 'Simulation',
			'Page de paiement de test'                        => 'Test payment page',
			'Cette page remplace la page Stripe en mode simulation. Aucune carte n’est demandée et rien n’est débité.' => 'This page replaces the Stripe page in simulation mode. No card is requested and nothing is charged.',
			'Enregistrer la carte (simulation)'               => 'Save the card (simulation)',
			'Déposer l’empreinte (simulation)'                => 'Place the authorisation (simulation)',
			'Payer (simulation)'                              => 'Pay (simulation)',
			'Simuler un refus de la banque'                   => 'Simulate a bank decline',

			// Motifs.
			'Motif : %s'                                      => 'Reason: %s',
			'Casse'                                           => 'Breakage',
			'Éléments manquants'                              => 'Missing items',
			'Nettoyage'                                       => 'Cleaning',
			'Autre'                                           => 'Other',

			// Accord du client.
			'J’accepte les %s.'                               => 'I accept the %s.',
			'conditions générales'                            => 'terms and conditions',
			'conditions de ma prestation (devis ou contrat)'  => 'terms of my service (quote or contract)',
			'J’autorise %1$s à débiter la casse ou les éléments manquants constatés après la prestation, dans la limite de %2$s.' => 'I authorise %1$s to charge any breakage or missing items found after the service, up to %2$s.',
			'Merci de cocher la case d’acceptation des conditions pour continuer.' => 'Please tick the box to accept the terms before continuing.',
			'Conditions acceptées le'                         => 'Terms accepted on',

			// Cautions.
			'Empreinte bancaire : le montant de %s est bloqué sur votre carte, mais pas débité. Il est libéré après la prestation, sauf casse ou éléments manquants.' => 'Card authorisation: the amount of %s is held on your card but not charged. It is released after the service, unless there is breakage or missing items.',
			'Votre carte est simplement enregistrée : rien n’est débité ni bloqué. Seuls la casse ou les éléments manquants constatés pourront l’être, dans la limite de %s.' => 'Your card is simply saved: nothing is charged or held. Only breakage or missing items found may be charged, up to %s.',
			'Régler l’acompte – %s'                           => 'Pay the deposit – %s',
			'Régler le solde – %s'                            => 'Pay the balance – %s',
			'Déposer l’empreinte bancaire – %s'               => 'Place the card authorisation – %s',
			'Enregistrer ma carte pour la caution'            => 'Save my card for the security deposit',
			'Régler la caution – %s'                          => 'Pay the security deposit – %s',
			'J’autorise %1$s à débiter cette carte du montant de la casse ou des éléments manquants constatés après la prestation, dans la limite de %2$s.' => 'I authorise %1$s to charge this card for any breakage or missing items found after the service, up to %2$s.',

			// E-mails.
			'Votre demande de caution'                        => 'Your security deposit request',
			'Votre demande d’acompte'                         => 'Your deposit request',
			'Votre demande de solde'                          => 'Your balance request',
			'Rappel : %s'                                     => 'Reminder: %s',
			'Petit rappel : cette demande n’est pas encore réglée.' => 'A friendly reminder: this request has not been settled yet.',
			'%1$s de %2$s – lien de paiement sécurisé'        => '%1$s of %2$s – secure payment link',
			'Ce lien est personnel et sécurisé. Le paiement par carte est traité par Stripe : nous ne conservons jamais vos coordonnées bancaires.' => 'This link is personal and secure. Card payment is processed by Stripe: we never store your card details.',
			'Paiement bien reçu'                              => 'Payment received',
			'Nous avons bien reçu votre caution de %s. Merci !' => 'We have received your security deposit of %s. Thank you!',
			'Nous avons bien reçu votre acompte de %s. Merci pour votre confiance !' => 'We have received your deposit of %s. Thank you for your trust!',
			'Nous avons bien reçu votre règlement du solde de %s. Merci pour votre confiance !' => 'We have received your balance payment of %s. Thank you for your trust!',
			'Votre reçu est joint à cet e-mail (PDF).'        => 'Your receipt is attached to this email (PDF).',
			'Merci ! Votre empreinte bancaire de %s est bien enregistrée. Ce montant est bloqué sur votre carte, mais il n’est pas débité.' => 'Thank you! Your card authorisation of %s is registered. This amount is held on your card but not charged.',
			'Il sera libéré après la prestation, sauf casse ou éléments manquants.' => 'It will be released after the service, unless there is breakage or missing items.',
			'Votre caution est enregistrée'                   => 'Your security deposit is registered',
			'Carte enregistrée pour la caution'               => 'Card saved for the security deposit',
			'Merci ! Votre carte est bien enregistrée pour la caution. Rien n’a été débité.' => 'Thank you! Your card is saved for the security deposit. Nothing has been charged.',
			'Seuls la casse ou les éléments manquants constatés après la prestation pourraient l’être, dans la limite de %s. Nous vous préviendrons dans ce cas.' => 'Only breakage or missing items found after the service could be charged, up to %s. We will let you know if so.',
			'Débit de la caution'                             => 'Security deposit charge',
			'Suite à la prestation, nous avons débité %1$s sur votre caution de %2$s (casse ou éléments manquants).' => 'Following the service, we have charged %1$s against your security deposit of %2$s (breakage or missing items).',
			'N’hésitez pas à nous contacter pour toute question.' => 'Please do not hesitate to contact us with any questions.',
			'Débit de votre caution'                          => 'Charge on your security deposit',
			'Bonne nouvelle : votre caution de %s est libérée. Aucun montant n’a été débité.' => 'Good news: your security deposit of %s has been released. Nothing was charged.',
			'Merci encore pour votre confiance !'             => 'Thank you again for your trust!',
			'Votre caution est libérée'                       => 'Your security deposit has been released',
			'Remboursement effectué'                          => 'Refund issued',
			'Nous avons remboursé %s sur le moyen de paiement utilisé. Selon votre banque, le crédit apparaît sur votre compte sous quelques jours ouvrés.' => 'We have refunded %s to the payment method used. Depending on your bank, the credit appears on your account within a few business days.',

			// Reçu.
			'Reçu de paiement'                                => 'Payment receipt',
			'Reçu n°'                                         => 'Receipt no.',
			'Client'                                          => 'Customer',
			'E-mail'                                          => 'Email',
			'Moyen de paiement'                               => 'Payment method',
			'Carte bancaire (Stripe)'                         => 'Card (Stripe)',
			'Montant réglé'                                   => 'Amount paid',
			'Ce reçu atteste du paiement ci-dessus. Il ne constitue pas une facture.' => 'This receipt confirms the payment above. It is not an invoice.',
		];
	}
}
