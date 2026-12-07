<#
.SYNOPSIS
    Copies the Smart Mall app's database between the shared Neon database and the local Docker PostgreSQL.

.DESCRIPTION
    Daily work uses the local database (DB_DATABASE in .env, normally ism_dev), which answers in about a
    millisecond; Neon in Singapore needs about 0.2 s for every query. Use this script to bring Neon's data
    down, or to publish the local data to Neon for the shared demonstration.

    Before it overwrites anything, the script saves the target to %USERPROFILE%\ism-db-backups. Neon runs
    PostgreSQL 18, so its side is handled with the postgres:18 Docker image; the local side uses the
    project's pgsql container (docker compose up -d). Run it from the repository root.

.EXAMPLE
    powershell -File tools/database/copy-database.ps1 -Direction NeonToLocal

.EXAMPLE
    powershell -File tools/database/copy-database.ps1 -Direction LocalToNeon
    (asks you to type OVERWRITE NEON first)
#>
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('NeonToLocal', 'LocalToNeon')]
    [string] $Direction
)

$ErrorActionPreference = 'Stop'

# Data goes through cmd's redirection, byte for byte: Windows PowerShell 5.1 would re-encode it in a pipeline
# and damage non-ASCII text such as the taka sign and Bangla names.
function Invoke-Cmd([string] $Command) {
    cmd /c $Command
}

function Read-EnvValue([string] $Name) {
    $line = Get-Content .env | Where-Object { $_ -match "^$Name=" } | Select-Object -First 1
    if (-not $line) { throw "$Name is not set in .env" }
    return ($line -replace "^$Name=", '').Trim('"')
}

if (-not (Test-Path .env) -or -not (Test-Path compose.yaml)) {
    throw 'Run this script from the repository root.'
}

$neonUrl = Read-EnvValue 'DATABASE_URL_UNPOOLED'
$localDatabase = Read-EnvValue 'DB_DATABASE'
$localUser = Read-EnvValue 'DB_USERNAME'
$stamp = Get-Date -Format 'yyyy-MM-dd_HHmmss'
$backups = Join-Path $env:USERPROFILE 'ism-db-backups'
New-Item -ItemType Directory -Force $backups | Out-Null

$neonDump = Join-Path $backups "neon-$stamp.sql"
$localDump = Join-Path $backups "local-$localDatabase-$stamp.sql"

Write-Host "Saving Neon to $neonDump"
Invoke-Cmd "docker run --rm postgres:18 pg_dump `"$neonUrl`" --no-owner --no-acl --clean --if-exists > `"$neonDump`"
if ($LASTEXITCODE -ne 0) { throw 'Reading Neon failed.' }

Write-Host "Saving local $localDatabase to $localDump"
Invoke-Cmd "docker compose exec -T pgsql pg_dump -U $localUser -d $localDatabase --no-owner --no-acl --clean --if-exists > `"$localDump`"
if ($LASTEXITCODE -ne 0) { throw "Reading the local database $localDatabase failed." }

if ($Direction -eq 'NeonToLocal') {
    Write-Host "Replacing local $localDatabase with Neon's data"
    Invoke-Cmd "docker compose exec -T pgsql psql -U $localUser -d $localDatabase -v ON_ERROR_STOP=1 -q < `"$neonDump`"
    if ($LASTEXITCODE -ne 0) { throw "Loading into $localDatabase failed. The earlier copy is $localDump." }
}
else {
    $answer = Read-Host 'This replaces everything in the shared Neon database with your local data. Type OVERWRITE NEON to continue'
    if ($answer -cne 'OVERWRITE NEON') { Write-Host 'Nothing changed.'; exit 1 }

    Write-Host "Replacing Neon with local $localDatabase"
    Invoke-Cmd "docker run --rm -i postgres:18 psql `"$neonUrl`" -v ON_ERROR_STOP=1 -q < `"$localDump`"
    if ($LASTEXITCODE -ne 0) { throw "Loading into Neon failed. Neon's earlier copy is $neonDump." }
}

Write-Host 'Done. Restart php artisan serve and php artisan queue:work.'
