/// Data quality — جودة البيانات. V3 §30 on the handset, named by §46's improve list.
///
/// The most important thing on this screen is the number that is NOT on it. §30 asks for every
/// condition and its state; it does not ask for a quality percentage, and the engine refuses to
/// publish one, because weighing an unclassified tax against a month of missing invoices has no
/// defensible answer. So the headline is a count of conditions that need attention, and the
/// refusal is printed in words under it rather than left as an absence a reader has to notice.
///
/// Four states, four different claims, and the screen keeps them apart: `confirmed` is a fault
/// measured, `warning` is usually a module nobody installed, `unknown` is a check that could not
/// run at all, and `healthy` is one that ran and came back clean. An unknown is never drawn as
/// healthy — that is the whole point of having four groups rather than a pass and a fail.
///
/// ## Why this is a list of rows and not the web's table
///
/// The web prints every finding in full, one under the other, which is a page to work through at
/// a desk. A phone gets the two facts that decide whether a finding matters — how bad it is, and
/// what it is — on the face of each row, and puts the paragraph, the evidence, the figures it
/// moves and what to do about it behind one tap. The group and the severity are a bottom sheet,
/// with the current selection printed on the screen behind it.
///
/// Both the group and the severity are chosen inside an answer that is already here: the server
/// evaluates every condition in one sweep and returns all four groups, so neither control costs
/// a request. The company scope does, which is why it is the one thing the sheet does not offer:
/// it belongs to the whole app and is set once, in the filter sheet every other screen shares.
///
/// Refreshing contacts Odoo not at all. Every check reads the mirror and what the
/// synchronisation and the reconciliation already wrote down, which is what makes
/// pull-to-refresh here free, and why the screen carries no warning before it.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/legal_links.dart';
import 'notice_pieces.dart' show accountLink;

/// Worst first, `healthy` last: it is the longest list and the least interesting. The same
/// order the web screen reads them in, so learning one client teaches the other.
const _groups = ['confirmed', 'warnings', 'unknowns', 'healthy'];

/// Worst first again. `none` is not here: it is what a healthy or an unknown check carries,
/// and "filter to findings of no severity" is not a question anybody asks.
const _severities = ['critical', 'high', 'medium', 'low'];

/// The lists are named in the plural and the states in the singular — `warnings` holds rows
/// whose `state` is `warning`. One map rather than two spellings of the same idea.
const _stateOfGroup = {
  'confirmed': 'confirmed',
  'warnings': 'warning',
  'unknowns': 'unknown',
  'healthy': 'healthy',
};

class DataQualityScreen extends StatefulWidget {
  const DataQualityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<DataQualityScreen> createState() => _DataQualityScreenState();
}

class _DataQualityScreenState extends State<DataQualityScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  String _group = 'confirmed';

  /// `null` for every severity. A severity filter narrows what is already on the phone, so it
  /// never re-fetches and never empties the counts printed above the list.
  String? _severity;

  /// When the last fetch succeeded. §7 of the house standard: a screen that pulls to refresh
  /// says when it last did, or the reader cannot tell a stale answer from a current one.
  ///
  /// Held in UTC so that [Formats] can shift it to the business clock, which is the clock every
  /// other time on this screen is written in. Kept as the device's own, an owner reading from
  /// Dubai would see this stamp an hour off the verification date beside it, on the one screen
  /// whose subject is whether the figures can be trusted.
  DateTime? _refreshedAt;

  bool _starting = false;
  bool _notStarted = false;

  /// Looks again while a turn is under way. It ends by itself after five minutes: a turn that takes longer is
  /// seen on the next visit.
  Timer? _waiting;
  int _looks = 0;

  bool get _beingWorkedOut =>
      mapOf(mapOf(_view.currentState?.value?['data'])['worked_out'])['being_worked_out'] == true;

  Future<void> _again() async {
    setState(() {
      _starting = true;
      _notStarted = false;
      _looks = 0;
    });
    try {
      await QualityRepository(widget.auth.api).again();
      if (!mounted) return;
      await _view.currentState?.refresh();
    } catch (_) {
      if (mounted) setState(() => _notStarted = true);
    } finally {
      if (mounted) setState(() => _starting = false);
    }
  }

  void _follow() {
    _waiting?.cancel();
    if (!_beingWorkedOut || _looks >= 60) return;
    _waiting = Timer(const Duration(seconds: 5), () {
      if (!mounted) return;
      _looks++;
      _view.currentState?.refresh();
    });
  }

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    _waiting?.cancel();
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  /// The company scope lives in the app's own filter sheet, so a change there has to reach
  /// this screen: the findings are scoped by the server from exactly that set.
  void _reload() => _view.currentState?.refresh();

  Future<void> _openFilters() async {
    final chosen = await showModalBottomSheet<({String group, String? severity})>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => _FilterSheet(
        group: _group,
        severity: _severity,
        counts: mapOf(mapOf(_view.currentState?.value?['data'])['counts']),
      ),
    );

    if (chosen == null || !mounted) return;
    setState(() {
      _group = chosen.group;
      _severity = chosen.severity;
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('quality.title')),
        actions: [
          IconButton(
            onPressed: _openFilters,
            icon: const UprightIcon(Icons.tune_rounded, size: 20),
            tooltip: strings('quality.groupLabel'),
          ),
        ],
      ),
      // The seven load states come from the house widget — idle, loading, ready, empty, error,
      // offline and forbidden — and this screen keeps `error` and `forbidden` apart: a report
      // that cannot be read is an error with a retry, and one the server refuses is forbidden
      // with none, because offering to ask again teaches a reader the product is broken rather
      // than that this part of it is not theirs.
      body: MetricDictionaryScope(
        load: () => widget.auth.intelligence.metricCatalogue(
          widget.filters.companyIds.isEmpty
              ? const {}
              : {'companies': widget.filters.companyIds.toList()..sort()},
        ),
        reader: '${widget.auth.user?.id}:${widget.filters.signature}',
        child: AsyncView<Map<String, dynamic>>(
          key: _view,
          skeleton: const PanelSkeleton(rows: 4),
          load: () =>
              QualityRepository(widget.auth.api)
                  .report(companies: widget.filters.companyIds.toList()),
          onLoaded: (_) {
            if (!mounted) return;
            setState(() => _refreshedAt = DateTime.now().toUtc());
            _follow();
          },
          builder: (context, payload, state) => _Body(
            report: mapOf(payload['data']),
            meta: mapOf(payload['meta']),
            group: _group,
            severity: _severity,
            refreshedAt: _refreshedAt,
            starting: _starting,
            notStarted: _notStarted,
            onAgain: _again,
            onFilters: _openFilters,
            open: (link) =>
                legalLink(context, link, auth: widget.auth, filters: widget.filters) ??
                accountLink(context, link ?? '', widget.auth),
          ),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.report,
    required this.meta,
    required this.group,
    required this.severity,
    required this.refreshedAt,
    required this.starting,
    required this.notStarted,
    required this.onAgain,
    required this.onFilters,
    required this.open,
  });

  final Map<String, dynamic> report;
  final Map<String, dynamic> meta;
  final String group;
  final String? severity;
  final DateTime? refreshedAt;
  final bool starting;
  final bool notStarted;
  final VoidCallback onAgain;
  final VoidCallback onFilters;

  /// Opens the page a finding is put right on. Null where this reader has none.
  final VoidCallback? Function(String? link) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    final counts = mapOf(report['counts']);
    final severities = mapOf(report['severities']);
    final method = mapOf(report['methodology']);
    final scope = mapOf(report['scope']);

    final all = listOf(report[group]).whereType<Map>().map((row) => row.cast<String, dynamic>());
    final rows = [
      for (final row in all)
        if (severity == null || '${row['severity']}' == severity) row,
    ];

    // An answer the server never sent. `conditions_total` is nought only when the report
    // itself is absent — an empty body from a cancelled request, say — and a screen that drew
    // "0 of 0 conditions evaluated" over it would be claiming the mirror was checked and
    // found clean. It was not checked at all.
    if (report.isEmpty || (method['conditions_total'] as num?) == null) {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const SizedBox(height: 60),
          StateBlock(
            state: LoadState.empty,
            title: strings('quality.noReportTitle'),
            body: strings('quality.noReportBody'),
          ),
        ],
      );
    }

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        // The headline: a count of conditions needing attention, and the sentence under it
        // saying why it is not a percentage.
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings('quality.headline'),
                style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 2),
              Text(
                formats.count((counts['confirmed'] as num?) ?? 0),
                textDirection: TextDirection.ltr,
                style: theme.textTheme.displaySmall?.copyWith(
                  fontWeight: FontWeight.w600,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
              Text(
                strings('quality.ofConditions', {
                  'run': isolated(formats.count((method['checks_run'] as num?) ?? 0)),
                  'total': isolated(formats.count((method['conditions_total'] as num?) ?? 0)),
                }),
                style: small,
              ),

              // Labelled, because the server counts severities over the confirmed findings AND
              // the warnings — 2 + 1 + 6 + 12 against a headline of 5. Unlabelled directly
              // under that figure, as the web prints them, the chips read as a breakdown of
              // it, which is a different and smaller claim than the one being made.
              if (_severityChips(severities) case final chips when chips.isNotEmpty) ...[
                const SizedBox(height: 10),
                Text(
                  strings('quality.severitiesLabel'),
                  style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
                ),
                const SizedBox(height: 4),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (final (key, count) in chips)
                      StatusChip(
                        '${strings('quality.severity.$key')} ${isolated(formats.count(count))}',
                        tone: _severityTone(context, key),
                      ),
                  ],
                ),
              ],

              // Never folded into the healthy count, and said in words rather than left for a
              // reader to work out from two numbers.
              if (_say(method['unknown_coverage'], arabic) case final String coverage) ...[
                const SizedBox(height: 10),
                Text(coverage, style: small),
              ],
            ],
          ),
        ),

        // Which companies and which connections these conditions were evaluated against. The
        // server resolved this set from the reader's own grants, so it names nothing they hold
        // nothing in.
        if (_scopeLine(scope, strings, formats) case final String line) ...[
          const SizedBox(height: 10),
          Text(line, style: small),
        ],

        if (mapOf(report['worked_out']) case final worked when worked['at'] != null) ...[
          const SizedBox(height: 10),
          _WorkedOut(worked: worked, starting: starting, notStarted: notStarted, onAgain: onAgain),
        ],

        // The current selection, on the screen behind the sheet that changes it.
        const SizedBox(height: 12),
        _SelectionBar(
          group: group,
          severity: severity,
          shown: rows.length,
          total: ((counts[group] as num?) ?? listOf(report[group]).length).toInt(),
          refreshedAt: refreshedAt,
          onFilters: onFilters,
        ),
        const SizedBox(height: 12),

        if (rows.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 40),
            child: StateBlock(
              state: LoadState.empty,
              title: severity == null
                  ? strings('quality.empty.$group')
                  : strings('quality.emptySeverity'),
              body: severity == null
                  ? strings('quality.emptyBody.$group')
                  : strings('quality.emptySeverityBody'),
            ),
          )
        else
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: _FindingCard(row: row, group: group, open: open(row['link'] as String?)),
            ),

        // Why there is no score, printed once, at the foot, where a reader who went looking
        // for one arrives.
        if (_say(method['why_no_score'], arabic) case final String why) ...[
          const SizedBox(height: 16),
          SectionCard(
            title: strings('quality.whyNoScore'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(why, style: small),
                if (_note(meta, arabic) case final String note) ...[
                  const SizedBox(height: 8),
                  Text(note, style: small),
                ],
              ],
            ),
          ),
        ],
      ],
    );
  }

  /// The severities that actually occur, worst first. A band nothing tripped is left out
  /// rather than printed as a nought, which would read as a measurement.
  List<(String, num)> _severityChips(Map<String, dynamic> severities) => [
    for (final key in _severities)
      if (((severities[key] as num?) ?? 0) > 0) (key, severities[key] as num),
  ];

  String? _scopeLine(Map<String, dynamic> scope, Strings strings, Formats formats) {
    final companies = [
      for (final row in listOf(scope['companies']).whereType<Map>())
        if (row['name'] case final String name) name,
    ];
    final connections = [
      for (final row in listOf(scope['connections']).whereType<Map>())
        if (row['name'] case final String name) name,
    ];

    // Joined the way the reader joins a list: Arabic attaches its conjunction to the next word
    // with no space before it, which a plain ", ".join gets wrong in exactly the place a
    // company name is being read.
    final parts = [
      if (companies.isNotEmpty) '${strings('quality.scopeCompanies')}: ${formats.list(companies)}',
      if (connections.isNotEmpty)
        '${strings('quality.scopeConnections')}: ${formats.list(connections)}',
    ];

    return parts.isEmpty ? null : parts.join('\n');
  }
}

Color _severityTone(BuildContext context, String severity) {
  final colors = PremierColors.of(context);
  return switch (severity) {
    'critical' || 'high' => colors.negative,
    'medium' => colors.warning,
    'low' => colors.info,
    _ => colors.muted,
  };
}

Color _stateTone(BuildContext context, String state) {
  final colors = PremierColors.of(context);
  return switch (state) {
    'confirmed' => colors.negative,
    'warning' => colors.warning,
    'healthy' => colors.positive,
    _ => colors.muted,
  };
}

/// One of the API's bilingual pairs, in the reader's language, or null when it holds nothing.
///
/// Every sentence this endpoint writes comes as `{en, ar}`, and falls back to the English when
/// the Arabic is absent rather than printing nothing: a paragraph in the wrong language still
/// says what the check found, and a blank says nothing at all.
String? _say(Object? pair, bool arabic) {
  final map = mapOrNull(pair);
  if (map == null) return null;

  final text = arabic ? (map['ar'] ?? map['en']) : map['en'];
  final said = text is String ? text.trim() : '';

  return said.isEmpty ? null : said;
}

/// The `meta` note, which is the one sentence this endpoint spells as two sibling keys rather
/// than as a pair: `note` and `note_ar`.
String? _note(Map<String, dynamic> meta, bool arabic) {
  final text = arabic ? (meta['note_ar'] ?? meta['note']) : meta['note'];
  final said = text is String ? text.trim() : '';

  return said.isEmpty ? null : said;
}

/// What is being shown, and the one control that changes it.
/// As of when, for the checks that go through every record: they ran after the last reading that changed
/// something and not when this screen was opened.
class _WorkedOut extends StatelessWidget {
  const _WorkedOut({
    required this.worked,
    required this.starting,
    required this.notStarted,
    required this.onAgain,
  });

  final Map<String, dynamic> worked;
  final bool starting;
  final bool notStarted;
  final VoidCallback onAgain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted);
    final underWay = worked['being_worked_out'] == true;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          strings('quality.workedOutAt', {'at': isolated(formats.dateTime('${worked['at']}'))}),
          style: small,
        ),
        if (underWay || worked['changed_since'] == true)
          Text(strings(underWay ? 'quality.beingWorkedOut' : 'quality.changedSince'), style: small),
        if (notStarted)
          Text(strings('quality.againFailed'), style: small?.copyWith(color: colors.negative)),
        TextButton(
          onPressed: underWay || starting ? null : onAgain,
          style: TextButton.styleFrom(padding: EdgeInsets.zero),
          child: Text(strings('quality.again')),
        ),
      ],
    );
  }
}

class _SelectionBar extends StatelessWidget {
  const _SelectionBar({
    required this.group,
    required this.severity,
    required this.shown,
    required this.total,
    required this.refreshedAt,
    required this.onFilters,
  });

  final String group;
  final String? severity;
  final int shown;
  final int total;
  final DateTime? refreshedAt;
  final VoidCallback onFilters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final selection = formats.facts([
      strings('quality.group.$group'),
      if (severity != null) strings('quality.severity.$severity'),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        FigureRow(
          start: Text(
            severity == null
                ? '$selection ${isolated(formats.count(total))}'
                : '$selection ${isolated('${formats.count(shown)}/${formats.count(total)}')}',
            style: theme.textTheme.titleSmall,
          ),
          end: TextButton.icon(
            onPressed: onFilters,
            icon: const UprightIcon(Icons.tune_rounded, size: 17),
            label: Text(strings('quality.filter')),
            style: TextButton.styleFrom(
              padding: const EdgeInsetsDirectional.symmetric(horizontal: 8),
            ),
          ),
        ),
        if (refreshedAt != null)
          Text(
            strings('quality.refreshedAt', {
              'at': isolated(formats.time(refreshedAt!.toIso8601String())),
            }),
            style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5, color: colors.subtle),
          ),
      ],
    );
  }
}

/// One finding: how bad it is and what it is, on the face of the card; everything else behind
/// one tap.
class _FindingCard extends StatelessWidget {
  const _FindingCard({required this.row, required this.group, this.open});

  final Map<String, dynamic> row;
  final String group;

  /// The page the finding is put right on, where it names one.
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    final state = '${row['state'] ?? _stateOfGroup[group]}';
    final severity = '${row['severity'] ?? 'none'}';
    final graded = severity != 'none' && _severities.contains(severity);
    final title = _say(row['title'], arabic) ?? '${row['check']}';
    final detail = _say(row['detail'], arabic);
    final remediation = _say(row['remediation'], arabic);
    final where = formats.facts([
      row['company'] as String?,
      row['connection'] as String?,
      if (row['dataset'] case final String dataset) strings.or('quality.dataset.$dataset', dataset),
    ]);

    return Card(
      margin: EdgeInsets.zero,
      child: ExpansionTile(
        shape: const Border(),
        collapsedShape: const Border(),
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        tilePadding: const EdgeInsets.symmetric(horizontal: 14),
        childrenPadding: const EdgeInsets.fromLTRB(14, 0, 14, 12),

        // The two facts that decide whether this finding matters, both without opening
        // anything: how bad it is, and what it is. The band carries a word as well as a
        // colour, so a reader who cannot see colour reads the same thing.
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(
                graded ? strings('quality.severity.$severity') : strings('quality.state.$state'),
                tone: graded ? _severityTone(context, severity) : _stateTone(context, state),
              ),
            ),
            const SizedBox(height: 6),
            Text(
              title,
              // A table name inside an Arabic sentence, which is the normal case here: half
              // of these titles name a column in the mirror.
              textDirection: directionOf(title),
              style: theme.textTheme.titleSmall,
            ),
          ],
        ),
        subtitle: where.isEmpty
            ? null
            : Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  where,
                  textDirection: directionOf(where),
                  style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5, color: colors.subtle),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ),

        children: [
          if (detail != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Text(
                detail,
                textDirection: directionOf(detail),
                style: theme.textTheme.bodyMedium?.copyWith(fontSize: 13.5),
              ),
            ),

          // What the check actually measured. A list is its length and nothing more: the
          // records themselves belong in a drilldown, not in a caption.
          if (_evidence(row, strings, formats) case final pairs when pairs.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Wrap(
                spacing: 16,
                runSpacing: 6,
                children: [for (final (label, value) in pairs) _Pair(label: label, value: value)],
              ),
            ),

          // §29's figures, by the names they carry everywhere else in the product. A key the
          // dictionary has no name for keeps its own spelling, set apart.
          if (listOf(row['affected_metrics']).whereType<String>().toList() case final metrics
              when metrics.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings('quality.affects'),
                    style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
                  ),
                  const SizedBox(height: 4),
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: [
                      for (final key in metrics)
                        StatusChip(
                          MetricDictionaryScope.entryOf(
                                context,
                                key,
                              )?.titleIn(strings.locale.languageCode) ??
                              strings.or('kpi.$key', key),
                          tone: colors.subtle,
                        ),
                    ],
                  ),
                ],
              ),
            ),

          if (remediation != null)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: colors.info.withValues(alpha: 0.10),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings('quality.remediation'),
                    style: theme.textTheme.bodySmall?.copyWith(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    remediation,
                    textDirection: directionOf(remediation),
                    style: theme.textTheme.bodySmall?.copyWith(fontSize: 12.5),
                  ),
                ],
              ),
            ),

          if (open case final go?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(onPressed: go, child: Text(strings('quality.open'))),
            ),

          if (row['last_verified_at'] case final String verified when verified.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                strings('quality.lastVerified', {'at': isolated(formats.dateTime(verified))}),
                style: small?.copyWith(fontSize: 11, color: colors.subtle),
              ),
            ),
        ],
      ),
    );
  }

  /// The evidence, as label-and-value pairs a phone can wrap.
  ///
  /// A list went through `toString()` on the web and came out as `[object Object]` ten times
  /// across two lines in the middle of a financial screen. Here a list is its length, a
  /// boolean is yes or no in the reader's language, and a date or a moment is read as one rather
  /// than as a string of digits.
  List<(String, String)> _evidence(Map<String, dynamic> row, Strings strings, Formats formats) {
    final iso = RegExp(r'^\d{4}-\d{2}-\d{2}$');
    final moment = RegExp(r'^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}');

    return [
      for (final entry in mapOf(row['evidence']).entries)
        (
          // The dictionary is the list: a key it has a name for is labelled, and there is no
          // second copy of that list here to drift out of step with it.
          // `mobile/test/data_quality_test.dart` holds the dictionary to every key the quality
          // checks under `backend/app/Domain/Quality/` write, so a condition that starts
          // reporting a new one fails there rather than printing an English word in an Arabic
          // row. The fallback is for a key that arrives anyway: it names the server's own
          // field rather than prettifying it, because `order_to_invoice_rate` read as "order
          // to invoice rate" looks like a label somebody forgot to translate, when it is the
          // name of a field.
          strings.or(
            'quality.evidence.${entry.key}',
            strings('quality.evidenceUnnamed', {'name': isolated(entry.key)}),
          ),
          switch (entry.value) {
            null => '—',
            final bool flag => strings(flag ? 'app.yes' : 'app.no'),
            // The count inside the sentence is isolated like every other number on this
            // screen; the plural category is still chosen from the integer.
            final List list => strings.plural('quality.examples', list.length, {
              'n': isolated(formats.count(list.length)),
            }),
            final Map _ => strings.plural('quality.examples', 1, {'n': isolated(formats.count(1))}),
            final num count => formats.count(count),
            final Object value when iso.hasMatch('$value') => formats.date('$value'),
            final Object value when moment.hasMatch('$value') => formats.dateTime('$value'),
            final Object value => strings.or('quality.evidenceValue.$value', '$value'),
          },
        ),
    ];
  }
}

class _Pair extends StatelessWidget {
  const _Pair({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: theme.textTheme.labelSmall?.copyWith(color: colors.muted)),
        const SizedBox(height: 2),
        Text(
          value,
          // A measurement, so it is laid out as one whichever language is around it.
          textDirection: TextDirection.ltr,
          style: theme.textTheme.bodySmall?.copyWith(
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ],
    );
  }
}

/// Which conditions to show, and at what severity.
///
/// A sheet rather than a row of chips: there are four groups and four bands, which is eight
/// controls, and eight controls across the top of a phone is the whole first screenful.
class _FilterSheet extends StatefulWidget {
  const _FilterSheet({required this.group, required this.severity, required this.counts});

  final String group;
  final String? severity;
  final Map<String, dynamic> counts;

  @override
  State<_FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<_FilterSheet> {
  late String _group = widget.group;
  late String? _severity = widget.severity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(strings('quality.groupLabel'), style: theme.textTheme.titleLarge),
              const SizedBox(height: 14),

              Text(strings('quality.stateLabel'), style: theme.textTheme.labelSmall),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final group in _groups)
                    ChoiceChip(
                      label: Text(
                        '${strings('quality.group.$group')} '
                        '${isolated(formats.count((widget.counts[group] as num?) ?? 0))}',
                      ),
                      selected: group == _group,
                      onSelected: (_) => setState(() => _group = group),
                    ),
                ],
              ),

              const SizedBox(height: 16),
              Text(strings('quality.severityLabel'), style: theme.textTheme.labelSmall),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  ChoiceChip(
                    label: Text(strings('app.all')),
                    selected: _severity == null,
                    onSelected: (_) => setState(() => _severity = null),
                  ),
                  for (final severity in _severities)
                    ChoiceChip(
                      label: Text(strings('quality.severity.$severity')),
                      selected: severity == _severity,
                      onSelected: (_) => setState(() => _severity = severity),
                    ),
                ],
              ),

              // An unknown and a healthy check have no severity at all, so a band chosen
              // against either of those groups would empty the list and say nothing about
              // why. Said here, before it happens.
              if (_severity != null && (_group == 'unknowns' || _group == 'healthy')) ...[
                const SizedBox(height: 12),
                Text(
                  strings('quality.severityNotGraded'),
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: PremierColors.of(context).warning,
                  ),
                ),
              ],

              // In the bottom third, within thumb reach.
              const SizedBox(height: 20),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: () => Navigator.of(context).pop((group: _group, severity: _severity)),
                  child: Text(strings('quality.apply')),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
