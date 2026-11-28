<?php
declare(strict_types=1);

function app_company_settings(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM tbl_company_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
}
