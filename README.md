# Paiements Stripe – acomptes et cautions

Plugin WordPress pour demander aux clients un **acompte** ou une **caution**, payés par carte via Stripe Checkout, avec une page de paiement et des e-mails aux couleurs du site.

## Fonctions

- **Demandes de paiement** (menu *Paiements*) : client, type (acompte / caution), montant, prestation, message personnel. E-mail envoyé au client ou lien à copier.
- **Acompte en pourcentage** : saisir le total de la prestation, l'acompte est calculé (30 % par défaut).
- **Caution**, au choix (par défaut dans les réglages, et demande par demande) :
  - *Empreinte bancaire* : montant bloqué sans débit, 7 jours maximum ;
  - *Carte enregistrée* : rien n'est bloqué, débit possible plus tard en cas de casse ;
  - *Paiement remboursable* : débité puis remboursé.
  Dans la fiche : **Débiter tout ou partie** ou **Libérer la caution**.
- **Trois modes** :
  - *Simulation* (par défaut) : sans compte Stripe ni clé, fausse page de paiement sur le site (« Payer » / « Simuler un refus ») ;
  - *Test Stripe* : vraie page Stripe avec la clé `sk_test_…`, cartes de test ;
  - *Live* : vrais paiements.
- **Suivi** : statuts, filtres, historique, remboursement, badge SIMULATION / TEST.
- **E-mails** à chaque étape (demande, paiement reçu, empreinte, carte enregistrée, débit, libération, remboursement) et notification pour l'équipe. Envoi par `wp_mail` (donc par l'extension SMTP du site).
- **Webhook** signé (`/?tsrp-webhook=1`) et vérification directe auprès de Stripe au retour du client.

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
