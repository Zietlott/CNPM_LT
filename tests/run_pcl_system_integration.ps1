param([switch]$SkipBrowser, [switch]$ManualReview, [switch]$Regression, [switch]$TraceDeadlocks, [switch]$Nonfunctional, [string]$Xampp = 'C:\xampp')

$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '..')).ProviderPath
$php = Join-Path $Xampp 'php\php.exe'
$mysqlBin = Join-Path $Xampp 'mysql\bin'
$installer = Join-Path $mysqlBin 'mysql_install_db.exe'
$mysqld = Join-Path $mysqlBin 'mysqld.exe'
$mysql = Join-Path $mysqlBin 'mysql.exe'
$mysqladmin = Join-Path $mysqlBin 'mysqladmin.exe'
foreach ($tool in @($php, $installer, $mysqld, $mysql, $mysqladmin)) {
    if (!(Test-Path -LiteralPath $tool -PathType Leaf)) { throw "BLOCKED: missing $tool" }
}

function New-LoopbackPort {
    $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
    $listener.Start()
    try { return $listener.LocalEndpoint.Port } finally { $listener.Stop() }
}

$temp = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
$directory = Join-Path $temp ('fitzone-system-' + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $directory | Out-Null
$directory = [IO.Path]::GetFullPath((Resolve-Path -LiteralPath $directory).ProviderPath)
$data = Join-Path $directory 'data'
$descriptor = Join-Path $directory 'connection.json'
$sessions = (New-Item -ItemType Directory (Join-Path $directory 'sessions')).FullName
$dbPort = New-LoopbackPort
$httpPort = New-LoopbackPort
while ($httpPort -eq $dbPort) { $httpPort = New-LoopbackPort }
$password = [Guid]::NewGuid().ToString('N')
$marker = [Guid]::NewGuid().ToString('N')
$baseUrl = "http://127.0.0.1:$httpPort"
$phase = if ($TraceDeadlocks) { 'baseline-locks' } elseif ($Regression) { 'regression' } else { '' }
$dbProcess = $null
$httpProcess = $null
$extraHttp = @()
$restoreProcess = $null
$verified = $false
$mysqlArgs = @('--no-defaults', '--protocol=TCP', '--host=127.0.0.1', "--port=$dbPort", '--user=root')
$settings = @{
    DB_HOST = '127.0.0.1'; DB_PORT = [string]$dbPort; DB_NAME = 'fitness_center'; DB_USER = 'root'; DB_PASS = $password
    APP_ENV = 'local'; PAYMENT_DEMO_ENABLED = '1'; APP_URL = $baseUrl; FITZONE_TEST_MARKER = $marker
    SMTP_HOST = '127.0.0.1'; SMTP_PORT = '1'; MYSQL_PWD = $password; FITZONE_MANUAL_REVIEW = [string][int]$ManualReview.IsPresent
    FITZONE_TEST_PHASE = $phase
}
$previous = @{}
foreach ($name in $settings.Keys) { $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }

try {
    & $installer "--datadir=$data" "--port=$dbPort" "--password=$password"
    if ($LASTEXITCODE -ne 0) { throw 'BLOCKED: cannot initialize the disposable data directory.' }
    foreach ($name in $settings.Keys) { [Environment]::SetEnvironmentVariable($name, $settings[$name], 'Process') }

    $dbLog = Join-Path $directory 'mariadb.log'
    $dbProcess = Start-Process -FilePath $mysqld -ArgumentList @(
        '--no-defaults', ('--basedir="' + (Join-Path $Xampp 'mysql') + '"'), ('--datadir="' + $data + '"'),
        '--bind-address=127.0.0.1', '--skip-name-resolve', "--port=$dbPort", ('--log-error="' + $dbLog + '"'),
        '--innodb-use-native-aio=0', '--innodb-buffer-pool-load-at-startup=0',
        '--innodb-read-io-threads=1', '--innodb-write-io-threads=1', '--innodb-flush-method=normal'
    ) -WindowStyle Hidden -PassThru
    for ($i = 0; $i -lt 15; $i++) {
        Start-Sleep -Milliseconds 250
        $ErrorActionPreference = 'Continue'
        $reported = & $mysql @mysqlArgs --connect-timeout=1 --batch --raw --skip-column-names --execute='SELECT @@datadir' 2>$null
        $connectionExit = $LASTEXITCODE
        $ErrorActionPreference = 'Stop'
        if ($connectionExit -eq 0) {
            if ($reported.TrimEnd('\', '/') -ne $data) { throw 'BLOCKED: the server data directory differs from the disposable directory.' }
            $verified = $true
            break
        }
        if ($dbProcess.HasExited) { break }
    }
    if (!$verified) { Get-Content -LiteralPath $dbLog -Tail 12; throw 'BLOCKED: isolated MariaDB unavailable.' }

    $prelude = Join-Path $directory 'http-marker.php'
    @'
<?php
header('X-FitZone-Test: ' . getenv('FITZONE_TEST_MARKER'));
header('X-FitZone-Request-Start: ' . sprintf('%.6F', $_SERVER['REQUEST_TIME_FLOAT']));
header('X-FitZone-Worker: ' . getmypid());
'@ | Set-Content -LiteralPath $prelude -Encoding ASCII
    $testIni = Join-Path $directory 'php.ini'
    $xamppIni = Get-Content -LiteralPath (Join-Path $Xampp 'php\php.ini') -Raw
    $xamppIni + "`r`nsession.save_path = `"$($sessions.Replace('\', '/'))`"`r`nauto_prepend_file = `"$($prelude.Replace('\', '/'))`"`r`n" |
        Set-Content -LiteralPath $testIni -Encoding ASCII
    $httpProcess = Start-Process -FilePath $php -ArgumentList @(
        '-c', ('"' + $testIni + '"'),
        '-S', "127.0.0.1:$httpPort", '-t', ('"' + $repo + '"')
    ) -WindowStyle Hidden -PassThru -RedirectStandardError (Join-Path $directory 'http.log')
    @{ Port = $dbPort; Password = $password; Marker = $marker; HttpPort = $httpPort } |
        ConvertTo-Json -Compress | Set-Content -LiteralPath $descriptor -Encoding ASCII

    $chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
    $browserArg = ''
    if (!$SkipBrowser -and !$TraceDeadlocks -and (Test-Path -LiteralPath $chrome) -and (Get-Command node -ErrorAction SilentlyContinue)) {
        $browserArg = $chrome
    }

    if ($Nonfunctional) {
        $ports = @($httpPort)
        for ($i = 2; $i -le 10; $i++) {
            do { $workerPort = New-LoopbackPort } while ($ports -contains $workerPort -or $workerPort -eq $dbPort)
            $ports += $workerPort
            $extraHttp += Start-Process -FilePath $php -ArgumentList @(
                '-c', ('"' + $testIni + '"'), '-S', "127.0.0.1:$workerPort", '-t', ('"' + $repo + '"')
            ) -WindowStyle Hidden -PassThru -RedirectStandardError (Join-Path $directory "http-$i.log")
        }
        $restoreData = Join-Path $directory 'restore-data'
        do { $restorePort = New-LoopbackPort } while ($ports -contains $restorePort -or $restorePort -eq $dbPort)
        $restorePassword = [Guid]::NewGuid().ToString('N')
        & $installer "--datadir=$restoreData" "--port=$restorePort" "--password=$restorePassword"
        if ($LASTEXITCODE -ne 0) { throw 'BLOCKED: cannot initialize the separate restore data directory.' }
        $restoreProcess = Start-Process -FilePath $mysqld -ArgumentList @(
            '--no-defaults', ('--basedir="' + (Join-Path $Xampp 'mysql') + '"'), ('--datadir="' + $restoreData + '"'),
            '--bind-address=127.0.0.1', '--skip-name-resolve', "--port=$restorePort",
            ('--log-error="' + (Join-Path $directory 'restore.log') + '"'),
            '--innodb-use-native-aio=0', '--innodb-buffer-pool-load-at-startup=0',
            '--innodb-read-io-threads=1', '--innodb-write-io-threads=1', '--innodb-flush-method=normal'
        ) -WindowStyle Hidden -PassThru
        @{ Port = $dbPort; Password = $password; Marker = $marker; HttpPort = $httpPort; HttpPorts = $ports;
            RestorePort = $restorePort; RestorePassword = $restorePassword; MysqlBin = $mysqlBin } |
            ConvertTo-Json -Compress | Set-Content -LiteralPath $descriptor -Encoding ASCII
        & $php (Join-Path $PSScriptRoot 'test_nonfunctional.php') $descriptor
    } elseif ($browserArg) {
        & $php (Join-Path $PSScriptRoot 'test_pcl_system_integration.php') $descriptor 'run' $browserArg
    } else {
        & $php (Join-Path $PSScriptRoot 'test_pcl_system_integration.php') $descriptor
    }
    $testExit = $LASTEXITCODE
    if ($testExit -eq 2) {
        Get-Content -LiteralPath (Join-Path $directory 'http.log') -Tail 12
        Get-Content -LiteralPath $dbLog -Tail 12
    }
    if ($ManualReview -and $testExit -ne 2) {
        Read-Host "Temporary site $baseUrl/frontend/pages/auth/login.php is ready. Press Enter when manual checks are finished" | Out-Null
    }
} finally {
    foreach ($process in $extraHttp) { if (!$process.HasExited) { Stop-Process -InputObject $process } }
    if ($null -ne $httpProcess -and !$httpProcess.HasExited) { Stop-Process -InputObject $httpProcess }
    if ($null -ne $restoreProcess -and !$restoreProcess.HasExited) {
        $env:MYSQL_PWD = $restorePassword
        & $mysqladmin --no-defaults --protocol=TCP --host=127.0.0.1 "--port=$restorePort" --user=root --connect-timeout=2 shutdown
        Wait-Process -Id $restoreProcess.Id -Timeout 8 -ErrorAction SilentlyContinue
        if (!$restoreProcess.HasExited) { Stop-Process -InputObject $restoreProcess }
        $env:MYSQL_PWD = $password
    }
    if ($verified -and !$dbProcess.HasExited) {
        & $mysqladmin @mysqlArgs --connect-timeout=2 shutdown
        Wait-Process -Id $dbProcess.Id -Timeout 8 -ErrorAction SilentlyContinue
    }
    if ($null -ne $dbProcess -and !$dbProcess.HasExited) { Stop-Process -InputObject $dbProcess }
    foreach ($name in $previous.Keys) { [Environment]::SetEnvironmentVariable($name, $previous[$name], 'Process') }
    if ([IO.Path]::GetDirectoryName($directory) -ne $temp -or [IO.Path]::GetFileName($directory) -notmatch '^fitzone-system-[a-f0-9]{32}$') {
        throw 'Unsafe temporary cleanup target.'
    }
    Remove-Item -LiteralPath $directory -Recurse -ErrorAction Stop
    'Disposable PHP server, MariaDB and temporary files cleaned up.'
}
exit $testExit
