<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/config.php';

function runBackupCommand(array $command, ?string $stdoutFile = null): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => $stdoutFile === null ? ['pipe', 'w'] : ['file', $stdoutFile, 'wb'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__));
    if (!is_resource($process)) {
        throw new RuntimeException('Impossible de démarrer la commande de sauvegarde.');
    }

    fclose($pipes[0]);
    $stdout = isset($pipes[1]) ? stream_get_contents($pipes[1]) : '';
    if (isset($pipes[1])) {
        fclose($pipes[1]);
    }
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    return [
        'exit_code' => proc_close($process),
        'stdout' => $stdout,
        'stderr' => $stderr,
    ];
}

function mysqlOptionValue(string $value): string
{
    return '"' . str_replace(
        ["\\", '"', "\n", "\r"],
        ["\\\\", '\\"', '\\n', '\\r'],
        $value
    ) . '"';
}

function backupLog(string $message, bool $isError = false): void
{
    $localAppData = getenv('LOCALAPPDATA');
    $backupDirectory = ($localAppData !== false && $localAppData !== '')
        ? $localAppData . DIRECTORY_SEPARATOR . 'SystemePaiementBackup'
        : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'SystemePaiementBackup';

    if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
        throw new RuntimeException('Impossible de créer le dossier local des sauvegardes.');
    }

    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    if (file_put_contents($backupDirectory . DIRECTORY_SEPARATOR . 'backup.log', $line, FILE_APPEND | LOCK_EX) === false) {
        throw new RuntimeException('Impossible d’écrire le journal de sauvegarde.');
    }

    if ($isError) {
        fwrite(STDERR, $line);
    } else {
        echo $line;
    }
}

function performDatabaseBackup(): void
{
    $temporaryFiles = [];

    try {
        $remote = getenv('GOOGLE_DRIVE_BACKUP_REMOTE');
        if ($remote === false || trim($remote) === '' || strpos($remote, ':') === false) {
            throw new RuntimeException('Configurez GOOGLE_DRIVE_BACKUP_REMOTE avec un chemin rclone chiffré.');
        }

        $remoteName = explode(':', $remote, 2)[0];
        $rclonePath = getenv('RCLONE_PATH') ?: 'rclone';
        $rcloneConfig = runBackupCommand([$rclonePath, 'config', 'show', $remoteName]);
        if ($rcloneConfig['exit_code'] !== 0) {
            throw new RuntimeException('Impossible de lire la configuration rclone : ' . trim($rcloneConfig['stderr']));
        }
        if (!preg_match('/^\s*type\s*=\s*crypt\s*$/mi', $rcloneConfig['stdout'])) {
            throw new RuntimeException('La destination rclone doit être un remote de type crypt pour chiffrer les sauvegardes.');
        }

        $mysqlDumpPath = getenv('MYSQLDUMP_PATH') ?: 'mysqldump';
        $optionFile = tempnam(sys_get_temp_dir(), 'school-db-');
        if ($optionFile === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire de connexion MySQL.');
        }
        $temporaryFiles[] = $optionFile;

        $mysqlOptions = "[client]\n"
            . 'host=' . mysqlOptionValue(DB_HOST) . "\n"
            . 'user=' . mysqlOptionValue(DB_USER) . "\n"
            . 'password=' . mysqlOptionValue(DB_PASS) . "\n"
            . "default-character-set=utf8mb4\n";
        if (file_put_contents($optionFile, $mysqlOptions, LOCK_EX) === false) {
            throw new RuntimeException('Impossible d’écrire le fichier temporaire de connexion MySQL.');
        }
        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($optionFile, 0600)) {
            throw new RuntimeException('Impossible de protéger le fichier temporaire de connexion MySQL.');
        }

        $localAppData = getenv('LOCALAPPDATA');
        $backupDirectory = ($localAppData !== false && $localAppData !== '')
            ? $localAppData . DIRECTORY_SEPARATOR . 'SystemePaiementBackup'
            : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'SystemePaiementBackup';
        if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
            throw new RuntimeException('Impossible de créer le dossier local temporaire des sauvegardes.');
        }

        $backupName = 'database-' . date('Ymd-His') . '.sql';
        $sqlPath = $backupDirectory . DIRECTORY_SEPARATOR . $backupName;
        $temporaryFiles[] = $sqlPath;

        $dump = runBackupCommand([
            $mysqlDumpPath,
            '--defaults-extra-file=' . $optionFile,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--events',
            '--default-character-set=utf8mb4',
            '--databases',
            DB_NAME,
        ], $sqlPath);
        if ($dump['exit_code'] !== 0) {
            throw new RuntimeException('mysqldump a échoué : ' . trim($dump['stderr']));
        }

        $gzipPath = $sqlPath . '.gz';
        $temporaryFiles[] = $gzipPath;
        $input = fopen($sqlPath, 'rb');
        $output = gzopen($gzipPath, 'wb6');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if ($output !== false) {
                gzclose($output);
            }
            throw new RuntimeException('Impossible de compresser la sauvegarde SQL.');
        }

        try {
            while (!feof($input)) {
                $chunk = fread($input, 1024 * 1024);
                if ($chunk === false || ($chunk !== '' && gzwrite($output, $chunk) !== strlen($chunk))) {
                    throw new RuntimeException('Échec pendant la compression de la sauvegarde SQL.');
                }
            }
        } finally {
            fclose($input);
            gzclose($output);
        }

        $remotePath = rtrim($remote, '/') . '/' . basename($gzipPath);
        $upload = runBackupCommand([
            $rclonePath,
            'copyto',
            '--log-level',
            'ERROR',
            $gzipPath,
            $remotePath,
        ]);
        if ($upload['exit_code'] !== 0) {
            throw new RuntimeException('L’envoi chiffré vers Google Drive a échoué : ' . trim($upload['stderr']));
        }

        $cleanup = runBackupCommand([
            $rclonePath,
            'delete',
            '--min-age',
            '30d',
            '--include',
            'database-*.sql.gz',
            '--log-level',
            'ERROR',
            $remote,
        ]);
        if ($cleanup['exit_code'] !== 0) {
            throw new RuntimeException('La sauvegarde a été envoyée, mais le nettoyage des anciennes sauvegardes a échoué : ' . trim($cleanup['stderr']));
        }

        backupLog('Sauvegarde chiffrée envoyée sur Google Drive : ' . basename($gzipPath));
    } finally {
        foreach ($temporaryFiles as $temporaryFile) {
            if (is_file($temporaryFile) && !unlink($temporaryFile)) {
                backupLog('Impossible de supprimer le fichier temporaire : ' . $temporaryFile, true);
            }
        }
    }
}

try {
    performDatabaseBackup();
} catch (Throwable $error) {
    try {
        backupLog('ÉCHEC : ' . $error->getMessage(), true);
    } catch (Throwable $logError) {
        fwrite(STDERR, 'ÉCHEC : ' . $error->getMessage() . PHP_EOL);
        fwrite(STDERR, 'Le journal n’a pas pu être écrit : ' . $logError->getMessage() . PHP_EOL);
    }
    exit(1);
}
