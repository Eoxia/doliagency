# DOLIAGENCY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Informations

Version du module: 1.3.0

Dernière mise à jour: 08/12/2026

Prérequis:
* PHP min version 7.4
* Dolibarr min version 20.0.0
* Dolibarr max version 24.0.0
* Module [Saturne](https://github.com/Evarisk/Saturne) min version 23.6
* Modules Tiers et Projets activés

Thème: Eldy Menu

Editeur/Licence: [Eoxia](https://www.eoxia.com) / GPL-v3

Assistance: [Forum www.dolibarr.fr](https://www.dolibarr.fr) / [Issues GitHub](https://github.com/Eoxia/doliagency/issues)

## Fonctionnalités

Audit de sites web et prospection : DoliAgency audite le site d'un prospect, lui donne un score sur 100 et propose la formule adaptée.

* **Audit d'un site** en 8 rubriques : HTTPS, sécurité et mises à jour, affichage mobile, design et expérience visiteur, référencement Google, légal et cookies (RGPD), âge et technologie, vitesse de chargement. Chaque point relevé est expliqué, avec sa solution.
* **Prospect et opportunité** : chaque audit crée (ou retrouve, par domaine puis par nom) un tiers prospect et une opportunité dont le montant découle de la formule conseillée.
* **Campagnes** : import d'une liste de sites (CSV ou liste collée), audits lancés en parallèle ; une tâche planifiée termine ceux restés en attente.
* **Rapport PDF** : diaporama 16:9 à remettre au prospect, illustré par des captures du site (premier écran, mobile, tablette, bas de page, image la plus lourde).
* **E-mail proposé** : texte prêt à l'envoi, modifiable, avec le rapport en pièce jointe ; envoi depuis la fiche ou en masse par lots, tracé dans l'agenda ; texte et expéditeur par défaut réglables.
* **Tableau de bord** : sites audités, scores, formules conseillées, étapes des opportunités, activité des derniers mois et points les plus relevés.

### Captures d'écran des sites

Les captures sont prises par un navigateur Chrome, Chromium ou Edge installé sur le serveur, piloté en mode headless. Le navigateur est détecté automatiquement ; son chemin peut aussi être indiqué dans la configuration du module.

Sur un serveur sans navigateur (hébergement mutualisé), les captures sont demandées à Google PageSpeed Insights : ordinateur, téléphone, bas de page et image la plus lourde encadrée. Il faut une clé d'API gratuite (Google Cloud, « PageSpeed Insights API », 25 000 analyses par jour) à coller dans la configuration du module ; chaque audit prend alors 20 à 40 secondes de plus. Les mesures que seul un navigateur piloté prend (largeur de la page sur téléphone et tablette, boutons d'action, petit texte, copyright encadré) ne sont pas faites. Sans navigateur ni clé, le rapport reste complet mais sans captures.

### Intégrations facultatives

* **Inbox** : envoi des e-mails depuis les boîtes de l'utilisateur, avec copie dans les éléments envoyés.
* **E-mailing** : envois en masse par son serveur (SendGrid ou autre), s'il en a un.
* **DoliCal** : lien de prise de rendez-vous ajouté à l'e-mail.
* **ReedCRM** : site web et e-mail de l'opportunité renseignés.

## Traduction

La traduction de ce module peut être définie manuellement en éditant les fichiers dans le dossier *langs*.

## Installation

### Méthode 1 :

- Depuis le menu "Déployer/Installer un module externe" de Dolibarr :
- Glisser l'archive ZIP 'module_doliagency-1.3.0' et cliquer sur "SEND"
- Activer le module dans la liste des Modules/Applications installés

### Méthode 2 :

- Dans le dossier "dolibarr/htdocs/custom" copier la ligne suivante :
```
git clone https://github.com/Eoxia/doliagency.git
```
- Activer le module dans la liste des Modules/Applications installés

## Licences

Code : GPL-v3, voir le fichier *LICENSE*.

Polices du rapport PDF (Archivo, Nunito) : SIL Open Font License 1.1, voir le dossier *fonts*.
