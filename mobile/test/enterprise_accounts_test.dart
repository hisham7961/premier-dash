/// The accounts of a company at its banks on the phone, and what a person says of the money there.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/treasury/accounts_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

typedef _Json = Map<String, dynamic>;

_Json _word(String key, String text) => {
  'key': key,
  'title': {'key': key, 'text': text, 'text_ar': 'ع $text'},
};
_Json _sum(String value) => {'state': 'ok', 'value': value, 'currency': 'KWD', 'decimals': 3};

final _mark = <String, dynamic>{
  'id': 8,
  'lock_version': 1,
  'amount': _sum('100.000'),
  'reason': _word('guarantee', 'Guarantee'),
  'about': 'Invented rent',
  'paper': 'Invented letter 7',
  'from_day': '2026-05-01',
  'until_day': null,
  'is_left_out': false,
  'state': 'stands',
  'by': 'Invented Person',
};

_Json _account([_Json over = const {}]) => {
  'id': 4,
  'name': 'Main account',
  'currency': 'KWD',
  'holds': [
    {
      'currency': 'KWD',
      'day': '2026-05-15',
      'booked': _sum('1000.000'),
      'restricted': _sum('100.000'),
      'free': _sum('900.000'),
      'missing': _sum('0.000'),
    },
  ],
  'restrictions': [_mark],
  'journal': null,
  ...over,
};

_Json _told(List<_Json> accounts, {bool may = true, bool books = true}) => {
  'data': {
    'accounts': accounts,
    'journals': [
      if (books) {'key': '1-2-7', 'name': 'Bank journal'},
    ],
    'reasons': [_word('guarantee', 'Guarantee'), _word('tax', 'Set aside for tax')],
    'kinds': [_word('customer', 'From a customer'), _word('own_transfer', 'Between own accounts')],
    'today': '2026-05-15',
    'may': {'decide': may},
  },
};

_Json _moved([_Json over = const {}]) => {
  'id': 31,
  'account': {'id': 4, 'name': 'Main account'},
  'day': '2026-05-02',
  'amount': _sum('-200.000'),
  'kind': _word('transfer', 'Transfer'),
  'is_a': null,
  'said': null,
  'words': null,
  'other_sides': <Object>[],
  ...over,
};

_Json _listed(List<_Json> rows) => {
  'data': rows,
  'meta': {'page': 1, 'last_page': 1, 'total': rows.length, 'words_are_closed': false},
};

const _at = '/enterprise/companies/1/treasury';

Future<LegalScreen> _open(
  WidgetTester tester, {
  Map<String, Object> answers = const {},
  Map<String, String> start = const {},
  String locale = 'en',
}) => openEnterprise(
  tester,
  page: (auth, filters) => AccountsScreen(auth: auth, filters: filters, start: start),
  locale: locale,
  center: _oneCompany,
  answers: {
    '$_at/accounts': _told([_account()]),
    '$_at/movements': _listed(const []),
    ...answers,
  },
);

final _oneCompany = enterpriseCenterAnswer(companies: const [{}]);

void main() {
  testWidgets('every movement says what kind the bank calls it, the first nobody explained too', (
    tester,
  ) async {
    await _open(
      tester,
      answers: {
        '$_at/movements': _listed([
          _moved({'words': 'A parcel service'}),
          _moved({'id': 32, 'kind': _word('card', 'By card'), 'words': 'A shop for paper'}),
          _moved({
            'id': 33,
            'kind': _word('provider', 'From a provider'),
            'words': 'A day of sales',
          }),
        ]),
      },
    );
    for (final (kind, words) in [
      ('Transfer', 'A parcel service'),
      ('By card', 'A shop for paper'),
      ('From a provider', 'A day of sales'),
    ]) {
      expect(find.textContaining(words, skipOffstage: false), findsWidgets, reason: words);
      expect(
        find.textContaining(kind, findRichText: true, skipOffstage: false),
        findsOneWidget,
        reason: kind,
      );
    }
  });

  testWidgets('an account says what is free, what is restricted and why', (tester) async {
    final screen = await _open(tester);
    for (final words in [
      'Main account',
      '900.000',
      'Guarantee',
      'Invented rent',
      'No last day',
      'Every movement is explained.',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    // The paper it rests on is known under its row.
    await screen.tap('Guarantee');
    expect(screen.says('Invented letter 7'), isTrue);
  });

  testWidgets('a company without an account is led to the statement that brings the first one', (
    tester,
  ) async {
    final screen = await _open(tester, answers: {'$_at/accounts': _told(const [])});
    expect(screen.says('No bank account is connected to this company'), isTrue);
    expect(screen.says('Bring in a statement'), isTrue);
    expect(screen.says('What was it?'), isFalse);
  });

  testWidgets('an account of which nothing was told shows no nought', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/accounts': _told([
          _account({'holds': <Object>[], 'restrictions': <Object>[]}),
        ], books: false),
      },
    );
    expect(screen.says('No balance was told yet.'), isTrue);
    expect(screen.says('0.000'), isFalse);
    expect(screen.says('Connect a journal'), isFalse);
  });

  testWidgets('a restriction is ended with a reason and the state that was read', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        'POST $_at/restrictions/8/end': {'data': _mark},
      },
    );
    await screen.tap('Guarantee');
    await screen.tap('End it');
    await screen.enter('Why', 'The bank gave it back');
    await screen.send('End it');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'why': 'The bank gave it back',
      'lock_version': 1,
    });
  });

  testWidgets('a movement with its other side in sight is said on both', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/movements': _listed([
          _moved({
            'other_sides': [
              {'id': 32, 'account': 'Second account', 'day': '2026-05-03'},
            ],
          }),
        ]),
        'POST $_at/movements/31/said': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('Could be the other side'), isTrue);
    await screen.tap('Say what it was');
    await screen.send('Say what it was');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'is_a': 'own_transfer',
      'other_side': 32,
    });
  });

  testWidgets('a transfer that was said keeps its other side when its note is changed', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/movements': _listed([
          _moved({
            'is_a': _word('own_transfer', 'Between own accounts'),
            'said': 'Invented word',
            'other_sides': [
              {'id': 32, 'account': 'Second account', 'day': '2026-05-03'},
            ],
          }),
        ]),
        'POST $_at/movements/31/said': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('The other side: '), isTrue);
    await screen.tap('Say what it was');
    await screen.send('Say what it was');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'is_a': 'own_transfer',
      'about': 'Invented word',
      'other_side': 32,
    });
  });

  testWidgets('an account below nought says how far, and one that is not counted says why', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/accounts': _told([
          _account({
            'left_out': _word('later', 'Connected after somebody decided'),
            'holds': [
              {
                'currency': 'KWD',
                'day': '2026-05-15',
                'booked': _sum('-400.000'),
                'restricted': null,
                'free': _sum('0.000'),
                'missing': _sum('400.000'),
              },
            ],
          }),
        ]),
      },
    );
    for (final words in ['Below nought', '400.000', 'Connected after somebody decided']) {
      expect(screen.says(words), isTrue, reason: words);
    }
  });

  testWidgets('a link opens on one movement, and says so where it is explained by now', (
    tester,
  ) async {
    final screen = await _open(tester, start: const {'movement': '31', 'account': '4'});
    expect(screen.says('This movement is explained by now.'), isTrue);
    expect(screen.says('Show all'), isTrue);
  });

  testWidgets('whoever only reads is offered nothing to say', (tester) async {
    final screen = await _open(
      tester,
      answers: {
        '$_at/accounts': _told([_account()], may: false),
        '$_at/movements': _listed([_moved()]),
      },
    );
    for (final words in ['Restrict an amount', 'End it', 'Connect a journal', 'Say what it was']) {
      expect(screen.says(words), isFalse, reason: words);
    }
  });

  testWidgets('the screen speaks Arabic too', (tester) async {
    final screen = await _open(tester, locale: 'ar');
    expect(screen.says('المتاح للاستخدام'), isTrue);
    expect(screen.says('ع Guarantee'), isTrue);
  });
}
