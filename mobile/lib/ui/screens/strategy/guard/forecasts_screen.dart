/// What is expected of each figure next, between its bounds, beside what was said of the months before and how they
/// came in. One figure leads at a time; how well each was foretold stands in the piece it is chosen from.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show Json, amidLine, rowsOf;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/said.dart';
import '../strategy_page.dart';
import 'forecasts_drawn.dart';
import 'guard_words.dart';

class ForecastsScreen extends StatelessWidget {
  const ForecastsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.forecasts',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: GuardDesk(auth, filters, subject).repository.forecasts,
        shape: const LeadShape(),
        builder: (context, all) => rowsOf(all['forecasts']).isEmpty
            ? Tile(
                rank: Rank.lead,
                child: Builder(
                  builder: (context) =>
                      ProseText(_t(context, 'none'), style: context.type.titleLarge),
                ),
              )
            : _Forecasts(all),
      ),
    ],
  );
}

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'forecasts.$key', args);

/// One figure and every forecast of it, what was said last first.
class _OfFigure {
  _OfFigure(this.key, List<Json> all, this.good)
    : said = [for (final one in all) Foretold(one)]
        ..sort(
          (a, b) => switch (b.saidOn.compareTo(a.saidOn)) {
            0 => a.months.compareTo(b.months),
            final order => order,
          },
        );

  final String key;
  final List<Foretold> said;

  /// How often it was compared and came in within its range. Null where no forecast of it is over.
  final Json? good;

  /// The nearest that is still ahead, as it was said last; where all are over, the last of them.
  Foretold get next => said.firstWhere((one) => !one.isOver, orElse: () => said.first);

  /// Those as long as [next], in the order of their days: the last six.
  List<Foretold> get alike {
    final all = [
      for (final one in said)
        if (one.months == next.months) one,
    ]..sort((a, b) => a.days.join().compareTo(b.days.join()));

    return all.sublist(math.max(0, all.length - 6));
  }

  Foretold? get lastOver => alike.where((one) => one.hasCome).lastOrNull;
  int get checked => (good?['checked'] as num?)?.toInt() ?? 0;
  int get within => (good?['within'] as num?)?.toInt() ?? 0;
}

class _Forecasts extends StatefulWidget {
  const _Forecasts(this.all);

  final Json all;

  @override
  State<_Forecasts> createState() => _ForecastsState();
}

class _ForecastsState extends State<_Forecasts> {
  String? _figure;

  /// Which of the drawn ones is read. None until the finger chooses: then it is the next one.
  int? _at;

  List<_OfFigure> get _figures {
    final told = rowsOf(widget.all['forecasts']);
    final good = {for (final one in rowsOf(widget.all['figures'])) '${one['metric']}': one};
    final keys = {...good.keys, for (final one in told) '${one['metric']}'};

    return [
      for (final key in keys)
        if ([
              for (final one in told)
                if ('${one['metric']}' == key) one,
            ]
            case final said when said.isNotEmpty)
          _OfFigure(key, said, good[key]),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final figures = _figures;
    // The one that last came in elsewhere than it was said leads, for there the next one needs a second look.
    final leads = figures.firstWhere(
      (one) => one.key == _figure,
      orElse: () => figures.firstWhere(
        (one) => one.lastOver?.wasWithin == false,
        orElse: () => figures.first,
      ),
    );
    Widget lead([Cuts? grip]) => _lead(context, leads, grip);
    Widget choice([Cuts? grip]) => _choice(context, figures, leads, grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: choice)
        else ...[
          lead(),
          choice(),
        ],
        Sides([?_ahead(context, leads), Aside(_over(context, leads))]),
        RowPanel(
          children: [
            FoldRow(
              name: Strings.of(context)('strategy.group.phone.method'),
              lead: const SignMark(Signs.info),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  for (final key in const [
                    'drawnHow',
                    'method.kept',
                    'method.range',
                    'method.basis',
                    'reliabilityNote',
                  ])
                    Text(_t(context, key), style: context.type.bodyMedium),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }

  // ─── What leads ───

  Widget _lead(BuildContext context, _OfFigure figure, Cuts? grip) {
    final alike = figure.alike;
    final at = switch (_at) {
      final at? when at < alike.length => at,
      _ => math.max(0, alike.indexOf(figure.next)),
    };
    final one = alike[at];
    final formats = formatsOf(context);
    final name = figureName(context, one.one);

    return Tile(
      rank: Rank.lead,
      title: name,
      about: one.daysSaid(context),
      grip: grip,
      child: InHue(
        (hues) => hues.violet,
        child: Builder(
          builder: (context) {
            final quiet = context.type.bodySmall;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                Semantics(
                  liveRegion: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Text(_t(context, one.hasCome ? 'actual' : 'expected'), style: quiet),
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Figure(one.told, kind: one.kind, size: FigureSize.lead),
                        ),
                      ),
                      Text(
                        one.hasCome ? one.expectedSaid(context) : one.rangeSaid(context),
                        style: context.type.bodyMedium,
                      ),
                      Text(
                        one.isOver
                            ? formats.facts([one.stateSaid(context), one.offSaid(context)])
                            : formats.facts([
                                one.madeOnSaid(context),
                                one.methodSaid(context),
                                amidLine(_restsOn(context, one.one['months_known'])),
                              ]),
                        style: quiet,
                      ),
                      SaidLines(_notes(context, one), isQuiet: true),
                    ],
                  ),
                ),
                if (SaidMonths.isFor(alike))
                  SaidMonths(
                    alike,
                    chosen: at,
                    onChoose: (at) => setState(() => _at = at),
                    says: _t(context, 'drawn', {'name': name}),
                  ),
                if (grip != null)
                  AboveGrip(grip, child: _key(context))
                else if (SaidMonths.isFor(alike))
                  _key(context),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _key(BuildContext context) =>
      DrawingKey([(_t(context, 'range'), null), (_t(context, 'actual'), context.hues.teal.hue)]);

  // ─── How good they were, and whose turn it is ───

  Widget _choice(BuildContext context, List<_OfFigure> figures, _OfFigure leads, Cuts? grip) {
    // Where all of them are too few to say, that is said once.
    final isAllTooFew =
        figures.length > 1 && figures.every((one) => one.good?['off_on_average'] == null);
    final tooFew = '${_t(context, 'off')}: ${_t(context, 'tooFew')}';

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip == null)
              Headline(_t(context, 'reliability'))
            else
              BesideGrip(grip, child: Headline(_t(context, 'reliability'))),
            Choices<String>(
              choices: [
                for (final one in figures)
                  (
                    one.key,
                    figureName(context, one.said.first.one),
                    _trust(context, one, isBare: isAllTooFew),
                  ),
              ],
              chosen: leads.key,
              onChoose: (key) => setState(() {
                _figure = key;
                _at = null;
              }),
            ),
            if (isAllTooFew && figures.any((one) => one.checked > 0))
              Text(tooFew, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  static String _trust(BuildContext context, _OfFigure one, {required bool isBare}) {
    if (one.checked == 0) return _t(context, 'notYet');
    final off = one.good?['off_on_average'];

    return [
      _t(context, 'withinOf', {
        'n': countOf(context, one.within),
        'all': countOf(context, one.checked),
      }),
      if (!isBare)
        '${_t(context, 'off')}: ${off == null ? _t(context, 'tooFew') : shareIn(context, off)}',
    ].join('\n');
  }

  // ─── Every forecast of it ───

  /// What else was said of the months ahead: the one that leads is not said again.
  Widget? _ahead(BuildContext context, _OfFigure figure) {
    final ahead = [
      for (final one in figure.said)
        if (!one.isOver && !identical(one, figure.next)) one,
    ];
    final rests = figure.next.one['months_known'];
    if (ahead.isEmpty && !figure.next.isOver) return null;

    return RowPanel(
      title: _t(context, 'ahead'),
      about: figureName(context, figure.said.first.one),
      children: [
        if (ahead.isEmpty) Blank(title: _t(context, 'aheadNone'), room: Room.row),
        for (final one in ahead)
          _row(
            context,
            one,
            [one.rangeSaid(context)],
            [
              one.madeOnSaid(context),
              ?one.methodSaid(context),
              if (one.one['months_known'] != rests) _restsOn(context, one.one['months_known']),
            ],
          ),
      ],
    );
  }

  Widget _over(BuildContext context, _OfFigure figure) {
    final over = [
      for (final one in figure.said)
        if (one.isOver) one,
    ];
    return RowPanel(
      title: _t(context, 'over'),
      about: figureName(context, figure.said.first.one),
      children: [
        if (over.isEmpty) Blank(title: _t(context, 'overNone'), room: Room.row),
        if (over.isNotEmpty)
          ShortList([
            for (final one in over)
              _row(
                context,
                one,
                [
                  formatsOf(context).facts([one.expectedSaid(context), one.offSaid(context)]),
                  ?sentence(context, one.one['waits_for']),
                ],
                [
                  '${_t(context, 'range')}: ${one.rangeSaid(context)}',
                  one.madeOnSaid(context),
                  ?one.methodSaid(context),
                ],
              ),
          ], first: 3),
      ],
    );
  }

  static String _restsOn(BuildContext context, Object? months) =>
      '${_t(context, 'basis')}: ${sayMany(context, 'forecasts.basisOf', months)}';

  /// Why a figure is missing, and what an estimate rests on.
  static List<String> _notes(BuildContext context, Foretold one) => notesOf(Strings.of(context), [
    (_t(context, 'expected'), one.expected ?? one.told),
    if (one.isOver && one.actual != null) (_t(context, 'actual'), one.actual!),
  ]);

  /// The months and the figure, and under them [lines]; how it was worked out opens.
  Widget _row(BuildContext context, Foretold one, List<String> lines, List<String> within) =>
      FoldRow(
        name: one.daysSaid(context),
        state: switch (one.wasWithin) {
          // To lie within its range is the usual, and the count over the page says it.
          false => NewsMark(_t(context, 'outside'), news: News.watch),
          true => null,
          _ => one.isOver ? NewsMark(one.stateSaid(context)!) : null,
        },
        figure: Figure(one.told, kind: one.kind),
        beneath: Text(
          lines.where((line) => line.isNotEmpty).join('\n'),
          style: context.type.bodySmall,
        ),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            for (final line in within) Text(line, style: context.type.bodyMedium),
            SaidLines(_notes(context, one), isQuiet: true),
          ],
        ),
      );
}
