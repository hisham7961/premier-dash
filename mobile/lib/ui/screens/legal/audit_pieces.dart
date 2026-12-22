/// What the audit's pages are made of on a handset: whose books they read, the one figure they lead
/// with, what each check said, and the sheet a person acts from.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/audit_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../purchase_orders_screen.dart';
import '../record_detail_screens.dart';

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

  AuditBooks of(int companyId) =>
      AuditBooks(auth: auth, filters: filters, entityId: entityId, companyId: companyId);
}

Formats formatsOf(BuildContext context) => Formats(Localizations.localeOf(context).languageCode);

/// Opens a record as a page of its own, over the one it was opened from.
Future<T?> openPage<T>(BuildContext context, Widget page) =>
    Navigator.of(context).push<T>(MaterialPageRoute<T>(builder: (_) => page));

void sayDone(BuildContext context, String words) =>
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(words)));

/// Asks the one region around [context] again, and leaves the rest of the page alone.
Future<void> askAgain(BuildContext context) async =>
    context.findAncestorStateOfType<AsyncSectionState<Map<String, dynamic>>>()?.refresh();

/// The frame of a page opened from the audit's own.
class AuditPage extends StatelessWidget {
  const AuditPage({super.key, required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: ScreenTitle(title)),
    body: SectionedPage(child: child),
  );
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
  });

  final String title;

  /// Whose words say that it is not here.
  final String kind;
  final Future<Map<String, dynamic>> Function() load;
  final Widget Function(BuildContext context, Map<String, dynamic> answer) builder;
  final int rows;
  final bool panel;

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
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 28),
    child: StateBlock(
      state: LoadState.empty,
      title: Strings.of(context)('legal.audit.$kind.notHere'),
      body: Strings.of(context)('legal.audit.$kind.notHereBody'),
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

/// Why the server would not do something, as sentences for the person who asked. Never empty.
List<String> refusalsOf(Strings strings, ApiException cause) {
  if (cause.isOffline) return [strings('state.offlineBody')];

  final said = {for (final words in cause.details) strings.isArabic ? words.ar : words.en};
  if (said.isNotEmpty) return said.toList();

  final fields = {for (final messages in cause.errors.values) ...messages};
  if (fields.isNotEmpty) return fields.toList();

  return [strings(cause.isForbidden ? 'state.forbiddenBody' : 'state.errorBody')];
}

/// One thing a person does on a page: whether it is under way, and why it was not done.
mixin Acts<W extends StatefulWidget> on State<W> {
  bool busy = false;
  List<String> refusals = const [];

  List<String> explain(ApiException cause) => refusalsOf(Strings.of(context), cause);

  /// Runs it once, however often the button is pressed. True when it was done.
  Future<bool> act(Future<void> Function() work) async {
    if (busy) return false;

    setState(() {
      busy = true;
      refusals = const [];
    });

    try {
      await work();

      return true;
    } on ApiException catch (cause) {
      if (mounted) setState(() => refusals = explain(cause));

      return false;
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }
}

class RefusalNote extends StatelessWidget {
  const RefusalNote(this.reasons, {super.key});

  final List<String> reasons;

  @override
  Widget build(BuildContext context) {
    if (reasons.isEmpty) return const SizedBox.shrink();

    final colors = PremierColors.of(context);

    return Semantics(
      liveRegion: true,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(14, 10, 14, 10),
        decoration: BoxDecoration(
          color: colors.negative.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: colors.negative.withValues(alpha: 0.32)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            for (final reason in reasons)
              ProseText(
                reason,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: colors.text),
              ),
          ],
        ),
      ),
    );
  }
}

/// A sheet a person acts from. True when what it asks was done.
Future<bool> showAct(BuildContext context, Widget sheet) async =>
    await showModalBottomSheet<bool>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => sheet,
    ) ??
    false;

/// What will happen, the questions it needs answered, and the button that does it. A refusal is
/// shown over the button and what was written stays.
class ActSheet extends StatelessWidget {
  const ActSheet({
    super.key,
    required this.title,
    required this.body,
    required this.action,
    required this.onDone,
    required this.busy,
    required this.refusals,
    required this.children,
  });

  final String title;
  final String body;
  final String action;

  /// Null while there is not enough to go on.
  final VoidCallback? onDone;
  final bool busy;
  final List<String> refusals;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.85),
      child: ListView(
        shrinkWrap: true,
        padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
        children: [
          Text(title, style: theme.textTheme.titleLarge),
          const SizedBox(height: 4),
          ProseText(body, style: theme.textTheme.bodyMedium),
          const SizedBox(height: 16),
          for (final child in children) ...[child, const SizedBox(height: 12)],
          if (refusals.isNotEmpty) ...[RefusalNote(refusals), const SizedBox(height: 12)],
          FilledButton(onPressed: busy ? null : onDone, child: Text(action)),
          const SizedBox(height: 4),
          TextButton(
            onPressed: busy ? null : () => Navigator.of(context).pop(false),
            child: Text(strings('app.cancel')),
          ),
        ],
      ),
    );
  }
}

/// A day, chosen from a calendar. It can be left empty unless it is [required].
class DayField extends StatelessWidget {
  const DayField({
    super.key,
    required this.label,
    required this.value,
    required this.onChanged,
    this.hint,
    this.required = false,
    this.ahead = false,
  });

  final String label;

  /// `2026-07-15`, or null while no day is chosen.
  final String? value;
  final ValueChanged<String?> onChanged;
  final String? hint;
  final bool required;

  /// The day lies ahead of today rather than behind it.
  final bool ahead;

  Future<void> _choose(BuildContext context) async {
    final today = Formats.toBusiness(DateTime.now());
    final here = DateTime.utc(today.year, today.month, today.day);
    final first = ahead ? here : DateTime.utc(1970);
    final last = ahead ? DateTime.utc(here.year + 5, 12, 31) : here;
    final chosen = DateTime.tryParse(value ?? '');

    final day = await showDatePicker(
      context: context,
      initialDate: chosen == null || chosen.isBefore(first) || chosen.isAfter(last) ? here : chosen,
      firstDate: first,
      lastDate: last,
    );

    if (day != null) {
      onChanged(
        '${day.year.toString().padLeft(4, '0')}-'
        '${day.month.toString().padLeft(2, '0')}-'
        '${day.day.toString().padLeft(2, '0')}',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Semantics(
      button: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => _choose(context),
        child: InputDecorator(
          isEmpty: value == null,
          decoration: InputDecoration(
            labelText: label,
            helperText: hint == null
                ? null
                : (strings.isArabic ? isolateFiguresInProse(hint!) : hint!),
            helperMaxLines: 6,
            suffixIcon: value == null || required
                ? const Icon(Icons.calendar_today_rounded, size: 18)
                : IconButton(
                    icon: const Icon(Icons.close_rounded, size: 18),
                    tooltip: strings('app.clear'),
                    onPressed: () => onChanged(null),
                  ),
          ),
          child: value == null
              ? null
              : Text(formatsOf(context).date(value), style: theme.textTheme.bodyLarge),
        ),
      ),
    );
  }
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
    const size = Size(0, 44);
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
      for (final row in rows) ...[const Divider(), row],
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
            Icon(Icons.chevron_right_rounded, size: 20, color: PremierColors.of(context).subtle),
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
              fontWeight: FontWeight.w700,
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
        for (final (index, note) in notes.indexed) ...[if (index > 0) const Divider(), note],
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

/// What each check said about one stretch of a company's books.
///
/// What was found leads, what could not be looked at follows with its reasons, and the checks that
/// found nothing, or that this reader may not open, are counted and named only when asked for. They
/// are never folded together: a check that could not be made has not found nothing.
class AuditOutcomes extends StatelessWidget {
  const AuditOutcomes({
    super.key,
    required this.checks,
    required this.withheld,
    required this.onOpen,
    this.standing = false,
    this.mayClassify = false,
    this.about,
  });

  final List<AuditRow> checks;
  final List<AuditRow> withheld;
  final void Function(AuditRow check) onOpen;

  /// The counts are of the findings open now, and not of the records one run named.
  final bool standing;

  /// The reader may say what each account is for, which is what some checks wait for.
  final bool mayClassify;

  /// The page's own explanation, last among what is folded away.
  final Widget? about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodyMedium;
    final outcomes = Outcomes(checks);

    String titled(AuditRow check) => wordsOf(strings, check, 'title') ?? '';
    String number(Object? value) => formats.count(countOf(value));

    final found = standing
        ? worstFirst([
            for (final check in checks)
              if (countOf(check['open']) + countOf(check['explained']) > 0) check,
          ], (check) => countOf(check['open']))
        : worstFirst(outcomes.found, (check) => countOf(check['affected']));

    // A check that was made, and did not judge all of what it met.
    final partial = [
      for (final check in checks)
        if (rowsOf(check['unjudged']).isNotEmpty) check,
    ];

    final quiet = [
      ('nothingFound', outcomes.clean),
      ('nothingOfTheKind', outcomes.nothingOfTheKind),
      ('notReached', outcomes.notReached),
      ('withheld', withheld),
    ];

    final notes = [
      if (partial.isNotEmpty)
        AuditNote(
          title: strings.plural('legal.audit.unjudged', partial.length),
          children: [
            for (final (index, check) in partial.indexed)
              Padding(
                padding: EdgeInsets.only(top: index == 0 ? 0 : 12),
                child: LeftOut(titled(check), rowsOf(check['unjudged'])),
              ),
          ],
        ),
      for (final (key, these) in quiet)
        if (these.isNotEmpty)
          AuditNote(
            title: strings.plural('legal.audit.$key', these.length),
            children: [
              for (final check in these)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: FigureRow(
                    start: Text(titled(check), style: small),
                    end: key == 'nothingFound' && check['examined'] != null
                        ? Text(
                            strings.plural('legal.audit.examined', countOf(check['examined'])),
                            style: Theme.of(context).textTheme.bodySmall,
                          )
                        : const SizedBox.shrink(),
                  ),
                ),
            ],
          ),
      ?about,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        AuditList(
          title: strings('legal.audit.found'),
          empty: strings('legal.audit.foundNone'),
          rows: [
            for (final check in found)
              AuditRowTile(
                title: titled(check),
                onTap: () => onOpen(check),
                children: [
                  SeverityChip(check['severity']),
                  if (standing) ...[
                    Counted(strings('legal.audit.col.open'), number(check['open'])),
                    for (final (key, count) in [
                      ('freshHere', countOf(check['new'])),
                      ('explainedHere', countOf(check['explained'])),
                    ])
                      if (count > 0)
                        ProseText(
                          strings.plural('legal.audit.$key', count),
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                  ] else
                    Counted(
                      strings('legal.audit.col.findings'),
                      check['capped'] == true
                          ? strings('legal.audit.atLeast', {'n': number(check['affected'])})
                          : number(check['affected']),
                    ),
                ],
              ),
          ],
        ),
        if (outcomes.notMade.isNotEmpty)
          AuditList(
            title: strings('legal.audit.notMade'),
            note: strings('legal.audit.notMadeBody'),
            rows: [
              for (final group in ReasonGroup.of(strings, outcomes.notMade))
                ReasonRow(
                  names: [for (final check in group.rows) titled(check)],
                  reason: group.reason,
                ),
              // How to settle what some of them wait for, once under them all.
              if (mayClassify &&
                  outcomes.notMade.any((check) => check['code'] == 'accounts_not_named'))
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                  child: ProseText(
                    strings('legal.audit.classifyOnTheWeb'),
                    style: small?.copyWith(color: PremierColors.of(context).text),
                  ),
                ),
            ],
          ),
        if (notes.isNotEmpty) AuditNotes(notes),
      ],
    );
  }
}

/// A run of the checks that is still going: how far it is, and a way to stop it.
class RunProgress extends StatelessWidget {
  const RunProgress({
    super.key,
    required this.said,
    required this.percent,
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
      action: action,
      onAct: onStop,
    );
  }

  final String said;
  final double percent;
  final String? action;

  /// Null while it is under way, or where this reader may not.
  final VoidCallback? onAct;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ProseText(said, style: Theme.of(context).textTheme.bodyLarge),
          const SizedBox(height: 10),
          ProgressBar(percent: percent, height: 6),
          if (action case final words?) ...[
            const SizedBox(height: 10),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: AuditButton(words, onPressed: onAct),
            ),
          ],
        ],
      ),
    ),
  );
}

/// Asks the region around it again every few seconds, for as long as something it reports is still
/// going. What is on screen stays there meanwhile.
class Following extends StatefulWidget {
  const Following({super.key, required this.going, required this.child});

  static const every = Duration(seconds: 4);

  final bool going;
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
      _timer ??= Timer(Following.every, _again);
    }
  }

  Future<void> _again() async {
    await askAgain(context);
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
    required this.books,
    required this.reference,
    required this.link,
    required this.companyId,
  });

  final AuditBooks books;
  final String reference;

  /// `{type, id}`, or nothing where there is no page of it.
  final Map<String, dynamic>? link;
  final int companyId;

  Widget? _page() {
    final id = countOf(link?['id']);
    final AuditBooks(:auth, :filters) = books;

    return switch (link?['type']) {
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
      _ => null,
    };
  }

  void _open(BuildContext context, Widget page) {
    if (!books.filters.companyIds.contains(companyId)) books.filters.setCompanies({companyId});
    openPage<void>(context, page);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final page = _page();
    final name = isolated(reference);

    if (page == null) return Text(name, style: theme.textTheme.bodyLarge);

    return TextButton(
      style: TextButton.styleFrom(
        minimumSize: const Size(0, 36),
        padding: EdgeInsets.zero,
        tapTargetSize: MaterialTapTargetSize.padded,
        textStyle: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
      ),
      onPressed: () => _open(context, page),
      child: Text(name),
    );
  }
}

/// What has already been asked for about a finding, and how far whoever has it has got.
class RequestList extends StatelessWidget {
  const RequestList(this.requests, {super.key});

  final List<AuditRow> requests;

  static Color _tone(PremierColors colors, Object? state) => switch (state) {
    'in_progress' => colors.brand,
    'blocked' => colors.warning,
    'done' => colors.positive,
    _ => colors.muted,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AuditList(
      title: strings('legal.audit.finding.requests'),
      rows: [for (final request in requests) _one(context, strings, request)],
    );
  }

  Widget _one(BuildContext context, Strings strings, AuditRow request) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final formats = formatsOf(context);
    final task = mapOrNull(request['task']);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            request['withheld'] == true
                ? strings('legal.audit.finding.wordsWithheld')
                : isolated('${request['note'] ?? ''}'),
            style: theme.textTheme.bodyLarge?.copyWith(
              color: request['withheld'] == true ? colors.muted : null,
            ),
          ),
          const SizedBox(height: 2),
          SaidBy(request['requested_by'], request['requested_at']),
          if (task != null) ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 12,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                StatusChip(
                  strings('legal.audit.task.${task['state']}'),
                  tone: _tone(colors, task['state']),
                ),
                Text(
                  task['assigned_to'] == null
                      ? strings('legal.audit.finding.nobodyYet')
                      : isolated('${task['assigned_to']}'),
                  style: theme.textTheme.bodySmall,
                ),
                if (task['target_on'] != null)
                  ProseText(
                    strings('legal.audit.finding.due', {
                      'date': formats.date('${task['target_on']}'),
                    }),
                    style: theme.textTheme.bodySmall,
                  ),
              ],
            ),
          ],
        ],
      ),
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
