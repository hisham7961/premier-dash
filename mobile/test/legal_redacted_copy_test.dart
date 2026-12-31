/// A copy of a paper without some of its words, made on a handset.
///
/// Whatever else changes: a passage is marked wherever it stands before anything is made, what is
/// left is read once more, and neither the name of the copy nor the reason for it says what was
/// taken out.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/redaction.dart';
import 'package:premier_dashboard/ui/screens/legal/document_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/redacted_copy_screen.dart';

import 'layout_fit.dart';
import 'legal_advice.dart' show ar, en, enCount, option, worded;
import 'legal_papers.dart';
import 'legal_screen.dart';

const _one = '/legal/entities/1/documents/1';
const _copies = '$_one/redacted-copies';
const _clerk = ['legal.view', 'legal.manage_documents', 'legal.view_sensitive_parties'];

/// Two pages. The supplier is named on both, and not always in the same letters.
const _agreement =
    'Supply agreement between First Trading Company and Example Supplier.\n'
    'Example Supplier delivers every month.\n'
    '\fThe price is agreed every year.\n'
    'Signed for example  supplier by their director.\n';

const _bilingual =
    'اتفاق توريد بين شركة الأولى ومؤسسة أمثلة.\n'
    'تسلّم مؤسسة امثله البضاعة كل شهر.\n'
    'Supply agreement with Example Supplier.\n'
    '\fوقّع عن مُؤسسة أمثلة مديرها.\n';

/// The words of the paper, as the server sends them to choose from.
Json _read(String? words, {List<Json> inTheWay = const [], int most = 200}) => {
  'data': {
    'id': 1,
    'title': 'Supply agreement',
    'title_ar': 'اتفاق التوريد',
    'version': 1,
    'words': words,
  },
  'meta': {
    'kinds': [
      option('person', 'A person', 'شخص'),
      option('amount', 'An amount', 'مبلغ'),
      option('commercial', 'Something commercial', 'أمر تجاري'),
    ],
    'most_passages': most,
    'means': worded(
      'The words are not covered over; they are not in the file.',
      'لا تُغطّى الكلمات، بل لا تكون في الملف أصلاً.',
    ),
    'in_the_way': inTheWay,
  },
};

Json _refusal(String code, String text, String textAr) => {
  'message': text,
  'message_ar': textAr,
  'problems': [code],
  'details': [
    {'code': code, 'en': text, 'ar': textAr},
  ],
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object words, {
  Map<String, Object> more = const {},
  String locale = 'en',
  double textScale = 1,
  Size size = const Size(390, 6000),
}) {
  // In somebody's hand: only there are marked words let go of once something else is pressed.
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);

  return openLegalScreen(
    tester,
    LegalModule.documents,
    page: (auth, filters) => RedactedCopyScreen(
      // The app tells the server which language it is read in, and reads its refusals in that.
      desk: Desk(
        auth: auth..setApiLocale(locale),
        filters: filters,
        entity: (legalEntities()['data'] as List).first as Json,
      ),
      id: 1,
    ),
    answers: {...aroundPapers, '$_one/words': words, ...more},
    permissions: _clerk,
    locale: locale,
    textScale: textScale,
    size: size,
  );
}

String _plain(String words) => words.replaceAll(RegExp('[\u2066-\u2069]'), '');

Iterable<EditableTextState> _sheets(WidgetTester tester) => tester.stateList<EditableTextState>(
  find.descendant(of: find.byType(SelectableText), matching: find.byType(EditableText)),
);

/// The words to choose from, page by page as they are drawn.
List<String> _drawn(WidgetTester tester) => [
  for (final sheet in _sheets(tester)) _plain(sheet.textEditingValue.text),
];

/// What stands under a black bar in them, in order.
List<String> _struck(WidgetTester tester) => [
  for (final sheet in tester.widgetList<SelectableText>(find.byType(SelectableText)))
    for (final piece in sheet.textSpan!.children!.cast<TextSpan>())
      if (piece.style?.backgroundColor != null) _plain(piece.text!),
];

/// Marks the words from [first] to the end of [last], as holding one and pulling its end does.
Future<void> _markUp(LegalScreen page, String first, [String? last]) async {
  for (final sheet in _sheets(page.tester)) {
    final value = sheet.textEditingValue;
    final from = value.text.indexOf(first);
    if (from < 0) continue;

    final end = last ?? first;
    sheet.userUpdateTextEditingValue(
      value.copyWith(
        selection: TextSelection(
          baseOffset: from,
          extentOffset: value.text.indexOf(end, from) + end.length,
        ),
      ),
      SelectionChangedCause.longPress,
    );

    return page.settle();
  }
  fail('the words do not say "$first"');
}

void main() {
  testWidgets('the words stand as they were read, with nothing taken out until somebody says so', (
    tester,
  ) async {
    final page = await _open(tester, _read(_agreement));

    expect(page.says('Supply agreement'), isTrue);
    expect(_drawn(tester), hasLength(2), reason: 'a page of the paper is a sheet here');
    expect(_drawn(tester).first, contains('Example Supplier.\nExample Supplier delivers'));
    expect(_struck(tester), isEmpty);
    expect(page.says(en('legal.redaction.nothingYet')), isTrue);
    expect(page.says(en('legal.redaction.asCopied')), isFalse, reason: 'there is nothing to read');
  });

  testWidgets('a word that is held is marked, and offered to be taken out', (tester) async {
    final page = await _open(tester, _read(_agreement));
    final sheet = _sheets(tester).first;
    final from = sheet.textEditingValue.text.indexOf('Supplier');
    final box = sheet.renderEditable.getRectForComposingRange(
      TextRange(start: from, end: from + 'Supplier'.length),
    )!;

    await tester.longPressAt(sheet.renderEditable.localToGlobal(box.center));
    await page.settle();
    expect(page.lines, contains('Supplier'));

    await page.tap(en('legal.redaction.takeSelected'));
    expect(_struck(tester), ['Supplier', 'Supplier', 'supplier']);
  });

  testWidgets('words marked once are taken out wherever they stand', (tester) async {
    final page = await _open(tester, _read(_agreement));

    await _markUp(page, 'Example Supplier');
    expect(page.lines, contains('Example Supplier'));
    // Changing one's mind leaves nothing behind.
    await tester.tap(find.byTooltip(en('legal.redaction.keep')));
    await page.settle();
    expect(page.says(en('legal.redaction.takeSelected')), isFalse);
    expect(_struck(tester), isEmpty);

    await _markUp(page, 'Example Supplier');
    await page.tap(en('legal.redaction.takeSelected'));

    expect(_struck(tester), ['Example Supplier', 'Example Supplier', 'example  supplier']);
    expect(page.says(enCount('legal.redaction.places', 3)), isTrue);
    expect(page.says(en('legal.redaction.takeSelected')), isFalse);
    expect(page.says(en('legal.redaction.asCopied')), isTrue);
  });

  testWidgets('words marked over the end of a line are found', (tester) async {
    final page = await _open(tester, _read(_agreement));

    await _markUp(page, 'Supplier.', 'delivers');
    expect(page.lines, contains('Supplier. Example Supplier delivers'));
    await page.tap(en('legal.redaction.takeSelected'));

    expect(_struck(tester), ['Supplier.\nExample Supplier delivers']);
  });

  testWidgets('words that are typed are taken out too, and what cannot be is told why', (
    tester,
  ) async {
    final page = await _open(tester, _read(_agreement, most: 1));
    Future<void> type(String words) async {
      await page.enter(en('legal.redaction.typed'), words);
      await page.tap(en('legal.redaction.take'));
    }

    await page.tap(en('legal.redaction.typed'));
    await type('x');
    expect(page.says(en('legal.redaction.tooShort')), isTrue);
    await type('Another Supplier');
    expect(page.says(en('legal.redaction.notThere')), isTrue);
    expect(_struck(tester), isEmpty);

    await type(' EXAMPLE supplier ');
    expect(_struck(tester), hasLength(3));
    expect(page.says(en('legal.redaction.notThere')), isFalse);

    // The same again is no second passage, and one more is more than a copy may leave out.
    await type('EXAMPLE supplier');
    expect(page.says(en('legal.redaction.most', {'n': 1})), isFalse);
    await type('director');
    expect(page.says(en('legal.redaction.most', {'n': 1})), isTrue);
    expect(_struck(tester), hasLength(3));
  });

  testWidgets('what was chosen is listed, to be called something else or left in after all', (
    tester,
  ) async {
    final page = await _open(tester, _read(_agreement));
    await _markUp(page, 'Example Supplier');
    await page.tap(en('legal.redaction.takeSelected'));
    await _markUp(page, 'director');
    await page.tap(en('legal.redaction.takeSelected'));

    await page.tap(enCount('legal.redaction.places', 4));
    expect(page.reads(['Example Supplier', enCount('legal.redaction.stands', 3)]), isTrue);
    expect(page.reads(['director', enCount('legal.redaction.stands', 1)]), isTrue);

    // The last of them is the one named last.
    await page.tap(en('legal.redaction.keep'));
    expect(page.says('director'), isFalse);
    expect(_struck(tester), hasLength(3), reason: 'the page beneath follows at once');

    await page.tap(en('legal.redaction.keep'));
    expect(page.says(en('app.close')), isFalse, reason: 'there is nothing left to list');
    expect(_struck(tester), isEmpty);
    expect(page.says(en('legal.redaction.nothingYet')), isTrue);
  });

  testWidgets('what is left is read once more, and then the copy is made of it', (tester) async {
    final page = await _open(
      tester,
      _read(_agreement),
      more: {
        'POST $_copies': paper({'id': 7, 'title': 'Agreement for review'}),
        '/legal/entities/1/documents/7': paper({'id': 7, 'title': 'Agreement for review'}),
      },
    );
    await _markUp(page, 'Example Supplier');
    await page.tap(en('legal.redaction.takeSelected'));
    await page.tap(enCount('legal.redaction.places', 3));
    // What it is stands on it, and is changed there.
    await page.tap('A person');
    await page.tap('Something commercial');
    await page.tap(en('app.close'));

    await page.tap(en('legal.redaction.asCopied'));
    await page.tap(en('legal.redaction.means'));
    expect(page.says('they are not in the file'), isTrue);
    expect(page.lines.where((line) => line.toLowerCase().contains('example')), isEmpty);
    final left = [
      for (final text in tester.widgetList<Text>(find.byType(Text)))
        if (text.textSpan case final span?) _plain(span.toPlainText(includeSemanticsLabels: false)),
    ].join('\n');
    expect(left, contains('First Trading Company and $redactionMark.\n$redactionMark delivers'));
    expect(left, contains('Signed for $redactionMark by their director.'));
    expect(page.says(en('legal.redaction.removed')), isTrue, reason: 'a mark is read out as words');

    await page.tap(en('legal.redaction.make'));
    expect(page.says(en('legal.redaction.subtitle')), isTrue, reason: 'said beside what does it');
    // Neither what the copy is called nor why it was made may say what is not in it.
    await page.tap(en('legal.redaction.make'));
    expect(page.says(en('legal.frame.needed')), isTrue);
    await page.enter(en('legal.redaction.reason'), 'Example supplier asked for it');
    await page.tap(en('legal.redaction.make'));
    expect(page.says(en('legal.redaction.stillSaid')), isTrue);
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await page.enter(en('legal.redaction.reason'), 'The supplier is not theirs to know');
    await page.enter(
      '${en('legal.redaction.name')} (${en('legal.frame.inEnglish')})',
      'Agreement for review',
    );
    await page.tap(en('legal.redaction.make'));

    expect(page.last(_copies).body, {
      'passages': [
        {'text': 'Example Supplier', 'kind': 'commercial'},
      ],
      'reason': 'The supplier is not theirs to know',
      'title': 'Agreement for review',
    });
    expect(find.byType(DocumentScreen), findsOneWidget);
    expect(page.says('Agreement for review'), isTrue);
    expect(page.says(en('legal.redaction.made')), isTrue);
    expect(find.byType(RedactedCopyScreen), findsNothing);
  });

  testWidgets('a copy that could not be made says why, and nothing that was chosen is lost', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _read(_agreement),
      more: {
        'POST $_copies': (
          422,
          _refusal(
            'still_there',
            'A passage could still be read in the finished copy.',
            'ما زال مقطع مقروءاً في النسخة.',
          ),
        ),
      },
    );
    await _markUp(page, 'Example Supplier');
    await page.tap(en('legal.redaction.takeSelected'));
    await page.tap(en('legal.redaction.asCopied'));
    await page.tap(en('legal.redaction.make'));
    await page.enter(en('legal.redaction.reason'), 'Not theirs to know');
    await page.tap(en('legal.redaction.make'));

    expect(page.says('A passage could still be read in the finished copy.'), isTrue);
    expect(find.text('Not theirs to know'), findsOneWidget, reason: 'what was written stays');
    await page.tap(en('app.cancel'));
    // The way back goes from the copy to the paper, and asks before what was chosen is lost.
    await tester.binding.handlePopRoute();
    await page.settle();
    expect(_struck(tester), hasLength(3));
    await tester.binding.handlePopRoute();
    await page.settle();
    expect(page.says(en('app.leaving.lost')), isTrue);
    await page.tap(en('app.leaving.stay'));
    expect(_struck(tester), hasLength(3));
  });

  testWidgets('how often words stand in the paper is said before they are taken out of it', (
    tester,
  ) async {
    final page = await _open(tester, _read(_agreement));

    await _markUp(page, 'Example Supplier');
    expect(page.says(enCount('legal.redaction.stands', 3)), isTrue);
    await tester.tap(find.byTooltip(en('legal.redaction.keep')));
    await page.settle();

    await page.tap(en('legal.redaction.typed'));
    await page.enter(en('legal.redaction.typed'), 'director');
    expect(page.says(enCount('legal.redaction.stands', 1)), isTrue);
    expect(_struck(tester), isEmpty);
  });

  testWidgets('a paper without words says what is in the way and asks for nothing', (tester) async {
    final page = await _open(
      tester,
      _read(
        null,
        inTheWay: [
          worded('A scan needs its text recognised first.', 'تحتاج الصورة إلى قراءة نصها أولاً.'),
        ],
      ),
    );

    expect(page.says('A scan needs its text recognised first.'), isTrue);
    expect(page.says(en('legal.redaction.choose')), isFalse);
    expect(page.says(en('legal.redaction.nothingYet')), isFalse);
  });

  testWidgets('words that are withheld, not here or out of reach are each told apart', (
    tester,
  ) async {
    final withheld = await _open(tester, (
      403,
      _refusal(
        'words_withheld',
        'The document can name people you may not see.',
        'قد يذكر المستند أشخاصاً لا يحق لك معرفتهم.',
      ),
    ));
    expect(withheld.says('Not permitted'), isTrue);
    expect(withheld.says('The document can name people you may not see.'), isTrue);

    final elsewhere = await _open(tester, 404);
    expect(elsewhere.says(en('legal.document.notFoundTitle')), isTrue);
    expect(elsewhere.says('Something went wrong'), isFalse);

    final failed = await _open(tester, 500);
    expect(failed.says('Something went wrong'), isTrue);
    expect(failed.says('Try again'), isTrue);
  });

  testWidgets('in Arabic a paper in both languages reads each line its own way', (tester) async {
    final page = await _open(
      tester,
      _read(_bilingual),
      locale: 'ar',
      more: {
        'POST $_copies': (
          422,
          _refusal('nothing_left', 'Nothing would be left of the text.', 'لن يبقى من النص شيء.'),
        ),
      },
    );

    // Every line stands between marks of its own, whatever language the line before it was in.
    for (final sheet in _sheets(tester)) {
      for (final line in sheet.textEditingValue.text.split('\n')) {
        expect(line, allOf(startsWith('\u2068'), endsWith('\u2069')));
      }
    }

    await page.tap(ar('legal.redaction.typed'));
    await page.enter(ar('legal.redaction.typed'), 'مؤسسة أمثلة');
    await page.tap(ar('legal.redaction.take'));
    await page.tap(ar('app.close'));
    // Whatever the letters, the vowel marks or the word it is part of.
    expect(_struck(tester), ['مؤسسة أمثلة', 'مؤسسة امثله', 'مُؤسسة أمثلة']);
    expect(page.says('حُذفت 3 مواضع'), isTrue);

    await page.tap('حُذفت 3 مواضع');
    expect(page.reads(['مؤسسة أمثلة', 'في 3 مواضع']), isTrue);
    expect(page.says('شخص'), isTrue);
    await page.tap(ar('app.close'));

    await page.tap(ar('legal.redaction.asCopied'));
    await page.tap(ar('legal.redaction.means'));
    expect(page.says('لا تُغطّى الكلمات، بل لا تكون في الملف أصلاً.'), isTrue);
    expect(page.says('Supply agreement with Example Supplier.'), isTrue);
    expect(page.says('أمثلة'), isFalse);
    expect(page.driftingFigures(), isEmpty);

    await page.tap(ar('legal.redaction.make'));
    await page.enter(ar('legal.redaction.reason'), 'لا شأن للقارئ باسمها');
    await page.tap(ar('legal.redaction.make'));
    expect(page.says('لن يبقى من النص شيء.'), isTrue);
  });

  testWidgets('large type on a small phone fits, from the first word to the last question', (
    tester,
  ) async {
    for (final locale in const ['en', 'ar']) {
      String say(String key) => locale == 'ar' ? ar(key) : en(key);
      final page = await _open(
        tester,
        _read(locale == 'ar' ? _bilingual : _agreement),
        locale: locale,
        textScale: 1.5,
        size: const Size(360, 640),
      );
      void fits(String what) =>
          expect(clippedIn(tester, find.byType(MaterialApp)), isEmpty, reason: '$locale: $what');

      fits('choosing');
      await page.tap(say('legal.redaction.typed'));
      await page.enter(say('legal.redaction.typed'), locale == 'ar' ? 'أمثلة' : 'Example Supplier');
      // It is below the edge of so small a screen, and is scrolled to before it is pressed.
      await tester.ensureVisible(find.text(say('legal.redaction.take')));
      await tester.pump();
      await page.tap(say('legal.redaction.take'));
      fits('what was typed');
      await page.tap(say('app.close'));
      fits('what was taken out');
      await page.tap(locale == 'ar' ? 'حُذفت 3 مواضع' : enCount('legal.redaction.places', 3));
      fits('the list of it');
      await page.tap(say('app.close'));
      await page.tap(say('legal.redaction.asCopied'));
      fits('what is left');
      await page.tap(say('legal.redaction.make'));
      await page.tap(say('legal.redaction.make'));
      expect(page.says(say('legal.frame.needed')), isTrue, reason: '$locale: the last questions');
    }
  });

  testWidgets('the words just marked fit at the foot of a page in large type', (tester) async {
    final page = await _open(
      tester,
      _read(_agreement),
      textScale: 1.5,
      size: const Size(360, 3000),
    );
    await _markUp(page, 'Example Supplier');

    expect(page.says(en('legal.redaction.takeSelected')), isTrue);
    expect(clippedIn(tester, find.byType(MaterialApp)), isEmpty);
  });

  testWidgets('a paper offers it to whoever files papers here, and to nobody from outside', (
    tester,
  ) async {
    Future<LegalScreen> read(
      Json answer, {
      List<String> permissions = _clerk,
      List<Json>? engagements,
    }) => openLegalScreen(
      tester,
      LegalModule.documents,
      page: (auth, filters) => DocumentScreen(
        desk: Desk(
          auth: auth,
          filters: filters,
          entity: (legalEntities()['data'] as List).first as Json,
        ),
        id: 1,
      ),
      answers: {...aroundPapers, _one: answer, '$_one/words': _read(_agreement)},
      permissions: permissions,
      engagements: engagements,
    );
    final mayBe = paper({'may_be_redacted': true, 'redacted_copies': const <Json>[]});

    final page = await read(mayBe);
    await page.tap(en('legal.redaction.copies'));
    expect(page.says(en('legal.redaction.noCopies')), isTrue);
    await page.tap(en('legal.redaction.makeOne'));
    expect(_drawn(tester), hasLength(2));

    // What was made meanwhile is on the paper's own page when somebody comes back to it.
    final before = page.asked.where((one) => one.path == _one).length;
    await tester.pageBack();
    await page.settle();
    expect(page.asked.where((one) => one.path == _one).length, greaterThan(before));

    final gone = await read(paper({'may_be_redacted': false}));
    expect(gone.says('Trade licence'), isTrue);
    expect(gone.says(en('legal.redaction.copies')), isFalse, reason: 'its file is not to be had');
    final reader = await read(mayBe, permissions: ['legal.view']);
    expect(reader.says('Trade licence'), isTrue);
    expect(reader.says(en('legal.redaction.copies')), isFalse, reason: 'they only read');
    final outside = await read(
      mayBe,
      engagements: [
        engagement({
          'permissions': ['legal.view', 'legal.manage_documents'],
        }),
      ],
    );
    expect(outside.says('Trade licence'), isTrue);
    expect(outside.says(en('legal.redaction.copies')), isFalse);
  });
}
