/// The books of a company that keeps them outside Odoo, on a handset: the files that were read, what
/// one of them holds, and handing it in.
///
/// Whatever else changes: a file counts for nothing until somebody else approved it, one with a line
/// nobody could read is not handed in at all, and none of it is asked for on behalf of somebody who
/// may not see the company's money.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/data/file_source.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_papers.dart' show fileHere, handsOver;
import 'legal_screen.dart';

const _books = '/legal/entities/1/books';
const _one = '$_books/8';

const _reader = ['legal.view', 'finance.view'];
const _clerk = [...writer, 'finance.view'];

Json _column(String key, String name, String arabic, {bool needed = false}) => {
  'key': key,
  ...called(name, arabic),
  'needed': needed,
};

/// What the server says a reader may do with a file. A record nobody may touch says no to everything.
Json _may({bool handIn = false, bool putAway = false, bool withdraw = false}) => {
  'hand_in': handIn,
  'put_away': putAway,
  'withdraw': withdraw,
};

/// One file as the list has it: read, whole, and its reader's own to hand in.
Json _file([Json over = const {}]) => {
  'id': 8,
  'file_name': 'ledger.csv',
  'file_sha256': 'cd' * 32,
  'currency': 'KWD',
  'covers_from': '2026-01-01',
  'covers_to': '2026-06-30',
  'state': 'read',
  'state_name': called('Read, not handed in', 'مقروء ولم يُقدَّم'),
  'may': _may(handIn: true, putAway: true),
  'rows': const {'read': 42, 'new': 40, 'repeated': 2, 'refused': 0},
  'source_note': 'الدفتر العام من المحاسب',
  'document': null,
  'read_by': 'First Clerk',
  'read_at': '2026-12-20T09:00:00Z',
  'prepared_by': 'First Clerk',
  'reviewed_by': null,
  'reviewed_at': null,
  'approved_by': null,
  'approved_at': null,
  'before_the_rule': false,
  'sent_back': null,
  'closed_by': null,
  'closed_at': null,
  'closing_reason': null,
  ...over,
};

final _accepted = _file({
  'state': 'accepted',
  'state_name': called('Approved', 'معتمد'),
  'may': _may(withdraw: true),
  'reviewed_by': 'Second Clerk',
  'reviewed_at': '2026-12-21T09:00:00Z',
  'approved_by': 'The Owner',
  'approved_at': '2026-12-22T09:00:00Z',
});

final _handedIn = _file({
  'state': 'handed_in',
  'state_name': called('Waiting for review', 'بانتظار المراجعة'),
  'may': _may(putAway: true),
});

/// What `/legal/entities/1/books` answers. A company with no [source] has not said where they are.
Json _list(List<Json> files, {bool source = true, bool prepares = true}) => {
  'data': files,
  'meta': {
    'rights': {'prepare': prepares},
    'source': source
        ? {
            'fact_id': 90,
            'label': 'Example Accountants',
            'kind': {'key': 'accountant', ...called('An accountant', 'محاسب')},
            'since': '2024-01-01',
          }
        : null,
    'columns': [
      _column('date', 'Date', 'التاريخ', needed: true),
      _column('account_code', 'Account code', 'رمز الحساب', needed: true),
      _column('reference', 'Reference', 'المرجع'),
      _column('currency', 'Currency', 'العملة'),
    ],
    'account_types': [
      {'key': 'income', ...called('Income', 'إيراد')},
    ],
    'note': said(
      'These are never added to anything read from Odoo.',
      'لا تُجمع مع أي رقم من أودو.',
    ),
  },
};

/// The months over them, for a company formed in the one that is running: nothing is booked yet.
final _months = <String, Object>{
  '$_books/records': const {
    'data': {
      'mine': <Json>[],
      'of_others': <Json>[],
      'to_review': <Json>[],
      'to_approve': <Json>[],
    },
  },
  '$_books/months': {
    'data': [
      {
        'month': '2026-12',
        'state': 'running',
        'state_name': called('Still running', 'لم ينتهِ بعد'),
        'income': null,
        'expenses': null,
        'lines': 0,
      },
    ],
    'meta': {
      'year': 2026,
      'years': [2026],
      'currency': 'KWD',
      'books': {
        'read_from': 'none',
        'said': 'There are no books to read.',
        'said_ar': 'لا دفاتر تُقرأ.',
        'entries_from': null,
        'entries_to': null,
      },
      'rights': const {'prepare': true, 'record': true},
      'quiet': <Json>[],
      'accounts': <Json>[],
      'account_types': [
        {'key': 'income', ...called('Income', 'إيراد')},
      ],
    },
  },
};

Json _line(int line, String code, String? name, {String debit = '0', String credit = '0'}) => {
  'line': line,
  'date': '2026-03-31',
  'reference': null,
  'account_code': code,
  'account_name': name,
  'account_type': {'key': 'income', ...called('Income', 'إيراد')},
  'description': 'قيد شهري',
  'debit': debit,
  'credit': credit,
  'currency': 'KWD',
};

/// The same file on its own page: what it adds up to, and the first of its entries.
Json _inFull(Json file, {List<Json> problems = const [], List<Json>? lines, bool whole = true}) => {
  'data': {
    ...file,
    'problems': problems,
    'totals': [
      {
        'currency': 'KWD',
        'debit': '1250.5000',
        'credit': whole ? '1250.5000' : '1250.2500',
        'balances': whole,
      },
    ],
    'lines':
        lines ??
        [
          _line(2, '4000', 'المبيعات', credit: '1250.5000'),
          _line(3, '1000', null, debit: '1250.5000'),
        ],
  },
};

/// The part of a company's page its books are on.
Future<LegalScreen> _open(
  WidgetTester tester,
  Map<String, Object> answers, {
  List<String> permissions = _clerk,
  String locale = 'en',
  double textScale = 1,
}) => openCompany(
  tester,
  recordOf(
    sections: [
      sectionOf('money', 'Bank accounts and books', 'unknown', {
        ...called('Bank accounts and books', 'الحسابات البنكية والدفاتر'),
      }),
    ],
    more: {..._months, ...answers},
  ),
  permissions: permissions,
  locale: locale,
  textScale: textScale,
  then: [locale == 'ar' ? 'الحسابات البنكية والدفاتر' : 'Bank accounts and books'],
);

int _asks(LegalScreen page, String path) =>
    page.asked.where((one) => one.method == 'GET' && one.path == path).length;

void main() {
  // ─── Who sees them, and what is there ───

  testWidgets('nothing of the books is asked for on behalf of whoever may not see money', (
    tester,
  ) async {
    final page = await _open(tester, const {}, permissions: writer);

    expect(page.says('Books kept outside Odoo'), isFalse);
    expect(page.asked.where((one) => one.path.startsWith(_books)), isEmpty);
  });

  testWidgets('of books on Odoo only the months before them are asked about', (tester) async {
    final read = _months['$_books/months']! as Json;
    final page = await _open(tester, {
      _books: _list(const [], source: false),
      '$_books/months': {
        'data': read['data'],
        'meta': {
          ...read['meta'] as Json,
          'books': {'read_from': 'odoo'},
          'before_books': ['2026-06', '2026-05'],
        },
      },
      'POST $_books/quiet-months': {'data': <String, dynamic>{}},
    });

    expect(page.says('Its entries, month by month'), isFalse);
    expect(page.says('Before its books on Odoo'), isTrue);
    await page.tap('Nothing was booked');
    await page.tap('First month');
    await page.tap('May 2026');
    await page.tap('Nothing was booked');
    expect(
      page.asked.lastWhere((one) => one.method == 'POST').body,
      containsPair('from', '2026-05'),
    );
  });

  testWidgets('where they are kept is recorded first, and no file is asked for before', (
    tester,
  ) async {
    final page = await _open(tester, {_books: _list(const [], source: false)});

    expect(page.says('First record where this company’s accounts are kept, above.'), isTrue);
    expect(page.says('No file has been read yet.'), isFalse);
    expect(page.lines, isNot(contains('Add a file of entries')));
  });

  testWidgets('a reader sees the files and what is in them, and is offered nothing to do', (
    tester,
  ) async {
    final untouched = _file({'may': _may()});
    final page = await _open(tester, {
      _books: _list([
        untouched,
        {..._accepted, 'id': 9, 'may': _may()},
      ], prepares: false),
      _one: _inFull(untouched),
    }, permissions: _reader);

    page.inOrder([
      'Books kept outside Odoo',
      'These are never added to anything read from Odoo.',
      'ledger.csv',
      'Read, not handed in',
      '1 Jan 2026',
      'KWD',
      'Approved',
    ]);
    expect(page.lines, isNot(contains('Add a file of entries')));

    await page.tap('Read, not handed in');
    expect(page.says('40 entries'), isTrue);
    for (final act in const ['Hand in', 'Discard']) {
      expect(page.lines, isNot(contains(act)));
    }
  });

  testWidgets('an adviser engaged for the company’s record reads its books and writes nothing', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.entities,
      permissions: _reader,
      engagements: [
        engagement({
          'areas': const ['corporate'],
          'permissions': _reader,
        }),
      ],
      entities: legalEntities([companyOf()]),
      answers: recordOf(
        sections: [sectionOf('money', 'Bank accounts and books', 'unknown')],
        more: {
          _books: _list([
            _file({'may': _may()}),
          ], prepares: false),
          _one: _inFull(_file({'may': _may()})),
        },
      ),
    );
    await page.tap('Bank accounts and books');
    await page.tap('ledger.csv');

    expect(page.says('Debit and credit both come to'), isTrue);
    expect(page.lines, isNot(contains('Hand in')));
    expect(
      page.asked.where((one) => one.path.endsWith('/books/months')),
      isEmpty,
      reason: 'no engagement opens the months of them',
    );
  });

  // ─── Handing one in, and taking it back ───

  testWidgets('a file shows what it holds, and is handed in for somebody else to review', (
    tester,
  ) async {
    var state = _file();
    final page = await _open(tester, {
      _books: (Asked _) => _list([state]),
      _one: (Asked _) => _inFull(state),
      'POST $_one/hand-in': (Asked _) => _inFull(state = _handedIn),
    });
    await page.tap('ledger.csv');

    page.inOrder([
      'First Trading Company W.L.L.',
      'Read, not handed in',
      'New 40',
      'Already in the books 2',
      'Debit and credit both come to 1,250.5 KWD.',
      '40 entries',
      'The first 2 entries.',
      '4000 المبيعات',
      'Credit',
      // The one with no name goes by what was written beside it.
      '1000 قيد شهري',
      'Debit',
      'Read',
      'First Clerk, 20 Dec 2026',
    ]);
    expect(page.says('Could not be read'), isFalse, reason: 'every line of it was read');

    await page.tap('Hand in');
    expect(
      page.says('40 entries go to somebody else for review, and count once they are approved.'),
      isTrue,
    );
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    final before = _asks(page, _books);
    await page.tap('Hand in');
    expect(page.sent('$_one/hand-in'), isEmpty, reason: 'the server knows which entries are in it');
    expect(page.says('Waiting for review'), isTrue);
    expect(page.says('Prepared by First Clerk'), isTrue);
    expect(page.lines, isNot(contains('Hand in')), reason: 'it is handed in once');
    expect(_asks(page, _books), greaterThan(before), reason: 'the list under it says so as well');
  });

  testWidgets('one line nobody could read keeps the file out, and discarding it needs no reason', (
    tester,
  ) async {
    final broken = _file({
      'may': _may(putAway: true),
      'rows': const {'read': 42, 'new': 41, 'repeated': 0, 'refused': 1},
    });
    final page = await _open(tester, {
      _books: _list([broken]),
      _one: _inFull(
        broken,
        whole: false,
        problems: [
          {
            'line': 1204,
            'column': {'key': 'debit', ...called('Debit', 'مدين')},
            ...said('Write the amount as 1234.50, with no more than four decimals.'),
          },
        ],
      ),
      'POST $_one/close': _inFull(
        _file({
          'state': 'discarded',
          'state_name': called('Discarded', 'متجاهَل'),
          'may': _may(),
          'closed_by': 'First Clerk',
          'closed_at': '2026-12-22T09:00:00Z',
        }),
      ),
    });
    await page.tap('ledger.csv');

    page.inOrder([
      'New 41',
      'Could not be read 1',
      'Line 1204',
      'Debit: Write the amount as 1234.50, with no more than four decimals.',
      'It can be handed in once every line can be read.',
      'Debit comes to 1,250.5 KWD and credit to 1,250.25 KWD.',
    ]);
    expect(page.lines, isNot(contains('Hand in')));

    await page.tap('Discard');
    expect(page.says('The file stays on record as discarded.'), isTrue);
    await page.tap('Discard');
    expect(page.sent('$_one/close'), isEmpty);
    page.inOrder(['Discarded', 'First Clerk, 22 Dec 2026']);
    expect(page.lines, isNot(contains('Discard')), reason: 'it was answered');
  });

  testWidgets('taking one back says why first', (tester) async {
    final page = await _open(tester, {
      _books: _list([_accepted]),
      _one: _inFull(_accepted),
      'POST $_one/withdraw': _inFull(
        _file({
          'state': 'withdrawn',
          'state_name': called('Taken back', 'مسحوب'),
          'may': _may(),
          'closing_reason': 'It was the draft of June.',
          'closed_by': 'First Clerk',
          'closed_at': '2026-12-22T09:00:00Z',
        }),
      ),
    });
    await page.tap('ledger.csv');
    page.inOrder([
      'Prepared by First Clerk',
      'Reviewed by Second Clerk, 21 Dec 2026',
      'Approved by The Owner, 22 Dec 2026',
    ]);
    await page.tap('Take back');
    expect(page.says('Its entries stop counting in every figure.'), isTrue);

    await page.tap('Take back');
    expect(page.says('This is needed first.'), isTrue);
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await page.enter('Why', 'It was the draft of June.');
    await page.tap('Take back');
    expect(page.sent('$_one/withdraw'), {'reason': 'It was the draft of June.'});
    page.inOrder(['Taken back', 'It was the draft of June.']);
  });

  testWidgets('a file with nothing new in it says so', (tester) async {
    final known = _file({
      'may': _may(putAway: true),
      'rows': const {'read': 42, 'new': 0, 'repeated': 42, 'refused': 0},
    });
    final page = await _open(tester, {
      _books: _list([known]),
      _one: {
        'data': {
          ..._inFull(known)['data'] as Json,
          'totals': const <Json>[],
          'lines': const <Json>[],
        },
      },
    });
    await page.tap('ledger.csv');

    expect(page.says('Every entry in it is already in the books.'), isTrue);
    expect(page.says('The first'), isFalse);
  });

  // ─── Adding one ───

  testWidgets('a file is read with the company’s own currency, and is looked at next', (
    tester,
  ) async {
    final files = handsOver(
      ChosenFile(path: fileHere('ledger.csv').path, name: 'ledger.csv', bytes: 2048),
    );
    var added = false;
    final page = await _open(tester, {
      _books: (Asked _) => _list([if (added) _file()]),
      'POST $_books': (Asked _) {
        added = true;

        return (201, _inFull(_file()));
      },
      _one: _inFull(_file()),
    });
    expect(page.says('No file has been read yet.'), isTrue);

    await page.tap('Add a file of entries');
    expect(
      page.says(
        'The file needs these columns: Date and Account code. '
        'It may also have: Reference and Currency.',
      ),
      isTrue,
    );
    await page.tap('Read the file');
    expect(page.says('This is needed first.'), isTrue);

    await page.tap('Choose from files');
    expect(files.offered, ['csv', 'xlsx']);
    await page.enter('Source', 'From the accountant');
    await page.send('Read the file');

    expect(page.sent(_books), {
      'file': 'ledger.csv',
      'currency': 'KWD',
      'source_note': 'From the accountant',
    });
    expect(page.says('Debit and credit both come to'), isTrue, reason: 'its own page is open');
    expect(page.lines, contains('Hand in'));
  });

  testWidgets('a file the server cannot read says why, and nothing is lost of the form', (
    tester,
  ) async {
    handsOver(ChosenFile(path: fileHere('ledger.csv').path, name: 'ledger.csv', bytes: 2048));
    final page = await _open(tester, {
      _books: _list(const []),
      'POST $_books': (
        422,
        {
          'message': 'Nothing was taken in. Some of this needs another look.',
          'message_ar': 'لم يُعتمد شيء.',
          'problems': ['this_file_is_already_in:file'],
          'details': [
            {
              'code': 'this_file_is_already_in:file',
              'en': 'This same file has already been taken in.',
              'ar': 'سبق اعتماد هذا الملف نفسه.',
            },
          ],
        },
      ),
    });
    await page.tap('Add a file of entries');
    await page.tap('Choose from files');
    await page.enter('Source', 'From the accountant');
    await page.send('Read the file');

    expect(page.says('This same file has already been taken in.'), isTrue);
    expect(page.says('ledger.csv'), isTrue);
  });

  // ─── In both languages, and at a larger text size ───

  group('in Arabic', () {
    final broken = _file({
      'may': _may(putAway: true),
      'rows': const {'read': 42, 'new': 41, 'repeated': 11, 'refused': 2},
      'read_by': 'موظف أول',
      'prepared_by': 'موظف أول',
    });
    final answers = <String, Object>{
      _books: _list([broken]),
      _one: _inFull(
        broken,
        problems: [
          {
            'line': 14,
            'column': {'key': 'debit', ...called('Debit', 'مدين')},
            ...said('Write the amount as 1234.50.', 'اكتب المبلغ هكذا: 1234.50.'),
          },
        ],
      ),
    };

    testWidgets('all of it is said, and no figure is turned round', (tester) async {
      final page = await _open(tester, answers, locale: 'ar');
      expect(page.driftingFigures(), isEmpty);
      await page.tap('ledger.csv');

      page.inOrder([
        'جديدة 41',
        'موجودة في الدفاتر من قبل 11',
        'تعذّرت قراءتها 2',
        'السطر 14',
        'مدين: اكتب المبلغ هكذا: 1234.50.',
        'المدين والدائن متساويان',
        '41 قيد',
        '4000 المبيعات',
      ]);
      expect(page.driftingFigures(), isEmpty);
      final english = page.lines.where((line) => RegExp('[A-Za-z]{4,}').hasMatch(line));
      expect(english, everyElement(contains('ledger.csv')));
    });

    for (final locale in const ['ar', 'en']) {
      testWidgets('nothing is cut at one and a half times the text size ($locale)', (tester) async {
        final page = await _open(tester, answers, locale: locale, textScale: 1.5);
        expect(clippedIn(tester, find.byType(Navigator)), isEmpty);
        await page.tap('ledger.csv');

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Navigator)), isEmpty);
      });
    }
  });
}
