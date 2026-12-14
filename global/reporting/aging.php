<?php
require_once __DIR__.'/../finance-payments.php';

/** R26/R27. The period selects issue dates. Only present balances can be reconciled. */
function app_reporting_aging(PDO $pdo, array $filters, bool $export, bool $receivable): array
{
    $cfg=app_finance_payment_config($receivable?'receivable':'payable');
    $header=$cfg['header_table'];$lines=$cfg['detail_table'];$accounts=$cfg['account_table'];
    $party=$cfg['party_column'];$account=$cfg['detail_account_column'];$payment=$cfg['detail_header_column'];
    $unit=app_report_currency_sql('a.currency');
    $paidUnit=app_report_currency_sql('p.currency');
    $where='a.issue_date BETWEEN ? AND ?';
    $params=[$filters['date_from'],$filters['date_to']];
    if ($filters['currency']!=='') { $where.=" AND {$unit}=?";$params[]=$filters['currency']; }
    $aging=match ($filters['aging']) {
        'current'=>'outstanding>0 AND days_late=0',
        'late'=>'outstanding>0 AND days_late>0',
        'settled'=>'outstanding=0',
        'review'=>'outstanding IS NULL',
        default=>'1=1',
    };
    $cte="WITH payments AS (
        SELECT p.id,p.status,p.payment_date,p.{$party} AS party,{$paidUnit} AS currency,
            MIN(x.applied_amount)>0 AND ABS(SUM(x.applied_amount)-p.total_amount)<0.005 AS reconciled
        FROM {$header} p JOIN {$lines} x ON x.{$payment}=p.id
        GROUP BY p.id,p.status,p.payment_date,p.{$party},p.currency,p.total_amount
    ), applied AS (
        SELECT d.{$account} AS account_id,
            SUM(CASE WHEN h.status='Registrado' THEN d.applied_amount ELSE 0 END) AS amount,
            SUM(h.status='Anulado') AS reversals,
            SUM(h.id IS NULL OR (h.status='Registrado' AND
                (h.party<>a.{$party} OR h.currency<>{$unit} OR COALESCE(h.reconciled,0)=0
                OR h.payment_date>CURDATE() OR h.payment_date<a.issue_date))) AS invalid
        FROM {$lines} d LEFT JOIN payments h ON h.id=d.{$payment}
        JOIN {$accounts} a ON a.id=d.{$account} GROUP BY d.{$account}
    ), assessed AS (
        SELECT a.id,a.document_number,a.issue_date,a.due_date,a.status,{$unit} AS currency,
            a.total_amount,COALESCE(x.amount,0) AS applied_amount,COALESCE(x.reversals,0) AS reversals,a.balance_amount,
            CASE WHEN a.status='Anulada' THEN 'Cuenta anulada'
                WHEN a.issue_date>CURDATE() OR a.due_date<a.issue_date OR a.due_date IS NULL THEN 'Revisar fechas'
                WHEN {$unit} NOT IN ('PEN','USD','EUR') THEN 'Moneda no reconocida'
                WHEN x.invalid>0 OR ABS(a.paid_amount-COALESCE(x.amount,0))>=0.005 THEN 'Aplicaciones sin conciliar'
                WHEN a.total_amount<0 OR a.balance_amount<0 OR ABS(a.total_amount-a.paid_amount-a.balance_amount)>=0.005
                    OR (a.status='Pagada')<>(a.balance_amount=0) OR (a.status='Pendiente' AND a.paid_amount<>0)
                    OR (a.status='Parcial' AND a.paid_amount<=0) THEN 'Saldo o estado inconsistente'
                ELSE 'Conciliada' END AS evidence
        FROM {$accounts} a LEFT JOIN applied x ON x.account_id=a.id WHERE {$where}
    ), verified AS (
        SELECT assessed.*,CASE WHEN evidence='Conciliada' THEN balance_amount END AS outstanding,
            CASE WHEN evidence='Conciliada' AND balance_amount>0 THEN GREATEST(0,DATEDIFF(CURDATE(),due_date)) END AS days_late
        FROM assessed
    ), detail AS (
        SELECT verified.*,CASE WHEN outstanding IS NULL THEN 'Excluida' WHEN outstanding=0 THEN 'Saldada'
            WHEN days_late=0 THEN 'Sin vencer' WHEN days_late<=30 THEN '1 a 30 días'
            WHEN days_late<=60 THEN '31 a 60 días' WHEN days_late<=90 THEN '61 a 90 días' ELSE 'Más de 90 días' END AS bucket
        FROM verified WHERE {$aging}
    )";
    return app_reporting_management_result($pdo,$filters,$export,$cte,$params,'due_date,id',[
        'id'=>'Cuenta (ID)','document_number'=>'Documento','issue_date'=>'Emisión','due_date'=>'Vencimiento','currency'=>'Moneda',
        'total_amount'=>'Obligación registrada','applied_amount'=>'Aplicado vigente','reversals'=>'Aplicaciones anuladas',
        'outstanding'=>'Saldo conciliado','days_late'=>'Días vencidos','bucket'=>'Antigüedad','evidence'=>'Control'
    ],['total_amount','applied_amount','reversals','outstanding','days_late'],[
        'El período selecciona la emisión de cuentas registradas. Se comprueba el saldo actual, sin reconstruir vencimientos o estados pasados.',
        'Solo se suman aplicaciones vigentes del mismo socio y moneda. Las anulaciones se cuentan por separado. Una diferencia excluye la cuenta del saldo conciliado.',
        'Se utiliza el importe de la obligación ya registrada. Las notas y anticipos no vinculados no se imputan. Se excluyen compromisos sin cuenta.'
    ],'outstanding',$receivable?'Saldo por cobrar conciliado':'Saldo por pagar conciliado');
}
