/// Contracts that are being written, on a handset: one draft, and the list it stands in.
///
/// A person is named for the words they saved themselves. What the legal officer drew up says that it
/// did, on the page of the draft and in the list, and not who let it work.
library;

import 'dart:ui' show Locale;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/contract_texts.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'legal_papers.dart' show Json;
import 'legal_screen.dart';

const _list = '/legal/entities/1/contract-texts';

const _mark = {'code': 'contracts', 'en': 'Contracts to draft', 'ar': 'عقود تحتاج إلى مسودة'};

Json _called(String name, String nameAr) => {'name': name, 'name_ar': nameAr};

/// A saved version. One that nobody wrote was drawn up by the legal officer.
Json _version(int number, String? writer) => {
  'version': number,
  'how': writer == null ? 'composed' : 'written',
  'how_label': writer == null
      ? _called(
          'Put together from the template and what is on record',
          'جُمعت من القالب ومما هو مسجّل',
        )
      : _called('Written by a person', 'كتبها شخص'),
  'written_by': writer,
  'by_the_officer': writer == null,
  'written_at': '2026-12-${19 + number}T08:00:00+00:00',
  'open_places': 0,
  'by_model': 0,
  'approved': false,
  'erased_at': null,
};

/// A draft as the list of drafts gives it, with who wrote its newest version.
Json _row(Json newest, [Json over = const {}]) => {
  'id': 6,
  'legal_entity_id': 1,
  'kind': 'draft',
  'title': 'Example services contract',
  'title_ar': 'عقد خدمات مثال',
  'masked': false,
  'contract_type': 'service',
  'contract_type_label': _called('Service', 'خدمة'),
  'language': 'en',
  'language_label': _called('English', 'الإنجليزية'),
  'state': 'in_work',
  'state_label': _called('In work', 'قيد الكتابة'),
  'version': newest['version'],
  'version_in_use': null,
  'open_places': 0,
  'by_model': 0,
  for (final name in const ['written_by', 'by_the_officer', 'written_at']) name: newest[name],
  'template': null,
  'contract': null,
  ...over,
};

/// The same with its words, for somebody who may only read it.
Json _whole(List<Json> versions, [Json over = const {}]) => {
  'data': {
    ..._row(versions.first),
    'from_the_officer': null,
    'withheld_because': null,
    'erased_at': null,
    'clauses': [
      {
        'key': 'c1',
        'heading': 'What is supplied',
        'heading_ar': null,
        'text': 'Example cleaning of one office.',
        'text_ar': null,
        'by': 'template',
        'by_label': _called('From the template', 'من القالب'),
        'model': null,
        'taken_over_by': null,
        'taken_over_at': null,
        'rests_on': null,
      },
    ],
    'open': {'places': <Json>[], 'unwritten': <Json>[]},
    'filled': <Json>[],
    'on_record': <Json>[],
    'in_the_way': <Json>[],
    'approval': null,
    'versions': versions,
    'paper': null,
    'may_make_its_paper': false,
    'signed_paper': null,
    'ended_at': null,
    'ended_by': null,
    'ended_because': null,
    'made_by': 'Example writer',
    'may_write': false,
    'rules': <Json>[],
    'model': null,
    ...over,
  },
};

Future<LegalScreen> _open(
  WidgetTester tester,
  String address,
  Map<String, Object> answers, {
  String locale = 'en',
}) => openLegalScreen(
  tester,
  LegalModule.documents,
  answers: {
    '/legal/contract-words': {'data': <String, Object>{}},
    ...answers,
  },
  page: (auth, filters) => legalRecord(Uri.parse(address), auth, filters)!,
  locale: locale,
);

Future<LegalScreen> _draft(WidgetTester tester, Json answer, {String locale = 'en'}) =>
    _open(tester, '/legal/documents/contracts/6?entity=1', {'$_list/6': answer}, locale: locale);

void main() {
  test('an open place nobody has a second name for stands once, in the language that is read', () {
    Json place(String name, String? key, List<String> languages) => {
      'name': name,
      'key': key,
      'called': {'en': name, 'ar': name},
      'languages': languages,
    };
    List<String> named(String language, List<Json> places) => [
      for (final one in placesRead(Strings(Locale(language)), places)) '${one['name']}',
    ];
    final days = place('Days of the visits', null, ['en']);
    final inArabic = place('أيام الزيارات', null, ['ar']);
    final value = place('Contract value', 'value', ['en', 'ar']);

    expect(named('en', [days, inArabic, value]), ['Days of the visits', 'Contract value']);
    expect(named('ar', [days, inArabic, value]), ['أيام الزيارات', 'Contract value']);
    // One that only the other language leaves open is not passed over.
    expect(named('ar', [days, value]), ['Days of the visits', 'Contract value']);
  });

  testWidgets('a draft the legal officer drew up says so, and only later versions name a person', (
    tester,
  ) async {
    final its = {'from_the_officer': fromTheOfficer(because: _mark), 'made_by': null};
    final page = await _draft(
      tester,
      _whole([_version(2, 'Example writer'), _version(1, null)], its),
    );

    expect(page.says('Example services contract'), isTrue);
    expect(
      page.says(
        'Made by the legal officer on 20 Dec 2026, while it went through: Contracts to draft.',
      ),
      isTrue,
    );
    expect(page.says('Version 2 by Example writer, 21 Dec 2026'), isTrue);
    await page.tap('Earlier versions');
    expect(page.says('Version 1 by the legal officer, 20 Dec 2026'), isTrue);

    final arabic = await _draft(tester, _whole([_version(1, null)], its), locale: 'ar');
    expect(arabic.says('أنشأه المسؤول القانوني في'), isTrue);
    expect(arabic.says('كتبها المسؤول القانوني في'), isTrue);

    final theirs = await _draft(tester, _whole([_version(1, 'Example writer')]));
    expect(theirs.says('Version 1 by Example writer'), isTrue);
    expect(theirs.says('the legal officer'), isFalse);
  });

  testWidgets('the list of drafts names the legal officer where it wrote the newest words', (
    tester,
  ) async {
    final page = await _open(tester, '/legal/documents/contracts?entity=1', {
      _list: (Asked asked) {
        final rows = asked.query['kind'] == 'draft'
            ? [
                _row(_version(1, null)),
                _row(_version(1, 'Example writer'), {
                  'id': 7,
                  'title': 'Example lease',
                  'title_ar': 'إيجار مثال',
                }),
              ]
            : <Json>[];

        return <String, Object?>{
          'data': rows,
          'meta': {
            'legal_entity_id': 1,
            'total': rows.length,
            'page': 1,
            'per_page': 25,
            'last_page': 1,
            'open': {'drafts': 2, 'templates': 0},
            'begin': null,
          },
        };
      },
    });

    expect(page.says('Contracts that are being written, one draft for each.'), isTrue);
    expect(page.says('Example services contract'), isTrue);
    expect(page.times('Version 1 by the legal officer'), 1);
    expect(page.times('Version 1 by Example writer'), 1);
  });
}
