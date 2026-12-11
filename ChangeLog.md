# CHANGELOG DOLIAGENCY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.4.0

- Envoi par le serveur d'e-mailing de Dolibarr (SendGrid ou autre), proposé à côté des boîtes Inbox et choisi d'office pour les envois en masse : le serveur d'une boîte refuse les envois au-delà de son quota
- Page « Envoyer les e-mails » (liste des audits, ou audits cochés) : par lots, 200 par défaut ou le nombre réglé dans le module E-mailing, un e-mail après l'autre avec une pause ; barre de progression, arrêt, et arrêt automatique après 5 échecs de suite
- E-mail par défaut réglable dans la configuration : expéditeur, objet et texte, avec les variables de l'audit
- Audit avec plusieurs adresses (« contact@site.fr, info@site.fr ») : restait « Sans adresse », l'e-mail part à la première
- Domaine sans serveur de messagerie : l'envoi est refusé tout de suite avec la raison, au lieu d'être noté envoyé puis de revenir en échec

## 1.3.0

- Captures sans navigateur sur le serveur : demandées à Google PageSpeed Insights avec une clé d'API (configuration du module) ; ordinateur, téléphone, bas de page et image la plus lourde encadrée, découpés dans la capture pleine page
- La fiche dit pourquoi un audit n'a pas de captures (ni navigateur ni clé)
- Rapport PDF : captures JPEG acceptées (type déduit de l'extension), PDF bien plus léger

## 1.2.0

- Formule modifiable dans la liste (le changement ne s'enregistrait pas) et sur la fiche ; le montant de l'opportunité suit tant qu'il n'a pas été changé à la main ; une formule choisie est gardée par un nouvel audit
- Édition sur place de la liste enregistrée (l'objet n'était pas retrouvé) ; les valeurs mesurées par l'audit n'y sont plus modifiables
- Action de masse « Relancer l'audit » : les audits cochés repassent en file et tournent dans la page de suivi
- Barre de progression pendant l'audit d'un site (bouton « Relancer l'audit », formulaire d'un nouvel audit)

## 1.1.0

- Campagne : le fichier CSV envoyé faisait une erreur fatale
- Campagne : la page de suivi était refusée par la protection CSRF de niveau 3 (`action=progress` sans jeton)
- Campagne : colonnes `societe`, `prenom` et `nom` lues (`email;site;prenom;nom;societe`), le nom de famille ne remplace plus le nom de la société
- Le prénom et le nom deviennent un contact du prospect, rattaché à l'opportunité ; le mail proposé salue le contact par son prénom

## 1.0.0

Version initiale
