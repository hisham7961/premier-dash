/// What the pages about products read out of an answer, and which word of it reassures or warns.
///
/// The rules are the web's (`resources/js/lib/legalProducts.js`), so that both clients say the same
/// thing about the same file.
library;

import '../core/formats.dart';
import '../core/money.dart';
import '../l10n/countries.dart';
import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'duties.dart' show saidOf;
import 'json.dart';
import 'papers.dart';

Signal standingSignal(Object? state) => switch (state) {
  'registered' || 'no_registration_required' => Signal.positive,
  'registration_in_progress' => Signal.info,
  'registration_incomplete' || 'no_record_held' => Signal.warning,
  'registration_suspended' || 'registration_withdrawn' => Signal.danger,
  _ => Signal.none,
};

Signal requirementSignal(Object? state) => switch (state) {
  'met' => Signal.positive,
  'lapsed' || 'not_met' => Signal.danger,
  'not_recorded' || 'unknown' => Signal.warning,
  'for_a_person' => Signal.info,
  _ => Signal.none,
};

Signal paperSignal(Object? status) => switch (status) {
  'approved' => Signal.positive,
  'submitted' => Signal.info,
  'suspended' || 'expired' || 'withdrawn' => Signal.danger,
  _ => Signal.none,
};

Signal verdictSignal(Object? verdict) => switch (verdict) {
  'permitted' => Signal.positive,
  'prohibited' => Signal.danger,
  'requires_substantiation' => Signal.warning,
  _ => Signal.none,
};

/// A document a market asks for and nobody holds is worse than one it does not ask for.
Signal safetySignal(Json row) => switch (row['state']) {
  'held' => Signal.positive,
  'stale' => Signal.warning,
  'absent' when row['required_by'] != null => Signal.danger,
  _ => Signal.none,
};

Signal severitySignal(Object? severity) => switch (severity) {
  'serious' => Signal.warning,
  'life_threatening' || 'fatal' => Signal.danger,
  _ => Signal.none,
};

// A case is not good news in any state, so none of them is green.
Signal reportSignal(Object? state) => switch (state) {
  'recorded' => Signal.warning,
  'under_assessment' => Signal.info,
  _ => Signal.none,
};

Signal recallSignal(Object? state) => switch (state) {
  'open' => Signal.danger,
  'investigating' || 'acting' => Signal.warning,
  _ => Signal.none,
};

/// The files of a summary in the three groups a reader acts on.
({int supported, int unfinished, int troubled}) fileCounts(Object? statuses) {
  final counts = mapOf(statuses);
  int sum(List<String> codes) =>
      codes.fold(0, (total, code) => total + ((counts[code] as num?)?.toInt() ?? 0));

  return (
    supported: sum(['registered', 'no_registration_required']),
    unfinished: sum(['not_researched', 'no_record_held', 'registration_in_progress']),
    troubled: sum(['registration_incomplete', 'registration_suspended', 'registration_withdrawn']),
  );
}

/// How long is left, or how long ago it was.
Said timeLeft(Strings strings, Object? raw) {
  final days = (raw as num?)?.toInt() ?? 0;

  return (
    text: days == 0
        ? strings('legal.shared.today')
        : days < 0
        ? strings.plural('legal.shared.daysAgo', -days)
        : strings.plural('legal.shared.days', days),
    tone: days < 0
        ? Urgency.danger
        : days <= 30
        ? Urgency.warning
        : null,
  );
}

/// What runs out, by its own name where it has one and by its family where it has not.
String paperName(Strings strings, Json row) {
  final kind = row['kind'];
  final family = strings('legal.products.what.${row['what']}');

  return switch (row['what']) {
    'document' => strings.or('legal.products.file.paperKind.$kind', family),
    'safety_document' => strings.or('legal.products.file.safetyKind.$kind', family),
    'site_certificate' => strings.or('legal.products.parties.kind.$kind', family),
    'party' => strings.or('legal.products.role.$kind', family),
    'import_restriction' => strings.or('legal.products.file.limitKind.$kind', family),
    _ => family,
  };
}

/// What ended, or ends soon enough for somebody to be asked for the next one, by the number of its
/// row. Three months is also how far ahead the list of what runs out looks.
Map<int, Json> endingSoon(Json file, String what) => {
  for (final row in rowsOf(file['expiry']))
    if (row['what'] == what && ((row['days'] as num?) ?? 0) <= 90) idOf(row['id']): row,
};

/// `70.000000` as it was meant: `70`.
String? plainDecimal(Object? value) => value == null
    ? null
    : '$value'.contains('.')
    ? '$value'.replaceFirst(RegExp(r'\.?0+$'), '')
    : '$value';

const _asked = [
  'not_met',
  'lapsed',
  'not_recorded',
  'unknown',
  'for_a_person',
  'met',
  'does_not_apply',
];

/// Whether something a market asks still wants somebody.
bool isOpen(Json ask) => !const ['met', 'does_not_apply'].contains(ask['state']);

/// What a market asks, the open ones first.
List<Json> asksInOrder(Object? rows) {
  final all = rowsOf(rows);

  return [
    for (final state in _asked)
      for (final row in all)
        if (row['state'] == state) row,
    for (final row in all)
      if (!_asked.contains(row['state'])) row,
  ];
}

/// What a rule names, in the reader's words: an element of a label, a language, an ingredient and
/// how much of it there may be. Null where it names nothing.
String? asksAbout(Strings strings, Json ask) {
  final (names, limit, unit) = (ask['names'], plainDecimal(ask['limit']), ask['unit']);
  if (names == null) return null;

  final words = named(switch (ask['subject']) {
    'label_element' => strings.or('legal.products.element.$names', '$names'),
    'label_language' => languageName(strings, names),
    'party' => strings.or('legal.products.role.$names', '$names'),
    'safety_document' => strings.or('legal.products.file.safetyKind.$names', '$names'),
    _ => '$names',
  });
  if (limit == null) return words;

  final most = unit == 'percent'
      ? strings('legal.products.file.limit', {'n': limit})
      : named('$limit $unit');

  return '$words: $most';
}

/// What more there is to say of a question left open than that nobody has answered it.
Set<String> whyOpen(Strings strings, Json ask) => {
  if (ask['state'] == 'unknown')
    for (final gap in rowsOf(ask['gaps']))
      if (gap['reason'] != 'nobody_recorded_it') ?inLanguage(strings, gap['text'], gap['text_ar']),
};

/// The schemes the approved rules of a market name in which the product has no class today.
List<String> schemesWithoutAClass(Json file) {
  final held = {
    for (final row in rowsOf(file['classifications']))
      if (row['standing'] == 'now') '${row['scheme']}'.toLowerCase(),
  };

  return [
    for (final scheme in listOf(file['schemes_asked_for']))
      if (!held.contains('$scheme'.toLowerCase())) '$scheme',
  ];
}

/// The safety documents, those a market asks for first, and of those the ones to see to.
List<Json> safetyInOrder(Object? rows) {
  const rank = {'stale': 0, 'held': 1, 'absent': 2};

  return rowsOf(rows)..sort((a, b) {
    final asked = (b['required_by'] == null ? 0 : 1) - (a['required_by'] == null ? 0 : 1);

    return asked != 0 ? asked : (rank[a['state']] ?? 3) - (rank[b['state']] ?? 3);
  });
}

/// Every recall and every report of harm of one product, the newest first.
List<({bool isRecall, Json row, String on})> happenedTo(Json product) => [
  for (final row in rowsOf(product['recalls']))
    (isRecall: true, row: row, on: '${row['opened_at'] ?? ''}'),
  for (final row in rowsOf(product['adverse_events']))
    (isRecall: false, row: row, on: '${row['reported_on'] ?? ''}'),
]..sort((a, b) => b.on.compareTo(a.on));

/// Whether somebody still has to do something about it.
bool isOpenCase(({bool isRecall, Json row, String on}) one) =>
    one.isRecall ? one.row['is_settled'] != true : one.row['state'] != 'closed';

List<({bool isRecall, Json row, String on})> openCases(Json product) =>
    happenedTo(product).where(isOpenCase).toList();

// ─── Which product to see to first ───

/// What a market file lacks, in the words the file itself has for it, and how much it wants
/// attention.
(String, Signal) lackState(Strings strings, Json lack) => switch ((lack['status'], lack['state'])) {
  // Sold there with no file at all, so there is none to say how it stands.
  _ when lack.containsKey('file_id') && lack['file_id'] == null => (
    strings('legal.products.trade.soldNoFile'),
    Signal.danger,
  ),
  (final String status, _) => (strings('legal.products.state.$status'), standingSignal(status)),
  (_, final String state) => (
    strings('legal.products.file.states.$state'),
    requirementSignal(state),
  ),
  _ => (strings('legal.products.first.notInForce'), Signal.danger),
};

/// The paper it lacks, by the name it has in the file.
String lackedPaper(Strings strings, Json lack) => strings(
  lack['what'] == 'licence'
      ? 'legal.products.file.paperKind.health_licence'
      : 'legal.products.file.paperKind.market_registration',
);

bool _isShown(Json account, String part) => mapOf(account[part])['withheld'] == null;

/// What decides the order, as far as the reader may know it.
String orderOf(Strings strings, Json account) => strings(switch ((
  purchases: _isShown(account, 'purchases'),
  sales: _isShown(account, 'sales'),
)) {
  (purchases: true, sales: true) => 'legal.products.first.order.demand',
  (purchases: true, sales: false) => 'legal.products.first.order.orders',
  (purchases: false, sales: true) => 'legal.products.first.order.sales',
  (purchases: false, sales: false) => 'legal.products.first.order.open',
});

/// What the order rests on, and what of it this reader is not shown.
List<String> whatItRestsOn(Strings strings, Formats formats, Json account) {
  final sales = mapOf(account['sales']);
  String day(String name) => formats.date('${sales[name]}');

  return {
    if (_isShown(account, 'sales'))
      strings('legal.products.first.period', {'from': day('from'), 'to': day('to')}),
    if (sales['read_from'] != null)
      strings('legal.products.first.readFrom', {'on': day('read_from')}),
    ?saidOf(strings, sales['withheld']),
    ?saidOf(strings, mapOf(account['purchases'])['withheld']),
    if (account['without_a_file'] == null) strings('legal.products.first.unopenedWithheld'),
  }.toList();
}

/// Why a product stands where it does, what decided it first. The lines of one company stand
/// together, under its name where the account has several.
List<({String? company, List<String> lines})> standsFor(
  Strings strings,
  Formats formats,
  Json row,
  Json account,
) {
  final several = listOf(account['companies']).length > 1;
  final outlook = rowsOf(row['outlook']);
  String amount(Object? figure, Object? unit) =>
      [plainDecimal(figure), named(unit)].nonNulls.where((word) => word.isNotEmpty).join(' ');
  String said(String key, Map<String, Object?> args) => strings('legal.products.first.$key', args);

  final ofCompanies = [
    for (final one in outlook)
      (
        company: several ? one['company'] as String? : null,
        lines: [
          if (one['order'] case final order?)
            said('orderNow', {'what': amount(order, one['unit'])})
          else if (one['order_by'] case final on?)
            said('orderBy', {'on': formats.date('$on')}),
          if (one['per_day'] case final pace?) said('perDay', {'what': amount(pace, one['unit'])}),
          if (one['runs_out_on'] case final on?) said('lasts', {'on': formats.date('$on')}),
        ],
      ),
  ];
  final ofAll = (
    company: null as String?,
    lines: [
      if (row['running_low'] == true) strings('legal.products.first.low'),
      if (row['sales'] case final Map<dynamic, dynamic> place)
        said('rank', {
          'rank': formats.count(place['rank'] as num?),
          'ranked': formats.count(mapOf(account['sales'])['ranked'] as num?),
          'share': '${formats.decimal(Decimal.tryParse('${place['share']}'))}%',
        })
      else if (_isShown(account, 'sales'))
        strings('legal.products.first.notSold'),
    ],
  );

  return [
    if (outlook.any((one) => one['order'] != null)) ...[
      ...ofCompanies,
      ofAll,
    ] else ...[
      ofAll,
      ...ofCompanies,
    ],
  ].where((part) => part.lines.isNotEmpty).toList();
}
