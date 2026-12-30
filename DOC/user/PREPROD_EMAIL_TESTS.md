# Tester les mails en préprod

En préprod, **aucun mail n'est réellement envoyé**. Tous les mails sont retenus dans une boîte commune, consultable
dans le navigateur. Vous pouvez tester sans risque d'écrire à un licencié.

## Lire les mails

1. Ouvrez <https://preprod.kayak-polo.info/mailpit/>.
2. Saisissez l'identifiant et le mot de passe de test (à demander à l'administrateur).
3. Chaque mail affiche son **destinataire**, son objet et son contenu. Le plus récent est en haut.

La boîte est partagée entre tous les testeurs : repérez vos mails par l'objet et l'heure.

Si votre compte préprod vient d'être créé, son mot de passe arrive aussi dans cette boîte, pas dans votre messagerie.

### La page affiche « Unauthorized. » sans demander d'identifiant

Forcez le rechargement de la page avec **Ctrl + F5** (Mac : **Cmd + Maj + R**) : la fenêtre de saisie doit
apparaître.

Sinon, ouvrez la même adresse dans une **fenêtre de navigation privée**, avec Firefox, Chrome, Edge ou Safari : un
navigateur intégré à une autre application peut ne pas afficher la saisie. En dernier recours, prévenez
l'administrateur.

## Scénario : notification de cumul de cartons

Un carton noir suffit à déclencher une notification (2 matchs de suspension et jury d'appel).

### Avant de commencer

- La saison testée est **2027 ou après**, et c'est la saison active.
- La compétition est de la section **Nationale**.
- Le bureau CNA de la saison est désigné (**Désignations › CNA**). Seul un compte de profil 1 peut le faire.
- La compétition a un responsable de compétition (**Désignations**, colonne RC).
- Ces personnes ont un compte avec une adresse e-mail. Sans aucune adresse, le mail part à l'adresse d'administration.

### Étapes

1. Sur la feuille de marque d'un match, saisissez un **carton noir** pour un joueur, puis **validez** le match.
2. Attendez au plus 10 minutes : la détection tourne automatiquement.
3. Dans Mailpit, vérifiez le mail « KPI — Suspension : NOM Prénom (licence) » :
   - il y a un mail pour chaque membre du bureau CNA et chaque responsable de compétition ;
   - le joueur, le match et la suspension sont corrects.
4. Dans l'admin, ouvrez **Suspensions** : la suspension apparaît.

### Annulation

1. Dévalidez le match, supprimez le carton, puis validez à nouveau.
2. Sous 10 minutes, un mail « KPI — Suspension annulée » arrive aux mêmes personnes.

## Signaler un problème

Notez la compétition, le numéro du match, le joueur, l'heure de validation, et ce que vous attendiez.
