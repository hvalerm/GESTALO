$hostBD = Read-Host 'Servidor MySQL'
$puertoBD = Read-Host 'Puerto MySQL'
$usuarioBD = Read-Host 'Usuario MySQL'
$clave = Read-Host 'Contrasena MySQL' -AsSecureString
$direccion = Read-Host 'Direccion IPv4 local'

if ([string]::IsNullOrWhiteSpace($hostBD) -or [string]::IsNullOrWhiteSpace($usuarioBD) -or
    [string]::IsNullOrWhiteSpace($direccion) -or $clave.Length -eq 0) {
    throw 'El servidor, usuario, contrasena y direccion IPv4 son obligatorios.'
}
$puerto = 0
if (-not [int]::TryParse($puertoBD, [ref] $puerto) -or $puerto -lt 1 -or $puerto -gt 65535) {
    throw 'El puerto MySQL debe ser un numero entre 1 y 65535.'
}

$nombres = 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME_EMPRESAS', 'DB_NAME_GESTALO'
$anteriores = @{}
foreach ($nombre in $nombres) {
    $anteriores[$nombre] = [Environment]::GetEnvironmentVariable($nombre, 'Process')
}
try {
    $env:DB_HOST = $hostBD
    $env:DB_PORT = $puertoBD
    $env:DB_USER = $usuarioBD
    $env:DB_PASS = [System.Net.NetworkCredential]::new('', $clave).Password
    $env:DB_NAME_EMPRESAS = 'empresas'
    $env:DB_NAME_GESTALO = 'gestalo'
    & (Join-Path $PSScriptRoot 'Complementos\iniciar-https.ps1') -Direccion $direccion
} finally {
    foreach ($nombre in $nombres) {
        [Environment]::SetEnvironmentVariable($nombre, $anteriores[$nombre], 'Process')
    }
    $clave.Dispose()
}
