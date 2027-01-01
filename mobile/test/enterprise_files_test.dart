/// Statements and tables on the phone: the list, one file, confirming what is asked, and what is not told.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/enterprise/files/file_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/files/files_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart' show Asked;

Map<String, dynamic> _both(String key, String name) => {
  'key': key,
  'name': name,
  'name_ar': '$name بالعربية',
};

final _source = {
  'id': 5,
  'name': 'Invented bank',
  'kind': _both('bank_account', 'Account at a bank'),
  'currency': 'KWD',
  'zone': 'Asia/Kuwait',
  'covered_to': '2026-02-28',
};

Map<String, dynamic> _file([Map<String, dynamic> over = const {}]) => {
  'id': 9,
  'name': 'march.sta',
  'source': _source,
  'kind': _both('bank', 'Statement of a bank'),
  'format': _both('mt940', 'Statement (MT940)'),
  'state': _both('looked', 'Waits for you'),
  'why': null,
  'rows': {'read': 0, 'fresh': 0, 'changed': 0, 'same': 0, 'older': 0, 'refused': 0, 'gone': 0},
  'from': '2026-03-01',
  'to': '2026-03-31',
  'account': '0300',
  'looked': {'by': 'Rana', 'at': '2026-04-01T08:00:00+00:00'},
  'taken': null,
  'undone': null,
  'may_read': true,
  'digest': 'd' * 64,
  'kept_until': '2026-04-01T09:00:00+00:00',
  'findings': <Object>[],
  'may': ['take', 'let_go'],
  'undone_because': null,
  'given': <String, Object>{},
  'asked': <Object>[],
  'accounts': <Object>[],
  'statements': [
    {
      'statement': '4',
      'from': '2026-03-01',
      'to': '2026-03-31',
      'currency': 'KWD',
      'opening': {'amount': '100.000'},
      'closing': {'amount': '600.250'},
      'booked': 1,
      'pending': 0,
      'fits': true,
    },
  ],
  'seen': {
    'read': 1,
    'refused': 0,
    'there': 0,
    'currencies': <String, Object>{},
    'lines': <Object>[],
  },
  'sample': {
    'columns': [
      {..._both('amount', 'Amount'), 'type': 'money', 'words': <Object>[]},
      {
        ..._both('state', 'State'),
        'type': 'one_of',
        'words': [_both('booked', 'Booked')],
      },
    ],
    'rows': [
      {
        'line': 5,
        'values': {'amount': '500.250', 'state': 'booked'},
      },
    ],
  },
  ...over,
};

Map<String, dynamic> _list({List<Object>? files, List<Object>? sources}) => {
  'data': {
    'files': files ?? [_file()],
    'next': null,
    'sources': sources ?? [_source],
    'source_kinds': [_both('bank_account', 'Account at a bank')],
    'kinds': [_both('bank', 'Statement of a bank')],
    'accepts': ['.sta', '.csv'],
    'most_bytes': 12582912,
    'most_rows': 250000,
    'shapes': 0,
  },
};

const _at = '/enterprise/companies/1/files';

void main() {
  testWidgets('the list says what came and what it is about, and the first step where nothing is', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FilesScreen(auth: auth, filters: filters),
      answers: {_at: _list()},
    );
    expect(screen.says('march.sta'), isTrue);
    expect(screen.says('Waits for you'), isTrue);
    expect(screen.says('Taken in up to'), isTrue);
    expect(screen.says('Bring a file'), isTrue);

    final empty = await openEnterprise(
      tester,
      page: (auth, filters) => FilesScreen(auth: auth, filters: filters),
      answers: {_at: _list(files: const [], sources: const [])},
    );
    expect(empty.says('Nothing has a place for files yet.'), isTrue);
    expect(empty.says('Bring a file'), isFalse);
  });

  testWidgets(
    'a file that waits opens the page, and the lanes stand in the order they want a hand',
    (tester) async {
      Map<String, dynamic> source(int id, String name, {String? to, bool has = false}) => {
        ..._source,
        'id': id,
        'name': name,
        'covered_to': to,
        'has_files': has,
      };
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => FilesScreen(auth: auth, filters: filters),
        answers: {
          _at: _list(
            sources: [
              source(1, 'Never brought'),
              source(2, 'Brought to May', to: '2026-05-31', has: true),
              source(3, 'Prices', has: true),
              source(4, 'Brought to March', to: '2026-03-31', has: true),
              source(5, 'Waiting'),
            ],
            files: [
              _file({'source': source(5, 'Waiting')}),
              _file({
                'id': 8,
                'name': 'prices.csv',
                'source': source(3, 'Prices', has: true),
                'state': _both('taken', 'Taken in'),
                'from': null,
                'to': null,
                'rows': {'fresh': 5, 'refused': 1},
              }),
            ],
          ),
          '$_at/9': {'data': _file()},
        },
      );
      final lanes = [
        for (final id in [5, 4, 2, 3, 1])
          tester.getTopLeft(find.byKey(ValueKey('source.$id'), skipOffstage: false)).dy,
      ];
      expect([...lanes]..sort(), lanes);
      expect(screen.says('of 5 sources have a file taken in'), isTrue);
      expect(screen.says('Names no days: the day it was brought'), isTrue);
      expect(screen.says('5 new'), isTrue);
      expect(screen.says('1 left out'), isTrue);
      expect(screen.says('State: Taken in, where a row does not say otherwise.'), isTrue);

      await screen.tap('See what it holds');
      expect(screen.asked.last.path, endsWith('$_at/9'));
    },
  );

  testWidgets(
    'a source is added with what was answered, and older files are asked for behind the last',
    (tester) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => FilesScreen(auth: auth, filters: filters),
        answers: {
          _at: (Asked question) => {
            'data': {
              ...(_list(
                    files: [
                      if (question.query['before'] == null)
                        _file()
                      else
                        _file({'id': 8, 'name': 'february.sta'}),
                    ],
                  )['data']
                  as Map<String, dynamic>),
              'next': question.query['before'] == null ? 9 : null,
            },
          },
          'POST $_at/sources': {'data': _source},
        },
      );
      await screen.tap('Show older files');
      expect(screen.asked.last.query['before'], '9');
      expect(screen.says('march.sta'), isTrue);
      expect(screen.says('february.sta'), isTrue);
      expect(screen.says('Show older files'), isFalse);

      await screen.tap('Add a source for files');
      await tester.enterText(find.byType(TextField).first, 'The bank');
      await tester.pump();
      await screen.tap('Kind');
      await screen.tap('Account at a bank');
      await screen.tap('Add it');
      final sent = screen.asked.singleWhere((one) => one.method == 'POST');
      expect(sent.body, {'name': 'The bank', 'kind': 'bank_account', 'zone': 'Asia/Kuwait'});
    },
  );

  testWidgets('a source whose files are all on older pages says what it is without a press', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FilesScreen(auth: auth, filters: filters),
      answers: {
        _at: _list(
          sources: [
            _source,
            {
              ..._source,
              'id': 6,
              'name': 'Invented shelf',
              'kind': _both('warehouse', 'What a warehouse counts'),
              'covered_to': null,
              'has_files': true,
            },
          ],
        ),
      },
    );
    expect(
      find.descendant(
        of: find.byKey(const ValueKey('source.6'), skipOffstage: false),
        matching: find.textContaining('What a warehouse counts', skipOffstage: false),
        skipOffstage: false,
      ),
      findsOneWidget,
    );
    expect(screen.says('Nothing brought yet'), isFalse);
  });

  testWidgets('what is asked is confirmed and given a reason before it is taken in', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FileScreen(9, auth: auth, filters: filters),
      answers: {
        '$_at/9': {
          'data': _file({
            'findings': [
              {
                'code': 'account_written_otherwise',
                'level': 'asks',
                'text': 'The number is written another way.',
                'text_ar': 'رقم الحساب مكتوب بطريقة أخرى.',
              },
            ],
          }),
        },
        'POST $_at/9/take': {
          'data': _file({
            'state': _both('taken', 'Taken in'),
            'may': ['undo'],
            'digest': null,
            'sample': null,
            'seen': null,
          }),
        },
      },
    );
    expect(screen.says('It adds up'), isTrue);
    expect(screen.says('500.250'), isTrue);

    await screen.tap('Take it in');
    expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);

    await screen.tap('The number is written another way.');
    await tester.enterText(find.byType(TextField).last, 'The bank said so.');
    await tester.pump();
    await screen.tap('Take it in');
    final sent = screen.asked.singleWhere((one) => one.method == 'POST');
    expect(sent.body, {
      'digest': 'd' * 64,
      'acknowledged': ['account_written_otherwise'],
      'because': 'The bank said so.',
    });
    expect(screen.says('Take it back'), isTrue);
  });

  testWidgets('whoever may not see what it holds is told so, in Arabic as well', (tester) async {
    final screen = await openEnterprise(
      tester,
      locale: 'ar',
      page: (auth, filters) => FileScreen(9, auth: auth, filters: filters),
      answers: {
        '$_at/9': {
          'data': _file({
            'may_read': false,
            'may': ['let_go'],
            'sample': null,
            'seen': null,
            'statements': <Object>[],
          }),
        },
      },
    );
    expect(screen.says('لا يمكنك رؤية محتواه'), isTrue);
    expect(screen.says('500.250'), isFalse);
  });

  testWidgets('a file that went in says what became of its lines, and what was noticed in it', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FileScreen(9, auth: auth, filters: filters),
      answers: {
        '$_at/9': {
          'data': _file({
            'state': _both('taken', 'Taken in'),
            'may': ['undo'],
            'rows': {'read': 9, 'fresh': 7, 'refused': 2},
            'taken': {'by': 'Huda', 'at': '2026-04-01T09:00:00+00:00'},
            'findings': [
              {'code': 'columns_unused', 'level': 'says', 'text': 'Nothing is read from: total.'},
            ],
          }),
        },
      },
    );
    for (final said in [
      'New',
      'Left out',
      'Huda',
      'Nothing is read from: total.',
      'Take it back',
    ]) {
      expect(screen.says(said), isTrue, reason: said);
    }
    expect(screen.says('Not taken in yet'), isFalse);
  });

  testWidgets('a file is left out only after it was asked once more by its name', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => FileScreen(9, auth: auth, filters: filters),
      answers: {
        '$_at/9': {'data': _file()},
        'DELETE $_at/9': {
          'data': _file({'state': _both('let_go', 'Left out'), 'may': <Object>[]}),
        },
      },
    );
    expect(screen.says('Not taken in yet'), isTrue);
    await screen.tap('Do not take it in');
    expect(screen.says('Leave "'), isTrue);
    expect(screen.asked.where((one) => one.method == 'DELETE'), isEmpty);
    await tester.tap(find.text('Do not take it in').last);
    await tester.pumpAndSettle();
    expect(screen.asked.where((one) => one.method == 'DELETE'), hasLength(1));
    expect(screen.says('Take it in'), isFalse);
  });
}
