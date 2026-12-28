/// Photograph the screens of treasury, legal and strategy, in the languages, themes and sizes a reader
/// holds them in.
///
/// Not named `*_test.dart`, so `flutter test` does not pick it up: it asserts nothing, and what it leaves
/// behind is a folder of pictures, not a pass or a fail. Same mechanism as `screen_shots.dart` — a golden
/// file is only how a widget test writes a PNG — and the pictures are never committed or compared, because
/// a rendering that differs by a pixel between machines is not a defect.
///
///   cd mobile && flutter test --update-goldens test/centres_shots.dart
///   # pictures land in mobile/test/shots/centres/
///
/// Each screen is taken in Arabic dark, Arabic light and English dark, at 390 and at 360 wide, and once
/// more at one and a half times the text, which is how a finance app is read by the people who read it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ties/cases_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/treasury/accounts_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

_Json _word(String key, String text) => {
  'key': key,
  'title': {'key': key, 'text': text, 'text_ar': 'ع $text'},
};

_Json _sum(String value, [String currency = 'KWD']) => {
  'state': 'ok',
  'value': value,
  'currency': currency,
  'decimals': 3,
};

/// Invented money at an invented bank: a long name, two currencies, something held back and something
/// below nought, which is the hard case for one row of a phone.
final _accounts = <String, dynamic>{
  'data': {
    'accounts': [
      {
        'id': 4,
        'name': 'Current account at the Gulf Commercial Bank, branch of Salmiya',
        'currency': 'KWD',
        'holds': [
          {
            'currency': 'KWD',
            'day': '2026-05-15',
            'booked': _sum('1465250.750'),
            'restricted': _sum('220000.000'),
            'free': _sum('1245250.750'),
            'missing': _sum('0.000'),
          },
          {
            'currency': 'USD',
            'day': '2026-05-15',
            'booked': _sum('84120.000', 'USD'),
            'restricted': _sum('0.000', 'USD'),
            'free': _sum('84120.000', 'USD'),
            'missing': _sum('0.000', 'USD'),
          },
        ],
        'restrictions': [
          {
            'id': 8,
            'lock_version': 1,
            'amount': _sum('220000.000'),
            'reason': _word('guarantee', 'Guarantee'),
            'about': 'Performance bond for the invented fit-out contract',
            'paper': 'Invented letter 7',
            'from_day': '2026-05-01',
            'until_day': null,
            'is_left_out': false,
            'state': 'stands',
            'by': 'Invented Person',
          },
        ],
        'journal': {'key': '1-2-7', 'name': 'Bank journal', 'in_the_books': _sum('1465000.000')},
      },
      {
        'id': 5,
        'name': 'Second account',
        'currency': 'KWD',
        'holds': const <Object>[],
        'restrictions': const <Object>[],
        'journal': null,
      },
    ],
    'journals': [
      {'key': '1-2-7', 'name': 'Bank journal'},
    ],
    'reasons': [_word('guarantee', 'Guarantee'), _word('tax', 'Set aside for tax')],
    'kinds': [_word('customer', 'From a customer'), _word('own_transfer', 'Between own accounts')],
    'today': '2026-05-15',
    'may': {'decide': true},
  },
};

_Json _moved(int id, String amount, {bool isSaid = false}) => {
  'id': id,
  'account': {'id': 4, 'name': 'Current account at the Gulf Commercial Bank'},
  'day': '2026-05-02',
  'amount': _sum(amount),
  'kind': _word('transfer', 'Transfer'),
  'is_a': isSaid ? _word('customer', 'From a customer') : null,
  'said': isSaid ? 'Invented Trading, March invoices' : null,
  'words': 'TRF 0099183 INVENTED TRADING CO',
  'other_sides': const <Object>[],
};

final _movements = <String, dynamic>{
  'data': [
    _moved(31, '-200.000'),
    _moved(32, '15400.500', isSaid: true),
    _moved(33, '-1250.000'),
    _moved(34, '98000.000'),
  ],
  'meta': {'page': 1, 'last_page': 2, 'total': 545, 'words_are_closed': false},
};

/// Invented cases where two sides of the money do not agree: a long counterparty, a case that came back,
/// one that is on its way and one that is settled, so that every state of the mark is in one picture.
_Json _case(int id, String amount, String state, {String? place, int days = 12}) => {
  'id': id,
  'difference': _sum(amount),
  'state': _word(
    state,
    {
      'open': 'Open',
      'reopened': 'Open again',
      'explained': 'Explained',
      'settled': 'Settled',
    }[state]!,
  ),
  'reason': _word('rate', 'The rate of the day differs'),
  'kind': _word('bank_against_books', 'Bank against the books'),
  'about': {
    'key': 'INV-$id',
    'origin': 'invented',
    'kind': _word('payout', 'Payout'),
    'name': 'Invented Payments Company, settlement of the week',
    'place': place,
  },
  'days': days,
  'expected': _sum('18400.000'),
  'observed': _sum('18250.000'),
  'waits_for_a_second': false,
};

final _cases = <String, dynamic>{
  'data': [
    _case(71, '-150.000', 'open', place: 'Batch 9918'),
    _case(72, '2400.500', 'reopened'),
    _case(73, '-18.250', 'explained', days: 3),
    _case(74, '990.000', 'settled', days: 41),
  ],
  'meta': {
    'page': 1,
    'last_page': 2,
    'total': 128,
    'open': [
      {'count': 94, 'amount': _sum('41250.750')},
    ],
    'explained': 11,
    'kinds': [
      {
        'key': 'bank_against_books',
        'count': 94,
        'title': _word('x', 'Bank against the books')['title'],
      },
    ],
    'states': [
      {'key': 'open', 'title': _word('x', 'Open')['title']},
      {'key': 'settled', 'title': _word('x', 'Settled')['title']},
    ],
  },
};

const _at = '/enterprise/companies/1/treasury';

void main() {
  Future<void> shoot(
    WidgetTester tester,
    String name, {
    required Widget Function(AuthController auth, FiltersController filters) page,
    required Map<String, Object> answers,
    required String locale,
    required Brightness brightness,
    required Size size,
    double textScale = 1,
  }) async {
    await openEnterprise(
      tester,
      page: page,
      locale: locale,
      brightness: brightness,
      // Taller than a handset so that the whole page is in one picture; the first view is judged by the
      // top of it, which is where the reader's screen ends.
      size: Size(size.width, 2400),
      textScale: textScale,
      center: enterpriseCenterAnswer(companies: const [{}]),
      answers: answers,
    );

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile(
        'shots/centres/$name-$locale-${brightness.name}-${size.width.round()}'
        '${textScale == 1 ? '' : '-text15'}.png',
      ),
    );
  }

  for (final (locale, brightness) in const [
    ('ar', Brightness.dark),
    ('ar', Brightness.light),
    ('en', Brightness.dark),
  ]) {
    for (final width in const [390.0, 360.0]) {
      testWidgets('treasury accounts ($locale ${brightness.name} ${width.round()})', (
        tester,
      ) async {
        await shoot(
          tester,
          'treasury-accounts',
          page: (auth, filters) => AccountsScreen(auth: auth, filters: filters),
          answers: {'$_at/accounts': _accounts, '$_at/movements': _movements},
          locale: locale,
          brightness: brightness,
          size: Size(width, 2400),
        );
      });

      testWidgets('ties cases ($locale ${brightness.name} ${width.round()})', (tester) async {
        await shoot(
          tester,
          'ties-cases',
          page: (auth, filters) => CasesScreen(auth: auth, filters: filters),
          answers: {'/enterprise/companies/1/cases': _cases},
          locale: locale,
          brightness: brightness,
          size: Size(width, 2400),
        );
      });
    }

    testWidgets('ties cases at one and a half times the text ($locale)', (tester) async {
      await shoot(
        tester,
        'ties-cases',
        page: (auth, filters) => CasesScreen(auth: auth, filters: filters),
        answers: {'/enterprise/companies/1/cases': _cases},
        locale: locale,
        brightness: brightness,
        size: const Size(360, 2400),
        textScale: 1.5,
      );
    });

    testWidgets('treasury accounts at one and a half times the text ($locale)', (tester) async {
      await shoot(
        tester,
        'treasury-accounts',
        page: (auth, filters) => AccountsScreen(auth: auth, filters: filters),
        answers: {'$_at/accounts': _accounts, '$_at/movements': _movements},
        locale: locale,
        brightness: brightness,
        size: const Size(360, 2400),
        textScale: 1.5,
      );
    });
  }
}
