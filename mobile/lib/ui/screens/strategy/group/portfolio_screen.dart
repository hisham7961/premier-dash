/// The companies somebody chose beside one another: how each stands, who each is, where they meet, and
/// what is missing before anybody can plan with one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show shareDownload;
import '../parts/compare.dart';
import '../parts/facts.dart' show kindOf;
import '../parts/said.dart';
import '../parts/statement.dart' show GapsNote;
import '../strategy_page.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';

class PortfolioScreen extends StatelessWidget {
  const PortfolioScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolio',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      GroupBody(
        auth: auth,
        filters: filters,
        subject: subject,
        current: 'portfolio',
        parts: (context, desk) => [
          _acts(context, desk),
          AsyncSection<Json>(
            load: desk.heard(desk.repository.overview),
            rows: 8,
            panel: true,
            builder: (context, answer) => _Beside(desk, answer),
          ),
          AsyncSection<Json>(
            load: desk.heard(desk.repository.ground),
            panel: true,
            builder: (context, answer) => _Ground(desk, answer),
          ),
        ],
      ),
    ],
  );

  Widget _acts(BuildContext context, GroupDesk desk) {
    final mayTake = const [
      'strategy.view_finance',
      'strategy.export',
      'reports.export',
    ].every(desk.can);
    final acts = [
      if (desk.mayKeepChoice) keepChoice(context, desk),
      if (mayTake)
        PageAct.asking(
          told(context, 'portfolio.file'),
          (page) => showSheet<void>(page, _FileSheet(desk)),
        ),
    ];

    return acts.isEmpty
        ? const SizedBox.shrink()
        : ActBar(first: acts.first, others: acts.sublist(1), firm: false);
  }
}

/// Asks what kind of file, has it made, and hands it to the phone's own sheet.
class _FileSheet extends StatelessWidget {
  const _FileSheet(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) => FormSheet(
    title: told(context, 'portfolio.fileTitle'),
    body: told(context, 'portfolio.fileBody'),
    action: told(context, 'portfolio.fileAct'),
    held: const {'format': 'xlsx'},
    asks: (_) => [
      FormAsk.choice('format', told(context, 'portfolio.format'), required: true, [
        for (final one in const ['xlsx', 'csv', 'pdf'])
          (one, told(context, 'portfolio.formats.$one'), null),
      ]),
    ],
    send: (answers) async {
      final name = told(context, 'pages.portfolio');
      final made = await desk.repository.export('${answers['format']}');
      final token = Uri.parse('${made['download_url'] ?? ''}').pathSegments.lastOrNull;
      if (token != null && token.isNotEmpty && context.mounted) {
        await shareDownload(
          context,
          desk.auth,
          '/exports/download/$token',
          '$name.${made['format']}',
        );
      }

      return true;
    },
  );
}

/// How each stands by what every part of the center says of it. A line is drawn for what it holds,
/// whichever part sent it, and one company's answer never stands in for another's.
class _Beside extends StatelessWidget {
  const _Beside(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final called = calledIn(context, answer.scope['companies']);
    final companies = rowsOf(data['companies']);
    final all = inOrder(rowsOf(data['lines']));
    // On a line nobody can answer every card would say so. It stands folded below the others.
    final lines = [
      for (final line in all)
        if (rowsOf(line['of']).any(isTold)) line,
    ];
    final unknown = [
      for (final line in all)
        if (!rowsOf(line['of']).any(isTold)) line,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        GroupPart(
          title: told(context, 'portfolio.beside'),
          children: [
            if (lines.isEmpty)
              NothingYet(told(context, 'lines.none'))
            else
              CompareCards(
                items: [
                  for (final one in companies)
                    Compared(
                      title: called(one['id']),
                      subtitle: one['is_planned'] == true ? told(context, 'lines.isPlanned') : null,
                      onTap: desk.into(context, '/strategy/knowledge', one['id']),
                      lines: [
                        for (final line in lines)
                          ComparedLine(
                            sentenceOf(strings, line['title']) ?? '',
                            value: _FactOfOne(desk, _of(line, one['id'])),
                          ),
                      ],
                      note: _notes(context, one),
                    ),
                ],
              ),
            if (unknown.isNotEmpty)
              Folded(
                title: told(context, 'lines.unknown'),
                children: [
                  for (final line in unknown)
                    RowTile(
                      title: sentenceOf(strings, line['title']) ?? '',
                      quiet: true,
                      lines: [
                        for (final of in rowsOf(line['of']))
                          '${called(of['company_id'])}: ${whyNot(context, of)}',
                      ],
                    ),
                ],
              ),
          ],
        ),
        GroupPart(
          title: told(context, 'lines.who'),
          children: [
            CompareCards(
              items: [
                for (final one in companies)
                  Compared(
                    title: called(one['id']),
                    subtitle: one['is_planned'] == true ? told(context, 'lines.isPlanned') : null,
                    onTap: desk.into(context, '/strategy/knowledge', one['id']),
                    lines: _who(context, one),
                  ),
              ],
            ),
          ],
        ),
        ..._lacking(context, companies, called),
      ],
    );
  }

  static Json _of(Json line, Object? company) =>
      rowsOf(line['of']).where((of) => of['company_id'] == company).firstOrNull ?? const {};

  /// What has to be known to read the card: that a part did not answer, or is kept from this reader.
  Widget? _notes(BuildContext context, Json one) {
    final called = calledIn(context, answer.scope['companies'])(one['id']);
    final failed = shareOf(one['parts_that_failed'])?.toInt() ?? 0;
    final notes = [
      ?sentenceOf(Strings.of(context), one['standing']),
      if (failed > 0) toldOf(context, 'lines.failed', failed, {'company': called}),
      if (one['withheld'] == true) told(context, 'lines.withheld', {'company': called}),
    ];

    return notes.isEmpty ? null : SaidLines(notes, isQuiet: true);
  }

  List<ComparedLine> _who(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (places, books) = (mapOrNull(one['places']), mapOrNull(one['books']));
    String? names(Object? rows, String? Function(Object? row) of) => switch (listOf(rows)) {
      [] => null,
      final some => formats.list([for (final row in some) ?of(row)]),
    };
    // Without a profile nobody can say that a company has no market, only that nothing is known of it.
    final isWhole = places?['is_known'] == true && listOf(places?['withheld']).isEmpty;
    final nothing = told(context, isWhole ? 'lines.noneWritten' : 'lines.notKnown');
    ComparedLine line(String key, String? words, String none) => ComparedLine(
      told(context, 'lines.$key'),
      value: ProseText(
        words ?? none,
        style: Theme.of(context).textTheme.bodyMedium
            ?.copyWith(color: words == null ? Theme.of(context).textTheme.bodySmall?.color : null),
      ),
    );

    return [
      line('countries', names(places?['countries'], (code) => countryName(strings, code)), nothing),
      line(
        'planned',
        names(places?['planned_countries'], (code) => countryName(strings, code)),
        nothing,
      ),
      line('activities', names(places?['activities'], (row) => nameOf(strings, row)), nothing),
      line('models', names(places?['models'], (row) => nameOf(strings, row)), nothing),
      line(
        'books',
        books == null
            ? null
            : sentenceOf(strings, books['why_not_read']) ??
                  sentenceOf(strings, books['why_not_added']) ??
                  (books['currency'] == null
                      ? null
                      : told(context, 'lines.booksIn', {
                          'currency': isolated('${books['currency']}'),
                        })),
        told(context, 'lines.notKnown'),
      ),
    ];
  }

  /// What is still missing before anybody can plan with one: open for a company that is only planned,
  /// folded for the others.
  List<Widget> _lacking(BuildContext context, List<Json> companies, Called called) {
    bool lacks(Json one) =>
        mapOf(one['planning'])['state'] != 'ready' &&
        listOf(mapOf(one['planning'])['gaps']).isNotEmpty;
    final planned = [
      for (final one in companies)
        if (one['is_planned'] == true) one,
    ];
    final others = [
      for (final one in companies)
        if (one['is_planned'] != true && lacks(one)) one,
    ];
    if (planned.isEmpty && others.isEmpty) return const [];

    Widget? fill(Json one) => switch (desk.into(context, '/strategy/onboarding', one['id'])) {
      final open? => LinkLine(told(context, 'planning.fill'), open),
      null => null,
    };
    String notTold(Json one) => told(
      context,
      // One whose profile could not be read is not one that has all it needs.
      mapOf(one['planning'])['state'] == 'ready' ? 'planning.ready' : 'lines.notKnown',
    );

    return [
      GroupPart(
        title: told(context, 'planning.title'),
        note: told(context, 'planning.note'),
        children: [
          for (final one in planned)
            SectionCard(
              title: called(one['id']),
              subtitle: told(context, 'lines.isPlanned'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: [
                  if (listOf(mapOf(one['planning'])['gaps']) case final gaps when gaps.isNotEmpty)
                    SaidLines(gaps)
                  else
                    ProseText(notTold(one)),
                  ?fill(one),
                ],
              ),
            ),
          for (final one in others)
            Folded(
              title: called(one['id']),
              children: [GapsNote(mapOf(one['planning'])['gaps']), ?fill(one)],
            ),
        ],
      ),
    ];
  }
}

/// Whether a line over several companies has anything about this one: a value, a figure, or one for each
/// of its books.
bool isTold(Json of) {
  final fact = mapOf(of['fact']);
  final figure = mapOf(fact['figure']);

  return fact['value'] != null ||
      Metric.from(figure['metric']).isAvailable ||
      Metric.from(figure['metric']).isRange ||
      listOf(figure['parts']).isNotEmpty;
}

/// What an owner asks for first. The other lines follow in the order the server sends them.
const _first = [
  'plans.health',
  'guard.incidents',
  'board.decisions',
  'group.capital',
  'chances.open',
  'plans.late',
  'presence.score',
];

List<Json> inOrder(List<Json> lines) {
  int place(Json line) {
    final at = _first.indexWhere('${line['key']}'.startsWith);

    return at < 0 ? _first.length : at;
  }

  return [
    for (var at = 0; at <= _first.length; at++)
      for (final line in lines)
        if (place(line) == at) line,
  ];
}

/// Why nothing is known of it, for this company and no other.
String whyNot(BuildContext context, Json of) {
  final strings = Strings.of(context);
  final fact = mapOf(of['fact']);
  final figure = mapOrNull(fact['figure']);

  return sentenceOf(strings, fact['why_none']) ??
      sentenceOf(strings, of['why_none']) ??
      (figure == null
          ? null
          : Metric.from(figure['metric']).refusalText(strings.isArabic, strings.or, '')) ??
      notKnown(context);
}

/// One fact about one company: its figure or value with the way into it, or why nothing is known.
class _FactOfOne extends StatelessWidget {
  const _FactOfOne(this.desk, this.of);

  final GroupDesk desk;

  /// `{company_id, fact, why_none}`.
  final Json of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    if (!isTold(of)) return ProseText(whyNot(context, of), style: small);

    final fact = mapOf(of['fact']);
    final figure = mapOf(fact['figure']);
    final parts = rowsOf(figure['parts']);
    final metric = Metric.from(figure['metric']);
    final value = fact['value'];
    final number = value == null ? null : Decimal.tryParse('$value');
    final share = shareOf(fact['coverage']);
    final strong = Theme.of(context).textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500);
    final open = desk.into(context, fact['link'], of['company_id']);

    final told_ = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 2,
      children: [
        // Books in two accounts are told one by one: there is no sum of them.
        if (parts.isNotEmpty)
          for (final part in parts) ...[
            Text(isolated('${part['name'] ?? ''}'), style: small),
            MetricText(
              Metric.from(part['metric']),
              kind: kindOf(figure, Metric.from(part['metric'])),
              strong: true,
            ),
          ]
        else if (value == null)
          MetricText(metric, kind: kindOf(figure, metric), strong: true)
        else if (number != null)
          Text('${pointsText(strings, value)}', style: strong)
        else
          Text(isolated('$value'), style: strong),
        if (fact['as_of'] case final String day)
          ProseText(
            told(context, 'lines.asOf', {'day': formatsOf(context).date(day)}),
            style: small,
          ),
        // What has to be known to read the figure, such as what is not in it.
        if (sentenceOf(strings, fact['why_none']) case final why?) ProseText(why, style: small),
        if (share != null && share < 100)
          ProseText(
            strings('strategy.parts.coverage.says', {'share': shareText(share)}),
            style: small,
          ),
      ],
    );

    return open == null
        ? told_
        : Semantics(
            link: true,
            child: InkWell(
              onTap: open,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 44),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: 4,
                  children: [
                    Flexible(child: told_),
                    const Icon(Signs.onward, size: 18),
                  ],
                ),
              ),
            ),
          );
  }
}

/// Where they meet. Each is a question somebody has to answer and no result. Whose profile says nothing is
/// always named, because an empty list would read as if they had nothing in common.
class _Ground extends StatelessWidget {
  const _Ground(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  static const _signals = {
    'chance': Signal.positive,
    'double': Signal.warning,
    'dependency': Signal.warning,
    'conflict': Signal.danger,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final called = calledIn(context, answer.scope['companies']);
    final findings = rowsOf(data['findings']);
    final notKnown = [
      for (final one in rowsOf(data['not_known']))
        '${called(one['company_id'])}: ${sentenceOf(strings, one['said']) ?? ''}',
    ];
    final groups = {
      for (final by in const ['country', 'activity', 'model'])
        by: rowsOf(mapOf(data['groups'])[by]),
    }..removeWhere((_, rows) => rows.isEmpty);
    final capital = desk.tap(context, '/strategy/portfolio/capital');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        RowsCard(
          title: told(context, 'portfolio.ground'),
          note: told(context, 'portfolio.groundNote'),
          empty: told(context, notKnown.isEmpty ? 'ground.none' : 'ground.noneAmongKnown'),
          rows: [
            for (final one in findings)
              RowTile(
                title: one['country'] != null
                    ? countryName(strings, one['country'])!
                    : nameOf(strings, one) == null
                    ? told(context, 'ground.reads.${one['reads_as']}')
                    : isolated(nameOf(strings, one)!),
                chips: [
                  StateChip(
                    told(context, 'ground.reads.${one['reads_as']}'),
                    _signals[one['reads_as']] ?? Signal.none,
                  ),
                ],
                lines: [
                  sentenceOf(strings, one['said']),
                  namesOf(context, listOf(one['company_ids']), called),
                ],
                children: [
                  if (const {'double', 'conflict'}.contains(one['reads_as']))
                    if (capital != null) LinkLine(told(context, 'ground.toCapital'), capital),
                ],
              ),
          ],
          foot: [
            if (notKnown.isNotEmpty) SaidLines(notKnown, title: told(context, 'ground.notKnown')),
            if (desk.writesFigures && findings.isNotEmpty)
              ProseText(
                told(context, 'phone.together'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
        ),
        if (groups.isNotEmpty)
          Folded(
            title: told(context, 'ground.groups'),
            children: [
              for (final MapEntry(key: by, value: rows) in groups.entries) ...[
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    told(context, 'ground.by.$by'),
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                ),
                for (final one in rows)
                  FactRow(
                    by == 'country'
                        ? countryName(strings, one['key']) ?? ''
                        : isolated(nameOf(strings, one) ?? ''),
                    value: namesOf(context, listOf(one['company_ids']), called),
                  ),
              ],
            ],
          ),
      ],
    );
  }
}
