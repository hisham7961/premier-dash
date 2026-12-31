/// What a person was told, on a handset: where a notice leads, and who has taken it on.
///
/// `notifications_test.dart` holds that the feed is whole and that only what leads somewhere can be
/// pressed.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/notifications_screen.dart';

import 'layout_fit.dart';
import 'legal_duties.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _feed = '/notifications';
const _opened = 'POST /notifications/read';

Json _notice([Json over = const {}]) => {
  'id': 7,
  'type': 'legal_deadline_approaching',
  'severity': 'warning',
  'title': 'A date comes closer',
  'title_en': 'A date comes closer',
  'title_ar': 'موعد يقترب',
  'body_en': '7 days are left.',
  'body_ar': 'المتبقي 7 أيام.',
  'data': <String, dynamic>{},
  'deep_link': '/legal/status/16?entity=1',
  'company_id': null,
  'legal_entity_id': 1,
  'companies': [1],
  'level': 1,
  'needs_answer': false,
  'acknowledged_at': null,
  'acknowledged_by': null,
  'read_at': null,
  'created_at': '2026-12-22T08:15:00+00:00',
  ...over,
};

Json _told(List<Json> rows, [Json over = const {}]) => {
  'data': rows,
  'meta': {
    'total': rows.length,
    'unread': rows.where((row) => row['read_at'] == null).length,
    'per_page': 30,
    'current_page': 1,
    'last_page': 1,
    ...over,
  },
};

const _companies = [
  Company(id: 1, name: 'First Trading', displayName: 'First Trading'),
  Company(id: 2, name: 'Second Trading Company W.L.L.', displayName: 'Second Trading'),
];

late FiltersController _filters;

Future<LegalScreen> _open(
  WidgetTester tester,
  Object feed, {
  Map<String, Object> more = const {},
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openLegalScreen(
  tester,
  LegalModule.inbox,
  answers: {
    _feed: feed,
    _opened: {
      'data': {'marked_read': 1},
    },
    '/legal/obligations/16': dutyAnswer('non_compliant'),
    ...more,
  },
  page: (auth, filters) => NotificationsScreen(
    auth: auth,
    filters: _filters = filters..setAvailable(_companies, landing: const [1]),
  ),
  locale: locale,
  textScale: textScale,
  brightness: brightness,
);

/// How many rows say this to whoever hears the page: that a notice is unread is a point before its hour.
int _heardAs(String word) => find
    .byWidgetPredicate((one) => one is Semantics && one.properties.label == word)
    .evaluate()
    .length;

void main() {
  testWidgets('a notice opens the page it is about, and opening it is reading it', (tester) async {
    final page = await _open(
      tester,
      _told([
        _notice(),
        _notice({'id': 8, 'title_en': 'Another date'}),
      ]),
    );
    expect(page.says('2 unread'), isTrue);
    // The day stands once over all that came on it, and a row says the hour.
    expect(page.times('22 Dec'), greaterThan(0));
    expect(page.times('11:15'), 2);
    expect(_heardAs('Unread'), 2);

    await page.tap('A date comes closer');
    expect(page.lines, contains('Duty'));
    expect(page.last('/notifications/read').body, {
      'ids': [7],
    });

    // The list keeps its place, and the one that was opened is not unread any more.
    await tester.pageBack();
    await page.settle();
    expect(page.says('1 unread'), isTrue);
    expect(page.times('11:15'), 2);
    expect(_heardAs('Unread'), 1);
    expect(page.asked.where((one) => one.path == _feed), hasLength(1));
  });

  testWidgets('a notice about a company that is not selected brings that company into view', (
    tester,
  ) async {
    Future<(int, String?)> follow(List<int> companies) async {
      final page = await _open(
        tester,
        _told([
          _notice({'companies': companies}),
        ]),
      );
      final chosen = <Set<int>>[];
      _filters.onCompaniesChosen = chosen.add;
      await page.tap('A date comes closer');
      expect(chosen, isEmpty, reason: 'following a link is not choosing a company');

      return (
        _filters.companyIds.single,
        page.lines.where((line) => line.startsWith('Now showing')).firstOrNull,
      );
    }

    expect(await follow([2]), (2, 'Now showing Second Trading'));
    expect(await follow([2, 1]), (1, null), reason: 'one of the two is already on screen');
    expect(await follow([]), (1, null), reason: 'it belongs to no company');
  });

  testWidgets('a matter that waits for somebody is taken on for everybody, and says by whom', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _told([
        _notice({'needs_answer': true, 'level': 2}),
        _notice({'id': 5, 'needs_answer': true, 'title_en': 'The same matter, earlier'}),
        _notice({'id': 4, 'needs_answer': true, 'title_en': 'Another matter'}),
      ]),
      more: {
        'POST /notifications/7/acknowledge': {
          'data': {
            'id': 7,
            'acknowledged_at': '2026-12-22T09:00:00+00:00',
            'acknowledged_by': 'Example manager',
            'already_answered': false,
            'notices': [5, 7],
          },
        },
      },
    );
    expect(page.says('It was raised to you because nobody had answered.'), isTrue);
    expect(page.times('Take it on'), 3);

    await tester.tap(find.text('Take it on').first);
    await page.settle();
    expect(page.times('Example manager took it on, 22 Dec 2026'), 2);
    expect(page.times('Take it on'), 1, reason: 'the other matter still waits');
  });

  testWidgets('what could not be taken on says why under that notice', (tester) async {
    final page = await _open(
      tester,
      _told([
        _notice({'needs_answer': true}),
      ]),
      more: {
        'POST /notifications/7/acknowledge': (
          422,
          {
            'error': 'nothing_to_answer',
            'message': 'This notice needs nobody to take it on.',
            'message_ar': 'هذا الإشعار لا يحتاج إلى من يتولّاه.',
          },
        ),
      },
    );
    await page.tap('Take it on');

    expect(page.says('This notice needs nobody to take it on.'), isTrue);
    expect(page.says('Take it on'), isTrue);
  });

  testWidgets('all of them are marked as read, and there is nothing left to mark', (tester) async {
    var read = false;
    final page = await _open(
      tester,
      (Asked _) => _told([
        _notice({'read_at': read ? '2026-12-22T09:00:00+00:00' : null}),
      ]),
      more: {
        _opened: (Asked _) {
          read = true;

          return {
            'data': {'marked_read': 1},
          };
        },
      },
    );
    await page.tap('Mark all read');

    expect(page.last('/notifications/read').body, {'all': true});
    expect(page.lines, isNot(contains('Mark all read')));
    expect(page.says('nread'), isFalse);
  });

  testWidgets('an alert whose limit could not be applied says so', (tester) async {
    final page = await _open(
      tester,
      _told([
        _notice({
          'data': {
            'threshold_applied': false,
            'threshold_note': 'No exchange rate for that day, so the limit was not applied.',
          },
        }),
      ]),
    );

    expect(page.says('No exchange rate for that day'), isTrue);
  });

  testWidgets('nothing to report, a refusal and a failure are three different pages', (
    tester,
  ) async {
    final empty = await _open(tester, _told([]));
    expect(empty.says('Nothing to report.'), isTrue);

    final refused = await _open(tester, 403);
    expect(refused.says('Your account does not have access to this.'), isTrue);
    expect(refused.lines, isNot(contains('Try again')));

    final failed = await _open(tester, 500);
    expect(failed.lines, contains('Try again'));
  });

  testWidgets('in Arabic the notices are Arabic, with Western digits that stay in place', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _told([
        _notice({'level': 2, 'needs_answer': true}),
        _notice({
          'id': 4,
          'acknowledged_by': 'مدير تجريبي',
          'acknowledged_at': '2026-12-22T09:00:00+00:00',
        }),
      ]),
      locale: 'ar',
    );

    expect(
      page.reads([
        'موعد يقترب',
        'تحذير',
        'المتبقي 7 أيام.',
        'رُفع إليك لأن أحداً لم يُجب.',
        'تولَّ الأمر',
      ]),
      isTrue,
    );
    expect(page.says('تولّاه مدير تجريبي، 22 ديسمبر 2026'), isTrue);
    expect(page.says('22 ديسمبر'), isTrue);
    expect(page.times('11:15'), 2);
    expect(_heardAs('غير مقروء'), 2);
    expect(page.driftingFigures(), isEmpty);
    for (final line in page.lines) {
      expect(line, isNot(matches(RegExp('[A-Za-z٠-٩]'))));
    }
  });

  for (final locale in const ['ar', 'en']) {
    for (final brightness in Brightness.values) {
      testWidgets('they fit a phone at one and a half times the text size: $locale $brightness', (
        tester,
      ) async {
        await _open(
          tester,
          _told([
            _notice({'level': 2, 'needs_answer': true}),
            _notice({'id': 4, 'severity': 'info', 'read_at': '2026-12-22T09:00:00+00:00'}),
          ]),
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
