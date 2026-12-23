/// A legal entity's past tax periods, each against the approved rule of its own dates.
///
/// Not the checks on the books, and kept apart from them: those ask whether a company's records
/// agree with each other, and this asks what the law said a past period should have come to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'audit_finding_screen.dart';
import 'audit_pieces.dart';

/// How long its periods are, when the entity was formed, and the first record held of it.
List<String> _basis(Strings strings, Formats formats, AuditRow run) => [
  strings('legal.audit.law.by.${run['period_frequency']}'),
  run['formation_on_record'] == null
      ? strings('legal.audit.law.noFormation')
      : strings('legal.audit.law.formation', {
          'date': formats.date('${run['formation_on_record']}'),
        }),
  run['earliest_mirrored_document'] == null
      ? strings('legal.audit.years.noRecord')
      : strings('legal.audit.years.earliest', {
          'date': formats.date('${run['earliest_mirrored_document']}'),
        }),
];

/// What could not be compared leads where there is any, and then what every period is held against.
String _answered(Strings strings, AuditRow counts) =>
    [?notComparedLine(strings, counts), strings('legal.audit.law.leadNote')].join(' ');

String? _range(Formats formats, AuditRow run) {
  final scope = mapOf(run['scope']);

  return formats.range('${scope['from']}', '${scope['to']}');
}

/// The comparisons that were made, the latest leading.
class AuditComparisons extends StatelessWidget {
  const AuditComparisons({super.key, required this.books, required this.answer});

  final AuditBooks books;
  final Map<String, dynamic> answer;

  Future<void> _compare(BuildContext context) async {
    final begun = await showModalBottomSheet<int>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _StartSheet(books: books),
    );
    if (begun != null && context.mounted) _open(context, begun, going: true);
  }

  /// What a comparison came to while it was open is what the list says of it afterwards.
  Future<void> _open(BuildContext context, int run, {bool going = false}) async {
    await openPage<void>(context, AuditComparisonScreen(books: books, run: run, going: going));
    if (context.mounted) await askAgain(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final meta = mapOf(answer['meta']);
    final runs = rowsOf(answer['data']);
    final latest = runs.firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        AuditLead(
          label: strings('legal.audit.law.lead'),
          count: countOf(mapOf(latest?['period_counts'])['examined']),
          statement: latest == null ? strings('legal.audit.law.never') : null,
          said: latest == null
              ? strings('legal.audit.law.neverBody')
              : _answered(strings, mapOf(latest['period_counts'])),
          days: latest == null ? null : _range(formats, latest),
          lines: latest == null ? const [] : _basis(strings, formats, latest),
          actions: [
            if (mapOf(meta['may'])['run'] == true)
              AuditButton(
                strings('legal.audit.law.compare'),
                primary: latest == null,
                onPressed: () => _compare(context),
              ),
          ],
        ),
        const AuditStanding(),
        if (runs.isNotEmpty)
          AuditList(
            title: strings('legal.audit.law.runs'),
            rows: [
              for (final run in runs)
                AuditRowTile(
                  title: _range(formats, run) ?? '',
                  onTap: () => _open(context, countOf(run['id'])),
                  children: [
                    Text(
                      strings('legal.audit.law.by.${run['period_frequency']}'),
                      style: theme.textTheme.bodySmall,
                    ),
                    for (final (label, count) in [
                      ('law.compared', 'examined'),
                      ('law.notCompared', 'not_checked'),
                      ('col.notReached', 'not_attempted'),
                    ])
                      if (count == 'examined' || countOf(mapOf(run['period_counts'])[count]) > 0)
                        Counted(
                          strings('legal.audit.$label'),
                          formats.count(countOf(mapOf(run['period_counts'])[count])),
                        ),
                    Counted(strings('legal.audit.law.opened'), formats.date('${run['opened_at']}')),
                  ],
                ),
            ],
          ),
        AuditNotes([_about(context, strings, meta)]),
      ],
    );
  }
}

Widget _about(BuildContext context, Strings strings, Map<String, dynamic> meta) => AuditNote(
  title: strings('legal.audit.about'),
  children: paragraphs(context, [
    wordsOf(strings, meta, 'law_in_force_note'),
    wordsOf(strings, meta, 'not_an_audit_opinion'),
    wordsOf(strings, meta, 'source_is_read_only'),
  ]),
);

/// Which past periods to compare with the rules of their own dates.
class _StartSheet extends StatefulWidget {
  const _StartSheet({required this.books});

  final AuditBooks books;

  @override
  State<_StartSheet> createState() => _StartSheetState();
}

class _StartSheetState extends State<_StartSheet> with Acts {
  String _frequency = 'quarter';
  String? _from;
  String _to = Formats.apiDate(DateTime.now());

  Future<void> _begin() async {
    int? made;
    await act(() async {
      final answer = await widget.books.calls.startComparison(
        frequency: _frequency,
        to: _to,
        from: _from,
      );
      made = countOf(mapOf(answer['data'])['id']);
    });
    if (made != null && mounted) Navigator.of(context).pop(made);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.law.compare'),
      body: strings('legal.audit.law.compareBody'),
      action: strings('legal.audit.law.compare'),
      busy: busy,
      refusals: refusals,
      onDone: _begin,
      children: [
        ChoiceMenu<String>(
          value: _frequency,
          label: strings('legal.audit.law.frequency'),
          choices: [
            for (final length in ['month', 'quarter', 'year'])
              (length, strings('legal.audit.law.by.$length')),
          ],
          onChanged: (length) => setState(() => _frequency = length ?? _frequency),
        ),
        DayField(
          label: strings('legal.audit.law.from'),
          value: _from,
          hint: strings('legal.audit.law.fromHint'),
          to: todayHere(),
          onChanged: (day) => setState(() => _from = day),
        ),
        DayField(
          label: strings('legal.audit.law.to'),
          value: _to,
          required: true,
          to: todayHere(),
          onChanged: (day) => setState(() => _to = day ?? _to),
        ),
      ],
    );
  }
}

/// One comparison: what differed, and which periods could not be compared and why.
class AuditComparisonScreen extends StatelessWidget {
  const AuditComparisonScreen({
    super.key,
    required this.books,
    required this.run,
    this.going = false,
  });

  final AuditBooks books;
  final int run;

  /// Straight from being asked for, so it carries on without being told to. Opened any other way,
  /// it waits for somebody to say so.
  final bool going;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.view.periods'),
    kind: 'law',
    panel: true,
    load: () => books.calls.comparison(run),
    builder: (context, answer) => _Comparison(
      books: books,
      run: mapOf(answer['data']),
      meta: mapOf(answer['meta']),
      going: going,
    ),
  );
}

/// Said by the periods themselves, each with its reason, under what was not compared.
const _saidByThePeriods = ['period_precedes_mirrored_history', 'period_precedes_formation'];

const _differences = [
  ('tax_recorded', 'col.recorded'),
  ('tax_estimated', 'col.byRule'),
  ('difference', 'col.difference'),
];

class _Comparison extends StatefulWidget {
  const _Comparison({
    required this.books,
    required this.run,
    required this.meta,
    required this.going,
  });

  final AuditBooks books;
  final AuditRow run;
  final Map<String, dynamic> meta;
  final bool going;

  @override
  State<_Comparison> createState() => _ComparisonState();
}

class _ComparisonState extends State<_Comparison> with Acts {
  /// How far it has got since the page last asked.
  Map<String, dynamic>? _reached;

  bool get _mayRun => mapOf(widget.meta['may'])['run'] == true;

  Map<String, dynamic> get _now => _reached ?? widget.run;
  Map<String, dynamic> get _counts => mapOf(_now['period_counts']);
  int get _left => countOf(_counts['not_attempted']);
  bool get _unfinished => _now['state'] == 'open' && _left > 0;

  @override
  void initState() {
    super.initState();
    if (widget.going && _mayRun && _unfinished) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _carryOn());
    }
  }

  /// It goes forward a few periods at a time, and only while this page is open.
  Future<void> _carryOn() async {
    if (!mounted) return;

    await act(() async {
      while (mounted && _unfinished) {
        final answer = await widget.books.calls.continueComparison(countOf(widget.run['id']));
        if (mounted) setState(() => _reached = mapOf(answer['data']));
      }
    });
    if (!mounted) return;

    await askAgain(context);
    if (mounted) setState(() => _reached = null);
  }

  Future<void> _ask(BuildContext context, int finding) async {
    final asked = await showAct(
      context,
      CorrectionSheet(ask: (payload) => widget.books.calls.askAboutPeriod(finding, payload)),
    );
    if (asked && context.mounted) await _done(context, 'asked');
  }

  /// It is said, the [page] of the finding is left, and this one is read again: what the page showed
  /// is no longer so.
  Future<void> _done(BuildContext page, String words) async {
    sayDone(page, Strings.of(page)('legal.audit.finding.$words'));
    Navigator.of(page).pop();
    if (mounted) await askAgain(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final total = countOf(_counts['total']);
    final settled = total - _left;

    final findings = [
      for (final finding in rowsOf(widget.run['findings']))
        if (!_saidByThePeriods.contains(finding['finding_type'])) finding,
    ];
    final closed = findings.where((one) => one['figures_state'] == 'not_permitted').firstOrNull;
    final notCompared = ReasonGroup.of(strings, rowsOf(widget.run['not_checked']));
    final shared = saidByAll(findings, (finding) => _kindOf(strings, finding));
    final overAll = [
      if (shared != null) strings('legal.audit.each', {'said': shared}),
      if (closed != null) ?wordsOf(strings, closed, 'figures_reason'),
    ].join(' ');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (_unfinished)
          RunProgress(
            said: strings('legal.audit.law.progress', {
              'done': formats.count(settled),
              'total': formats.count(total),
            }),
            percent: total == 0 ? 0 : 100 * settled / total,
            action: _mayRun ? strings('legal.audit.law.carryOn') : null,
            onAct: busy ? null : _carryOn,
          ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        AuditLead(
          label: strings('legal.audit.law.lead'),
          count: countOf(_counts['examined']),
          said: _answered(strings, _counts),
          days: _range(formats, widget.run),
          lines: _basis(strings, formats, widget.run),
        ),
        const AuditStanding(),
        // Where nothing could be compared, that no difference was found would be no answer.
        if (findings.isNotEmpty || countOf(_counts['examined']) > 0)
          AuditList(
            title: strings('legal.audit.found'),
            note: overAll.isEmpty ? null : overAll,
            empty: strings('legal.audit.law.foundNone'),
            rows: [
              for (final finding in findings)
                _Difference(
                  finding: finding,
                  saidAbove: shared != null,
                  onTap: () => openPage<void>(
                    context,
                    _PeriodFindingScreen(
                      books: widget.books,
                      finding: finding,
                      onFinished: (page) => _done(page, 'finished'),
                      onAsk: mapOf(widget.meta['may'])['act'] == true
                          ? (page) => _ask(page, countOf(finding['id']))
                          : null,
                    ),
                  ),
                ),
            ],
          ),
        if (notCompared.isNotEmpty)
          AuditList(
            title: strings('legal.audit.law.notComparedTitle'),
            note: strings('legal.audit.notMadeBody'),
            rows: [
              for (final group in notCompared)
                ReasonRow(
                  names: [
                    for (final period in group.rows)
                      periodLabel(strings, formats, '${period['period_key']}'),
                  ],
                  reason: group.reason,
                ),
            ],
          ),
        AuditNotes([_about(context, strings, widget.meta)]),
      ],
    );
  }
}

String _kindOf(Strings strings, AuditRow finding) =>
    strings('legal.audit.law.type.${finding['finding_type']}');

String _periodsOf(Strings strings, Formats formats, AuditRow finding) => formats.list([
  for (final key in listOf(finding['affected_periods'])) periodLabel(strings, formats, '$key'),
]);

Widget _money(AuditRow finding, String figure, TextStyle? style) => MoneyText(
  mapOf(finding['figures'])[figure],
  currency: finding['currency'] as String?,
  decimals: moneyDecimals([finding['currency_decimals']]),
  style: style,
);

/// One period in the list: what was found about it, and the figures side by side.
class _Difference extends StatelessWidget {
  const _Difference({required this.finding, required this.saidAbove, required this.onTap});

  final AuditRow finding;

  /// What was found stands over the list, because it is the same for every period in it.
  final bool saidAbove;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final figures = mapOf(finding['figures']);

    return AuditRowTile(
      title: _periodsOf(strings, formatsOf(context), finding),
      onTap: onTap,
      children: [
        if (!saidAbove) ProseText(_kindOf(strings, finding), style: theme.textTheme.bodyMedium),
        for (final (figure, label) in _differences)
          if (figures[figure] != null)
            Wrap(
              spacing: 5,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(strings('legal.audit.$label'), style: theme.textTheme.bodySmall),
                _money(finding, figure, theme.textTheme.labelLarge),
              ],
            ),
      ],
    );
  }
}

/// What was found about one past period, with the rules it was read under.
class _PeriodFindingScreen extends StatelessWidget {
  const _PeriodFindingScreen({
    required this.books,
    required this.finding,
    required this.onAsk,
    required this.onFinished,
  });

  final AuditBooks books;
  final AuditRow finding;

  /// The work of one of its requests was said to be done.
  final void Function(BuildContext page) onFinished;

  /// Null where this reader may not ask for anything.
  final void Function(BuildContext page)? onAsk;

  static const _figures = [
    ..._differences,
    ('sales_base', 'law.sales'),
    ('sales_base_at_a_decided_rate', 'law.salesAtARate'),
    ('sales_base_without_a_decided_rate', 'law.salesWithoutARate'),
  ];

  /// `Version 2025.01, 1 Jul 2025 – 30 Sep 2025`. One nothing has replaced yet says since when.
  static String _read(Strings strings, Formats formats, AuditRow rule) {
    final version = '${rule['version'] ?? ''}';
    final from = rule['from'];
    final days = switch ((from, rule['to'])) {
      (null, _) => null,
      (_, null) => strings('legal.audit.law.since', {'date': isolated(formats.date('$from'))}),
      (_, final to) => formats.range('$from', '$to'),
    };

    return [
      if (version.isNotEmpty) strings('legal.audit.law.version', {'version': isolated(version)}),
      ?days,
    ].join(strings('list.separator'));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final figures = mapOf(finding['figures']);
    final shown = [
      for (final (figure, label) in _figures)
        if (figures[figure] != null) (figure, label),
    ];
    final rules = rowsOf(finding['rules']);
    final requests = rowsOf(finding['requests']);

    return AuditPage(
      title: strings('legal.audit.finding.one'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(_periodsOf(strings, formats, finding), style: theme.textTheme.headlineSmall),
              const SizedBox(height: 4),
              ProseText(
                wordsOf(strings, finding, 'finding_type_description') ?? '',
                style: theme.textTheme.bodyLarge,
              ),
            ],
          ),
          if (finding['figures_state'] == 'not_permitted')
            ProseText(
              wordsOf(strings, finding, 'figures_reason') ?? '',
              style: theme.textTheme.bodyMedium,
            )
          else if (shown.isNotEmpty)
            SectionCard(
              padding: const EdgeInsets.fromLTRB(16, 9, 16, 9),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (figure, label) in shown)
                    AuditFact(
                      strings('legal.audit.$label'),
                      child: _money(finding, figure, theme.textTheme.bodyLarge),
                    ),
                ],
              ),
            ),
          const AuditStanding(),
          if (rules.isNotEmpty)
            AuditList(
              title: strings('legal.audit.law.rules'),
              rows: [
                for (final rule in rules)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          wordsOf(strings, rule, 'title') ?? '—',
                          style: theme.textTheme.bodyLarge,
                        ),
                        Text(_read(strings, formats, rule), style: theme.textTheme.bodySmall),
                      ],
                    ),
                  ),
              ],
            ),
          SectionCard(
            title: strings('legal.audit.finding.toDo'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                ProseText(
                  wordsOf(strings, finding, 'remediation') ?? '',
                  style: theme.textTheme.bodyLarge,
                ),
                const SizedBox(height: 14),
                Text(strings('legal.audit.finding.confidence'), style: theme.textTheme.titleMedium),
                const SizedBox(height: 2),
                ProseText(
                  wordsOf(strings, finding, 'confidence_description') ?? '',
                  style: theme.textTheme.bodyLarge,
                ),
                if (onAsk != null) ...[
                  const SizedBox(height: 14),
                  AuditButton(
                    strings('legal.audit.finding.ask'),
                    primary: true,
                    onPressed: () => onAsk!(context),
                  ),
                ],
              ],
            ),
          ),
          if (requests.isNotEmpty)
            RequestList(requests, books: books, onFinished: () => onFinished(context)),
        ],
      ),
    );
  }
}
