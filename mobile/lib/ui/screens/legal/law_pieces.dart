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
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart' show SectionedPage;
import 'act_sheet.dart';
import 'jurisdiction_screen.dart';
import 'legal_modules.dart';
import 'pack_screen.dart';
import 'paper_pieces.dart';
import 'rule_version_screen.dart';

extension RulesOf on Desk {
  RulesRepository get rules => RulesRepository(auth.api);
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

/// The way a version takes to force: every step, who did it and when, and what the next one asks.
///
/// What the next step takes stands under the steps, and only for somebody whose step it is. Everybody
/// else is told what it waits for and whose it is. Approving is on the page of approvals.
class PathCard extends StatelessWidget {
  const PathCard({
    super.key,
    required this.desk,
    required this.title,
    required this.path,
    this.acts = const {},
    this.others = const [],
    this.done,
  });

  final Desk desk;
  final String title;
  final Json path;

  /// What does each step, by its code.
  final Map<String, RecordAct> acts;

  /// What else can be done about the version, whatever step it is at.
  final List<RecordAct?> others;
  final Future<void> Function(Object answer)? done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final next = mapOrNull(path['next']);
    final mine = next != null && (desk.auth.user?.can('${next['permission']}') ?? false);

    final offered = [if (mine) acts[next['step']], ...others].nonNulls.toList();
    final foot = [
      if (!desk.fromOutside) ...[
        if (next?['step'] == 'approved')
          LinkText(
            strings('legal.shared.openApprovals'),
            onTap: () async {
              await openPage<void>(context, LegalModule.approvals.screen(desk.auth, desk.filters));
              if (context.mounted) await SectionedPage.refresh(context);
            },
          ),
        if (offered.isNotEmpty) ActRow(offered, done: done),
      ],
    ];

    return Panel(
      title: title,
      rows: [
        for (final step in rowsOf(path['steps']))
          PanelRow(
            children: [
              FigureRow(
                start: Text(saidOf(strings, step['name']) ?? '', style: theme.textTheme.bodyLarge),
                end: switch (step['state']) {
                  'done' => UprightIcon(Signs.check, size: 18, color: colors.positive),
                  'now' => StatusChip(strings('legal.law.now'), tone: colors.warning),
                  _ => const SizedBox.shrink(),
                },
              ),
              if (step['state'] == 'done')
                if (_who(context, strings, step) case final who when who.isNotEmpty)
                  ProseText(who, style: theme.textTheme.bodySmall),
              if (step['state'] == 'open')
                ProseText(saidOf(strings, step['note']) ?? '', style: theme.textTheme.bodySmall),
              if (next != null && step['step'] == next['step']) ...[
                ProseText(saidOf(strings, next) ?? '', style: theme.textTheme.bodyMedium),
                if (whoseStep(strings, next, mine: mine) case final whose?)
                  ProseText(whose, style: theme.textTheme.bodySmall),
              ],
            ],
          ),
      ],
      foot: foot.isEmpty
          ? null
          : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: foot),
    );
  }

  static String _who(BuildContext context, Strings strings, Json step) => together(strings, [
    if (step['by'] != null) named(step['by']),
    if (step['at'] case final String at) isolated(formatsOf(context).dateTime(at)),
  ]);
}

/// What a rule asks, or how it was answered, as sentences under sentences.
class ConditionTree extends StatelessWidget {
  const ConditionTree(this.node, {super.key, this.deep = 0});

  /// `{text, children}`, with `answer`, `said` and `because` where it was answered.
  final Json node;
  final int deep;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final because = saidOf(strings, node['because']);

    final here = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        ProseText(saidOf(strings, node['text']) ?? '', style: theme.textTheme.bodyLarge),
        if (node['answer'] != null)
          StatusChip(
            saidOf(strings, node['said']) ?? '',
            tone: answerTone(context, node['answer']),
          ),
        if (because != null) ProseText(because, style: theme.textTheme.bodySmall),
        for (final child in rowsOf(node['children'])) ConditionTree(child, deep: deep + 1),
      ],
    );

    return deep == 0
        ? here
        : Container(
            margin: const EdgeInsets.only(top: 4),
            padding: const EdgeInsetsDirectional.only(start: 12),
            decoration: BoxDecoration(
              border: BorderDirectional(
                start: BorderSide(color: colors.muted.withValues(alpha: 0.3), width: 2),
              ),
            ),
            child: here,
          );
  }
}

/// The cases a rule has to come out right in: what each expects, and why one came out otherwise.
class CaseRow extends StatelessWidget {
  const CaseRow(this.row, {super.key});

  final Json row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final passed = row['passed'] == true;

    return PanelRow(
      children: [
        FigureRow(
          start: Text(isolated(nameOf(strings, row) ?? ''), style: theme.textTheme.bodyLarge),
          end: StatusChip(
            strings(passed ? 'legal.law.passed' : 'legal.law.failed'),
            tone: passed ? colors.positive : colors.negative,
          ),
        ),
        if (passed)
          ProseText(
            strings('legal.law.expects.${row['expects']}'),
            style: theme.textTheme.bodySmall,
          )
        else
          for (final why in rowsOf(row['why']))
            ProseText(
              saidOf(strings, why) ?? '',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.negative),
            ),
      ],
    );
  }
}

/// What a version says that another does not, field by field: what it was, and what it is.
class DifferenceLines extends StatelessWidget {
  const DifferenceLines(this.differs, {super.key});

  final Object? differs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String side(Object? words) {
      final said = together(strings, [for (final one in rowsOf(words)) saidOf(strings, one)]);

      return said.isEmpty ? strings('legal.law.saidNothing') : said;
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        for (final one in rowsOf(differs))
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              Text(saidOf(strings, one['label']) ?? '', style: theme.textTheme.labelLarge),
              ProseText(
                '${strings('legal.law.was')} ${side(one['was'])}',
                style: theme.textTheme.bodySmall,
              ),
              ProseText(
                '${strings('legal.law.becomes')} ${side(one['now'])}',
                style: theme.textTheme.bodyMedium,
              ),
            ],
          ),
      ],
    );
  }
}
