param(
    [string]$PhpExe = '',
    [ValidateRange(1, 65535)]
    [int]$Porta = 8000,
    [ValidatePattern('^[a-zA-Z0-9_-]+$')]
    [string]$Ambiente = ''
)

$ErrorActionPreference = 'Stop'
$projectDir = Split-Path -Parent $PSScriptRoot

if (-not $PhpExe) {
    $PhpExe = 'php'
}

Push-Location -LiteralPath $projectDir
$previousAppEnv = $env:APP_ENV
try {
    $envFile = if ($Ambiente) { ".env.$Ambiente" } else { '.env' }
    if (-not (Test-Path -LiteralPath $envFile)) {
        throw "Falta o ficheiro $envFile com a configuração local."
    }
    $environmentArguments = @()
    if ($Ambiente) {
        $env:APP_ENV = $Ambiente
        $environmentArguments = @("--env=$Ambiente")
    } else {
        $localEnvironment = [regex]::Match((Get-Content -LiteralPath $envFile -Raw), '(?m)^APP_ENV\s*=\s*([A-Za-z0-9_-]+)\s*$')
        $env:APP_ENV = if ($localEnvironment.Success) { $localEnvironment.Groups[1].Value } else { 'local' }
    }
    if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) {
        throw 'Faltam as dependências PHP. Executa composer install com o PHP compatível com o composer.lock.'
    }

    & $PhpExe -f vendor/autoload.php
    if ($LASTEXITCODE -ne 0) { throw 'O PHP escolhido não consegue carregar as dependências.' }

    & $PhpExe artisan config:clear @environmentArguments
    if ($LASTEXITCODE -ne 0) { throw 'Não foi possível limpar a configuração.' }

    Write-Host "Aduaneiro: http://127.0.0.1:$Porta"
    Write-Host 'O APP_URL e os endereços registados na central devem usar o mesmo anfitrião e porta.'
    & $PhpExe artisan serve --host=127.0.0.1 "--port=$Porta" @environmentArguments
    if ($LASTEXITCODE -ne 0) { throw 'O servidor Laravel terminou com erro.' }
}
finally {
    $env:APP_ENV = $previousAppEnv
    Pop-Location
}
