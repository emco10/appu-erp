<?php

require_once __DIR__.'/currency.php';

/** Monthly totals including tax, using the same perimeter as Ventas por período. */
function app_home_sales(PDO $pdo, DateTimeImmutable $today): array
{
    $monthNames = [
        1 => 'Enero',
        2 => 'Febrero',
        3 => 'Marzo',
        4 => 'Abril',
        5 => 'Mayo',
        6 => 'Junio',
        7 => 'Julio',
        8 => 'Agosto',
        9 => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];
    $currentMonth = $today->modify('first day of this month');
    $startDate = $currentMonth->modify('-5 months');
    $endDate = $today->modify('+1 day');
    $months = [];

    for ($monthOffset = 0; $monthOffset < 6; $monthOffset++) {
        $month = $startDate->modify("+$monthOffset months");
        $months[$month->format('Y-m')] = [
            'label' => $monthNames[(int) $month->format('n')] . ' ' . $month->format('Y'),
            'sales' => [],
            'documents' => [],
            'credit_notes' => 0,
        ];
    }

    $currencySql=app_currency_sql('currency');
    $salesQuery = $pdo->prepare(
        "SELECT DATE_FORMAT(sales.date, '%Y-%m') AS month, sales.currency,
                SUM(sales.net_amount) AS net_amount,
                SUM(sales.document_count) AS document_count,
                SUM(sales.credit_note_count) AS credit_note_count
         FROM (
             SELECT date, {$currencySql} currency, total_net AS net_amount, 1 AS document_count, 0 AS credit_note_count
             FROM tbl_invoice
             WHERE status NOT IN (2,4) AND document_subtype<>'ADVANCE' AND date >= ? AND date < ?
             UNION ALL
             SELECT date, {$currencySql} currency, total_net AS net_amount, 1 AS document_count, 0 AS credit_note_count
             FROM tbl_receipt
             WHERE status NOT IN (2,4) AND date >= ? AND date < ?
             UNION ALL
             SELECT date, {$currencySql} currency, -total_net AS net_amount, 0 AS document_count, 1 AS credit_note_count
             FROM tbl_credit_note
             WHERE status NOT IN (2,4) AND date >= ? AND date < ?
               AND NOT EXISTS(SELECT 1 FROM tbl_invoice advance_invoice WHERE tbl_credit_note.referenced_doc_type_id=1 AND advance_invoice.id=tbl_credit_note.referenced_doc_id AND advance_invoice.document_subtype='ADVANCE')
         ) AS sales
         GROUP BY month, sales.currency
         ORDER BY month, sales.currency"
    );
    $salesQuery->execute([
        $startDate->format('Y-m-d'),
        $endDate->format('Y-m-d'),
        $startDate->format('Y-m-d'),
        $endDate->format('Y-m-d'),
        $startDate->format('Y-m-d'),
        $endDate->format('Y-m-d'),
    ]);

    $currencies = [];
    $hasSales = false;
    foreach ($salesQuery->fetchAll() as $sale) {
        $hasSales = true;
        $monthKey = $sale['month'];
        $currency = (string) $sale['currency'];
        if (!isset($months[$monthKey])) {
            continue;
        }

        $currencies[$currency] = $currency;
        $months[$monthKey]['sales'][$currency] = (float) $sale['net_amount'];
        $months[$monthKey]['documents'][$currency] = (int) $sale['document_count'];
        $months[$monthKey]['credit_notes'] += (int) $sale['credit_note_count'];
    }

    if ($currencies === []) {
        $currencies['PEN'] = 'PEN';
    }

    $currentKey = $currentMonth->format('Y-m');
    $currentSales = $months[$currentKey]['sales'];
    $currentDocuments = $months[$currentKey]['documents'];
    $currentCreditNotes = $months[$currentKey]['credit_notes'];
    $ticket=[];
    foreach ($currentDocuments as $currency=>$count) {
        if ($count>0) $ticket[$currency]=$currentSales[$currency]/$count;
    }
    $scale=[];
    foreach ($months as $month) {
        foreach ($month['sales'] as $currency=>$amount) {
            $scale[$currency]=max($scale[$currency]??0,abs($amount));
        }
    }
    return compact('months','currencies','hasSales','currentSales','currentDocuments','currentCreditNotes','ticket','scale');
}

/** Read only domains visible to this user. Missing domains never produce a zero card. */
function app_home_dashboard(PDO $pdo, DateTimeImmutable $today): array
{
    if (!app_can('dashboard.view') || !app_can('reports.view')) return [];
    $data=[];
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();
    try {
        if (app_can('finance.view')) {
            $receivableBalances = [];
            foreach ($pdo->query("SELECT currency, COALESCE(SUM(balance_amount),0) AS amount FROM tbl_accounts_receivable WHERE status IN ('Pendiente','Parcial') GROUP BY currency")->fetchAll() as $balance) {
                $currency=app_currency_code((string)$balance['currency']);$receivableBalances[$currency]=($receivableBalances[$currency]??0)+(float)$balance['amount'];
            }
            $payableBalances = [];
            foreach ($pdo->query("SELECT currency, COALESCE(SUM(balance_amount),0) AS amount FROM tbl_accounts_payable WHERE status IN ('Pendiente','Parcial') GROUP BY currency")->fetchAll() as $balance) {
                $currency=app_currency_code((string)$balance['currency']);$payableBalances[$currency]=($payableBalances[$currency]??0)+(float)$balance['amount'];
            }
            $overdueReceivable = (int) $pdo->query("SELECT COUNT(*) FROM tbl_accounts_receivable WHERE status IN ('Pendiente','Parcial') AND balance_amount > 0 AND due_date < CURDATE()")->fetchColumn();
            $overduePayable = (int) $pdo->query("SELECT COUNT(*) FROM tbl_accounts_payable WHERE status IN ('Pendiente','Parcial') AND balance_amount > 0 AND due_date < CURDATE()")->fetchColumn();
            $data['finance']=compact('receivableBalances','payableBalances','overdueReceivable','overduePayable');
        }
        if (app_can('inventory.view')) {
            $data['inventory_counts']=$pdo->query("SELECT
                (SELECT COUNT(*) FROM tbl_product_lot WHERE quantity - reserved_quantity > 0 AND expiration_date IS NOT NULL AND expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_lots,
                (SELECT COUNT(*) FROM tbl_product product LEFT JOIN (SELECT product_id, COALESCE(SUM(quantity - reserved_quantity),0) AS available_quantity FROM tbl_warehouse_stock GROUP BY product_id) stock ON stock.product_id = product.id WHERE product.active_status = 1 AND COALESCE(stock.available_quantity, product.stock_quantity) <= 5) AS low_stock,
                (SELECT COUNT(*) FROM tbl_warehouse WHERE active_status = 1) AS active_warehouses,
                (SELECT COUNT(*) FROM tbl_inventory_transfer WHERE status <> 'Anulada' AND transfer_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND transfer_date<=CURDATE()) AS monthly_transfers,
                (SELECT COUNT(*) FROM tbl_warehouse_stock s JOIN tbl_product p ON p.id=s.product_id JOIN tbl_warehouse w ON w.id=s.warehouse_id WHERE s.quantity=0) AS empty_positions")->fetch();
        }
        if (app_can('purchases.view')) {
            $data['purchases_counts']=$pdo->query("SELECT
                (SELECT COUNT(*) FROM tbl_purchase_request WHERE status IN ('Pendiente','Aprobada')) AS pending_purchase_requests,
                (SELECT COUNT(*) FROM tbl_purchase WHERE status IN ('Pendiente','Rechazado')) AS pending_purchases")->fetch();
        }
        if (app_can('sales.view')) {
            $data['sales']=app_home_sales($pdo,$today);
            $data['sales_counts']=$pdo->query("SELECT
                (SELECT COUNT(*) FROM tbl_sales_order WHERE status = 'Pendiente') AS pending_orders,
                (SELECT COUNT(*) FROM tbl_quotation quotation LEFT JOIN tbl_sales_order sales_order ON sales_order.quotation_id = quotation.id AND sales_order.status <> 'Anulada' WHERE quotation.status = 1 AND sales_order.id IS NULL) AS open_quotations")->fetch();
        }
        if (app_can('logistics.view')) {
            $data['logistics_counts']=$pdo->query("SELECT
                (SELECT COUNT(*) FROM tbl_remission_guide WHERE status = 'En transito') AS guides_transit")->fetch();
        }
        return $data;
    } finally {
        $pdo->rollBack();
    }
}
