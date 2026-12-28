@include('errors.layout', ['code' => 403,
    'arabic' => ['هذا مغلق أمامك', 'العنوان صحيح، لكن فتحه غير مسموح من هنا. إن كنت بحاجة إليه فاطلبه من المالك.'],
    'english' => ['This is closed to you', 'The address is right, but it may not be opened from here. If you need it, ask the owner.'],
])
