/// Arabic and English, with Arabic as the default.
///
/// Hand-written rather than generated because the set is small and fixed: no translator will
/// ever be handed an ARB file for a private app with one reader. A missing key falls back to
/// English and then to the key itself, which makes a gap loud instead of blank.
library;

import 'package:flutter/widgets.dart';

class Strings {
  const Strings(this.locale);

  final Locale locale;

  bool get isArabic => locale.languageCode == 'ar';

  static const LocalizationsDelegate<Strings> delegate = _StringsDelegate();

  static Strings of(BuildContext context) =>
      Localizations.of<Strings>(context, Strings) ?? const Strings(Locale('ar'));

  String call(String key, [Map<String, Object?>? args]) {
    final table = isArabic ? _ar : _en;
    var value = table[key] ?? _en[key] ?? key;
    if (args != null) {
      args.forEach((name, replacement) {
        value = value.replaceAll('{$name}', '$replacement');
      });
    }
    return value;
  }
}

class _StringsDelegate extends LocalizationsDelegate<Strings> {
  const _StringsDelegate();

  @override
  bool isSupported(Locale locale) => locale.languageCode == 'ar' || locale.languageCode == 'en';

  @override
  Future<Strings> load(Locale locale) async => Strings(locale);

  @override
  bool shouldReload(_StringsDelegate old) => false;
}

const Map<String, String> _en = {
  'app.name': 'Premier Dashboard',
  'app.retry': 'Try again',
  'app.cancel': 'Cancel',
  'app.save': 'Save',
  'app.close': 'Close',
  'app.signOut': 'Sign out',
  'app.all': 'All',
  'app.none': 'None',
  'app.search': 'Search',
  'app.loading': 'Loading…',
  'app.more': 'Load more',
  'app.of': 'of',
  'app.yes': 'Yes',
  'app.no': 'No',
  'app.settings': 'Settings',

  'nav.dashboard': 'Dashboard',
  'nav.sales': 'Sales',
  'nav.finance': 'Finance',
  'nav.inventory': 'Inventory',
  'nav.more': 'More',
  'nav.orders': 'Orders',
  'nav.customers': 'Customers',
  'nav.invoices': 'Invoices',
  'nav.products': 'Products',
  'nav.notifications': 'Alerts',

  'setup.title': 'Connect to your server',
  'setup.body':
      'Enter the address of your Premier Dashboard server. It is stored on this device only.',
  'setup.field': 'Server address',
  'setup.hint': 'https://dashboard.example.com',
  'setup.invalid': 'Enter a full https address.',
  'setup.connect': 'Connect',
  'setup.unreachable': 'That address did not answer. Check it and try again.',

  'auth.signIn': 'Sign in',
  'auth.email': 'Email',
  'auth.password': 'Password',
  'auth.twoFactor': 'Verification code',
  'auth.twoFactorBody': 'Enter the six-digit code from your authenticator app.',
  'auth.useRecovery': 'Use a recovery code instead',
  'auth.usePassword': 'Back to sign in',
  'auth.recoveryCode': 'Recovery code',
  'auth.verify': 'Verify',
  'auth.private':
      'This is a private system. Accounts are created by the owner; there is no registration.',
  'auth.failed': 'Those details were not accepted.',
  'auth.locked': 'Too many attempts. Try again shortly.',
  'auth.disabled': 'This account has been deactivated. Contact the administrator.',
  'auth.biometricPrompt': 'Unlock Premier Dashboard',
  'auth.biometricReason': 'Confirm it is you to open the dashboard.',
  'auth.unlock': 'Unlock',
  'auth.mustChange': 'Change your password',
  'auth.mustChangeBody':
      'Your password was set for you and has to be replaced before you can go further.',
  'auth.currentPassword': 'Current password',
  'auth.newPassword': 'New password',
  'auth.confirmPassword': 'Confirm new password',

  'filters.title': 'Filters',
  'filters.period': 'Period',
  'filters.companies': 'Companies',
  'filters.currency': 'Reporting currency',
  'filters.taxBasis': 'Tax basis',
  'filters.includingTax': 'Including tax',
  'filters.excludingTax': 'Excluding tax',
  'filters.allCompanies': 'All companies',
  'filters.nCompanies': '{n} companies',
  'filters.apply': 'Apply',

  'range.today': 'Today',
  'range.yesterday': 'Yesterday',
  'range.last_7_days': 'Last 7 days',
  'range.last_30_days': 'Last 30 days',
  'range.last_90_days': 'Last 90 days',
  'range.this_month': 'This month',
  'range.last_month': 'Last month',
  'range.this_quarter': 'This quarter',
  'range.this_year': 'This year',
  'range.last_year': 'Last year',
  'range.custom': 'Custom',

  'freshness.asOf': 'Updated {age}',
  'freshness.secondsAgo': '{n}s ago',
  'freshness.minutesAgo': '{n} min ago',
  'freshness.hoursAgo': '{n} h ago',
  'freshness.daysAgo': '{n} d ago',
  'freshness.demoTitle': 'Demo data',
  'freshness.demoBody':
      'These figures come from sample data, not from your Odoo. They are not your business.',
  'freshness.failingTitle': 'Sync is failing',
  'freshness.failingBody': 'The last sync did not finish. What you see is the last good copy, and it is not being updated.',
  'freshness.staleTitle': 'Data is older than expected',
  'freshness.staleBody': 'The figures were last refreshed {age}.',

  'metric.unavailable': 'Not available',
  'metric.unavailableBody': 'The backend could not work this figure out for the period you chose.',
  'metric.notConfigured': 'Not set up',
  'metric.noData': 'Nothing in this period',
  'metric.partial': 'Partial',
  'metric.partialBody': 'Some records could not be included.',
  'metric.previous': 'Previous',

  'dashboard.title': 'Dashboard',
  'dashboard.headline': 'Headline',
  'dashboard.position': 'Position',
  'dashboard.customers': 'Customers',
  'dashboard.target': 'Target',
  'dashboard.trend': 'Trend',
  'dashboard.greeting': 'Good morning',
  'dashboard.greetingEvening': 'Good evening',

  'kpi.confirmed_orders': 'Confirmed orders',
  'kpi.order_count': 'Orders',
  'kpi.average_order_value': 'Average order',
  'kpi.invoiced': 'Invoiced',
  'kpi.collected': 'Collected',
  'kpi.outstanding': 'Outstanding',
  'kpi.overdue': 'Overdue',
  'kpi.gross_margin': 'Gross margin',
  'kpi.gross_margin_percent': 'Margin %',
  'kpi.cash_position': 'Cash position',
  'kpi.stock_value': 'Stock value',
  'kpi.new': 'New',
  'kpi.returning': 'Returning',
  'kpi.total': 'Total',

  'target.achieved': 'Achieved',
  'target.remaining': 'Remaining',
  'target.pace': 'Pace',
  'target.aheadOfPace': '{n}% ahead of an even pace',
  'target.behindPace': '{n}% behind an even pace',
  'target.daysElapsed': '{done} of {total} days',
  'target.none': 'No target set for this period.',

  'sales.title': 'Sales',
  'sales.byCompany': 'By company',
  'sales.byBrand': 'By brand',
  'sales.byProduct': 'Top products',
  'sales.byCustomer': 'Top customers',

  'customers.title': 'Customers',
  'customers.empty': 'No customers traded in this period.',
  'customers.searchPlaceholder': 'Search by name, email, phone or tax number',
  'customers.scopeNote':
      'Customers that traded in the selected period. Widen the date range to see dormant ones.',
  'customers.ordersCount': '{count} orders',
  'customers.openBalance': 'Open balance',
  'customers.email': 'Email',
  'customers.phone': 'Phone',
  'customers.vat': 'Tax number',
  'customers.firstOrder': 'First order',
  'customers.lastOrder': 'Last order',
  'customers.lifetimeRevenue': 'Lifetime revenue',
  'customers.lifetimeOrders': 'Lifetime orders',
  'customers.periodRevenue': 'Revenue this period',
  'customers.periodInvoiced': 'Invoiced this period',
  'customers.periodCollected': 'Collected this period',
  'customers.aging': 'Open balance by age',
  'customers.aging.current': 'Not yet due',
  'customers.aging.overdue_1_30': '1-30 days',
  'customers.aging.overdue_31_60': '31-60 days',
  'customers.aging.overdue_61_90': '61-90 days',
  'customers.aging.overdue_90_plus': 'Over 90 days',
  'customers.recentOrders': 'Recent orders',
  'customers.recentInvoices': 'Recent invoices',
  'customers.recentPayments': 'Recent payments',
  'customers.noDocuments': 'Nothing recorded yet.',

  'finance.title': 'Finance',
  'finance.ageing': 'Receivables ageing',
  'finance.bucket': 'Bucket',
  'finance.amount': 'Amount',
  'finance.invoices': 'Invoices',

  'inventory.title': 'Inventory',
  'inventory.attention': 'Needs attention',
  'inventory.lowStock': 'Low stock',
  'inventory.outOfStock': 'Out of stock',
  'inventory.expiring': 'Expiring soon',
  'inventory.noThreshold': 'No threshold set',
  'inventory.noThresholdBody': '{n} products have no low-stock threshold, so they are not monitored. They are not reported as healthy.',
  'inventory.coverage': '{covered} of {total} products monitored',

  'orders.title': 'Orders',
  'orders.empty': 'No orders in this period.',
  'orders.lines': '{n} lines',
  'orders.state': 'State',

  'invoices.title': 'Invoices',
  'invoices.empty': 'No invoices in this period.',
  'invoices.residual': 'Outstanding',
  'invoices.due': 'Due {date}',
  'invoices.overdueBy': '{n} days overdue',

  'products.title': 'Products',
  'products.empty': 'No products.',
  'products.onHand': 'On hand',
  'products.sku': 'SKU',

  'stock.healthy': 'Healthy',
  'stock.low': 'Low',
  'stock.out': 'Out',
  'stock.not_configured': 'Unmonitored',

  'notifications.title': 'Alerts',
  'notifications.empty': 'Nothing to report.',
  'notifications.markRead': 'Mark all read',

  'settings.title': 'Settings',
  'settings.appearance': 'Appearance',
  'settings.theme': 'Theme',
  'settings.theme.system': 'Match the phone',
  'settings.theme.light': 'Light',
  'settings.theme.dark': 'Dark',
  'settings.language': 'Language',
  'settings.security': 'Security',
  'settings.biometric': 'Require Face ID or fingerprint',
  'settings.biometricBody': 'Ask for it each time the app is reopened.',
  'settings.server': 'Server',
  'settings.build': 'Build',
  'settings.account': 'Account',
  'settings.signOutAll': 'Sign out of every device',
  'settings.about': 'About',
  'settings.aboutBody': 'A private dashboard for the owner. Not a product, and not for sale.',

  'state.empty': 'Nothing here',
  'state.error': 'Something went wrong',
  'state.errorBody': 'The request did not finish. It may work on a second try.',
  'state.offline': 'No connection',
  'state.offlineBody':
      'The phone cannot reach the server. The figures below, if any, are the last ones loaded.',
  'state.forbidden': 'Not permitted',
  'state.forbiddenBody': 'Your account does not have access to this.',
  'settings.contract': 'API contract',
  'update.appTitle': 'Update required',
  'update.appBody':
      'This version of the app is older than the server and would show figures incorrectly. '
      'Install the current build to carry on.',
  'update.serverTitle': 'Server is behind',
  'update.serverBody':
      'This app is newer than the server it is pointed at. The server needs updating before '
      'the figures here can be trusted.',
  'update.versions': 'App {app} · Server {server}',
};

const Map<String, String> _ar = {
  'app.name': 'لوحة بريمير',
  'app.retry': 'إعادة المحاولة',
  'app.cancel': 'إلغاء',
  'app.save': 'حفظ',
  'app.close': 'إغلاق',
  'app.signOut': 'تسجيل الخروج',
  'app.all': 'الكل',
  'app.none': 'لا شيء',
  'app.search': 'بحث',
  'app.loading': 'جارٍ التحميل…',
  'app.more': 'عرض المزيد',
  'app.of': 'من',
  'app.yes': 'نعم',
  'app.no': 'لا',
  'app.settings': 'الإعدادات',

  'nav.dashboard': 'الرئيسية',
  'nav.sales': 'المبيعات',
  'nav.finance': 'المالية',
  'nav.inventory': 'المخزون',
  'nav.more': 'المزيد',
  'nav.orders': 'الطلبات',
  'nav.customers': 'العملاء',
  'nav.invoices': 'الفواتير',
  'nav.products': 'المنتجات',
  'nav.notifications': 'التنبيهات',

  'setup.title': 'الاتصال بالخادم',
  'setup.body': 'أدخل عنوان خادم لوحة بريمير. يُحفظ على هذا الجهاز فقط.',
  'setup.field': 'عنوان الخادم',
  'setup.hint': 'https://dashboard.example.com',
  'setup.invalid': 'أدخل عنوان https كاملاً.',
  'setup.connect': 'اتصال',
  'setup.unreachable': 'لم يستجب هذا العنوان. تحقّق منه وأعد المحاولة.',

  'auth.signIn': 'تسجيل الدخول',
  'auth.email': 'البريد الإلكتروني',
  'auth.password': 'كلمة المرور',
  'auth.twoFactor': 'رمز التحقق',
  'auth.twoFactorBody': 'أدخل الرمز المكوّن من ستة أرقام من تطبيق المصادقة.',
  'auth.useRecovery': 'استخدام رمز استرداد بدلاً من ذلك',
  'auth.usePassword': 'العودة لتسجيل الدخول',
  'auth.recoveryCode': 'رمز الاسترداد',
  'auth.verify': 'تحقّق',
  'auth.private': 'هذا نظام خاص. الحسابات يُنشئها المالك، ولا يوجد تسجيل جديد.',
  'auth.failed': 'لم تُقبل هذه البيانات.',
  'auth.locked': 'محاولات كثيرة. أعد المحاولة بعد قليل.',
  'auth.disabled': 'تم إيقاف هذا الحساب. تواصل مع المسؤول.',
  'auth.biometricPrompt': 'فتح لوحة بريمير',
  'auth.biometricReason': 'أكّد هويتك لفتح اللوحة.',
  'auth.unlock': 'فتح',
  'auth.mustChange': 'غيّر كلمة المرور',
  'auth.mustChangeBody': 'كلمة مرورك عُيّنت لك ولا بد من استبدالها قبل المتابعة.',
  'auth.currentPassword': 'كلمة المرور الحالية',
  'auth.newPassword': 'كلمة المرور الجديدة',
  'auth.confirmPassword': 'تأكيد كلمة المرور',

  'filters.title': 'عوامل التصفية',
  'filters.period': 'الفترة',
  'filters.companies': 'الشركات',
  'filters.currency': 'عملة التقارير',
  'filters.taxBasis': 'أساس الضريبة',
  'filters.includingTax': 'شامل الضريبة',
  'filters.excludingTax': 'غير شامل الضريبة',
  'filters.allCompanies': 'كل الشركات',
  'filters.nCompanies': '{n} شركات',
  'filters.apply': 'تطبيق',

  'range.today': 'اليوم',
  'range.yesterday': 'أمس',
  'range.last_7_days': 'آخر ٧ أيام',
  'range.last_30_days': 'آخر ٣٠ يوماً',
  'range.last_90_days': 'آخر ٩٠ يوماً',
  'range.this_month': 'هذا الشهر',
  'range.last_month': 'الشهر الماضي',
  'range.this_quarter': 'هذا الربع',
  'range.this_year': 'هذه السنة',
  'range.last_year': 'السنة الماضية',
  'range.custom': 'فترة مخصّصة',

  'freshness.asOf': 'آخر تحديث {age}',
  'freshness.secondsAgo': 'قبل {n} ثانية',
  'freshness.minutesAgo': 'قبل {n} دقيقة',
  'freshness.hoursAgo': 'قبل {n} ساعة',
  'freshness.daysAgo': 'قبل {n} يوم',
  'freshness.demoTitle': 'بيانات تجريبية',
  'freshness.demoBody': 'هذه الأرقام من بيانات عيّنة، لا من أودو. وهي ليست أرقام عملك.',
  'freshness.failingTitle': 'المزامنة متعثّرة',
  'freshness.failingBody': 'آخر مزامنة لم تكتمل. ما تراه هو آخر نسخة سليمة، ولا يجري تحديثها.',
  'freshness.staleTitle': 'البيانات أقدم من المتوقع',
  'freshness.staleBody': 'آخر تحديث للأرقام كان {age}.',

  'metric.unavailable': 'غير متاح',
  'metric.unavailableBody': 'تعذّر على النظام احتساب هذا الرقم للفترة المختارة.',
  'metric.notConfigured': 'غير مُعدّ',
  'metric.noData': 'لا شيء في هذه الفترة',
  'metric.partial': 'جزئي',
  'metric.partialBody': 'بعض السجلات لم تُحتسب.',
  'metric.previous': 'السابق',

  'dashboard.title': 'الرئيسية',
  'dashboard.headline': 'المؤشرات الرئيسية',
  'dashboard.position': 'المركز المالي',
  'dashboard.customers': 'العملاء',
  'dashboard.target': 'المستهدف',
  'dashboard.trend': 'المسار',
  'dashboard.greeting': 'صباح الخير',
  'dashboard.greetingEvening': 'مساء الخير',

  'kpi.confirmed_orders': 'الطلبات المؤكدة',
  'kpi.order_count': 'عدد الطلبات',
  'kpi.average_order_value': 'متوسط الطلب',
  'kpi.invoiced': 'المفوتر',
  'kpi.collected': 'المحصّل',
  'kpi.outstanding': 'المستحق',
  'kpi.overdue': 'المتأخر',
  'kpi.gross_margin': 'مجمل الربح',
  'kpi.gross_margin_percent': 'نسبة الربح',
  'kpi.cash_position': 'النقد',
  'kpi.stock_value': 'قيمة المخزون',
  'kpi.new': 'جدد',
  'kpi.returning': 'عائدون',
  'kpi.total': 'الإجمالي',

  'target.achieved': 'المحقّق',
  'target.remaining': 'المتبقي',
  'target.pace': 'الوتيرة',
  'target.aheadOfPace': '{n}% أعلى من الوتيرة المتساوية',
  'target.behindPace': '{n}% دون الوتيرة المتساوية',
  'target.daysElapsed': '{done} من {total} يوماً',
  'target.none': 'لا مستهدف لهذه الفترة.',

  'sales.title': 'المبيعات',
  'sales.byCompany': 'حسب الشركة',
  'sales.byBrand': 'حسب العلامة',
  'sales.byProduct': 'أعلى المنتجات',
  'sales.byCustomer': 'أعلى العملاء',

  'customers.title': 'العملاء',
  'customers.empty': 'لا يوجد عملاء تعاملوا خلال هذه الفترة.',
  'customers.searchPlaceholder': 'ابحث بالاسم أو البريد أو الهاتف أو الرقم الضريبي',
  'customers.scopeNote':
      'العملاء الذين تعاملوا خلال الفترة المحددة. وسّع نطاق التاريخ لعرض العملاء غير النشطين.',
  'customers.ordersCount': '{count} طلب',
  'customers.openBalance': 'الرصيد المستحق',
  'customers.email': 'البريد الإلكتروني',
  'customers.phone': 'الهاتف',
  'customers.vat': 'الرقم الضريبي',
  'customers.firstOrder': 'أول طلب',
  'customers.lastOrder': 'آخر طلب',
  'customers.lifetimeRevenue': 'إجمالي الإيرادات',
  'customers.lifetimeOrders': 'إجمالي الطلبات',
  'customers.periodRevenue': 'إيرادات الفترة',
  'customers.periodInvoiced': 'مبيعات الفترة المفوترة',
  'customers.periodCollected': 'المحصّل في الفترة',
  'customers.aging': 'أعمار الرصيد المستحق',
  'customers.aging.current': 'لم تستحق بعد',
  'customers.aging.overdue_1_30': '١–٣٠ يوماً',
  'customers.aging.overdue_31_60': '٣١–٦٠ يوماً',
  'customers.aging.overdue_61_90': '٦١–٩٠ يوماً',
  'customers.aging.overdue_90_plus': 'أكثر من ٩٠ يوماً',
  'customers.recentOrders': 'أحدث الطلبات',
  'customers.recentInvoices': 'أحدث الفواتير',
  'customers.recentPayments': 'أحدث المدفوعات',
  'customers.noDocuments': 'لا توجد حركات بعد.',

  'finance.title': 'المالية',
  'finance.ageing': 'أعمار الذمم',
  'finance.bucket': 'الفئة',
  'finance.amount': 'المبلغ',
  'finance.invoices': 'الفواتير',

  'inventory.title': 'المخزون',
  'inventory.attention': 'يحتاج انتباهاً',
  'inventory.lowStock': 'مخزون منخفض',
  'inventory.outOfStock': 'نفد المخزون',
  'inventory.expiring': 'قارب الانتهاء',
  'inventory.noThreshold': 'بلا حد أدنى',
  'inventory.noThresholdBody':
      '{n} منتجاً بلا حد أدنى للمخزون، فهي غير مراقَبة. ولا تُعرض على أنها سليمة.',
  'inventory.coverage': '{covered} من {total} منتجاً مراقَب',

  'orders.title': 'الطلبات',
  'orders.empty': 'لا طلبات في هذه الفترة.',
  'orders.lines': '{n} بنود',
  'orders.state': 'الحالة',

  'invoices.title': 'الفواتير',
  'invoices.empty': 'لا فواتير في هذه الفترة.',
  'invoices.residual': 'المستحق',
  'invoices.due': 'الاستحقاق {date}',
  'invoices.overdueBy': 'متأخرة {n} يوماً',

  'products.title': 'المنتجات',
  'products.empty': 'لا منتجات.',
  'products.onHand': 'المتوفر',
  'products.sku': 'الرمز',

  'stock.healthy': 'سليم',
  'stock.low': 'منخفض',
  'stock.out': 'نافد',
  'stock.not_configured': 'غير مراقَب',

  'notifications.title': 'التنبيهات',
  'notifications.empty': 'لا شيء يُذكر.',
  'notifications.markRead': 'تعليم الكل كمقروء',

  'settings.title': 'الإعدادات',
  'settings.appearance': 'المظهر',
  'settings.theme': 'السمة',
  'settings.theme.system': 'حسب الجهاز',
  'settings.theme.light': 'فاتح',
  'settings.theme.dark': 'داكن',
  'settings.language': 'اللغة',
  'settings.security': 'الأمان',
  'settings.biometric': 'طلب البصمة أو التعرّف على الوجه',
  'settings.biometricBody': 'يُطلب عند كل فتح للتطبيق.',
  'settings.server': 'الخادم',
  'settings.build': 'الإصدار',
  'settings.account': 'الحساب',
  'settings.signOutAll': 'تسجيل الخروج من كل الأجهزة',
  'settings.about': 'عن التطبيق',
  'settings.aboutBody': 'لوحة خاصة بالمالك. ليست منتجاً وليست للبيع.',

  'state.empty': 'لا شيء هنا',
  'state.error': 'حدث خطأ',
  'state.errorBody': 'لم يكتمل الطلب. قد ينجح عند إعادة المحاولة.',
  'state.offline': 'لا اتصال',
  'state.offlineBody':
      'لا يستطيع الجهاز الوصول إلى الخادم. ما يظهر أدناه، إن وُجد، هو آخر ما حُمّل.',
  'state.forbidden': 'غير مسموح',
  'state.forbiddenBody': 'حسابك لا يملك صلاحية الوصول إلى هذا.',
  'settings.contract': 'عقد الواجهة',
  'update.appTitle': 'مطلوب تحديث',
  'update.appBody':
      'هذه النسخة من التطبيق أقدم من الخادم وستعرض الأرقام بشكل غير صحيح. '
      'ثبّت النسخة الحالية للمتابعة.',
  'update.serverTitle': 'الخادم أقدم من التطبيق',
  'update.serverBody':
      'هذا التطبيق أحدث من الخادم المتصل به. يجب تحديث الخادم قبل الاعتماد على الأرقام هنا.',
  'update.versions': 'التطبيق {app} · الخادم {server}',
};
