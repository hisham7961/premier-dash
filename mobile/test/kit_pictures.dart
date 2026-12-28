/// Draws every part of `lib/ui/kit` with invented figures, for whoever wants to look at them side by side.
///
///   cd mobile && SHOT_DIR=/path flutter test --update-goldens test/kit_pictures.dart
///
/// Not named `*_test.dart`: it asserts nothing. What the parts have to hold is in `kit_test.dart`.
library;

import 'dart:io';

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';

import 'fonts.dart';
import 'kit_pages.dart';

final _directory = Platform.environment['SHOT_DIR'] ?? '${Directory.current.path}/test/shots';

const _net = Metric(state: MetricState.ok, raw: '74204.300', currency: 'KWD', decimals: 3);
const _guess = Metric(state: MetricState.estimated, raw: '9120.500', currency: 'KWD', decimals: 3);
const _none = Metric(state: MetricState.unavailable);

Decimal _d(num value) => Decimal.tryParse(value.toStringAsFixed(3))!;
const _money = Measure(currency: 'KWD', decimals: 3);

final _pages = <String, List<Widget> Function(bool ar)>{
  'drawn1': (ar) => [
    Tile(
      title: ar ? 'صافي الربح شهرًا بعد شهر' : 'Net profit month by month',
      child: Columns(
        [
          for (final (index, one) in const [
            163, 160, 210, 190, 192, 178, 135, 166, 215, 218, 245, 205, 230, 240, //
          ].indexed)
            Plot('${index + 1}', _d(one * 1000), whole: '2026-${index + 1}', isNotYet: index > 11),
        ],
        says: 'Net profit',
        measure: _money,
        guide: (ar ? 'الخطة' : 'Plan', _d(200000)),
      ),
    ),
    Tile(
      title: ar ? 'كل يوم' : 'Every day',
      child: Columns(
        [
          for (var day = 1; day <= 30; day++)
            Plot(
              '$day',
              day == 9 ? null : _d(((day * 7919) % 97 - (day % 11 == 0 ? 80 : 0)) * 210),
              whole: '$day',
            ),
        ],
        says: 'Daily',
        measure: _money,
        goodIsUp: true,
      ),
    ),
    Tile(
      title: ar ? 'يكفي النقد حتى 14 فبراير' : 'Cash lasts until 14 February',
      child: River(
        [
          for (var day = 1; day <= 40; day++)
            Day(
              '$day',
              _d(90000 - day * 1900 + ((day * 37) % 13) * 2200),
              isNotYet: day > 22,
              came: _d((day * 53) % 17 * 900),
              went: _d((day * 31) % 19 * 1000),
              low: day > 22 ? _d(90000 - day * 1900 - (day - 22) * 900) : null,
              high: day > 22 ? _d(90000 - day * 1900 + (day - 22) * 1500 + 24000) : null,
            ),
        ],
        says: 'Cash',
        measure: _money,
        names: (ar ? 'دخل' : 'In', ar ? 'خرج' : 'Out'),
        guide: (ar ? 'الحد الأدنى' : 'Least', _d(20000)),
      ),
    ),
  ],
  'drawn2': (ar) => [
    Tile(
      title: ar ? 'من الإيرادات إلى صافي الربح' : 'From revenue to net profit',
      child: Falls(
        [
          Fall(ar ? 'الإيرادات' : 'Revenue', _d(1744000), kind: FallKind.total),
          Fall(ar ? 'بلا تكلفة معروفة' : 'No known cost', _d(-258000), kind: FallKind.unknown),
          Fall(ar ? 'تكلفة المبيعات' : 'Cost of sales', _d(-935000)),
          Fall(ar ? 'مجمل الربح' : 'Gross profit', _d(551000), kind: FallKind.total),
          Fall(ar ? 'الرواتب' : 'Salaries', _d(-163000)),
          Fall(ar ? 'الإيجارات والمرافق' : 'Rent and utilities', _d(-47000)),
          Fall(ar ? 'التسويق' : 'Marketing', _d(-49600)),
          Fall(ar ? 'أخرى' : 'Other', _d(-56400)),
          Fall(ar ? 'صافي الربح' : 'Net profit', _d(235000), kind: FallKind.net),
        ],
        says: 'From revenue to net profit',
        measure: _money,
      ),
    ),
    Tile(
      title: ar ? 'المستحق لنا بعمره' : 'What is owed, by age',
      child: Parts(
        [
          (ar ? 'لم يحن' : 'Not due', _d(82000), null),
          (ar ? 'حتى 30 يومًا' : 'Up to 30 days', _d(41000), null),
          (ar ? '31 إلى 60' : '31 to 60', _d(18000), null),
          (ar ? 'أكثر من 60' : 'Over 60', _d(9400), const Color(0xFFEC8A60)),
        ],
        says: 'Ages',
        measure: _money,
      ),
    ),
  ],
  'drawn3': (ar) => [
    Tile(
      title: ar ? 'الشركات أمام خطتها' : 'The companies against their plan',
      child: Bars([
        Bar(ar ? 'خط الأرز' : 'Cedarline', _d(221000), goal: _d(216000), onTap: () {}),
        Bar('Dana Trading W.L.L.', _d(27500), goal: _d(43600), onTap: () {}),
        Bar(ar ? 'مرسى' : 'Marsa', null, goal: _d(12000)),
      ], measure: _money),
    ),
    Tile(
      title: ar ? 'قد يبلغ الربع' : 'The quarter may reach',
      child: Reach(
        low: _d(610000),
        high: _d(742000),
        likely: _d(688000),
        now: (ar ? 'اليوم' : 'Today', _d(420000)),
      ),
    ),
    Tile(
      title: ar ? 'الجودة' : 'Quality',
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Gauge(
            value: 92,
            written: '92%',
            goal: 90,
            name: ar ? 'التدقيق' : 'Audit',
            goalSays: ar ? 'الهدف 90%' : 'Goal 90%',
            wide: 100,
          ),
          Gauge(
            value: 71,
            written: '71%',
            goal: 85,
            name: ar ? 'المبيعات' : 'Sales',
            goalSays: ar ? 'الهدف 85%' : 'Goal 85%',
            wide: 100,
          ),
          Gauge(
            value: null,
            written: '—',
            goal: 85,
            name: ar ? 'لم يُقَس' : 'Not measured',
            wide: 100,
          ),
        ],
      ),
    ),
    Tile(
      title: ar ? 'أُنجز 31 من 48' : '31 of 48 done',
      child: const Dots(done: 31, isUnderWay: 6, of: 48, says: '31 of 48'),
    ),
    Tile(
      title: ar ? 'من أين جاء النقد وأين ذهب' : 'Where cash came from and went',
      child: FlowDown(
        [
          Band(ar ? 'العملاء' : 'Customers', ar ? 'الموردون' : 'Suppliers', _d(120000)),
          Band(ar ? 'العملاء' : 'Customers', ar ? 'الرواتب' : 'Salaries', _d(60000)),
          Band(ar ? 'القرض' : 'Loan', ar ? 'الموردون' : 'Suppliers', _d(30000)),
          Band(ar ? 'القرض' : 'Loan', ar ? 'غير معروف' : 'Not known', _d(25000), isNotYet: true),
        ],
        says: 'Flow',
        measure: _money,
      ),
    ),
  ],
  'tiles': (ar) => [
    StateLine([
      Caution(
        title: ar ? 'بيانات تجريبية' : 'Demo data',
        body: ar ? 'هذه الأرقام من بيانات عيّنة.' : 'These figures are samples.',
        sign: Signs.flask,
      ),
      Caution(
        title: ar ? 'أقدم من المتوقع' : 'Older than expected',
        body: ar ? 'آخر تحديث قبل ساعة.' : 'An hour ago.',
      ),
    ]),
    Tile(
      rank: Rank.lead,
      title: ar ? 'بقي من كل 100 دينار 15.8' : 'Of every 100 dinars 15.8 were left',
      about: ar ? 'ديسمبر' : 'December',
      onOpen: (_) {},
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 10,
        children: [
          const Figure(_net, size: FigureSize.lead),
          Delta('+2.5%', moved: 'up', good: true, since: ar ? 'عن نوفمبر' : 'from November'),
          Segments(
            choices: [
              (0, ar ? 'شهر' : 'Month'),
              (1, ar ? 'ربع' : 'Quarter'),
              (2, ar ? 'سنة' : 'Year'),
            ],
            chosen: 0,
            onChoose: (_) {},
          ),
        ],
      ),
    ),
    Tile(
      rank: Rank.signal,
      title: ar ? 'ثلاث رسائل تذكير تنتظرك' : 'Three reminders wait for you',
      child: Row(
        children: [Act(ar ? 'راجع ووافق' : 'Review', kind: ActKind.bone, onPressed: () {})],
      ),
    ),
    RowSheet(
      title: ar ? 'أكبر العملاء' : 'Largest customers',
      about: ar ? 'آخر 30 يومًا' : 'last 30 days',
      onOpen: (_) {},
      children: [
        EntryRow(
          name: 'AlNahda Trading Co.',
          about: ar ? 'متأخر 42 يومًا' : '42 days late',
          state: NewsMark(ar ? 'متأخر' : 'Late', news: News.critical),
          figureText: '12,480.250',
          under: 'KWD',
          onTap: () {},
        ),
        EntryRow(
          name: 'شركة الأفق',
          about: ar ? 'يدفع في موعده' : 'pays on time',
          figureText: '980.000',
          under: 'KWD',
          onTap: () {},
        ),
        EntryRow(name: 'Gulf Retail W.L.L.', figureText: '104,200.125', under: 'KWD', onTap: () {}),
      ],
    ),
    Tile(
      title: ar ? 'حالات الرقم' : 'States of a figure',
      child: const Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 10,
        children: [
          Figure(_net, size: FigureSize.high),
          Figure(_guess, size: FigureSize.head),
          Figure(_none),
          Wrap(
            spacing: 16,
            runSpacing: 8,
            children: [
              NewsMark('Done', news: News.good),
              NewsMark('Watch', news: News.watch),
              NewsMark('Late', news: News.critical),
              NewsMark('Waits', news: News.signal),
              NewsMark('Usual'),
            ],
          ),
        ],
      ),
    ),
  ],
  'acts': (ar) => [
    RowSheet(
      title: ar ? 'ينتظرك' : 'Waiting for you',
      children: [
        MatterRow(
          state: NewsMark(ar ? 'اليوم' : 'Today', news: News.signal),
          due: ar ? 'حتى 29 ديسمبر' : 'until 29 December',
          what: ar ? 'تمديد عقد الإيجار' : 'Extend the lease',
          why: ar ? 'ينتهي بعد 14 يومًا، والتجديد 1,200.000 KWD.' : 'It ends in 14 days.',
          acts: [
            Act(ar ? 'وافق' : 'Approve', kind: ActKind.main, onPressed: () {}),
            Act(ar ? 'ارفض' : 'Refuse', harms: true, onPressed: () {}),
          ],
        ),
        MatterRow(what: ar ? 'مراجعة كشف البنك' : 'Review the statement', onTap: () {}),
      ],
    ),
    Tile(
      title: ar ? 'أزرار' : 'Buttons',
      beside: RoundAct(Signs.bell, says: 'x', count: 5, ground: null, onPressed: () {}),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              Act(ar ? 'أرسل' : 'Send', kind: ActKind.main, sign: Signs.send, onPressed: () {}),
              Act(ar ? 'احفظ' : 'Save', kind: ActKind.bone, onPressed: () {}),
              Act(ar ? 'لاحقًا' : 'Later', onPressed: () {}),
              Act(ar ? 'تفاصيل' : 'More', kind: ActKind.plain, onPressed: () {}),
              Act(ar ? 'معطّل' : 'Off', onPressed: null),
            ],
          ),
          FindField(says: ar ? 'ابحث عن عميل' : 'Find a customer', onChanged: (_) {}),
          NamedField(
            ar ? 'السبب' : 'Reason',
            help: ar ? 'يراه من طلب.' : 'Whoever asked reads it.',
            child: const TextField(),
          ),
          Segments(
            isWide: true,
            choices: [
              (0, ar ? 'الكل' : 'All'),
              (1, ar ? 'متأخر 9' : 'Late 9'),
              (2, ar ? 'قريب 4' : 'Soon 4'),
            ],
            chosen: 1,
            onChoose: (_) {},
          ),
          Wrap(
            spacing: 8,
            children: [
              Choice(ar ? 'مدفوع' : 'Paid', isOn: true, onChange: (_) {}),
              Choice(ar ? 'مفتوح' : 'Open', isOn: false, onChange: (_) {}),
            ],
          ),
        ],
      ),
    ),
    Shape.figure(),
    Tile(
      child: Blank(
        title: ar ? 'لا طلبات في هذه الفترة' : 'No orders in this period',
        body: ar ? 'وسّع الفترة أو اختر شركة أخرى.' : 'Widen the period or choose another company.',
        act: Act(ar ? 'غيّر الفترة' : 'Change the period', onPressed: () {}),
      ),
    ),
  ],
};

Widget _app(String corner, Widget home) {
  final [locale, theme, ...] = corner.split('-');

  return MaterialApp(
    debugShowCheckedModeBanner: false,
    theme: theme == 'dark' ? AppTheme.dark() : AppTheme.light(),
    locale: Locale(locale),
    supportedLocales: const [Locale('ar'), Locale('en')],
    localizationsDelegates: const [
      Strings.delegate,
      GlobalMaterialLocalizations.delegate,
      GlobalWidgetsLocalizations.delegate,
      GlobalCupertinoLocalizations.delegate,
    ],
    home: home,
  );
}

Future<void> _draw(WidgetTester tester, String name, Widget app, Size size) async {
  debugDisableShadows = false;
  tester.view
    ..physicalSize = size * 2
    ..devicePixelRatio = 2;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(app);
  await tester.pump(const Duration(milliseconds: 500));
  await expectLater(
    find.byType(MaterialApp),
    matchesGoldenFile(Uri.file('$_directory/kit-$name.png')),
  );
  debugDisableShadows = true;
}

void main() {
  setUpAll(loadTestFonts);
  final corners = (Platform.environment['SHOT_CORNERS'] ?? 'ar-dark,ar-light,en-light').split(',');
  final wanted = Platform.environment['SHOT_PAGES']?.split(',');

  for (final corner in corners) {
    for (final page in _pages.entries.where((one) => wanted?.contains(one.key) ?? true)) {
      testWidgets(
        '${page.key} $corner',
        (tester) => _draw(
          tester,
          '${page.key}-$corner',
          _app(
            corner,
            Scaffold(
              body: ListView(
                padding: const EdgeInsets.all(12),
                children: [
                  for (final part in page.value(corner.startsWith('ar')))
                    Padding(padding: const EdgeInsets.only(bottom: 8), child: part),
                ],
              ),
            ),
          ),
          const Size(390, 1400),
        ),
      );
    }
    // A corner may name its width: ar-dark-1024.
    for (final page in wholePages.entries.where((one) => wanted?.contains(one.key) ?? true)) {
      testWidgets('page ${page.key} $corner', (tester) {
        final wide = double.parse(corner.split('-').elementAtOrNull(2) ?? '390');

        return _draw(
          tester,
          '${page.key}-$corner',
          _app(corner, page.value(corner.startsWith('ar'))),
          Size(wide, wide > 700 ? 900 : 1100),
        );
      });
    }
  }
}
