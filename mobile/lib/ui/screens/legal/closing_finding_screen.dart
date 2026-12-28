/// What the checks made of a set of books and, of one that found something, the records behind it and who
/// has answered for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show FactValue;
import 'closing_acts.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_links.dart';
import 'market_pieces.dart' show PlainPage, RecordRow;
import 'paper_pieces.dart';

/// What could not be looked at, then what was found and who has answered for it. The checks that found
/// nothing are one row, opened by whoever wants their names.
List<Widget> checkRows(
  BuildContext context, {

  /// Every check that was made, `clean` or not.
  required List<Json> findings,

  /// Every check that could not be, each with why.
  required List<Json> notMade,

  /// What is known of a finding, on a page of its own.
  required Widget Function(Json finding) pageOf,
  required void Function(Widget page) open,
}) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  String said(String key) => strings('legal.closing.checks.$key');
  String? words(Json row, String key) => inLanguage(strings, row[key], row['${key}_ar']);
  final found = findings.where((row) => row['status'] != 'clean').toList();
  final clean = findings.where((row) => row['status'] == 'clean').toList();

  return [
    // One that could not be made has not found nothing: it never joins the clean ones.
    for (final row in notMade)
      RecordRow(
        title: words(row, 'label') ?? '',
        end: StateChip(
          said(row['nothing_to_check'] == true ? 'nothing' : 'notChecked'),
          row['nothing_to_check'] == true || row['required'] == false
              ? Signal.none
              : Signal.warning,
        ),
        lines: [
          words(row, 'reason'),
          // One that needs what the business may not keep is said, and nobody has to wait for it.
          if (row['required'] == false && row['nothing_to_check'] != true) said('holdsNothing'),
        ],
      ),
    for (final finding in found)
      RecordRow(
        title: words(finding, 'label') ?? '',
        end: findingChip(strings, finding),
        lines: [findingWorth(strings, finding), findingAnswer(strings, formats, finding)],
        onTap: () => open(pageOf(finding)),
      ),
    if (clean.isNotEmpty)
      RecordRow(
        title: said(found.isEmpty && notMade.isEmpty ? 'every' : 'others'),
        end: StateChip(said('clean'), Signal.positive),
        lines: [strings.plural('legal.closing.checks.counted', clean.length)],
        onTap: () => open(ClosingCleanChecksScreen(checks: clean)),
      ),
  ];
}

/// Whether somebody has answered for what was found, or how much of it there is.
Widget findingChip(Strings strings, Json finding) => finding['explanation'] == null
    ? StateChip(
        strings.plural('legal.closing.checks.found', (finding['affected'] as num?)?.toInt() ?? 0),
        Signal.warning,
      )
    : StateChip(strings('legal.closing.checks.explained'), Signal.none);

/// What the records found come to, where they are all in one currency.
String? findingWorth(Strings strings, Json finding) {
  final amount = Decimal.tryParse(finding['amount']);
  if (amount == null || finding['currency'] == null) return null;
  final written = const MoneyFormat().format(
    amount,
    decimals: (finding['decimals'] as num?)?.toInt(),
  );

  return strings('legal.closing.checks.worth', {
    'amount': isolated('$written ${finding['currency']}'),
  });
}

String? findingAnswer(Strings strings, Formats formats, Json finding) {
  if (mapOrNull(finding['explanation']) case final given?) {
    return strings('legal.closing.checks.explainedBy', {
      'name': named(given['explained_by']),
      'date': isolated(formats.date('${given['explained_at'] ?? ''}')),
    });
  }

  final before = mapOrNull(finding['explained_before']);

  return before == null
      ? null
      : strings('legal.closing.checks.before', {'what': written('${before['explanation']}')});
}

/// Which check it is, and how much it found.
Widget _head(Strings strings, Json finding) => RecordHead(
  title: inLanguage(strings, finding['label'], finding['label_ar']) ?? '',
  lines: [
    strings.plural('legal.closing.checks.found', (finding['affected'] as num?)?.toInt() ?? 0),
    findingWorth(strings, finding),
  ],
);

/// The records behind it, as far as they were kept.
List<Widget> _records(Strings strings, Json finding) => [
  if (rowsOf(finding['evidence']) case final evidence when evidence.isNotEmpty)
    Panel(
      title: strings('legal.closing.checks.records'),
      note: finding['evidence_capped'] == true ? strings('legal.closing.checks.capped') : null,
      rows: [for (final row in evidence) _Record(row)],
    ),
];

/// What a check found in a company's own books, as the page behind it read it. Nobody answers for it
/// here: that is done where a period is closed.
class OwnFindingScreen extends StatelessWidget {
  const OwnFindingScreen(this.finding, {super.key});

  final Json finding;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? words(String key) => inLanguage(strings, finding[key], finding['${key}_ar']);

    return PlainPage(
      title: strings('legal.closing.checks.title'),
      regions: (context) => [
        _head(strings, finding),
        ..._records(strings, finding),
        ProseText(words('method') ?? '', style: Theme.of(context).textTheme.bodySmall),
        if (words('remediation') case final said?) ProseText(said),
      ],
    );
  }
}

class ClosingFindingScreen extends StatelessWidget {
  const ClosingFindingScreen({
    super.key,
    required this.desk,
    required this.period,
    required this.check,
  });

  final Desk desk;
  final int period;

  /// The key of the check that found it.
  final String check;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PlainPage(
      title: strings('legal.closing.checks.title'),
      regions: (context) => [
        AsyncSection<Json>(
          load: () => desk.closing.period(period),
          rows: 4,
          builder: (context, one) {
            final findings = rowsOf(mapOf(mapOf(one['readiness'])['reconciliation'])['findings']);
            final finding = findings
                .where((row) => row['key'] == check && row['status'] != 'clean')
                .firstOrNull;

            // It was put right in the books while somebody was reading about it.
            return finding == null
                ? Padding(
                    padding: const EdgeInsets.symmetric(vertical: 28),
                    child: StateBlock(
                      state: LoadState.empty,
                      title: strings('legal.closing.checks.clean'),
                    ),
                  )
                : _Finding(finding, desk: desk, one: one);
          },
        ),
      ],
    );
  }
}

class _Finding extends StatelessWidget {
  const _Finding(this.finding, {required this.desk, required this.one});

  final Json finding;
  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final acts = ClosingActs(context, desk, one);
    final given = mapOrNull(finding['explanation']);
    final may = mapOf(one['may'])['work'] == true && finding['finding_digest'] != null;
    // The same check in the audit of these books, which keeps what was found before and what came of it.
    // A company's own books are checked there over the days a reader chooses.
    final audit = legalLink(
      context,
      one['company_id'] == null
          ? '/legal/audit?entity=${one['legal_entity_id']}'
          : '/legal/audit/checks/${finding['key']}?company=${one['company_id']}'
                '&year=${'${one['period_end']}'.split('-').first}',
      auth: desk.auth,
      filters: desk.filters,
    );
    String said(String key) => strings('legal.closing.checks.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _head(strings, finding),
        Panel(
          title: said('explanation'),
          note: given == null ? said('explainBody') : null,
          rows: [
            if (given != null || finding['explained_before'] != null)
              PanelRow(
                children: [
                  if (given != null) QuoteText('${given['explanation']}'),
                  ProseText(
                    findingAnswer(strings, formatsOf(context), finding) ?? '',
                    style: small,
                  ),
                ],
              ),
          ],
          foot: may
              ? ActRow([
                  acts.explain(finding),
                  if (given != null) acts.withdraw(finding),
                ], done: (_) => SectionedPage.refresh(context))
              : null,
        ),
        ..._records(strings, finding),
        ProseText(inLanguage(strings, finding['method'], finding['method_ar']) ?? '', style: small),
        if (audit != null) LinkText(said('inTheAudit'), onTap: audit),
      ],
    );
  }
}

/// One record a check found: a document with its day, its amount and what was compared in it, or a
/// setting in words.
class _Record extends StatelessWidget {
  const _Record(this.row);

  final Json row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final name = Text(
      isolated(inLanguage(strings, row['title'], row['title_ar']) ?? '${row['reference'] ?? ''}'),
      style: theme.textTheme.bodyLarge,
    );
    final amount = row['amount'] ?? row['total'] ?? row['residual'] ?? row['difference'];
    final about =
        inLanguage(strings, row['detail'], row['detail_ar']) ??
        inLanguage(strings, row['note'], row['note_ar']);

    return PanelRow(
      children: [
        amount == null
            ? name
            : FigureRow(
                start: name,
                end: MoneyText(
                  amount,
                  currency: row['currency'] as String?,
                  decimals: (row['decimals'] as num?)?.toInt(),
                  style: theme.textTheme.bodyLarge,
                ),
              ),
        if (row['date'] case final day?)
          Text(isolated(formatsOf(context).date('$day')), style: theme.textTheme.bodySmall),
        if (about != null) ProseText(about, style: theme.textTheme.bodySmall),
        // A value kept for a permission of its own is not in a close, whoever reads it.
        for (final value in rowsOf(row['values']))
          if (value['value'] != null)
            FigureRow(
              start: Text(
                inLanguage(strings, value['label'], value['label_ar']) ?? '',
                style: theme.textTheme.bodySmall,
              ),
              end: FactValue(
                value: inLanguage(strings, value['value'], value['value_ar']),
                kind: '${value['kind']}',
                currency: value['currency'] as String?,
                decimals: value['decimals'],
                style: theme.textTheme.bodyMedium,
              ),
            ),
      ],
    );
  }
}

/// The checks that found nothing: what each read, and how.
class ClosingCleanChecksScreen extends StatelessWidget {
  const ClosingCleanChecksScreen({super.key, required this.checks});

  final List<Json> checks;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PlainPage(
      title: strings('legal.closing.checks.title'),
      regions: (context) => [
        Panel(
          title: strings('legal.closing.checks.clean'),
          note: strings.plural('legal.closing.checks.counted', checks.length),
          rows: [
            for (final check in checks)
              PanelRow(
                children: [
                  Text(
                    inLanguage(strings, check['label'], check['label_ar']) ?? '',
                    style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
                  ),
                  ProseText(
                    strings.plural(
                      'legal.closing.checks.examined',
                      (check['examined'] as num?)?.toInt() ?? 0,
                    ),
                    style: theme.textTheme.bodySmall,
                  ),
                  ProseText(
                    inLanguage(strings, check['method'], check['method_ar']) ?? '',
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ),
          ],
        ),
      ],
    );
  }
}
