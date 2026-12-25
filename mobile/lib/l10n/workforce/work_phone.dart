/// What only this app says about work and about the Chief of Staff, `workforce.phone.work.…` and `workforce.phone.chief.…`.
library;

const Map<String, String> workPhoneEn = {
  // Giving work asks one thing at a time.
  'workforce.phone.work.give.step': 'Question {n} of {of}',
  'workforce.phone.work.give.back': 'Back',
  'workforce.phone.work.give.find': 'Find somebody by name or title',
  'workforce.phone.work.give.needs': 'What this kind of work needs',
  'workforce.phone.work.give.when': 'By when, and how pressing',
  'workforce.phone.work.give.sum': 'What you are giving',

  // Closing asks once, and says what follows.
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
  'workforce.phone.work.asked': 'What was asked for, in full',
  'workforce.phone.work.changed':
      'It changed while you were writing. Here is how it stands now, and what you wrote is kept.',
};

const Map<String, String> workPhoneAr = {
  // Giving work asks one thing at a time.
  'workforce.phone.work.give.step': 'السؤال {n} من {of}',
  'workforce.phone.work.give.back': 'رجوع',
  'workforce.phone.work.give.find': 'ابحث بالاسم أو المسمى',
  'workforce.phone.work.give.needs': 'ما يحتاج إليه هذا النوع من العمل',
  'workforce.phone.work.give.when': 'الموعد ومدى الاستعجال',
  'workforce.phone.work.give.sum': 'العمل الذي تسنده',

  // Closing asks once, and says what follows.
  'workforce.phone.work.closeTitle': 'هل تريد إغلاق هذا العمل؟',
  'workforce.phone.work.closeBody': 'لا يُنتظر منه شيء بعد ذلك. ويبقى ما تم فيه وتبقى نتائجه.',
  'workforce.phone.work.finishBody':
      'ينتهي العمل بكلمتك وباسمك. وإذا كان له من يراجعه انتقل إليه أولًا.',
  'workforce.phone.work.reviewBody': 'بكلمتك هذه تقول إن النتيجة صحيحة، وينتهي العمل بها.',
  'workforce.phone.work.sendBack': 'إعادته',
  'workforce.phone.work.sendBackTitle': 'هل تريد إعادة هذا العمل؟',
  'workforce.phone.work.sendBackBody': 'يعود إلى من يتولاه ويبقى مفتوحًا، ولا يُعدّ منتهيًا.',
  'workforce.phone.work.reopenBody': 'يُستأنف العمل نفسه، ويبقى ما تم فيه حتى الآن.',

  // The parts of one piece of work, in the order they are asked for.
  'workforce.phone.work.asked': 'المطلوب كاملًا',
  'workforce.phone.work.changed': 'تغيّر العمل وأنت تكتب. هذه حاله الآن، وما كتبته محفوظ.',
};
