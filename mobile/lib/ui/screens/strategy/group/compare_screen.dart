/// How several companies did over the same days, what each expects, where each sells, and what finished
/// reports of a group add up.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/formats.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/forecast.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/forecast.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'group_frame.dart';
import 'group_words.dart';

const _figures = ['ledger_revenue', 'net_profit', 'net_margin', 'cash', 'receivables', 'payables'];
const _spans = ['year', 'quarter', 'month', 'own'];

/// Whole months before this one. They have to be over for every company, so none of them holds today.
Map<String, String> wholeMonths(int count, DateTime now) => {
  'from': Formats.apiDate(DateTime(now.year, now.month - count)),
  'to': Formats.apiDate(DateTime(now.year, now.month, 0)),
};

class CompareScreen extends StatefulWidget {
  const CompareScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What a link asked for: `span`, `from`, `to`, `figure` and `months`.
  final Map<String, String> at;

  @override
  State<CompareScreen> createState() => _CompareScreenState();
}

class _CompareScreenState extends State<CompareScreen> {
  static final _day = RegExp(r'^\d{4}-\d{2}-\d{2}$');

  late String _span = _spans.contains(widget.at['span']) ? widget.at['span']! : 'year';
  late (String, String)? _own = switch ((widget.at['from'], widget.at['to'])) {
    (final from?, final to?) when _day.hasMatch(from) && _day.hasMatch(to) => (from, to),
    _ => null,
  };
  late String _figure = widget.at['figure'] == 'net_profit' ? 'net_profit' : 'ledger_revenue';
  late String _months = const ['6', '12'].contains(widget.at['months'])
      ? widget.at['months']!
      : '3';

  /// Twelve whole months are what the server takes by itself, by the clock of each company.
  Map<String, String> get _days => switch ((_span, _own)) {
    ('quarter', _) => wholeMonths(3, DateTime.now().toUtc()),
    ('month', _) => wholeMonths(1, DateTime.now().toUtc()),
    ('own', (final from, final to)) => {'from': from, 'to': to},
    _ => const {},
  };

  Future<void> _choose(String span) async {
    if (span != 'own') return setState(() => _span = span);

    final said = await showSheet<(String, String)>(
      context,
      FormSheet(
        title: told(context, 'compare.spans.own'),
        action: told(context, 'compare.show'),
        held: {'from': _own?.$1, 'to': _own?.$2},
        asks: (_) => [
          FormAsk.day('from', told(context, 'compare.from'), required: true),
          FormAsk.day('to', told(context, 'compare.to'), required: true),
        ],
        send: (answers) async => ('${answers['from']}', '${answers['to']}'),
      ),
    );
    if (said != null && mounted) {
      setState(() {
        _span = 'own';
        _own = said;
      });
    }
  }

  /// Days that are not over for every company are refused with a sentence, which is no failure of the page.
  Future<Json> Function() _orRefused(Future<Json> Function() ask) => () async {
    try {
      return await ask();
    } on ApiException catch (cause) {
      if (cause.status == 422) return {'refused': cause};
      rethrow;
    }
  };

  /// With what each earns with, out of its profile. The figures stand without it as well.
  Future<Json> _performance(GroupDesk desk) async {
    final (answer, ground) =
        await (
          desk.repository.performance(_days),
          desk.repository.ground().then<Json?>((it) => it, onError: (Object _) => null),
        ).wait.onError<ParallelWaitError<Object?, (AsyncError?, AsyncError?)>>(
          (cause, _) =>
              Error.throwWithStackTrace(cause.errors.$1!.error, cause.errors.$1!.stackTrace),
        );

    return {...answer, 'models': mapOf(mapOf(ground?['data'])['groups'])['model']};
  }

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioCompare',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      GroupBody(
        auth: widget.auth,
        filters: widget.filters,
        subject: subject,
        current: 'portfolioCompare',
        parts: (context, desk) => [
          _chosenBy(
            context,
            'compare.days',
            [for (final one in _spans) (one, told(context, 'compare.spans.$one'))],
            _span,
            _choose,
          ),
          // Named by its days: what was read for others is not drawn under these.
          AsyncSection<Json>(
            key: ValueKey('did $_days'),
            load: desk.heard(_orRefused(() => _performance(desk))),
            rows: 6,
            panel: true,
            builder: (context, answer) => switch (answer['refused']) {
              final ApiException cause => SectionCard(
                title: told(context, 'compare.did'),
                child: SaidLines(refusalsOf(Strings.of(context), cause)),
              ),
              _ => _Performance(desk, answer),
            },
          ),
          AsyncSection<Json>(
            key: ValueKey('regions $_days'),
            load: desk.heard(_orRefused(() => desk.repository.regions(_days))),
            panel: true,
            builder: (context, answer) => switch (answer['refused']) {
              // It is said once, where the days are read first.
              ApiException() => const SizedBox.shrink(),
              _ => _Regions(answer),
            },
          ),
          GroupPart(
            title: told(context, 'compare.ahead'),
            note: told(context, 'compare.aheadNote'),
            children: [
              _chosenBy(
                context,
                'compare.figure',
                [for (final one in _figures.take(2)) (one, told(context, 'compare.figures.$one'))],
                _figure,
                (one) => setState(() => _figure = one),
              ),
              _chosenBy(
                context,
                'compare.howFar',
                [
                  for (final one in const ['3', '6', '12'])
                    (one, toldOf(context, 'compare.months', int.parse(one))),
                ],
                _months,
                (one) => setState(() => _months = one),
              ),
              AsyncSection<Json>(
                key: ValueKey('ahead $_figure $_months'),
                load: desk.heard(() => desk.repository.ahead(figure: _figure, months: _months)),
                rows: 6,
                panel: true,
                builder: (context, answer) => _Ahead(answer),
              ),
            ],
          ),
          AsyncSection<Json>(
            load: desk.heard(desk.repository.reports),
            panel: true,
            builder: (context, answer) => _Reports(desk, answer),
          ),
        ],
      ),
    ],
  );

  Widget _chosenBy(
    BuildContext context,
    String name,
    List<(String, String)> choices,
    String value,
    ValueChanged<String> onChanged,
  ) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 4,
    children: [
      Text(told(context, name), style: Theme.of(context).textTheme.bodySmall),
      CenterTabs(tabs: choices, value: value, onChanged: onChanged),
    ],
  );
}

/// How each did over the same days, in the currency of its own books, with what it was before.
class _Performance extends StatefulWidget {
  const _Performance(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  @override
  State<_Performance> createState() => _PerformanceState();
}

class _PerformanceState extends State<_Performance> {
  String _model = '';

  @override
  Widget build(BuildContext context) {
    final rows = rowsOf(widget.answer['data']);
    final models = rowsOf(widget.answer['models']);
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final called = calledIn(context, widget.answer.scope['companies']);
    final only = models.where((one) => '${one['key']}' == _model).firstOrNull;
    final shown = [
      for (final row in rows)
        if (only == null || listOf(only['company_ids']).contains(row['company_id'])) row,
    ];
    final first = rows.where((row) => row['state'] == 'told').firstOrNull;
    String? days(Object? of) => switch (mapOf(of)) {
      {'from': final String from, 'to': final String to} => formats.range(from, to),
      _ => null,
    };

    return GroupPart(
      title: told(context, 'compare.did'),
      note: days(first?['days']),
      children: [
        if (models.isNotEmpty) ...[
          Text(told(context, 'compare.model'), style: Theme.of(context).textTheme.bodySmall),
          CenterTabs(
            tabs: [
              ('', told(context, 'compare.everyModel')),
              for (final one in models) ('${one['key']}', isolated(nameOf(strings, one) ?? '')),
            ],
            value: only == null ? '' : _model,
            onChanged: (one) => setState(() => _model = one),
          ),
        ],
        CompareCards(
          items: [
            for (final row in shown)
              Compared(
                title: called(row['company_id']),
                subtitle: _earnsWith(context, row, models),
                onTap: widget.desk.into(context, '/strategy/knowledge', row['company_id']),
                lines: row['state'] == 'told'
                    ? [for (final key in _figures) _line(context, row, key)]
                    : const [],
                note: SaidLines(_why(context, row), isQuiet: true),
              ),
          ],
        ),
        if (days(first?['before']) case final before?)
          ProseText(
            told(context, 'compare.beforeDays', {'days': before}),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
  }

  String? _earnsWith(BuildContext context, Json row, List<Json> models) {
    final names = [
      for (final one in models)
        if (listOf(one['company_ids']).contains(row['company_id']))
          isolated(nameOf(Strings.of(context), one) ?? ''),
    ];

    return names.isEmpty ? null : formatsOf(context).list(names);
  }

  Json _figureOf(Json row, String key) => mapOf(mapOf(row['figures'])[key]);

  ComparedLine _line(BuildContext context, Json row, String key) {
    final label = told(context, 'compare.figures.$key');
    if (key == 'net_margin') {
      return ComparedLine(
        label,
        value: MetricText(Metric.from(row['net_margin']), kind: MetricKind.percent, strong: true),
        note: told(context, 'compare.marginNote'),
      );
    }

    final small = Theme.of(context).textTheme.bodySmall;
    final of = _figureOf(row, key);
    final figure = mapOf(of['figure']);
    final parts = rowsOf(figure['parts']);
    final before = Metric.from(of['before']);
    final change = mapOf(of['change']);

    return ComparedLine(
      label,
      value: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: 2,
        children: [
          if (parts.isNotEmpty)
            for (final part in parts) ...[
              Text(isolated('${part['name'] ?? ''}'), style: small),
              MetricText(Metric.from(part['metric']), strong: true),
            ]
          else ...[
            MetricText(Metric.from(figure['metric']), strong: true),
            if (before.isAvailable)
              Wrap(
                spacing: 6,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  // Out of nothing there is no percentage, and the two amounts say it all.
                  if (Metric.from(change['percent']).isAvailable)
                    ChangeBadge(
                      Metric.from(change['percent']),
                      compact: true,
                      direction: change['direction'] as String?,
                      favourable: change['favourable'] as bool?,
                    ),
                  Text(told(context, 'compare.was'), style: small),
                  MetricText(before, style: small),
                ],
              ),
          ],
        ],
      ),
    );
  }

  /// Why something is missing or estimated is said once for a company, with the figures it is about.
  List<String> _why(BuildContext context, Json row) {
    final strings = Strings.of(context);
    if (row['state'] != 'told') return [sentenceOf(strings, row['said']) ?? notKnown(context)];

    final notes = figureNotes(
      [
        for (final key in _figures)
          if (key == 'net_margin')
            (told(context, 'compare.figures.$key'), Metric.from(row[key]))
          else
            for (final metric in _metricsOf(row, key))
              (told(context, 'compare.figures.$key'), metric),
      ],
      strings,
      basis: true,
    );

    return [
      for (final note in notes)
        note.all
            ? note.text
            : '${formatsOf(context).list(note.labels.toSet().toList())}: ${note.text}',
    ];
  }

  List<Metric> _metricsOf(Json row, String key) {
    final figure = mapOf(_figureOf(row, key)['figure']);
    final parts = rowsOf(figure['parts']);

    return parts.isEmpty
        ? [Metric.from(figure['metric'])]
        : [for (final part in parts) Metric.from(part['metric'])];
  }
}

/// Where each sold, book by book. Only the largest countries of a book are drawn, and it says of how many.
class _Regions extends StatelessWidget {
  const _Regions(this.answer);

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final called = calledIn(context, answer.scope['companies']);

    return GroupPart(
      title: told(context, 'compare.regions'),
      note: told(context, 'compare.regionsNote'),
      children: [
        for (final one in rowsOf(answer['data']))
          SectionCard(
            title: called(one['company_id']),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (one['state'] != 'told')
                  ProseText(sentenceOf(strings, one['said']) ?? notKnown(context)),
                for (final book in rowsOf(one['books'])) _book(context, book),
              ],
            ),
          ),
      ],
    );
  }

  Widget _book(BuildContext context, Json book) {
    final formats = formatsOf(context);
    final rows = rowsOf(book['rows']);
    final all = shareOf(book['countries_in_all']) ?? rows.length;
    final total = Metric.from(book['total']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        FigureRow(
          start: Text(isolated('${book['name'] ?? ''}')),
          end: MetricText(total, strong: true),
        ),
        SaidLines([
          for (final note in figureNotes([('', total)], Strings.of(context), basis: true))
            note.text,
        ], isQuiet: true),
        if (rows.isEmpty)
          ProseText(told(context, 'compare.noSales'))
        else
          for (final row in rows) _country(context, row, rows, total),
        if (all > rows.length)
          ProseText(
            told(context, 'compare.firstOf', {
              'n': formats.count(rows.length),
              'of': formats.count(all),
            }),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
  }

  Widget _country(BuildContext context, Json row, List<Json> rows, Metric total) {
    final strings = Strings.of(context);
    Metric sold(Json row) => Metric.from(mapOf(row['metrics'])['invoiced_revenue']);
    final (here, most) = (shareOf(sold(row).raw), shareOf(sold(rows.first).raw));

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          FigureRow(
            start: Text(
              isolated(
                countryName(strings, mapOf(row['keys'])['country']) ??
                    '${mapOf(row['labels'])['country'] ?? told(context, 'compare.noCountry')}',
              ),
            ),
            end: MetricText(sold(row)),
          ),
          // What was given back can be more than what was sold, and is no share of anything.
          if (sold(row).isAvailable && here != null && most != null && most > 0 && here >= 0)
            ExcludeSemantics(child: ProgressBar(percent: here / most * 100, height: 6)),
        ],
      ),
    );
  }
}

/// The months to come of each company by itself, carried on from its own past. One book, one chart.
class _Ahead extends StatelessWidget {
  const _Ahead(this.answer);

  final Json answer;

  /// How many months of the past stand beside those to come: enough to see a year come round again.
  static const _past = 18;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final called = calledIn(context, answer.scope['companies']);
    final data = mapOf(answer['data']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        for (final one in rowsOf(data['companies']))
          SectionCard(
            title: called(one['company_id']),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (one['until'] case final String day)
                  ProseText(
                    told(context, 'compare.until', {'day': formatsOf(context).date(day)}),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                SaidLines(one['why_not_added'], isQuiet: true),
                for (final line in rowsOf(one['lines'])) _line(context, line, data['title']),
                if (one['state'] != 'told')
                  ProseText(
                    sentenceOf(strings, one['said']) ??
                        Metric.from(one['metric'])
                            .refusalText(strings.isArabic, strings.or, notKnown(context)) ??
                        told(context, 'compare.notAhead'),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  Widget _line(BuildContext context, Json line, Object? title) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final outlook = mapOf(line['outlook']);
    final points = rowsOf(outlook['points']);
    final history = rowsOf(outlook['history']);
    final (places, last) = (line['decimals'] as int? ?? 2, points.lastOrNull);
    final projection = Projection.from({...mapOf(outlook['projection']), 'points': points});
    final doubted = mapOrNull(line['doubted']);
    final small = Theme.of(context).textTheme.bodySmall;
    String amount(Object? value) => amountTold(context, value, line['currency'], places: places);
    final why = [
      if (doubted != null)
        toldOf(context, 'compare.doubted', shareOf(doubted['count'])?.toInt() ?? 0, {
          'basis': inLanguage(strings, doubted['basis'], doubted['basis_ar']) ?? '',
        }),
      if (!projection.available) ?projection.reasonText(arabic),
      if (line['metric'] != null)
        ?Metric.from(line['metric']).refusalText(arabic, strings.or, notKnown(context)),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Text(switch (line['book']) {
          final String book when book.isNotEmpty => isolated(book),
          _ => sentenceOf(strings, title) ?? '',
        }, style: Theme.of(context).textTheme.titleSmall),
        if (last != null) ...[
          ProseText(
            told(
              context,
              last['lower'] == null || last['upper'] == null
                  ? 'compare.expect'
                  : 'compare.expectBetween',
              {
                'month': monthTold(context, last['bucket']),
                'amount': amount(last['value']),
                'low': amount(last['lower']),
                'high': amount(last['upper']),
              },
            ),
          ),
          ForecastChart(
            forecast: Forecast(
              history: [
                for (final point in history.skip(
                  history.length > _past ? history.length - _past : 0,
                ))
                  ForecastHistoryPoint.from(point),
              ],
              projection: projection,
              grain: '${outlook['grain'] ?? 'month'}',
              currency: line['currency'] as String?,
              currencyDecimals: places,
            ),
          ),
          Text(isolated('${line['currency'] ?? ''}'), style: small),
        ],
        SaidLines(why, isQuiet: true),
        if (projection.available)
          Folded(
            bare: true,
            title: told(context, 'phone.method'),
            children: [
              SaidLines([
                projection.methodName(arabic),
                projection.methodologyText(arabic),
                projection.intervalText(arabic),
                projection.caveatText(arabic),
              ], isQuiet: true),
            ],
          ),
      ],
    );
  }
}

/// What companies come to together, out of finished reports of a group and out of nothing else. Whether one
/// is a consolidation by the accounting standard or books laid together for management stands by its name.
class _Reports extends StatelessWidget {
  const _Reports(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final reports = rowsOf(data['reports']);
    final groups = desk.tap(context, '/finance/consolidation');

    return GroupPart(
      title: told(context, 'compare.reports'),
      children: [
        if (data['state'] == 'not_permitted')
          NothingYet(_said(strings, data['needs']) ?? notKnown(context))
        else ...[
          SaidLines(data['said']),
          if (reports.isEmpty && groups != null)
            LinkLine(told(context, 'reports.toGroups'), groups),
          for (final one in reports) _report(context, one),
        ],
      ],
    );
  }

  /// A word of the books: `{code, en, ar}`.
  static String? _said(Strings strings, Object? word) => switch (word) {
    {'text': final Object _} => sentenceOf(strings, word),
    {'en': final Object? en} => inLanguage(strings, en, word['ar']),
    _ => null,
  };

  Widget _report(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final called = calledIn(context, answer.scope['companies']);
    final (period, group) = (mapOf(one['period']), mapOf(one['group']));
    final open = desk.tap(context, '/finance/consolidation/${group['id']}/reports/${one['id']}');
    final totals = rowsOf(one['totals']);

    return RowsCard(
      title: isolated(nameOf(strings, group) ?? ''),
      note: formats.range('${period['from']}', '${period['to']}'),
      head: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StateChip(
            _said(strings, one['kind']) ?? '',
            mapOf(one['kind'])['code'] == 'formal' ? Signal.info : Signal.none,
          ),
        ),
        SaidLines(one['said']),
        for (final (key, name) in const [
          ('company_ids', 'holds'),
          ('in_part_ids', 'inPart'),
          ('not_in_it_ids', 'notInIt'),
        ])
          if (listOf(one[key]) case final ids when ids.isNotEmpty)
            FactRow(told(context, 'reports.$name'), value: namesOf(context, ids, called)),
        FactRow(
          told(context, 'reports.finished'),
          value: one['finished_at'] == null
              ? notKnown(context)
              : formats.date(one['finished_at'] as String?),
        ),
      ],
      rows: [
        for (final row in totals)
          RowTile(
            title: _said(strings, row['what']) ?? '',
            figure: MetricText(Metric.from(row['all']), strong: true),
            children: [
              for (final part in const ['companies', 'eliminations', 'adjustments'])
                FactRow(told(context, 'reports.$part'), child: MetricText(Metric.from(row[part]))),
              SaidLines([
                for (final note in figureNotes(
                  [
                    for (final part in const ['all', 'companies', 'eliminations', 'adjustments'])
                      (told(context, 'reports.$part'), Metric.from(row[part])),
                  ],
                  strings,
                  basis: true,
                ))
                  note.all ? note.text : '${formats.list(note.labels)}: ${note.text}',
              ], isQuiet: true),
            ],
          ),
      ],
      foot: [
        for (final MapEntry(key: what, :value) in mapOf(one['owners']).entries)
          FactRow(
            told(context, 'reports.outside.$what'),
            child: MetricText(Metric.from(mapOf(value)['outside'])),
          ),
        SaidLines([
          if (one['is_complete'] != true) told(context, 'reports.incomplete'),
          if (one['is_reconciled'] != true) told(context, 'reports.unreconciled'),
        ], isQuiet: true),
        if (open != null) LinkLine(told(context, 'reports.open'), open),
      ],
    );
  }
}
