/// What was recorded about business across borders, and what the rules made of it, in words.
///
/// The rules are the web's (`crossBorder.js` and `agreements.js` in `resources/js/lib`), so that
/// both clients say the same thing about the same record. Nothing here works anything out.
library;

import '../core/formats.dart';
import '../core/money.dart';
import '../l10n/countries.dart';
import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'filing_period.dart';
import 'json.dart';
import 'legal_products.dart' show plainDecimal;
import 'metric.dart';
import 'papers.dart';

extension Span on FilingPeriod {
  /// The days it covers, as a request says them.
  Json get span => {'from': from, 'to': to};
}

const directions = ['export', 'import', 'domestic', 'between_other_countries', 'undetermined'];
const supplyKinds = ['goods', 'service', 'electronically_supplied'];
const dataCategories = ['personal', 'sensitive_personal', 'not_personal'];
const presenceKinds = [
  'office',
  'warehouse',
  'factory',
  'retail_outlet',
  'project_site',
  'personnel',
  'agent',
  'server',
];
const partyBases = ['common_ownership', 'control', 'common_key_management', 'group_membership'];
const partyFacts = ['tax_residency', 'beneficial_owner'];
const flows = ['sold', 'bought', 'received', 'paid'];
const paymentKinds = ['dividend', 'interest', 'royalty', 'service_fee'];
const reliefMethods = ['credit', 'exemption'];
const agreementKinds = ['loan', 'shared_expense', 'management_fee', 'royalty', 'dividend'];
const agreementSides = ['provider', 'receiver'];
const dayCounts = ['actual_365', 'actual_360', 'thirty_360'];
const allocationBases = ['headcount', 'revenue', 'usage', 'fixed_key'];
const priceBases = ['fixed', 'cost_plus', 'share_of_revenue', 'share_of_sales'];
const evidencePurposes = [
  'contract',
  'rate_benchmark',
  'service_rendered',
  'allocation_basis',
  'invoice',
  'settlement',
  'other',
];
const pricingMethods = [
  'comparable_uncontrolled_price',
  'resale_price',
  'cost_plus',
  'transactional_net_margin',
  'profit_split',
  'other',
];

/// Why a list out of an entity's books is not all there is, as the server says it, or null where it is.
String? ofItsBooks(Strings strings, Json meta) {
  if (meta['books_are_whole'] != false) return null;
  final books = mapOf(meta['books']);

  return inLanguage(strings, books['said'], books['said_ar']) ??
      strings('legal.crossBorder.supply.booksPartial');
}

/// What stands for a count where an entity has no books to count in: the reason, as a figure that is
/// not there. Null where it has some. Nothing found in books that do not exist is not nought.
Metric? withoutBooks(Json meta) {
  final books = mapOf(meta['books']);

  return books['are_there'] == false
      ? Metric.from({
          'state': 'unavailable',
          'detail': books['said'],
          'detail_ar': books['said_ar'],
        })
      : null;
}

/// The parts of the books an entity's dealings are read from, in the order they are shown.
const dealingParts = ['sales', 'received', 'paid', 'own_entities'];

/// Those of them this reader's role opens.
List<String> partsOpen(Json parts) => [
  for (final part in dealingParts)
    if (mapOf(parts[part])['is_open'] == true) part,
];

/// Whom something was sold to. The last is everybody of whom Odoo does not say, on neither side.
const customerKinds = ['business', 'individual', 'not_known'];

/// What a line was added up from, counted. Of sales the invoices and the credit notes, which take
/// money back and no sale.
String countedIn(Strings strings, String part, Json cell) {
  String of(String what, int count) => strings.plural('legal.crossBorder.dealing.$what', count);
  final documents = (cell['documents'] as num).toInt();
  final invoices = (cell['invoices'] as num?)?.toInt();
  if (invoices == null) {
    return of(const ['received', 'paid'].contains(part) ? 'payments' : 'documents', documents);
  }

  return together(strings, [
    if (invoices > 0 || documents == invoices) of('invoices', invoices),
    if (documents > invoices) of('creditNotes', documents - invoices),
  ]);
}

String _whyMissing(Strings strings, Object? amount) =>
    Metric.from(amount).refusalText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
    strings('metric.unavailable');

/// A category keeps the name Odoo gave it, and only the lines of our own go on in the middle of one.
String _linesNamed(Strings strings, List<Json> lines) => together(strings, [
  for (final (at, line) in lines.indexed)
    switch (labelOf(strings, line['called'], '')) {
      final called when at == 0 || mapOf(line['called'])['ar'] == null => called,
      final called => amidLine(called),
    },
]);

/// Why none of what was sold and bought can be told, or null where some of it can: one reason that
/// holds for all of it, or that this reader's role opens none of it.
String? whyNothingIsTraded(Strings strings, List<Json> lines) {
  final open = lines.where((line) => line['is_open'] == true).toList();
  if (open.isEmpty) return strings('legal.crossBorder.traded.closed');

  final reasons = {
    for (final line in open)
      mapOf(line['amount'])['state'] == 'unavailable' ? _whyMissing(strings, line['amount']) : null,
  };

  return reasons.length == 1 ? reasons.single : null;
}

/// What stands beneath some lines of it: why a figure is missing, each reason once, and what is not
/// open to this reader.
List<String> tradedNotes(Strings strings, List<Json> lines) {
  final missing = <String, List<Json>>{};
  for (final line in lines) {
    if (mapOf(line['amount'])['state'] != 'unavailable') continue;
    missing.putIfAbsent(_whyMissing(strings, line['amount']), () => []).add(line);
  }
  // A part is closed with the line it is a part of, which says so for both.
  final closed = [
    for (final line in lines)
      if (line['is_open'] == false && line['is_part'] != true) line,
  ];

  return [
    for (final MapEntry(key: why, value: those) in missing.entries)
      strings('legal.crossBorder.traded.about', {'name': _linesNamed(strings, those), 'what': why}),
    if (closed.isNotEmpty)
      strings('legal.crossBorder.dealing.withheld', {'names': _linesNamed(strings, closed)}),
  ];
}

/// Sales by category as lines: each category, then the smaller ones together, then what is filed
/// under none.
List<Json> categoryRows(Strings strings, Json categories) {
  final others = mapOrNull(categories['others']);
  final none = mapOrNull(categories['none']);

  return [
    for (final row in rowsOf(categories['rows']))
      {
        'called': {'en': row['category']},
        'amount': row['amount'],
      },
    if (others != null)
      {
        'called': {
          'en': strings.plural(
            'legal.crossBorder.traded.otherCategories',
            (others['count'] as num).toInt(),
          ),
        },
        'amount': others['amount'],
      },
    if (none != null)
      {
        'called': {'en': strings('legal.crossBorder.traded.noCategory')},
        ...none,
      },
  ];
}

/// The kinds of agreement something is paid under, so that a tax may be withheld from it.
const paidUnder = ['loan', 'management_fee', 'royalty', 'dividend'];

/// Where it goes says nothing about whether anything is wrong: only an open question has a colour.
Signal directionSignal(Object? direction) =>
    direction == 'undetermined' ? Signal.warning : Signal.none;

/// An answer is never green: a rule that applies is information, and one that does not is no
/// clearance.
Signal answerSignal(Json answer) => switch (answer) {
  {'status': 'determined', 'outcome': 'prohibited' || 'restricted'} => Signal.danger,
  {'status': 'determined'} => Signal.info,
  _ => Signal.warning,
};

Signal pricingSignal(Object? state) => switch (state) {
  'draft' => Signal.warning,
  'approved' => Signal.positive,
  _ => Signal.none,
};

Signal linkSignal(Object? state) => switch (state) {
  'requested' => Signal.warning,
  'in_force' => Signal.positive,
  _ => Signal.none,
};

Signal treatySignal(Object? coverage) => switch (coverage) {
  'recorded_and_not_in_force' => Signal.warning,
  'in_force' => Signal.positive,
  _ => Signal.none,
};

Signal versionSignal(Object? state) => switch (state) {
  'verified' => Signal.warning,
  'active' => Signal.positive,
  _ => Signal.none,
};

/// `{amount, currency, decimals}` as a page prints a figure, or null where there is none.
Metric? figureOf(Object? money) => switch (mapOrNull(money)) {
  final one? => Metric(
    state: MetricState.ok,
    raw: one['amount'],
    currency: '${one['currency']}',
    decimals: (one['decimals'] as num?)?.toInt(),
  ),
  null => null,
};

/// An amount inside a line of text. Where it stands by itself it is a `MoneyText`.
String amountText(Strings strings, Object? money) => switch (mapOrNull(money)) {
  final one? => named(
    '${Formats(strings.locale.languageCode).money(Decimal.tryParse(one['amount']), decimals: (one['decimals'] as num?)?.toInt() ?? 2)} ${one['currency']}',
  ),
  null => '',
};

String? percentText(Object? value) => value == null ? null : named('${plainDecimal(value)}%');

/// A figure of a pricing file in the unit it was measured in: `22%`, `1.5 KWD`.
String? measured(Object? value, Object? unit) {
  if (value == null) return null;
  final (plain, said) = (plainDecimal(value), '${unit ?? ''}'.trim());

  return named(
    const ['%', 'percent'].contains(said.toLowerCase()) ? '$plain%' : '$plain $said'.trim(),
  );
}

/// One recorded value, or null where nobody recorded one.
String? recordedText(Strings strings, String field, Object? value) {
  if (value == null || value == '') return null;

  return switch (field) {
    'customer_is_a_business' ||
    'has_premises' ||
    'agent_concludes_contracts' ||
    'recipient_is_beneficial_owner' => strings('legal.crossBorder.${value == true ? 'yes' : 'no'}'),
    'supply_kind' => strings('legal.crossBorder.moves.$value'),
    'data_category' => strings('legal.crossBorder.data.$value'),
    'presence_kind' => strings('legal.crossBorder.presence.kind.$value'),
    'payment_kind' => strings('legal.crossBorder.payment.$value'),
    _ when field.endsWith('_country') => countryName(strings, value),
    _ when field.endsWith('_percent') => percentText(value),
    _ => value is num ? Formats(strings.locale.languageCode).count(value) : named(value),
  };
}

/// What an answer came to, or null where it came to nothing yet. Where a supply is taxed is a
/// country, and the rest are words.
String? outcomeText(Strings strings, Json answer) {
  final outcome = answer['outcome'];
  if (outcome == null) return null;

  return answer['question'] == 'place_of_supply'
      ? countryName(strings, outcome)
      : strings('legal.crossBorder.answer.outcome.$outcome');
}

/// What a person concluded, in the words of the question that was asked.
String conclusionText(Strings strings, Object? question, Object? says) => strings(
  question == 'permanent_establishment'
      ? 'legal.crossBorder.presence.conclusion.$says'
      : 'legal.crossBorder.answer.conclusion.$question.$says',
);

/// "From Kuwait to Oman", as much of it as is known.
String? routeText(Strings strings, Object? countries) {
  final known = mapOf(countries);
  String? name(String field) => countryName(strings, known[field]);
  final (from, to) = (name('dispatch_country'), name('destination_country'));
  final (supplier, customer) = (name('supplier_country'), name('customer_country'));

  return switch ((from, to, supplier, customer)) {
    (final from?, final to?, _, _) => strings('legal.crossBorder.supply.fromTo', {
      'from': from,
      'to': to,
    }),
    (final from?, _, _, _) => strings('legal.crossBorder.supply.fromOnly', {'from': from}),
    (_, _, final from?, final to?) => strings('legal.crossBorder.supply.parties', {
      'from': from,
      'to': to,
    }),
    _ => null,
  };
}

/// What has not been recorded, by its name on these pages. Null where nothing is missing.
String? missingText(Strings strings, Object? fields) => listOf(fields).isEmpty
    ? null
    : strings('legal.crossBorder.supply.missing', {
        'names': together(strings, [
          for (final field in listOf(fields)) strings('legal.crossBorder.field.$field'),
        ]),
      });

/// What is known about a related party, in one line.
String partyFactText(Strings strings, Json fact) => switch (fact) {
  {'withheld': true} => strings('legal.crossBorder.party.factKind.${fact['kind']}'),
  {'kind': 'tax_residency'} => strings('legal.crossBorder.party.fact.tax_residency', {
    'place': countryName(strings, fact['country_code']),
  }),
  {'holds': true} => strings('legal.crossBorder.party.fact.beneficial_owner'),
  _ => strings('legal.crossBorder.party.fact.not_beneficial_owner'),
};

/// Whose name it is, or that this reader is not shown it.
String partyName(Strings strings, Object? party) => switch (mapOf(party)['name']) {
  final String name when name.isNotEmpty => named(name),
  _ => strings('legal.crossBorder.party.withheld'),
};

/// What an agreement is called. Whoever typed that often named the other side in it, so somebody who
/// may not be told who that is reads the kind of agreement in its place.
String agreementName(Strings strings, Json one) => switch (one['title']) {
  final String name when name.isNotEmpty => name,
  _ => strings('legal.crossBorder.agreement.kind.${one['kind']}'),
};

/// The terms this kind of agreement has, each with its name. What nobody filled in is left out.
List<({String term, String label, String value, String? note})> termsOf(
  Strings strings,
  Object? terms,
) {
  final held = mapOf(terms);
  final formats = Formats(strings.locale.languageCode);
  String? said(String term, Object value) => switch (term) {
    'principal' || 'gross_amount' => amountText(strings, value),
    'annual_rate_percent' || 'price_rate_percent' => percentText(value),
    'day_count' => strings('legal.crossBorder.agreement.dayCount.$value'),
    'allocation_basis' => strings('legal.crossBorder.agreement.basis.$value'),
    'price_basis' => strings('legal.crossBorder.agreement.price.$value'),
    'shareholding' =>
      mapOf(value)['withheld'] == true
          ? strings('legal.shared.withheld')
          : percentText(mapOf(value)['percentage']),
    _ => formats.date('$value'),
  };

  return [
    for (final term in const [
      'principal',
      'annual_rate_percent',
      'day_count',
      'allocation_basis',
      'price_basis',
      'price_rate_percent',
      'declared_on',
      'payable_on',
      'gross_amount',
      'shareholding',
    ])
      if (held[term] case final value?)
        (
          term: term,
          label: strings('legal.crossBorder.agreement.term.$term'),
          value: said(term, value as Object) ?? '',
          note: term == 'shareholding' && mapOf(value)['is_confirmed'] != true
              ? strings('legal.crossBorder.agreement.holding.unconfirmed')
              : null,
        ),
  ];
}
