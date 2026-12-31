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
        $backupDirectory = getenv('GOOGLE_DRIVE_BACKUP_DIRECTORY');
        if ($backupDirectory === false || trim($backupDirectory) === '') {
            throw new RuntimeException('Configurez GOOGLE_DRIVE_BACKUP_DIRECTORY avec le dossier Google Drive.');
        }
        if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
            throw new RuntimeException('Impossible de créer le dossier de sauvegarde Google Drive.');
        }
        if (!is_writable($backupDirectory)) {
            throw new RuntimeException('Le dossier de sauvegarde Google Drive n’est pas accessible en écriture.');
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

        $backupName = DB_NAME . '-' . date('Ymd-His') . '.sql';
        $outputPath = rtrim($backupDirectory, '\\/') . DIRECTORY_SEPARATOR . $backupName;
        $partialPath = $outputPath . '.partial';
        $temporaryFiles[] = $partialPath;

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
        ], $partialPath);
        if ($dump['exit_code'] !== 0) {
            throw new RuntimeException('mysqldump a échoué : ' . trim($dump['stderr']));
        }

        clearstatcache(true, $partialPath);
        $size = filesize($partialPath);
        if ($size === false || $size < 100) {
            throw new RuntimeException('La sauvegarde SQL est vide ou anormalement petite.');
        }
        if (file_exists($outputPath) || !rename($partialPath, $outputPath)) {
            throw new RuntimeException('Impossible de finaliser la sauvegarde sans écraser un fichier existant.');
        }

        $oldestKeptTime = time() - (30 * 24 * 60 * 60);
        $oldBackups = glob(rtrim($backupDirectory, '\\/') . DIRECTORY_SEPARATOR . DB_NAME . '-*.sql');
        foreach ($oldBackups ?: [] as $oldBackup) {
            if ($oldBackup !== $outputPath && filemtime($oldBackup) < $oldestKeptTime && !unlink($oldBackup)) {
                throw new RuntimeException('Impossible de supprimer une ancienne sauvegarde : ' . basename($oldBackup));
            }
        }

        backupLog('Sauvegarde SQL enregistrée dans Google Drive : ' . basename($outputPath) . ' (' . number_format($size) . ' octets).');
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
