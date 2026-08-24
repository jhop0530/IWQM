param(
  [Parameter(Mandatory=$true)]
  [string]$WorkerUrl
)

$WorkerUrl = $WorkerUrl.Trim().TrimEnd('/')
if (-not $WorkerUrl.StartsWith('https://')) {
  Write-Error 'Worker URL must start with https://'
  exit 1
}

$root = $PSScriptRoot
$targets = @(
  (Join-Path $root 'htdocs\includes\config.php'),
  (Join-Path $root 'htdocs\esp32_node1_station_1\esp32_node1_station_1.ino'),
  (Join-Path $root 'htdocs\esp32_node2_station_2\esp32_node2_station_2.ino')
)

foreach ($file in $targets) {
  if (-not (Test-Path $file)) {
    Write-Error "Missing file: $file"
    exit 1
  }
  $content = [System.IO.File]::ReadAllText($file)
  $content = $content.Replace('https://iwqm-receiver.REPLACE_WITH_YOUR_WORKER_SUBDOMAIN.workers.dev', $WorkerUrl)
  $content = $content.Replace('https://iwqm-receiver.YOUR_SUBDOMAIN.workers.dev', $WorkerUrl)
  [System.IO.File]::WriteAllText($file, $content, (New-Object System.Text.UTF8Encoding($false)))
  Write-Host "Updated: $file"
}

Write-Host ''
Write-Host 'Worker URL configured successfully:' -ForegroundColor Green
Write-Host $WorkerUrl -ForegroundColor Green
Write-Host ''
Write-Host 'Next: upload htdocs to ByetHost and upload the updated ESP32 sketch.'
