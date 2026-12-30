# Spécification - Capture des mails en préprod (Mailpit)

## Statut : ✅ Implémenté (2026-12-30) — à vérifier sur le serveur de préprod

## 1. Objectif

La préprod travaille sur des données copiées de la prod, avec de vraies adresses. Des utilisateurs non développeurs
doivent pouvoir y tester les notifications (cumuls de cartons, rapports officiels, mots de passe, formulaires) :

- **aucun mail ne sort** de la préprod ;
- tous les mails sont **consultables dans le navigateur**, avec leurs destinataires ;
- la prod et la dev ne changent pas.

## 2. Fonctionnement

| Élément | Préprod |
|---|---|
| Service | `mailpit_preprod` (`docker/compose.preprod.yaml`), image `axllent/mailpit` à version fixée |
| Mails du legacy et d'api2 passant par `sendmail` | `docker/config/msmtprc.preprod-mailpit`, montée sur `/etc/msmtprc` à la place du relais de l'hôte |
| Symfony Mailer (api2) | `MAILER_DSN=smtp://mailpit_preprod:1025` imposé par compose : il prime sur `sources/api2/.env` |
| Interface | `https://preprod.kayak-polo.info/mailpit/` |
| Accès | `MAILPIT_UI_AUTH=utilisateur:motdepasse` dans `docker/.env` ; vide = interface fermée (mot de passe aléatoire), capture active quand même |
| Conservation | 1000 derniers messages, volume `mailpit_preprod_data` |

Mailpit n'a aucun relais configuré : il ne peut pas réexpédier un message.

## 3. Critères d'acceptation

`scripts/ci/preprod-mail-capture.test.mjs` (`make compose_mail_test`, job CI `lint-docker`).

- **MAIL-01** — Les conteneurs `kpi` et `api2` de préprod montent la configuration `msmtp` du dépôt, pas celle de l'hôte.
- **MAIL-02** — Cette configuration envoie tout à `mailpit_preprod:1025`.
- **MAIL-03** — Le `MAILER_DSN` d'api2 désigne Mailpit.
- **MAIL-04** — Mailpit ne publie aucun port et n'a aucun relais.
- **MAIL-05** — L'interface est servie sous `/mailpit/`, devant les routeurs du site.
- **MAIL-06** — Sans `MAILPIT_UI_AUTH`, l'interface reste protégée.
- **MAIL-07** — La prod garde le relais de l'hôte et n'a pas de Mailpit.

## 4. Mise en service

1. Sur le serveur de préprod, ajouter `MAILPIT_UI_AUTH=…` dans `docker/.env` (mot de passe :
   `openssl rand -base64 18` ; éviter le caractère `$`).
2. Déployer (la fusion sur `main` le fait ; à la main : `make docker_preprod_rebuild`).
3. Ouvrir `https://preprod.kayak-polo.info/mailpit/`, déclencher un mail (ex. « mot de passe oublié ») et le retrouver.

Changer le mot de passe : modifier `docker/.env`, puis `make docker_preprod_up`.

## 5. Limites

- Un déploiement préprod d'une **branche antérieure** à ce changement (« Deploy preprod (experimental) ») rétablit
  l'envoi réel : vérifier que la branche contient `main`.
- Les comptes créés en préprod ne reçoivent plus leur mot de passe par mail : il se lit dans Mailpit.
- L'interface montre les adresses et le contenu de tous les mails : ne donner l'accès qu'aux testeurs.

Guide des testeurs : [PREPROD_EMAIL_TESTS.md](../user/PREPROD_EMAIL_TESTS.md).
