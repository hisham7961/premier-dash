@include('errors.layout', ['code' => 503, 'again' => true,
    'arabic' => ['اللوحة متوقفة للصيانة', 'لم يُفقد شيء. ستعود بعد قليل، فأعد المحاولة بعد دقائق.'],
    'english' => ['The dashboard is down for maintenance', 'Nothing is lost. It will be back shortly, so try again in a few minutes.'],
])
