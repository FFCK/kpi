# Configuration Matomo Analytics - KPI

Ce document explique comment configurer le tracking Matomo pour le projet KPI.

## 📋 Vue d'ensemble

Toutes les briques envoient vers `https://matomo.kayak-polo.info`, **sans cookie** (spec :
[FEATURE_ANALYTICS.md](../../specs/public/FEATURE_ANALYTICS.md) ; mise en service :
[MATOMO_ROLLOUT_CHECKLIST.md](../archive/infrastructure/MATOMO_ROLLOUT_CHECKLIST.md)).

| Brique | Code | Configuration | Site prod | Préprod |
|---|---|---|---|---|
| Legacy public + WordPress | gabarits Smarty, module « Connect Matomo » | `sources/commun/MyParams.php` (ci-dessous), réglages WordPress | 1 | 3 |
| Legacy admin | gabarits Smarty | `sources/commun/MyParams.php` | 2 | 3 |
| app2 | `sources/app2/plugins/matomo.client.ts` + `utils/matomo.ts` | `MATOMO_URL`, `MATOMO_SITE_ID` dans `.env.preprod` / `.env.production` (build) | 6 | 3 |
| app4 | `sources/app4/plugins/matomo.client.ts` + `utils/matomo.ts` | `MATOMO_URL`, `MATOMO_SITE_ID` dans `sources/app4/.env` (build) | 7 | 3 |
| app3 | `sources/kpi-layer/app/plugins/matomo.client.ts` + `utils/matomo.ts` | `MATOMO_URL`, `APP3_MATOMO_SITE_ID` dans `docker/.env` (exécution, recréer le conteneur) | KPI Site public | 3 |

Les applications Nuxt n'envoient rien tant que l'URL **et** le numéro de site ne sont pas renseignés
(`MATOMO_ENABLED` n'existe plus). Le code d'app2 et d'app4 est une copie de celui du layer : le modifier dans
`sources/kpi-layer/` puis recopier (un test vérifie que les copies sont identiques).

La suite de ce document concerne le **legacy** (Smarty).

## ⚙️ Configuration

### Fichier de configuration : `sources/commun/MyParams.php`

Trois constantes contrôlent le tracking Matomo :

```php
// Matomo Analytics
// Site ID pour la partie publique (frontend)
define('MATOMO_SITE_ID_PUBLIC', '1');

// Site ID pour la partie administration (backend)
define('MATOMO_SITE_ID_ADMIN', '2');

// URL du serveur Matomo
define('MATOMO_SERVER_URL', 'https://matomo.kayak-polo.info/');
```

### Modèle : `sources/commun/MyParams.php.modele`

Le fichier modèle contient les mêmes constantes avec des valeurs par défaut.

## 🎯 Configuration par environnement

### Production

Dans `sources/commun/MyParams.php` :

```php
define('MATOMO_SITE_ID_PUBLIC', '1');    // Site ID partie publique
define('MATOMO_SITE_ID_ADMIN', '2');     // Site ID partie admin
define('MATOMO_SERVER_URL', 'https://matomo.kayak-polo.info/');
```

### Pré-production

Dans `sources/commun/MyParams.php` :

```php
define('MATOMO_SITE_ID_PUBLIC', '3');    // Site ID unique pour préprod
define('MATOMO_SITE_ID_ADMIN', '3');     // Même ID ou ID séparé
define('MATOMO_SERVER_URL', 'https://matomo.kayak-polo.info/');
```

**Avantage** : Les statistiques de pré-production sont séparées de celles de production.

### Développement local

Dans `sources/commun/MyParams.php` :

```php
define('MATOMO_SITE_ID_PUBLIC', '4');    // Site ID pour développement
define('MATOMO_SITE_ID_ADMIN', '4');     // Ou même ID que public
define('MATOMO_SERVER_URL', 'https://matomo.kayak-polo.info/');
```

**Ou pour désactiver complètement** :

```php
// Laisser les constantes vides ou commenter les inclusions du script
```

## 📁 Templates mis à jour

### Templates partie publique (MATOMO_SITE_ID_PUBLIC)

Ces templates utilisent le Site ID pour la partie publique :

- `sources/smarty/templates/kppage.tpl`
- `sources/smarty/templates/kppageleaflet.tpl`
- `sources/smarty/templates/frame_page.tpl`
- `sources/smarty/templates/footer_ex.tpl` (section `{if $bPublic}`)

### Templates partie administration (MATOMO_SITE_ID_ADMIN)

Ces templates utilisent le Site ID pour l'administration :

- `sources/smarty/templates/pagelogin.tpl`
- `sources/smarty/templates/page.tpl`
- `sources/smarty/templates/pageMap.tpl`
- `sources/smarty/templates/kppagewide.tpl`
- `sources/smarty/templates/footer_ex.tpl` (section `{else}`)

## 🔧 Fonction helper PHP

Une fonction helper est disponible dans `sources/commun/MyTools.php` :

```php
/**
 * Génère le script Matomo Analytics
 *
 * @param string $type Type de site : 'public' pour la partie publique, 'admin' pour l'administration
 * @return string Le code JavaScript Matomo prêt à être inséré
 */
function utyGetMatomoScript($type = 'public')
```

### Utilisation dans les templates PHP

**Pour la partie publique :**
```php
<?php echo utyGetMatomoScript('public'); ?>
```

**Pour la partie administration :**
```php
<?php echo utyGetMatomoScript('admin'); ?>
```

## 📝 Syntaxe dans les templates Smarty

Les templates utilisent la syntaxe Smarty pour accéder aux constantes PHP :

```smarty
{literal}
<script>
var _paq = window._paq = window._paq || [];
_paq.push(['disableCookies']); // sans cookie (FEATURE_ANALYTICS.md § 6)
_paq.push(['trackPageView']);
_paq.push(['enableLinkTracking']);
(function() {
    var u="{/literal}{$smarty.const.MATOMO_SERVER_URL}{literal}";
    _paq.push(['setTrackerUrl', u+'matomo.php']);
    _paq.push(['setSiteId', '{/literal}{$smarty.const.MATOMO_SITE_ID_PUBLIC}{literal}']);
    var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
    g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
})();
</script>
{/literal}
```

**Note importante :** Les blocs `{/literal}...{literal}` permettent d'insérer les variables PHP au milieu du code JavaScript littéral.

## 🚀 Déploiement

### Lors du déploiement en pré-production

1. Éditer `sources/commun/MyParams.php` sur le serveur de pré-production
2. Définir les Site IDs appropriés :
   ```php
   define('MATOMO_SITE_ID_PUBLIC', '3');
   define('MATOMO_SITE_ID_ADMIN', '3');
   ```
3. Vider le cache Smarty :
   ```bash
   rm -f sources/smarty/templates_c/*.php
   ```
4. Tester l'application

### Lors du déploiement en production

1. Vérifier que `sources/commun/MyParams.php` contient :
   ```php
   define('MATOMO_SITE_ID_PUBLIC', '1');
   define('MATOMO_SITE_ID_ADMIN', '2');
   define('MATOMO_SERVER_URL', 'https://matomo.kayak-polo.info/');
   ```
2. Vider le cache Smarty :
   ```bash
   rm -f sources/smarty/templates_c/*.php
   ```
3. Déployer normalement

## 🔍 Vérification

### Vérifier la configuration actuelle

```bash
# Afficher les constantes configurées
grep "MATOMO_SITE_ID\|MATOMO_SERVER_URL" sources/commun/MyParams.php
```

### Vérifier que tous les templates utilisent les constantes

```bash
# Ne doit rien retourner (pas de Site ID en dur)
grep -r "setSiteId.*'[0-9]'" sources/smarty/templates/*.tpl

# Doit afficher 9 occurrences
grep -r "MATOMO_SITE_ID" sources/smarty/templates/*.tpl | wc -l
```

### Tester dans le navigateur

1. Ouvrir la console développeur (F12)
2. Aller sur l'onglet "Network"
3. Filtrer sur "matomo"
4. Naviguer sur le site
5. Vérifier que les requêtes vers Matomo contiennent le bon `idsite`

**Exemple d'URL Matomo :**
```
https://matomo.kayak-polo.info/matomo.php?idsite=1&rec=1&...
```

## 📈 Configuration de l'instance Matomo (objectifs, segments, rapports)

Réglages faits dans l'interface de `https://matomo.kayak-polo.info` par un administrateur (aucun code). Ils servent
les indicateurs du [plan de communication](../in-progress/PLAN_COMMUNICATION_SAISON_2027.md) § 1 et le marquage
décrit dans [FEATURE_ANALYTICS.md](../../specs/public/FEATURE_ANALYTICS.md) § 6.6. Relevé du 5 décembre 2026.

### Segment « Humains » (à utiliser pour tous les relevés)

Une large part du trafic vient de robots qui exécutent le JavaScript : sur 30 jours, 72 % des visites d'app2 (653 →
181) et 22 % du site 1 (2 608 → 2 029). Profils repérés : Chrome Windows 10 en 1600x1600 (États-Unis), « iOS 13.2 » en
375x667, Linux en 1920x1080 depuis les États-Unis, écrans 2000x2000 et 800x600, Headless Chrome.

*Tous les sites → Segment → Ajouter un nouveau segment → Modifier la définition en texte* :

```
resolution!=1600x1600;resolution!=2000x2000;resolution!=800x600;operatingSystemVersion!=13.2;browserCode!=HC;operatingSystemCode!=LIN,countryCode!=us
```

Nom « Humains (hors robots) », visible pour **tous les sites** et **tous les utilisateurs**, traité **à l'avance**
(« segmenté et traité en temps réel » ralentit l'affichage). La dernière condition exclut Linux *et* États-Unis
ensemble (`,` = OU : « pas Linux, ou pas aux États-Unis »). À revoir chaque trimestre : *Visiteurs → Périphériques*
et *Lieux* sur le segment, à la recherche de nouveaux profils répétés.

### Segments de campagne

| Nom | Définition | Sites | Objectif du plan |
|---|---|---|---|
| Campagne saison 2027 | `referrerName==saison2027` | 1, 6, 7, 8 | O2 |
| Campagne Europe 2027 | `referrerName==euro2027` | 6, 8 | O6 |
| Kit de relais | `campaignSource==relais` | 6, 7, 8 | O1 |
| QR codes imprimés | `referrerName==qrcode` | 6, 8 | O2, O6 |
| App installée (PWA) | `referrerName==pwa` | 6 | O2, O6 |

Les segments se combinent avec « Humains » dans le sélecteur. Le rapport *Acquisition → Campagnes* (module
MarketingCampaignsReporting, installé) donne nom, source, support et contenu : `mtm_content=evt-77` y identifie
l'affiche de l'événement 77.

### Objectifs

*Administration → Sites web → (site) → Objectifs → Gérer les objectifs → Ajouter un objectif*. Conversion **une fois
par visite**, sans revenu.

| Site | Objectif | Atteint lorsque | Objectif du plan |
|---|---|---|---|
| 6 app2 | Feuille de match vue | visite une URL qui **contient** `/game/` | O2, O7 |
| 6 app2 | Événement suivi | visite une URL qui **contient** `/event/` | O2, O6 |
| 8 app3 | Suivre en direct | envoie un événement dont la **catégorie est exactement** `Direct` | O2 |
| 8 app3 | Abonnement calendrier | envoie un événement dont la **catégorie est exactement** `Calendrier` | O3 |
| 8 app3 | Partage d'un article | envoie un événement dont la **catégorie est exactement** `Partage` | O3, O7 |
| 8 app3 | Médailles consultées | visite une URL qui **correspond à l'expression régulière** `/medals\|stat=medals` | O7 |
| 7 app4 | Feuille de présence ouverte | visite une URL qui **contient** `/admin2/presence/` | O4 |
| 7 app4 | Contrôle équipement | visite une URL qui **contient** `/admin2/scrutineering` | O5 |
| 7 app4 | Console de scoring | visite une URL qui **correspond à l'expression régulière** `/admin2/games/[0-9]+/scoring` | O5 |

Une fois créés, *Objectifs → Vue d'ensemble* croisé avec le segment d'une campagne dit quelles campagnes font
consulter des feuilles de match ou ouvrir le direct.

### Rapport hebdomadaire par e-mail

Prérequis : envoi d'e-mails configuré (dépôt `matomo`, serveur SMTP Hostinger). *Personnel → Rapports par e-mail →
Créer et planifier un rapport*, un par site 6 et 8 :

- segment « Humains (hors robots) », période **semaine**, envoi le **lundi à 8 h**, format HTML ;
- rapports : *Résumé des visites*, *Noms de campagne*, *Sources et supports de campagne*, *Objectifs*, *Pays*,
  *Pages* (app2) ou *Titres de page* et *Événements* (app3).

### Annotations

Sur le graphique d'évolution (*Tableau de bord* ou *Visiteurs → Vue d'ensemble*), *Annotations → Créer* sur les sites
concernés : plénières (21-22 nov. 2026), relais de l'Avent (5, 17 et 19 déc.), **bascule d'app3 sur `www` (7 déc.,
sites 1 et 8)**, mise en production du marquage des campagnes et QR codes (date du déploiement), formation arbitres
(16-17 janv.), Moreuil (23-24 janv.), J1 (13-14 mars), révélation des médailles, Europe (22-26 sept.).

### Site 8 après la bascule

*Administration → Sites web → site 8* : ajouter `https://www.kayak-polo.info` aux URL du site (en plus de
`https://beta.kayak-polo.info`), sinon les rapports affichent des URL d'un domaine inconnu du site.

## 📊 Avantages de cette configuration

1. **Centralisée** : Toute la configuration Matomo est dans `MyParams.php`
2. **Flexible** : Différents Site IDs par environnement (prod/preprod/dev)
3. **Séparée** : Site ID différents pour public et admin
4. **Simple** : Modification en un seul endroit
5. **Maintenable** : Pas de valeurs en dur dans les templates
6. **Sécurisée** : `MyParams.php` n'est pas versionné (dans `.gitignore`)

## 🛠️ Maintenance

### Ajouter un nouveau template avec Matomo

Si vous créez un nouveau template qui doit inclure Matomo :

**Pour la partie publique :**
```smarty
{literal}
<!-- Matomo -->
<script>
var _paq = window._paq = window._paq || [];
_paq.push(['disableCookies']); // sans cookie (FEATURE_ANALYTICS.md § 6)
_paq.push(['trackPageView']);
_paq.push(['enableLinkTracking']);
(function() {
    var u="{/literal}{$smarty.const.MATOMO_SERVER_URL}{literal}";
    _paq.push(['setTrackerUrl', u+'matomo.php']);
    _paq.push(['setSiteId', '{/literal}{$smarty.const.MATOMO_SITE_ID_PUBLIC}{literal}']);
    var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
    g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
})();
</script>
<!-- End Matomo Code -->
{/literal}
```

**Pour la partie admin :**
Remplacer `MATOMO_SITE_ID_PUBLIC` par `MATOMO_SITE_ID_ADMIN`.

### Changer l'URL du serveur Matomo

Si le serveur Matomo change d'URL :

1. Éditer `sources/commun/MyParams.php`
2. Modifier uniquement la constante `MATOMO_SERVER_URL`
3. Vider le cache Smarty
4. Tous les templates seront automatiquement mis à jour

### Créer un nouveau site dans Matomo

1. Se connecter à Matomo (https://matomo.kayak-polo.info)
2. Administration → Sites web → Ajouter un nouveau site
3. Récupérer le Site ID (par exemple : 5)
4. Mettre à jour `sources/commun/MyParams.php` avec le nouveau Site ID

## 📚 Ressources

- [Documentation Matomo](https://matomo.org/docs/)
- [Matomo JavaScript Tracking Client](https://developer.matomo.org/api-reference/tracking-javascript)
- [Guide d'installation Matomo](https://matomo.org/docs/installation/)

## 🆘 Dépannage

### Le tracking ne fonctionne pas

1. Vérifier que les constantes sont bien définies dans `MyParams.php`
2. Vérifier que le cache Smarty est vidé
3. Vérifier dans la console navigateur qu'il n'y a pas d'erreur JavaScript
4. Vérifier que l'URL Matomo est accessible
5. Vérifier que le Site ID existe dans Matomo

### Les statistiques vont dans le mauvais site

1. Vérifier les valeurs de `MATOMO_SITE_ID_PUBLIC` et `MATOMO_SITE_ID_ADMIN`
2. Vérifier quel template est utilisé (public ou admin)
3. Vider le cache Smarty
4. Tester à nouveau

### Erreur "Matomo non configuré"

Si vous voyez `<!-- Matomo non configuré -->` dans le HTML :

1. Vérifier que `sources/commun/MyParams.php` existe et contient les constantes
2. Vérifier que `MyTools.php` est bien inclus
3. Vérifier les permissions des fichiers

---

**Dernière mise à jour** : 2026-12-05
**Auteur** : Équipe KPI
