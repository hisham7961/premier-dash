/// What the pages about a group of companies read out of an answer: the words the server sends with
/// each code, how a state is marked, the rows of a report, and which page settles what one waits for.
///
/// The rules are the web's (`resources/js/lib/consolidation.js`), so that both clients say the same
/// of the same group.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'json.dart';
import 'metric.dart';
import 'papers.dart';

/// The pages of a group, under the names their addresses have.
enum GroupPart {
  reports,
  matches,
  entries,
  structures('structure'),
  policies('policy'),
  charts('chart');

  const GroupPart([this.governs]);

  /// What the server calls the version in force. Null where nothing of the kind governs alone.
  final String? governs;

  /// Written by one person and approved by another.
  bool get isPaper => this == entries || governs != null;

  static GroupPart? at(String? name) => values.asNameMap()[name];

  /// The kinds of which one version governs at a time.
  static const governing = [structures, policies, charts];
}

/// What is chosen from: the value that is sent, its name, and what tells it from another of that name.
typedef Named = (String value, String name, String? detail);

// ─── Words ───

String codeOf(Object? word) => '${mapOf(word)['code'] ?? ''}';

/// One of the server's words, `{code, en, ar}`, in the reader's language.
String said(Strings strings, Object? word) =>
    inLanguage(strings, mapOf(word)['en'], mapOf(word)['ar']) ?? '';

/// The same where it stands alone: some of them were written to stand inside a sentence.
String asCell(Strings strings, Object? word) {
  final words = said(strings, word);

  return words.isEmpty ? words : '${words[0].toUpperCase()}${words.substring(1)}';
}

/// The same inside a sentence, where it was written to stand alone.
String inSentence(Strings strings, Object? word) {
  final words = said(strings, word);

  return amidLine(words);
}

List<Named> choicesOf(Strings strings, Object? words) => [
  for (final word in rowsOf(words)) (codeOf(word), asCell(strings, word), null),
];

/// Two Odoo accounts may each hold a company of the same name, so where there are several each says
/// which it is in.
List<Named> companyChoices(Strings strings, List<Json> companies) {
  final accounts = accountsBehind(companies);

  return [
    for (final company in companies)
      (
        '${company['id']}',
        accounts.length > 1 && company['connection'] != null
            ? strings('consolidation.inAccount', {
                'company': named(company['name']),
                'account': named(mapOf(company['connection'])['name']),
              })
            : named(company['name']),
        null,
      ),
  ];
}

/// The Odoo accounts these companies are kept in, each once.
List<Named> accountsBehind(List<Json> companies) => {
  for (final company in companies)
    if (mapOrNull(company['connection']) case final account?)
      '${account['id']}': ('${account['id']}', named(account['name']), null),
}.values.toList();

/// The name of a company in a report, or that it is one this reader does not hold.
String companyIn(Strings strings, Object? company) => switch (company) {
  {'name': final Object name} => named(name),
  _ => strings('consolidation.notYours'),
};

// ─── How something stands ───

const _signals = <String, Signal>{
  // A paper
  'waiting': Signal.warning,
  'approved': Signal.positive,
  'refused': Signal.danger,
  // A report
  'running': Signal.info,
  'completed': Signal.positive,
  'withheld': Signal.warning,
  'failed': Signal.danger,
  // A check
  'agrees': Signal.positive,
  'differs': Signal.danger,
};

Signal signalOf(Object? word) => _signals[codeOf(word)] ?? Signal.none;

/// Two documents that are not one dealing are nothing to look into, unlike a paper that was refused.
Signal matchSignal(Object? state) => switch (codeOf(state)) {
  'candidate' => Signal.warning,
  'verified' => Signal.positive,
  _ => Signal.none,
};

bool isWorkedOut(Json report) => codeOf(report['state']) == 'completed';

/// How a report stands: whether it is there, and what is wrong with it if it is.
List<(String, Signal)> standingOf(Strings strings, Json report) => [
  (said(strings, report['state']), signalOf(report['state'])),
  if (isWorkedOut(report)) ...[
    if (report['is_complete'] != true) (strings('consolidation.report.incomplete'), Signal.warning),
    if (report['is_reconciled'] != true)
      (strings('consolidation.report.unreconciled'), Signal.danger),
  ],
];

// ─── What something waits for ───

const _settledOn = <String, GroupPart>{
  'no_structure': GroupPart.structures,
  'no_structure_before': GroupPart.structures,
  'not_in_the_structure': GroupPart.structures,
  'kept_twice': GroupPart.structures,
  'investment_not_said': GroupPart.structures,
  'no_policy': GroupPart.policies,
  'no_way_to_measure_other_owners': GroupPart.policies,
  'year_ends_apart': GroupPart.policies,
  'no_accounts': GroupPart.charts,
  'accounts_not_placed': GroupPart.charts,
  'entry_in_another_currency': GroupPart.entries,
  'investment_not_taken_out': GroupPart.entries,
  'stock_may_hold_a_profit': GroupPart.entries,
  'still_inside': GroupPart.entries,
  'paid_out_of_its_equity': GroupPart.entries,
  'may_be_paid_out': GroupPart.entries,
  'entry_names_one_that_is_not_there': GroupPart.entries,
  'entry_left_out': GroupPart.entries,
  'entry_on_no_account': GroupPart.entries,
  'entry_says_not_whose': GroupPart.entries,
  'entry_takes_too_much': GroupPart.entries,
  'entries_do_not_name_both': GroupPart.entries,
  'entries_set_against_nothing': GroupPart.entries,
  'dealings_changed': GroupPart.matches,
  'dealings_left_in': GroupPart.matches,
  'dealings_may_be_inside': GroupPart.matches,
  'may_be_inside': GroupPart.matches,
};

/// The page of the group where a reason is settled, or null where it is settled elsewhere.
GroupPart? settledOn(Json reason) => _settledOn[reason['code']];

const _listedUnder = {
  'dealings_changed': 'verified',
  'dealings_may_be_inside': 'contacts',
  'may_be_inside': 'contacts',
};

/// The list on that page it is found in, where that is not the first one.
String? listedUnder(Json reason) => _listedUnder[reason['code']];

// ─── Two documents, and whom each is with ───

const _lookedInto = {
  'changed_since',
  'contact_not_settled',
  'contact_not_recognised',
  'with_somebody_else',
  'in_books_that_do_not_count',
};

/// Whether what is said of a pair is something to look into before it is verified.
bool isOpen(Json remark, Json match) =>
    _lookedInto.contains(remark['code']) && match['counts'] != true;

bool _isOrMayBeWith(Json document, Object? company) {
  final wanted = _idIn(company);

  return wanted != null &&
      [document['with'], ...rowsOf(document['may_be'])].any((other) => _idIn(other) == wanted);
}

/// Whether each of two documents names the company of the other, or may do so. Any other two are
/// never one dealing.
bool areWithEachOther(Json one, Json other) =>
    _isOrMayBeWith(one, other['company']) && _isOrMayBeWith(other, one['company']);

/// Two companies can lack the same thing, and it is said once.
List<Json> onceEach(Iterable<Json> reasons) =>
    {for (final reason in reasons) '${reason['en']}': reason}.values.toList();

/// Why each company of a report is not in it whole: why one is left out first, then what it lacks.
List<Json> reasonsOf(Json company) => [
  ?mapOrNull(company['left_out']),
  ...rowsOf(company['reasons']),
];

// ─── The group and its reader ───

/// Whether this reader may open that page of the group. One that could only refuse is not offered.
bool opensPart(Json group, GroupPart part) {
  final figures = mapOf(group['may'])['see_figures'] == true;

  return switch (part) {
    GroupPart.reports => true,
    GroupPart.matches => figures,
    GroupPart.entries => figures && group['holds_all'] == true,
    _ => group['holds_all'] == true,
  };
}

/// What a combined view can be asked of: less than the whole group where there is less to choose, and
/// the whole of it for whoever holds the whole of it.
List<String> reachesOf(Json group) {
  final companies = rowsOf(group['companies']);
  final accounts = accountsBehind(companies).length;

  return [
    if (group['holds_all'] == true) 'group',
    'company',
    if (companies.length > 1) 'companies',
    if (accounts > 1) 'connection',
    if (accounts > 2) 'connections',
  ];
}

// ─── Days ───

/// The day or the month a rate is of, as it is written: `2026-03-31` or `2026-03`.
String stretchOf(Strings strings, Object? period) {
  final formats = Formats(strings.locale.languageCode);
  final written = '${period ?? ''}';

  return written.length == 7 ? formats.bucket(written, 'month') : formats.date(written);
}

/// The day a rate was given on, where it is older than the day or the month it stands for.
String? olderRate(Json rate) {
  final (given, period) = (rate['given_on'], '${rate['period']}');
  final from = period.length == 7 ? '$period-01' : period;

  return given is String && given.compareTo(from) < 0 ? given : null;
}

/// The days a part of a report is of, or null where they are the ones anybody expects: those of the
/// report, everything up to its end, or everything before it begins.
({String? from, String to})? ownDays(Json part, Json period) {
  final days = mapOrNull(part['days']);
  if (days == null) return null;
  final (from, to) = (days['from'] as String?, '${days['to']}');
  final before = Formats.apiDate(
    DateTime.parse('${period['from']}T00:00:00Z').subtract(const Duration(days: 1)),
  );
  final isExpected = from == null
      ? to == period['to'] || to == before
      : from == period['from'] && to == period['to'];

  return isExpected ? null : (from: from, to: to);
}

/// From the first day of the year to the end of the last month that is over.
({String from, String to}) monthsThatAreOver([String? day]) {
  final parts = (day ?? Formats.apiDate(DateTime.now())).split('-').map(int.parse).toList();
  final (year, last) = parts[1] == 1 ? (parts[0] - 1, 12) : (parts[0], parts[1] - 1);

  return (from: '$year-01-01', to: Formats.apiDate(DateTime.utc(year, last + 1, 0)));
}

// ─── A report, as the rows of a statement ───

enum RowLevel { heading, line, total }

/// One row of a report, as it is read from the top.
class StatementRow {
  const StatementRow(
    this.level,
    this.words, {
    this.id,
    this.code,
    this.amount = Metric.missing,
    this.sides = const [],
    this.made = const [],
  });

  final RowLevel level;
  final String words;

  /// The line it is, which leads to what it was added up from. Null for a heading and for a total.
  final int? id;

  /// Its code among the accounts of the group.
  final String? code;
  final Metric amount;

  /// What the amount was made up of, where it is more than the companies' own.
  final List<(String side, Metric amount)> sides;

  /// The same in full, one for each of [madeOf]. Null where the server says nothing of that side.
  final List<Metric?> made;
}

/// The sections in the order they are read, and what is added up under each.
const _layout = <(String, List<String>)>[
  ('assets', ['assets']),
  ('liabilities', ['liabilities']),
  ('equity', ['equity', 'result', 'net_worth']),
  ('income', ['income']),
  ('cost_of_sales', ['gross_profit']),
  ('expenses', ['expenses']),
  ('differences', ['result']),
];

/// What a figure of a group is made of, in the order it is read.
const madeOf = ['companies', 'eliminations', 'adjustments'];

List<Metric?> _made(Json of) => [
  for (final side in madeOf) of[side] == null ? null : Metric.from(of[side]),
];

/// A side says something where it is not nought, and where nobody can say what it is.
bool _says(Metric metric) => !metric.isAvailable || !(metric.decimal?.isZero ?? true);

/// What the companies come to, what was taken out of it and what the group entered. Empty where the
/// companies are all there is, because the amount says that already.
List<(String, Metric)> sidesOf(Json of) {
  final others = [
    for (final side in madeOf.skip(1))
      if (of[side] != null)
        if (Metric.from(of[side]) case final metric when _says(metric)) (side, metric),
  ];

  return others.isEmpty || of['companies'] == null
      ? const []
      : [('companies', Metric.from(of['companies'])), ...others];
}

/// What a report adds up to under one name (`assets`, `net_worth`, `result`), or null.
Json? totalOf(Json report, String what) => [
  for (final total in rowsOf(report['totals']))
    if (codeOf(total['what']) == what) total,
].firstOrNull;

/// An amount as the books of a company have it, `{amount, currency, decimals}`, as the figure a page
/// prints.
Metric booked(Object? entered) => switch (mapOrNull(entered)) {
  {'amount': final Object amount, 'currency': final Object? currency, 'decimals': final decimals} =>
    Metric.from({'state': 'ok', 'value': amount, 'currency': currency, 'decimals': decimals}),
  _ => Metric.missing,
};

/// The figure of such a total. One that is not there is missing, and never nought.
Metric totalled(Json report, String what) => Metric.from(totalOf(report, what)?['all']);

List<StatementRow> statementOf(Strings strings, Json report) {
  final all = rowsOf(report['lines']);

  List<StatementRow> lines(String section) {
    final found = [
      for (final line in all)
        if (codeOf(line['section']) == section) line,
    ];

    return [
      if (found.isNotEmpty) StatementRow(RowLevel.heading, asCell(strings, found.first['section'])),
      for (final line in found)
        StatementRow(
          RowLevel.line,
          inLanguage(strings, line['label'], line['label_ar']) ?? '',
          id: idOf(line['id']),
          code: line['code'] as String?,
          amount: Metric.from(line['amount']),
          sides: sidesOf(line),
          made: _made(line),
        ),
    ];
  }

  StatementRow? total(String what) => switch (totalOf(report, what)) {
    final found? => StatementRow(
      RowLevel.total,
      asCell(strings, found['what']),
      amount: Metric.from(found['all']),
      sides: sidesOf(found),
      made: _made(found),
    ),
    null => null,
  };

  return [
    for (final (section, sums) in _layout)
      if (lines(section) case final found) ...[
        ...found,
        for (final what in sums)
          // Without goods sold there is nothing between what was earned and what is left of it.
          if (what != 'gross_profit' || found.isNotEmpty) ?total(what),
      ],
    ...lines('unplaced'),
    ...lines('owners'),
    for (final MapEntry(key: what, :value) in mapOf(report['owners']).entries)
      StatementRow(
        RowLevel.total,
        strings('consolidation.statement.ours.$what'),
        amount: Metric.from(mapOf(value)['group']),
      ),
  ];
}

// ─── What is prepared for approval, as it is sent back ───

/// Which accounts stand with which: a balance on a balance, equity on equity, income and expenses on
/// each other.
const _families = [
  {'asset', 'liability'},
  {'equity'},
  {'income', 'cost_of_sales', 'expense'},
];

bool standsWith(String one, String other) =>
    _families.any((family) => family.contains(one) && family.contains(other));

final _figuresAndWords = RegExp(r'\d+|\D+');

/// Accounts by their codes as a person sorts them: `2` before `10`, and `10.2` before `10.10`.
int byCode(Json one, Json other) {
  List<String> partsOf(Json account) => [
    for (final part in _figuresAndWords.allMatches('${account['code']}'.toLowerCase())) part[0]!,
  ];
  final (first, second) = (partsOf(one), partsOf(other));

  for (var at = 0; at < first.length && at < second.length; at++) {
    final (figure, against) = (BigInt.tryParse(first[at]), BigInt.tryParse(second[at]));
    final order = figure != null && against != null
        ? figure.compareTo(against)
        : first[at].compareTo(second[at]);
    if (order != 0) return order;
  }

  return first.length.compareTo(second.length);
}

/// Without what was left empty: the server tells "not said" from "none".
Json _spoken(Json row) => {
  for (final MapEntry(key: name, :value) in row.entries)
    if (value != null && '$value'.isNotEmpty) name: value,
};

Object? _idIn(Object? company) => mapOf(company)['id'];
Object? _codeIn(Object? word) => mapOf(word)['code'];

/// A company as a structure states it, in the words the server takes.
Json memberSent(Json member) => _spoken({
  'company_id': _idIn(member['company']),
  'ownership': member['ownership'],
  'control': _codeIn(member['control']),
  'method': _codeIn(member['method']),
  'joined_on': member['joined_on'],
  'left_on': member['left_on'],
  'investment': _codeIn(member['investment']),
  'basis': member['basis'],
});

/// What was decided of two companies that look like one, in the words the server takes.
Json rulingSent(Json ruling) => _spoken({
  'company_id': _idIn(ruling['company']),
  'other_company_id': _idIn(ruling['other']),
  'verdict': _codeIn(ruling['verdict']),
  'counts_company_id': _idIn(ruling['counts']),
  'basis': ruling['basis'],
});

/// A structure whole: sending one replaces it, so what was not changed goes with what was.
Json structureSent(Json paper, {List<Json>? members, List<Json>? rulings}) => {
  'effective_from': paper['effective_from'],
  'note': paper['note'],
  'members': members ?? [for (final one in rowsOf(paper['members'])) memberSent(one)],
  'rulings': rulings ?? [for (final one in rowsOf(paper['rulings'])) rulingSent(one)],
};

/// A new version begins as the one in force, and the first of all with the company at the head.
Json structureToBeginWith(Json? governing, Json? head) => governing != null
    ? {
        'members': [for (final one in rowsOf(governing['members'])) memberSent(one)],
        'rulings': [for (final one in rowsOf(governing['rulings'])) rulingSent(one)],
      }
    : {
        'members': [
          if (head != null)
            {'company_id': head['id'], 'ownership': '100', 'control': 'head', 'method': 'full'},
        ],
      };

/// Whether something is about these two companies, whichever of them it names first.
bool isAbout(Json pair, int one, int other) {
  final (company, second) = (_idIn(pair['company']), _idIn(pair['other']));

  return (company == one && second == other) || (company == other && second == one);
}
