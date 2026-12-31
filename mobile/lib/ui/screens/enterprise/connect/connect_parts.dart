/// What the pages of connected systems share: their words, how their states look, and the forms of a right.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/mark.dart' show bead;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../hub/hub_parts.dart' show codeOf, told;

export '../hub/hub_parts.dart' show codeOf, told;

String centerSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.center.$key', args);

/// The name of a provider, a kind of data, a right: `name` and `name_ar`.
String namedOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['name'], mapOf(one)['name_ar']) ?? '';

/// `<key>` and `<key>_ar` of one record.
String? wordOf(Strings strings, Object? one, String key) =>
    inLanguage(strings, mapOf(one)[key], mapOf(one)['${key}_ar']);

const _account = {
  'validated': Signal.info,
  'authorised': Signal.info,
  'tested': Signal.info,
  'needs_authority': Signal.danger,
  'paused': Signal.warning,
};
const _health = {
  'healthy': Signal.positive,
  'degraded': Signal.warning,
  'failing': Signal.danger,
  'halted': Signal.warning,
};
const _coverage = {
  'whole': Signal.positive,
  'holes': Signal.warning,
  'late': Signal.warning,
  'partial': Signal.danger,
};
const _run = {
  'running': Signal.info,
  'whole': Signal.positive,
  'partial': Signal.warning,
  'stopped': Signal.warning,
  'failed': Signal.danger,
};
const _connector = {
  'live_verified': Signal.positive,
  'sandbox_verified': Signal.positive,
  'fixture_tested': Signal.info,
  'degraded': Signal.warning,
};

Widget healthChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _health[codeOf(word)] ?? Signal.none);

Widget coverageChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _coverage[codeOf(word)] ?? Signal.none);

Widget runChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _run[codeOf(word)] ?? Signal.none);

Widget connectorChip(Strings strings, Json one) => StateChip(
  wordOf(strings, one, 'state_label') ?? '',
  _connector['${one['state']}'] ?? Signal.none,
);

/// Being on is not doing well: only one that is on is judged by its readings, and of every other its state says more.
Widget accountChip(Strings strings, Json one) => one['state'] == 'active' && one['stands'] != null
    ? healthChip(strings, one['stands'])
    : StateChip(
        wordOf(strings, one, 'state_label') ?? '',
        _account['${one['state']}'] ?? Signal.none,
      );

const _sizes = [(1440, 'everyDays'), (60, 'everyHours'), (1, 'everyMinutes')];

/// A rhythm in the largest unit that holds it whole.
String rhythmOf(Strings strings, int minutes) {
  final (size, key) = _sizes.firstWhere((one) => minutes % one.$1 == 0);

  return strings.plural('enterprise.center.reading.$key', minutes ~/ size);
}

/// What can be chosen: those a provider allows, with the usual one and the one it has now among them.
List<int> rhythmsOf(Json offers, int? now) {
  final (least, most) = (idOf(offers['least_minutes']), idOf(offers['most_minutes']));

  return {
    ...const [10, 15, 30, 60, 180, 360, 720, 1440, 10080, 43200],
    least,
    idOf(offers['usual_minutes']),
    ?now,
  }.where((one) => one >= least && one <= most).toList()..sort();
}

FormAsk whyAsk(Strings strings) => FormAsk.words(
  'why',
  centerSay(strings, 'whyLabel'),
  hint: centerSay(strings, 'whyHint'),
  required: true,
  lines: 3,
);

/// What a provider needs beside a name, such as the name of a shop.
List<FormAsk> settingAsks(Strings strings, Json connector) => [
  for (final one in rowsOf(mapOf(connector['connect'])['settings']))
    if (listOf(one['one_of']) case final words when words.isNotEmpty)
      FormAsk.choice(
        '${one['key']}',
        namedOf(strings, one),
        [for (final word in words) ('$word', '$word', null)],
        hint: wordOf(strings, one, 'says'),
        required: one['is_optional'] != true,
      )
    else
      FormAsk.words(
        '${one['key']}',
        namedOf(strings, one),
        hint:
            wordOf(strings, one, 'says') ??
            (one['example'] == null ? null : isolated('${one['example']}')),
        required: one['is_optional'] != true,
      ),
];

Json settingsIn(Json connector, Json answers) => {
  for (final one in rowsOf(mapOf(connector['connect'])['settings']))
    '${one['key']}': '${answers['${one['key']}'] ?? ''}'.trim(),
};

/// What a right consists of. It is typed into a covered box, sent once and never shown again.
List<FormAsk> rightAsks(Strings strings, Json connector) => [
  for (final one in rowsOf(mapOf(connector['connect'])['secrets']))
    FormAsk.own(
      '${one['key']}',
      namedOf(strings, one),
      (value, onChanged, error) => SecretField(
        label: namedOf(strings, one),
        hint: wordOf(strings, one, 'says'),
        error: error,
        onChanged: onChanged,
        hasLines: RegExp('private_key|certificate').hasMatch('${one['key']}'),
      ),
      required: one['is_optional'] != true,
    ),
  FormAsk.day(
    'ends_at',
    centerSay(strings, 'steps.ends'),
    hint: centerSay(strings, 'steps.endsHint'),
  ),
];

Json secretsIn(Json answers) => {
  for (final MapEntry(:key, :value) in answers.entries)
    if (key != 'ends_at' && '${value ?? ''}'.isNotEmpty) key: value,
};

String? endIn(Json answers) =>
    '${answers['ends_at'] ?? ''}'.isEmpty ? null : '${answers['ends_at']}';

class SecretField extends StatelessWidget {
  const SecretField({
    super.key,
    required this.label,
    required this.onChanged,
    this.hint,
    this.error,
    this.hasLines = false,
  });

  final String label;
  final String? hint;
  final String? error;
  final ValueChanged<String> onChanged;

  /// A key of several lines cannot stand in a covered box, which has one.
  final bool hasLines;

  @override
  Widget build(BuildContext context) => TextField(
    obscureText: !hasLines,
    maxLines: hasLines ? 5 : 1,
    autocorrect: false,
    enableSuggestions: false,
    // A keyboard that learns what is typed would keep it.
    enableIMEPersonalizedLearning: false,
    keyboardType: hasLines ? TextInputType.multiline : TextInputType.visiblePassword,
    textDirection: TextDirection.ltr,
    onChanged: onChanged,
    decoration: InputDecoration(
      labelText: label,
      alignLabelWithHint: hasLines,
      helperText: hint,
      helperMaxLines: 4,
      errorText: error,
      errorMaxLines: 4,
    ),
  );
}

/// An act that asks nothing but whether it is meant.
PageAct sureAct(
  String label, {
  String? title,
  String? body,
  bool danger = false,
  Object? about,
  required Future<void> Function() send,
  required String done,
}) => askAct(
  label,
  title: title ?? label,
  body: body,
  danger: danger,
  about: about,
  asks: () async =>
      (_) => const <FormAsk>[],
  send: (_) => send(),
  done: done,
);

/// What a provider asks before it can be read, in its own words: where the right is given, which boxes are ticked,
/// and which never.
class WhatItAsks extends StatelessWidget {
  const WhatItAsks(this.connector, {super.key, this.withNeeds = false});

  final Json connector;
  final bool withNeeds;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'provider.$key');
    final connect = mapOf(connector['connect']);
    final reads = listOf(connect['reads']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (wordOf(strings, connect, 'how') case final how?) FactRow(t('how'), value: how),
        if (reads.isNotEmpty)
          FactRow(t('tick'), child: Text(isolated(reads.join(', ')), textAlign: TextAlign.end)),
        FactRow(t('never'), value: wordOf(strings, connect, 'wide') ?? t('neverAll')),
        if (withNeeds)
          FactRow(
            t('needs'),
            value: formats.list([
              for (final one in [...rowsOf(connect['settings']), ...rowsOf(connect['secrets'])])
                namedOf(strings, one),
            ]),
          ),
      ],
    );
  }
}

/// The days between the first and the last that were read, with those that are missing left open in it.
class DaysLine extends StatelessWidget {
  const DaysLine(this.coverage, {super.key});

  final Json coverage;

  static int _at(Object? moment) => DateTime.parse('$moment').millisecondsSinceEpoch;

  @override
  Widget build(BuildContext context) {
    if (coverage['from'] == null || coverage['to'] == null) return const SizedBox.shrink();
    final colors = PremierColors.of(context);
    final holes = [
      for (final hole in rowsOf(coverage['holes'])) (_at(hole['from']), _at(hole['to'])),
    ]..sort((one, other) => one.$1.compareTo(other.$1));
    final (begin, end) = (_at(coverage['from']), _at(coverage['to']));
    final parts = <(int, bool)>[];
    var reached = begin;
    for (final (from, to) in holes) {
      if (from > reached) parts.add((from - reached, false));
      parts.add((to - from, true));
      if (to > reached) reached = to;
    }
    if (reached < end || parts.isEmpty) parts.add((end - reached, false));
    final whole = parts.fold(0, (sum, one) => sum + one.$1).clamp(1, 1 << 52);

    // What it shows stands beneath it in words.
    return ExcludeSemantics(
      child: SizedBox(
        height: 10,
        child: Row(
          spacing: 2,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (size, isHole) in parts)
              Expanded(
                // A gap of an hour in two years is still seen.
                flex: (size * 1000 ~/ whole).clamp(isHole ? 14 : 1, 1000),
                child: DecoratedBox(
                  decoration: bead(
                    context,
                    isHole ? null : colors.positive,
                    corner: 2,
                    edge: colors.warning,
                    width: 1.5,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// The days of a gap: one of a day says that day once.
String gapOf(Strings strings, Formats formats, Json hole) {
  final (from, to) = (
    formats.date('${hole['first_day'] ?? hole['from']}'),
    formats.date('${hole['last_day'] ?? hole['to']}'),
  );

  return from == to
      ? centerSay(strings, 'reading.missingDay', {'from': isolated(from)})
      : centerSay(strings, 'reading.missingDays', {'from': isolated(from), 'to': isolated(to)});
}

/// The first page of an account that was tried: what came, as it would stand here.
class SeenPage extends StatelessWidget {
  const SeenPage(this.page, {super.key});

  final Json page;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String say(Object? word) =>
        inLanguage(strings, mapOf(word)['text'], mapOf(word)['text_ar']) ?? '';
    String t(String key, [Map<String, Object?>? args]) =>
        strings('enterprise.builder.preview.$key', args);
    String of(Json field) => switch (field['type']) {
      _ when field['value_label'] != null => say(field['value_label']),
      'person' || 'private' => t('closed'),
      'flag' => t(field['value'] == true ? 'yes' : 'no'),
      'moment' => isolated(formats.dateTime('${field['value']}')),
      'day' => isolated(formats.date('${field['value']}')),
      _ => isolated('${field['value']}'),
    };

    return RowsCard(
      title: t('sum', {
        'came': formats.count(idOf(page['came'])),
        'taken': formats.count(idOf(page['taken'])),
        'refused': formats.count(idOf(page['refused_all'])),
      }),
      head: [if (page['rows_not_shown'] != null) ProseText(centerSay(strings, 'steps.closedRows'))],
      rows: [
        for (final row in rowsOf(page['rows']))
          RowTile(
            title: isolated('${row['key']}'),
            lines: [
              for (final field in rowsOf(row['fields']))
                if (field['value'] != null && field['type'] != 'rows')
                  '${say(field['label'])}: ${of(field)}',
            ],
          ),
      ],
      foot: [
        for (final one in rowsOf(page['refused']))
          ProseText(
            [
              if (one['key'] != null) isolated('${one['key']}'),
              if (one['label'] != null) say(one['label']),
              say(one['says']),
            ].join(': '),
          ),
      ],
      empty: centerSay(strings, 'phone.noRow'),
    );
  }
}
