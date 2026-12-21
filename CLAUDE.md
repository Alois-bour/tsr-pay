# CLAUDE.md

Plugin WordPress « Paiements Stripe – acomptes et cautions » : demandes d'acompte et de caution payées par Stripe Checkout, page de paiement et e-mails aux couleurs du site, suivi depuis l'administration.

## Règles impératives

- **Dépôt public : aucun nom d'entreprise, de client, de domaine ou de personne réelle** dans le code, les commentaires, les `.md` ni les messages de commit. Exemples génériques uniquement (« Camille Martin », « Prestation de démonstration »). Le nom de la marque vient des réglages (`brand_name`, par défaut le nom du site).
- **Commits : pas de mention de Claude ni d'IA** (pas de `Co-Authored-By`, pas de lien de session, pas de « Generated with »). Auteur : celui configuré dans git.
- Interface, messages, commentaires et commits **en français**.
- Pas de SDK ni de dépendance Composer/npm : uniquement l'API HTTP de WordPress (`wp_remote_request`).

## Structure

| Fichier | Rôle |
|---|---|
| `tsr-paiements.php` | En-tête du plugin, constantes `TSRP_*`, chargement, activation |
| `includes/class-tsrp-settings.php` | Réglages (onglets), clés, couleurs, messages flash, état de la configuration |
| `includes/class-tsrp-payments.php` | Type de contenu `tsrp_payment`, formulaire, liste et chiffres clés, statuts, actions d'administration, opérations de caution |
| `includes/class-tsrp-stripe.php` | Appels Stripe (Checkout, remboursement, débit, libération, expiration de session) et équivalents en simulation |
| `includes/class-tsrp-webhook.php` | `/?tsrp-webhook=1` : signature HMAC, événements `checkout.session.*`, `charge.refunded`, `payment_intent.*` |
| `includes/class-tsrp-frontend.php` | Page client `/paiement/{jeton}/`, vues par statut, simulation |
| `includes/class-tsrp-mailer.php` | E-mails HTML (tableaux, styles en ligne) + version texte, relances, reçu en pièce jointe |
| `includes/class-tsrp-cron.php` | Tâche horaire : relances, date limite, empreintes qui expirent, opérations à vérifier |
| `includes/class-tsrp-receipt.php` | Reçu PDF écrit à la main (Helvetica, WinAnsi), sans bibliothèque |
| `includes/class-tsrp-i18n.php` | Textes client FR/EN (`TSRP_I18n::t()`, `f()`), dates et libellés |
| `assets/css/admin.css`, `assets/js/admin.js` | Back office |
| `assets/css/frontend.css` | Page client (tout préfixé `.tsrp-`) |

## Modèle de données

- Métadonnées préfixées `_tsrp_` ; tout passe par `TSRP_Payments::data()`.
- Montants en **centimes** (int). Saisie via `TSRP_Payments::parse_amount()` (même logique dans `admin.js`).
- Types : `acompte`, `solde`, `caution`. Dossier : `_tsrp_dossier` (id de la demande d'origine) ; `dossier_ids()`, `dossier_paid()`, `dossier_total()`.
- Remboursements : `_tsrp_refunded_amount` (cumul) ; cautions débitées en plusieurs fois : `_tsrp_debits` (un élément par débit, avec sa part remboursée).
- Accord du client : `_tsrp_consent` (`at`, `text`, `url`), écrit par `record_consent()` au départ vers Stripe. Conserver le texte exact affiché ; la case n'est jamais cochée d'avance.
- Langue du client : `_tsrp_lang` (`fr`|`en`). Tout texte vu par le client passe par `TSRP_I18n` ; toute nouvelle phrase française doit avoir sa traduction dans `TSRP_I18n::en()`.
- Statuts : `pending`, `paid`, `authorized`, `card_saved`, `processing`, `debited`, `released`, `refunded`, `cancelled`. Changement **uniquement** par `TSRP_Payments::transition( $id, $from, $to )` (atomique, évite les doubles traitements webhook / retour client).
- Modes : `simulation`, `test`, `live`. Le mode d'une demande est celui de la session payée (`TSRP_Stripe::session_mode()`).
- Sessions Checkout ouvertes : `_tsrp_sessions` (`sessions()`, `add_session()`, `expire_sessions()`). Toute modification du montant, du type ou du mode de caution ferme les sessions ouvertes.
- Une seule session ouverte à la fois : `create_checkout_session()` ferme les précédentes, et le paiement ferme les autres. Une session `complete` non encore confirmée (SEPA) n'est jamais oubliée. Paiement reçu en trop : `_tsrp_duplicates` + e-mail à l'équipe, jamais de remboursement automatique.
- Opérations (débit, libération, remboursement) : notées dans `_tsrp_op` avant l'appel à Stripe ; statut `processing` pendant l'opération ; `resolve_op()` termine d'après l'état réel chez Stripe. Ne jamais remettre une caution à son état précédent sans être sûr que Stripe n'a rien débité.

## Stripe

- Clé d'idempotence = **une par tentative** et dépendante de tous les paramètres envoyés (Stripe rejette une clé réutilisée avec d'autres paramètres, et rejoue l'erreur pendant 24 h).
- Toujours revérifier auprès de Stripe (montant, devise, `metadata.tsrp_payment_id`) avant de marquer une demande payée.
- Seul `TSRP_Stripe::is_refusal()` prouve que rien n'a eu lieu. Pas de réponse, 409 ou 5xx : l'opération a pu avoir lieu, garder le verrou et passer par `resolve_op()`.
- Remboursements : Stripe fait foi (`TSRP_Stripe::refunded_amount()`), jamais le contenu du webhook.
- Webhook : une erreur passagère répond **500** pour que Stripe renvoie l'événement ; 200 le ferait perdre.

## Sécurité WordPress

- Actions d'administration : `admin-post.php` + `guard()` (capacité + nonce `tsrp_action_{id}`).
- Débit et remboursement : **POST uniquement**, montant en centimes confirmé dans la fenêtre (`money_dialog()`, `confirmed_cents()`). Jamais par un lien. Motif dans l'opération (`reason`), repris dans l'e-mail et l'historique.
- Échapper toute sortie (`esc_html`, `esc_attr`, `esc_url`) ; assainir toute entrée (`sanitize_*`, `wp_unslash`).
- Pas de secret en clair dans le code ; constantes `TSRP_*_SECRET_KEY` / `TSRP_*_WEBHOOK_SECRET` possibles dans `wp-config.php`.

## Design (back office, page client, e-mails)

Méthode : skill **ui-ux-pro-max** (https://github.com/nextlevelbuilder/ui-ux-pro-max-skill).

- Couleurs uniquement via les réglages et variables CSS (`--tsrp-*`) ; pas de hex en dur dans les vues, sauf couleurs sémantiques des statuts.
- Statut = texte + pastille, jamais la couleur seule. Contraste texte ≥ 4,5:1 (`TSRP_Settings::contrast_text()` pour le texte des boutons).
- Focus visible, cibles ≥ 44 px côté client, `prefers-reduced-motion` respecté, pas d'emoji comme icône (Dashicons dans l'admin, SVG côté client).
- Back office : composants natifs WordPress (`.button`, `.nav-tab`, `.form-table`), accent = couleur principale de la marque.
- Tout e-mail est construit par une fonction `compose_*` du mailer, partagée par l'envoi et l'aperçu ; un nouvel e-mail s'ajoute aussi dans `preview_choices()` et `preview()`.
- E-mails : tableaux + styles en ligne, logo PNG/JPG (pas de SVG), polices de secours web-safe.

## Vérifier

```bash
for f in *.php includes/*.php; do php -l "$f"; done
node -e "new Function(require('fs').readFileSync('assets/js/admin.js','utf8'))"
```

Pas de suite de tests : tester en mode simulation, puis en mode test Stripe (carte `4242 4242 4242 4242`).
