$ErrorActionPreference = 'Stop'
$scopeDocumentPath = 'C:\laragon\www\mezclaspro\output\documentos\Alcance-tecnico-operativo-PROMESA-Prodifem.docx'
$scopePdfPath = 'C:\laragon\www\mezclaspro\tmp\convocatoria\render\Alcance-tecnico-operativo-PROMESA-Prodifem.pdf'
New-Item -ItemType Directory -Force -Path (Split-Path -Parent $scopePdfPath) | Out-Null
$scopeWord = $null
$scopeDocument = $null
try {
    $scopeWord = New-Object -ComObject Word.Application
    $scopeWord.Visible = $false
    $scopeWord.DisplayAlerts = 0
    $scopeDocument = $scopeWord.Documents.Open($scopeDocumentPath, $false, $true, $false)
    $scopeDocument.Repaginate()
    $scopeDocument.ExportAsFixedFormat($scopePdfPath, 17)
    Write-Output ('Exported: ' + $scopePdfPath)
    Write-Output ('Pages: ' + $scopeDocument.ComputeStatistics(2))
} finally {
    if ($null -ne $scopeDocument) { $scopeDocument.Close(0); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($scopeDocument) }
    if ($null -ne $scopeWord) { $scopeWord.Quit(); [void][Runtime.InteropServices.Marshal]::ReleaseComObject($scopeWord) }
}
