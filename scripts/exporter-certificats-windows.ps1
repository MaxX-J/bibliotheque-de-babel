# Exporte les autorités de certification racines de Windows dans un fichier PEM, pour que PHP
# (curl + OpenSSL) puisse vérifier les certificats HTTPS de l'annuaire et des pairs.
# Usage, depuis le dossier du projet :  powershell -ExecutionPolicy Bypass -File scripts\exporter-certificats-windows.ps1
# Puis dans .env :  BABEL_CERTIFICATS=storage/certificats-windows.pem

$sortie = Join-Path $PSScriptRoot '..\storage\certificats-windows.pem'
$vus = @{}
$lignes = New-Object System.Collections.Generic.List[string]

foreach ($magasin in 'Cert:\LocalMachine\Root', 'Cert:\CurrentUser\Root', 'Cert:\LocalMachine\CA') {
    foreach ($certificat in Get-ChildItem $magasin) {
        if ($vus.ContainsKey($certificat.Thumbprint)) { continue }
        $vus[$certificat.Thumbprint] = $true
        $base64 = [Convert]::ToBase64String($certificat.RawData, 'InsertLineBreaks')
        $lignes.Add('-----BEGIN CERTIFICATE-----')
        $lignes.Add($base64)
        $lignes.Add('-----END CERTIFICATE-----')
    }
}

[IO.File]::WriteAllLines([IO.Path]::GetFullPath($sortie), $lignes)
Write-Output "$($vus.Count) certificats exportés dans $([IO.Path]::GetFullPath($sortie))"
