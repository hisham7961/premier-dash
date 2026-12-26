/// What the web says in the same places (`admin.audit.actions.enterprise` in `i18n/{en,ar}.js`). Written by `tools/v6/phone_words.mjs`.
library;

const Map<String, String> actsEn = {
  'admin.audit.actions.enterprise.files.brought': 'A file was brought',
  'admin.audit.actions.enterprise.files.read_anew': 'A file was read another way',
  'admin.audit.actions.enterprise.files.source_opened': 'A source for files was opened',
  'admin.audit.actions.enterprise.files.taken': 'A file was taken in',
  'admin.audit.actions.enterprise.files.undone': 'A file was taken back',
  'admin.audit.actions.enterprise.files.let_go': 'A file was let go',
  'admin.audit.actions.enterprise.files.shape_confirmed':
      'What the columns of a table mean was confirmed',
  'admin.audit.actions.enterprise.files.shape_ended':
      'What the columns of a table mean no longer holds',
  'admin.audit.actions.enterprise.facts.keeping_chosen': 'How long source data is kept was chosen',
  'admin.audit.actions.enterprise.facts.cleared': 'Source data past its time taken away',
  'admin.audit.actions.enterprise.facts.person_forgotten': 'Person forgotten in source data',
  'admin.audit.actions.enterprise.account.drafted': 'Account of a provider described',
  'admin.audit.actions.enterprise.account.changed': 'Account of a provider changed',
  'admin.audit.actions.enterprise.account.secret_given': 'Right to read an account given',
  'admin.audit.actions.enterprise.account.secret_taken_back': 'Right to read an account taken back',
  'admin.audit.actions.enterprise.account.looked_into': 'Account of a provider looked into',
  'admin.audit.actions.enterprise.account.right_ended': 'Right to read an account ended',
  'admin.audit.actions.enterprise.account.right_too_wide':
      'Account stopped, its right could change things',
  'admin.audit.actions.enterprise.source.given': 'Source given to a company',
  'admin.audit.actions.enterprise.source.given_back': 'Source taken back from a company',
  'admin.audit.actions.enterprise.host.asked': 'Server of our own named',
  'admin.audit.actions.enterprise.host.approved': 'Server of our own approved',
  'admin.audit.actions.enterprise.host.refused': 'Server of our own refused',
  'admin.audit.actions.enterprise.host.taken_back': 'Server of our own taken back',
  'admin.audit.actions.enterprise.center.turned_on': 'Connectivity center turned on',
  'admin.audit.actions.enterprise.center.turned_off': 'Connectivity center turned off',
  'admin.audit.actions.enterprise.company.turned_on': 'Connectivity center turned on for a company',
  'admin.audit.actions.enterprise.company.turned_off':
      'Connectivity center turned off for a company',
};

const Map<String, String> actsAr = {
  'admin.audit.actions.enterprise.files.brought': 'إحضار ملف',
  'admin.audit.actions.enterprise.files.read_anew': 'قراءة ملف بطريقة أخرى',
  'admin.audit.actions.enterprise.files.source_opened': 'فتح مصدر للملفات',
  'admin.audit.actions.enterprise.files.taken': 'إدخال ملف',
  'admin.audit.actions.enterprise.files.undone': 'التراجع عن ملف',
  'admin.audit.actions.enterprise.files.let_go': 'التخلي عن ملف',
  'admin.audit.actions.enterprise.files.shape_confirmed': 'تأكيد معنى أعمدة جدول',
  'admin.audit.actions.enterprise.files.shape_ended': 'إنهاء العمل بمعنى أعمدة جدول',
  'admin.audit.actions.enterprise.facts.keeping_chosen': 'تحديد مدة الاحتفاظ ببيانات المصادر',
  'admin.audit.actions.enterprise.facts.cleared': 'حذف بيانات مصادر انتهت مدتها',
  'admin.audit.actions.enterprise.facts.person_forgotten': 'محو أثر شخص من بيانات المصادر',
  'admin.audit.actions.enterprise.account.drafted': 'وصف حساب لدى مزود',
  'admin.audit.actions.enterprise.account.changed': 'تعديل حساب لدى مزود',
  'admin.audit.actions.enterprise.account.secret_given': 'منح صلاحية قراءة حساب',
  'admin.audit.actions.enterprise.account.secret_taken_back': 'سحب صلاحية قراءة حساب',
  'admin.audit.actions.enterprise.account.looked_into': 'البحث في حساب لدى مزود',
  'admin.audit.actions.enterprise.account.right_ended': 'انتهاء صلاحية قراءة حساب',
  'admin.audit.actions.enterprise.account.right_too_wide': 'إيقاف حساب لأن صلاحيته تسمح بالتغيير',
  'admin.audit.actions.enterprise.source.given': 'إسناد مصدر إلى شركة',
  'admin.audit.actions.enterprise.source.given_back': 'سحب مصدر من شركة',
  'admin.audit.actions.enterprise.host.asked': 'تسمية خادم خاص بنا',
  'admin.audit.actions.enterprise.host.approved': 'اعتماد خادم خاص بنا',
  'admin.audit.actions.enterprise.host.refused': 'رفض خادم خاص بنا',
  'admin.audit.actions.enterprise.host.taken_back': 'سحب خادم خاص بنا',
  'admin.audit.actions.enterprise.center.turned_on': 'شُغّل مركز التكاملات والذكاء التشغيلي',
  'admin.audit.actions.enterprise.center.turned_off': 'أُوقف مركز التكاملات والذكاء التشغيلي',
  'admin.audit.actions.enterprise.company.turned_on': 'شُغّل مركز التكاملات والذكاء التشغيلي لشركة',
  'admin.audit.actions.enterprise.company.turned_off':
      'أُوقف مركز التكاملات والذكاء التشغيلي عن شركة',
};
