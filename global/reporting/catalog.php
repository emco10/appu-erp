<?php

function app_reporting_catalog(): array
{
    return [
        'R08' => [
            'title' => 'Disponibilidad por almacén',
            'group' => 'Inventario',
            'permission' => 'inventory.view',
            'purpose' => 'Consulta el saldo físico, reservado y disponible por artículo y almacén.',
            'source' => 'Existencias por almacén y maestro de artículos',
            'definition' => 'Disponible = físico − reservado. El corte corresponde a la consulta actual.',
            'version' => '1.0',
            'filters' => [
                'warehouse_id' => ['type' => 'warehouse', 'label' => 'Almacén', 'empty' => 'Todos'],
                'q' => ['type' => 'text', 'label' => 'SKU, nombre o marca'],
                'position' => ['type' => 'select', 'label' => 'Posiciones', 'empty' => 'Todas',
                    'options' => ['active' => 'Artículos activos', 'out_of_stock' => 'Sin stock', 'reserved' => 'Con reserva']],
                'product_id' => ['type' => 'id'],
            ],
            'sorts' => ['article' => 'Artículo', 'available' => 'Menor disponibilidad'],
            'table_title' => 'Existencias',
        ],
    ];
}

function app_reporting_can_view(array $report): bool
{
    return app_can('reports.view') && app_can($report['permission']);
}
