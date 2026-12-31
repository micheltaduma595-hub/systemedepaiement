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

## Sauvegarde automatique vers Google Drive (Windows)

La tâche exporte la base MySQL en SQL lisible chaque jour à 23 h dans un dossier dédié
du lecteur Google Drive, puis supprime les sauvegardes de plus de 30 jours. Le journal
est conservé dans `%LOCALAPPDATA%\SystemePaiementBackup\backup.log`.

Configure les chemins avec le compte Windows qui exécutera la tâche. Dans PowerShell :

```powershell
[Environment]::SetEnvironmentVariable(
    'GOOGLE_DRIVE_BACKUP_DIRECTORY',
    'G:\Mon Drive\SystemePaiementBackup',
    'User'
)
[Environment]::SetEnvironmentVariable(
    'MYSQLDUMP_PATH',
    'C:\Program Files\MySQL\MySQL Server 9.7\bin\mysqldump.exe',
    'User'
)
```

Le chemin MySQL ci-dessus est un exemple ; remplace-le si `mysqldump.exe` se trouve ailleurs.
Les identifiants MySQL sont lus depuis `config/local.php` ou les variables `DB_*`.
Ouvre une nouvelle fenêtre PowerShell, teste une sauvegarde manuelle avec
`php cron\backup_to_google_drive.php`, puis installe la tâche quotidienne :

   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\install_google_drive_backup_task.ps1
   ```

La tâche s’exécute sous le compte Windows courant et seulement lorsque sa session est ouverte.
Le PC et Google Drive pour ordinateur doivent être actifs à l’heure prévue. Ces fichiers SQL
contiennent des données sensibles en clair : protège l’accès au compte Drive et ne les ajoute
jamais au dépôt GitHub.
