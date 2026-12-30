/// The four ways a report on a group is read: line by line, against its parts, company by company,
/// and by the versions and the exchange rates it was worked out with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/market_pieces.dart' show openAndReturn;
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

// ─── Line by line ───

/// What the companies come to together, each line leading to what it was added up from. What the group comes to
/// stands still, and what it is made of is walked beside it, one side at a time.
class _Statement extends StatelessWidget {
  const _Statement(this.desk, this.report);

  final GroupDesk desk;
  final Json report;

  static bool _says(Metric? metric) =>
      metric != null && !(metric.isAvailable && (metric.decimal?.isZero ?? false));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = statementOf(strings, report);
    // A side nobody put anything on is no column.
    final sides = [
      for (final (at, side) in madeOf.indexed)
        if (rows.any((row) => at < row.made.length && _says(row.made[at]))) (at, side),
    ];
    // Where the companies are all there is, the group is what they come to.
    final shown = sides.length < 2 ? const <(int, String)>[] : sides;

    return Against(
      title: strings('consolidation.statement.title'),
      about: together(strings, [
        if (report['currency'] case final currency?) isolated('$currency'),
        strings('consolidation.statement.body'),
      ]),
      stands: strings('consolidation.statement.group'),
      others: [for (final (_, side) in shown) strings('consolidation.statement.$side')],
      lines: [
        for (final row in rows)
          AgainstLine(
            [if (row.code case final code?) isolateFigure(code), row.words].join('  '),
            stands: row.amount,
            others: [for (final (at, _) in shown) at < row.made.length ? row.made[at] : null],
            kind: switch (row.level) {
              RowLevel.heading => LineKind.head,
              RowLevel.line => LineKind.line,
              RowLevel.total => LineKind.sum,
            },
            onOpen: row.id == null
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
    final danger = context.shades.critical;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.agreement.$key', args);
    NewsMark state(Json of) => statusOf(strings, of['state']);
    // Where all of them agree it is said once, beside their name. Otherwise each says it for itself.
    bool agrees(Json one) => codeOf(one['state']) == 'agrees';
    NewsMark? ofAll(List<Json> all) =>
        all.isNotEmpty && all.every(agrees) ? state(all.first) : null;
    bool isLeft(Metric metric) => !(metric.decimal?.isZero ?? true);

    final (measures, balance) = (rowsOf(found['measures']), mapOf(found['balance']));
    final lines = mapOf(found['lines']);
    final (checked, off) = (countOf(lines['checked']), countOf(lines['off']));
    final unknown = [
      for (final one in [...measures, balance]) ...rowsOf(one['reasons']),
    ];
    final books = [
      for (final one in rowsOf(found['companies']))
        if (one['company'] != null) one,
    ];

    return Sides([
      Tile(
        title: word('title'),
        about: word('body'),
        beside: ofAll(measures),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in measures)
              FoldRow(
                name: said(strings, one['measure']),
                state: measures.every(agrees) ? null : state(one),
                // One that agrees needs no reading.
                isOpen: !agrees(one),
                within: (_) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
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
              ),
          ],
        ),
      ),
      Aside(
        Tile(
          title: word('balance.title'),
          about: word('balance.body'),
          beside: state(balance),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final key in const ['assets', 'liabilities', 'net_worth', 'difference'])
                if (Metric.from(balance[key]) case final metric)
                  AmountRow(
                    word('balance.$key'),
                    metric,
                    tone: key == 'difference' && isLeft(metric) ? danger : null,
                  ),
            ],
          ),
        ),
      ),
      if (unknown.isNotEmpty) Tile(title: word('unknown'), child: Reasons(desk, unknown)),
      Aside(
        Tile(
          title: word('lines.title'),
          beside: state(lines),
          child: ProseText(
            off > 0
                ? strings.plural('consolidation.agreement.lines.off', off, {
                    'all': isolated(formats.count(checked)),
                  })
                : strings.plural('consolidation.agreement.lines.agree', checked),
            style: context.type.bodyMedium,
          ),
        ),
      ),
      if (books.isNotEmpty)
        Tile(
          title: word('books.title'),
          about: word('books.body'),
          beside: ofAll(books),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in books)
                FoldRow(
                  name: companyIn(strings, one['company']),
                  state: books.every(agrees) ? null : state(one),
                  isOpen: !agrees(one) || rowsOf(one['moved_since']).isNotEmpty,
                  within: (_) => _book(strings, one, word),
                ),
            ],
          ),
        ),
    ]);
  }

  Widget _book(Strings strings, Json one, String Function(String) word) {
    final moved = rowsOf(one['moved_since']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AmountRow(word('outBy'), Metric.from(one['books_out_by'])),
        if (moved.isEmpty)
          Pairs([(word('moved'), word('notMoved'))])
        else ...[
          Headline(word('moved')),
          for (final measure in moved)
            AmountRow(said(strings, measure['measure']), Metric.from(measure['by']), signed: true),
        ],
      ],
    );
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

    return Sides([
      Tile(
        title: word('each'),
        about: coverage == null ? null : word('body'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in companies)
              if (one['company'] != null) _company(context, one),
          ],
        ),
      ),
      if (coverage != null)
        Aside(
          Tile(
            title: word('title'),
            child: Pairs([
              (
                word('companies'),
                '${number(companies.where((one) => one['counts'] == true).length)} '
                    '${word('ofCompanies', {'n': number(companies.length)})}',
              ),
              (
                word('placed'),
                '${number(accounts['placed'])} '
                    '${word(accounts['by'] == 'accounts' ? 'ofAccounts' : 'byTypes', {'n': number(accounts['count'])})}',
              ),
              (word('pairs'), number(coverage['pairs'])),
            ]),
          ),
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
    final facts = [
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
    ];

    return FoldRow(
      name: companyIn(strings, one['company']),
      about: one['left_out'] == null
          ? together(strings, [
              asCell(strings, one['method']),
              if (one['ownership'] case final share?) word('owned', {'share': percentIn(share)}),
            ])
          : null,
      // That a company is in it whole is the usual thing.
      state: counts && complete
          ? null
          : NewsMark(
              word(counts ? 'incomplete' : 'leftOut'),
              news: complete ? News.calm : News.watch,
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final fact in facts) ProseText(fact, style: context.type.bodySmall),
          if (reasons.isNotEmpty) Reasons(desk, reasons),
          for (final what in const ['not_placed', 'without_a_type', 'beside'])
            if (rowsOf(held?[what]) case final accounts when accounts.isNotEmpty)
              FoldRow(
                name: strings.plural('consolidation.coverage.$what', accounts.length),
                within: (_) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final account in accounts) _account(strings, account)],
                ),
              ),
        ],
      ),
    );
  }

  /// An account of a company with no place, and what stands on it.
  Widget _account(Strings strings, Json account) {
    final type = account['type'];
    String word(String key) => strings('consolidation.coverage.$key');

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

  /// As many rates as are read at once.
  static const _first = 12;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.basis.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));

    final (rests, rates) = (mapOf(report['rests_on']), rowsOf(report['rates']));

    return Sides([
      Tile(
        title: word('versions'),
        about: word('versionsBody'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final kind in GroupPart.governing)
              if (mapOrNull(rests[kind.governs]) case final paper)
                EntryRow(
                  name: strings('consolidation.tabs.${kind.name}'),
                  about: paper == null
                      ? word('noVersion')
                      : word('version', {
                          'version': isolated('${paper['version']}'),
                          'from': day(paper['effective_from']),
                          'name': named(paper['approved_by']),
                          'on': day(paper['approved_at']),
                        }),
                  goesOn: paper != null && desk.holdsAll,
                  onTap: paper == null || !desk.holdsAll
                      ? null
                      : () => openAndReturn(
                          context,
                          PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id'])),
                        ),
                ),
          ],
        ),
      ),
      Aside(
        Tile(
          title: word('rates'),
          about: rates.isEmpty ? null : word('ratesBody'),
          child: rates.isEmpty
              ? Blank(title: word('noRates'), room: Room.row)
              : ShortList([for (final rate in rates) _rate(context, rate, word)], first: _first),
        ),
      ),
      if (mapOrNull(rests['policy']) case final policy?) PolicyFacts(policy),
      if (report['digest'] case final digest?)
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6),
          child: Text.rich(
            TextSpan(
              text: '${word('digest')} ',
              children: [TextSpan(text: isolateFigure('$digest'))],
            ),
            style: context.type.bodySmall,
          ),
        ),
    ]);
  }

  Widget _rate(
    BuildContext context,
    Json rate,
    String Function(String key, [Map<String, Object?>? args]) word,
  ) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final isMissing = rate['rate'] == null;

    return EntryRow(
      name: word('pairOf', {'from': isolated('${rate['from']}'), 'to': isolated('${rate['to']}')}),
      about: [
        companyIn(strings, rate['company']),
        together(strings, [
          asCell(strings, rate['basis']),
          isolated(stretchOf(strings, rate['period'])),
        ]),
        if (olderRate(rate) case final on?)
          word(codeOf(rate['basis']) == 'monthly_average' ? 'beginsWith' : 'givenOn', {
            'on': isolated(formats.date(on)),
          }),
      ].join('  ·  '),
      state: isMissing
          ? NewsMark(
              word('missingOn', {'on': isolated(formats.date('${rate['missing_on']}'))}),
              news: News.critical,
            )
          : null,
      figureText: isMissing ? null : '${rate['rate']}',
    );
  }
}
