param([string]$Xampp = 'C:\xampp')

$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '..')).ProviderPath
$php = Join-Path $Xampp 'php\php.exe'
if (!(Test-Path -LiteralPath $php -PathType Leaf)) { throw 'XAMPP PHP is required for the Windows HTTP client and SQL postchecks.' }

function Invoke-NfDocker {
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Docker command failed: $($args[0]) (exit $LASTEXITCODE)." }
}

function Get-NfPublishedPort([string]$Container, [int]$Port) {
    $address = Invoke-NfDocker port $Container "$Port/tcp"
    if ($address -notmatch '^127\.0\.0\.1:(\d+)$') { throw 'Docker did not publish a loopback-only port.' }
    return [int]($address -replace '^127\.0\.0\.1:', '')
}

$temp = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
$tag = 'fitzone-system-' + [Guid]::NewGuid().ToString('N')
$directory = (New-Item -ItemType Directory -Path (Join-Path $temp $tag)).FullName
$source = "$tag-source"
$restore = "$tag-restore"
$web = "$tag-web"
$ownedContainers = @()
$ownedNetwork = $false
$marker = [Guid]::NewGuid().ToString('N')
$secrets = @{
    $source = [Guid]::NewGuid().ToString('N')
    $restore = [Guid]::NewGuid().ToString('N')
}
$settings = @{
    FITZONE_TEST_DOCKER = '1'; DB_HOST = '127.0.0.1'; DB_NAME = 'fitness_center'; DB_USER = 'root'
    DB_PORT = ''; DB_PASS = $secrets[$source]; MARIADB_ROOT_PASSWORD = ''; FITZONE_TEST_MARKER = $marker
}
$previous = @{}
foreach ($key in $settings.Keys) { $previous[$key] = [Environment]::GetEnvironmentVariable($key, 'Process') }

try {
    foreach ($key in $settings.Keys) { [Environment]::SetEnvironmentVariable($key, $settings[$key], 'Process') }
    Invoke-NfDocker network create $tag | Out-Null
    $ownedNetwork = $true
    $job = Join-Path $repo 'backend\jobs\backup-database.sh'
    foreach ($name in @($source, $restore)) {
        $env:MARIADB_ROOT_PASSWORD = $secrets[$name]
        $runDb = @('run','-d','--pull','never','--name',$name,'--network',$tag,'--publish','127.0.0.1::3306',
            '--env','MARIADB_ROOT_PASSWORD','--mount',"type=bind,source=$job,target=/opt/fitzone/backup-database.sh,readonly",
            'mariadb:11.4',"--datadir=/var/lib/mysql/$name")
        Invoke-NfDocker @runDb | Out-Null
        $ownedContainers += $name
    }
    $dbPort = Get-NfPublishedPort $source 3306
    $restorePort = Get-NfPublishedPort $restore 3306
    $env:DB_PORT = [string]$dbPort
    $env:DB_PASS = $secrets[$source]
    $body = @'
#!/bin/sh
set -eu
mkdir -p /tmp/nf-sessions
for port in 8101 8102 8103 8104 8105 8106 8107 8108 8109 8110; do
  php -d session.save_path=/tmp/nf-sessions -d auto_prepend_file=/opt/nf/prelude.php -S "0.0.0.0:$port" -t /var/www/html > "/opt/nf/http-$port.log" 2>&1 &
done
wait
'@
    $markerPhp = @'
<?php
header('X-FitZone-Test: ' . getenv('FITZONE_TEST_MARKER'));
header('X-FitZone-Request-Start: ' . sprintf('%.6F', $_SERVER['REQUEST_TIME_FLOAT']));
header('X-FitZone-Worker: ' . getmypid());
'@
    [IO.File]::WriteAllText((Join-Path $directory 'http.sh'), ($body.Replace([string][char]13, '') + [char]10), [Text.Encoding]::ASCII)
    [IO.File]::WriteAllText((Join-Path $directory 'prelude.php'), $markerPhp, [Text.Encoding]::ASCII)
    $runOptions = @('run','-d','--pull','never','--name',$web,'--network',$tag)
    foreach ($port in 8101..8110) { $runOptions += @('--publish', ('127.0.0.1::' + $port)) }
    $runOptions += @('--env','APP_ENV=local','--env','PAYMENT_DEMO_ENABLED=1','--env',"DB_HOST=$source",
        '--env','DB_PORT=3306','--env','DB_NAME=fitness_center','--env','DB_USER=root','--env','DB_PASS',
        '--env','FITZONE_TEST_MARKER','--env','SMTP_HOST=127.0.0.1','--env','SMTP_PORT=1',
        '--mount',"type=bind,source=$directory,target=/opt/nf",
        '--mount',"type=bind,source=$(Join-Path $repo 'backend'),target=/var/www/html/backend,readonly",
        '--mount',"type=bind,source=$(Join-Path $repo 'frontend'),target=/var/www/html/frontend,readonly",
        'fitzone-local-web','sh','/opt/nf/http.sh')
    Invoke-NfDocker @runOptions | Out-Null
    $ownedContainers += $web
    $ports = @(foreach ($port in 8101..8110) { Get-NfPublishedPort $web $port })
    $httpPhp = Invoke-NfDocker exec $web php -r 'echo PHP_VERSION;'
    foreach ($name in @($source, $restore)) {
        $ready = $false
        for ($i = 0; $i -lt 40; $i++) {
            $ErrorActionPreference = 'Continue'
            & docker exec $name sh -c 'MYSQL_PWD=$MARIADB_ROOT_PASSWORD mariadb --protocol=TCP -h127.0.0.1 -uroot --execute=SELECT\(1\)' 2>$null | Out-Null
            $ready = $LASTEXITCODE -eq 0
            $ErrorActionPreference = 'Stop'
            if ($ready) { break }
            Start-Sleep -Milliseconds 500
        }
        if (!$ready) {
            & docker logs --tail 12 $name
            throw 'The isolated Docker database did not answer the readiness query.'
        }
    }
    @{
        Port = $dbPort; Password = $secrets[$source]; Marker = $marker; HttpPort = $ports[0]; HttpPorts = $ports
        RestorePort = $restorePort; RestorePassword = $secrets[$restore]; HttpPhp = $httpPhp
    } | ConvertTo-Json -Compress | Set-Content -LiteralPath (Join-Path $directory 'connection.json') -Encoding ASCII
    & $php (Join-Path $PSScriptRoot 'test_nonfunctional.php') (Join-Path $directory 'connection.json')
    $testExit = $LASTEXITCODE
} finally {
    if ($ownedContainers.Count) { Invoke-NfDocker rm -f -v @ownedContainers | Out-Null }
    if ($ownedNetwork) { Invoke-NfDocker network rm $tag | Out-Null }
    foreach ($key in $previous.Keys) { [Environment]::SetEnvironmentVariable($key, $previous[$key], 'Process') }
    $resolved = [IO.Path]::GetFullPath((Resolve-Path -LiteralPath $directory).ProviderPath)
    if ([IO.Path]::GetDirectoryName($resolved) -ne $temp -or [IO.Path]::GetFileName($resolved) -ne $tag) {
        throw 'Unsafe temporary cleanup target.'
    }
    Remove-Item -LiteralPath $resolved -Recurse -ErrorAction Stop
    'Disposable Docker containers, volumes, network and temporary files cleaned up.'
}
exit $testExit
