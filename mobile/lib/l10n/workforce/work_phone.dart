/// What only this app says about work and about the Chief of Staff, `workforce.phone.work.…` and `workforce.phone.chief.…`.
library;

const Map<String, String> workPhoneEn = {
  // Giving work is one page, and says over its button what follows.
  // The forms that go question by question count them here.
  'workforce.phone.work.give.step': 'Question {n} of {of}',
  'workforce.phone.work.give.back': 'Back',
  'workforce.phone.work.give.find': 'Find somebody by name or title',
  'workforce.phone.work.give.needs': 'What this kind of work needs',
  'workforce.phone.work.give.when': 'By when, and how pressing',
  'workforce.phone.work.give.goesTo': 'Goes to {name}, without a day',
  'workforce.phone.work.give.goesToBy': 'Goes to {name}, wanted by {day}',
  'workforce.phone.work.give.noDay': 'No day set',
  'workforce.phone.work.give.otherDay': 'Another day',
  'workforce.phone.work.give.clearDay': 'Take the day away',
  'workforce.phone.work.give.everybody': 'Everybody, by name',

  // Closing asks once, and says what follows.
  'workforce.phone.work.around.needs_children': 'It waits for these parts of it',
  'workforce.phone.work.around.parent_holds_up': 'Part of this work, which waits for it',
  'workforce.phone.work.closeTitle': 'Close this work?',
  'workforce.phone.work.closeBody':
      'Nothing more is expected of it. What was done and its results stay.',
  'workforce.phone.work.finishBody':
      'It ends by your word, in your name. Where somebody reviews it, it goes to them first.',
  'workforce.phone.work.reviewBody':
      'You say that it is right, and with that the work is finished.',
  'workforce.phone.work.sendBack': 'Send it back',
  'workforce.phone.work.sendBackTitle': 'Send this work back?',
  'workforce.phone.work.sendBackBody':
      'It goes back to whoever has it and is open again. It is not finished.',
  'workforce.phone.work.reopenBody':
      'It is taken up again as the same work. What was done so far stays.',

  // The parts of one piece of work, in the order they are asked for.
  'workforce.phone.work.board.alsoYours': 'Waits for you too',
  // The register of results, by their days.
  'workforce.phone.work.results.settled': 'Final',
  'workforce.phone.work.results.draft': 'Draft',
  'workforce.phone.work.results.refused': 'Refused or kept back',
  'workforce.phone.work.results.newestOne': 'The newest one',
  'workforce.phone.work.results.newest': 'The newest {n}',
  'workforce.phone.work.results.waits': 'Newest draft',
  'workforce.phone.work.results.read': 'Read it',
  'workforce.phone.work.asked': 'What was asked for, in full',
  'workforce.phone.chief.hatched': 'Hatched: a part left out',
  'workforce.phone.chief.restsOn': 'What it rests on',
  'workforce.phone.chief.restsOnSays':
      'What deserves attention, the figures and where they come from',
};

const Map<String, String> workPhoneAr = {
  // Giving work is one page, and says over its button what follows.
  // The forms that go question by question count them here.
  'workforce.phone.work.give.step': 'السؤال {n} من {of}',
  'workforce.phone.work.give.back': 'رجوع',
  'workforce.phone.work.give.find': 'ابحث بالاسم أو المسمى',
  'workforce.phone.work.give.needs': 'ما يحتاج إليه هذا النوع من العمل',
  'workforce.phone.work.give.when': 'الموعد ومدى الاستعجال',
  'workforce.phone.work.give.goesTo': 'يُسند إلى {name} بلا موعد',
  'workforce.phone.work.give.goesToBy': 'يُسند إلى {name} والموعد {day}',
  'workforce.phone.work.give.noDay': 'بلا موعد',
  'workforce.phone.work.give.otherDay': 'يوم آخر',
  'workforce.phone.work.give.clearDay': 'إزالة الموعد',
  'workforce.phone.work.give.everybody': 'الجميع بالأسماء',

  // Closing asks once, and says what follows.
  'workforce.phone.work.around.needs_children': 'ينتظر هذه الأجزاء منه',
  'workforce.phone.work.around.parent_holds_up': 'جزء من هذا العمل الذي ينتظره',
  'workforce.phone.work.closeTitle': 'هل تريد إغلاق هذا العمل؟',
  'workforce.phone.work.closeBody': 'لا يُنتظر منه شيء بعد ذلك. ويبقى ما تم فيه وتبقى نتائجه.',
  'workforce.phone.work.finishBody':
      'ينتهي العمل بكلمتك وباسمك. وإذا كان له من يراجعه انتقل إليه أولاً.',
  'workforce.phone.work.reviewBody': 'بكلمتك هذه تقول إن النتيجة صحيحة، وينتهي العمل بها.',
  'workforce.phone.work.sendBack': 'إعادته',
  'workforce.phone.work.sendBackTitle': 'هل تريد إعادة هذا العمل؟',
  'workforce.phone.work.sendBackBody': 'يعود إلى من يتولاه ويبقى مفتوحاً، ولا يُعدّ منتهياً.',
  'workforce.phone.work.reopenBody': 'يُستأنف العمل نفسه، ويبقى ما تم فيه حتى الآن.',

  // The parts of one piece of work, in the order they are asked for.
  'workforce.phone.work.board.alsoYours': 'بانتظارك أيضاً',
  'workforce.phone.work.results.settled': 'نهائية',
  'workforce.phone.work.results.draft': 'مسودة',
  'workforce.phone.work.results.refused': 'مرفوضة أو محجوزة',
  'workforce.phone.work.results.newestOne': 'الأحدث وحدها',
  'workforce.phone.work.results.newestTwo': 'الأحدث، نتيجتان',
  'workforce.phone.work.results.newestFew': 'أحدث {n} نتائج',
  'workforce.phone.work.results.newestMany': 'أحدث {n} نتيجة',
  'workforce.phone.work.results.newest': 'أحدث {n} نتيجة',
  'workforce.phone.work.results.waits': 'أحدث مسودة',
  'workforce.phone.work.results.read': 'قراءتها',
  'workforce.phone.work.asked': 'المطلوب كاملاً',
  'workforce.phone.chief.hatched': 'المخطط: جزء استُغني عنه',
  'workforce.phone.chief.restsOn': 'ما تستند إليه',
  'workforce.phone.chief.restsOnSays': 'ما يستحق الانتباه، والأرقام ومصادرها',
};
