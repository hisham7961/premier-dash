/// What research took this month beside what it may take: in kind, by the work it was for, and from which source.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart';
import '../../../../models/papers.dart';
import '../office/brief_points.dart' show PointLight;
import '../parts/said.dart' show shareOf;
import '../parts/ways.dart';
import '../parts/words.dart' show beside;
import 'spend_words.dart';

String takenOf(BuildContext context, Object? unit, Object? window) {
  final row = mapOf(window);
  final taken = amountIn(context, unit, row['taken']);

  return row['most'] == null
      ? taken
      : told(context, 'limits.of', {'taken': taken, 'most': amountIn(context, unit, row['most'])});
}

/// What may be taken in kind, whether it costs anything or not: the one nearest to its end first, each on its own scale.
class LimitsPanel extends StatelessWidget {
  const LimitsPanel(this.now, {super.key});

  final Json now;

  static double _share(Json one) {
    final month = mapOf(one['month']);
    final (taken, most) = (shareOf(month['taken']), shareOf(month['most']));

    return taken == null || most == null || most <= 0 ? 0 : taken / most;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final units = rowsOf(now['units'])..sort((a, b) => _share(b).compareTo(_share(a)));
    final counted = mapOf(now['told']);
    // By which method they are expected, said once under them. Each has a first day of its own, so one can
    // be too young while the others are estimated: only where none is, it is said why.
    String? method, reason;
    for (final one in units) {
      final expected = mapOf(one['expected']);
      method ??= inLanguage(strings, expected['basis'], expected['basis_ar']);
      if (expected['state'] == 'unavailable') {
        reason ??= inLanguage(strings, expected['detail'], expected['detail_ar']);
      }
    }

    return RowPanel(
      title: told(context, 'limits.title'),
      children: [
        for (final one in units) _unit(context, one),
        if (counted.isNotEmpty)
          FoldRow(
            name: told(context, 'told.title'),
            // Nothing that failed is the usual state and has no word of its own over the fold.
            about: (shareOf(counted['failures']) ?? 0) > 0
                ? '${told(context, 'told.failures')}: ${countOf(context, counted['failures'])}'
                : null,
            within: (context) => Pairs([
              for (final MapEntry(:key, :value) in counted.entries)
                (told(context, 'told.$key'), countOf(context, value)),
            ]),
          ),
        FoldRow(
          name: strings('strategy.phone.budget.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(told(context, 'limits.note')),
              if (method ?? reason case final said?) ProseText(said),
            ],
          ),
        ),
      ],
    );
  }

  Widget _unit(BuildContext context, Json one) {
    final (unit, month, expected) = (one['unit'], mapOf(one['month']), mapOf(one['expected']));
    final left = month['left'];
    final isKnown = expected['state'] != 'unavailable';

    return FoldRow(
      key: ValueKey(unit),
      name: told(context, 'units.$unit'),
      figure: SaidFigure(takenOf(context, unit, month)),
      state: left == 0
          ? NewsMark(
              '${told(context, 'limits.left')}: ${amountIn(context, unit, left)}',
              news: News.critical,
            )
          : null,
      beneath: month['most'] == null
          ? null
          : Bullet(
              value: _share(one).clamp(0, 1),
              of: 1,
              high: Space.two,
              color: left == 0 ? context.hues.coral.hue : context.hues.teal.hue,
            ),
      within: (context) => Pairs([
        if (left != null) (told(context, 'limits.left'), amountIn(context, unit, left)),
        (told(context, 'limits.day'), takenOf(context, unit, one['day'])),
        if (one['run_most'] != null)
          (told(context, 'limits.run'), amountIn(context, unit, one['run_most'])),
        (
          told(context, 'limits.expected'),
          amountIn(context, unit, isKnown ? expected['value'] : null),
        ),
      ]),
    );
  }
}

/// What the research of the month was for: each kind of work by the pages it read, and what it cost where it cost anything.
class WorkPanel extends StatelessWidget {
  const WorkPanel(this.now, {super.key});

  final Json now;

  @override
  Widget build(BuildContext context) {
    final works = rowsOf(now['by_module']);
    final most = works.fold<double>(1, (most, one) {
      final pages = shareOf(one['pages'])?.toDouble() ?? 0;

      return pages > most ? pages : most;
    });

    return RowPanel(
      title: told(context, 'work.title'),
      children: [
        if (works.isEmpty) ProseText(told(context, 'work.none')),
        for (final one in works)
          FoldRow(
            name: nameHere(context, one['module']),
            figure: SaidFigure(countOf(context, one['pages'])),
            under: told(context, 'work.pages'),
            about: (shareOf(mapOf(one['cost'])['value']) ?? 0) > 0
                ? '${told(context, 'work.cost')}: ${amountOf(context, mapOf(one['cost']))}'
                : null,
            beneath: Bullet(
              value: shareOf(one['pages'])?.toDouble(),
              of: most,
              high: Space.two,
              color: context.hues.sky.hue,
            ),
            within: (context) => Pairs([
              (told(context, 'work.cost'), Figure(Metric.from(one['cost']))),
              for (final key in const ['calls', 'tokens', 'searches'])
                (told(context, 'work.$key'), countOf(context, one[key])),
            ]),
          ),
      ],
    );
  }
}

/// Where it is read from: what answers and is approved first, each with what it cost and when it was last used.
class SourcesPanel extends StatelessWidget {
  const SourcesPanel(this.now, {super.key, required this.auth, required this.filters});

  final Json now;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => RowPanel(
    title: told(context, 'sources.title'),
    about: told(context, 'sources.note'),
    children: [
      for (final one in rowsOf(now['sources'])) _source(context, one),
      if (rowsOf(now['ways']) case final ways when ways.isNotEmpty)
        FoldRow(
          name: Strings.of(context)('strategy.phone.budget.ways'),
          within: (context) => WaysOut(ways, auth: auth, filters: filters),
        ),
    ],
  );

  Widget _source(BuildContext context, Json one) {
    final rests = shareOf(one['rests_seconds']) ?? 0;
    final (hue, state) = switch (one) {
      {'key': 'free'} => (context.hues.teal, told(context, 'sources.free')),
      {'is_on': false} => (null, told(context, 'sources.off')),
      _ when rests > 0 => (
        context.hues.coral,
        told(context, 'sources.rests', {'minutes': countOf(context, (rests / 60).ceil())}),
      ),
      {'is_allowed': true} => (context.hues.teal, told(context, 'sources.allowed')),
      _ => (null, told(context, 'sources.notAllowed')),
    };

    return FoldRow(
      name: isolated(nameHere(context, one)),
      lead: PointLight(hue),
      about: beside(Strings.of(context), [
        state,
        if (one['last_used_on'] case final String day)
          '${told(context, 'sources.last')}: ${isolated(formatsOf(context).date(day))}',
      ]),
      figure: (shareOf(mapOf(one['cost'])['value']) ?? 0) > 0
          ? Figure(Metric.from(one['cost']), marked: false)
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Pairs([
            if (one['cost'] != null)
              (told(context, 'sources.cost'), Figure(Metric.from(one['cost']))),
            (told(context, 'sources.calls'), countOf(context, one['calls'])),
            (told(context, 'sources.failures'), countOf(context, one['failures'])),
          ]),
          if (one['cost'] != null) Basis([(nameHere(context, one), Metric.from(one['cost']))]),
        ],
      ),
    );
  }
}
