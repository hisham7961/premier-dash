/// The approved rule a risk breaks: whether each thing that rule turns on is met, and the sheet that
/// names it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' as duty show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'form_asks.dart';
import 'paper_pieces.dart';
import 'risk_acts.dart';
import 'scenario_forms.dart' show answerChoices, answerHeld, answerSent, ruleAsk;

/// The rule, and what each of its conditions came to on the day it happened.
///
/// What nobody has recorded is "not known", never "met". A risk with something open here is not
/// confirmed without an authority's own decision.
class BrokenRule extends StatelessWidget {
  const BrokenRule({super.key, required this.desk, required this.risk});

  final Desk desk;
  final Json risk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final about = mapOf(risk['applicability']);
    final rule = mapOrNull(about['rule']);
    final answer = about['answer'];
    final mayChange = desk.mayOblige && about['may_change'] == true;
    // Confirmed all the same, because an authority decided what could not be shown here.
    final wasDecided =
        rule != null &&
        about['may_change'] != true &&
        answer != 'matched' &&
        risk['determination'] != 'possible' &&
        risk['determining_document'] != null;
    String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));

    return Panel(
      title: strings('legal.risk.ruleBroken'),
      note: rule == null ? strings('legal.risk.rule.none') : null,
      rows: [
        if (rule != null) ...[
          PanelRow(
            children: [
              Text(
                named(titleOf(strings, rule) ?? '${rule['rule_key']}'),
                style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
              ),
              ProseText(
                [
                  strings('legal.risk.rule.version', {
                    'version': isolated('${rule['rule_version_label']}'),
                    'date': day(rule['effective_from']),
                  }),
                  if (risk['source_locator'] case final where?)
                    strings('legal.risk.rule.locator', {'where': named(where)}),
                ].join(' '),
                style: small,
              ),
            ],
          ),
          PanelRow(
            children: [
              Text(
                rule['is_approved'] == true
                    ? strings('legal.risk.rule.outcome.${answer ?? 'unchecked'}')
                    : strings('legal.risk.rule.notApproved'),
                style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
              ),
              if (wasDecided) ProseText(strings('legal.risk.rule.decidedElsewhere'), style: small),
              if (mapOrNull(about['trace']) case final trace?) ConditionLines([trace]),
              if (answer != null)
                ProseText(
                  [
                    strings('legal.risk.rule.readOn.${about['on_because']}', {
                      'date': day(about['on']),
                    }),
                    strings('legal.risk.rule.checkedOn', {'date': day(about['checked_at'])}),
                  ].join(' '),
                  style: small,
                ),
            ],
          ),
        ],
      ],
      foot: mayChange
          ? ActRow([
              if (rule != null)
                RecordAct(strings('legal.risk.rule.again'), () async {
                  await risksOf(desk).nameRule(idOf(risk['id']));

                  return true;
                }),
              RecordAct.asking(
                strings(rule == null ? 'legal.risk.rule.name' : 'legal.risk.rule.change'),
                () => RuleSheet(desk: desk, risk: risk),
              ),
            ])
          : null,
    );
  }
}

/// The conditions of a rule, one inside another as the rule has them, with what each came to in a
/// word beside it.
class ConditionLines extends StatelessWidget {
  const ConditionLines(this.lines, {super.key});

  /// Lines of `{text, state, because, children}`, each sentence as `{en, ar}`.
  final List<Json> lines;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    Color wears(Object? state) => switch (state) {
      'matched' => colors.text,
      'unknown' => colors.warning,
      _ => colors.muted,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final line in lines)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                FigureRow(
                  start: ProseText(
                    duty.saidOf(strings, line['text']) ?? '',
                    style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
                  ),
                  end: Text(
                    strings('legal.risk.rule.state.${line['state']}'),
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: wears(line['state']),
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
                if (duty.saidOf(strings, line['because']) case final why?)
                  ProseText(why, style: theme.textTheme.bodySmall),
                if (rowsOf(line['children']) case final inside when inside.isNotEmpty)
                  DecoratedBox(
                    decoration: BoxDecoration(
                      border: BorderDirectional(
                        start: BorderSide(color: theme.dividerTheme.color ?? theme.dividerColor),
                      ),
                    ),
                    child: Padding(
                      padding: const EdgeInsetsDirectional.only(start: 12),
                      child: ConditionLines(inside),
                    ),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

/// Which approved rule a risk breaks, and the few things that rule asks which no record answers.
///
/// The rules offered are those of the place on the day it happened, so both are asked first. What
/// the rule turns on is never typed here: it is the rule's own, and the company's record answers it.
class RuleSheet extends StatefulWidget {
  const RuleSheet({super.key, required this.desk, required this.risk});

  final Desk desk;
  final Json risk;

  @override
  State<RuleSheet> createState() => _RuleSheetState();
}

class _RuleSheetState extends State<RuleSheet> with Acts {
  late final RisksRepository _risks = risksOf(widget.desk);
  late final Json _known = mapOf(widget.risk['applicability']);
  late final bool _needsPlace = widget.risk['jurisdiction_id'] == null;
  int get _id => idOf(widget.risk['id']);

  /// The day somebody said it happened, where somebody did.
  late final String? _saidDay = _known['on_because'] == 'the_day_it_happened'
      ? _known['on'] as String?
      : null;

  late String? _day = _saidDay;
  late Object? _rule = mapOf(_known['rule'])['rule_version_id'];
  String? _place;

  Json _offered = const {};
  List<Json> _places = const [];
  List<Choice> _countries = const [];

  /// The answers, and the rule they are the answers to.
  Json _answers = {};
  Object? _answered;

  (String?, String?) get _where => (_day, _place);

  Json? get _chosen =>
      rowsOf(_offered['rules'])
          .where((rule) => '${rule['rule_version_id']}' == '$_rule')
          .firstOrNull;

  /// What was answered before for the rule chosen, by the thing it asks. Another reader's answer may
  /// be there without its value.
  Map<String, Json> get _already => {
    if ('$_rule' == '${mapOf(_known['rule'])['rule_version_id']}')
      for (final one in rowsOf(_known['asks']))
        if (one['is_answered'] == true) '${one['input']}': one,
  };

  Future<Json> _rules() async {
    final where = _where;
    final api = widget.desk.auth.api;
    final [read as Json, places as List<Json>] = await Future.wait<Object>([
      _risks.rules(_id, day: _day, place: int.tryParse('$_place')),
      _needsPlace && _places.isEmpty ? placesOnFile(api) : Future.value(_places),
    ]);
    final offered = await answerChoices(api, [
      for (final rule in rowsOf(read['rules'])) ...rowsOf(rule['asks']),
    ]);
    // Another day or another country may have been chosen while this one was asked about.
    if (mounted && where == _where) {
      setState(() {
        _offered = read;
        _places = places;
        _countries = countriesOffered(Strings.of(context), offered);
        _open();
      });
    }

    return read;
  }

  /// What was answered goes with the rule it was answered for.
  void _open() {
    final chosen = _chosen;
    if (chosen == null || '$_answered' == '$_rule') return;

    final already = _already;
    _answered = _rule;
    _answers = {
      for (final one in rowsOf(chosen['asks']))
        '${one['input']}': answerHeld(Strings.of(context), _countries, {
          ...one,
          'value': already['${one['input']}']?['value'],
        }),
    };
  }

  /// Another day or another country may have other rules. One that still governs stays chosen.
  void _move(void Function() change) => setState(() {
    change();
    _offered = const {};
  });

  Future<void> _check(Json chosen) async {
    final already = _already;
    final answers = {
      for (final one in rowsOf(chosen['asks']))
        if (answerSent(one, _answers['${one['input']}']) case final said
            // Emptied again, so it is taken back. One this reader may not see stays as it is.
            when said != null || already['${one['input']}']?['value'] != null)
          '${one['input']}': said,
    };
    final done = await act(
      () => _risks.nameRule(_id, {
        'legal_rule_version_id': idOf(chosen['rule_version_id']),
        if (_needsPlace) 'jurisdiction_id': int.tryParse('$_place'),
        if (_day != null || _saidDay != null) 'happened_on': _day,
        if (answers.isNotEmpty) 'answers': answers,
      }),
    );
    if (done && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final chosen = _chosen;
    final questions = rowsOf(chosen?['asks']);
    final already = _already;
    final rules = [
      for (final rule in rowsOf(_offered['rules']))
        (
          '${rule['rule_version_id']}',
          named(titleOf(strings, rule) ?? '${rule['rule_key']}'),
          null as String?,
        ),
    ];

    return ActSheet(
      title: strings('legal.risk.rule.name'),
      body: strings('legal.risk.rule.intro'),
      action: strings('legal.risk.rule.check'),
      busy: busy,
      refusals: refusals,
      onDone: chosen == null ? null : () => _check(chosen),
      children: [
        if (_places.isNotEmpty)
          FormAsk.choice(
            'jurisdiction_id',
            strings('legal.risk.place'),
            placeChoices(strings, _places),
            required: true,
          ).field(_place, (place) => _move(() => _place = place as String?)),
        FormAsk.day(
          'happened_on',
          strings('legal.risk.rule.happenedOn'),
          hint: strings('legal.risk.rule.happenedOnHint'),
        ).field(_day, (day) => _move(() => _day = day as String?)),
        AsyncSection<Json>(
          key: ValueKey(_where),
          load: _rules,
          rows: 1,
          builder: (context, read) => rules.isEmpty
              ? ProseText(
                  strings(
                    read['on'] == null ? 'legal.risk.rule.sayWhere' : 'legal.risk.rule.noRules',
                  ),
                )
              : ChoiceField(
                  label: strings('legal.risk.estimate.rule'),
                  value: _rule == null ? null : '$_rule',
                  choices: rules,
                  required: true,
                  onChanged: (rule) => setState(() {
                    _rule = rule;
                    _open();
                  }),
                ),
        ),
        if (chosen != null)
          ProseText(
            strings(
              questions.isEmpty ? 'legal.risk.rule.readFromRecord' : 'legal.risk.rule.asksIntro',
            ),
            style: small,
          ),
        if (questions.isNotEmpty)
          Column(
            // Two rules can ask a thing of one name, and a field keeps what was written in it.
            key: ValueKey('$_answered'),
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              for (final one in questions)
                ruleAsk(
                  strings,
                  _countries,
                  one,
                  hint: switch (already['${one['input']}']) {
                    {'value': null} => strings('legal.risk.rule.answeredOutOfSight'),
                    _ => null,
                  },
                ).field(
                  _answers['${one['input']}'],
                  (answer) => setState(() => _answers['${one['input']}'] = answer),
                ),
            ],
          ),
        if (rules.isNotEmpty)
          ProseText(
            strings('legal.risk.estimate.governedBy.${_offered['on_because']}', {
              'date': isolated(formatsOf(context).date('${_offered['on'] ?? ''}')),
            }),
            style: small,
          ),
        if (listOf(_offered['contested']).isNotEmpty)
          ProseText(strings('legal.risk.estimate.contested'), style: small),
      ],
    );
  }
}
