$archivoConexion = '../../../../DatosConexion.txt'
$nombres = 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME_EMPRESAS', 'DB_NAME_GESTALO'
$valores = @{}
function SeleccionarIpv4Local {
    $interfaces = @(Get-NetAdapter -ErrorAction Stop | Where-Object { $_.Status -eq 'Up' } | Select-Object -ExpandProperty ifIndex)
    $direcciones = @(Get-NetIPAddress -AddressFamily IPv4 -ErrorAction Stop |
        Where-Object {
            $_.AddressState -eq 'Preferred' -and $_.InterfaceIndex -in $interfaces -and
            $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.IPAddress -ne '0.0.0.0'
        } | Sort-Object InterfaceAlias, IPAddress)
    if ($direcciones.Count -eq 0) {
        throw 'No se encontro una direccion IPv4 activa. Comprueba tu conexion de red.'
    }
    if ($direcciones.Count -eq 1) {
        Write-Host "IPv4 detectada: $($direcciones[0].IPAddress) ($($direcciones[0].InterfaceAlias))"
        return $direcciones[0].IPAddress
    }

    Write-Host 'Selecciona la IPv4 de la red que usaras:'
    for ($i = 0; $i -lt $direcciones.Count; $i++) {
        Write-Host "$($i + 1). $($direcciones[$i].IPAddress) - $($direcciones[$i].InterfaceAlias)"
    }
    $seleccion = Read-Host 'Numero de la opcion'
    $indice = 0
    if (-not [int]::TryParse($seleccion, [ref] $indice) -or $indice -lt 1 -or $indice -gt $direcciones.Count) {
        throw 'La opcion seleccionada no es valida.'
    }
    return $direcciones[$indice - 1].IPAddress
}
$direccion = SeleccionarIpv4Local
if (-not (Test-Path -LiteralPath $archivoConexion -PathType Leaf)) {
    throw "No se encuentra el archivo de conexion: $archivoConexion"
}
foreach ($linea in [System.IO.File]::ReadAllLines($archivoConexion)) {
    if ([string]::IsNullOrWhiteSpace($linea) -or $linea.TrimStart().StartsWith('#')) {
        continue
    }
    $separador = $linea.IndexOf('=')
    if ($separador -lt 1) {
        throw 'El archivo de conexion contiene una linea sin clave=valor.'
    }
    $nombre = $linea.Substring(0, $separador).Trim()
    if ($nombre -notin $nombres -or $valores.ContainsKey($nombre)) {
        throw 'El archivo de conexion contiene una clave desconocida o duplicada.'
    }
    $valores[$nombre] = $linea.Substring($separador + 1)
}
foreach ($nombre in $nombres) {
    if (-not $valores.ContainsKey($nombre) -or [string]::IsNullOrWhiteSpace($valores[$nombre])) {
        throw "Falta configurar $nombre en el archivo de conexion."
    }
}
$puerto = 0
if (-not [int]::TryParse($valores['DB_PORT'], [ref] $puerto) -or $puerto -lt 1 -or $puerto -gt 65535) {
    throw 'El puerto MySQL debe ser un numero entre 1 y 65535.'
}
$anteriores = @{}
foreach ($nombre in $nombres) {
    $anteriores[$nombre] = [Environment]::GetEnvironmentVariable($nombre, 'Process')
}
try {
    foreach ($nombre in $nombres) {
        [Environment]::SetEnvironmentVariable($nombre, $valores[$nombre], 'Process')
    }
    & (Join-Path $PSScriptRoot 'Complementos\iniciar-https.ps1') -Direccion $direccion
} finally {
    foreach ($nombre in $nombres) {
        [Environment]::SetEnvironmentVariable($nombre, $anteriores[$nombre], 'Process')
    }
    $valores.Clear()
}
