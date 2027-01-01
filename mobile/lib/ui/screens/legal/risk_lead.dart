/// What the open risks of a company may cost over how bad and how likely they are, what is grave and confirmed, and what
/// both rest on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'each_company.dart';
import 'paper_pieces.dart' show Desk;
import 'risk_grid.dart';
import 'risk_words.dart';

bool _seesMoney(Json money) => money['may_read_financial_exposure'] != false;

int _number(Object? of) => (of as num?)?.toInt() ?? 0;

/// The black piece: the penalties that may be charged, those that were, and every open risk where it stands between rare
/// and certain, low and critical. A cell is pressed there and the register shows its risks.
class WhatTheyMayCost extends StatelessWidget {
  const WhatTheyMayCost(
    this.money,
    this.grid, {
    super.key,
    required this.found,
    required this.onLate,
    required this.onCell,
    this.nothing,
    this.grip,
  });

  /// What is said instead where no risk was ever recorded: neither an amount nor a grid has anything to show.
  final String? nothing;

  /// `GET /legal/entities/{entity}/penalty-exposure` and its grid of the same days.
  final Json money;
  final Json grid;

  /// When they were found, which both are counted over.
  final Widget found;
  final VoidCallback onLate;
  final ValueChanged<Json> onCell;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final late = _number(grid['overdue']);
        final proposed = _number(grid['proposed']);
        final sees = _seesMoney(money);
        if (nothing case final words?) return _nothing(context, words, sees: sees);

        // The last of them stands at the foot, beside what grips into the piece.
        final keys = [
          if (late > 0)
            GridKey(
              strings('legal.risk.pastDeadline'),
              formats.count(late),
              isLate: true,
              onTap: onLate,
            ),
          if (proposed > 0) GridKey(strings('legal.risk.proposals'), formats.count(proposed)),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(
              strings(sees ? 'legal.risk.potential' : 'legal.risk.openRisks'),
              beside: found,
            ),
            if (sees) ...[
              // A range is long: set large already, it grows no further than its two lines.
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.15,
                child: Figure(Metric.from(money['potential']), size: FigureSize.high),
              ),
              SmallWords([
                for (final note in figureNotes([
                  (strings('legal.risk.potential'), Metric.from(money['potential'])),
                  (strings('legal.risk.imposed'), Metric.from(money['imposed'])),
                ], strings))
                  // What a span means is said further down.
                  if (note.text != strings('metric.rangeNote')) note.named(strings),
              ]),
              Wrap(
                spacing: Space.six,
                runSpacing: Space.two,
                children: [
                  _Beside(
                    strings('legal.risk.imposed'),
                    Figure(Metric.from(money['imposed']), tone: context.hues.coral.ink),
                  ),
                  _Beside(
                    strings('legal.risk.openRisks'),
                    Text(
                      formats.count(_number(grid['counted'])),
                      style: FigureSize.row.style(context),
                    ),
                  ),
                ],
              ),
            ] else ...[
              LeadCount(_number(grid['counted'])),
              SmallWords([strings('legal.risk.moneyWithheld')]),
            ],
            RiskGrid(grid, onOpen: onCell),
            ...keys.take(grip == null || keys.isEmpty ? keys.length : keys.length - 1),
            if (grip != null) AboveGrip(grip, child: keys.lastOrNull),
          ],
        );
      },
    ),
  );

  /// The first sentence in large words, and under it what it does not mean.
  Widget _nothing(BuildContext context, String words, {required bool sees}) {
    final strings = Strings.of(context);
    final end = words.indexOf('. ') + 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Headline(strings('legal.risk.openRisks'), beside: found),
        Text(end == 0 ? words : words.substring(0, end), style: FigureSize.high.style(context)),
        SmallWords([
          if (end > 0) words.substring(end + 1),
          if (!sees) strings('legal.risk.moneyWithheld'),
        ]),
        if (grip case final grip?) AboveGrip(grip),
      ],
    );
  }
}

/// A smaller figure of the piece, its name over it.
class _Beside extends StatelessWidget {
  const _Beside(this.name, this.figure);

  final String name;
  final Widget figure;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    mainAxisSize: MainAxisSize.min,
    children: [
      Text(name, style: context.type.bodySmall),
      figure,
    ],
  );
}

/// The critical breaches somebody or an authority has confirmed and that are still open.
///
/// Above every filter, because a filter that hid one would look exactly like the breach being over.
class ConfirmedRisks extends StatelessWidget {
  const ConfirmedRisks(
    this.risks, {
    super.key,
    required this.desk,
    required this.elsewhere,
    required this.onOpen,
    required this.onEntity,
    this.grip,
  });

  final List<Json> risks;
  final Desk desk;

  /// `[{legal_entity_id, legal_entity, legal_entity_ar, count}]`: the reader's other entities.
  final List<Json> elsewhere;
  final ValueChanged<Json> onOpen;
  final ValueChanged<int> onEntity;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Lime is for whoever can do something about it now; to everybody else it is a breach.
    final mayAct = desk.auth.user?.can('legal.manage_obligations') ?? false;

    return Tile(
      rank: mayAct ? Rank.signal : Rank.usual,
      block: mayAct ? null : (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.risk.criticalTitle'))),
            for (final (at, risk) in risks.indexed) _one(context, risk, isFirst: at == 0),
            for (final one in elsewhere)
              Semantics(
                hint: strings('legal.risk.openThere', {'entity': _entity(strings, one)}),
                child: EntryRow(
                  name: strings.plural('legal.risk.criticalElsewhere', _number(one['count']), {
                    'entity': _entity(strings, one),
                  }),
                  goesOn: true,
                  onTap: () => onEntity(idOf(one['legal_entity_id'])),
                ),
              ),
            SmallWords([strings('legal.risk.criticalNote')]),
          ],
        ),
      ),
    );
  }

  Widget _one(BuildContext context, Json risk, {required bool isFirst}) {
    final strings = Strings.of(context);
    final hasAmount = penaltyOf(risk) != null;
    final row = EntryRow(
      name: riskTitle(strings, risk),
      about: [
        ?desk.whose(strings, risk),
        if (risk['statutory_deadline'] == null)
          strings('legal.risk.determinationNote.${risk['determination']}')
        else
          deadlineWords(strings, risk),
        if (!isFirst) ?basisWords(strings, risk),
        // That the amounts are withheld is said once, beside the figure they would lead to.
        if (!hasAmount && risk['exposure_withheld'] != true)
          strings('legal.risk.penaltyThat', {'basis': strings('legal.risk.noAmount')}),
      ].join('\n'),
      figure: isFirst || !hasAmount ? null : Figure(penaltyOf(risk)!),
      goesOn: true,
      onTap: () => onOpen(risk),
    );
    if (!isFirst || !hasAmount) return row;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Figure(penaltyOf(risk)!, size: FigureSize.head),
        if (basisWords(strings, risk) case final basis?) SmallWords([basis]),
        row,
      ],
    );
  }

  static String _entity(Strings strings, Json one) =>
      named(inLanguage(strings, one['legal_entity'], one['legal_entity_ar']));
}

/// What the figure counts and leaves out, the readings of which only one can come true, the countries, and the grid in
/// words: each a line that opens.
class BehindTheCost extends StatelessWidget {
  const BehindTheCost(
    this.money,
    this.grid, {
    super.key,
    required this.onOpen,
    required this.onCell,
  });

  final Json money;
  final Json grid;
  final ValueChanged<Json> onOpen;
  final ValueChanged<Json> onCell;

  /// What the figure leaves out.
  List<String> _leftOut(Strings strings) {
    final out = mapOf(money['excluded']);
    final unpriced = mapOf(out['no_amount']);
    final noRule = _number(unpriced['no_rate_rule_in_force']);
    final unrecorded = [
      for (final MapEntry(key: reason, :value) in unpriced.entries)
        if (reason != 'no_rate_rule_in_force') _number(value),
    ].fold(0, (sum, one) => sum + one);

    return [
      if (noRule > 0) strings.plural('legal.risk.noAmountRule', noRule),
      if (unrecorded > 0) strings.plural('legal.risk.noAmountRecorded', unrecorded),
      if (_number(out['unverified']) case final left when left > 0)
        strings.plural('legal.risk.leftOutProposed', left),
      if (_number(out['closed']) case final left when left > 0)
        strings.plural('legal.risk.leftOutClosed', left),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sees = _seesMoney(money);
    final potential = Metric.from(money['potential']);
    final places = rowsOf(money['by_jurisdiction']);

    return RowPanel(
      children: [
        // These are about how the amounts come together, and say nothing to a reader who may not see one.
        if (sees)
          FoldRow(
            name: strings.plural('legal.risk.lookedAt', _number(money['counted'])),
            about: _leftOut(strings).firstOrNull,
            isBeneathKept: false,
            within: (context) => SmallWords([
              ..._leftOut(strings).skip(1),
              if (potential.isRange) strings('metric.rangeNote'),
              inLanguage(strings, money['caveat'], money['caveat_ar']),
            ]),
          ),
        if (sees)
          for (final group in rowsOf(mapOf(money['excluded'])['mutually_exclusive']))
            FoldRow(
              name: strings('legal.risk.onlyOne'),
              about: strings(
                group['because'] == 'undecided' ? 'legal.risk.undecided' : 'legal.risk.governed',
              ),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final reading in rowsOf(group['alternatives']))
                    EntryRow(
                      name: riskTitle(strings, reading),
                      figure: Figure(Metric.from(reading['penalty'])),
                      goesOn: true,
                      onTap: () => onOpen({'id': reading['risk_id']}),
                    ),
                ],
              ),
            ),
        if (sees && places.length > 1)
          FoldRow(
            name: strings('legal.risk.byPlace'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final place in places)
                  EntryRow(
                    name:
                        inLanguage(strings, place['jurisdiction'], place['jurisdiction_ar']) ??
                        strings('legal.risk.placeUnknown'),
                    figure: Figure(Metric.from(place['potential'])),
                    beneath: Metric.from(place['imposed']).decimal?.isZero ?? false
                        ? null
                        : FigureRow(
                            start: Text(
                              strings('legal.risk.imposed'),
                              style: context.type.bodySmall,
                            ),
                            end: Figure(Metric.from(place['imposed'])),
                          ),
                  ),
              ],
            ),
          ),
        if (rowsOf(grid['cells']).isNotEmpty)
          FoldRow(
            name: strings('legal.risk.asTable'),
            within: (context) => RiskCells(grid, onOpen: onCell),
          ),
      ],
    );
  }
}
