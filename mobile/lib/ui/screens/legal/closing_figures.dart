/// The figures of one period as its books hold them: what the checks made of them, the bank and
/// cash accounts with the bank's own statement beside them, and the tax with the paper behind it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_finding_screen.dart';
import 'compliance_pieces.dart' show StateChip;
import 'filing_pieces.dart' show openReport;
import 'legal_modules.dart';
import 'market_pieces.dart' show NothingYet, RecordRow, Rights;
import 'paper_pieces.dart';

class ClosingFigures extends StatelessWidget {
  const ClosingFigures({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  int get _id => idOf(one['id']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        _Checks(desk: desk, one: one),
        AsyncSection<Json>(
          title: strings('legal.closing.bank.title'),
          load: () => desk.closing.bankAndCash(_id),
          builder: (context, answer) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              _BankAndCash(answer),
              if (mapOrNull(answer['statements']) case final statements?) _Statements(statements),
            ],
          ),
        ),
        AsyncSection<Json>(
          title: strings('legal.closing.tax.title'),
          load: () => desk.closing.tax(_id),
          builder: (context, answer) => _Tax(answer, desk: desk),
        ),
        AsyncSection<Json>(
          title: strings('legal.closing.paper.title'),
          load: () => desk.closing.taxWorkingPaper(_id),
          builder: (context, answer) => _WorkingPaper(answer, desk: desk, one: one),
        ),
      ],
    );
  }
}

/// What each check made of the period's books: what it could not look at, then what it found and
/// who has answered for it. The ones that found nothing are one row, opened by whoever wants their
/// names.
class _Checks extends StatelessWidget {
  const _Checks({required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final ledger = mapOf(mapOf(one['readiness'])['reconciliation']);
    final findings = rowsOf(ledger['findings']);
    final found = [
      for (final row in findings)
        if (row['status'] != 'clean') row,
    ];
    final clean = [
      for (final row in findings)
        if (row['status'] == 'clean') row,
    ];
    final notMade = rowsOf(ledger['not_checked']);
    final gaps = rowsOf(ledger['gaps']);
    final withheld = [
      for (final row in rowsOf(ledger['withheld']))
        ?inLanguage(strings, row['label'], row['label_ar']),
    ];
    String said(String key, [Json? args]) => strings('legal.closing.checks.$key', args);
    String? words(Json row, String key) => inLanguage(strings, row[key], row['${key}_ar']);

    return Panel(
      title: said('title'),
      note: ledger['read_at'] == null
          ? null
          : said('readAt', {'date': isolated(formats.date('${ledger['read_at']}'))}),
      rows: [
        for (final gap in gaps) NothingYet(words(gap, 'reason') ?? ''),
        if (withheld.isNotEmpty)
          NothingYet(said('withheld', {'names': formats.list(withheld)}))
        else if (findings.isEmpty && notMade.isEmpty && gaps.isEmpty)
          NothingYet(words(ledger, 'reason') ?? ''),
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
            onTap: () => _open(
              context,
              ClosingFindingScreen(desk: desk, period: idOf(one['id']), check: '${finding['key']}'),
            ),
          ),
        if (clean.isNotEmpty)
          RecordRow(
            title: said(found.isEmpty && notMade.isEmpty ? 'every' : 'others'),
            end: StateChip(said('clean'), Signal.positive),
            lines: [strings.plural('legal.closing.checks.counted', clean.length)],
            onTap: () => _open(context, ClosingCleanChecksScreen(checks: clean)),
          ),
      ],
    );
  }

  /// A finding is answered for on its own page, so the period is read again once that is closed.
  static Future<void> _open(BuildContext context, Widget page) async {
    final record = RecordPage.of(context);
    await openPage<void>(context, page);
    if (record.mounted) await record.again();
  }
}

/// One figure of a row that has several, under its first line.
class _FigureUnder extends StatelessWidget {
  const _FigureUnder(this.label, this.metric);

  final String label;
  final Metric metric;

  @override
  Widget build(BuildContext context) => FigureRow(
    start: Text(label, style: Theme.of(context).textTheme.bodySmall),
    end: MetricText(metric),
  );
}

/// Why figures of a panel are missing, once for all of them.
List<Widget> _whyMissing(BuildContext context, List<(String, Metric)> figures) => [
  for (final note in figureNotes(figures, Strings.of(context)))
    ProseText(note.text, style: Theme.of(context).textTheme.bodySmall),
];

/// What the books say of each bank and cash account. What the bank's own statement says stands in a
/// panel of its own.
class _BankAndCash extends StatelessWidget {
  const _BankAndCash(this.answer);

  final Json answer;

  static const _under = {
    'opening': 'opening',
    'moneyIn': 'money_in',
    'moneyOut': 'money_out',
    'unmatched': 'not_matched_yet',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final accounts = rowsOf(answer['journals']);
    final about = mapOf(answer['what_this_is']);
    String said(String key) => strings('legal.closing.bank.$key');

    if (answer['state'] != 'ok' || accounts.isEmpty) {
      return Panel(
        title: said('title'),
        rows: [
          NothingYet(
            answer['state'] == 'ok'
                ? said('none')
                : inLanguage(strings, answer['reason'], answer['reason_ar']) ??
                      strings('metric.unavailable'),
          ),
        ],
      );
    }

    return Panel(
      title: said('title'),
      note: inLanguage(strings, about['en'], about['ar']),
      rows: [
        for (final account in accounts)
          PanelRow(
            children: [
              Text(
                isolated(
                  inLanguage(strings, account['name'], account['name_ar']) ??
                      '${account['code'] ?? ''}',
                ),
                style: theme.textTheme.titleMedium?.copyWith(fontSize: 15),
              ),
              FigureRow(
                start: Text(said('balance'), style: theme.textTheme.bodyMedium),
                end: MetricText(Metric.from(account['recorded_balance']), strong: true),
              ),
              for (final MapEntry(key: name, value: key) in _under.entries)
                _FigureUnder(said(name), Metric.from(account[key])),
              ..._whyMissing(context, [
                for (final key in ['recorded_balance', ..._under.values])
                  (key, Metric.from(account[key])),
              ]),
            ],
          ),
      ],
    );
  }
}

/// What the bank's own statement says each account held at the end of each month, beside what the
/// books say. An account without a statement says so.
class _Statements extends StatelessWidget {
  const _Statements(this.answer);

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['rows']);

    return Panel(
      title: strings('legal.closing.statements.title'),
      rows: [
        if (answer['state'] != 'ok')
          NothingYet(
            inLanguage(strings, answer['reason'], answer['reason_ar']) ??
                strings('metric.unavailable'),
          )
        else if (rows.isEmpty)
          NothingYet(strings('legal.closing.bank.none')),
        for (final row in rows) _account(context, strings, row),
      ],
    );
  }

  Widget _account(BuildContext context, Strings strings, Json row) {
    final theme = Theme.of(context);
    final (bank, books) = (Metric.from(row['bank']), Metric.from(row['books']));
    // The same difference stands at every later month end, so what is new in this month is said apart.
    final arose =
        mapOrNull(row['arose']) != null &&
        mapOf(row['arose'])['value'] != mapOf(row['difference'])['value'];
    String said(String key) => strings('legal.closing.statements.$key');

    return PanelRow(
      children: [
        Text(
          isolated(
            inLanguage(strings, row['name'], row['name_ar']) ?? '${row['code'] ?? said('unnamed')}',
          ),
          style: theme.textTheme.titleMedium?.copyWith(fontSize: 15),
        ),
        FigureRow(
          start: Text(said('day'), style: theme.textTheme.bodySmall),
          end: Text(
            isolated(formatsOf(context).date('${row['on_date']}')),
            style: theme.textTheme.bodyMedium,
          ),
        ),
        if (bank.isAvailable) _FigureUnder(said('bank'), bank),
        if (books.isAvailable) _FigureUnder(said('books'), books),
        if (bank.isAvailable) _FigureUnder(said('difference'), Metric.from(row['difference'])),
        if (arose) _FigureUnder(said('arose'), Metric.from(row['arose'])),
        ..._whyMissing(context, [(said('bank'), bank), (said('books'), books)]),
      ],
    );
  }
}

/// The tax the books recorded, and how far that is from what approved rules give.
class _Tax extends StatelessWidget {
  const _Tax(this.answer, {required this.desk});

  final Json answer;
  final Desk desk;

  static const _recorded = ['charged', 'collected', 'recoverable', 'paid', 'outstanding'];

  /// Every figure missing for one reason, which is the reader's role or books that say nothing of tax:
  /// it is said once.
  static String? _shut(Strings strings, List<Figure> figures) {
    final reasons = {
      for (final Figure(:metric) in figures)
        const ['not_permitted', 'not_said_by_own_entries'].contains(metric.reason)
            ? metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'))
            : null,
    };

    return reasons.length == 1 ? reasons.single : null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.closing.tax.$key');
    final estimate = Metric.from(mapOf(answer['modelled'])['output_tax']);
    final recorded = [
      for (final key in _recorded) Figure(said(key), Metric.from(mapOf(answer['recorded'])[key])),
    ];
    final estimated = [
      Figure(said('estimate'), estimate),
      // A difference needs both sides, and says nothing where one of them is missing.
      if (estimate.isAvailable)
        Figure(
          said('difference'),
          Metric.from(mapOf(answer['difference'])['output_tax']),
          signed: true,
        ),
    ];
    final entity = mapOf(answer['legal_entity'])['id'];
    final shut = _shut(strings, recorded);
    final shutToo = _shut(strings, estimated);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (shut != null)
          Panel(title: said('title'), rows: [NothingYet(shut)])
        else
          FigureStrip(title: said('title'), figures: recorded, basis: true),
        if (shutToo == null)
          FigureStrip(figures: estimated)
        else if (shutToo != shut)
          Panel(title: said('estimate'), rows: [NothingYet(shutToo)]),
        if (entity != null && desk.auth.opens(LegalModule.taxPosition))
          LinkText(
            said('more'),
            onTap: () {
              desk.filters.legal.chooseEntity(idOf(entity));
              openPage<void>(context, LegalModule.taxPosition.screen(desk.auth, desk.filters));
            },
          ),
      ],
    );
  }
}

/// Each tax the documents of the period carry, by the rate it was recorded under.
class _WorkingPaper extends StatelessWidget {
  const _WorkingPaper(this.answer, {required this.desk, required this.one});

  final Json answer;
  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final lines = rowsOf(answer['lines']);
    final register = mapOrNull(answer['register']);
    final total = Metric.from(mapOf(answer['totals'])['tax_net']);
    String said(String key) => strings('legal.closing.paper.$key');

    if (answer['state'] != 'ok' || lines.isEmpty) {
      return Panel(
        title: said('title'),
        rows: [
          NothingYet(
            answer['state'] == 'ok'
                ? said('none')
                : inLanguage(strings, answer['reason'], answer['reason_ar']) ??
                      strings('metric.unavailable'),
          ),
        ],
      );
    }

    return Panel(
      title: said('title'),
      rows: [
        for (final line in lines)
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  isolated('${line['tax']}'),
                  style: theme.textTheme.titleMedium?.copyWith(fontSize: 15),
                ),
                end: MetricText(Metric.from(line['amount']), strong: true),
              ),
              ProseText(
                said(line['direction'] == 'collected' ? 'collected' : 'paidOn'),
                style: theme.textTheme.bodySmall,
              ),
              _FigureUnder(said('base'), Metric.from(line['base'])),
              if (line['recorded_rate'] case final rate?)
                FigureRow(
                  start: Text(said('rate'), style: theme.textTheme.bodySmall),
                  end: Text(isolated('$rate'), style: theme.textTheme.bodyMedium),
                ),
              FigureRow(
                start: Text(said('records'), style: theme.textTheme.bodySmall),
                end: Text(
                  isolated(formatsOf(context).count(line['postings'] as num?)),
                  style: theme.textTheme.bodyMedium,
                ),
              ),
            ],
          ),
        PanelRow(
          children: [
            FigureRow(
              start: Text(
                said('total'),
                style: theme.textTheme.titleMedium?.copyWith(fontSize: 15),
              ),
              end: MetricText(total, strong: true),
            ),
            ..._whyMissing(context, [(said('total'), total)]),
            if (answer['lines_agree_with_totals'] == false)
              SaidText((text: said('disagree'), tone: Urgency.danger)),
          ],
        ),
      ],
      foot: register != null && (desk.auth.user?.can('reports.view') ?? false)
          ? LinkText(
              said('register'),
              onTap: () => openReport(
                context,
                desk,
                '${register['report']}',
                company: idOf(one['company_id']),
                from: '${register['from']}',
                to: '${register['to']}',
              ),
            )
          : null,
    );
  }
}
