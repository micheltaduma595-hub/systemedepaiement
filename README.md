# Système de Paiement Scolaire

Système professionnel de gestion des paiements

## Configuration

Les informations sensibles ne doivent pas être enregistrées dans Git.
Pour un environnement local, crée `config/local.php` (ce fichier est ignoré par Git) :

```php
<?php
define('LOCAL_DB_PASS', 'votre_mot_de_passe_mysql');
```

Sur un serveur, configure plutôt les variables d'environnement `DB_HOST`, `DB_NAME`,
`DB_USER`, `DB_PASS` et `MAIL_PASSWORD`.

Dans les paramètres administrateur, tu peux aussi envoyer la photo de l’établissement
qui sert de fond légèrement flouté sur les pages publiques. Les photos envoyées restent
locales et ne sont pas publiées sur GitHub. Tu peux aussi ajouter le logo officiel, qui
sera utilisé dans l’en-tête du site et sur les reçus.

Le schéma de base de données vierge se trouve dans `sql/database.sql`.
Ne partage pas les exports contenant les données réelles des élèves.

Pour une base existante, applique une seule fois les migrations du dossier `sql/migrations`.
