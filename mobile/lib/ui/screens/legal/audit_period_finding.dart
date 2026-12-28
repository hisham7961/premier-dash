/// What was found about one past period beside the law of its own time: the figures, the rules it was
/// read under, what to do, and what has been asked for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'audit_finding_screen.dart';
import 'audit_pieces.dart';

/// The figures that are read beside each other, in a list of periods as on the page of one.
const comparedFigures = [
  ('tax_recorded', 'col.recorded'),
  ('tax_estimated', 'col.byRule'),
  ('difference', 'col.difference'),
  ('purchases_base', 'law.purchases'),
  ('purchases_without_a_country', 'law.purchasesWithoutACountry'),
];

/// Those that only the page of one period has room for.
const _baseFigures = [
  ('sales_base', 'law.sales'),
  ('sales_base_at_a_decided_rate', 'law.salesAtARate'),
  ('sales_base_without_a_decided_rate', 'law.salesWithoutARate'),
];

Widget moneyOf(AuditRow finding, String figure, TextStyle? style) => MoneyText(
  mapOf(finding['figures'])[figure],
  currency: finding['currency'] as String?,
  decimals: moneyDecimals([finding['currency_decimals']]),
  style: style,
);

/// The periods a finding is about, by their names.
String periodsOf(Formats formats, AuditRow finding, String Function(String key) name) =>
    formats.list([for (final key in listOf(finding['affected_periods'])) name('$key')]);

/// Opens a finding. Once somebody asked for it to be put right, or said that it was, its page is left
/// and the region around [context] is asked again: what stood there is no longer so.
Future<void> openPeriodFinding(
  BuildContext context, {
  required AuditBooks books,
  required AuditRow finding,
  required String Function(String key) name,
  required bool mayAsk,
}) {
  Future<void> done(BuildContext page, String words) async {
    sayDone(page, Strings.of(page)('legal.audit.finding.$words'));
    Navigator.of(page).pop();
    if (context.mounted) await askAgain(context);
  }

  Future<void> ask(BuildContext page) async {
    final asked = await showAct(
      page,
      CorrectionSheet(
        ask: (payload) => books.calls.askAboutPeriod(countOf(finding['id']), payload),
      ),
    );
    if (asked && page.mounted) await done(page, 'asked');
  }

  return openPage<void>(
    context,
    _PeriodFindingScreen(
      books: books,
      finding: finding,
      name: name,
      onFinished: (page) => done(page, 'finished'),
      onAsk: mayAsk ? ask : null,
    ),
  );
}

class _PeriodFindingScreen extends StatelessWidget {
  const _PeriodFindingScreen({
    required this.books,
    required this.finding,
    required this.name,
    required this.onAsk,
    required this.onFinished,
  });

  final AuditBooks books;
  final AuditRow finding;

  /// What the periods of this comparison are called.
  final String Function(String key) name;

  /// The work of one of its requests was said to be done.
  final void Function(BuildContext page) onFinished;

  /// Null where this reader may not ask for anything.
  final void Function(BuildContext page)? onAsk;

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
      for (final (figure, label) in [...comparedFigures, ..._baseFigures])
        if (figures[figure] != null) (figure, label),
    ];
    final rules = rowsOf(finding['rules']);
    final requests = rowsOf(finding['requests']);

    return AuditPage(
      title: strings('legal.audit.finding.one'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(periodsOf(formats, finding, name), style: theme.textTheme.headlineSmall),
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
                      child: moneyOf(finding, figure, theme.textTheme.bodyLarge),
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
