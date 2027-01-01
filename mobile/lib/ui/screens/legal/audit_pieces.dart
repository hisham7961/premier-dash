/// What the audit's pages are made of on a handset: whose books they read, the one figure they lead
/// with, what each check said, and the sheet a person acts from.
library;

import 'dart:async';
import 'dart:math' show max;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/audit_repository.dart';
import '../../../data/work_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart' show titleOf;
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../purchase_orders_screen.dart';
import '../record_detail_screens.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, StateChip;
import 'document_screen.dart';
import 'finish_work.dart';
import 'legal_modules.dart';
import 'market_pieces.dart' show PlainPage, Rights;
import 'paper_pieces.dart' show ActRow, Desk;
import 'product_markets_screen.dart';
import 'work_pieces.dart';

export '../../kit/passage.dart' show openPage;

export 'act_sheet.dart' show ActSheet, Acts, DayField, RefusalNote, formatsOf;

/// Whose books a page reads, handed on to the pages opened from it.
class AuditBooks {
  const AuditBooks({
    required this.auth,
    required this.filters,
    required this.entityId,
    this.companyId,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entityId;

  /// Null leaves it to the server, which answers for the entity's first.
  final int? companyId;

  AuditRepository get calls => AuditRepository(auth.api, entityId);

  /// Whose papers can show that something was put right.
  Desk get desk => Desk(auth: auth, filters: filters, entity: {'id': entityId});

  AuditBooks of(int companyId) =>
      AuditBooks(auth: auth, filters: filters, entityId: entityId, companyId: companyId);
}

void sayDone(BuildContext context, String words) =>
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(words)));

/// Asks the one region around [context] again, and leaves the rest of the page alone.
Future<void> askAgain(BuildContext context) async =>
    context.findAncestorStateOfType<AsyncSectionState<Map<String, dynamic>>>()?.refresh();

/// The frame of a page opened from the audit's own. In a wide window its pieces stand in two columns where they are laid in
/// [Sides] or [Gripping]; one that lays them itself keeps the width a line is read at.
class AuditPage extends StatelessWidget {
  const AuditPage({
    super.key,
    required this.title,
    required this.child,
    this.about,
    this.hasSides = false,
  });

  final String title;

  /// What kind of page it is, for whoever hears its name, where the name is a period or a record.
  final String? about;
  final Widget child;
  final bool hasSides;

  @override
  Widget build(BuildContext context) =>
      PlainPage(title: title, about: about, hasSides: hasSides, regions: (context) => [child]);
}

/// A page about one thing: a check, a finding or a comparison.
///
/// A link can be older than what it names. What is gone, or was never this reader's, is said to be
/// so, and is not shown as a fault that another try would mend.
class AuditRecordPage extends StatelessWidget {
  const AuditRecordPage({
    super.key,
    required this.title,
    required this.kind,
    required this.load,
    required this.builder,
    this.rows = 6,
    this.panel = false,
    this.hasSides = false,
  });

  final String title;

  /// Whose words say that it is not here.
  final String kind;
  final Future<Map<String, dynamic>> Function() load;
  final Widget Function(BuildContext context, Map<String, dynamic> answer) builder;
  final int rows;
  final bool panel;
  final bool hasSides;

  /// What the server answers, which is never empty, or an empty answer where there is no such thing.
  Future<Map<String, dynamic>> _read() async {
    try {
      return await load();
    } on ApiException catch (cause) {
      if (cause.status != 404) rethrow;

      return const {};
    }
  }

  @override
  Widget build(BuildContext context) => AuditPage(
    title: title,
    hasSides: hasSides,
    child: AsyncSection<Map<String, dynamic>>(
      rows: rows,
      panel: panel,
      load: _read,
      builder: (context, answer) => answer.isEmpty ? AuditNotHere(kind) : builder(context, answer),
    ),
  );
}

class AuditNotHere extends StatelessWidget {
  const AuditNotHere(this.kind, {super.key});

  final String kind;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    child: Blank(
      title: Strings.of(context)('legal.audit.$kind.notHere'),
      body: Strings.of(context)('legal.audit.$kind.notHereBody'),
      sign: Signs.paper,
    ),
  );
}

/// Over which days something was checked, how and when, what the checks are worth, and what is done with them. The foot of a
/// page of the audit, never a line between two pieces.
class HowLookedAt extends StatelessWidget {
  const HowLookedAt({super.key, required this.days, this.lines = const [], this.acts = const []});

  final String? days;
  final List<String> lines;
  final List<Widget> acts;

  @override
  Widget build(BuildContext context) => Tile(
    title: isolated(days ?? ''),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final said in lines) ProseText(said, style: context.type.bodyMedium),
        const AuditStanding(),
        if (acts.isNotEmpty) Wrap(spacing: Space.two, runSpacing: Space.two, children: acts),
      ],
    ),
  );
}

/// These are checks. Said on every page of the audit, in sight and not behind a disclosure.
class AuditStanding extends StatelessWidget {
  const AuditStanding({super.key});

  @override
  Widget build(BuildContext context) => Text(
    Strings.of(context)('legal.audit.notAnOpinion'),
    style: Theme.of(context).textTheme.bodySmall,
  );
}

// ─── Doing something ───

/// A sheet a person acts from. True when what it asks was done.
Future<bool> showAct(BuildContext context, Widget sheet) async =>
    await showSheet<bool>(context, sheet) ?? false;

/// The day it is for the business, which is as far as anything recorded can go.
DateTime todayHere() {
  final today = Formats.toBusiness(DateTime.now());

  return DateTime.utc(today.year, today.month, today.day);
}

// ─── Reading ───

/// How many a page is about, what follows from it, and what it was read from.
class AuditLead extends StatelessWidget {
  const AuditLead({
    super.key,
    required this.label,
    required this.count,
    this.statement,
    this.said,
    this.days,
    this.lines = const [],
    this.actions = const [],
  });

  final String label;
  final int count;

  /// Said in place of the figure where nobody has counted.
  final String? statement;
  final String? said;

  /// The days it covers.
  final String? days;
  final List<String> lines;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;

    return LeadFigure(
      label: label,
      metric: Metric(state: MetricState.ok, raw: count),
      kind: MetricKind.count,
      statement: statement,
      answer: [
        if (said case final words? when words.isNotEmpty) ProseText(words, style: text.bodyMedium),
        if (actions.isNotEmpty) Wrap(spacing: 10, runSpacing: 8, children: actions),
      ],
      scope: [
        if (days case final range?) Text(range, style: text.labelLarge),
        for (final line in lines) ProseText(line, style: text.bodySmall),
      ],
    );
  }
}

/// A button in a row of them: as wide as its words and no wider.
class AuditButton extends StatelessWidget {
  const AuditButton(this.label, {super.key, required this.onPressed, this.primary = false});

  final String label;
  final VoidCallback? onPressed;
  final bool primary;

  @override
  Widget build(BuildContext context) {
    const size = Size(0, 48);
    const padding = EdgeInsets.symmetric(horizontal: 18);

    return primary
        ? FilledButton(
            style: FilledButton.styleFrom(minimumSize: size, padding: padding),
            onPressed: onPressed,
            child: Text(label),
          )
        : OutlinedButton(
            style: OutlinedButton.styleFrom(minimumSize: size, padding: padding),
            onPressed: onPressed,
            child: Text(label),
          );
  }
}

/// Rows of one kind in one card, with a line between them.
class AuditList extends StatelessWidget {
  const AuditList({
    super.key,
    required this.title,
    this.rows = const [],
    this.body,
    this.note,
    this.head,
    this.empty,
  });

  final String title;
  final String? note;

  /// What narrows the rows, between the heading and the first of them.
  final Widget? head;
  final List<Widget> rows;

  /// In place of [rows], where they are a region with a question of its own.
  final Widget? body;

  /// Said where there are none.
  final String? empty;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(title, style: theme.textTheme.titleMedium),
                if (note case final words?) ...[
                  const SizedBox(height: 2),
                  ProseText(words, style: theme.textTheme.bodySmall),
                ],
                if (head case final narrowing?) ...[const SizedBox(height: 12), narrowing],
              ],
            ),
          ),
          body ?? AuditRows(rows, empty: empty),
        ],
      ),
    );
  }
}

/// The rows of an [AuditList], each under a line, or the sentence that stands where there are none.
class AuditRows extends StatelessWidget {
  const AuditRows(this.rows, {super.key, this.empty});

  final List<Widget> rows;
  final String? empty;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (empty case final words? when rows.isEmpty) ...[
        const Divider(),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
          child: Text(words, style: Theme.of(context).textTheme.bodyMedium),
        ),
      ],
      // The line closes off the head; the rows are held apart by their own room.
      for (final (at, row) in rows.indexed) ...[if (at == 0) const Divider(), row],
    ],
  );
}

/// One row that opens a page of its own.
class AuditRowTile extends StatelessWidget {
  const AuditRowTile({
    super.key,
    required this.title,
    required this.onTap,
    this.children = const [],
  });

  final String title;
  final VoidCallback onTap;

  /// What stands under the name: a state, and the figures that belong to it.
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(16, 12, 8, 12),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  ProseText(title, style: Theme.of(context).textTheme.titleMedium),
                  if (children.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 12,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: children,
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(width: 4),
            Icon(Signs.onward, size: 20, color: PremierColors.of(context).subtle),
          ],
        ),
      ),
    ),
  );
}

/// A figure after the word that says what it counts, small enough for several on a line.
class Counted extends StatelessWidget {
  const Counted(this.label, this.figure, {super.key});

  final String label;
  final String figure;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Text.rich(
      TextSpan(
        text: '$label ',
        children: [
          TextSpan(
            text: isolated(figure),
            style: TextStyle(
              color: PremierColors.of(context).text,
              fontWeight: FontWeight.w500,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
      style: theme.textTheme.bodySmall,
    );
  }
}

/// A label and what it says, on one line while both fit on it.
class AuditFact extends StatelessWidget {
  const AuditFact(this.label, {super.key, this.value, this.child, this.quiet = false});

  final String label;
  final String? value;
  final Widget? child;

  /// The answer is that there is none this reader may see.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: FigureRow(
        start: Text(label, style: theme.textTheme.bodyMedium),
        end:
            child ??
            Text(
              value ?? '—',
              style: theme.textTheme.bodyLarge?.copyWith(color: quiet ? colors.muted : null),
            ),
      ),
    );
  }
}

/// One recorded value, printed as the kind of thing the server says it is.
class FactValue extends StatelessWidget {
  const FactValue({
    super.key,
    required this.value,
    required this.kind,
    this.currency,
    this.decimals,
    this.style,
  });

  final Object? value;

  /// money | quantity | count | date | month | text
  final String kind;
  final String? currency;
  final Object? decimals;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    final said = '${value ?? ''}';

    if (said.isEmpty) return Text('—', style: style);

    // A quantity is kept to six places and read to the ones that say something.
    String kept() => said.contains('.') ? said.replaceFirst(RegExp(r'\.?0+$'), '') : said;

    return switch (kind) {
      'money' => MoneyText(
        said,
        currency: currency,
        decimals: moneyDecimals([decimals]),
        style: style,
      ),
      'quantity' || 'count' => MoneyText(kept(), style: style),
      'date' => Text(formats.date(said), style: style),
      'month' => Text(monthLabel(formats, said), style: style),
      _ => Text(isolated(said), style: style),
    };
  }
}

/// Behind a line that says what it holds.
class AuditNote extends StatelessWidget {
  const AuditNote({super.key, required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => ExpansionTile(
    shape: const Border(),
    collapsedShape: const Border(),
    expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
    tilePadding: const EdgeInsets.symmetric(horizontal: 16),
    childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
    title: ProseText(title, style: Theme.of(context).textTheme.labelLarge),
    children: children,
  );
}

/// Several of them in one card.
class AuditNotes extends StatelessWidget {
  const AuditNotes(this.notes, {super.key});

  final List<Widget> notes;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, note) in notes.indexed) ...[
          if (index > 0) const SizedBox(height: Space.two),
          note,
        ],
      ],
    ),
  );
}

/// Paragraphs behind a disclosure, those there are.
List<Widget> paragraphs(BuildContext context, List<String?> words) => [
  for (final (index, said) in words.whereType<String>().indexed)
    Padding(
      padding: EdgeInsets.only(top: index == 0 ? 0 : 8),
      child: ProseText(said, style: Theme.of(context).textTheme.bodyMedium),
    ),
];

Color severityTone(PremierColors colors, Object? severity) => switch (severity) {
  'urgent' => colors.negative,
  'notable' => colors.warning,
  _ => colors.muted,
};

class SeverityChip extends StatelessWidget {
  const SeverityChip(this.severity, {super.key});

  final Object? severity;

  @override
  Widget build(BuildContext context) => StatusChip(
    Strings.of(context)('legal.audit.severity.$severity'),
    tone: severityTone(PremierColors.of(context), severity),
  );
}

/// What could not be judged, under the reason it shares with the others.
class ReasonRow extends StatelessWidget {
  const ReasonRow({super.key, required this.names, required this.reason});

  final List<String> names;
  final String reason;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ProseText(formatsOf(context).list(names), style: theme.textTheme.labelLarge),
          const SizedBox(height: 2),
          ProseText(reason, style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}

/// What a check met and did not judge. Each line begins with what it counts, documents or days or
/// accounts, so its number stands before it. A line about the check itself has none.
class LeftOut extends StatelessWidget {
  const LeftOut(this.title, this.notes, {super.key});

  final String title;

  /// `{count, en, ar}`
  final List<AuditRow> notes;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final words = Strings.of(context).isArabic ? 'ar' : 'en';
    final counted = notes.any((note) => note['count'] != null);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(title, style: theme.textTheme.labelLarge),
        Table(
          columnWidths: const {0: IntrinsicColumnWidth(), 1: FlexColumnWidth()},
          defaultVerticalAlignment: TableCellVerticalAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            for (final note in notes)
              TableRow(
                children: [
                  if (counted)
                    Padding(
                      padding: const EdgeInsetsDirectional.only(end: 10),
                      child: Text(
                        note['count'] == null ? '' : formats.count(countOf(note['count'])),
                        textAlign: TextAlign.end,
                        style: theme.textTheme.labelLarge,
                      ),
                    )
                  else
                    const SizedBox.shrink(),
                  Padding(
                    padding: const EdgeInsets.only(top: 2),
                    child: ProseText('${note[words] ?? ''}', style: theme.textTheme.bodyMedium),
                  ),
                ],
              ),
          ],
        ),
      ],
    );
  }
}

/// How grave what a check found is, the gravest first.
const _graveness = ['urgent', 'notable', 'informational'];

/// Every check as a column of the skyline, the gravest and the largest first. [count] says how much one found.
List<CheckColumn> columnsOf(
  Strings strings,
  Formats formats,
  List<AuditRow> checks,
  int Function(AuditRow check) count,
) {
  final found = worstFirst([
    for (final check in checks)
      if (count(check) > 0) check,
  ], count);
  final rest = Outcomes([
    for (final check in checks)
      if (count(check) == 0) check,
  ]);
  CheckColumn column(AuditRow check, CheckIs how) => CheckColumn(
    wordsOf(strings, check, 'title') ?? '',
    how,
    how.hasFound
        ? check['capped'] == true && check['open'] == null
              ? strings('legal.audit.atLeast', {'n': formats.count(count(check))})
              : formats.count(count(check))
        : checkNames(strings)[how]!,
    found: count(check),
  );

  return [
    for (final check in found)
      column(check, switch (check['severity']) {
        'urgent' => CheckIs.urgent,
        'notable' => CheckIs.notable,
        _ => CheckIs.informational,
      }),
    // What it found has been explained since: nothing of it is open.
    for (final check in [...rest.clean, ...rest.found]) column(check, CheckIs.clean),
    for (final check in rest.nothingOfTheKind) column(check, CheckIs.nothing),
    for (final check in rest.notMade) column(check, CheckIs.notMade),
    for (final check in rest.notReached) column(check, CheckIs.notReached),
  ];
}

Map<CheckIs, String> checkNames(Strings strings) => {
  CheckIs.urgent: strings('legal.audit.severity.urgent'),
  CheckIs.notable: strings('legal.audit.severity.notable'),
  CheckIs.informational: strings('legal.audit.severity.informational'),
  CheckIs.clean: strings('legal.audit.col.clean'),
  CheckIs.nothing: strings('legal.audit.col.nothingOfTheKind'),
  CheckIs.notMade: strings('legal.audit.col.notMade'),
  CheckIs.notReached: strings('legal.audit.col.notReached'),
};

/// The checks that found something of one gravity, each pressed whole: its name, how much it found, what of that is new or
/// has been explained. [most] is the largest count of the page, so that every panel is drawn on one scale.
class FoundChecks extends StatelessWidget {
  const FoundChecks(
    this.checks, {
    super.key,
    required this.title,
    required this.hue,
    required this.standing,
    required this.onOpen,
    this.most = 0,
    this.besides,
    this.grip,
    this.isBlock = false,
  });

  final List<AuditRow> checks;
  final String title;
  final HueStep Function(Spectrum hues) hue;
  final bool standing;
  final void Function(AuditRow check) onOpen;
  final int most;

  /// What else is known of a check, under its name.
  final String? Function(AuditRow check)? besides;
  final Cuts? grip;

  /// The whole piece is in the hue: what should not wait.
  final bool isBlock;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    block: isBlock ? hue : null,
    child: FirstFew(
      count: checks.length,
      most: 6,
      builder: (context, shown, more) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(grip, child: Headline(title)),
          const SizedBox(height: Space.one),
          for (final check in checks.take(shown)) _row(context, check),
          ...more,
        ],
      ),
    ),
  );

  Widget _row(BuildContext context, AuditRow check) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final count = countOf(check[standing ? 'open' : 'affected']);
    final written = !standing && check['capped'] == true
        ? strings('legal.audit.atLeast', {'n': formats.count(count)})
        : formats.count(count);
    final beside = [
      ?besides?.call(check),
      if (standing)
        for (final key in ['new', 'explained'])
          if (countOf(check[key]) case final n when n > 0)
            strings.plural('legal.audit.${key == 'new' ? 'freshHere' : 'explainedHere'}', n),
    ];

    return EntryRow(
      name: wordsOf(strings, check, 'title') ?? '',
      about: beside.isEmpty ? null : beside.join(strings.isArabic ? '، ' : ', '),
      figure: Semantics(
        label: '${strings('legal.audit.col.${standing ? 'open' : 'findings'}')}: $written',
        excludeSemantics: true,
        child: Text(written, style: FigureSize.row.style(context)),
      ),
      beneath: isBlock || most == 0 || count == 0
          ? null
          : InHue(
              hue,
              child: ExcludeSemantics(
                child: Bullet(value: count.toDouble(), of: most.toDouble(), high: Space.two),
              ),
            ),
      goesOn: true,
      onTap: () => onOpen(check),
    );
  }
}

/// What each check said about one stretch of a company's books.
///
/// What was found leads, a panel for each gravity, so that no row repeats how grave it is. What could not be looked at
/// follows with its reasons, and the checks that found nothing, or that this reader may not open, are counted and named only
/// when asked for. They are never folded together: a check that could not be made has not found nothing.
class AuditOutcomes extends StatelessWidget {
  const AuditOutcomes({
    super.key,
    required this.checks,
    required this.withheld,
    required this.onOpen,
    this.standing = false,
    this.leads,
    this.besides,
    this.onClassify,
    this.about,
  });

  final List<AuditRow> checks;
  final List<AuditRow> withheld;
  final void Function(AuditRow check) onOpen;

  /// The counts are of the findings open now, and not of the records one run named.
  final bool standing;

  /// The gravity whose checks stand in the first window already.
  final String? leads;
  final String? Function(AuditRow check)? besides;

  /// Says what each account is for, which some checks wait for. Null for whoever may not.
  final VoidCallback? onClassify;

  /// The page's own explanation, last among what is folded away: its name and its paragraphs.
  final (String, List<String?>)? about;

  /// How many of it there are.
  static int countIn(AuditRow check, {required bool standing}) =>
      countOf(check[standing ? 'open' : 'affected']);

  /// Those of one gravity that found something, the largest first.
  static List<AuditRow> ofGravity(
    List<AuditRow> checks,
    String severity, {
    required bool standing,
  }) => worstFirst([
    for (final check in checks)
      if (countIn(check, standing: standing) > 0 &&
          (check['severity'] == severity ||
              severity == _graveness.last && !_graveness.contains(check['severity'])))
        check,
  ], (check) => countIn(check, standing: standing));

  /// The gravest there is anything of.
  static String? gravest(List<AuditRow> checks, {required bool standing}) =>
      _graveness.where((one) => ofGravity(checks, one, standing: standing).isNotEmpty).firstOrNull;

  static HueStep Function(Spectrum hues) hueOf(String severity) => switch (severity) {
    'urgent' => (hues) => hues.coral,
    'notable' => (hues) => hues.amber,
    _ => (hues) => hues.sky,
  };

  static int mostOf(List<AuditRow> checks, {required bool standing}) =>
      checks.map((check) => countIn(check, standing: standing)).fold(0, max);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodyMedium;
    final outcomes = Outcomes(checks);

    String titled(AuditRow check) => wordsOf(strings, check, 'title') ?? '';

    final most = mostOf(checks, standing: standing);
    final found = [
      for (final severity in _graveness)
        if (severity != leads)
          if (ofGravity(checks, severity, standing: standing) case final these
              when these.isNotEmpty)
            FoundChecks(
              these,
              title: strings('legal.audit.severity.$severity'),
              hue: hueOf(severity),
              standing: standing,
              most: most,
              besides: besides,
              onOpen: onOpen,
            ),
    ];

    /// Nothing of it is open any more, and what was said of it is still read on its page.
    final settled = [
      if (standing)
        for (final check in checks)
          if (countOf(check['open']) == 0 && countOf(check['explained']) > 0) check,
    ];

    // A check that was made, and did not judge all of what it met.
    final partial = [
      for (final check in checks)
        if (rowsOf(check['unjudged']).isNotEmpty) check,
    ];

    final folds = [
      if (settled.isNotEmpty)
        FoldRow(
          name: strings('legal.audit.state.explained'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final check in settled)
                EntryRow(
                  name: titled(check),
                  about: strings.plural('legal.audit.explainedHere', countOf(check['explained'])),
                  goesOn: true,
                  onTap: () => onOpen(check),
                ),
            ],
          ),
        ),
      if (partial.isNotEmpty)
        FoldRow(
          name: strings.plural('legal.audit.unjudged', partial.length),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              for (final check in partial) LeftOut(titled(check), rowsOf(check['unjudged'])),
            ],
          ),
        ),
      for (final (key, these) in [
        ('nothingFound', outcomes.clean),
        ('nothingOfTheKind', outcomes.nothingOfTheKind),
        ('notReached', outcomes.notReached),
        ('withheld', withheld),
      ])
        if (these.isNotEmpty)
          FoldRow(
            name: strings.plural('legal.audit.$key', these.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final check in these)
                  EntryRow(
                    name: titled(check),
                    about: key == 'nothingFound' && check['examined'] != null
                        ? strings.plural('legal.audit.examined', countOf(check['examined']))
                        : null,
                  ),
              ],
            ),
          ),
      if (about case (final name, final words)?)
        FoldRow(
          name: name,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [for (final said in words.whereType<String>()) ProseText(said, style: small)],
          ),
        ),
    ];

    return Sides([
      if (most == 0)
        Tile(
          title: strings('legal.audit.found'),
          child: ProseText(strings('legal.audit.foundNone'), style: small),
        ),
      ...found,
      if (outcomes.notMade.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.audit.notMade'),
            about: strings('legal.audit.notMadeBody'),
            // How to settle what some of them wait for, once under them all.
            foot:
                onClassify != null &&
                    outcomes.notMade.any((check) => check['code'] == 'accounts_not_named')
                ? Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: WordLink.on(strings('legal.audit.classify'), onPressed: onClassify),
                  )
                : null,
            children: [
              for (final group in ReasonGroup.of(strings, outcomes.notMade))
                EntryRow(
                  name: formatsOf(context).list([for (final check in group.rows) titled(check)]),
                  about: group.reason,
                ),
            ],
          ),
        ),
      if (folds.isNotEmpty) Aside(RowPanel(children: folds)),
    ]);
  }
}

/// A run of the checks that is still going: how far it is, when it last moved, and a way to stop it.
class RunProgress extends StatelessWidget {
  const RunProgress({
    super.key,
    required this.said,
    required this.percent,
    this.last,
    this.action,
    this.onAct,
  });

  factory RunProgress.of(
    BuildContext context,
    AuditRow run, {
    String? action,
    VoidCallback? onStop,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final asked = countOf(run['checks_asked']);
    final settled = countOf(run['checks_settled']);

    return RunProgress(
      said: strings(run['span'] == 'history' ? 'legal.audit.runningBack' : 'legal.audit.running', {
        'done': formats.count(settled),
        'total': formats.count(asked),
        'from': formats.date('${run['from']}'),
      }),
      percent: asked == 0 ? 0 : 100 * settled / asked,
      last: switch (run['last_advanced_at']) {
        final String at => strings('legal.audit.runningLast', {'when': formats.dateTime(at)}),
        _ => null,
      },
      action: action,
      onAct: onStop,
    );
  }

  final String said;
  final double percent;
  final String? last;
  final String? action;

  /// Null while it is under way, or where this reader may not.
  final VoidCallback? onAct;

  @override
  Widget build(BuildContext context) => Tile(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(said, style: context.type.titleMedium),
        InHue(
          (hues) => hues.aqua,
          child: ExcludeSemantics(
            child: Bullet(value: percent, of: 100, high: Space.three),
          ),
        ),
        if (last case final words?) ProseText(words, style: context.type.bodySmall),
        if (action case final words?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(words, onPressed: onAct),
          ),
      ],
    ),
  );
}

/// Asks the region around it again every few seconds, for as long as something it reports is still
/// going. What is on screen stays there meanwhile.
class Following extends StatefulWidget {
  const Following({
    super.key,
    required this.going,
    required this.child,
    this.again = askAgain,
    this.pause = every,
  });

  static const every = Duration(seconds: 4);

  /// For a file that waits its turn to be read or for the malware scan.
  static const whileAFileWaits = Duration(seconds: 15);

  final bool going;

  /// Asks for it once more. The page of one record is asked in a way of its own.
  final Future<void> Function(BuildContext context) again;

  /// Between two answers.
  final Duration pause;
  final Widget child;

  @override
  State<Following> createState() => _FollowingState();
}

class _FollowingState extends State<Following> {
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _settle();
  }

  @override
  void didUpdateWidget(Following old) {
    super.didUpdateWidget(old);
    _settle();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _settle() {
    if (!widget.going) {
      _timer?.cancel();
      _timer = null;
    } else {
      _timer ??= Timer(widget.pause, _again);
    }
  }

  Future<void> _again() async {
    await widget.again(context);
    if (!mounted) return;

    _timer = null;
    _settle();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

// ─── Records and requests ───

/// The record a finding is about, opened on its own page where this reader may open it.
///
/// Every record page answers for the companies chosen at the top. The books being read here may be
/// another company's, and the record would then be looked for in the wrong ones and not found, so
/// opening it chooses its company first.
class RecordLink extends StatelessWidget {
  const RecordLink({
    super.key,
    required this.auth,
    required this.filters,
    required this.reference,
    required this.link,
    required this.companyId,
  });

  final AuthController auth;
  final FiltersController filters;
  final String reference;

  /// `{type, id}`, or nothing where there is no page of it.
  final Map<String, dynamic>? link;
  final int companyId;

  Widget? _page() {
    final id = countOf(link?['id']);

    return switch (link?['type']) {
      'invoice' when !auth.opensPage('invoice') => null,
      'payment' when !auth.opensPage('payment') => null,
      'order' when !auth.opensPage('order') => null,
      'purchase_order' when !auth.opensPage('purchase-order') => null,
      'product' when !auth.opens(LegalModule.products) => null,
      'invoice' => RecordDetailScreen.invoice(
        auth: auth,
        id: id,
        title: reference,
        filters: filters,
      ),
      'order' => RecordDetailScreen.order(auth: auth, id: id, title: reference, filters: filters),
      'payment' => RecordDetailScreen.payment(auth: auth, id: id, title: reference),
      'purchase_order' => PurchaseOrderDetailScreen(
        auth: auth,
        id: id,
        title: reference,
        filters: filters,
      ),
      'product' => ProductMarketsScreen(auth: auth, filters: filters, id: id),
      _ => null,
    };
  }

  void _open(BuildContext context, Widget page) {
    if (!filters.companyIds.contains(companyId)) filters.setCompanies({companyId});
    openPage<void>(context, page);
  }

  @override
  Widget build(BuildContext context) => switch (_page()) {
    null => Text(isolated(reference), style: Theme.of(context).textTheme.bodyLarge),
    final page => _Opens(reference, () => _open(context, page)),
  };
}

/// The name of something that has a page of its own, which opens it.
class _Opens extends StatelessWidget {
  const _Opens(this.name, this.onPressed);

  final String name;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => TextButton(
    style: TextButton.styleFrom(
      minimumSize: const Size(0, 36),
      padding: EdgeInsets.zero,
      tapTargetSize: MaterialTapTargetSize.padded,
      textStyle: Theme.of(context).textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
    ),
    onPressed: onPressed,
    child: Text(isolated(name)),
  );
}

/// What has already been asked for about a finding, how far whoever has it has got, and once it is done what was done and
/// the paper that shows it. On lime where one of them is this reader's to finish.
class RequestList extends StatelessWidget {
  const RequestList(
    this.requests, {
    super.key,
    required this.books,
    required this.onFinished,
    this.grip,
    this.rank = Rank.usual,
  });

  final List<AuditRow> requests;
  final AuditBooks books;

  /// Somebody said that one of them is done, so what stands here is no longer so.
  final VoidCallback onFinished;
  final Cuts? grip;
  final Rank rank;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: rank,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.audit.finding.requests'))),
            for (final request in requests) _one(context, strings, request),
          ],
        ),
      ),
    );
  }

  /// Whoever runs the board says it of anybody's work, and whoever was given it of their own.
  Future<void> _finish(BuildContext context, Strings strings, AuditRow task) async {
    final work = WorkRepository(books.auth.api);
    final desk = books.desk;
    final say = desk.mayOblige ? work.finishOnTheBoard : work.finish;

    final finished = await showAct(
      context,
      finishWorkSheet(
        strings,
        title: strings('legal.audit.finding.finish'),
        body: strings('legal.audit.finding.finishBody'),
        action: strings('legal.audit.finding.finish'),
        desk: desk,
        send: (told) => say(countOf(task['id']), told).then((_) => true),
      ),
    );
    if (finished && context.mounted) onFinished();
  }

  /// Words somebody wrote, or that they are withheld.
  Widget _words(Strings strings, Object? words, TextStyle? style, {required bool withheld}) => Text(
    withheld ? strings('legal.audit.finding.wordsWithheld') : isolated('${words ?? ''}'),
    style: style,
  );

  Widget _one(BuildContext context, Strings strings, AuditRow request) {
    final type = context.type;
    final formats = formatsOf(context);
    final task = mapOrNull(request['task']);
    final isWithheld = request['withheld'] == true;
    final state = '${task?['state']}';
    final isDone = task?['completed_at'] != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Who has it and by when is what is asked here; the words it was asked in stand under that.
        if (task != null)
          Wrap(
            spacing: 12,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (!isDone)
                Text(
                  task['assigned_to'] == null
                      ? strings('legal.audit.finding.nobodyYet')
                      : isolated('${task['assigned_to']}'),
                  style: FigureSize.head.words(context),
                ),
              StateChip(strings('legal.audit.task.$state'), switch (state) {
                'in_progress' => Signal.info,
                'blocked' => Signal.warning,
                'done' => Signal.positive,
                _ => Signal.none,
              }),
              if (isDone)
                SaidBy(task['completed_by'], task['completed_at'])
              else if (task['target_on'] != null)
                ProseText(
                  strings('legal.audit.finding.due', {
                    'date': formats.date('${task['target_on']}'),
                  }),
                  style: type.bodyMedium,
                ),
            ],
          ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _words(strings, request['note'], type.bodyLarge, withheld: isWithheld),
            SaidBy(request['requested_by'], request['requested_at']),
          ],
        ),
        if (task != null) ...[
          if (task['completion_note'] != null || task['completion_note_withheld'] == true)
            _words(
              strings,
              task['completion_note'],
              type.bodyLarge,
              withheld: task['completion_note_withheld'] == true,
            ),
          if (mapOrNull(task['completion_document']) case final paper?)
            Wrap(
              spacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(strings('legal.audit.finding.shownWith'), style: type.bodySmall),
                _Opens(
                  titleOf(strings, paper) ?? strings('legal.document.nameWithheld'),
                  () => openPage<void>(
                    context,
                    DocumentScreen(desk: books.desk, id: countOf(paper['id'])),
                  ),
                ),
              ],
            ),
          if (task['may_finish'] == true)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: AuditButton(
                strings('legal.audit.finding.finish'),
                primary: rank == Rank.signal,
                onPressed: () => _finish(context, strings, task),
              ),
            ),
          ActRow([
            handOn(
              strings,
              books.desk.auth,
              task['hand_on'],
              title: isWithheld ? null : request['note'] as String?,
            ),
          ], done: (answer) => workDone(context, answer)),
        ],
      ],
    );
  }
}

/// Who said something, and when.
class SaidBy extends StatelessWidget {
  const SaidBy(this.name, this.at, {super.key});

  final Object? name;
  final Object? at;

  @override
  Widget build(BuildContext context) => Text(
    Strings.of(context)('legal.audit.finding.saidBy', {
      'name': isolated('${name ?? '—'}'),
      'when': isolated(formatsOf(context).date('$at')),
    }),
    style: Theme.of(context).textTheme.bodySmall,
  );
}
