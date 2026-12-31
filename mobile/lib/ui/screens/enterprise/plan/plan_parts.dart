/// What the screens about budgets share: words, spans of months, who signed, and the forms a version is written in.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../data/enterprise/budgets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/compliance_forms.dart' show wholeTyped;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../links/match_parts.dart' show saidBy;

String planWord(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.plan.$key', args);

/// A name in two languages, a name as it is, or a sentence of the server.
String inWords(Strings strings, Object? said) => switch (said) {
  final String name => name,
  {'en': final String en} => strings.isArabic ? '${(said as Map)['ar'] ?? en}' : en,
  _ => saidBy(strings, said) ?? '',
};

String titled(Strings strings, Object? word) => inWords(strings, mapOf(word)['title']);

String stateIn(Json one) => '${mapOf(one['state'])['value']}';

Widget stateOfPlan(Strings strings, Json one) => StateChip(
  titled(strings, one['state']),
  const {'approved': Signal.positive, 'asked': Signal.warning}[stateIn(one)] ?? Signal.none,
);

/// What a budget is for, on one line.
String titledPlan(Strings strings, Json one) => [
  inWords(strings, one['figure']),
  if (mapOf(one['scope'])['value'] != 'company') inWords(strings, one['label']),
].join(' · ');

/// An amount of this budget, in its currency.
Metric amountIn(Json one, Object? amount) => Metric.from({
  'state': 'ok',
  'value': '$amount',
  'currency': one['currency'],
  'decimals': one['decimals'],
});

String saidAmount(BuildContext context, Json one, Object? amount) => isolated(
  '${formatsOf(context).money(Decimal.tryParse('$amount'), decimals: (one['decimals'] as num?)?.toInt() ?? 3)} ${one['currency']}',
);

/// Its months, or the one it is.
String monthsOf(Formats formats, Object? from, Object? to) {
  final (first, last) = ('$from'.substring(0, 7), '$to'.substring(0, 7));

  return first == last ? formats.bucket('$first-01', 'month') : formats.monthRange(first, last);
}

/// What is earned, and what is spent: a budget nobody wrote a version of says it by its figure alone.
bool isEarned(Json one) => one['direction'] == null
    ? const {'revenue', 'gross_profit'}.contains(one['measure'])
    : one['direction'] == 'earn';

/// Who wrote it, asked and answered, each a line of its own.
List<String> signedPlan(BuildContext context, Json one) {
  final strings = Strings.of(context);
  String said(String key, String by, [String? at]) => planWord(strings, key, {
    'name': isolated('${one[by]}'),
    if (at != null) 'day': isolated(formatsOf(context).date('${one[at]}')),
  });

  return [
    if (one['was_there'] == true)
      planWord(strings, 'wasThere')
    else if (one['written_by'] != null)
      said('writtenBy', 'written_by'),
    if (stateIn(one) == 'asked' && one['asked_by'] != null) said('askedBy', 'asked_by', 'asked_at'),
    if (stateIn(one) != 'draft' && one['decided_by'] != null)
      said('approvedBy', 'decided_by', 'decided_at'),
    if (stateIn(one) == 'draft' && one['last_answer'] != null) titled(strings, one['last_answer']),
  ];
}

const _length = {'month': 1, 'quarter': 3, 'year': 12};

/// The periods of a year that begins with a day, each as its first and its last month.
List<(String, String)> periodsFrom(String startsOn, String type) {
  final [year, month, ...] = startsOn.split('-').map(int.parse).toList();
  final long = _length[type] ?? 1;
  String at(int ahead) => DateTime.utc(year, month + ahead).toIso8601String().substring(0, 7);

  return [for (var one = 0; one < 12; one += long) (at(one), at(one + long - 1))];
}

/// What the server is sent of a form: the amounts in the order of the periods, and only what was asked for.
Json toWrite(Json answers, int periods) {
  String typed(String key) => '${answers[key] ?? ''}'.trim();
  List<String> each(String name) => [for (var one = 0; one < periods; one++) typed('${name}_$one')];

  return {
    'spread': typed('spread'),
    'currency': typed('currency'),
    'why': typed('why'),
    if (typed('member').isNotEmpty) 'member': typed('member'),
    if (answers['members'] case final List<Choice> chosen when chosen.isNotEmpty)
      'members': [for (final one in chosen) one.$1],
    if (typed('spread') == 'by_hand') 'amounts': each('amount') else 'total': typed('total'),
    if (answers['with_pieces'] == true) 'pieces': each('pieces'),
    'alert_at_percent': ?wholeTyped(answers['alert_at_percent']),
    'minds_the_pace': answers['minds_the_pace'] != false,
  };
}

List<Choice> _offered(Strings strings, Object? list, [Object? only]) => [
  for (final one in rowsOf(list))
    if (only is! List || only.contains(one['value']))
      ('${one['value']}', titled(strings, one), null),
];

Json _named(Object? list, Object? value) =>
    rowsOf(list).where((one) => '${one['value']}' == '$value').firstOrNull ?? const {};

/// The first step: what it is for.
List<FormAsk> firstAsks(Strings strings, Json from, Json answers) {
  String t(String key) => planWord(strings, key);
  final figure = _named(from['measures'], answers['measure']);

  return [
    FormAsk.choice('measure', t('figure'), _offered(strings, from['measures']), required: true),
    FormAsk.choice(
      'scope',
      t('scope'),
      _offered(strings, from['scopes'], figure['scopes'] ?? const []),
      required: true,
    ),
    if (_named(from['scopes'], answers['scope'])['is_made_of_members'] == true)
      FormAsk.choice(
        'dimension',
        t('madeOf'),
        _offered(strings, from['dimensions'], figure['dimensions'] ?? const []),
        hint: t('madeOfHint'),
        required: true,
      ),
    if (figure['asks_which_books'] == true)
      FormAsk.choice('books', t('books'), _offered(strings, from['books']), required: true),
    FormAsk.choice(
      'period_type',
      t('periods'),
      _offered(strings, from['period_types']),
      required: true,
    ),
    FormAsk.day('starts_on', t('startsOn'), hint: t('startsOnHint'), required: true),
  ];
}

/// The second: how much, for each period of what the first one said.
List<FormAsk> amountAsks(
  Strings strings,
  Formats formats,
  Json from,
  Json about,
  Json answers, {
  required bool isNew,
}) {
  String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
  final its = periodsFrom('${about['starts_on']}', '${about['period_type']}');
  final counts = _named(from['measures'], about['measure'])['pieces'];
  final isMade = _named(from['scopes'], about['scope'])['is_made_of_members'] == true;
  List<FormAsk> each(String name, String label) => [
    for (final (at, one) in its.indexed)
      FormAsk.words(
        '${name}_$at',
        t(label, {'period': formats.monthRange(one.$1, one.$2)}),
        number: true,
        required: true,
      ),
  ];

  return [
    if (isNew && isMade) ...[
      FormAsk.words('member', t('called'), required: true),
      severalAsk('members', t('members'), _offered(strings, from['members']), required: true),
    ] else if (isNew && about['scope'] != 'company')
      FormAsk.choice('member', t('member'), _offered(strings, from['members']), required: true),
    FormAsk.choice('spread', t('spread'), _offered(strings, from['spreads']), required: true),
    if (answers['spread'] == 'by_hand')
      ...each('amount', 'amountOf')
    else
      FormAsk.words('total', t('total'), number: true, required: true),
    if (counts != null) ...[
      FormAsk.yes(
        'with_pieces',
        t('withPieces', {'what': inWords(strings, counts)}),
        hint: t('withPiecesHint'),
      ),
      if (answers['with_pieces'] == true) ...each('pieces', 'piecesOf'),
    ],
    noteAsk('why', t('why'), hint: t('whyHint')),
    FormAsk.words('currency', t('currency'), hint: t('currencyHint'), required: true),
    FormAsk.words('alert_at_percent', t('alertAt'), hint: t('alertAtHint'), number: true),
    FormAsk.yes('minds_the_pace', t('pace'), hint: t('paceHint')),
  ];
}

/// Writes a version of what [about] says: a revision, or with [draft] another wording of that one.
PageAct writeAmounts(
  Strings strings,
  BudgetsRepository its,
  Json about, {
  required String label,
  Json held = const {},
  Json? draft,
}) => PageAct.asking(label, (page) async {
  final from = mapOf((await its.choices(about))['data']);
  if (page.mounted) {
    await _askAmounts(page, strings, its, from, about, title: label, held: held, draft: draft);
  }
});

/// A figure that is kept, as it stands in its box: 186000 and not 186000.000000.
String _inBox(String kept) => kept.contains('.') ? kept.replaceFirst(RegExp(r'\.?0+$'), '') : kept;

bool _isFigure(String key) =>
    key == 'total' || key.startsWith('amount_') || key.startsWith('pieces_');

Future<void> _askAmounts(
  BuildContext page,
  Strings strings,
  BudgetsRepository its,
  Json from,
  Json about, {
  required String title,
  Json held = const {},
  Json? draft,
  bool isNew = false,
}) async {
  final formats = formatsOf(page);
  final sent = await askedIn<bool>(
    page,
    '$title ${about['measure']} ${about['scope']} ${about['member']}',
    title: title,
    record: [
      if (_named(from['measures'], about['measure']) case final figure when figure.isNotEmpty)
        titled(strings, figure),
      monthsOf(
        formats,
        about['starts_on'],
        '${periodsFrom('${about['starts_on']}', '${about['period_type']}').last.$2}-01',
      ),
    ].join(' · '),
    follows: planWord(strings, 'draftMeans'),
    action: planWord(strings, 'save'),
    folds: [
      (
        name: '${planWord(strings, 'currency')} · ${planWord(strings, 'alertAt')}',
        asks: const {'currency', 'alert_at_percent', 'minds_the_pace'},
      ),
    ],
    held: {
      'currency': about['currency'] ?? from['currency'],
      'spread': 'even',
      'alert_at_percent': '80',
      'minds_the_pace': true,
      for (final MapEntry(:key, :value) in held.entries)
        key: _isFigure(key) && value != null ? _inBox('$value') : value,
    },
    asks: (answers) => amountAsks(strings, formats, from, about, answers, isNew: isNew),
    send: (typed) async {
      // What nobody changed goes back exactly as it came.
      final answers = {
        for (final MapEntry(:key, :value) in typed.entries)
          key: _isFigure(key) && held[key] != null && '$value' == _inBox('${held[key]}')
              ? held[key]
              : value,
      };
      final said = toWrite(
        answers,
        periodsFrom('${about['starts_on']}', '${about['period_type']}').length,
      );
      draft == null
          ? await its.write({...about, ...said})
          : await its.change(draft['id'] as int, {...said, 'lock_version': draft['lock_version']});

      return true;
    },
  );
  if (sent == true && page.mounted) await settledOn(page, planWord(strings, 'saved'));
}

/// Writes one from nothing: what it is for, and then its amounts.
PageAct writeBudget(Strings strings, BudgetsRepository its) =>
    PageAct.asking(planWord(strings, 'write'), (page) async {
      final from = mapOf((await its.choices())['data']);
      if (!page.mounted) return;
      final books = rowsOf(from['books']);
      final first = await askedIn<(Json, Json)>(
        page,
        'write',
        title: planWord(strings, 'writeTitle'),
        body: planWord(strings, 'writeMeans'),
        action: planWord(strings, 'next'),
        held: {'period_type': 'month', 'starts_on': from['starts_on']},
        asks: (answers) => firstAsks(strings, from, answers),
        send: (answers) async {
          final about = {
            for (final key in const ['measure', 'scope', 'dimension', 'period_type', 'starts_on'])
              if (answers[key] != null) key: answers[key],
            if (answers['books'] ?? (books.length == 1 ? books.single['value'] : null)
                case final Object book)
              'books': int.parse('$book'),
          };

          return (about, mapOf((await its.choices(about))['data']));
        },
      );
      if (first == null || !page.mounted) return;
      final (about, known) = first;
      await _askAmounts(
        page,
        strings,
        its,
        known,
        about,
        title: planWord(strings, 'write'),
        isNew: true,
      );
    });
