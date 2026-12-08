# CHANGELOG DOLIAGENCY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.1.0

- Campagne : le fichier CSV envoyé faisait une erreur fatale
- Campagne : la page de suivi était refusée par la protection CSRF de niveau 3 (`action=progress` sans jeton)
- Campagne : colonnes `societe`, `prenom` et `nom` lues (`email;site;prenom;nom;societe`), le nom de famille ne remplace plus le nom de la société
- Le prénom et le nom deviennent un contact du prospect, rattaché à l'opportunité ; le mail proposé salue le contact par son prénom

## 1.0.0

Version initiale
