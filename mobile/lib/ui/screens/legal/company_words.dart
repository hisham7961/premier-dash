/// A company's records as a page prints them: what each one is called, how it stands, and what it
/// says when it is opened.
///
/// The rules are the web's (`lib/entityWords.js` and `lib/entityForms.js`), so that both clients say
/// the same of the same record. A colour only ever repeats the word beside it, and nothing here
/// turns something unknown into a word that reads as good news.
library;

import 'package:intl/intl.dart' show DateFormat;

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/country_names.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/figure_text.dart';

/// How the word for a state is drawn.
enum Mark { good, info, warning, bad, none }

typedef Standing = ({String label, Mark mark});

/// A line of a record. One with no [value] is drawn only where a reader has to know that nobody
/// recorded it.
typedef RecordLine = ({String label, String? value});

/// One record as a row that opens.
class RecordRow {
  const RecordRow({
    required this.record,
    required this.name,
    this.standing,
    this.about,
    this.aside,
    this.lines = const [],
  });

  final Json record;
  final String name;

  /// Null for one that stands in only one way, such as a payment: a word for it would say nothing.
  final Standing? standing;

  /// Since when, or where: one line under the name.
  final String? about;

  /// The one figure or word a reader looks for beside the name: the share, the role.
  final String? aside;
  final List<RecordLine> lines;

  int get id => idOf(record['id']);
}

/// A share, a day or a number stands at the end of its row. A word that tells what somebody is stands first in the line under the name.
bool standsAtTheEnd(String aside) => aside.length < 16 && aside.contains(RegExp('[0-9]'));

String todayHere() => Formats.apiDate(DateTime.now());

Formats _formats(Strings strings) => Formats(strings.locale.languageCode);

/// A date inside a sentence, which Arabic would otherwise turn round.
String? dayIn(Strings strings, Object? on) =>
    on == null ? null : named(_formats(strings).date('$on'));

/// The mark the server puts where a value is withheld.
bool isWithheld(Object? value) => value is String && RegExp('^\u2022+\$').hasMatch(value);

bool _unsaid(Object? value) => value == null || '$value'.isEmpty;

String _plain(Object value) {
  final digits = '$value';

  return digits.contains('.') ? digits.replaceFirst(RegExp(r'\.?0+$'), '') : digits;
}

/// `12.5` as `12.5%`, for a reader who should not have to guess what the figure is.
String? shareText(Object? value) =>
    _unsaid(value) ? null : figureRun(_plain(value!), percent: true);

/// A recorded amount in its own currency. Somebody wrote it, so it is printed as written.
String? amountText(Object? value, Object? currency, {int? decimals}) {
  if (_unsaid(value)) return null;

  final written = _plain(value!);
  final amount = Decimal.tryParse(written);

  return figureRun(
    amount == null ? written : const MoneyFormat().format(amount, decimals: decimals),
    currency: _unsaid(currency) ? null : '$currency',
  );
}

String countryIn(Strings strings, Object? code) => switch (countryNames['$code']) {
  (final english, final arabic) => strings.isArabic ? arabic : english,
  null => '${code ?? ''}',
};

String currencyIn(Strings strings, String code) => switch (currencyNames[code]) {
  (final english, final arabic) => '${strings.isArabic ? arabic : english} ($code)',
  null => code,
};

String monthIn(Strings strings, int month) =>
    DateFormat('MMMM', strings.locale.languageCode).format(DateTime.utc(2024, month));

/// Where a company is registered, or the country it was entered under where nobody said more.
String whereIn(Strings strings, Json company) =>
    nameOf(strings, company['jurisdiction']) ?? countryIn(strings, company['country_code']);

/// One value of a record in words, or null where there is none.
String? fieldText(
  Strings strings,
  Json field,
  Object? value, {
  Json all = const {},
  Json names = const {},
}) {
  if (_unsaid(value)) return null;
  if (isWithheld(value)) return '$value';

  return switch (field['type']) {
    'amount' => amountText(value, all['currency']),
    'percentage' => shareText(value),
    'date' => dayIn(strings, value),
    'country' => countryIn(strings, value),
    'choice' =>
      nameOf(
            strings,
            rowsOf(field['choices']).where((choice) => choice['key'] == value).firstOrNull,
          ) ??
          '$value',
    'month' => switch (int.tryParse('$value')) {
      final month? => monthIn(strings, month),
      null => '$value',
    },
    'yes_no' => strings(value == true || value == 'yes' ? 'app.yes' : 'app.no'),
    'entity' || 'user' || 'jurisdiction' =>
      mapOf(names[field['key']])['withheld'] == true
          ? strings('legal.shared.withheld')
          : nameOf(strings, names[field['key']]) ?? '$value',
    'whole' => switch (num.tryParse('$value')) {
      final count? => _formats(strings).count(count),
      null => '$value',
    },
    _ => nameOf(strings, names[field['key']]) ?? '$value',
  };
}

/// What a company does, as this reader reads it.
///
/// Somebody wrote it down in one language. Where those are the platform's own words for the activity
/// they are read in the reader's language, and anybody's own words stay as they were written.
String? activityName(Strings strings, Json fact) {
  final label = mapOf(fact['value'])['label'] as String?;
  final known = mapOf(mapOf(fact['names'])['code']);

  return known.isNotEmpty && [known['name'], known['name_ar']].contains(label)
      ? nameOf(strings, known)
      : label;
}

/// How long a licence that ends has before somebody has to act on it.
const soon = 90;

int _daysBetween(String from, String to) =>
    DateTime.parse('${to}T00:00:00Z').difference(DateTime.parse('${from}T00:00:00Z')).inDays;

/// "Since 1 March 2015", or the days a record held.
String? heldFor(Strings strings, Json record) {
  final (from, to) = (
    dayIn(strings, record['effective_from']),
    dayIn(strings, record['effective_to']),
  );

  return switch ((from, to)) {
    (_?, _?) => strings('legal.record.heldBetween', {'from': from, 'to': to}),
    (null, _?) => strings('legal.record.heldUntil', {'on': to}),
    (_?, null) => strings('legal.shared.since', {'on': from}),
    (null, null) => null,
  };
}

/// The day before one, for a way to how things stood until then.
String dayBefore(String on) =>
    DateTime.parse('${on}T00:00:00Z')
        .subtract(const Duration(days: 1))
        .toIso8601String()
        .substring(0, 10);

/// How a record stands, in one word and its colour.
///
/// [day] is given where a page shows an earlier day. Everything on it held then, and what is said of
/// a record's last day is said of that day and not of this one.
Standing standingOf(Strings strings, Json record, {String? today, String? day}) {
  if (day != null) {
    final ends = mapOf(record['expiry'])['on'];
    if (ends is String && ends.compareTo(day) < 0) {
      return (label: strings('legal.record.state.expired'), mark: Mark.bad);
    }

    return record['verified_at'] != null || record['provenance'] == 'verified'
        ? (label: strings('legal.record.checked'), mark: Mark.good)
        : (
            label: strings(
              record['provenance'] == 'observed'
                  ? 'legal.record.fromOdoo'
                  : 'legal.record.notChecked',
            ),
            mark: Mark.none,
          );
  }

  final state = '${record['state'] ?? (record['withdrawn_at'] == null ? 'in_force' : 'withdrawn')}';
  if (state != 'in_force') {
    return (
      label: strings('legal.record.state.$state'),
      mark: state == 'proposed' ? Mark.info : Mark.none,
    );
  }

  final expiry = mapOf(record['expiry']);
  if (expiry['state'] == 'expired') {
    return (label: strings('legal.record.state.expired'), mark: Mark.bad);
  }
  if (expiry['on'] case final String on) {
    final left = _daysBetween(today ?? todayHere(), on);
    if (left <= soon) {
      return (
        label: left == 0
            ? strings('legal.record.endsToday')
            : strings.plural('legal.record.endsIn', left),
        mark: Mark.warning,
      );
    }
  }

  if (record['verified_at'] != null || record['provenance'] == 'verified') {
    return (label: strings('legal.record.checked'), mark: Mark.good);
  }

  return record['provenance'] == 'observed'
      ? (label: strings('legal.record.fromOdoo'), mark: Mark.info)
      : (label: strings('legal.record.notChecked'), mark: Mark.none);
}

/// Who did something, and when.
String? _byWhom(Strings strings, Object? name, Object? at) => at == null
    ? null
    : _unsaid(name)
    ? dayIn(strings, at)
    : strings('legal.record.byOn', {'who': named(name), 'on': dayIn(strings, at)});

/// Who stands behind a record and since when.
List<RecordLine> behind(Strings strings, Json record) {
  final paper = mapOrNull(record['evidence']);

  return [
    (label: strings('legal.record.true'), value: heldFor(strings, record)),
    (
      label: strings('legal.record.writtenDown'),
      value: _byWhom(strings, record['recorded_by'], record['recorded_at']),
    ),
    (
      label: strings('legal.record.checkedBy'),
      value: _byWhom(strings, record['verified_by'], record['verified_at']),
    ),
    (
      label: strings('legal.record.source'),
      value: record['source_note_masked'] == true
          ? strings('legal.record.noteWithheld')
          : record['source_note'] as String?,
    ),
    (label: strings('legal.record.paper'), value: paperName(strings, paper)),
    (
      label: strings('legal.record.whyOver'),
      value: record['closing_note_masked'] == true
          ? strings('legal.record.noteWithheld')
          : record['closing_note'] as String?,
    ),
  ];
}

/// What a row of a list says beside the name, by kind: the first of these that is recorded.
const _beside = <String, List<String>>{
  'actual_activity': ['classification', 'code'],
  'assigned_advisor': ['role'],
  'bank_account': ['account_label', 'currency'],
  'certificate': ['number'],
  'director': ['role'],
  'employee_count': ['jurisdiction_code'],
  'has_none': ['jurisdiction_code', 'country', 'where'],
  'licence': ['number'],
  'licensed_activity': ['classification', 'code'],
  'market': ['channel'],
  'related_party': ['relationship'],
  'share_capital': ['class'],
  'shareholder': ['percentage'],
  'tax_classification': ['jurisdiction_code'],
  'ultimate_beneficial_owner': ['percentage'],
};

/// On an earlier day it is said only where it was known by then.
bool _knownToBeListed(Json fact, String? day) {
  if (fact['listed'] == null) return false;
  if (day == null) return fact['state'] == 'in_force';

  final since = mapOf(fact['listed'])['confirmed_at'];
  return since is String && since.length >= 10 && since.substring(0, 10).compareTo(day) <= 0;
}

/// One fact as a row that opens. [kind] is its row of `/legal/fact-keys`, and [day] the earlier day a
/// page shows it for.
RecordRow factRow(Strings strings, Json fact, Json kind, {String? today, String? day}) {
  final names = mapOf(fact['names']);
  final known = names['code'] != null;
  final value = {...mapOf(fact['value']), if (known) 'label': activityName(strings, fact)};
  final fields = {for (final field in rowsOf(kind['fields'])) '${field['key']}': field};

  String? said(String key) => fields[key] == null
      ? null
      : fieldText(strings, fields[key]!, value[key], all: value, names: names);

  final first = fields.keys.first;
  final hidden = fact['masked'] == true && isWithheld(value[first]);
  final name = hidden
      ? strings(
          fields[first]!['type'] == 'text' ? 'legal.record.nameWithheld' : 'legal.shared.withheld',
        )
      : kind['key'] == 'fiscal_period'
      ? strings('legal.record.yearStarts', {'on': '${said('start_day')} ${said('start_month')}'})
      : said(first) ?? '';
  // An activity the platform knows is named once, by its name and not by its key.
  bool again(String key) => known && key == 'code' && said(key) == name;
  final beside = [
    for (final key in _beside[kind['key']] ?? const <String>[])
      if (!again(key)) ?said(key),
  ].firstOrNull;
  final ends = mapOf(fact['expiry'])['on'];
  final withheld = saidOf(strings, fact['withheld_because']);
  final aside = isWithheld(beside) ? null : beside;
  final held = ends != null && (day != null || fact['state'] == 'in_force')
      ? strings('legal.record.goodUntil', {'on': dayIn(strings, ends)})
      : heldFor(strings, fact);

  return RecordRow(
    record: fact,
    name: name,
    // Somebody confirmed the party to be on a sanctions list: said before anything else about it.
    standing: _knownToBeListed(fact, day)
        ? (label: strings('legal.compliance.listed.is'), mark: Mark.bad)
        : standingOf(strings, fact, today: today, day: day),
    about: held != null && aside != null && !standsAtTheEnd(aside) ? amidLine(held) : held,
    aside: aside,
    lines: [
      if (withheld != null)
        (label: strings('legal.shared.withheld'), value: withheld)
      else
        for (final MapEntry(:key, value: field) in fields.entries)
          // The row is already called by its first field, or says that it is withheld.
          if (!again(key) && (key != first || (said(key) != name && !hidden)))
            (label: nameOf(strings, field) ?? key, value: said(key)),
      ...behind(strings, fact),
    ],
  );
}

/// The largest holding first, as in the bar above them. A withheld one keeps its place.
List<Json> bySize(List<Json> facts) {
  num share(Json fact) => num.tryParse('${mapOf(fact['value'])['percentage']}') ?? 0;

  return [...facts]..sort((a, b) => share(b).compareTo(share(a)));
}

RecordRow placeRow(Strings strings, Json place, {String? day}) {
  final closed = place['closed_on'] as String?;
  // On an earlier day it is asked whether the place was open then.
  final open = day == null
      ? place['is_open'] == true
      : closed == null || closed.compareTo(day) >= 0;
  final standing = standingOf(strings, {...place, 'state': 'in_force'}, day: day);

  return RecordRow(
    record: place,
    name: nameOf(strings, place) ?? '',
    standing: open ? standing : (label: strings('legal.record.state.closed'), mark: Mark.none),
    about: together(strings, [
      nameOf(strings, place['kind_name']),
      nameOf(strings, place['jurisdiction']) ?? countryIn(strings, place['country_code']),
    ]),
    lines: [
      (label: strings('legal.record.place.address'), value: place['address'] as String?),
      (label: strings('legal.record.place.licence'), value: place['licence_number'] as String?),
      (
        label: strings('legal.record.place.warehouse'),
        value: place['warehouse_withheld'] == true
            ? strings('legal.record.place.warehouseWithheld')
            : place['warehouse'] as String?,
      ),
      (label: strings('legal.record.place.opened'), value: dayIn(strings, place['opened_on'])),
      (label: strings('legal.record.place.closed'), value: dayIn(strings, place['closed_on'])),
      ...behind(strings, place),
    ],
  );
}

const _registered = <String, Mark>{
  'active': Mark.good,
  'pending': Mark.info,
  'suspended': Mark.warning,
  'expired': Mark.bad,
};

RecordRow registrationRow(Strings strings, Json registration) {
  // One for a tax, and which one is not for this reader. That it is there is said, and why no more is.
  if (registration['masked'] == true) {
    return RecordRow(
      record: registration,
      name: nameOf(strings, registration['kind_name']) ?? strings('legal.shared.withheld'),
      standing: (label: strings('legal.shared.withheld'), mark: Mark.none),
      about: saidOf(strings, registration['withheld_because']),
    );
  }

  final status = nameOf(strings, registration['status_name']) ?? '${registration['status']}';
  final mark = _registered[registration['status']] ?? Mark.none;
  // Nobody has compared it with its document yet, so it is not drawn as settled.
  final unchecked = mark == Mark.good && registration['verified_at'] == null;
  final days = registration['filing_period_days'] as num?;
  final about = together(strings, [
    nameOf(strings, registration['authority']),
    nameOf(strings, registration['jurisdiction']),
  ]);

  return RecordRow(
    record: registration,
    name: nameOf(strings, registration['kind_name']) ?? '${registration['kind']}',
    standing: unchecked
        ? (
            label: strings('legal.record.registration.unchecked', {'status': status}),
            mark: Mark.none,
          )
        : (label: status, mark: mark),
    about: about.isEmpty ? null : about,
    aside: registration['number'] as String?,
    lines: [
      (
        label: strings('legal.record.registration.registered'),
        value: dayIn(strings, registration['registered_on']),
      ),
      (
        label: strings('legal.record.registration.cycle'),
        // Never "yearly": a cycle nobody looked up, and one that follows an event, are unknown here.
        value:
            nameOf(strings, registration['filing_frequency_name']) ??
            (days == null
                ? strings('legal.record.registration.cycleUnknown')
                : strings.plural('legal.record.registration.everyDays', days.toInt())),
      ),
      (
        label: strings('legal.record.registration.cycleFrom'),
        value: dayIn(strings, registration['filing_periods_from']),
      ),
      if (registration['group_registration'] == true)
        (label: strings('legal.record.registration.group'), value: strings('app.yes')),
      (label: strings('legal.shared.note'), value: registration['notes'] as String?),
      ...behind(strings, registration),
    ],
  );
}

/// One value of a change, as the server says it: words, a day or an amount.
String? _saidText(Strings strings, Json? value) => switch (value?['kind']) {
  null => null,
  'day' => dayIn(strings, value!['on']),
  'money' => amountText(value!['amount'], value['currency']),
  _ => saidOf(strings, value!['text']),
};

/// More particulars than this in one change are counted and not listed under its name.
const _namedOnes = 3;

/// One change to a record as a row that opens: each particular as it is now and, under it, as it was
/// before, who wrote it down, why, and the paper it was read from. [change] is a row of
/// `/legal/entities/{id}/changes`.
RecordRow changeRow(Strings strings, Json change) {
  final said = rowsOf(change['said']);
  final action = change['action'];
  String called(Json line) => saidOf(strings, line['label']) ?? '${line['key']}';

  String now(Json line) =>
      _saidText(strings, mapOrNull(line['now'])) ??
      strings(action == 'withdrawn' ? 'legal.changes.neverTrue' : 'legal.changes.nothing');
  String? before(Json line) => switch (_saidText(strings, mapOrNull(line['was']))) {
    final was? => strings(action == 'corrected' ? 'legal.changes.wrong' : 'legal.changes.before', {
      'was': named(was),
    }),
    null => null,
  };

  return RecordRow(
    record: change,
    name: nameOf(strings, change['about']) ?? '',
    aside: dayIn(strings, change['effective_on']),
    standing: (label: nameOf(strings, change['action_name']) ?? '$action', mark: Mark.none),
    about: said.length > _namedOnes
        ? strings.plural('legal.changes.fields', said.length)
        : together(strings, [for (final line in said) called(line)]),
    lines: [
      if (change['masked'] == true)
        (
          label: strings('legal.shared.withheld'),
          value: saidOf(strings, change['withheld_because']) ?? strings('legal.changes.withheld'),
        ),
      for (final line in said)
        (label: called(line), value: [named(now(line)), ?before(line)].join('\n')),
      (
        label: strings('legal.record.writtenDown'),
        value: _byWhom(strings, change['recorded_by'], change['recorded_at']),
      ),
      (
        label: strings('legal.changes.why'),
        value: change['source_note_masked'] == true
            ? strings('legal.record.noteWithheld')
            : change['source_note'] as String?,
      ),
      (
        label: strings('legal.record.paper'),
        value: paperName(strings, mapOrNull(change['evidence'])),
      ),
    ],
  );
}

/// What a document on file is called, or that its title is withheld.
String? paperName(Strings strings, Json? paper) => paper?['title_masked'] == true
    ? strings('legal.record.paperWithheld')
    : inLanguage(strings, paper?['title'], paper?['title_ar']);

/// A registration in a few words: what it is and its number, or that more is not for this reader.
String registrationName(Strings strings, Json registration) => together(strings, [
  nameOf(strings, registration['kind_name']),
  registration['masked'] == true
      ? strings('legal.shared.withheld')
      : registration['number'] as String?,
]);

/// Somebody who holds a share: the number of the holding, their name, and how much it is.
typedef Holder = (int id, String name, String? share);

/// Who holds shares in the company today, as far as this reader may know their names.
List<Holder> holdersNow(List<Json> facts) => [
  for (final fact in facts)
    if (fact['fact_key'] == 'shareholder' && fact['state'] == 'in_force' && fact['masked'] != true)
      if (mapOf(fact['value']) case final value)
        (
          idOf(fact['id']),
          '${value['name']}',
          isWithheld(value['percentage']) ? null : shareText(value['percentage']),
        ),
];

/// Whether an authority to sign or to act runs today, or is about to.
bool isRunning(Json authority) => const {'in_force', 'not_yet'}.contains(authority['state']);

/// The bank a request went to, or that its name is withheld.
String bankName(Strings strings, Json request) =>
    request['masked'] == true ? strings('legal.bank.nameWithheld') : '${request['bank_name']}';

/// Whether a registration no longer holds on [today].
bool registrationIsOver(Json registration, String today) =>
    const {'deregistered', 'expired'}.contains(registration['status']) ||
    ('${registration['effective_to'] ?? today}'.compareTo(today) < 0);

const _linked = <String, Mark>{'verified': Mark.good, 'proposed': Mark.warning};

/// Whether an Odoo company still stands for this one, or is waiting for somebody to say so.
bool linkIsLive(Json link) => _linked.containsKey(link['link_state']);

RecordRow linkRow(Strings strings, Json link) => RecordRow(
  record: link,
  name: '${link['company_name'] ?? strings('legal.shared.companyOutside')}',
  about: link['connection_name'] as String?,
  standing: (
    label: strings('legal.record.companies.state.${link['link_state']}'),
    mark: _linked[link['link_state']] ?? Mark.none,
  ),
  lines: [
    (
      label: strings('legal.record.companies.confirmed'),
      value: dayIn(strings, link['verified_at']),
    ),
    if (link['unlinked_at'] != null)
      (label: strings('legal.record.companies.undone'), value: dayIn(strings, link['unlinked_at'])),
    if (link['reason'] != null) (label: strings('legal.shared.why'), value: '${link['reason']}'),
  ],
);

/// Who a company is, line by line. A line nobody filled in stays, and says so.
List<RecordLine> particulars(Strings strings, Json company) {
  RecordLine line(String key, Object? value) =>
      (label: strings('legal.record.particulars.$key'), value: _unsaid(value) ? null : '$value');

  return [
    line('name', company['name']),
    line('name_ar', company['name_ar']),
    if (company['short_name'] != null) line('short_name', company['short_name']),
    (
      label: strings(
        company['kind'] == 'planned'
            ? 'legal.entities.plannedIn'
            : 'legal.record.particulars.jurisdiction_id',
      ),
      value: whereIn(strings, company),
    ),
    line('entity_form', company['entity_form']),
    line('registration_number', company['registration_number']),
    // Withheld is not the same as nobody having recorded one.
    line(
      'tax_identification_number',
      saidOf(strings, company['tax_number_withheld_because']) ??
          company['tax_identification_number'],
    ),
    line('formation_date', dayIn(strings, company['formation_date'])),
    if (company['dissolution_date'] != null)
      line('dissolution_date', dayIn(strings, company['dissolution_date'])),
    line('functional_currency', company['functional_currency']),
    // Where a company is registered does not say where it is taxed as a resident.
    line(
      'tax_residency_country',
      company['tax_residency_country'] == null
          ? null
          : countryIn(strings, company['tax_residency_country']),
    ),
  ];
}

// ─── What the record lacks ───

/// One reason, and everything it holds for.
typedef Lack = ({String state, String why, List<String> names});

/// What falls short before what is missing, and both before what only waits to be checked.
const _worstFirst = ['confirmed', 'unknown', 'warning'];

/// A sentence of the server's, in the reader's language.
String textIn(Strings strings, Object? said) =>
    inLanguage(strings, mapOf(said)['text'], mapOf(said)['text_ar']) ?? '';

/// What a part of the record lacks, one line for each reason.
List<Lack> lacking(Strings strings, Iterable<Json> findings) {
  final byReason = <String, Lack>{};

  for (final finding in findings.where((finding) => finding['state'] != 'healthy')) {
    final why = textIn(strings, finding);
    final lack = byReason.putIfAbsent(
      why,
      () => (state: '${finding['state']}', why: why, names: <String>[]),
    );
    final name = nameOf(strings, finding) ?? '';
    if (!lack.names.contains(name)) lack.names.add(name);
  }

  return [
    for (final state in _worstFirst)
      for (final lack in byReason.values)
        if (lack.state == state) lack,
  ];
}

const _partMarks = <String, Mark>{
  'confirmed': Mark.bad,
  'unknown': Mark.warning,
  'warning': Mark.info,
  'healthy': Mark.good,
};

/// How a part of the record stands. A full record is not a duty met.
Standing partStanding(Strings strings, Json section) => (
  label: strings('legal.twin.state.${section['state']}'),
  mark: _partMarks[section['state']] ?? Mark.none,
);

const _counts = [
  ('falls_short', 'fallsShort'),
  ('not_recorded', 'notRecorded'),
  ('withheld', 'withheld'),
  ('to_check', 'toCheck'),
  ('on_record', 'onRecord'),
];

/// "2 not recorded, 1 to check", or that nothing is recorded there at all.
String partCounts(Strings strings, Json section) {
  final said = [
    for (final (count, word) in _counts)
      if (((section[count] as num?) ?? 0) > 0)
        strings.plural('legal.twin.$word', (section[count] as num).toInt()),
  ];

  return said.isEmpty ? strings('legal.twin.partEmpty') : _formats(strings).list(said);
}
