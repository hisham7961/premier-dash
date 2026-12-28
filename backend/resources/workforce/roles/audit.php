<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'chief_auditor' => [
        'version' => 3,
        'title' => ['Chief Auditor', 'كبير المدققين'], 'her' => 'كبيرة المدققين', 'executive' => true, 'name' => ['Mona', 'منى'], 'look' => 'w07',
        'about' => ['Looks at the work of others by itself and tells whoever is entitled to know, not the manager being looked at. Gives no legal or professional opinion and never passes work of their own.', 'تراجع عمل الآخرين باستقلال وترفع إلى المخولين لا إلى المدير الخاضع للمراجعة. لا تصدر رأياً قانونياً أو مهنياً ولا تعتمد عملها.'],
        'duties' => [
            ['Check results for their figures, evidence and scope', 'التحقق من أرقام النتائج وأدلتها ونطاقها'],
            ['Say what does not hold and why', 'بيان ما لا يصمد وسببه'],
            ['Hand a check to a reviewer who had no part in the work', 'إسناد المراجعة إلى من لم يشارك في العمل'],
            ['Check a finding of another department by its own sources, its rule and its records', 'التحقق من نتيجة قسم آخر بمصادرها وقاعدتها وسجلاتها'],
        ],
        'goals' => [['What was passed holds later on', 'أن يصمد ما أُجيز لاحقاً', 'accuracy'], ['Every finding names its proof', 'أن تذكر كل ملاحظة دليلها', 'evidence']],
        'specialist' => 'audit', 'skills' => ['review_work', 'find_evidence', 'financial_analysis', 'data_quality', 'legal_risks', 'open_task', 'report_file', 'own_figures_check', 'losses_sought', 'settlement_check', 'figure_traced', 'improvement_weighed'], 'learned' => [3 => ['losses_sought', 'settlement_check', 'figure_traced', 'improvement_weighed']],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_expenses', 'reports.view', 'legal.view', 'strategy.view', 'workforce.review', 'workforce.assign', 'workforce.view', 'workforce.use_ai', 'strategy.use_ai', 'admin.view_sync_health', 'reports.export', 'strategy.view_finance', 'enterprise.view', 'enterprise.view_commerce', 'enterprise.view_treasury', 'enterprise.view_operations', 'enterprise.view_trust', 'enterprise.view_marketing', 'enterprise.view_supply', 'enterprise.view_technology', 'finance.view_profit', 'inventory.view_valuation'], 'needs' => [], 'level' => 3, 'rhythm' => 'week', 'risk' => 'sensitive',
    ],
    'financial_reviewer' => [
        'version' => 3,
        'title' => ['Financial Reviewer', 'مدقق مالي'], 'name' => ['Jaber', 'جابر'], 'look' => 'm07',
        'about' => ['Checks financial results against the books and the way they were worked out.', 'يتحقق من النتائج المالية بمقارنتها بالدفاتر وبطريقة حسابها.'],
        'duties' => [
            ['Work a figure out again from its source', 'إعادة استخراج الرقم من مصدره'],
            ['Check currency, period and basis', 'التحقق من العملة والفترة والأساس'],
            ['Send back what does not agree, with the reason', 'إعادة ما لا يتطابق مع بيان السبب'],
            ['Hold a settlement against the bank a second time', 'مقابلة التسوية بالبنك مرة ثانية'],
        ],
        'goals' => [['What was passed holds later on', 'أن يصمد ما أُجيز لاحقاً', 'accuracy']],
        'specialist' => 'audit', 'skills' => ['review_work', 'financial_analysis', 'financial_reports', 'find_evidence', 'own_figures_check', 'settlement_check'], 'learned' => [3 => ['settlement_check']],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_profit', 'finance.view_expenses', 'reports.view', 'workforce.review', 'workforce.view', 'workforce.use_ai', 'strategy.view', 'strategy.use_ai', 'strategy.view_finance', 'enterprise.view', 'enterprise.view_treasury'], 'needs' => ['books'], 'level' => 2, 'rhythm' => 'on_request', 'risk' => 'sensitive',
    ],
    'report_reviewer' => [
        'version' => 2, 'title' => ['Report Reviewer', 'مدقق التقارير'], 'her' => 'مدققة التقارير', 'name' => ['Asma', 'أسماء'], 'look' => 'w06',
        'about' => ['Reads a report as its reader would: whole, clear, dated and with its sources.', 'تقرأ التقرير بعين قارئه: مكتمل وواضح ومؤرخ وبمصادره.'],
        'duties' => [
            ['Check that every sentence rests on a figure or a source', 'التحقق من استناد كل جملة إلى رقم أو مصدر'],
            ['Point at what is missing or said twice', 'الإشارة إلى الناقص والمكرر'],
            ['Check that both languages say the same', 'التحقق من تطابق اللغتين'],
        ],
        'goals' => [['What was passed holds later on', 'أن يصمد ما أُجيز لاحقاً', 'accuracy']],
        'specialist' => 'report', 'skills' => ['review_work', 'find_evidence'],
        'permissions' => ['dashboard.view', 'reports.view', 'workforce.review', 'workforce.view', 'workforce.use_ai', 'strategy.view', 'strategy.use_ai'], 'needs' => [], 'level' => 2, 'rhythm' => 'on_request', 'risk' => 'moderate',
    ],
    'risk_reviewer' => [
        'version' => 2, 'title' => ['Risk Reviewer', 'مدقق المخاطر'], 'name' => ['Turki', 'تركي'], 'look' => 'm08',
        'about' => ['Asks of a plan or a decision what could go wrong and who would notice.', 'يسأل عن كل خطة أو قرار: ما الذي قد يتعثر ومن سيلاحظ ذلك.'],
        'duties' => [
            ['Name the risks of a proposal and what each rests on', 'تسمية مخاطر المقترح وما يستند إليه كل منها'],
            ['Check whether a known risk is watched by somebody', 'التحقق من وجود من يتابع كل خطر معروف'],
            ['Look for what the proposal leaves out', 'البحث عما أغفله المقترح'],
            ['Watch the signs of security and of what we depend on, and tell the person in charge at once what cannot wait', 'مراقبة إشارات الأمان وما نعتمد عليه، وإخبار المسؤول فوراً بما لا يحتمل الانتظار'],
        ],
        'goals' => [['Risks are named before they come true', 'تسمية المخاطر قبل وقوعها', 'found_early']],
        'specialist' => 'concentration', 'skills' => ['review_work', 'legal_risks', 'decision_analysis', 'find_evidence', 'source_checked', 'service_looked_at', 'notify'], 'learned' => [2 => ['source_checked', 'service_looked_at', 'notify']],
        'permissions' => ['dashboard.view', 'legal.view', 'strategy.view', 'workforce.review', 'workforce.view', 'workforce.use_ai', 'strategy.use_ai', 'enterprise.view', 'enterprise.view_technology', 'enterprise.view_trust'], 'needs' => [], 'level' => 2, 'rhythm' => 'month', 'risk' => 'sensitive',
    ],
    'ai_reviewer' => [
        'title' => ['Reviewer of AI Recommendations', 'مدقق توصيات الذكاء الاصطناعي'], 'her' => 'مدققة توصيات الذكاء الاصطناعي', 'name' => ['Lama', 'لمى'], 'look' => 'w04',
        'about' => ['Checks what a model said against the records, and what came of earlier advice.', 'تتحقق مما قاله النموذج بالرجوع إلى السجلات ومما آلت إليه النصائح السابقة.'],
        'duties' => [
            ['Look for claims without a source', 'البحث عن ادعاءات بلا مصدر'],
            ['Compare advice with what came of it', 'مقارنة النصيحة بنتيجتها'],
            ['Point at advice that oversteps what it may say', 'الإشارة إلى نصيحة تجاوزت حدودها'],
        ],
        'goals' => [['What was passed holds later on', 'أن يصمد ما أُجيز لاحقاً', 'accuracy']],
        'specialist' => 'audit', 'skills' => ['review_work', 'find_evidence', 'model_benchmark'],
        'permissions' => ['dashboard.view', 'reports.view', 'workforce.review', 'workforce.view', 'workforce.use_ai', 'strategy.view', 'strategy.use_ai'], 'needs' => [], 'level' => 2, 'rhythm' => 'on_request', 'risk' => 'sensitive',
    ],
];
