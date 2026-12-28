@include('errors.layout', ['code' => 500, 'again' => true,
    'arabic' => ['حدث خلل في الخادم', 'ليس الخطأ منك، وقد سُجّل ما حدث. أعد المحاولة بعد قليل.'],
    'english' => ['Something went wrong on the server', 'It was not you, and what happened is written down. Try again in a moment.'],
])
