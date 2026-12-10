$ErrorActionPreference = 'Stop'
$hospitalRoot = 'C:\laragon\www\mezclaspro'
$hospitalFile = Join-Path $hospitalRoot 'output\documentos\Expediente-tecnico-Prodifem\Propuesta-hospitalaria-PROMESA-Prodifem.docx'
$hospitalRender = Join-Path $hospitalRoot 'tmp\licitacion_hospital\render'
New-Item -ItemType Directory -Force -Path $hospitalRender | Out-Null
$hospitalWord = $null
$hospitalDocument = $null
try {
    $hospitalWord = New-Object -ComObject Word.Application
    $hospitalWord.Visible = $false
    $hospitalWord.DisplayAlerts = 0
    $hospitalDocument = $hospitalWord.Documents.Open($hospitalFile, $false, $true, $false)
    $hospitalDocument.Repaginate()
    $hospitalDocument.ExportAsFixedFormat((Join-Path $hospitalRender 'hospital.pdf'), 17)
    Write-Output ('Pages: ' + $hospitalDocument.ComputeStatistics(2))
} finally {
    if ($null -ne $hospitalDocument) {
        $hospitalDocument.Close(0)
        [void][Runtime.InteropServices.Marshal]::ReleaseComObject($hospitalDocument)
    }
    if ($null -ne $hospitalWord) {
        $hospitalWord.Quit()
        [void][Runtime.InteropServices.Marshal]::ReleaseComObject($hospitalWord)
    }
}
