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
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';

import 'fonts.dart';

final _directory = Platform.environment['SHOT_DIR'] ?? '${Directory.current.path}/test/shots';

const _net = Metric(state: MetricState.ok, raw: '74204.300', currency: 'KWD', decimals: 3);
const _guess = Metric(state: MetricState.estimated, raw: '9120.500', currency: 'KWD', decimals: 3);
const _none = Metric(state: MetricState.unavailable);

final _pages = <String, List<Widget> Function(bool ar)>{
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

void main() {
  setUpAll(loadTestFonts);

  for (final page in _pages.entries) {
    for (final corner
        in (Platform.environment['SHOT_CORNERS'] ?? 'ar-dark,ar-light,en-light').split(',')) {
      testWidgets('${page.key} $corner', (tester) async {
        final [locale, theme] = corner.split('-');
        debugDisableShadows = false;
        tester.view
          ..physicalSize = const Size(390, 1400) * 2
          ..devicePixelRatio = 2;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(
          MaterialApp(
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
            home: Scaffold(
              body: ListView(
                padding: const EdgeInsets.all(12),
                children: [
                  for (final part in page.value(locale == 'ar'))
                    Padding(padding: const EdgeInsets.only(bottom: 8), child: part),
                ],
              ),
            ),
          ),
        );
        await tester.pump(const Duration(milliseconds: 500));
        await expectLater(
          find.byType(MaterialApp),
          matchesGoldenFile(Uri.file('$_directory/kit-${page.key}-$corner.png')),
        );
        debugDisableShadows = true;
      });
    }
  }
}
