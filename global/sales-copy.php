<?php
require_once __DIR__.'/currency.php';

/** Commercial copies use saved customer and item snapshots, never product costs or internal notes. */
function app_sales_copy(PDO $pdo, string $type, int $id): array
{
    if (!in_array($type,['quotation','sales_order'],true)) throw new InvalidArgumentException();
    return app_commercial_copy($pdo,$type,$id);
}

function app_commercial_copy(PDO $pdo, string $type, int $id): array
{
    if ($id<1 || !in_array($type,['quotation','sales_order','purchase_order'],true)) throw new InvalidArgumentException();
    $purchase=$type==='purchase_order';
    $quote=$type==='quotation';
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();
    try {
        $query=$pdo->prepare($purchase
            ? "SELECT o.number,o.status,p.code AS ruc,p.business_name AS customer,
                COALESCE(NULLIF(o.provider_address,''),p.address) AS address,o.issue_date AS issued,o.delivery_date,
                o.payment_days,o.currency,0 AS discount_value,o.total_purchase AS total_sub,o.total_tax,o.total_net
                FROM tbl_order o JOIN tbl_provider p ON p.id=o.provider_id WHERE o.type=1 AND o.id=?"
            : ($quote
            ? 'SELECT number,status,ruc,name AS customer,address,shipping_address,date AS issued,delivery_date,
                payment_days,currency,discount_value,total_sub,total_tax,total_net FROM tbl_quotation WHERE id=?'
            : 'SELECT number,status,ruc,customer_name AS customer,address,shipping_address,issue_date AS issued,delivery_date,
                payment_days,currency,discount_value,total_sub,total_tax,total_net FROM tbl_sales_order WHERE id=?'));
        $query->execute([$id]);
        $doc=$query->fetch(PDO::FETCH_ASSOC);
        if (!$doc) throw new OutOfBoundsException();
        $query=$pdo->prepare($purchase
            ? "SELECT item_description AS item_name,'' AS item_description,item_quantity,item_unit_price,
                item_discount_rate,item_discounted_total AS amount FROM tbl_order_detail WHERE order_id=? ORDER BY id"
            : ($quote
            ? 'SELECT item_name,item_description,item_quantity,item_unit_price,item_discount_rate,item_discounted_total AS amount
                FROM tbl_quotation_detail WHERE quotation_id=? ORDER BY id'
            : 'SELECT item_name,item_description,item_quantity,item_unit_price,item_discount_rate,
                COALESCE(NULLIF(item_discounted_total,0),item_total) AS amount FROM tbl_sales_order_detail WHERE sales_order_id=? ORDER BY id'));
        $query->execute([$id]);
        $lines=$query->fetchAll(PDO::FETCH_ASSOC);
        $company=$pdo->query('SELECT legal_name,tax_id,address,email,phone FROM tbl_company_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$company || !trim((string)$company['legal_name']) || !trim((string)$company['tax_id']) || !$lines) {
            throw new DomainException('Faltan datos de la empresa o líneas del documento.');
        }
        $doc['purchase']=$purchase;
        $doc['label']=$purchase?'Orden de compra':($quote?'Oferta de ventas':'Orden de venta');
        $doc['state']=$quote?match((int)$doc['status']) {1=>'Vigente',2=>'Anulada',default=>'Consultar estado'}:$doc['status'];
        if ($purchase) {
            $doc['state']=match ($doc['status']) {
                'Pendiente'=>'Pendiente de aprobación','Rechazado'=>'Rechazada','Aprobado'=>'Aprobada',
                'Anulado'=>'Anulada','Atendido'=>'Atendida',default=>$doc['status']
            };
        }
        $doc['currency']=app_currency_code((string)$doc['currency']);
        if (!in_array($doc['currency'],['PEN','USD','EUR'],true)) throw new DomainException('Revisa la moneda del documento.');
        $subtotal=0;
        foreach ($lines as &$line) {
            if ($line['amount']===null || (float)$line['amount']===0.0) {
                $line['amount']=round($line['item_quantity']*$line['item_unit_price']*(1-$line['item_discount_rate']/100),2);
            }
            $subtotal+=$line['amount'];
        }
        unset($line);
        if (abs(round($subtotal,2)-$doc['total_sub'])>0.009 ||
            abs($doc['total_sub']+$doc['total_tax']-$doc['discount_value']-$doc['total_net'])>0.009) {
            throw new DomainException('El detalle y el total guardado no coinciden. Revisa el documento antes de compartirlo.');
        }
        $filename=($purchase?'Orden-compra-':($quote?'Oferta-':'Orden-')).preg_replace('/[^A-Za-z0-9_-]/','-',$doc['number']).'.pdf';
        return compact('doc','lines','company','filename');
    } finally {
        $pdo->rollBack();
    }
}
