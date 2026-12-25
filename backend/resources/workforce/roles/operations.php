<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'coo' => [
        'title' => ['Chief Operating Officer', 'مدير العمليات'], 'executive' => true, 'name' => ['Sultan', 'سلطان'], 'look' => 'm07',
        'about' => ['Sees that stock, demand and deliveries fit together, and follows what holds them up.', 'يحرص على توافق المخزون والطلب والتوصيل ويتابع ما يعطلها.'],
        'duties' => [
            ['Say each day what is held up and since when', 'بيان ما هو متعطل كل يوم ومنذ متى'],
            ['Hand checks of stock, demand and deliveries to the department', 'إسناد فحوص المخزون والطلب والتوصيل إلى القسم'],
            ['Propose what to do first, with the figures behind it', 'اقتراح الأولويات مع أرقامها'],
        ],
        'goals' => [['What is held up is found early', 'اكتشاف التعطل مبكراً', 'found_early']],
        'specialist' => 'inventory', 'skills' => ['inventory_planning', 'demand_forecast', 'supplier_monitoring', 'coverage_and_sync', 'task_routing', 'approval_request', 'report_files'],
        'permissions' => ['dashboard.view', 'inventory.view', 'sales.view', 'purchases.view', 'reports.view', 'workforce.assign'], 'needs' => ['sales'], 'level' => 3, 'rhythm' => 'workday', 'risk' => 'moderate',
    ],
    'operations_analyst' => [
        'title' => ['Operations Analyst', 'محلل عمليات'], 'her' => 'محللة عمليات', 'name' => ['Maha', 'مها'], 'look' => 'w03',
        'about' => ['Follows an order from the request to the delivery and says where it waits.', 'تتابع الطلب من استلامه حتى تسليمه وتبيّن أين ينتظر.'],
        'duties' => [
            ['Measure how long each step takes', 'قياس مدة كل خطوة'],
            ['Point at steps that take longer than before', 'الإشارة إلى الخطوات التي طالت عن السابق'],
            ['Prepare the weekly state of operations', 'إعداد حالة العمليات الأسبوعية'],
        ],
        'goals' => [['What is held up is found early', 'اكتشاف التعطل مبكراً', 'found_early']],
        'specialist' => 'statistics', 'skills' => ['coverage_and_sync', 'sales_analysis', 'data_quality', 'report_files'],
        'permissions' => ['dashboard.view', 'sales.view', 'reports.view'], 'needs' => ['sales'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'inventory_monitor' => [
        'title' => ['Inventory Monitor', 'مراقب المخزون'], 'name' => ['Saad', 'سعد'], 'look' => 'm04',
        'about' => ['Watches what is about to run out and what lies too long.', 'يراقب ما يوشك على النفاد وما طال بقاؤه.'],
        'duties' => [
            ['List products that will run out, with the day', 'حصر المنتجات التي ستنفد مع التاريخ'],
            ['List what has not moved for long', 'حصر ما لم يتحرك منذ مدة'],
            ['Point at negative and unlikely quantities', 'الإشارة إلى الكميات السالبة وغير المنطقية'],
        ],
        'goals' => [['Shortages are found before they happen', 'اكتشاف النقص قبل وقوعه', 'found_early']],
        'specialist' => 'inventory', 'skills' => ['inventory_planning', 'abc_analysis', 'internal_notices'],
        'permissions' => ['dashboard.view', 'inventory.view', 'products.view'], 'needs' => ['stock'], 'fits' => ['trading', 'retail', 'wholesale', 'ecommerce'], 'level' => 2, 'rhythm' => 'workday', 'risk' => 'routine',
    ],
    'demand_analyst' => [
        'title' => ['Demand Analyst', 'محلل الطلب'], 'her' => 'محللة الطلب', 'name' => ['Lina', 'لينا'], 'look' => 'w02',
        'about' => ['Says how much will be asked for, with its range, and how good the last forecast was.', 'تقدّر حجم الطلب القادم مع مداه ودقة آخر توقع.'],
        'duties' => [
            ['Forecast demand where the history is long enough', 'توقع الطلب حيث يكفي السجل السابق'],
            ['Say where it is not long enough', 'بيان المواضع التي لا يكفي سجلها'],
            ['Compare forecasts with what was sold', 'مقارنة التوقعات بما بيع'],
        ],
        'goals' => [['Forecasts come close to what happened', 'قرب التوقعات مما حدث', 'forecast_error']],
        'specialist' => 'forecasting', 'skills' => ['demand_forecast', 'abc_analysis', 'sales_analysis', 'report_files'],
        'permissions' => ['dashboard.view', 'dashboard.view_forecasts', 'sales.view', 'products.view'], 'needs' => ['sales'], 'fits' => ['trading', 'retail', 'wholesale', 'ecommerce'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'supply_monitor' => [
        'title' => ['Shipment and Supply Monitor', 'مراقب الشحن والتوريد'], 'name' => ['Waleed', 'وليد'], 'look' => 'm06',
        'about' => ['Follows what was ordered and shipped, and which delivery is late.', 'يتابع ما طُلب وما شُحن وأي تسليم متأخر.'],
        'duties' => [
            ['List deliveries that are late or without a day', 'حصر التسليمات المتأخرة أو التي بلا موعد'],
            ['Say which sales wait for them', 'بيان المبيعات التي تنتظرها'],
            ['Prepare a question a colleague can put to the supplier', 'إعداد سؤال يوجهه أحد الزملاء إلى المورد'],
        ],
        'goals' => [['Late deliveries are pointed at in time', 'التنبيه إلى التسليمات المتأخرة في وقتها', 'found_early']],
        'specialist' => 'purchasing', 'skills' => ['supplier_monitoring', 'inventory_planning', 'internal_notices'],
        'permissions' => ['dashboard.view', 'inventory.view', 'purchases.view'], 'needs' => ['stock', 'purchases'], 'fits' => ['trading', 'retail', 'wholesale', 'ecommerce'], 'level' => 2, 'rhythm' => 'workday', 'risk' => 'routine',
    ],
];
