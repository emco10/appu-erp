<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Remove only fixture history, never production data. */
function app_qa_cleanup_commitment(PDO $pdo, int $orderId): void
{
    if (!defined('DB') || !str_ends_with(DB,'_qa') || !in_array(strtolower(SERVER),['localhost','127.0.0.1','::1'],true)) {
        throw new RuntimeException('La limpieza solo se permite en una base QA local.');
    }
    $exists=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_sales_order_commitment_event'")->fetchColumn();
    if ($exists) $pdo->prepare('DELETE FROM tbl_sales_order_commitment_event WHERE sales_order_id=?')->execute([$orderId]);
}
