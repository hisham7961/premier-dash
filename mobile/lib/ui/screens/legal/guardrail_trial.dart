/// What a policy would have done: to each operation if it were tried now, and to everything that was
/// really done over the days somebody chooses.
///
/// It decides nothing and holds nothing. It is asked for and never worked out by itself, because the
/// answer is about the words as they stood when the button was pressed.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'guardrail_gate.dart';
import 'guardrail_pieces.dart';

class TryPolicy extends StatefulWidget {
  const TryPolicy(
    this.words, {
    super.key,
    required this.ask,
    required this.about,
    required this.note,
    this.live = false,
  });

  final GuardrailWords words;
  final Future<Json> Function(int days) ask;

  /// What the answer depends on. An answer about other words is taken away with them.
  final String about;

  /// Which words are tried.
  final String note;

  /// They are the ones in force, so there is nothing to compare them with.
  final bool live;

  @override
  State<TryPolicy> createState() => _TryPolicyState();
}

class _TryPolicyState extends State<TryPolicy> {
  static const _lengths = [30, 90, 365];
  int _days = 90;
  bool _asked = false;

  @override
  void didUpdateWidget(TryPolicy old) {
    super.didUpdateWidget(old);
    if (widget.about != old.about) _asked = false;
  }

  /// Words that do not go together are refused with a sentence for each problem, which tells whoever
  /// is writing them what to change.
  Future<({Json said, ApiException? refused})> _load() async {
    try {
      return (said: mapOf((await widget.ask(_days))['data']), refused: null);
    } on ApiException catch (cause) {
      if (!cause.isValidation) rethrow;

      return (said: const <String, dynamic>{}, refused: cause);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.guardrail.$key');

    return Tile(
      title: t('tryTitle'),
      about: widget.note,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Segments<int>(
              isWide: true,
              choices: [
                for (final days in _lengths) (days, strings.plural('legal.guardrail.days', days)),
              ],
              chosen: _days,
              onChoose: (chosen) => setState(() => _days = chosen),
            ),
            if (!_asked)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(t('try'), onPressed: () => setState(() => _asked = true)),
              )
            else
              AsyncSection<({Json said, ApiException? refused})>(
                key: ValueKey('${widget.about}/$_days'),
                load: _load,
                rows: 4,
                builder: (context, answer) => switch (answer.refused) {
                  final cause? => RefusalNote(refusalsOf(strings, cause)),
                  null => _Tried(widget.words, answer.said, live: widget.live),
                },
              ),
          ],
        ),
      ),
    );
  }
}

class _Tried extends StatelessWidget {
  const _Tried(this.words, this.answer, {required this.live});

  final GuardrailWords words;
  final Json answer;
  final bool live;

  /// What came of it, in a sentence or two.
  String _said(BuildContext context, Json past) {
    final strings = Strings.of(context);
    final period = formatsOf(context).range('${past['from']}', '${past['to']}') ?? '';
    final count = (past['looked_at'] as num?)?.toInt() ?? 0;
    final different = (past['different'] as num?)?.toInt() ?? 0;
    if (count == 0) return strings('legal.guardrail.nothingDone', {'period': period});

    final lookedAt = strings.plural('legal.guardrail.lookedAt', count, {'period': period});
    if (live) return lookedAt;

    return '$lookedAt '
        '${different == 0 ? strings('legal.guardrail.noneDifferent') : strings.plural('legal.guardrail.different', different)}';
  }

  /// The ones somebody would want to read: answered otherwise than today, or stopped as things are.
  List<Json> _listed(Json past) => [
    for (final one in rowsOf(past['answers']))
      if (live || one['before'] != one['effect']) one,
  ];

  /// What the assistant looked up is counted and never listed, and a long list stops somewhere.
  int _unlisted(Json past, List<Json> listed) {
    if (live) return (past['not_listed'] as num?)?.toInt() ?? 0;
    final shown = {for (final one in listed) (one['at'], one['operation'], '${one['summary']}')};

    return max(0, ((past['different'] as num?)?.toInt() ?? 0) - shown.length);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.guardrail.$key');

    final now = rowsOf(answer['now']);
    final past = mapOf(answer['past']);
    final listed = _listed(past);
    final unlisted = _unlisted(past, listed);
    final leftOut = (past['left_out'] as num?)?.toInt() ?? 0;

    String whose(Json one) {
      final companies = namesOf(context, rowsOf(one['companies']));

      return companies.isEmpty ? named(nameOf(strings, one['entity'])) : companies;
    }

    Widget small(String words) => ProseText(words, style: context.type.bodySmall);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(_said(context, past), style: context.type.titleMedium),
        if (leftOut > 0) small(strings.plural('legal.guardrail.leftOut', leftOut)),
        for (final one in rowsOf(past['by_operation']))
          EntryRow(
            name: words.operation(strings, one['operation']),
            about: [
              if (!live) '${t('asThingsAre')}: ${countsIn(context, words, 'would', one['now'])}',
              '${t('withThisPolicy')}: ${countsIn(context, words, 'would', one['tried'])}',
            ].join('\n'),
            figureText: formats.count(one['looked_at'] as num?),
            under: t('howMany'),
          ),
        if (listed.isNotEmpty || unlisted > 0)
          FoldRow(
            name: t(live ? 'whichStopped' : 'whichDifferent'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in listed)
                  EntryRow(
                    lead: GateMark(atGateOf(one['effect'])),
                    name: words.subject(strings, one),
                    about: [
                      words.word(strings, 'would', one['effect']),
                      if (!live)
                        '${t('asThingsAre')}: ${words.word(strings, 'would', one['before'])}',
                      isolated(formats.dateTime('${one['at']}')),
                    ].join('\n'),
                  ),
                if (unlisted > 0) small(strings.plural('legal.guardrail.notListed', unlisted)),
              ],
            ),
          ),
        Headline(t('ifNow')),
        if (now.isEmpty)
          ProseText(t('reachesNobody'), style: context.type.bodyMedium)
        else
          for (final one in now)
            EntryRow(
              lead: GateMark(atGateOf(one['effect'])),
              name: words.operation(strings, one['operation']),
              about: '${words.word(strings, 'would', one['effect'])}\n${whose(one)}',
            ),
        small(words.sentence(strings, 'dry_run_changes_nothing')),
        FoldRow(
          name: strings('hint.workedOut'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final key in const [
                'dry_run_reads_today',
                'dry_run_ignores_arrivals',
                'dry_run_counts_the_assistant',
              ])
                small(words.sentence(strings, key)),
            ],
          ),
        ),
      ],
    );
  }
}
