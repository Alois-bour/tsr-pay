# Paiements Stripe – acomptes et cautions

Plugin WordPress pour demander aux clients un **acompte** ou une **caution**, payés par carte via Stripe Checkout, avec une page de paiement et des e-mails aux couleurs du site.

## Fonctions

- **Demandes de paiement** (menu *Paiements*) : client, langue (français ou anglais), type (acompte / solde / caution), montant, date limite, prestation, message personnel. E-mail envoyé au client ou lien à copier.
- **Acompte en pourcentage** : saisir le total de la prestation, l'acompte est calculé (30 % par défaut).
- **Dossier par prestation** : acompte, solde et caution d'un même événement regroupés, avec le reste à régler. **Demande de solde en un clic** (total − acomptes payés) et ajout d'une caution au dossier.
- **Caution**, au choix (par défaut dans les réglages, et demande par demande) :
  - *Empreinte bancaire* : montant bloqué sans débit, 7 jours maximum ;
  - *Carte enregistrée* : rien n'est bloqué, débit possible plus tard en cas de casse ;
  - *Paiement remboursable* : débité puis remboursé.
  Dans la fiche : **Débiter tout ou partie** (plusieurs fois avec une carte enregistrée, dans la limite de la caution) ou **Libérer la caution**.
- **Trois modes** :
  - *Simulation* (par défaut) : sans compte Stripe ni clé, fausse page de paiement sur le site (« Payer » / « Simuler un refus ») ;
  - *Test Stripe* : vraie page Stripe avec la clé `sk_test_…`, cartes de test ;
  - *Live* : vrais paiements.
- **Suivi** : chiffres clés, statuts, filtres, recherche (nom, e-mail, prestation, référence), historique, badge SIMULATION / TEST.
- **Remboursement total ou partiel**, y compris ceux faits depuis le tableau de bord Stripe.
- **Relances automatiques** du client (J+3 et J+7 par défaut) et **date limite** de paiement ; **avertissement** 2 jours avant l'expiration d'une empreinte ; vérification automatique des opérations restées en cours (tâche WP-Cron horaire).
- **Reçu PDF** joint à l'e-mail de confirmation et téléchargeable depuis la page client et l'administration.
- **Accord du client** : case « J'accepte les conditions » obligatoire avant de payer ; date et texte accepté conservés (fiche, reçu, export).
- **Export CSV** comptable sur une période.
- **Moyens de paiement** : ceux activés dans votre tableau de bord Stripe (carte, Apple Pay, Google Pay, SEPA…) pour les acomptes et soldes ; carte pour les cautions.
- **Aperçu des e-mails** dans les réglages, avant même d'enregistrer.
- **E-mails** à chaque étape (demande, paiement reçu, empreinte, carte enregistrée, débit, libération, remboursement) et notification pour l'équipe. Envoi par `wp_mail` (donc par l'extension SMTP du site).
- **Webhook** signé (`/?tsrp-webhook=1`) et vérification directe auprès de Stripe au retour du client. Événements : `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `charge.refunded`, `payment_intent.succeeded`, `payment_intent.payment_failed`, `payment_intent.canceled`.

WP-Cron ne se déclenche qu'aux visites du site : pour des relances à l'heure, programmez un cron serveur qui appelle `wp-cron.php`.

## Installation

1. Télécharger le dépôt (*Code › Download ZIP*) et l'installer via *Extensions › Ajouter › Téléverser*, ou copier le dossier dans `wp-content/plugins/`.
2. Activer **Paiements Stripe – acomptes et cautions**.
3. *Paiements › Réglages* : couleurs, logo (PNG/JPG pour les e-mails), textes, puis clés Stripe quand vous passez en test ou en live.

Si le lien `/paiement/…` renvoie une erreur 404 : *Réglages › Permaliens › Enregistrer*.

Détails pas à pas : `LISEZMOI.txt`.

## Sécurité

- Aucune donnée de carte ne passe par le site (Stripe Checkout).
- Les clés peuvent être définies dans `wp-config.php` : `TSRP_TEST_SECRET_KEY`, `TSRP_LIVE_SECRET_KEY`, `TSRP_TEST_WEBHOOK_SECRET`, `TSRP_LIVE_WEBHOOK_SECRET`.
- Montant et devise revérifiés auprès de Stripe ; changements de statut atomiques (pas de double traitement) ; clés d'idempotence sur les débits.

Requiert WordPress 6.0+ et PHP 7.4+.
