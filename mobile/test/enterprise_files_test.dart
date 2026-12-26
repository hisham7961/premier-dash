/// Statements and tables on the phone: the list, one file, confirming what is asked, and what is not told.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/enterprise/files/file_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/files/files_screen.dart';

import 'enterprise_screen.dart';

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
}
