/// What can be moved in a question: a line each, with what it is now under its name and the box for what is tried at its
/// end. An empty box keeps what the facts say.
library;

import 'package:flutter/services.dart';

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show Json, amidLine, rowsOf;
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart' show isolateFigure;
import '../../../widgets/primitives.dart';
import 'what_if_parts.dart';

/// How one lever stands: what the facts say, what is usual where they say nothing, or that somebody has to say it.
class LeverStands {
  const LeverStands(
    this.key,
    this.name,
    this.unit, {
    this.value,
    this.label,
    this.day,
    this.why,
    this.isSigned = false,
    this.metric,
  });

  factory LeverStands.of(Strings strings, Json lever, Json now, String currency) {
    final its = mapOf(now['${lever['key']}']);
    final unit = switch ('${lever['unit']}') {
      'money' => currency,
      'number' => '',
      final unit => whatIfSay(strings, 'units.$unit'),
    };
    String figure(Object? value) {
      final number = Decimal.tryParse('$value');
      final places = number == null ? 0 : (number.scale > 3 ? 3 : number.scale);

      final said = '${Formats(strings.locale.languageCode).decimal(number, places: places)} $unit'
          .trim();

      // A per cent and a currency follow their digits from left to right, a word the way it is read.
      return const {'days', 'times'}.contains(lever['unit']) ? isolated(said) : isolateFigure(said);
    }

    final (name, why) = (saidIn(strings, lever['title']), saidIn(strings, its['why']));
    LeverStands stands({String? value, String? label, Object? raw}) => LeverStands(
      '${lever['key']}',
      name,
      unit,
      value: value,
      label: label,
      metric: raw == null
          ? null
          : Metric(
              state: MetricState.ok,
              raw: '$raw',
              currency: lever['unit'] == 'money' ? currency : null,
            ),
      day: its['value'] == null || its['to'] == null ? null : '${its['to']}',
      why: why.isEmpty ? null : why,
      isSigned: '${lever['least'] ?? ''}'.startsWith('-'),
    );
    if (its['state'] == 'withheld') return stands(label: whatIfSay(strings, 'withheld'));
    if (its['value'] != null) return stands(value: figure(its['value']), raw: its['value']);
    if (lever['usual'] != null) {
      return stands(
        value: figure(lever['usual']),
        label: whatIfSay(strings, 'assumed'),
        raw: lever['usual'],
      );
    }

    return stands(label: whatIfSay(strings, 'notKnown'));
  }

  final String key;
  final String name;
  final String unit;

  /// Null where nobody knows it, or it is closed to this reader.
  final String? value;

  /// What it is where it is not simply what the facts say now.
  final String? label;

  /// The day it is known until.
  final String? day;

  /// Where it comes from, or why there is none.
  final String? why;

  /// It may go below nought.
  final bool isSigned;

  /// The same as [value], for where it is set large.
  final Metric? metric;

  String get called => unit.isEmpty ? name : '$name ($unit)';
}

/// How many levers a question shows before its answer: a hand goes through six boxes and not through twelve.
const _inSight = 6;

/// The levers in the order of the server, and which of them are put away: before an answer what comes after the first
/// six, and the last ones that nobody has to say and no fact tells; beside an answer (`kept`) all but those that were tried in it and those that have to be
/// said. One or two are no more than two lines, so they stay.
({List<Json> first, List<Json> rest}) foldedOf(List<Json> levers, Json now, [Set<String>? kept]) {
  bool isAside(Json one) {
    final its = mapOf(now['${one['key']}']);

    return one['is_needed'] != true && its['value'] == null && its['state'] != 'withheld';
  }

  var from = math.min(levers.length, _inSight);
  while (from > 1 && isAside(levers[from - 1])) {
    from--;
  }
  bool isFirst(int at) =>
      isMissing(levers[at], now, const {}) ||
      (kept == null ? at < from : at == 0 || kept.contains('${levers[at]['key']}'));
  final rest = [
    for (final (at, one) in levers.indexed)
      if (!isFirst(at)) one,
  ];

  return rest.length < 3
      ? (first: levers, rest: const [])
      : (
          first: [
            for (final (at, one) in levers.indexed)
              if (isFirst(at)) one,
          ],
          rest: rest,
        );
}

/// Those somebody has to say before anything can be worked out.
bool isMissing(Json lever, Json now, Map<String, String> values) =>
    lever['is_needed'] == true &&
    lever['usual'] == null &&
    typedNumber(values['${lever['key']}'] ?? '').isEmpty &&
    mapOf(now['${lever['key']}'])['value'] == null;

/// The last day of the figures, where all that is known is known until the same one: it is then said once.
String? dayOfAll(Iterable<Json> nows) {
  final days = {
    for (final now in nows)
      for (final one in now.values)
        if (mapOf(one) case final its when its['value'] != null && its['to'] != null)
          '${its['to']}',
  };

  return days.length == 1 ? days.single : null;
}

/// The levers of the whole or of one part, those that seldom matter behind one line that names them.
class LeverRows extends StatelessWidget {
  const LeverRows({
    super.key,
    required this.levers,
    required this.now,
    required this.values,
    required this.currency,
    required this.onChanged,
    this.called,
    this.day,
    this.kept,
    this.more = const [],
  });

  final List<Json> levers;
  final Json now;
  final Map<String, String> values;
  final String currency;
  final VoidCallback onChanged;

  /// The part they belong to, for whoever hears a box.
  final String? called;

  /// The day the whole page is known until: said once, and not in every line.
  final String? day;
  final Set<String>? kept;

  /// What else is put away with them, by its name.
  final List<(String, Widget)> more;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (:first, :rest) = foldedOf(levers, now, kept);
    LeverRow row(Json lever) => LeverRow(
      LeverStands.of(strings, lever, now, currency),
      key: ValueKey('$called ${lever['key']}'),
      value: values['${lever['key']}'] ?? '',
      called: called,
      day: day,
      isNeeded: isMissing(lever, now, values),
      onChanged: (typed) {
        values['${lever['key']}'] = typed;
        onChanged();
      },
    );
    final names = [
      for (final one in rest) saidIn(strings, one['title']),
      for (final (name, _) in more) name,
    ];
    // Said at length by each once; the line that folds them names the first few.
    final about = [
      ?names.firstOrNull,
      for (final name in names.skip(1).take(3)) amidLine(name),
      if (names.length > 4) '…',
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in first) row(one),
        if (names.isNotEmpty)
          FoldRow(
            name: whatIfSay(strings, 'more'),
            about: about.join(strings.isArabic ? '، ' : ', '),
            isAboutKept: false,
            isOpen: rest.any((one) => typedNumber(values['${one['key']}'] ?? '').isNotEmpty),
            within: (_) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in rest) row(one), for (final (_, field) in more) field],
            ),
          ),
      ],
    );
  }
}

/// One lever: its name over what it is now, and the box at its end; under them where letters are large.
class LeverRow extends StatelessWidget {
  const LeverRow(
    this.one, {
    super.key,
    required this.value,
    required this.onChanged,
    this.called,
    this.day,
    this.isNeeded = false,
  });

  final LeverStands one;
  final String value;
  final ValueChanged<String> onChanged;
  final String? called;
  final String? day;
  final bool isNeeded;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final now = [
      if (one.value != null)
        '${one.label ?? whatIfSay(strings, 'now')}: ${one.value}'
      else ...[
        ?one.label,
        if (isNeeded) amidLine(whatIfSay(strings, 'needed')),
      ],
      if (one.day case final its? when its != day)
        amidLine(
          whatIfSay(strings, 'asOf', {
            'day': isolated(Formats(strings.locale.languageCode).date(its)),
          }),
        ),
    ];
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        // The box is heard by this name.
        ExcludeSemantics(child: Text(one.name, style: context.type.titleSmall)),
        ProseText(
          now.join(strings.isArabic ? '، ' : ', '),
          style: (isNeeded ? context.type.labelMedium : context.type.bodySmall)?.copyWith(
            color: isNeeded ? context.hues.amber.ink : shades.text2,
          ),
        ),
      ],
    );
    final box = TriedBox(
      called: called == null ? one.called : '$called: ${one.called}',
      unit: one.unit,
      isSigned: one.isSigned,
      value: value,
      onChanged: onChanged,
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: LayoutBuilder(
        builder: (context, room) => MediaQuery.textScalerOf(context).scale(1) > 1.3
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [words, box],
              )
            : Row(
                spacing: Space.three,
                children: [
                  Expanded(child: words),
                  SizedBox(width: room.maxWidth < 420 ? 128 : 176, child: box),
                ],
              ),
      ),
    );
  }
}

/// The box a value is tried in, with its unit at the end.
class TriedBox extends StatefulWidget {
  const TriedBox({
    super.key,
    required this.called,
    required this.unit,
    this.isSigned = false,
    required this.value,
    required this.onChanged,
  });

  final String called;
  final String unit;
  final bool isSigned;
  final String value;
  final ValueChanged<String> onChanged;

  @override
  State<TriedBox> createState() => _TriedBoxState();
}

class _TriedBoxState extends State<TriedBox> {
  late final _typed = TextEditingController(text: widget.value);

  @override
  void didUpdateWidget(TriedBox old) {
    super.didUpdateWidget(old);
    if (widget.value != old.value && widget.value != _typed.text) _typed.text = widget.value;
  }

  @override
  void dispose() {
    _typed.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Semantics(
      label: widget.called,
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: TextField(
          controller: _typed,
          onChanged: (typed) {
            setState(() {});
            widget.onChanged(typed);
          },
          keyboardType: TextInputType.numberWithOptions(decimal: true, signed: widget.isSigned),
          inputFormatters: [
            FilteringTextInputFormatter.allow(
              RegExp('[0-9\u0660-\u0669\u06F0-\u06F9.,\u066B\u066C \u2212-]'),
            ),
          ],
          textInputAction: TextInputAction.next,
          textAlign: TextAlign.end,
          style: context.type.titleMedium,
          decoration: InputDecoration(
            isDense: true,
            // What it is counted in stands in the empty box, and after the digits once there are some. The name of the box has
            // said it to whoever hears the page.
            hint: widget.unit.isEmpty
                ? null
                : ExcludeSemantics(child: Text(widget.unit, textAlign: TextAlign.end)),
            suffix: widget.unit.isEmpty || _typed.text.isEmpty
                ? null
                : ExcludeSemantics(child: Text(widget.unit)),
            contentPadding: const EdgeInsets.symmetric(
              horizontal: Space.three,
              vertical: Space.three,
            ),
            constraints: const BoxConstraints(minHeight: 48),
          ),
        ),
      ),
    ),
  );
}

/// How the parts compare in what they are about: the first lever, drawn for those whose value is known. Null for fewer
/// than two of them.
List<Bar>? partsDrawn(List<TriedPart> parts, Json? lever) {
  final bars = [
    for (final part in parts)
      if (Decimal.tryParse('${mapOf(part.now['${lever?['key']}'])['value']}') case final value?)
        Bar(part.name, value),
  ];

  return bars.length < 2 ? null : bars;
}

/// What the server says a lever is now, as a figure whose reason can be asked for.
Metric? factOf(Object? now) {
  final its = mapOf(now);
  final why = mapOf(its['why']);
  if (why.isEmpty) return null;
  final (en, ar) = ('${why['en'] ?? why['text'] ?? ''}', '${why['ar'] ?? why['text_ar'] ?? ''}');
  final isKnown = its['value'] != null;

  return Metric(
    state: isKnown ? MetricState.estimated : MetricState.unavailable,
    raw: its['value'],
    detail: isKnown ? null : en,
    detailAr: isKnown ? null : ar,
    basis: isKnown ? en : null,
    basisAr: isKnown ? ar : null,
  );
}

/// The levers of the whole, or those of one part.
List<Json> leversOf(Json question, {bool ofAPart = false}) =>
    rowsOf(question[ofAPart ? 'levers_of_a_part' : 'levers']);

/// The facts of the whole by the key of their lever.
Json nowOf(Json question) => {for (final one in leversOf(question)) '${one['key']}': one['now']};
