/// What travels with a contextual question, from the handset.
///
/// The shape is a contract between three parties: this client, the Vue client, and the
/// server's `Subjects` resolver. `backend/resources/js/lib/askAbout.test.mjs` asserts the same
/// keys against the same inputs — if one of the two drifts, one of the two test files fails,
/// which is the only mechanism that keeps §41's "same behaviour on web and on both handsets"
/// from being a sentence in a document.
///
/// The things these tests really protect are three absences: no label, no question text, and
/// no company list. Each would work. That is why each needs a test saying it must not be there.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/ask_about.dart';
import 'package:premier_dashboard/state/app_state.dart';

FiltersController _filters() => FiltersController()
  ..preset = 'last_30_days'
  ..companyIds = {4, 7}
  ..currency = 'KWD'
  ..tax = 'excluding';

const _capability = AskCapability(
  kinds: ['product', 'dashboard'],
  intents: {
    'product': ['analyse', 'explain_change', 'compare_year', 'risks'],
    'dashboard': ['analyse', 'explain_change', 'compare_year', 'risks'],
    'customer': ['analyse'],
  },
  labels: {'analyse': 'Analyse this', 'risks': 'What should worry me?'},
  nouns: {'product': 'product', 'dashboard': 'dashboard'},
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  test('a question from a record carries the kind, the id and the scope on screen', () {
    expect(askContext(const AskSubject(kind: AskSubject.product, id: '412'), _filters()), {
      'kind': 'product',
      'id': '412',
      'range': {'preset': 'last_30_days'},
      'currency': 'KWD',
      'tax': 'excluding',
    });
  });

  test('a custom period carries its two dates, and a preset carries none', () {
    final filters = _filters()
      ..preset = 'custom'
      ..customStart = DateTime(2026, 1, 1)
      ..customEnd = DateTime(2026, 3, 31);

    expect(askContext(const AskSubject(kind: AskSubject.customer, id: '8'), filters)['range'], {
      'preset': 'custom',
      'start': '2026-01-01',
      'end': '2026-03-31',
    });

    expect(askContext(const AskSubject(kind: AskSubject.customer, id: '8'), _filters())['range'], {
      'preset': 'last_30_days',
    });
  });

  test('the dashboard is asked about without an id, because no record is behind it', () {
    final context = askContext(const AskSubject(kind: AskSubject.dashboard), _filters());

    expect(context.containsKey('id'), isFalse);
    expect(context['kind'], 'dashboard');
  });

  test('the record is named by id alone — never by a label the client wrote', () {
    final context = askContext(
      const AskSubject(kind: AskSubject.product, id: '412', label: 'Nitrile gloves'),
      _filters(),
    );

    // A label in the request is a caption the server cannot verify. It reads the name off the
    // record instead and returns it on the stored question, which is what the chip draws.
    expect(context.containsKey('label'), isFalse);
    expect(context.containsKey('reference'), isFalse);
  });

  test('the companies are not sent at all', () {
    final context = askContext(const AskSubject(kind: AskSubject.product, id: '412'), _filters());

    // The server intersects every question with the reader's own grants. A list here would be
    // either ignored or a claim — and a client that sends one invites the next reader of this
    // code to believe it was honoured.
    expect(context.containsKey('companies'), isFalse);
    expect(context.containsKey('company_ids'), isFalse);
  });

  test('no question text is composed on the client', () {
    for (final kind in const ['product', 'customer', 'order', 'invoice', 'dashboard', 'report']) {
      final context = askContext(AskSubject(kind: kind, id: '1'), _filters());

      expect(
        context.keys.where(
          (key) => !const ['kind', 'id', 'range', 'currency', 'tax'].contains(key),
        ),
        isEmpty,
        reason: '$kind sent something beyond the subject and its scope',
      );
    }
  });

  test('a contract is asked about by its number alone', () {
    const contract = AskSubject(kind: AskSubject.agreement, id: '7', label: 'Supply agreement');

    expect(askContext(contract, _filters()), {'kind': 'agreement', 'id': '7'});
  });

  test('a currency sitting on its default is left out rather than guessed', () {
    final filters = _filters()..currency = null;

    expect(
      askContext(
        const AskSubject(kind: AskSubject.product, id: '1'),
        filters,
      ).containsKey('currency'),
      isFalse,
    );
  });

  test('only the kinds the server named draw a button', () {
    expect(_capability.offers('product'), isTrue);
    expect(_capability.offers('customer'), isFalse);
    expect(_capability.offers('nonsense'), isFalse);
  });

  test('a kind the reader may not open offers no actions, even when the catalogue lists some', () {
    // `customer` has intents in the catalogue and is absent from `kinds`: this reader lacks the
    // permission. Reading the catalogue without checking the kinds would draw four buttons
    // that every one of them refuses.
    expect(_capability.intentsFor('customer'), isEmpty);
    expect(_capability.intentsFor('product'), [
      'analyse',
      'explain_change',
      'compare_year',
      'risks',
    ]);
  });

  test('nothing blows up before the capability report has arrived', () {
    expect(AskCapability.none.offers('product'), isFalse);
    expect(AskCapability.none.intentsFor('product'), isEmpty);
    expect(AskCapability.none.labelFor('analyse'), 'analyse');
    expect(AskCapability.none.nounFor('product'), 'product');
  });

  test('the button label is the server’s word, in the reader’s language', () {
    expect(_capability.labelFor('risks'), 'What should worry me?');
    // An action the server offered but did not label falls back to its key rather than to a
    // sentence this file invented, so a missing label is visible instead of plausible.
    expect(_capability.labelFor('compare_year'), 'compare_year');
  });

  test('the capability report is read by key, and an unknown shape yields nothing', () {
    final parsed = AskCapability.from(const {
      'kinds': ['product'],
      'intents': {
        'product': ['analyse'],
      },
      'labels': {'analyse': 'حلّل هذا'},
      'nouns': {'product': 'المنتج'},
    });

    expect(parsed.offers('product'), isTrue);
    expect(parsed.labelFor('analyse'), 'حلّل هذا');
    expect(parsed.nounFor('product'), 'المنتج');
    expect(AskCapability.from(const {}).kinds, isEmpty);
  });

  test('the subject chip is read off the stored question, dates and all', () {
    final chip = AskedAboutChip.from(const {
      'kind': 'product',
      'id': '412',
      'label': 'Nitrile gloves',
      'reference': 'GLV-1',
      'range': {'preset': 'last_30_days', 'start': '2026-11-15', 'end': '2026-12-14'},
      'currency': 'KWD',
      'tax': 'excluding',
    });

    expect(chip, isNotNull);
    expect(chip!.label, 'Nitrile gloves');
    expect(chip.reference, 'GLV-1');
    // Strengthened: this asserted `'2026-11-15 → 2026-12-14'`, the raw interpolation, and
    // so held the defect in place. Two bare ISO dates around an arrow bypass `Formats`
    // altogether, and a right-to-left paragraph swaps their two numeric runs — the line
    // then reads end-to-start with the arrow pointing away from the end date. The period is
    // now localised and carried as one isolated run, and the assertions say so in both
    // languages rather than naming one byte sequence.
    final english = chip.periodText(const Formats('en'));
    expect(english, isNotNull);
    expect(english, contains('15 Nov 2026'));
    expect(english, contains('14 Dec 2026'));
    expect(
      english,
      startsWith(Formats.firstStrongIsolate),
      reason: 'one isolate around the whole range is the only form that holds the order',
    );
    expect(english, endsWith(Formats.popDirectionalIsolate));
    expect(english, isNot(contains('→')), reason: 'an arrow asserts a direction it cannot keep');

    final arabic = chip.periodText(const Formats('ar'));
    expect(arabic, contains('نوفمبر'), reason: 'it went through the formatter');
    expect(arabic, contains('ديسمبر'));

    expect(chip.currency, 'KWD');

    // A question asked without a subject has no chip, and a half-formed range has no period
    // rather than a dash with one date on one side of it.
    expect(AskedAboutChip.from(null), isNull);
    expect(
      AskedAboutChip.from(const {'kind': 'product', 'label': 'X'})?.periodText(const Formats('en')),
      isNull,
    );
  });

  test('two subjects are the same subject only when the kind and the id both match', () {
    const product = AskSubject(kind: AskSubject.product, id: '1');

    expect(product.sameAs(const AskSubject(kind: AskSubject.product, id: '1')), isTrue);
    expect(product.sameAs(const AskSubject(kind: AskSubject.product, id: '2')), isFalse);
    // The same id under a different kind is a different record. Without this the sheet would
    // carry one record's thread onto another — and the thread is sent to the model.
    expect(product.sameAs(const AskSubject(kind: AskSubject.customer, id: '1')), isFalse);
    expect(product.sameAs(null), isFalse);
  });
}
