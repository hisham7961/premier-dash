/// Records, duties and evidence of a company brought in from a file on a handset.
///
/// Whatever else changes: nothing is taken in that was not looked at, one line that is wrong keeps
/// the whole file out, and what a file has to say comes from the server and not from here.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart';
import 'package:premier_dashboard/ui/screens/legal/add_duty.dart';
import 'package:premier_dashboard/ui/screens/legal/entity_file_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_papers.dart' hide Json;
import 'legal_screen.dart';

const _facts = '/legal/entities/1/facts/from-file';
const _evidence = '/legal/entities/1/evidence/from-file';
const _duties = '/legal/entities/1/obligations/from-file';
const _addDuty = '/legal/entities/1/obligations/choices';

/// As long as a real one.
final _digest = 'ab' * 32;

const _files = ['legal.view', 'legal.manage_documents'];
const _everything = [..._files, 'legal.manage_entities', 'legal.manage_obligations'];

Json _column(String key, String name, String arabic, {bool needed = false}) => {
  'key': key,
  ...called(name, arabic),
  'needed': needed,
};

Json _field(String key, String name, String arabic, [List<Json> choices = const []]) => {
  'key': key,
  ...called(name, arabic),
  'choices': choices,
};

Json _duty(int number, String name, String arabic, String? due) => {
  'number': number,
  ...called(name, arabic),
  'due_on': due,
};

/// What each kind of file has to say, as the server answers before one is chosen.
final _needs = <String, Object>{
  _facts: {
    'data': {
      'columns': [
        _column('fact', 'Kind of record', 'نوع السجل', needed: true),
        _column('effective_from', 'True since', 'بداية السريان', needed: true),
        _column('source_note', 'Source', 'المصدر'),
      ],
      'most_rows': 500,
      'kinds': [
        {
          'key': 'licence',
          ...called('Licences', 'الرخص'),
          'sensitive': false,
          'needs': [_field('label', 'Name', 'الاسم')],
          'may_have': [
            _field('number', 'Number', 'الرقم'),
            _field('size', 'Size', 'الحجم', [called('Small', 'صغيرة'), called('Large', 'كبيرة')]),
          ],
        },
      ],
    },
  },
  _evidence: {
    'data': {
      'columns': [
        _column('duty', 'Duty', 'الالتزام', needed: true),
        _column('reference', 'Reference', 'المرجع', needed: true),
        _column('valid_until', 'Valid until', 'صالح حتى'),
      ],
      'most_rows': 500,
      'proofs': [
        {'key': 'filing_receipt', ...called('Filing receipt', 'إيصال تقديم')},
        {'key': 'document', ...called('Document', 'مستند')},
      ],
      'shows': [
        {'key': 'fulfilment', ...called('Met', 'استوفي')},
        {'key': 'failure', ...called('Not met', 'لم يُستوفَ')},
      ],
      'duties_in_all': 260,
      'duties': [_duty(1201, 'Renew an invented permit', 'تجديد تصريح مخترع', '2027-03-01')],
    },
  },
  _duties: {
    'data': {
      'columns': [
        _column('duty', 'Duty', 'الالتزام', needed: true),
        _column('basis', 'What it rests on', 'ما يستند إليه', needed: true),
        _column('period', 'Period', 'الفترة'),
      ],
      'most_rows': 500,
      'subjects': [called('Licensing', 'التراخيص'), called('Data protection', 'حماية البيانات')],
      'places': [
        {
          'id': 2,
          ...called('Kuwait', 'الكويت'),
          'duties': [
            {...called('An invented return', 'إقرار مخترع'), 'period_key': '2026-Q3'},
          ],
        },
      ],
    },
  },
};

/// The kinds of record as their fields are named wherever a record is shown.
final _kinds = catalogueOf([
  kindOf(
    'licence',
    'Licences',
    'licences',
    [
      fieldOf('label', 'Name', 'text', {'name_ar': 'الاسم', 'required': true}),
      fieldOf('number', 'Number', 'text', {'name_ar': 'الرقم'}),
      fieldOf('expires_on', 'Runs out on', 'date', {'name_ar': 'تنتهي في'}),
    ],
    {'name_ar': 'الرخص'},
  ),
]);

/// What a file was read as. The counts are the server's own, taken from its rows.
Json _read(String holds, List<Json> rows, {List<Json> problems = const []}) {
  int inState(String state) => rows.where((row) => row['state'] == state).length;

  return {
    'data': {
      'holds': holds,
      'file_name': 'records.csv',
      'file_sha256': _digest,
      'counts': {
        'read': rows.length,
        'new': inState('new'),
        'already_here': inState('already_here'),
        'refused': inState('refused'),
      },
      'may_be_taken_in': inState('new') > 0 && inState('refused') == 0,
      'problems': problems,
      'rows': rows,
    },
  };
}

Json _taken(String holds, int added) => {
  'data': {
    'holds': holds,
    'counts': {'read': added, 'new': added, 'already_here': 0, 'refused': 0},
    'may_be_taken_in': true,
    'document': {
      'id': 52,
      'title': 'File of company records, taken in on 23 December 2026',
      'title_ar': 'ملف بيانات الشركة، أُدخل في 23 ديسمبر 2026',
      'title_masked': false,
    },
  },
};

Json _row(int line, String state, Json? shown) => {
  'line': line,
  'state': state,
  'shown': shown,
  'problems': const <Json>[],
};

/// A line that cannot be recorded. The server shows nothing of it but what is wrong.
Json _refused(int line, List<Json> problems) => {
  'line': line,
  'state': 'refused',
  'shown': null,
  'problems': problems,
};

Json _wrong(String code, Json? column, String text, String arabic) => {
  'code': code,
  'column': column,
  ...said(text, arabic),
};

/// The record a line would become. It has no number, because it is not one yet.
Json _licence(String name, String number) =>
    factOf('licence', {'label': name, 'number': number, 'expires_on': '2027-12-31'})..remove('id');

final _notADate = _wrong(
  'not_a_date',
  called('True since', 'بداية السريان'),
  'Write the date as 2026-01-31.',
  'اكتب التاريخ هكذا: 2026-01-31.',
);
final _noSuchKind = _wrong(
  'no_such_kind',
  called('Kind of record', 'نوع السجل'),
  'No kind of record goes by this name.',
  'لا نوع من السجلات بهذا الاسم.',
);

/// The company's page of files, with every kind of them unless [permissions] say less.
Future<LegalScreen> _open(
  WidgetTester tester, {
  String? holds,
  Map<String, Object> answers = const {},
  List<String> permissions = _everything,
  List<Json>? engagements,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.entities,
  answers: {..._needs, '/legal/fact-keys': _kinds, ...answers},
  page: (auth, filters) => EntityFileScreen(
    desk: Desk(
      auth: auth,
      filters: filters,
      entity: (legalEntities()['data'] as List<dynamic>).single as Json,
    ),
    holds: holds,
  ),
  permissions: permissions,
  engagements: engagements,
  locale: locale,
  textScale: textScale,
);

/// Chooses a file that is on this phone, and looks at what is in it.
Future<void> _look(LegalScreen page, {bool arabic = false}) async {
  handsOver(ChosenFile(path: fileHere('records.csv').path, name: 'records.csv', bytes: 120));
  await page.tap(arabic ? 'اختيار من الملفات' : 'Choose from files');
  await page.send(arabic ? 'اطّلع على الملف' : 'Look at the file');
}

Iterable<Asked> _sent(LegalScreen page) => page.asked.where((one) => one.method == 'POST');

void main() {
  // ─── Looking, and then taking in ───

  testWidgets('a file is looked at first, and the one that was looked at is taken in', (
    tester,
  ) async {
    final files = handsOver(
      ChosenFile(path: fileHere('records.csv').path, name: 'records.csv', bytes: 120),
    );
    final page = await _open(
      tester,
      answers: {
        'POST $_facts/look': _read('facts', [
          _row(2, 'new', _licence('Trade licence', 'EXAMPLE-1')),
          _row(3, 'already_here', _licence('Warehouse licence', 'EXAMPLE-2')),
        ]),
        'POST $_facts': _taken('facts', 1),
        ...aroundPapers,
        '/legal/entities/1/documents/52': paper({'id': 52, 'title': 'File of company records'}),
      },
    );
    expect(page.says('First Trading Company W.L.L.'), isTrue);
    expect(page.says('CSV or Excel, up to 500 rows.'), isTrue);
    expect(page.lines, isNot(contains('Look at the file')), reason: 'there is none to look at yet');

    await page.tap('Choose from files');
    expect(files.offered, ['csv', 'xlsx']);
    expect(page.says('records.csv'), isTrue);
    expect(_sent(page), isEmpty, reason: 'choosing a file sends it nowhere');

    await page.send('Look at the file');
    expect(page.sent('$_facts/look'), {'file': 'records.csv'});
    page.inOrder([
      'What the file says',
      '1 record will be added',
      'Each record then stands on your word and on this file',
      'Rows in it',
      'On record already',
      'The records in it',
      'Trade licence',
      'Warehouse licence',
    ]);

    await page.tap('Trade licence');
    page.inOrder(['Trade licence', 'Number', 'EXAMPLE-1', 'Runs out on', '31 Dec 2027']);
    expect(page.says('First Clerk'), isFalse, reason: 'nobody has written it down yet');

    await page.send('Take the file in');
    expect(page.sent(_facts), {'file': 'records.csv', 'file_sha256': _digest});
    page.inOrder(['Taken in', '1 record was added', 'Open the file’s page', 'Open the company']);
    expect(page.lines, isNot(contains('Take the file in')), reason: 'it is taken in once');
    expect(page.says('Trade licence'), isFalse);

    await page.tap('Open the file’s page');
    expect(page.last('/legal/entities/1/documents/52').method, 'GET');
    expect(page.says('File of company records'), isTrue);
  });

  testWidgets('one line that is wrong keeps the whole file out, and says all that is wrong', (
    tester,
  ) async {
    var mended = false;
    final page = await _open(
      tester,
      answers: {
        'POST $_facts/look': (Asked _) => _read('facts', [
          _row(2, 'new', _licence('Trade licence', 'EXAMPLE-1')),
          if (mended)
            _row(3, 'new', _licence('Warehouse licence', 'EXAMPLE-2'))
          else
            _refused(3, [_noSuchKind, _notADate]),
          if (!mended) _refused(1204, [_notADate]),
        ]),
      },
    );
    await _look(page);

    page.inOrder([
      '2 rows need another look',
      'A file is taken in whole or not at all.',
      'Row 3',
      'Kind of record: No kind of record goes by this name.',
      'True since: Write the date as 2026-01-31.',
      // As a spreadsheet numbers it.
      'Row 1204',
      'The records in it',
      'Trade licence',
    ]);
    expect(page.lines, isNot(contains('Take the file in')));
    expect(page.lines, isNot(contains('Look at the file')), reason: 'it was looked at as it is');

    // The same file, put right and chosen again.
    mended = true;
    await _look(page);
    expect(page.says('2 records will be added'), isTrue);
    expect(page.says('Row 3'), isFalse);
    expect(page.lines, contains('Take the file in'));
  });

  testWidgets('a line of names that cannot be read says which names, and no record is shown', (
    tester,
  ) async {
    final page = await _open(
      tester,
      answers: {
        'POST $_facts/look': _read(
          'facts',
          const [],
          problems: [
            {
              'line': 1,
              ..._wrong(
                'no_such_heading',
                called('Licence no.', 'Licence no.'),
                'No column goes by this name. Rename it, or take the column out.',
                'لا عمود بهذا الاسم.',
              ),
            },
            {
              'line': 1,
              ..._wrong(
                'no_such_column',
                called('True since', 'بداية السريان'),
                'The file has no column for this. Its first line has to name its columns.',
                'لا عمود لهذا في الملف.',
              ),
            },
          ],
        ),
      },
    );
    await _look(page);

    page.inOrder([
      'The file cannot be read as it is',
      'Row 1',
      'Licence no.: No column goes by this name.',
      'True since: The file has no column for this.',
    ]);
    expect(page.times('Row 1'), 1, reason: 'both are about the same line');
    expect(page.says('The records in it'), isFalse);
    expect(page.says('Rows in it'), isFalse, reason: 'none was read, which is not a count of none');
    expect(page.lines, isNot(contains('Take the file in')));
  });

  testWidgets(
    'a file that is refused says why beside it, and one that changed is looked at again',
    (tester) async {
      Json because(String problem, String text) => {
        'message': 'Nothing was taken in. Some of this needs another look.',
        'message_ar': 'لم يُدخل شيء.',
        'problems': [problem],
        'details': [
          {'code': problem, 'en': text, 'ar': text},
        ],
      };
      var reads = false;
      final page = await _open(
        tester,
        answers: {
          'POST $_facts/look': (Asked _) => reads
              ? _read('facts', [_row(2, 'new', _licence('Trade licence', 'EXAMPLE-1'))])
              : (422, because('not_a_table:file', 'This could not be read as a table.')),
          'POST $_facts': (Asked _) => (
            422,
            because('not_the_file_you_looked_at:file', 'This is not the file that was looked at.'),
          ),
        },
      );
      await _look(page);
      expect(page.says('This could not be read as a table.'), isTrue);
      expect(page.says('What the file says'), isFalse);

      reads = true;
      await page.send('Look at the file');
      expect(page.says('This could not be read as a table.'), isFalse);
      await page.send('Take the file in');

      expect(page.says('This is not the file that was looked at.'), isTrue);
      expect(page.says('Taken in'), isFalse);
      expect(page.lines, contains('Look at the file'));
      expect(page.lines, isNot(contains('Take the file in')));
    },
  );

  testWidgets('the rows of a long file come a page at a time, out of one answer', (tester) async {
    final page = await _open(
      tester,
      answers: {
        'POST $_facts/look': _read('facts', [
          for (var line = 2; line < 32; line++)
            _row(line, 'new', _licence('Licence $line', 'EXAMPLE-$line')),
        ]),
      },
    );
    await _look(page);

    expect(page.says('30 records will be added'), isTrue);
    expect(page.lines, contains('Licence 26'));
    expect(page.lines, isNot(contains('Licence 27')));

    final before = page.asked.length;
    await page.tap('Load more');
    expect(page.lines, contains('Licence 31'));
    expect(page.asked.length, before);
  });

  // ─── Evidence, and lists of duties ───

  testWidgets('evidence names the duty it is for, and waits for somebody to accept it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      holds: 'evidence',
      answers: {
        'POST $_evidence/look': _read('evidence', [
          _row(2, 'new', {
            'duty': _duty(1201, 'Renew an invented permit', 'تجديد تصريح مخترع', '2027-03-01'),
            'proof': {'key': 'filing_receipt', ...called('Filing receipt', 'إيصال تقديم')},
            'shows': {'key': 'fulfilment', ...called('Met', 'استوفي')},
            'reference': 'EXAMPLE-R-1',
            'occurred_on': '2026-11-20',
            'valid_until': null,
          }),
        ]),
        'POST $_evidence': _taken('evidence', 1),
      },
    );
    await page.tap('The duties a row can name');
    // The number is typed into the file, so it stands without marks between its digits.
    page.inOrder(['Renew an invented permit', '1201', 'The first 1 of 260.']);

    await _look(page);
    expect(page.says('Each piece then waits for somebody to accept it'), isTrue);
    await page.tap('Filing receipt');
    page.inOrder(['The records in it', 'due on 1 Mar 2027', 'Met', '20 Nov 2026']);

    await page.send('Take the file in');
    expect(page.sent(_evidence), {'file': 'records.csv', 'file_sha256': _digest});
    page.inOrder(['1 record was added', 'Whoever decides on evidence', 'Open the duties']);
    expect(page.lines, isNot(contains('Open the company')));
  });

  testWidgets('a duty that a rule describes goes by that rule, and one nobody described does not', (
    tester,
  ) async {
    Json duty(String name, {required bool byRule, String? period, String? due}) => {
      ...called(name),
      'due_on': due,
      'by_rule': byRule,
      'place': called('Kuwait', 'الكويت'),
      'subject': called('Licensing', 'التراخيص'),
      'period_key': period,
      'basis': 'Our own list',
    };
    final page = await _open(
      tester,
      holds: 'duties',
      answers: {
        'POST $_duties/look': _read('duties', [
          _row(2, 'new', duty('An invented return', byRule: true, period: '2026-Q3')),
          _row(3, 'new', duty('Renew an invented permit', byRule: false, due: '2027-03-01')),
        ]),
        'POST $_duties': _taken('duties', 2),
      },
    );
    await page.tap('Duties the rules here describe');
    page.inOrder(['Period, as the file writes it', 'An invented return', '2026-Q3']);

    await _look(page);
    expect(page.times('Described by a rule here'), 1);
    expect(page.says('2 records will be added'), isTrue);
    await page.tap('Renew an invented permit');
    page.inOrder(['Renew an invented permit', 'Due on', '1 Mar 2027', 'Our own list']);

    await page.send('Take the file in');
    expect(page.sent(_duties), {'file': 'records.csv', 'file_sha256': _digest});
    // What a rule describes can be another duty now, and the next file would have to know.
    expect(page.asked.where((one) => one.method == 'GET' && one.path == _duties).length, 2);
  });

  testWidgets('going to another kind of file leaves the one in hand behind', (tester) async {
    final page = await _open(
      tester,
      answers: {
        'POST $_facts/look': _read('facts', [_row(2, 'new', _licence('Trade licence', 'EX-1'))]),
      },
    );
    await _look(page);
    expect(page.says('1 record will be added'), isTrue);

    await page.tap('Evidence');

    expect(page.says('records.csv'), isFalse);
    expect(page.says('1 record will be added'), isFalse);
    expect(page.lines, isNot(contains('Take the file in')));
    expect(page.says('The duties a row can name'), isTrue);
  });

  // ─── Who it is for ───

  testWidgets('each kind of file is for whoever may write what is in it, and file it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      holds: 'facts',
      permissions: const [..._files, 'legal.manage_obligations'],
    );
    expect(page.asked.map((one) => one.path), [_evidence], reason: 'the first that is theirs');
    expect(page.says('Company records'), isFalse);

    for (final permissions in const [
      _files,
      ['legal.view', 'legal.manage_entities', 'legal.manage_obligations'],
    ]) {
      final closed = await _open(tester, permissions: permissions);
      expect(closed.says('Not permitted'), isTrue, reason: '$permissions');
      expect(closed.asked, isEmpty, reason: '$permissions');
    }
  });

  testWidgets('an adviser from outside meets neither the page nor a way to it', (tester) async {
    final page = await _open(
      tester,
      permissions: _everything,
      engagements: [
        engagement({
          'areas': const ['documents', 'corporate', 'obligations'],
        }),
      ],
    );

    expect(page.says('Not permitted'), isTrue);
    expect(page.asked, isEmpty);
  });

  testWidgets('the company’s page leads to it, for whoever may bring something in', (tester) async {
    final answers = recordOf(more: _needs);
    final page = await openCompany(tester, answers, permissions: _everything);
    await page.tap('Bring in from a file');
    expect(page.says('What each kind of record says'), isTrue);
    expect(page.asked.map((one) => one.path), contains(_facts));

    final reader = await openCompany(tester, answers, permissions: _files);
    expect(reader.says('Bring in from a file'), isFalse);
  });

  testWidgets('the form that adds a duty leads to the page for a list of them', (tester) async {
    Future<LegalScreen> form(List<String> permissions) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.status,
        permissions: permissions,
        answers: {
          ..._needs,
          '/legal/fact-keys': _kinds,
          _addDuty: const {
            'data': {
              'places': <Json>[],
              'topics': <Json>[],
              'longest': {'basis': 2000},
            },
          },
        },
        page: (auth, filters) => Builder(
          builder: (context) => Scaffold(
            body: TextButton(
              onPressed: () => addDuty(
                context,
                Desk(
                  auth: auth,
                  filters: filters,
                  entity: (legalEntities()['data'] as List<dynamic>).single as Json,
                ),
              ),
              child: const Text('Open the form'),
            ),
          ),
        ),
      );
      await page.tap('Open the form');

      return page;
    }

    final page = await form(_everything);
    await page.tap('Bring in a list of duties');
    expect(page.says('Duties the rules here describe'), isTrue);
    expect(page.says('The duty was added.'), isFalse);

    final without = await form(const ['legal.view', 'legal.manage_obligations']);
    expect(without.says('What it is called'), isTrue);
    expect(without.says('Bring in a list of duties'), isFalse);
  });

  // ─── In both languages, and at a larger text size ───

  group('with a file that has something of everything,', () {
    final answers = <String, Object>{
      'POST $_facts/look': _read('facts', [
        _row(2, 'new', _licence('رخصة تجارية', '1234')),
        _row(3, 'already_here', _licence('رخصة مستودع', '5678')),
        _refused(4, [_noSuchKind, _notADate]),
      ]),
    };

    testWidgets('Arabic says all of it, and no figure is turned round', (tester) async {
      final page = await _open(tester, answers: answers, locale: 'ar');
      for (final part in const ['ما ينبغي أن يقوله الملف', 'ما يقوله كل نوع من السجلات']) {
        await page.tap(part);
      }
      await _look(page, arabic: true);

      page.inOrder([
        'سطر واحد يحتاج إلى مراجعة',
        'السطر 4',
        'بداية السريان: اكتب التاريخ هكذا: 2026-01-31.',
        'رخصة تجارية',
      ]);
      expect(page.driftingFigures(), isEmpty);
      final english = page.lines.where((line) => RegExp('[A-Za-z]{4,}').hasMatch(line));
      expect(english, everyElement(anyOf(contains('Excel'), contains('records.csv'))));
    });

    for (final arabic in const [true, false]) {
      testWidgets('nothing is cut at one and a half times the text size (Arabic: $arabic)', (
        tester,
      ) async {
        final page = await _open(
          tester,
          answers: answers,
          locale: arabic ? 'ar' : 'en',
          textScale: 1.5,
        );
        await _look(page, arabic: arabic);
        for (final fold in find.byType(ExpansionTile).evaluate().toList()) {
          await tester.ensureVisible(find.byWidget(fold.widget));
          await tester.tap(find.byWidget(fold.widget));
          await page.settle();
        }

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Navigator)), isEmpty);
      });
    }
  });
}
