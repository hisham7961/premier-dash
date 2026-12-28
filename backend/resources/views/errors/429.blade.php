@include('errors.layout', ['code' => 429, 'again' => true,
    'arabic' => ['محاولات كثيرة في وقت قصير', 'انتظر دقيقة ثم أعد المحاولة.'],
    'english' => ['Too many tries in a short time', 'Wait a minute, then try again.'],
])
