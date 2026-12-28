/// The four ways a report on a group is read: line by line, against its parts, company by company,
/// and by the versions and the exchange rates it was worked out with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart'
    show FactRow, FirstFew, Folded, RowTile, RowsCard, StateChip;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show FoldedPart, PanelRow;
import 'group_pieces.dart';
import 'line_screen.dart';
import 'paper_screen.dart';
import 'policy_body.dart';

enum ReportView { statement, agreement, companies, basis }

class ReportPart extends StatelessWidget {
  const ReportPart(this.desk, this.report, this.view, {super.key});

  final GroupDesk desk;
  final Json report;
  final ReportView view;

  @override
  Widget build(BuildContext context) => switch (view) {
    ReportView.statement => _Statement(desk, report),
    ReportView.agreement => _Agreement(desk, mapOf(report['reconciliation'])),
    ReportView.companies => _Companies(desk, report),
    ReportView.basis => _Basis(desk, report),
  };
}

Widget _stacked(List<Widget> parts) =>
    Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: Space.two, children: parts);

// ─── Line by line ───

/// What the companies come to together, each line leading to what it was added up from.
class _Statement extends StatelessWidget {
  const _Statement(this.desk, this.report);

  final GroupDesk desk;
  final Json report;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings('consolidation.statement.title'),
      note: strings('consolidation.statement.body'),
      rows: [
        for (final row in statementOf(strings, report))
          _StatementLine(
            row,
            onTap: row.id == null
                ? null
                : () => openAndReturn(
                    context,
                    GroupLineScreen(desk: desk, report: idOf(report['id']), line: row.id!),
                  ),
          ),
      ],
    );
  }
}

class _StatementLine extends StatelessWidget {
  const _StatementLine(this.row, {this.onTap});

  final StatementRow row;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    if (row.level == RowLevel.heading) {
      return Semantics(
        header: true,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
          child: Text(
            row.words,
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
      );
    }

    final total = row.level == RowLevel.total;
    final weight = total ? FontWeight.w500 : FontWeight.w500;

    return ColoredBox(
      color: total ? colors.subtle.withValues(alpha: 0.08) : Colors.transparent,
      child: PanelRow(
        onTap: onTap,
        children: [
          FigureRow(
            start: Text.rich(
              TextSpan(
                children: [
                  if (row.code case final code?)
                    TextSpan(
                      text: '${isolateFigure(code)}  ',
                      style: TextStyle(color: colors.muted),
                    ),
                  TextSpan(text: row.words),
                ],
              ),
              style: theme.textTheme.bodyMedium?.copyWith(color: colors.text, fontWeight: weight),
            ),
            end: MetricText(row.amount, strong: total),
          ),
          for (final (side, metric) in row.sides)
            AmountRow(strings('consolidation.statement.$side'), metric, small: true),
        ],
      ),
    );
  }
}

// ─── Against its parts ───

const _sides = [
  'companies',
  'translation',
  'eliminations',
  'adjustments',
  'consolidated',
  'difference',
];

/// Whether a report is what it says it is made of: the companies, what translating them did, what
/// was taken out and what the group entered against what is stated, what is owned against what is
/// owed, and each company's books against themselves. Whatever is left over is shown.
class _Agreement extends StatelessWidget {
  const _Agreement(this.desk, this.found);

  final GroupDesk desk;
  final Json found;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final danger = PremierColors.of(context).negative;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.agreement.$key', args);
    Widget state(Json of) => StateChip(said(strings, of['state']), signalOf(of['state']));
    bool isLeft(Metric metric) => !(metric.decimal?.isZero ?? true);

    final (measures, balance) = (rowsOf(found['measures']), mapOf(found['balance']));
    final lines = mapOf(found['lines']);
    final (checked, off) = (countOf(lines['checked']), countOf(lines['off']));
    final unknown = [
      for (final one in [...measures, balance]) ...rowsOf(one['reasons']),
    ];

    return _stacked([
      RowsCard(
        title: word('title'),
        note: word('body'),
        rows: [
          for (final one in measures)
            Folded(
              title: said(strings, one['measure']),
              subtitle: Align(alignment: AlignmentDirectional.centerStart, child: state(one)),
              // One that agrees needs no reading.
              open: codeOf(one['state']) != 'agrees',
              children: [
                for (final side in _sides)
                  if (Metric.from(one[side]) case final metric)
                    AmountRow(
                      word(side),
                      metric,
                      tone: side == 'difference' && isLeft(metric) ? danger : null,
                    ),
              ],
            ),
        ],
      ),
      FigureStrip(
        title: word('balance.title'),
        subtitle: word('balance.body'),
        figures: [
          for (final key in const ['assets', 'liabilities', 'net_worth', 'difference'])
            StripFigure(
              word('balance.$key'),
              Metric.from(balance[key]),
              tone: key == 'difference' ? danger : null,
              note: key == 'difference' ? said(strings, balance['state']) : null,
            ),
        ],
      ),
      if (unknown.isNotEmpty) SectionCard(title: word('unknown'), child: Reasons(desk, unknown)),
      SectionCard(
        title: word('lines.title'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            state(lines),
            ProseText(
              off > 0
                  ? strings.plural('consolidation.agreement.lines.off', off, {
                      'all': isolated(formats.count(checked)),
                    })
                  : strings.plural('consolidation.agreement.lines.agree', checked),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ],
        ),
      ),
      if (rowsOf(found['companies']).where((one) => one['company'] != null) case final books
          when books.isNotEmpty)
        RowsCard(
          title: word('books.title'),
          note: word('books.body'),
          rows: [
            for (final one in books)
              RowTile(
                title: companyIn(strings, one['company']),
                chips: [state(one)],
                children: [
                  AmountRow(word('outBy'), Metric.from(one['books_out_by'])),
                  if (rowsOf(one['moved_since']) case final moved when moved.isNotEmpty) ...[
                    Text(word('moved'), style: Theme.of(context).textTheme.bodySmall),
                    for (final measure in moved)
                      AmountRow(
                        said(strings, measure['measure']),
                        Metric.from(measure['by']),
                        signed: true,
                      ),
                  ] else
                    FactRow(word('moved'), value: word('notMoved')),
                ],
              ),
          ],
        ),
    ]);
  }
}

// ─── Company by company ───

/// Whose books are in a report and how much of each could be read: how it is taken in, when its
/// books were last read, which of its accounts have a place, and what is still open between it and
/// the others.
class _Companies extends StatelessWidget {
  const _Companies(this.desk, this.report);

  final GroupDesk desk;
  final Json report;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.coverage.$key', args);
    String number(Object? count) => isolated(formats.count(countOf(count)));

    final companies = rowsOf(report['companies']);
    final coverage = mapOrNull(report['coverage']);
    final accounts = mapOf(coverage?['accounts']);

    StripFigure figure(String key, Object? count, [String? note]) =>
        StripFigure(word(key), counted(count), kind: MetricKind.count, note: note);

    return _stacked([
      if (coverage != null)
        FigureStrip(
          title: word('title'),
          subtitle: word('body'),
          figures: [
            figure(
              'companies',
              companies.where((one) => one['counts'] == true).length,
              word('ofCompanies', {'n': number(companies.length)}),
            ),
            figure(
              'placed',
              accounts['placed'],
              word(accounts['by'] == 'accounts' ? 'ofAccounts' : 'byTypes', {
                'n': number(accounts['count']),
              }),
            ),
            figure('pairs', coverage['pairs']),
          ],
        ),
      RowsCard(
        title: word('each'),
        rows: [
          for (final one in companies)
            if (one['company'] != null) _company(context, one),
        ],
      ),
    ]);
  }

  Widget _company(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.coverage.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));

    final (counts, complete) = (one['counts'] == true, one['is_complete'] == true);
    final held = mapOrNull(one['accounts']);
    final from = one['counted_from'];
    final open = [
      for (final what in const ['verified', 'waiting', 'changed', 'left_in'])
        if (countOf(mapOf(one['dealings'])[what]) case final n when n > 0)
          word('dealings.$what', {'n': isolated(formats.count(n))}),
    ];
    final reasons = reasonsOf(one);

    return RowTile(
      title: companyIn(strings, one['company']),
      chips: [
        StateChip(
          word(
            counts
                ? complete
                      ? 'complete'
                      : 'incomplete'
                : 'leftOut',
          ),
          !complete
              ? Signal.warning
              : counts
              ? Signal.positive
              : Signal.none,
        ),
      ],
      lines: [
        if (one['left_out'] == null)
          together(strings, [
            asCell(strings, one['method']),
            if (one['ownership'] case final share?) word('owned', {'share': percentIn(share)}),
          ]),
        if (from != null && from != mapOf(report['period'])['from'])
          word('countedFrom', {'on': day(from)}),
        if (one['books_read_at'] case final read?)
          word('read', {
            'currency': isolated('${one['currency']}'),
            'on': isolated(formats.dateTime('$read')),
          }),
        if (one['year_end'] case final end?) word('yearEnd', {'on': day(end)}),
        if (held != null)
          strings.plural('consolidation.coverage.accounts', countOf(held['count']), {
            'placed': isolated(formats.count(countOf(held['placed']))),
          }),
        if (open.isNotEmpty) word('dealt', {'list': formats.list(open)}),
      ],
      children: [
        if (reasons.isNotEmpty) Reasons(desk, reasons),
        for (final what in const ['not_placed', 'without_a_type', 'beside'])
          if (rowsOf(held?[what]) case final accounts when accounts.isNotEmpty)
            FoldedPart(
              title: strings.plural('consolidation.coverage.$what', accounts.length),
              inset: 0,
              children: [for (final account in accounts) _Account(account)],
            ),
      ],
    );
  }
}

/// An account of a company with no place, and what stands on it.
class _Account extends StatelessWidget {
  const _Account(this.account);

  final Json account;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.coverage.$key');
    final type = account['type'];

    return AmountRow(
      accountIn(account),
      Metric.from(account['amount']),
      note: '${word('type')}: ${type == null ? word('noType') : said(strings, type)}',
    );
  }
}

// ─── What it was worked out with ───

/// The approved versions of its day, and every exchange rate it used.
class _Basis extends StatelessWidget {
  const _Basis(this.desk, this.report);

  final GroupDesk desk;
  final Json report;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.basis.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));

    final (rests, rates) = (mapOf(report['rests_on']), rowsOf(report['rates']));

    return _stacked([
      RowsCard(
        title: word('versions'),
        note: word('versionsBody'),
        rows: [
          for (final kind in GroupPart.governing)
            if (mapOrNull(rests[kind.governs]) case final paper)
              RowTile(
                title: strings('consolidation.tabs.${kind.name}'),
                lines: [
                  paper == null
                      ? word('noVersion')
                      : word('version', {
                          'version': isolated('${paper['version']}'),
                          'from': day(paper['effective_from']),
                          'name': named(paper['approved_by']),
                          'on': day(paper['approved_at']),
                        }),
                ],
                onTap: paper == null || !desk.holdsAll
                    ? null
                    : () => openAndReturn(
                        context,
                        PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id'])),
                      ),
              ),
        ],
      ),
      if (mapOrNull(rests['policy']) case final policy?) PolicyFacts(policy),
      FirstFew(
        count: rates.length,
        most: 12,
        builder: (context, shown, more) => RowsCard(
          title: word('rates'),
          note: word('ratesBody'),
          rows: [for (final rate in rates.take(shown)) _rate(context, rate, word)],
          foot: more,
          empty: word('noRates'),
        ),
      ),
      if (report['digest'] case final digest?)
        Text.rich(
          TextSpan(
            text: '${word('digest')} ',
            children: [TextSpan(text: isolateFigure('$digest'))],
          ),
          style: theme.textTheme.bodySmall,
        ),
    ]);
  }

  Widget _rate(
    BuildContext context,
    Json rate,
    String Function(String key, [Map<String, Object?>? args]) word,
  ) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;

    return RowTile(
      title: word('pairOf', {'from': isolated('${rate['from']}'), 'to': isolated('${rate['to']}')}),
      figure: rate['rate'] == null
          ? ProseText(
              word('missingOn', {'on': isolated(formatsOf(context).date('${rate['missing_on']}'))}),
              style: theme.bodyMedium?.copyWith(
                color: PremierColors.of(context).negative,
                fontWeight: FontWeight.w500,
              ),
            )
          : Text(rateIn(rate['rate']), style: theme.bodyLarge),
      lines: [
        companyIn(strings, rate['company']),
        together(strings, [
          asCell(strings, rate['basis']),
          isolated(stretchOf(strings, rate['period'])),
        ]),
        if (olderRate(rate) case final on?)
          word(codeOf(rate['basis']) == 'monthly_average' ? 'beginsWith' : 'givenOn', {
            'on': isolated(formatsOf(context).date(on)),
          }),
      ],
    );
  }
}
