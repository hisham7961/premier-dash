/// The compliance calendar on a handset: an agenda of the dates other records hold.
///
/// Three things have to hold whatever else changes. What passed and was not settled stands above
/// what is still to come. A date nobody can rely on says so, and what has no date is listed as
/// having none. And a year nobody recorded is not shown as a year without holidays.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/dates.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow, Signs;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_duties.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _calendar = '/legal/calendar';

const _first = {
  'id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
};
const _second = {
  'id': 2,
  'name': 'Second Trading Company W.L.L.',
  'name_ar': 'شركة الثانية للتجارة ذ.م.م',
};
const _kuwait = {'id': 1, 'code': 'KW', 'name': 'Kuwait', 'name_ar': 'الكويت'};

Map<String, dynamic> _entry(int id, String? on, [Map<String, dynamic> over = const {}]) => {
  'key': 'duty:$id',
  'id': id,
  'kind': both('Duty', 'التزام', 'duty'),
  'moment': both('Due', 'الاستحقاق', 'due'),
  'on': on,
  'days_left': on == null
      ? null
      : DateTime.parse(on).difference(DateTime.parse('2026-12-22')).inDays,
  'is_missed': on != null && on.compareTo('2026-12-22') < 0,
  'standing': on == null
      ? both('No date', 'بلا موعد', 'unknown')
      : both('Certain', 'مؤكد', 'certain'),
  'because': null,
  'title': both('Example return $id', 'إقرار المثال $id'),
  'is_title_withheld': false,
  'entity': _first,
  'jurisdiction': _kuwait,
  'day': on == null ? null : both('A working day', 'يوم عمل', 'working'),
  'link': '/legal/status/$id?entity=1',
  'holder': null,
  'is_settled': false,
  'is_handed_in': false,
  ...over,
};

final _uncertain = {
  'standing': both('Not certain', 'غير مؤكد', 'uncertain'),
  'because': both('Nobody checked its text.', 'لم يراجع أحد نصها.', 'unchecked'),
};

Map<String, dynamic> _dates({
  List<Map<String, dynamic>> missed = const [],
  List<Map<String, dynamic>> entries = const [],
  List<Map<String, dynamic>> undated = const [],
  List<Map<String, dynamic>> holidays = const [],
  List<Map<String, dynamic>> known = const [],
  int? total,
  int uncertain = 0,
}) => {
  'data': {'missed': missed, 'entries': entries, 'undated': undated, 'holidays': holidays},
  'meta': {
    'from': '2026-12-22',
    'to': '2027-03-22',
    'today': '2026-12-22',
    'counts': {
      'missed': missed.length,
      'entries': total ?? entries.length,
      'undated': undated.length,
      'uncertain': uncertain,
    },
    'kinds': [both('Duty', 'التزام', 'duty'), both('Case', 'قضية', 'case')],
    'working_days': known,
  },
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
  Map<String, Object> more = const {},
}) => openLegalScreen(
  tester,
  LegalModule.calendar,
  answers: {_calendar: answer, ...more},
  entities: legalEntities([_first, _second]),
  locale: locale,
  textScale: textScale,
  brightness: brightness,
);

Map<String, String> _asked(LegalScreen page) => {
  for (final MapEntry(:key, :value) in page.last(_calendar).query.entries)
    if (!key.startsWith('companies')) key: value,
};

void main() {
  test('a day is named once, in its month, with all that falls on it', () {
    final months = byMonth(
      [_entry(3, '2027-01-02'), _entry(1, '2026-12-31'), _entry(2, '2026-12-31')],
      [
        {'on': '2026-12-31', 'name': 'Example holiday'},
      ],
    );

    expect([for (final month in months) month.month], ['2026-12', '2027-01']);
    expect(months.first.days, hasLength(1));
    expect(months.first.days.single.entries, hasLength(2));
    expect(months.first.days.single.holidays, hasLength(1));
    expect(daysFrom('2026-12-22', 30), '2027-01-21');
  });

  testWidgets('what passed with nothing done stands above what is still to come', (tester) async {
    final page = await _open(
      tester,
      _dates(
        missed: [_entry(1, '2026-12-13')],
        entries: [_entry(2, '2026-12-28')],
        undated: [
          _entry(3, null, {'because': both('Its rule names no date.', 'لا تذكر قاعدته موعداً.')}),
        ],
      ),
    );

    expect(page.reads(['Passed and not settled', '1']), isTrue);
    await page.tap('What has passed');
    await page.tap('December 2026', first: true);
    await page.tap('No date yet');
    final lines = page.lines;
    expect(page.says('One date from 22 Dec 2026 to 22 Mar 2027'), isTrue);
    expect(
      lines.indexOf('What has passed'),
      allOf(isNonNegative, lessThan(lines.indexOf('Dates'))),
    );
    expect(page.says('9 days ago'), isTrue);
    expect(page.says('In 6 days'), isTrue);
    expect(page.says('Its rule names no date.'), isTrue);
    // Whose it is goes without saying while there is only one entity on the page.
    expect(page.says('Kuwait'), isTrue);
    expect(page.says('First Trading'), isFalse);
  });

  testWidgets('a day carries its holiday, and an entry says whose it is among several', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _dates(
        entries: [
          _entry(2, '2026-12-31', {
            'day': both('A holiday', 'عطلة', 'holiday'),
            'holder': {'id': 5, 'name': 'Fixture Clerk'},
          }),
          _entry(4, '2026-12-31', {'entity': _second}),
        ],
        holidays: [
          {
            'on': '2026-12-31',
            'name': 'Example holiday',
            'name_ar': 'عطلة المثال',
            'jurisdiction': _kuwait,
          },
        ],
      ),
    );

    await page.tap('December 2026');
    expect(page.says('Thursday 31 Dec 2026'), isTrue);
    expect(page.says('Example holiday, an official holiday in Kuwait'), isTrue);
    expect(page.says('Falls on an official holiday'), isTrue);
    expect(page.says('Held by Fixture Clerk'), isTrue);
    expect(page.says('Duty, First Trading Company W.L.L., Kuwait'), isTrue);
    expect(page.says('Duty, Second Trading Company W.L.L., Kuwait'), isTrue);
  });

  testWidgets('a date nobody is certain of says so, and why is said once for all of them', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _dates(
        entries: [
          _entry(2, '2026-12-28', _uncertain),
          _entry(3, '2026-12-29', _uncertain),
          _entry(4, '2026-12-30'),
        ],
        uncertain: 2,
      ),
    );

    await page.tap('December 2026');
    // The two of the month, and the first of them again on the day that lies open.
    expect(page.times('Not certain'), 3);
    expect(page.says('2 of them are not certain'), isTrue);
    expect(page.times('Nobody checked its text.'), 1);
    expect(page.says('Why 2 dates are not certain: Nobody checked its text.'), isTrue);
  });

  testWidgets('a date left on a day off asks for a look, and one its rule moved says from which', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _dates(
        entries: [
          _entry(2, '2026-12-31', {
            'day': both('Official holiday', 'عطلة رسمية', 'holiday'),
            'day_off': {
              ...both('Its rule does not say.', 'لا تقول قاعدته.', 'stays'),
              'needs_a_look': true,
            },
          }),
          // A licence can run out on a weekend, and nothing has to be settled about it.
          _entry(3, '2027-01-01', {'day': both('Weekend', 'عطلة أسبوعية', 'weekend')}),
          _entry(4, '2027-01-04', {
            'moved_from': '2027-01-02',
            'day_off': both('Its rule moves it.', 'تنقله قاعدته.', 'moved_on'),
          }),
          _entry(5, '2027-01-05', {
            ..._uncertain,
            'day_off': both('Nobody recorded the days off.', 'لم تُسجَّل العطل.', 'may_move'),
          }),
        ],
        uncertain: 1,
      ),
    );
    await page.tap('January 2027');

    // One date can be uncertain for two reasons, and neither hides the other.
    expect(page.says('Why one date is not certain: Nobody checked its text.'), isTrue);
    expect(page.says('Why one date is not certain: Nobody recorded the days off.'), isTrue);

    expect(page.times('Needs a look'), 1);
    expect(page.says('Moved from 2 Jan 2027, a day off there'), isTrue);
    expect(
      page.says('One date falls on a day off, and its rule does not say whether it moves.'),
      isTrue,
    );
  });

  testWidgets('a title that can name somebody is withheld and says so', (tester) async {
    final page = await _open(
      tester,
      _dates(
        entries: [
          _entry(2, '2026-12-28', {'title': null, 'is_title_withheld': true}),
        ],
      ),
    );

    expect(page.says('Title withheld, because it can name somebody'), isTrue);
  });

  testWidgets('a year nobody recorded is not shown as a year without holidays', (tester) async {
    final page = await _open(
      tester,
      _dates(
        entries: [_entry(2, '2026-12-28')],
        known: [
          {
            'jurisdiction': _kuwait,
            'year': 2026,
            'weekend': [5, 6],
            'is_complete': true,
          },
          {
            'jurisdiction': _kuwait,
            'year': 2027,
            'weekend': [5, 6],
            'is_complete': null,
          },
          {
            'jurisdiction': _kuwait,
            'year': 2028,
            'weekend': [5, 6],
            'is_complete': false,
            'not_whole': [
              {'id': 90, 'name': 'Fixtureland', 'name_ar': 'بلد التجربة'},
            ],
          },
        ],
      ),
    );

    await page.tap('Weekends and official holidays');
    expect(page.says('Weekend: Friday and Saturday.'), isTrue);
    expect(page.says('2026: every official holiday is recorded.'), isTrue);
    expect(page.says('2027: nobody has recorded the official holidays.'), isTrue);
    expect(page.says('2028: the official holidays recorded for Fixtureland are not said'), isTrue);
  });

  testWidgets('it is narrowed by entity, record and days, and each can be taken off again', (
    tester,
  ) async {
    final page = await _open(tester, _dates(entries: [_entry(2, '2026-12-28')]));
    expect(_asked(page), isEmpty);

    await page.tap('Filters');
    await page.tap('Legal entity');
    await page.tap('Second Trading Company W.L.L.');
    await page.tap('Record');
    await page.tap('Case');
    await page.tap('Days');
    await page.tap('The next 30 days');
    await page.tap('Show what is settled too');
    await page.tap('Apply');

    expect(_asked(page), {
      'entity': '2',
      'kinds[]': 'case',
      'to': '2027-01-21',
      'with_settled': '1',
    });
    // The answer the sheet had is the answer on the page. Nobody asks for it twice.
    expect(page.asked.where((one) => one.path == _calendar), hasLength(2));

    await tester.tap(find.byIcon(Signs.close).first);
    await page.settle();
    expect(_asked(page).containsKey('entity'), isFalse);
    expect(_asked(page)['kinds[]'], 'case');
  });

  testWidgets('days the server cannot answer for are refused beside them, and the page stays', (
    tester,
  ) async {
    final page = await _open(
      tester,
      (Asked request) => request.query.containsKey('from')
          ? (
              422,
              {
                'message': 'Ask for a year or less.',
                'errors': {
                  'to': ['Ask for a year or less.'],
                },
              },
            )
          : _dates(entries: [_entry(2, '2026-12-28')]),
    );

    await page.tap('Filters');
    await page.tap('Days');
    await page.tap('Days I choose');
    // They open on the days already on screen.
    expect(page.says('22 Mar 2027'), isTrue);
    await page.tap('Apply');
    expect(page.says('Ask for a year or less.'), isTrue);

    await tester.tapAt(const Offset(200, 40));
    await page.settle();
    expect(page.says('Example return 2'), isTrue);
    expect(page.says('Something went wrong'), isFalse);
  });

  testWidgets('an entry opens its record, and one this phone has no page for does not pretend to', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _dates(
        entries: [
          _entry(12, '2026-12-28'),
          _entry(13, '2026-12-29', {'link': '/legal/nowhere/13?entity=1'}),
        ],
      ),
      more: {'/legal/obligations/12': dutyAnswer('pending')},
    );
    await page.tap('December 2026');
    // The one that opens, on its open day and in its month. The weeks have an arrow of their own.
    expect(
      find.descendant(of: find.byType(EntryRow), matching: find.byIcon(Signs.onward)),
      findsNWidgets(2),
    );

    await page.tap('Example return 12');
    expect(page.says('Why it stands so.'), isTrue);
  });

  testWidgets('no dates, a refusal and a failure are three different pages', (tester) async {
    final empty = await _open(tester, _dates());
    expect(empty.says('No dates in these days'), isTrue);
    expect(empty.says('What has passed'), isFalse);

    final refused = await _open(tester, 403);
    expect(refused.says('Your account does not have access to this.'), isTrue);
    expect(refused.says('Passed and not settled'), isFalse, reason: 'a count nobody was given');

    final failed = await _open(tester, 500);
    expect(failed.says('Something went wrong'), isTrue);
    expect(failed.lines, contains('Try again'));
  });

  testWidgets('in Arabic the calendar is Arabic, with Western digits that stay where they belong', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _dates(
        missed: [_entry(1, '2026-12-13')],
        entries: [_entry(2, '2026-12-28', _uncertain)],
        holidays: [
          {
            'on': '2026-12-31',
            'name': 'Example holiday',
            'name_ar': 'عطلة المثال',
            'jurisdiction': _kuwait,
          },
        ],
        uncertain: 1,
      ),
      locale: 'ar',
    );

    await page.tap('ما فات موعده');
    await page.tap('ديسمبر 2026', first: true);
    await page.tap('ديسمبر 2026');
    expect(page.says('ديسمبر 2026'), isTrue);
    expect(page.says('منذ 9 أيام'), isTrue);
    expect(page.says('عطلة المثال، عطلة رسمية في الكويت'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(page.lines.where((line) => RegExp(r'[A-Za-z]{3,}').hasMatch(line)), isEmpty);
  });

  for (final locale in ['ar', 'en']) {
    for (final brightness in Brightness.values) {
      testWidgets('it fits a phone at one and a half times the text size: $locale $brightness', (
        tester,
      ) async {
        await _open(
          tester,
          _dates(
            missed: [_entry(1, '2026-12-13', _uncertain)],
            entries: [
              _entry(2, '2026-12-28', _uncertain),
              _entry(4, '2027-01-31', {'entity': _second}),
            ],
            undated: [_entry(3, null)],
          ),
          locale: locale,
          textScale: 1.5,
          brightness: brightness,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      });
    }
  }
}
