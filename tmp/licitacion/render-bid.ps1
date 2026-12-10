$ErrorActionPreference = 'Stop'
$bidRoot = 'C:\laragon\www\mezclaspro'
$bidOutput = Join-Path $bidRoot 'output\documentos\Expediente-tecnico-Prodifem'
$bidRender = Join-Path $bidRoot 'tmp\licitacion\render'
New-Item -ItemType Directory -Force -Path $bidRender | Out-Null
$bidWord = $null
try {
    $bidWord = New-Object -ComObject Word.Application
    $bidWord.Visible = $false
    $bidWord.DisplayAlerts = 0
    foreach ($bidFile in Get-ChildItem -LiteralPath $bidOutput -Filter '*.docx') {
        $bidDocument = $null
        try {
            $bidDocument = $bidWord.Documents.Open($bidFile.FullName, $false, $true, $false)
            $bidDocument.Repaginate()
            $bidDocument.ExportAsFixedFormat((Join-Path $bidRender ($bidFile.BaseName + '.pdf')), 17)
            Write-Output ($bidFile.Name + ': ' + $bidDocument.ComputeStatistics(2) + ' pages')
        } finally {
            if ($null -ne $bidDocument) {
                $bidDocument.Close(0)
                [void][Runtime.InteropServices.Marshal]::ReleaseComObject($bidDocument)
            }
        }
    }
} finally {
    if ($null -ne $bidWord) {
        $bidWord.Quit()
        [void][Runtime.InteropServices.Marshal]::ReleaseComObject($bidWord)
    }
}
