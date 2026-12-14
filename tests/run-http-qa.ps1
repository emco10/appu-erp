param([switch]$RealSession,[switch]$IncidentBrowserOnly,[switch]$IncidentHttpOnly,[switch]$KpiHttpOnly,[switch]$SalesCycleHttpOnly,[switch]$PurchaseHttpOnly,[Alias('SalesNetOnly')][switch]$SalesNetHttpOnly,[switch]$MasterFlowsOnly,[switch]$DemandStockHttpOnly,[switch]$ReportingHttpOnly,[switch]$InventoryReportingOnly,[switch]$SalesReportingOnly)
$ErrorActionPreference = 'Stop'
if (@($RealSession,$IncidentBrowserOnly,$IncidentHttpOnly,$KpiHttpOnly,$SalesCycleHttpOnly,$PurchaseHttpOnly,$SalesNetHttpOnly,$MasterFlowsOnly,$DemandStockHttpOnly,$ReportingHttpOnly,$InventoryReportingOnly,$SalesReportingOnly).Where({$_}).Count -gt 1) { throw 'Los modos de prueba son excluyentes.' }
$root = Split-Path -Parent $PSScriptRoot
$php = 'C:\xampp\php\php.exe'
$port = if($RealSession){8769}else{8765}
$listener = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue
if ($listener) { throw "El puerto QA $port ya está ocupado; no se detendrá un proceso ajeno." }
$previousDb = $env:APPU_DB_NAME
$previousQa = $env:APPU_DOCUMENT_QA
$previousUrl = $env:APPU_QA_URL
$previousAuth = $env:APPU_QA_SESSION_AUTH
$server = $null
try {
    $env:APPU_DB_NAME = 'db_appu_qa'
    $env:APPU_DOCUMENT_QA = '1'
    $env:APPU_QA_SESSION_AUTH = if($RealSession){'1'}else{''}
    $env:APPU_QA_URL = "http://127.0.0.1:$port"
    $dbCheck = (& $php (Join-Path $PSScriptRoot 'qa-db-ready.php') | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or $dbCheck -ne 'QA_DATABASE_READY') { throw 'La base de datos QA no está disponible o no coincide.' }
    $server = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$port", 'tests/document-workbench.php') -WorkingDirectory $root -WindowStyle Hidden -PassThru
    $ready = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        Start-Sleep -Milliseconds 200
        if (Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue) { $ready = $true; break }
    }
    if (-not $ready) { throw 'El servidor HTTP QA no inició.' }
    $tests = if($env:APPU_COMMERCIAL_BROWSER_QA -eq '1' -and $ReportingHttpOnly){
        @('commercial-stock-http.php','reports-http.php','legacy-sales-http.php','reporting-http.php')
    }elseif($SalesReportingOnly){
        @('sales-fulfillment-http.php','delivery-receipt-http.php','reporting-sales-net-http.php','reporting-quotations-http.php',
          'reporting-sales-cycle-http.php','reporting-flow-http.php','reporting-orders-volume.php','reporting-http.php')
    }elseif($InventoryReportingOnly){
        @('reporting-http.php','reporting-kardex-http.php','reporting-counts-http.php','reporting-demand-stock-http.php',
          'reporting-flow-http.php','reporting-quality-http.php','reporting-kpi-quality-http.php','reporting-security-http.php')
    }elseif($MasterFlowsOnly){@('legacy-sales-http.php','purchase-process-http.php')}elseif($ReportingHttpOnly){@('reporting-http.php')}elseif($DemandStockHttpOnly){@('reporting-demand-stock-http.php')}elseif($SalesNetHttpOnly){@('reporting-sales-net-http.php')}elseif($PurchaseHttpOnly){@('purchase-process-http.php')}elseif($SalesCycleHttpOnly){@('reporting-sales-cycle-http.php')}elseif($KpiHttpOnly){@('reporting-kpi-http.php','reporting-kpi-quality-http.php','reporting-management.php','reporting-management-http.php','reporting-security-http.php')}elseif($IncidentBrowserOnly -or $IncidentHttpOnly){@()}elseif($RealSession){@('session-auth-http.php')}else{@('navigation-http.php','masters-navigation-http.php','product-master-http.php','sales-order-http.php','sales-fulfillment-http.php','legacy-sales-http.php','commercial-stock-http.php','delivery-receipt-http.php','purchase-goods-receipt-http.php','purchase-process-http.php','service-order-http.php','inventory-document-http.php','inventory-transfer-http.php','reports-http.php','inventory-valuation-http.php','reporting-http.php','reporting-security-http.php','reporting-sales-net-http.php','reporting-quotations-http.php','reporting-kardex-http.php','reporting-flow-http.php','reporting-quality-http.php','reporting-counts-http.php','demand-concurrency.php','reporting-demand-stock-http.php','reporting-orders-volume.php','reporting-kpi-http.php','reporting-kpi-quality-http.php','reporting-sales-cycle-http.php','finance-payment-http.php','management-http.php')}
    foreach ($test in $tests) {
        & $php (Join-Path $PSScriptRoot $test)
        if ($LASTEXITCODE -ne 0) { throw "Falló $test" }
    }
    if (!$RealSession -and !$IncidentBrowserOnly -and !$KpiHttpOnly -and !$SalesCycleHttpOnly -and !$PurchaseHttpOnly -and !$SalesNetHttpOnly -and !$MasterFlowsOnly -and !$DemandStockHttpOnly -and !$ReportingHttpOnly -and !$InventoryReportingOnly) {
        & $php (Join-Path $PSScriptRoot 'incident-http.php')
        if ($LASTEXITCODE -ne 0) { throw 'Falló incident-http.php' }
        & $php (Join-Path $PSScriptRoot 'reporting-incidents-http.php')
        if ($LASTEXITCODE -ne 0) { throw 'Falló reporting-incidents-http.php' }
    }
    if ($KpiHttpOnly -and $env:APPU_REPORT_MANAGEMENT_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'reporting-management.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión del informe gerencial.' }
    }
    if (!$RealSession -and $env:APPU_HOME_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'home.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión de Inicio.' }
    }
    if (!$RealSession -and $env:APPU_MANAGEMENT_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'management-layout.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Fallo la revision visual de Gestion.' }
    }
    if (!$RealSession -and $env:APPU_SALES_WORKSPACE_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'sales-workspace.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la homologación visual de Ventas.' }
    }
    if (!$RealSession -and $env:APPU_WORKSPACE_LAYOUT_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'workspace-layout.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión visual de los módulos.' }
    }
    if (!$RealSession -and $env:APPU_REPORTING_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'reporting.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión visual de reportería.' }
    }
    if (!$RealSession -and $env:APPU_SALES_CYCLE_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'sales-cycle.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión visual de solicitudes comerciales.' }
    }
    if (!$RealSession -and $env:APPU_RECEIPT_BROWSER_QA -eq '1') {
        & node (Join-Path $PSScriptRoot 'guide-receipts.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión visual de recepciones.' }
    }
    if (!$RealSession -and ($IncidentBrowserOnly -or $env:APPU_INCIDENT_BROWSER_QA -eq '1')) {
        & node (Join-Path $PSScriptRoot 'incidents.browser.cjs')
        if ($LASTEXITCODE -ne 0) { throw 'Falló la revisión visual de incidencias.' }
    }
    if ($SalesReportingOnly) { Write-Host 'PASS sales and logistics reporting HTTP QA' }
    elseif ($InventoryReportingOnly) { Write-Host 'PASS inventory reporting HTTP QA' }
    elseif ($ReportingHttpOnly) { Write-Host 'PASS reporting HTTP QA' }
    elseif ($DemandStockHttpOnly) { Write-Host 'PASS demand-stock HTTP QA' }
    elseif ($SalesNetHttpOnly) { Write-Host 'PASS sales net HTTP QA' }
    elseif ($PurchaseHttpOnly) { Write-Host 'PASS purchase HTTP QA' }
    elseif ($SalesCycleHttpOnly) { Write-Host 'PASS sales cycle HTTP QA' }
    elseif ($MasterFlowsOnly) { Write-Host 'PASS master and sales/purchase flows HTTP QA' }
    elseif ($KpiHttpOnly) { Write-Host 'PASS KPI HTTP QA' }
    elseif ($IncidentBrowserOnly) { Write-Host 'PASS incident browser QA' }
    elseif ($IncidentHttpOnly) { Write-Host 'PASS incident HTTP QA' }
    elseif ($RealSession) { Write-Host 'PASS real-session HTTP QA' }
    else { Write-Host 'PASS HTTP QA suite' }
}
finally {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force }
    $env:APPU_DB_NAME = $previousDb
    $env:APPU_DOCUMENT_QA = $previousQa
    $env:APPU_QA_URL = $previousUrl
    $env:APPU_QA_SESSION_AUTH = $previousAuth
}
