<#
.SYNOPSIS
    Copies a database between its shared Neon database and the local Docker PostgreSQL: the Smart Mall
    app's (-App Main, the default) or the map service's (-App MapService).

.DESCRIPTION
    Daily work uses the local database (DB_DATABASE in the app's .env: normally ism_dev for the Smart Mall
    app and ism_map for the map service), which answers in about a millisecond; Neon in Singapore needs
    about 0.2 s for every query. Neon stays the online copy. Use this script to bring Neon's data down, or
    to publish the local data to Neon for the shared demonstration.

    Each app has its own Neon database, read from DATABASE_URL_UNPOOLED in its own .env (.env for the
    Smart Mall app, map-service/.env for the map service). Before it overwrites anything, the script saves
    both sides to %USERPROFILE%\ism-db-backups. Neon runs PostgreSQL 18, so its side is handled with the
    postgres:18 Docker image; the local side uses the project's pgsql container (docker compose up -d).
    A missing local database is created. Run it from the repository root.

.EXAMPLE
    powershell -File tools/database/copy-database.ps1 -Direction NeonToLocal

.EXAMPLE
    powershell -File tools/database/copy-database.ps1 -App MapService -Direction LocalToNeon
    (asks you to type OVERWRITE NEON first)
#>
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('NeonToLocal', 'LocalToNeon')]
    [string] $Direction,

    [ValidateSet('Main', 'MapService')]
    [string] $App = 'Main'
)

$ErrorActionPreference = 'Stop'

# Data goes through cmd's redirection, byte for byte: Windows PowerShell 5.1 would re-encode it in a pipeline
# and damage non-ASCII text such as the taka sign and Bangla names.
function Invoke-Cmd([string] $Command) {
    cmd /c $Command
}

$envFile = if ($App -eq 'MapService') { 'map-service/.env' } else { '.env' }

function Read-EnvValue([string] $Name) {
    $line = Get-Content $envFile | Where-Object { $_ -match "^$Name=" } | Select-Object -First 1
    if (-not $line) { throw "$Name is not set in $envFile" }
    return ($line -replace "^$Name=", '').Trim().Trim('"')
}

if (-not (Test-Path $envFile) -or -not (Test-Path compose.yaml)) {
    throw "Run this script from the repository root ($envFile and compose.yaml are needed)."
}

$neonUrl = Read-EnvValue 'DATABASE_URL_UNPOOLED'
$localDatabase = Read-EnvValue 'DB_DATABASE'
$localUser = Read-EnvValue 'DB_USERNAME'
$prefix = if ($App -eq 'MapService') { 'map-' } else { '' }
$stamp = Get-Date -Format 'yyyy-MM-dd_HHmmss'
$backups = Join-Path $env:USERPROFILE 'ism-db-backups'
New-Item -ItemType Directory -Force $backups | Out-Null

$neonDump = Join-Path $backups "${prefix}neon-$stamp.sql"
$localDump = Join-Path $backups "${prefix}local-$localDatabase-$stamp.sql"

$exists = docker compose exec -T pgsql psql -U $localUser -d postgres -Atc "select 1 from pg_database where datname = '$localDatabase'"
if ($LASTEXITCODE -ne 0) { throw 'The local PostgreSQL container does not answer. Start it with docker compose up -d.' }
if ($exists -ne '1') {
    Write-Host "Creating the local database $localDatabase"
    docker compose exec -T pgsql createdb -U $localUser $localDatabase
    if ($LASTEXITCODE -ne 0) { throw "Creating the local database $localDatabase failed." }
}

Write-Host "Saving Neon ($App) to $neonDump"
Invoke-Cmd ('docker run --rm postgres:18 pg_dump "{0}" --no-owner --no-acl --clean --if-exists > "{1}"' -f $neonUrl, $neonDump)
if ($LASTEXITCODE -ne 0) { throw 'Reading Neon failed.' }

Write-Host "Saving local $localDatabase to $localDump"
Invoke-Cmd ('docker compose exec -T pgsql pg_dump -U {0} -d {1} --no-owner --no-acl --clean --if-exists > "{2}"' -f $localUser, $localDatabase, $localDump)
if ($LASTEXITCODE -ne 0) { throw "Reading the local database $localDatabase failed." }

if ($Direction -eq 'NeonToLocal') {
    Write-Host "Replacing local $localDatabase with Neon's data"
    Invoke-Cmd ('docker compose exec -T pgsql psql -U {0} -d {1} -v ON_ERROR_STOP=1 -q < "{2}"' -f $localUser, $localDatabase, $neonDump)
    if ($LASTEXITCODE -ne 0) { throw "Loading into $localDatabase failed. The earlier copy is $localDump." }
}
else {
    $answer = Read-Host "This replaces everything in the shared Neon database ($App) with your local data. Type OVERWRITE NEON to continue"
    if ($answer -cne 'OVERWRITE NEON') { Write-Host 'Nothing changed.'; exit 1 }

    Write-Host "Replacing Neon ($App) with local $localDatabase"
    Invoke-Cmd ('docker run --rm -i postgres:18 psql "{0}" -v ON_ERROR_STOP=1 -q < "{1}"' -f $neonUrl, $localDump)
    if ($LASTEXITCODE -ne 0) { throw "Loading into Neon failed. Neon's earlier copy is $neonDump." }
}

$where = if ($App -eq 'MapService') { 'in map-service' } else { 'in the project folder' }
Write-Host "Done. Restart php artisan serve (and php artisan queue:work) $where."
