$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$backupScript = Join-Path $projectRoot 'cron\backup_to_google_drive.php'
$phpPath = (Get-Command php.exe -ErrorAction Stop).Source
$taskName = 'SystemePaiement-GoogleDrive-Backup'
$currentUser = [Security.Principal.WindowsIdentity]::GetCurrent().Name

$action = New-ScheduledTaskAction `
    -Execute $phpPath `
    -Argument ('-f "{0}"' -f $backupScript) `
    -WorkingDirectory $projectRoot
$trigger = New-ScheduledTaskTrigger -Daily -At '11:00PM'
$principal = New-ScheduledTaskPrincipal `
    -UserId $currentUser `
    -LogonType Interactive `
    -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet `
    -StartWhenAvailable `
    -ExecutionTimeLimit (New-TimeSpan -Hours 2) `
    -MultipleInstances IgnoreNew

Register-ScheduledTask `
    -TaskName $taskName `
    -Action $action `
    -Trigger $trigger `
    -Principal $principal `
    -Settings $settings `
    -Description 'Sauvegarde MySQL chiffrée vers Google Drive' `
    -Force | Out-Null

Write-Host "Tâche quotidienne installée : $taskName (23:00, pour l’utilisateur $currentUser)."
Write-Host 'Le PC et la session Windows doivent être actifs à l’heure prévue.'
