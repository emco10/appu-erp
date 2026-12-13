<?php

const APPU_REPORTING_QUALITY_VERSION = '1.0';

// Conservar las series de las reglas cuya población y comprobaciones no cambiaron.
function app_reporting_quality_rule_version(string $rule): string
{
    return in_array($rule, ['line_integrity','overapplied'], true) ? '1.1' : APPU_REPORTING_QUALITY_VERSION;
}

function app_reporting_quality_rules(): array
{
    return [
        'stock_total' => ['label' => 'Stock maestro y almacenes', 'permission' => 'inventory.view', 'severity' => 'Alta'],
        'negative_stock' => ['label' => 'Saldos fuera de rango', 'permission' => 'inventory.view', 'severity' => 'Alta'],
        'stock_ledger' => ['label' => 'Saldo físico y Kardex', 'permission' => 'inventory.view', 'severity' => 'Alta'],
        'movement_reference' => ['label' => 'Referencia de movimiento', 'permission' => 'inventory.view', 'severity' => 'Alta'],
        'duplicate_code' => ['label' => 'Códigos de artículo duplicados', 'permission' => 'inventory.view', 'severity' => 'Media'],
        'customer_required' => ['label' => 'Datos obligatorios de clientes', 'permission' => 'customers.view', 'severity' => 'Media'],
        'provider_required' => ['label' => 'Datos obligatorios de proveedores', 'permission' => 'providers.view', 'severity' => 'Media'],
        'line_integrity' => ['label' => 'Compatibilidad de aplicaciones', 'permission' => 'reports.view', 'severity' => 'Alta'],
        'overapplied' => ['label' => 'Cantidades aplicadas en exceso', 'permission' => 'reports.view', 'severity' => 'Alta'],
        'credit_currency' => ['label' => 'Moneda de notas de crédito', 'permission' => 'sales.view', 'severity' => 'Alta'],
        'stock_reversal' => ['label' => 'Reversiones de inventario', 'permission' => 'inventory.view', 'severity' => 'Alta'],
        'document_date' => ['label' => 'Fechas de documentos de inventario', 'permission' => 'inventory.view', 'severity' => 'Alta'],
    ];
}
