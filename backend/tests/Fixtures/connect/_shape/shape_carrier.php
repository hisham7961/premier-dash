<?php

declare(strict_types=1);

/** An invented carrier: numbered pages whose number nobody tells, one further question for a parcel, a balance each day and a signature over the body. */
return [
    'key' => 'shape_carrier', 'version' => 1, 'names' => ['en' => 'Invented carrier', 'ar' => 'شركة شحن مُختلقة'],
    'area' => 'logistics',
    'api' => ['read_on' => '2026-12-26', 'documents' => ['parcels' => 'https://docs.shape-carrier.example/parcels']],
    'hosts' => ['api.shape-carrier.example'],
    'auth' => [
        'kind' => 'signed', 'by' => 'hmac', 'with' => ['key' => 'secret', 'over' => '{method}{path}{moment}', 'to' => 'X-Sign', 'moment_to' => 'X-Moment', 'as' => 'hex'], 'also' => ['X-Client' => '{secret:number}'],
        'secrets' => [['key' => 'number', 'names' => ['en' => 'Number', 'ar' => 'الرقم']], ['key' => 'secret', 'names' => ['en' => 'Secret', 'ar' => 'السر']]],
        'reads' => [], 'how' => ['en' => 'Ask the carrier for a key that reads.', 'ar' => 'اطلب من شركة الشحن مفتاحًا للقراءة.'],
    ],
    'probe' => ['path' => '/me', 'must' => ['id'], 'name' => 'name'],
    'sources' => ['kind' => 'carrier', 'one' => ['key' => 'id', 'name' => 'name', 'currency' => 'currency']],
    'limits' => ['every_ms' => 0],
    'errors' => ['body' => [['when' => 'ok', 'in' => [false], 'is' => 'error_inside', 'says' => 'code', 'words' => ['NO_KEY' => 'authority_ended']]]],
    'datasets' => [
        'parcels' => [
            'ask' => ['path' => '/parcels', 'query' => ['from' => '{since}', 'page' => '{page}', 'per_page' => '{size}'], 'size' => 2],
            'pages' => ['kind' => 'number', 'from' => 1, 'sorted_by' => ['sent', 'moment:Y-m-d H:i']],
            'rows' => 'parcels', 'by' => ['kind' => 'changed', 'as' => 'Y-m-d', 'overlap_minutes' => 60], 'zone' => 'Asia/Kuwait',
            'map' => [
                'key' => 'number', 'direction' => ['is' => 'out'], 'state' => ['status', 'one_of' => ['OUT' => 'out_for_delivery', 'OK' => 'delivered']], 'said_state' => 'status',
                'made_at' => ['sent', 'moment:Y-m-d H:i'], 'currency' => ['source'], 'cod_amount' => ['cod', 'money'], 'delivered_at' => ['@steps[0].at', 'moment:Y-m-d H:i'],
            ],
            'then' => ['steps' => ['path' => '/parcels/{key}/steps', 'rows' => 'steps', 'only_if' => 'moved']],
            'with' => ['parcel_events' => ['rows' => '@steps', 'map' => ['key' => ['join' => ['code', 'at']], 'at' => ['at', 'moment:Y-m-d H:i'], 'state' => ['code', 'one_of' => ['OUT' => 'out_for_delivery', 'OK' => 'delivered']], 'code' => 'code']]],
            'one' => ['path' => '/parcels/{key}', 'rows' => 'parcel'],
        ],
        'balances' => [
            'ask' => ['path' => '/balance', 'query' => ['on' => '{day}']],
            'pages' => ['kind' => 'days'], 'rows' => '', 'one_row' => true, 'must' => ['balance'], 'by' => ['kind' => 'day', 'as' => 'day', 'overlap_days' => 1], 'days' => ['back' => 30],
            'map' => ['key' => 'on', 'at' => ['on', 'moment:Y-m-d'], 'kind' => ['is' => 'pending'], 'currency' => ['source'], 'amount' => ['balance', 'money']],
        ],
    ],
    'costs' => null,
];
