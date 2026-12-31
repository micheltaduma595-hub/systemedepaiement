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

## Sauvegarde automatique chiffrée vers Google Drive (Windows)

La tâche sauvegarde la base MySQL chaque jour à 23 h, chiffre l’archive avec un remote
`crypt` de rclone avant l’envoi, puis supprime les sauvegardes distantes de plus de 30 jours.
Le fichier SQL temporaire est supprimé après l’envoi. Le journal est conservé dans
`%LOCALAPPDATA%\SystemePaiementBackup\backup.log`.

1. Installe `mysqldump` (client MySQL/MariaDB) et [rclone](https://rclone.org/downloads/).
   Ajoute-les au `PATH` ou définis `MYSQLDUMP_PATH` et `RCLONE_PATH`.
2. Lance `rclone config` sous le même compte Windows que celui qui exécutera la tâche :
   crée un remote Google Drive (par exemple `gdrive`), autorise l’accès dans le navigateur,
   puis crée un remote de type `crypt` (par exemple `gdrive-secure`) pointant vers un dossier
   dédié, tel que `gdrive:systemedepaiement-backups`. Choisis un mot de passe de chiffrement
   robuste et conserve-le en lieu sûr : il sera nécessaire pour restaurer les sauvegardes.
3. Configure la destination chiffrée pour ton compte Windows, par exemple dans PowerShell :

   ```powershell
   [Environment]::SetEnvironmentVariable(
       'GOOGLE_DRIVE_BACKUP_REMOTE',
       'gdrive-secure:systemedepaiement',
       'User'
   )
   ```

   Si `mysqldump` ou `rclone` n’est pas dans le `PATH`, définis aussi `MYSQLDUMP_PATH` ou
   `RCLONE_PATH` avec le chemin complet de l’exécutable. Les identifiants MySQL restent ceux
   déjà fournis par `config/local.php` ou les variables d’environnement `DB_*`.
4. Ouvre une nouvelle fenêtre PowerShell, exécute d’abord
   `php cron\backup_to_google_drive.php` et vérifie que le fichier apparaît dans le dossier
   Google Drive configuré. Le script refuse tout remote qui n’est pas de type `crypt`.
5. Installe la tâche planifiée quotidienne avec :

   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\install_google_drive_backup_task.ps1
   ```

La tâche s’exécute sous le compte Windows courant et seulement lorsque sa session est ouverte.
Le PC doit être allumé à l’heure prévue. Ne place jamais les identifiants, le fichier de
configuration rclone ou les exports de base dans Git.
