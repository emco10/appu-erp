<?php

/** Optional additive capture: old installations can still create orders before migration. */
function app_sales_commitment_available(PDO $pdo): bool
{
    $query=$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sales_order_commitment_event'");
    return (bool)$query->fetchColumn();
}

/** Must run inside the order transaction; an insert failure rolls back the order too. */
function app_record_sales_commitment(PDO $pdo, int $orderId, string $date, int $userId, string $source, ?string $previousDate=null): void
{
    if (!$pdo->inTransaction()) throw new LogicException('El compromiso requiere la transacción de la orden.');
    if (!in_array($source,['DIRECT','QUOTATION','EDIT'],true)) throw new InvalidArgumentException('Origen de compromiso inválido.');
    if ($source==='EDIT' && $date===$previousDate) return;
    if (!app_sales_commitment_available($pdo)) return;
    $initial=$source!=='EDIT';
    $query=$pdo->prepare('INSERT INTO tbl_sales_order_commitment_event (sales_order_id,event_type,initial_marker,previous_date,promised_date,source,created_by) VALUES (?,?,?,?,?,?,?)');
    $query->execute([$orderId,$initial?'INITIAL':'CHANGE',$initial?1:null,$initial?null:$previousDate,$date,$source,$userId]);
}
