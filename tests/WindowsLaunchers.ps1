$ErrorActionPreference = 'Stop'
$project = (Resolve-Path "$PSScriptRoot/..").Path
$scratch = New-Item -ItemType Directory -Path (Join-Path ([IO.Path]::GetTempPath()) ([guid]::NewGuid()))
$originalPath = $env:Path
Push-Location $scratch.FullName
try {
    Set-Content php.cmd -Encoding ascii -Value '@echo off', 'echo %CD%', 'echo %*', 'exit /b 0'
    $env:Path = "$($scratch.FullName);$originalPath"
    foreach ($app in @(
        @{ Launcher = 'run-smart-mall.bat'; Directory = $project; Port = 8000 },
        @{ Launcher = 'run-map-service.bat'; Directory = "$project\map-service"; Port = 8100 }
    )) {
        $output = & (Join-Path $project $app.Launcher)
        $expected = "artisan serve --host=127.0.0.1 --port=$($app.Port) --tries=1"
        if ($LASTEXITCODE -ne 0 -or $output -notcontains $app.Directory -or $output -notcontains $expected) {
            throw "$($app.Launcher) selected the wrong directory or server options."
        }
        Write-Output "$($app.Launcher) passed"
    }
} finally {
    $env:Path = $originalPath
    Pop-Location
    Remove-Item -LiteralPath (Join-Path $scratch.FullName 'php.cmd')
    $scratch.Delete()
}
