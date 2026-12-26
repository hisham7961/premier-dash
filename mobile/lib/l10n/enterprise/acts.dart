/// What the web says in the same places (`admin.audit.actions.enterprise` in `i18n/{en,ar}.js`). Written by `tools/v6/phone_words.mjs`.
library;

const Map<String, String> actsEn = {
  'admin.audit.actions.enterprise.facts.keeping_chosen': 'How long source data is kept was chosen',
  'admin.audit.actions.enterprise.facts.cleared': 'Source data past its time taken away',
  'admin.audit.actions.enterprise.facts.person_forgotten': 'Person forgotten in source data',
  'admin.audit.actions.enterprise.center.turned_on': 'Connectivity center turned on',
  'admin.audit.actions.enterprise.center.turned_off': 'Connectivity center turned off',
  'admin.audit.actions.enterprise.company.turned_on': 'Connectivity center turned on for a company',
  'admin.audit.actions.enterprise.company.turned_off':
      'Connectivity center turned off for a company',
};

const Map<String, String> actsAr = {
  'admin.audit.actions.enterprise.facts.keeping_chosen': 'تحديد مدة الاحتفاظ ببيانات المصادر',
  'admin.audit.actions.enterprise.facts.cleared': 'حذف بيانات مصادر انتهت مدتها',
  'admin.audit.actions.enterprise.facts.person_forgotten': 'محو أثر شخص من بيانات المصادر',
  'admin.audit.actions.enterprise.center.turned_on': 'شُغّل مركز التكاملات والذكاء التشغيلي',
  'admin.audit.actions.enterprise.center.turned_off': 'أُوقف مركز التكاملات والذكاء التشغيلي',
  'admin.audit.actions.enterprise.company.turned_on': 'شُغّل مركز التكاملات والذكاء التشغيلي لشركة',
  'admin.audit.actions.enterprise.company.turned_off':
      'أُوقف مركز التكاملات والذكاء التشغيلي عن شركة',
};
