$ErrorActionPreference = 'Stop'
$specRoot = 'C:\laragon\www\mezclaspro'
$specFile = Join-Path $specRoot 'output\documentos\Expediente-tecnico-Prodifem\Descripcion-y-caracteristicas-requeridas-del-sistema-hospitalario.docx'
$specRender = Join-Path $specRoot 'tmp\especificacion_hospital\render'
New-Item -ItemType Directory -Force -Path $specRender | Out-Null
$specWord = $null
$specDocument = $null
try {
    $specWord = New-Object -ComObject Word.Application
    $specWord.Visible = $false
    $specWord.DisplayAlerts = 0
    $specDocument = $specWord.Documents.Open($specFile, $false, $true, $false)
    $specDocument.Repaginate()
    $specDocument.ExportAsFixedFormat((Join-Path $specRender 'especificacion.pdf'), 17)
    Write-Output ('Pages: ' + $specDocument.ComputeStatistics(2))
} finally {
    if ($null -ne $specDocument) {
        $specDocument.Close(0)
        [void][Runtime.InteropServices.Marshal]::ReleaseComObject($specDocument)
    }
    if ($null -ne $specWord) {
        $specWord.Quit()
        [void][Runtime.InteropServices.Marshal]::ReleaseComObject($specWord)
    }
}
