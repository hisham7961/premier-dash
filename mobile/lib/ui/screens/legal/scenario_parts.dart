/// What a scenario's page is made of: rows of figures, the duties the rules would ask for, what it
/// would cost and when, what missing a duty could cost, and what moves with a figure.
///
/// Nothing here has happened. The page says so once at its head, and nothing on it can be filed,
/// paid or written into a company's record.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/tokens.dart' show Space;
import '../../kit/kit.dart' show Gripping;
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'expansion_words.dart' show dayOf;
import 'legal_rates.dart' show percentOf;
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn, termsInWords;
import 'scenario_tables.dart';
import 'scenario_words.dart';

// ─── Rows of figures ───

class CellView extends StatelessWidget {
  const CellView(this.cell, {super.key, this.strong = false});

  final Cell cell;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.bodyLarge
        ?.copyWith(fontWeight: strong ? FontWeight.w500 : FontWeight.w400);

    return switch (cell) {
      FigureCell(:final metric, :final kind, :final signed) => MetricText(
        metric,
        kind: kind,
        // A nought has not moved, so it takes no sign.
        signed: signed && !(metric.decimal?.isZero ?? true),
        style: style,
      ),
      AnswerCell(:final words, :final tone) => StatusChip(words, tone: tone.of(context)),
      WordsCell(:final words) => Text(words, style: style),
    };
  }
}

class _Row extends StatelessWidget {
  const _Row(this.row, {this.isPair = false});

  final ScenarioRow row;

  /// Its two figures stand under names that are said once over the list.
  final bool isPair;

  /// What is today is what would be: one word in the place of the change, and the figure once.
  bool get _stays => switch ((row.beside, row.lines)) {
    (
      FigureCell(metric: final change, signed: true),
      [(_, FigureCell(metric: final today)), (_, FigureCell(metric: final then))],
    ) =>
      isPair && (change.decimal?.isZero ?? false) && today.raw == then.raw,
    _ => false,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stays = _stays;
    final theme = Theme.of(context);
    final name = Text(
      written(row.what),
      style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
    );

    return PanelRow(
      children: [
        switch (row.beside) {
          // At its end even where the name takes two lines: at the start stands what is today.
          final cell? when isPair && Gripping.isFor(context) => Row(
            spacing: Space.three,
            children: [
              Expanded(child: name),
              if (stays)
                Text(strings('whatIf.stays'), style: theme.textTheme.bodySmall)
              else
                CellView(cell, strong: true),
            ],
          ),
          final cell? => FigureRow(start: name, end: CellView(cell, strong: true)),
          null => name,
        },
        for (final line in row.under)
          if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
        if (isPair)
          _Halves([
            for (final (label, cell) in row.lines.take(stays ? 1 : 2))
              // Whoever hears the row is told which of the two it is.
              MergeSemantics(
                child: Semantics(label: label, child: CellView(cell)),
              ),
          ])
        else
          for (final (label, cell) in row.lines)
            FigureRow(
              start: Text(label, style: theme.textTheme.bodyMedium),
              end: CellView(cell),
            ),
      ],
    );
  }
}

/// Two beside each other, each at its side of the row: what is, and what would be.
class _Halves extends StatelessWidget {
  const _Halves(this.two);

  final List<Widget> two;

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.four,
    children: [
      for (final (at, one) in two.indexed)
        Expanded(
          child: Align(
            alignment: at == 0 ? AlignmentDirectional.centerStart : AlignmentDirectional.centerEnd,
            child: one,
          ),
        ),
    ],
  );
}

/// Rows under one name, and beneath them why a figure is missing, once for all the rows it is
/// missing from.
class ScenarioPanel extends StatelessWidget {
  const ScenarioPanel(this.reading, this.table, {super.key, this.said, this.empty, this.more});

  final Reading reading;
  final ScenarioTable table;

  /// The reason the page has given above, which is not given again.
  final String? said;

  /// What a table without rows says for itself.
  final String? empty;
  final Widget? more;

  /// The names of the two figures under each of several rows, where they are the same two in every one.
  static List<String>? _sharedNames(List<ScenarioRow> rows) {
    final pairs = [
      for (final row in rows)
        if (row.lines.isNotEmpty) row.lines,
    ];
    if (pairs.length < 2 || pairs.any((lines) => lines.length != 2)) return null;
    if (pairs.any((lines) => lines.any((line) => line.$2 is! FigureCell))) return null;
    final names = [for (final line in pairs.first) line.$1];

    return pairs.every((lines) => lines[0].$1 == names[0] && lines[1].$1 == names[1])
        ? names
        : null;
  }

  @override
  Widget build(BuildContext context) {
    final small = Theme.of(context).textTheme.bodySmall;
    final rows = [...table.rows, ?table.total];
    // Rows that hold nothing but that their figure is missing are named together, and not one under another.
    final silent = [
      for (final row in rows)
        if (row.beside != null && row.missing != null && row.under.isEmpty && row.lines.isEmpty)
          row,
    ];
    final isTold = silent.length > 1;
    final why = whyMissing(reading, rows, said: {?said, ...table.said});
    final notes = [
      if (isTold)
        if ([
              for (final row in silent)
                if (!why.any((note) => note.contains(named(row.what)))) named(row.what),
            ]
            case final names when names.isNotEmpty)
          reading.strings('legal.scenario.notKnownOf', {'lines': reading.formats.list(names)}),
      ...why,
      ...table.notes.nonNulls,
    ];

    final names = _sharedNames(rows);

    return Panel(
      title: table.title,
      note: table.heading,
      rows: [
        if (names != null)
          PanelRow(
            children: [
              ExcludeSemantics(
                child: _Halves([for (final name in names) Text(name, style: small)]),
              ),
            ],
          ),
        for (final row in rows)
          if (!isTold || !silent.contains(row))
            _Row(row, isPair: names != null && row.lines.length == 2),
        if (rows.isEmpty && empty != null)
          PanelRow(children: [ProseText(empty!, style: Theme.of(context).textTheme.bodyMedium)]),
      ],
      foot: notes.isEmpty && more == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                for (final note in notes) ProseText(note, style: small),
                ?more,
              ],
            ),
    );
  }
}

/// A list for whoever asks, behind a line that says how many it holds.
Widget? closedList(BuildContext context, String title, List<String> items) => items.isEmpty
    ? null
    : FoldedPart(
        title: title,
        inset: 0,
        children: [
          for (final item in items)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: ProseText(item, style: Theme.of(context).textTheme.bodyMedium),
            ),
        ],
      );

/// A choice or a change as its two sides, and behind them the duties that apply either way.
///
/// Several that have one and the same answer on both sides, as where neither is settled yet, tell the two
/// apart by nothing: they stand together behind that answer and how many they are, under those that differ.
class WhatDiffers extends StatelessWidget {
  const WhatDiffers(this.reading, this.difference, {super.key});

  final Reading reading;
  final Difference difference;

  static String? _onBothSides(ScenarioRow row) => switch (row.lines) {
    [(_, AnswerCell(words: final one)), (_, AnswerCell(words: final other))] when one == other =>
      one,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = reading.strings;
    final ScenarioTable(:title, :rows, :heading, :total, :notes, :said) = difference.table;
    final same = difference.same;
    final found = [
      for (final row in rows)
        if (_onBothSides(row) != null) row,
    ];
    final alike = found.length > 1 ? found : const <ScenarioRow>[];
    final either = closedList(
      context,
      strings.plural('legal.scenario.differs.same', same.length),
      same,
    );

    return ScenarioPanel(
      reading,
      ScenarioTable(
        title,
        [
          for (final row in rows)
            if (!alike.contains(row)) row,
        ],
        heading: heading,
        total: total,
        notes: notes,
        said: said,
      ),
      empty: alike.isEmpty ? strings('legal.scenario.differs.nothing') : null,
      more: alike.isEmpty
          ? either
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                FoldedPart(
                  title: countsOf(strings, [for (final row in alike) ?_onBothSides(row)]),
                  inset: 0,
                  children: [
                    for (final row in alike) _Row(ScenarioRow(row.what, under: row.under)),
                  ],
                ),
                ?either,
              ],
            ),
    );
  }
}

// ─── What the rules would ask for ───

/// Each duty that would fall on what was supposed or may and, closed, what would not apply.
class DutiesAsked extends StatelessWidget {
  const DutiesAsked(this.reading, {super.key, required this.asked, required this.ruledOut});

  final Reading reading;
  final List<Json> asked;
  final List<Json> ruledOut;

  @override
  Widget build(BuildContext context) {
    final Reading(:strings) = reading;
    final whereIs = reading.whereOf(asked);
    final issuers = issuersOf(reading, asked);
    final subjects = mapOf(mapOf(reading.catalogue['meta'])['categories']);
    String? subjectOf(Json entry) {
      final subject = mapOf(subjects['${entry['category']}']);

      return inLanguage(strings, subject['en'], subject['ar']);
    }

    return ScenarioPanel(
      reading,
      ScenarioTable(
        strings('legal.scenario.duties'),
        [
          for (final entry in asked)
            ScenarioRow(
              reading.titleOf(entry),
              // The title says it of the rest.
              beside: entry['applies'] == 'yes' ? null : appliesCell(strings, entry['applies']),
              under: [
                together(strings, [subjectOf(entry), whereIs(entry)]),
                ...termsOf(reading, entry),
                ?issuers.of(entry),
              ],
            ),
        ],
        // What is said of a limit stands beside its figures.
        notes: {
          for (final entry in asked)
            if (!isALimitHere(entry)) reading.words(entry, 'note'),
          issuers.ofAll,
        }.toList(),
      ),
      more: closedList(context, strings.plural('legal.scenario.ruledOut', ruledOut.length), [
        for (final entry in ruledOut) named(reading.titleOf(entry)),
      ]),
    );
  }
}

/// What nobody has written a rule for. A sentence and not a row: a row beside the duties would read
/// as one more of them, and leaving it out as nothing being asked.
class NoRuleSays extends StatelessWidget {
  const NoRuleSays(this.silences, {super.key});

  final Set<String> silences;

  @override
  Widget build(BuildContext context) => Panel(
    title: Strings.of(context)('legal.scenario.noRule'),
    rows: [
      for (final silence in silences)
        PanelRow(children: [ProseText(silence, style: Theme.of(context).textTheme.bodyMedium)]),
    ],
  );
}

// ─── What it would cost, and when ───

/// What it would take out of the bank and when, with each cost's own parts, who stated it and where
/// it was read.
///
/// A charge the page has worked out above comes back here only with its day. Without one, a
/// sentence says why there is none. A cost nobody has stated or looked up is named and not drawn: a
/// row of "not available" beside real amounts reads as a small one.
class CostsAndDates extends StatelessWidget {
  const CostsAndDates(this.reading, {super.key, this.onCashFlow});

  final Reading reading;

  /// Opens the payments that have a day beside the company's own.
  final VoidCallback? onCashFlow;

  static bool _isACost(Json one) => '${one['key']}'.startsWith('cost:');

  /// What only the author can say, because nobody looks up what it costs.
  static bool _isAskedOfTheAuthor(Json one) =>
      const {'cost:licence_fee', 'cost:licence_renewal', 'cost:entry_cost'}.contains(one['key']);

  static Metric _amountOf(Json one) => Metric.from(one['amount']);

  @override
  Widget build(BuildContext context) {
    final Reading(:strings, :formats) = reading;
    final payments = reading.rows('outflows');
    List<String> lacking(String reason, {bool? ofTheAuthor}) => {
      for (final one in payments)
        if (_amountOf(one).reason == reason &&
            (ofTheAuthor == null || _isAskedOfTheAuthor(one) == ofTheAuthor))
          ?reading.words(one, 'label'),
    }.toList();
    final known = [
      for (final one in payments)
        if (!const ['not_yet_measured', 'not_permitted'].contains(_amountOf(one).reason)) one,
    ];
    final drawn = [
      for (final one in known)
        if (one['on'] != null || _isACost(one)) one,
    ];
    final whereIs = reading.whereOf(drawn);
    final dated = drawn.any((one) => one['on'] != null);
    final unread = lacking('not_yet_measured', ofTheAuthor: false);
    final unsaid = lacking('not_yet_measured', ofTheAuthor: true);
    final notes = [
      ...sayOnce(strings, [
        for (final one in known)
          if (one['on'] == null)
            (reading.words(one, 'label') ?? '', reading.words(one, 'why_undated')),
      ]),
      if (unread.isNotEmpty) strings('legal.scenario.costsUnread', {'costs': formats.list(unread)}),
      if (unsaid.isNotEmpty) strings('legal.scenario.costsUnsaid', {'costs': formats.list(unsaid)}),
      if (lacking('not_permitted').isNotEmpty) strings('legal.expansion.costsWithheld'),
    ];

    return ScenarioPanel(
      reading,
      ScenarioTable(strings('legal.scenario.costs'), [
        for (final one in drawn)
          ScenarioRow(
            reading.words(one, 'label') ?? '',
            beside: FigureCell(_amountOf(one)),
            under: [
              together(strings, [
                whereIs(one),
                if (one['on'] != null)
                  paidOn(strings, one)
                else if (dated)
                  strings('legal.scenario.noDate'),
              ]),
              ..._statedIn(strings, one),
            ],
          ),
      ], notes: notes),
      more: onCashFlow != null && drawn.any((one) => one['on'] != null && isKnown(_amountOf(one)))
          ? LinkText(strings('legal.scenario.onCashFlow'), onTap: onCashFlow!)
          : null,
    );
  }

  /// Who stated a cost: the author, an approved rule, or somebody who looked it up, with its parts and
  /// where they read it. What was looked up stands beside an amount the author put in its place.
  List<String> _statedIn(Strings strings, Json one) {
    if (!_isACost(one)) return const [];

    final item = rowsOf(mapOf(reading.answer['costs'])['items'])
        .where(
          (cost) =>
              'cost:${cost['dimension']}' == one['key'] &&
              cost['jurisdiction_id'] == one['jurisdiction_id'],
        )
        .firstOrNull;

    return switch (item) {
      null => const [],
      {'stated_by': 'rule'} => [
        strings('legal.scenario.costOf.rule', {
          'rule': named(reading.titleOf(mapOf(item['rule']))),
        }),
      ],
      {'stated_by': 'author'} => [
        strings('legal.scenario.costOf.author'),
        if (item['found'] case final found?)
          strings('legal.scenario.costOf.found', {
            'amount': amountIn(strings, found),
            'date': dayOf(strings, item['found_as_of']),
          }),
      ],
      _ => [
        for (final part in rowsOf(item['components']))
          '${named(reading.words(part, 'label'))}: ${amountIn(strings, part['native_figure'])}',
        if (item['as_of'] != null) readOn(strings, item),
        if (item['needs_expert_verification'] == true) strings('legal.expansion.unchecked'),
      ],
    };
  }
}

/// The day something is paid, or the first of its days and how often it comes back.
String paidOn(Strings strings, Json one) {
  final day = dayOf(strings, one['on']);
  final every = one['every'];
  return every == null ? day : strings('legal.scenario.paidFrom.$every', {'date': day});
}

/// "Read on 12 Nov 2026 in Example fee schedule, page 14".
String readOn(Strings strings, Json one) => strings(
  one['source_locator'] == null ? 'legal.expansion.source.read' : 'legal.scenario.readIn',
  {'date': dayOf(strings, one['as_of']), 'where': named(one['source_locator'])},
);

// ─── What could go wrong ───

/// What missing the duties above could cost. Nothing here has happened, so no likelihood is drawn
/// and no penalty is one that somebody has imposed.
class WhatCouldGoWrong extends StatelessWidget {
  const WhatCouldGoWrong(this.reading, {super.key});

  final Reading reading;

  static Metric _penaltyOf(Json risk) => Metric.from(risk['potential_penalty']);

  static bool _isPriced(Json risk) => _penaltyOf(risk).isAvailable || _penaltyOf(risk).isRange;

  @override
  Widget build(BuildContext context) {
    final Reading(:strings) = reading;
    final risks = reading.rows('risks');
    final theme = Theme.of(context);
    final whereIs = reading.whereOf(risks);
    final general = _terms(rowsOf(reading.answer['penalties_naming_no_duty']));

    return Panel(
      title: strings('legal.scenario.risks'),
      note: strings('legal.scenario.risksNote'),
      rows: [
        for (final risk in risks)
          _Row(
            ScenarioRow(
              reading.titleOf(risk),
              beside: AnswerCell(
                strings('legal.risk.severity.${risk['severity']}'),
                switch (risk['severity']) {
                  'critical' => Tone.grave,
                  'high' => Tone.watch,
                  'medium' => Tone.note,
                  _ => Tone.plain,
                },
              ),
              under: [?whereIs(risk), ..._terms(rowsOf(risk['penalties']))],
              lines: [
                if (risks.any(_isPriced))
                  (strings('legal.risk.penalty'), FigureCell(_penaltyOf(risk))),
              ],
            ),
          ),
      ],
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          if (general.isNotEmpty) ...[
            Text(strings('legal.scenario.generalPenalties'), style: theme.textTheme.labelLarge),
            for (final line in general) ProseText(line, style: theme.textTheme.bodyMedium),
          ],
          for (final note in {
            for (final risk in risks) ?reading.words(risk, 'severity_note'),
            if (!risks.any(_isPriced)) ..._whyUnpriced(strings, risks),
          })
            ProseText(note, style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }

  List<String> _terms(List<Json> rules) => [
    for (final rule in rules)
      [
        named(reading.titleOf(rule)),
        ?termsInWords(reading.strings, mapOrNull(rule['terms'])),
      ].join(': '),
  ];

  /// Where no rule states a penalty for any of them that is one sentence, not one for each place.
  static List<String> _whyUnpriced(Strings strings, List<Json> risks) {
    bool everyReasonIs(String reason) => risks.every((risk) => _penaltyOf(risk).reason == reason);

    if (everyReasonIs('no_legal_coverage')) return [strings('legal.scenario.noPenalty')];
    if (everyReasonIs('not_permitted')) return [strings('legal.scenario.penaltiesWithheld')];

    return [for (final risk in risks) ?whyNot(strings, risk['potential_penalty'])];
  }
}

// ─── If the figures were different ───

/// What moves with a figure that turns out lower or higher, and what does not move at all.
class IfDifferent extends StatelessWidget {
  const IfDifferent(
    this.reading, {
    super.key,
    required this.tables,
    required this.notes,
    this.said,
  });

  final Reading reading;
  final List<ScenarioTable> tables;
  final List<String> notes;

  /// The reason the page has given above.
  final String? said;

  @override
  Widget build(BuildContext context) {
    final beneath = [
      for (final table in tables) ...whyMissing(reading, table.rows, said: {?said}),
      ...notes,
    ];

    return Panel(
      title: reading.strings('legal.scenario.different.title'),
      rows: [for (final table in tables) _Steps(table)],
      foot: beneath.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                for (final note in beneath)
                  ProseText(note, style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
    );
  }
}

/// The steps either side of what was supposed, close together so that they are read against each
/// other. The supposed one is set apart by its weight and says so in words.
class _Steps extends StatelessWidget {
  const _Steps(this.table);

  final ScenarioTable table;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        Text(
          written(table.title),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
        ),
        if (table.heading case final words?) Text(words, style: theme.textTheme.bodySmall),
        for (final step in table.rows) ...[
          Padding(
            padding: EdgeInsets.only(top: step.lines.isEmpty ? 0 : 6),
            child: FigureRow(
              start: Text(
                step.what,
                style: theme.textTheme.bodyMedium?.copyWith(
                  color: step.strong ? theme.colorScheme.onSurface : null,
                  fontWeight: step.strong ? FontWeight.w500 : null,
                ),
              ),
              end: switch (step.beside) {
                final cell? => CellView(cell, strong: step.strong),
                null => const SizedBox.shrink(),
              },
            ),
          ),
          for (final (label, cell) in step.lines)
            FigureRow(
              start: Padding(
                padding: const EdgeInsetsDirectional.only(start: 12),
                child: Text(label, style: theme.textTheme.bodySmall),
              ),
              end: CellView(cell, strong: step.strong),
            ),
        ],
      ],
    );
  }
}

// ─── What might take something off, and what was looked up ───

/// What a rule might take off, with what would have to be shown for it.
class Reliefs extends StatelessWidget {
  const Reliefs(this.reading, {super.key});

  final Reading reading;

  @override
  Widget build(BuildContext context) {
    final Reading(:strings, :formats) = reading;
    final offered = mapOf(reading.answer['optimization']);
    final options = rowsOf(offered['options']);

    return _Said(
      reading,
      title: strings('legal.scenario.reliefs.title'),
      caution: reading.words(offered, 'verification'),
      rows: options,
      lines: (one) => [
        if (one['reduced_rate_percent'] case final rate?)
          switch ('${mapOf(one['treaty'])['article'] ?? ''}') {
            '' => strings('legal.scenario.reliefs.reduced', {'rate': percentOf(rate)}),
            final article => strings('legal.scenario.reliefs.underArticle', {
              'rate': percentOf(rate),
              'article': isolated(article),
            }),
          }
        else if (one['is_full'] == true)
          strings('legal.scenario.reliefs.full'),
        if (Metric.from(one['would_withhold']) case final withheld
            when withheld.isAvailable && withheld.decimal?.isZero != true)
          strings('legal.scenario.reliefs.wouldWithhold', {'amount': amountIn(strings, withheld)}),
        if (rowsOf(one['conditions']) case final asked when asked.isNotEmpty)
          strings('legal.scenario.reliefs.asks', {
            'what': formats.list([for (final input in asked) ?reading.words(input, 'label')]),
          }),
      ],
    );
  }
}

/// What somebody looked up about the place that no approved rule states.
class Findings extends StatelessWidget {
  const Findings(this.reading, {super.key});

  final Reading reading;

  @override
  Widget build(BuildContext context) {
    final strings = reading.strings;

    return _Said(
      reading,
      title: strings('legal.scenario.findings.title'),
      note: strings('legal.scenario.findings.note'),
      rows: reading.rows('researched'),
      lines: (one) => [
        ?reading.words(one, 'statement'),
        [
          readOn(strings, one),
          if (one['needs_expert_verification'] == true) strings('legal.expansion.unchecked'),
        ].join('. '),
      ],
    );
  }
}

class _Said extends StatelessWidget {
  const _Said(
    this.reading, {
    required this.title,
    required this.rows,
    required this.lines,
    this.note,
    this.caution,
  });

  final Reading reading;
  final String title;

  /// What the rows are, over them, and what they are not, beneath.
  final String? note;
  final String? caution;
  final List<Json> rows;
  final List<String> Function(Json row) lines;

  @override
  Widget build(BuildContext context) {
    final whereIs = reading.whereOf(rows);

    return Panel(
      title: title,
      note: note,
      rows: [
        for (final row in rows)
          _Row(ScenarioRow(reading.titleOf(row), under: [?whereIs(row), ...lines(row)])),
      ],
      foot: caution == null
          ? null
          : ProseText(caution!, style: Theme.of(context).textTheme.bodySmall),
    );
  }
}
