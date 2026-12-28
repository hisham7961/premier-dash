@include('errors.layout', ['code' => 404,
    'arabic' => ['لا يوجد شيء بهذا العنوان', 'قد يكون في العنوان خطأ، أو أن ما كان هنا لم يعد موجوداً.'],
    'english' => ['There is nothing at this address', 'It may be mistyped, or what was here is not here any more.'],
])
