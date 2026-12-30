/// Why an operation comes as far as it does at the gate: the policy that spoke, the records it was read from, and what
/// was compared.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'duty_screen.dart';
import 'guardrail_gate.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_screen.dart';
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart' show Desk;
import 'place_parts.dart';
import 'risk_screen.dart';

/// Which policy spoke, over which record, what it asked for and what was there, and why no other policy spoke instead.
///
/// The same whether it is what would happen now or what was decided last month. Then it is read from the decision and
/// not from today's policies, so it goes on saying what was true.
class HowReached extends StatelessWidget {
  const HowReached({
    super.key,
    required this.desk,
    required this.words,
    required this.title,
    required this.answer,
    required this.entity,
    required this.companies,
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final String title;

  /// What the server said about one operation: the policy, the finding, and what was compared.
  final Json answer;
  final Json? entity;
  final List<Json> companies;

  /// Whose operation the policy is about, and whose this one was: names, which the page has.
  (String, String) _whose(BuildContext context, Strings strings, Object? scope) {
    final all = namesOf(context, companies);
    final name = nameOf(strings, entity);
    final mine = name == null ? all : named(name);

    return switch (scope) {
      'company' => (all, all),
      'legal_entity' => (mine, mine),
      _ => (words.word(strings, 'scope_kind', 'global'), mine),
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    String? said(String kind, Object? code) => words.maybe(strings, kind, code);

    final policy = mapOrNull(answer['policy']);
    final read = rowsOf(answer['considered']);
    final more = ((answer['considered_total'] as num?)?.toInt() ?? read.length) - read.length;
    final others = rowsOf(answer['overruled']);
    final compared = rowsOf(answer['dimensions']);

    return Sides([
      RowPanel(
        title: title,
        children: [
          EntryRow(
            lead: policy == null ? null : GateMark(atGateOf(policy['posture'])),
            name: policy == null ? t('noPolicy') : policyTitle(strings, policy),
            about: together(strings, [
              if (policy != null) said('posture', policy['posture']),
            ]).ifAny,
            goesOn: policy?['id'] != null,
            onTap: policy?['id'] == null
                ? null
                : () => desk.open(
                    context,
                    GuardrailPolicyScreen(desk: desk, id: idOf(policy!['id'])),
                  ),
          ),
          if (said('because', answer['because']) case final because?)
            ProseText(because, style: context.type.bodySmall),
          EntryRow(
            name: said('finding', answer['finding']) ?? '',
            about: said('detail', answer['detail']),
          ),
        ],
      ),
      if (answer['softens_a_firmer_policy'] == true)
        NoteBox(tone: Urgency.warning, title: t('softens'), lines: [t('softensBody')]),
      if (read.isNotEmpty)
        Aside(
          RowPanel(
            title: t('recordsRead'),
            children: [
              ShortList(first: 3, says: strings('statistics.showAll', {'n': read.length}), [
                for (final one in read) _record(context, strings, one),
                if (more > 0)
                  ProseText(
                    strings.plural('legal.guardrail.moreRecords', more),
                    style: context.type.bodySmall,
                  ),
              ]),
            ],
          ),
        ),
      if (compared.isNotEmpty || others.isNotEmpty)
        Tile(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (compared.isNotEmpty)
                PartOfPlace(
                  name: t('compared'),
                  child: _within([..._sides(context, strings, compared, policy)]),
                ),
              if (others.isNotEmpty)
                PartOfPlace(
                  name: t('others'),
                  stands: formatsOf(context).count(others.length),
                  child: _within([
                    for (final other in others)
                      EntryRow(
                        lead: GateMark(atGateOf(other['posture'])),
                        name: policyTitle(strings, other),
                        about: [
                          words.word(strings, 'posture', other['posture']),
                          t('overruled', {
                            'why': words.word(strings, 'closer_by', other['because']),
                          }),
                        ].join('\n'),
                      ),
                  ]),
                ),
            ],
          ),
        ),
    ]);
  }

  static Widget _within(List<Widget> rows) => Padding(
    padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.four),
    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
  );

  /// What the policy asks for with what was there; what it leaves open follows under one word.
  List<Widget> _sides(BuildContext context, Strings strings, List<Json> compared, Json? policy) {
    String t(String key) => strings('legal.guardrail.$key');

    (String, String) sides(Json one) {
      final rule = ruleOf(strings, answer['rule_called'], answer['rule_version']);
      final own = switch (one['key']) {
        'scope' => _whose(context, strings, policy?['scope_kind']),
        'rule_version' => (rule, rule),
        _ => null,
      };
      final had = own?.$2 ?? labelOf(strings, one['had'], '');

      return (own?.$1 ?? labelOf(strings, one['wanted'], ''), had.ifAny ?? t('nothingOnRecord'));
    }

    final any = [
      for (final one in compared)
        if (one['state'] == 'not_asked') one,
    ];
    String of(Json one) => words.word(strings, 'dimension', one['key']);

    return [
      for (final one in compared)
        if (!any.contains(one))
          if (sides(one) case (final wanted, final had))
            EntryRow(
              name: of(one),
              about: wanted == had
                  ? had
                  : '${t('policyAsks')}: $wanted\n${t('thisOperation')}: $had',
            ),
      if (any.isNotEmpty) ...[
        Padding(
          padding: const EdgeInsets.only(top: Space.three, bottom: Space.two),
          child: Headline(words.word(strings, 'dimension_state', 'not_asked')),
        ),
        Pairs([for (final one in any) (of(one), sides(one).$2)]),
      ],
    ];
  }

  /// The page of a record on the registers. A company matched to no legal entity has none.
  Widget? _pageOf(Json one) {
    final whose = entity;
    if (whose == null) return null;

    final of = Desk(auth: desk.auth, filters: desk.filters, entity: whose);

    return switch (one['source']) {
      'risk' => RiskScreen(desk: of, id: idOf(one['id'])),
      'obligation' => DutyScreen(desk: of, id: idOf(one['id'])),
      _ => null,
    };
  }

  /// A record that was read: what it is, what it was counted as, where it is kept and since when.
  Widget _record(BuildContext context, Strings strings, Json one) {
    String word(String kind, Object? code) => words.word(strings, kind, code);
    final page = _pageOf(one);
    final lacks = together(strings, [
      for (final code in listOf(one['missing'])) word('missing', code),
    ]);

    return EntryRow(
      name:
          words.maybe(strings, 'violation_type', one['violation_type']) ??
          word('source', one['source']),
      about: [
        together(strings, [
          word('finding', one['counted_as'] ?? one['kind']),
          if (one['severity'] case final severity?)
            '${strings('legal.guardrail.severity')}: ${word('severity', severity)}',
        ]),
        if (lacks.isNotEmpty) strings('legal.guardrail.lacks', {'what': lacks}),
        together(strings, [
          word('source', one['source']),
          named(nameOf(strings, one['jurisdiction'])),
          ruleOf(strings, one['rule_called'], one['rule_version_label']),
        ]),
        if (one['since'] case final since?)
          '${strings('legal.guardrail.onRecordSince')} ${isolated(formatsOf(context).date('$since'))}',
      ].join('\n'),
      goesOn: page != null,
      onTap: page == null ? null : () => openPage<void>(context, page),
    );
  }
}

/// Why one operation would meet what it would meet if it were tried now.
class WhyScreen extends StatelessWidget {
  const WhyScreen({
    super.key,
    required this.desk,
    required this.words,
    required this.operation,
    required this.answer,
    required this.entity,
    this.decided,
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final String operation;
  final Json answer;
  final Json entity;

  /// How often it met each outcome of late.
  final Object? decided;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(answer['companies']);
    final lately = countsIn(context, words, 'effect', decided);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.guardrail.title'))),
      body: SectionedPage(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            AtTheGate(
              name: words.operation(strings, operation),
              about: companies.isEmpty ? null : namesOf(context, companies),
              at: atGateOf(answer['effect']),
              says: words.word(strings, 'would', answer['effect']),
              because: [
                words.maybe(strings, 'what_to_do', answer['finding']),
                if (lately.isNotEmpty) strings('legal.guardrail.lately', {'counts': lately}),
              ],
            ),
            HowReached(
              desk: desk,
              words: words,
              title: strings('legal.guardrail.ifNow'),
              answer: answer,
              entity: entity,
              companies: companies,
            ),
          ],
        ),
      ),
    );
  }
}
