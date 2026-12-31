/// What the pages about places and rules share on a handset: how a state is colored, the way a
/// version still has to go, what a rule asks as sentences under sentences, and its cases.
///
/// A step that waits says whose it is, and is taken from here by whoever that is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/rules_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'jurisdiction_screen.dart';
import 'pack_screen.dart';
import 'paper_pieces.dart';
import 'rule_version_screen.dart';

extension RulesOf on Desk {
  RulesRepository get rules => RulesRepository(auth.api);
}

/// Words that may be none, for a line that is then not there.
extension IfAny on String {
  String? get ifAny => isEmpty ? null : this;
}

/// An answer, or null where there is no such record.
Future<T?> unlessGone<T>(Future<T> Function() ask) async {
  try {
    return await ask();
  } on ApiException catch (cause) {
    if (cause.status == 404) return null;
    rethrow;
  }
}

/// How far a place is supported. Only a signature that still covers everything is green.
Color? supportTone(BuildContext context, Object? code) {
  final colors = PremierColors.of(context);

  return switch (code) {
    'certified' => colors.positive,
    'rules_approved' => colors.info,
    _ => null,
  };
}

/// Where a subject of a place's law, or one version of a rule, has got to.
Color? standingTone(BuildContext context, Object? code) {
  final colors = PremierColors.of(context);

  return switch (code) {
    'in_force' || 'active' => colors.positive,
    'reviewed' || 'verified' || 'no_longer' => colors.warning,
    'starts_later' || 'draft' || 'researched' => colors.info,
    _ => null,
  };
}

Color? answerTone(BuildContext context, Object? answer) {
  final colors = PremierColors.of(context);

  return switch (answer) {
    'yes' => colors.positive,
    'unknown' => colors.warning,
    _ => null,
  };
}

/// Opens a page about the law, over the one it was opened from.
Future<void> openPlace(BuildContext context, Desk desk, Object? id) => openPage<void>(
  context,
  JurisdictionScreen(auth: desk.auth, filters: desk.filters, id: idOf(id)),
);

Future<void> openSubject(BuildContext context, Desk desk, Object? id, {Object? version}) =>
    openPage<void>(
      context,
      PackScreen(desk: desk, id: idOf(id), version: version == null ? null : idOf(version)),
    );

/// The way to a subject, or null for an adviser from outside: its page is about how the law of the
/// subject is prepared, and they read the rules themselves.
VoidCallback? intoSubject(BuildContext context, Desk desk, Object? id, {Object? version}) =>
    desk.fromOutside ? null : () => openSubject(context, desk, id, version: version);

/// The way to a rule, or null for whoever was given neither that version of it nor the law.
VoidCallback? intoRule(BuildContext context, Desk desk, Object? version) =>
    desk.intoRecord('legal.rule', version, () => openRule(context, desk, version));

/// The way to the law of a place, or null for whoever reads single rules of it.
VoidCallback? intoPlace(BuildContext context, Desk desk, Object? id) =>
    desk.intoRecord('legal.jurisdiction', id, () => openPlace(context, desk, id));

Future<void> openRule(BuildContext context, Desk desk, Object? version) =>
    openPage<void>(context, RuleVersionScreen(desk: desk, id: idOf(version)));

/// Words that this pack is made up, or that a model wrote the rule, with what follows from it.
class Caution extends StatelessWidget {
  const Caution(this.words, this.meaning, {super.key, this.tone});

  final String words;
  final String meaning;
  final Color? tone;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: 4,
    children: [
      StatusChip(words, tone: tone ?? PremierColors.of(context).info),
      ProseText(meaning, style: Theme.of(context).textTheme.bodySmall),
    ],
  );
}

/// The steps of a version to force, each with who took it and when.
class StepsTaken extends StatelessWidget {
  const StepsTaken(this.steps, {super.key});

  final List<Json> steps;

  static String _who(BuildContext context, Strings strings, Json step) => together(strings, [
    if (step['by'] != null) named(step['by']),
    if (step['at'] case final String at) isolated(formatsOf(context).dateTime(at)),
  ]);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final step in steps)
          EntryRow(
            name: saidOf(strings, step['name']) ?? '',
            about: switch (step['state']) {
              'done' => _who(context, strings, step),
              'open' => saidOf(strings, step['note']) ?? '',
              _ => '',
            }.ifAny,
            figure: switch (step['state']) {
              'done' => UprightIcon(Signs.check, size: 18, color: context.shades.text2),
              'now' => NewsMark(strings('legal.law.now'), news: News.signal),
              _ => null,
            },
          ),
      ],
    );
  }
}

/// What a rule asks, or how it was answered, as sentences under sentences. Where it was answered a bead stands before each:
/// filled where that is known, met in the hue of what is in order, and a ring where nobody has recorded it.
class ConditionTree extends StatelessWidget {
  const ConditionTree(this.node, {super.key, this.deep = 0, this.style});

  /// `{text, children}`, with `answer` or `state`, `said` and `because` where it was answered.
  final Json node;
  final int deep;

  /// Of its first sentence, where it leads a page.
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final answer = node['answer'] ?? node['state'];
    final said =
        saidOf(strings, node['said']) ??
        (node['state'] == null ? null : strings('legal.risk.rule.state.${node['state']}'));
    final because = saidOf(strings, node['because']);
    final isUnknown = answer == 'unknown';
    final isMet = answer == 'yes' || answer == 'matched';
    final children = [
      for (final child in rowsOf(node['children'])) ConditionTree(child, deep: deep + 1),
    ];

    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        ProseText(
          saidOf(strings, node['text']) ?? '',
          style: style ?? (deep == 0 ? context.type.titleSmall : context.type.bodyMedium),
        ),
        if (answer != null && said != null)
          Text(
            said,
            style: context.type.bodySmall?.copyWith(
              color: isUnknown ? context.hues.amber.ink : context.shades.text,
            ),
          ),
        if (because != null) ProseText(because, style: context.type.bodySmall),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        if (answer == null)
          words
        else
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: SizedBox.square(
                  dimension: Space.three,
                  child: DecoratedBox(
                    decoration: isUnknown
                        ? bead(context, null, edge: context.hues.amber.hue, width: 2)
                        : bead(context, isMet ? context.hues.teal.hue : context.shades.text3),
                  ),
                ),
              ),
              Expanded(child: words),
            ],
          ),
        if (children.isNotEmpty)
          Padding(
            padding: const EdgeInsetsDirectional.only(start: Space.three + Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: children,
            ),
          ),
      ],
    );
  }
}

/// A case a rule has to come out right in: what it expects, and why it came out otherwise. That all of them came out right
/// is said once by the list, which then asks for no word on each ([isTold]).
class CaseRow extends StatelessWidget {
  const CaseRow(this.row, {super.key, this.isTold = true});

  final Json row;
  final bool isTold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final passed = row['passed'] == true;

    return EntryRow(
      name: isolated(nameOf(strings, row) ?? ''),
      about: passed ? strings('legal.law.expects.${row['expects']}') : null,
      figure: isTold
          ? NewsMark(
              strings(passed ? 'legal.law.passed' : 'legal.law.failed'),
              news: passed ? News.good : News.critical,
            )
          : null,
      beneath: passed
          ? null
          : ProseText(
              [for (final why in rowsOf(row['why'])) ?saidOf(strings, why)].join('\n'),
              style: context.type.bodySmall,
            ),
    );
  }
}

/// What a version says that another does not, field by field: what it is, and quiet under it what it was.
class DifferenceLines extends StatelessWidget {
  const DifferenceLines(this.differs, {super.key});

  final Object? differs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String side(Object? words) {
      // Each set apart: a source written in Latin letters keeps its own order in an Arabic line.
      final said = together(strings, [
        for (final one in rowsOf(words))
          if (saidOf(strings, one) case final own?) isolated(own),
      ]);

      return said.isEmpty ? strings('legal.law.saidNothing') : said;
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        for (final one in rowsOf(differs))
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(saidOf(strings, one['label']) ?? '', style: context.type.bodySmall),
                ProseText(side(one['now']), style: context.type.titleSmall),
                ProseText(
                  '${strings('legal.law.was')} ${side(one['was'])}',
                  style: context.type.bodySmall,
                ),
              ],
            ),
          ),
      ],
    );
  }
}
