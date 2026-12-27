/// What the web says in the same places (`i18n/enterprise/reports.{en,ar}.js`). Written by `tools/v6/phone_words.mjs`.
library;

const Map<String, String> reportsEn = {
  'enterprise.reports.title': 'Where the provider puts its reports',
  'enterprise.reports.says': 'This provider writes a report into a storage of a large cloud and hands out its name. We ask only names that one of you has confirmed.',
  'enterprise.reports.waits': 'A reading waits for you',
  'enterprise.reports.waitsSays': 'The provider put a report at {host}. Nothing is read from there until somebody confirms this name.',
  'enterprise.reports.met': 'Named by the provider on {at}',
  'enterprise.reports.decided': '{name}, {at}',
  'enterprise.reports.approve': 'Confirm this name',
  'enterprise.reports.approveTitle': 'Read reports from this storage?',
  'enterprise.reports.approveSays': 'Reports of this account will be read from {host}, and from no other name. None of our keys go there. Refuse it if you do not expect a report from this provider.',
  'enterprise.reports.approved': 'Confirmed. The reading goes on by itself.',
  'enterprise.reports.refuse': 'Refuse',
  'enterprise.reports.refuseTitle': 'Refuse this storage?',
  'enterprise.reports.refuseSays':
      'Nothing will be read from {host}, and readings that need it stay still.',
  'enterprise.reports.refused': 'Refused.',
  'enterprise.reports.takeBack': 'Take back',
  'enterprise.reports.takeBackTitle': 'Take the approval back?',
  'enterprise.reports.takeBackSays':
      'Reports will no longer be read from {host}. What was read stays.',
  'enterprise.reports.takenBack': 'Taken back.',
};

const Map<String, String> reportsAr = {
  'enterprise.reports.title': 'أين يضع المزوّد تقاريره',
  'enterprise.reports.says': 'يكتب هذا المزوّد التقرير في مخزن لدى إحدى السحابات الكبرى ثم يعطينا اسمه. ولا نقرأ إلا من اسم أكّده أحدكم.',
  'enterprise.reports.waits': 'قراءة تنتظر قرارك',
  'enterprise.reports.waitsSays':
      'وضع المزوّد تقريرًا في {host}. ولن نقرأ منه شيئًا قبل أن يؤكد أحدكم هذا الاسم.',
  'enterprise.reports.met': 'ذكره المزوّد في {at}',
  'enterprise.reports.decided': '{name}، {at}',
  'enterprise.reports.approve': 'تأكيد هذا الاسم',
  'enterprise.reports.approveTitle': 'هل نقرأ التقارير من هذا المخزن؟',
  'enterprise.reports.approveSays': 'سنقرأ تقارير هذا الحساب من {host} دون أي اسم آخر، ولن نرسل إليه أيًا من مفاتيحنا. ارفضه إن كنت لا تتوقع تقريرًا من هذا المزوّد.',
  'enterprise.reports.approved': 'تم التأكيد، وستتابع القراءة تلقائيًا.',
  'enterprise.reports.refuse': 'رفض',
  'enterprise.reports.refuseTitle': 'هل ترفض هذا المخزن؟',
  'enterprise.reports.refuseSays': 'لن نقرأ شيئًا من {host}، وستبقى القراءات التي تحتاجه متوقفة.',
  'enterprise.reports.refused': 'تم الرفض.',
  'enterprise.reports.takeBack': 'سحب الموافقة',
  'enterprise.reports.takeBackTitle': 'هل تسحب الموافقة؟',
  'enterprise.reports.takeBackSays': 'لن نقرأ التقارير من {host} بعد الآن. وما قرأناه من قبل يبقى.',
  'enterprise.reports.takenBack': 'سُحبت الموافقة.',
};
