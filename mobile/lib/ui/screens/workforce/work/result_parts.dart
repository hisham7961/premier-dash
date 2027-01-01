/// The pieces of the page of a result: its answer with its drawing, whether it counts, what is not known, and what each
/// skill gave.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show FewRows, StateChip;
import '../../legal/paper_pieces.dart' show LinkText, QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../../../../models/compliance.dart' show Signal;
import '../../strategy/parts/said.dart' show sentenceOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../quality/quality_words.dart' show saidIn;
import '../quality/result_whole.dart' show resultValue;
import 'result_says.dart';
import 'work_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    workSay(strings, 'result.$key', args);

/// Its answer: the figure that leads, what it says besides, who made it and when, and one column of its tables drawn.
class ResultOpens extends StatelessWidget {
  const ResultOpens(
    this.result, {
    super.key,
    required this.leading,
    required this.lines,
    this.tap,
    this.grip,
  });

  final Json result;
  final Json? leading;
  final List<String> lines;
  final Tap? tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final leading = this.leading;
        final who = Somebody.from(result['who']);
        final drawn = DrawnColumn.of(result, leading);
        final number = workSay(strings, 'results.number', {
          'n': countOf(context, result['number']),
        });

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(
              isolated('${result['title'] ?? workSay(strings, 'pages.result')}'),
              style: context.type.titleMedium,
            ),
            if (leading != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(saidIn(strings, leading['label']) ?? '', style: quiet),
                  // It stands where its name begins, in both directions.
                  Align(alignment: AlignmentDirectional.centerStart, child: _LeadingValue(leading)),
                  Text(_aboutFigure(context, leading), style: quiet),
                ],
              ),
            for (final (at, line) in lines.indexed)
              ProseText(
                line,
                style: at == 0 && leading == null
                    ? context.type.titleLarge
                    : context.type.bodyMedium,
              ),
            if (who != null)
              InkWell(
                onTap: tap?.call(who.to),
                borderRadius: BorderRadius.circular(Corner.inner),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Row(
                    spacing: Space.three,
                    children: [
                      Semantics(
                        label: who.being(strings),
                        child: WhoFace(who, size: 44, isMarked: false),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(isolated(who.name(strings)), style: context.type.titleSmall),
                            if (together(strings, [who.title(strings), who.department(strings)])
                                case final does when does.isNotEmpty)
                              Text(does, style: quiet),
                            Text(
                              together(strings, [number, momentOf(context, result['at'])]),
                              style: quiet,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              )
            else
              Text(together(strings, [number, momentOf(context, result['at'])]), style: quiet),
            if (drawn != null) _Drawing(drawn),
            if (grip case final cut?) AboveGrip(cut),
          ],
        );
      },
    ),
  );
}

String _aboutFigure(BuildContext context, Json one, {bool withDay = true}) {
  final strings = Strings.of(context);

  return together(strings, [
    if (one['estimated'] == true) _t(strings, 'estimated'),
    if (mapOrNull(one['was']) case final was? when isKnownIn(was))
      // A value from before is of a day of its own.
      '${one['estimated'] == true ? amidLine(_t(strings, 'before')) : _t(strings, 'before')} ${resultValue(context, was)}'
          '${_aboutBefore(context, was)}',
    if (withDay)
      if (one['as_of'] case final day?)
        one['estimated'] == true || isKnownIn(mapOf(one['was']))
            ? amidLine('${_t(strings, 'asOf')} ${dayOf(context, day)}')
            : '${_t(strings, 'asOf')} ${dayOf(context, day)}',
    if (mapOrNull(one['said']) case final said?) inLanguage(strings, said['text'], said['text_ar']),
  ]);
}

/// That a value from before is an estimate, and of which day it is.
String _aboutBefore(BuildContext context, Json was) {
  final strings = Strings.of(context);
  final said = together(strings, [
    if (was['estimated'] == true) amidLine(_t(strings, 'estimated')),
    if (was['as_of'] case final day?) dayOf(context, day),
  ]);

  return said.isEmpty ? '' : ' ($said)';
}

/// An amount in the size of a lead, with its places as they came; whatever is no amount as its unit writes it.
class _LeadingValue extends StatelessWidget {
  const _LeadingValue(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final amount = Decimal.tryParse(one['value']);
    final style = FigureSize.high.style(context);
    if (amount == null || one['currency'] == null) {
      return Text(resultValue(context, one), style: style);
    }

    return Digits(
      amount,
      currency: '${one['currency']}',
      decimals: switch ('${one['value']}'.split('.')) {
        [_, final places] => places.length,
        _ => 0,
      },
      style: style,
      mayFold: true,
    );
  }
}

/// The days of a table as columns, or the five largest of its rows as bars.
class _Drawing extends StatelessWidget {
  const _Drawing(this.drawn);

  final DrawnColumn drawn;

  static const _most = 5;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final measure = Measure(currency: drawn.currency, decimals: drawn.places);
    final name = together(strings, [
      saidIn(strings, drawn.table['title']),
      saidIn(strings, drawn.column['label']),
    ]);
    final cut = drawn.rows.length > _most && !drawn.isTime;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!drawn.isTime)
          Text(
            cut
                ? together(strings, [
                    name,
                    _t(strings, 'largest', {
                      'n': countOf(context, _most),
                      'of': countOf(context, drawn.rows.length),
                    }),
                  ])
                : name,
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        InHue(
          hueOfMatter(drawn.column['key']),
          child: drawn.isTime
              ? Columns(
                  [
                    for (final (day, value) in drawn.rows)
                      Plot(
                        formatsOf(context).dateShort('$day'),
                        DrawnColumn.amount(value),
                        whole: formatsOf(context).date('$day'),
                        isEstimate: value['estimated'] == true,
                      ),
                  ],
                  says: name,
                  measure: measure,
                  high: 104,
                  // It shows something else than the figure over it, and so says its own name until it is asked.
                  waitsForFinger: true,
                  atRest: Text(
                    name,
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                )
              : Bars([
                  for (final (called, value) in drawn.rows.take(_most))
                    Bar(resultValue(context, called), DrawnColumn.amount(value)),
                ], measure: measure),
        ),
      ],
    );
  }
}

/// Whether it may be relied on: how it stands as a word, a disc for each check, and the ways on from it.
class ResultCounts extends StatelessWidget {
  const ResultCounts(this.result, {super.key, this.review, this.work, this.lesson, this.grip});

  final Json result;
  final VoidCallback? review;
  final VoidCallback? work;
  final VoidCallback? lesson;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final isFinal = result['is_final'] == true;
    final waits = result['state'] == 'in_review' && review != null;

    return Tile(
      rank: waits ? Rank.signal : Rank.usual,
      block: isFinal ? (hues) => hues.teal : null,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final name = Headline(_t(strings, 'counts'));
          final (_, sign) = stateLook(StateOf.result, result['state']);
          final checks = [
            for (final one in rowsOf(result['checks']))
              if (one['passed'] is bool) one['passed'] == true,
          ];
          final held = checks.where((one) => one).length;
          final says = _t(strings, 'held', {
            'n': countOf(context, held),
            'of': countOf(context, checks.length),
          });
          final why = sentenceOf(strings, result['why']);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip case final cut?) BesideGrip(cut, child: name) else name,
              Row(
                spacing: Space.two,
                children: [
                  UprightIcon(sign, size: 24, color: context.shades.text),
                  Expanded(
                    child: Text(
                      stateWord(strings, StateOf.result, result['state']),
                      style: context.type.headlineMedium,
                    ),
                  ),
                ],
              ),
              if (why != null) ProseText(why, style: context.type.bodyMedium),
              // The words of whoever refused it or sent it back.
              if ('${result['note'] ?? ''}'.trim() case final note when !isFinal && note.isNotEmpty)
                ProseText(note, style: context.type.titleMedium),
              if (!isFinal) ProseText(_t(strings, 'draft'), style: context.type.bodyMedium),
              if (result['is_of_a_former_aim'] == true)
                ProseText(_t(strings, 'former'), style: context.type.bodyMedium),
              if (checks.isNotEmpty)
                Semantics(
                  label: says,
                  excludeSemantics: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      Wrap(
                        spacing: Space.two,
                        runSpacing: Space.two,
                        children: [
                          for (final isHeld in checks)
                            Container(
                              width: 18,
                              height: 18,
                              decoration: BoxDecoration(
                                color: isHeld ? context.shades.text : null,
                                shape: BoxShape.circle,
                              ),
                              child: isHeld
                                  ? null
                                  : UprightIcon(Signs.close, size: 18, color: context.shades.text),
                            ),
                        ],
                      ),
                      Text(says, style: context.type.bodySmall),
                    ],
                  ),
                ),
              Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  if (review case final open?)
                    Act(
                      _t(strings, 'review'),
                      kind: waits ? ActKind.main : ActKind.usual,
                      onPressed: open,
                    ),
                  if (work case final open?) WordLink.on(_t(strings, 'toWork'), onPressed: open),
                  if (lesson case final open?)
                    WordLink.on(strings('workforce.academy.lessons.fromResult'), onPressed: open),
                ],
              ),
            ],
          );
        },
      ),
    );
  }
}

/// What nobody knows, each reason once over the names it holds for.
class ResultUntold extends StatelessWidget {
  const ResultUntold(this.untold, {super.key});

  final List<({String why, List<String> names, List<String> days})> untold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _t(strings, 'unknown'),
      children: [
        for (final one in untold)
          EntryRow(
            name: one.why,
            about: together(strings, [
              ...one.names,
              if (one.days.isNotEmpty)
                '${one.names.isEmpty ? _t(strings, 'asOf') : amidLine(_t(strings, 'asOf'))} ${[for (final day in one.days) dayOf(context, day)].join(strings.isArabic ? '، ' : ', ')}',
            ]),
          ),
      ],
    );
  }
}

/// What wants a word of its reader: what differs, what is urgent, what is advised, and what a model wrote.
class ResultSpeaks extends StatelessWidget {
  const ResultSpeaks(this.result, {super.key});

  final Json result;

  static bool _differs(Json one) => '${one['key']}'.startsWith('disagree');
  static bool speaks(Json one) => _differs(one) || one['severity'] == 'urgent';

  static bool has(Json result) =>
      rowsOf(result['findings']).any(speaks) ||
      rowsOf(result['advice']).isNotEmpty ||
      mapOrNull(result['words']) != null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final findings = rowsOf(result['findings']).where(speaks);
    final words = mapOrNull(result['words']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (title, differs) in const [('disagree', true), ('findings', false)])
          if (findings.where((one) => _differs(one) == differs).toList() case final many
              when many.isNotEmpty)
            Tile(
              title: _t(strings, title),
              block: (hues) => differs ? hues.amber : hues.coral,
              child: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [for (final one in many) _Finding(one)],
                ),
              ),
            ),
        if (rowsOf(result['advice']) case final advice when advice.isNotEmpty)
          Tile(
            title: _t(strings, 'advice'),
            about: _t(strings, 'adviceSays'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [for (final one in advice) ProseText(saidIn(strings, one['words']) ?? '')],
            ),
          ),
        if (words != null)
          Tile(
            title: _t(strings, 'words'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (inLanguage(
                      strings,
                      words['text'] ?? words['en'],
                      words['text_ar'] ?? words['ar'],
                    )
                    case final said?)
                  QuoteText(said),
                QuietLine(
                  _t(strings, 'wordsBy', {
                    'model': isolated('${words['model'] ?? ''}'),
                    'when': momentOf(context, words['at']),
                  }),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

class _Finding extends StatelessWidget {
  const _Finding(this.one, {this.isMarked = true});

  final Json one;
  final bool isMarked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 2,
      children: [
        if (isMarked) StateChip(severityOf(strings, one), Signal.none),
        ProseText(saidIn(strings, one['words']) ?? '', style: context.type.bodyMedium),
      ],
    );
  }
}

String severityOf(Strings strings, Json one) =>
    strings.or('workforce.work.result.severity.${one['severity']}', _t(strings, 'severity.other'));

/// What is only to be known, and what all of it rests on: each behind its count.
class ResultFolds extends StatelessWidget {
  const ResultFolds(this.result, {super.key});

  final Json result;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String within(String group, Object? key) =>
        strings.or('workforce.work.result.$group.$key', _t(strings, '$group.other'));
    final findings = [
      for (final one in rowsOf(result['findings']))
        if (!ResultSpeaks.speaks(one)) one,
    ];
    final weights = {for (final one in findings) severityOf(strings, one)};
    final sources = {
      for (final one in rowsOf(result['sources']))
        (
          inLanguage(strings, one['title'], one['title_ar']) ?? within('sourceKind', one['kind']),
          together(strings, [
            if (one['title'] != null) within('sourceKind', one['kind']),
            if (one['as_of'] case final day?)
              one['title'] == null
                  ? '${_t(strings, 'asOf')} ${dayOf(context, day)}'
                  : amidLine('${_t(strings, 'asOf')} ${dayOf(context, day)}'),
          ]),
        ),
    };
    final isOneKind =
        sources.length > 1 &&
        sources.first.$2.isNotEmpty &&
        sources.every((one) => one.$2 == sources.first.$2);
    final coverage = {
      for (final one in rowsOf(result['coverage']))
        _t(strings, 'coverageOf', {
          'covered': countOf(context, one['covered']),
          'of': countOf(context, one['of']),
          'what': within('what', one['what']),
        }),
    };
    // How much of it was read is seen without opening anything.
    final read = together(strings, [
      // More words follow it on the line.
      if (sources.isEmpty)
        coverage.isEmpty
            ? _t(strings, 'noSources')
            : _t(strings, 'noSources').replaceFirst(RegExp(r'\.$'), ''),
      if (coverage.isNotEmpty)
        '${sources.isEmpty ? amidLine(_t(strings, 'coverage')) : _t(strings, 'coverage')}: ${formatsOf(context).list(coverage.toList())}',
    ]);
    final assumptions = [
      for (final one in rowsOf(result['assumptions'])) saidIn(strings, one['words']) ?? '',
    ];
    Widget named(BuildContext context, String name, Iterable<Widget> said) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Semantics(header: true, child: Text(name, style: context.type.titleSmall)),
        ...said,
      ],
    );

    return RowPanel(
      children: [
        if (findings.isNotEmpty)
          FoldRow(
            name: _t(strings, 'findings'),
            figureText: countOf(context, findings.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                for (final weight in weights)
                  named(context, weight, [
                    for (final one in findings)
                      if (severityOf(strings, one) == weight) _Finding(one, isMarked: false),
                  ]),
              ],
            ),
          ),
        if (sources.isEmpty && assumptions.isEmpty)
          EntryRow(name: _t(strings, 'basis'), about: read)
        else
          FoldRow(
            name: _t(strings, 'basis'),
            about: read.isEmpty ? null : read,
            figureText: sources.isEmpty ? null : countOf(context, sources.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                if (sources.isNotEmpty)
                  named(context, _t(strings, 'sources'), [
                    // What all of them are, and of which day, is said once.
                    if (isOneKind) QuietLine(sources.first.$2),
                    FewRows([
                      for (final (name, about) in sources)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: Space.one),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              ProseText(isolated(name)),
                              if (about.isNotEmpty && !isOneKind) QuietLine(about),
                            ],
                          ),
                        ),
                    ], most: 6),
                  ]),
                if (assumptions.isNotEmpty)
                  named(context, _t(strings, 'assumptions'), assumptions.map(ProseText.new)),
              ],
            ),
          ),
      ],
    );
  }
}

/// What one skill gave: its figures with what they were before, then its tables, each behind how many rows it has.
class ResultPart extends StatelessWidget {
  const ResultPart(
    this.name,
    this.figures,
    this.tables, {
    super.key,
    required this.result,
    this.tap,
  });

  final String name;
  final List<Json> figures;
  final List<Json> tables;
  final Json result;
  final Tap? tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // The day all of them hold for, or all but a few, is said once. A figure of another day says its own.
    final days = [for (final one in figures) one['as_of']];
    int timesOf(Object? day) => days.where((one) => one == day).length;
    final day = days.length > 1 && !days.contains(null)
        ? days.where((one) => timesOf(one) * 2 > days.length).firstOrNull
        : null;

    return RowPanel(
      title: name,
      about: day == null ? null : '${_t(strings, 'asOf')} ${dayOf(context, day)}',
      children: [
        for (final one in figures)
          EntryRow(
            name: saidIn(strings, one['label']) ?? '',
            figureText: resultValue(context, one),
            under: switch (_aboutFigure(context, one, withDay: one['as_of'] != day)) {
              '' => null,
              final about => about,
            },
          ),
        for (final table in tables)
          if (rowsOf(table['columns']).isNotEmpty)
            FoldRow(
              name: saidIn(strings, table['title']) ?? '',
              figureText: countOf(context, rowsOf(table['rows']).length),
              within: (_) => _TableRows(table, result, tap: tap),
            ),
      ],
    );
  }
}

/// A table for a hand: each row by its first column with its first figure at the end and the others under it. A column
/// nobody knows a row of, for one reason, is named once with it, and one that only repeats a currency is left to the amounts.
class _TableRows extends StatelessWidget {
  const _TableRows(this.table, this.result, {this.tap});

  final Json table;
  final Json result;
  final Tap? tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final columns = rowsOf(table['columns']);
    final rows = rowsOf(table['rows']);
    bool isUntold(Json column) =>
        rows.length > 1 &&
        column['kind'] == 'figure' &&
        rows.every((row) => row[column['key']] is Map && !isKnownIn(row[column['key']])) &&
        {for (final row in rows) mapOf(row[column['key']])['unknown']}.length == 1;
    bool isCurrency(Json column) =>
        column['kind'] == 'text' &&
        rows.any((row) => row[column['key']] != null) &&
        rows.every(
          (row) =>
              row[column['key']] == null ||
              row.values.any(
                (one) => isKnownIn(one) && mapOf(one)['currency'] == row[column['key']],
              ),
        );
    final untold = <String, List<String>>{};
    for (final column in columns.skip(1).where(isUntold)) {
      final code = mapOf(rows.first[column['key']])['unknown'];
      final why = mapOf(
        rowsOf(result['unknown']).where((one) => one['key'] == code).firstOrNull?['why'],
      );
      (untold[inLanguage(strings, why['text'], why['text_ar']) ?? _t(strings, 'unknownValue')] ??=
              [])
          .add(saidIn(strings, column['label']) ?? '');
    }
    final told = [
      for (final column in columns.skip(1))
        if (!isUntold(column) && !isCurrency(column)) column,
    ];
    final figure = told.where((one) => one['kind'] == 'figure').firstOrNull;
    String cell(Json row, Json column) => together(strings, [
      resultValue(context, row[column['key']], kind: '${column['kind']}'),
      if (mapOrNull(row[column['key']])?['estimated'] == true) _t(strings, 'estimated'),
    ]);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final MapEntry(key: why, value: names) in untold.entries)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: QuietLine('${together(strings, names)}: $why'),
          ),
        if (figure != null)
          Text(saidIn(strings, figure['label']) ?? '', textAlign: TextAlign.end, style: quiet),
        FewRows([
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  NameAndFigure(
                    least: context.type.bodyMedium!.fontSize! * 6,
                    way: Directionality.of(context),
                    children: [
                      Text(cell(row, columns.first), style: context.type.titleSmall),
                      if (figure != null) Text(cell(row, figure), style: context.type.titleSmall),
                    ],
                  ),
                  if (together(strings, [
                        for (final column in told)
                          if (column['kind'] != 'link' && !identical(column, figure))
                            '${saidIn(strings, column['label']) ?? ''}: ${cell(row, column)}',
                      ])
                      case final besides when besides.isNotEmpty)
                    Text(besides, style: quiet),
                  for (final column in told)
                    if (column['kind'] == 'link')
                      if (tap?.call(row[column['key']] as String?) case final open?)
                        LinkText(_t(strings, 'open'), onTap: open),
                ],
              ),
            ),
        ], most: 6),
      ],
    );
  }
}
