/// Uses of capital, drawn: what each takes on one scale for its currency, and the one that wants a decision now.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/supposed_figures.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'group_words.dart';

/// What an option leaves in the end as it is planned, or null where only a sum was said.
Metric? leftOf(Json one) => switch (Metric.from(_planned(one)['net_cash'])) {
  final left when left.isAvailable => left,
  _ => null,
};

/// How many months pass until it is earned back.
Metric? backOf(Json one) => switch (Metric.from(_planned(one)['payback'])) {
  final back when back.isAvailable => back,
  _ => null,
};

Json _planned(Json one) => mapOf(mapOf(one['figures'])['base']);

/// Which one wants somebody now: of those asked for the one that begins first, and where none is, the draft with a sum
/// that could be next.
Json? firstToDecide(List<Json> options) {
  Json? soonest(Iterable<Json> all) =>
      ([
            ...all,
          ]..sort((a, b) => '${a['begins_in'] ?? '9999'}'.compareTo('${b['begins_in'] ?? '9999'}')))
          .firstOrNull;

  return soonest(options.where((one) => one['state'] == 'asked')) ??
      soonest(
        options.where((one) => one['state'] == 'draft' && Metric.from(one['need']).isAvailable),
      );
}

/// Every use of capital by what it takes: as long as the sum, and in amber how much further it goes at worst. What is
/// asked for comes first and is whole, a draft is hatched. Each currency has a scale of its own.
class AskedFor extends StatelessWidget {
  const AskedFor(this.options, {super.key, required this.open, this.called, this.grip});

  final List<Json> options;
  final VoidCallback? Function(Json one) open;

  /// Whose each is, where that is not the same for all of them.
  final Called? called;

  /// What grips into the piece it stands on, beside the sentence at its foot.
  final Cuts? grip;

  /// A draft far longer than all the others is not shown behind a press: these are.
  static const _first = 4;

  @override
  Widget build(BuildContext context) {
    final states = {
      if (options.any((one) => one['state'] == 'asked')) 'asked',
      for (final one in options)
        if (one['state'] != 'asked') '${one['state']}',
    };
    final most = <String?, double>{};
    for (final one in options) {
      for (final sum in [Metric.from(one['need']), Metric.from(one['need_at_worst'])]) {
        if (_long(sum) case final long?) {
          most.update(sum.currency, (so) => math.max(so, long), ifAbsent: () => long);
        }
      }
    }

    return SupposedFigures(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final state in states) ...[
            // Where all of them stand alike the head of the piece says it.
            if (states.length > 1)
              Semantics(
                header: true,
                child: Text(
                  told(context, 'states.$state'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ),
            ShortList([
              for (final one in options)
                if (one['state'] == state) _row(context, one, most),
            ], first: _first),
          ],
          if (_hasUnsaid) Text(told(context, 'options.unsaid'), style: context.type.bodySmall),
          AboveGrip(
            grip,
            child: Text(told(context, 'options.supposed'), style: context.type.bodySmall),
          ),
        ],
      ),
    );
  }

  /// Whether any row leaves out its month or its worse sum.
  bool get _hasUnsaid => options.any(
    (one) => one['begins_in'] == null || !Metric.from(one['need_at_worst']).isAvailable,
  );

  static double? _long(Metric sum) => sum.isAvailable ? double.tryParse('${sum.raw}') : null;

  Widget _row(BuildContext context, Json one, Map<String?, double> most) {
    final strings = Strings.of(context);
    final (need, worst) = (Metric.from(one['need']), Metric.from(one['need_at_worst']));
    final (long, longer) = (_long(need), _long(worst));
    final tap = open(one);
    final isWorse = longer != null && long != null && longer > long;
    final month = monthTold(context, one['begins_in']);

    final lines = [
      ?called?.call(one['company_id']),
      formatsOf(context).facts([
        told(context, 'acts.${one['act']}'),
        amidLine(told(context, 'subjects.${one['subject']}')),
        countryName(strings, one['country']),
      ]),
      if (month != null) '${told(context, 'options.begins')}: $month',
      // No worse than planned is said as well, or its place would read as never written.
      if (worst.isAvailable)
        '${told(context, 'options.atWorst')}: ${metricTold(context, one['need_at_worst'])}',
      if (!need.isAvailable) metricTold(context, one['need']),
    ].where((line) => line.isNotEmpty).join('\n');

    return EntryRow(
      name: isolated('${one['title']}'),
      figure: need.isAvailable
          ? Figure(need, size: FigureSize.row, marked: false)
          : Text(told(context, 'options.noNeed'), style: context.type.bodySmall),
      // Under the figure as well, or the name of a company breaks in two beside it.
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Text(lines, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          if (long != null)
            Bullet(
              value: long,
              of: most[need.currency]!,
              gapTo: isWorse ? longer : null,
              isNotYet: one['state'] == 'draft',
              color: context.hues.azure.hue,
            ),
        ],
      ),
      goesOn: tap != null,
      onTap: tap,
    );
  }
}

/// The one that wants a decision, with what its plan would leave: what it takes stands in the drawing beside it. On the
/// signal only for whoever may decide.
class WaitsToDecide extends StatelessWidget {
  const WaitsToDecide(
    this.options, {
    super.key,
    required this.open,
    required this.isYours,
    this.grip,
  });

  final List<Json> options;
  final VoidCallback? Function(Json one) open;
  final bool isYours;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final one = firstToDecide(options);
    final isAsked = one?['state'] == 'asked';
    final others = isAsked
        ? options.where((other) => other['state'] == 'asked' && other['id'] != one!['id']).toList()
        : const <Json>[];
    String t(String key) => told(context, 'options.$key');

    return Tile(
      grip: grip,
      rank: one != null && isYours ? Rank.signal : Rank.usual,
      child: Builder(
        builder: (context) {
          final month = monthTold(context, one?['begins_in']);
          final tap = one == null ? null : open(one);
          final (left, back) = one == null ? (null, null) : (leftOf(one), backOf(one));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(t(one == null || isAsked ? 'waits' : 'nextToAsk'))),
              if (one == null)
                Text(t('allSettled'), style: context.type.bodyMedium)
              else ...[
                NameText(isolated('${one['title']}'), style: FigureSize.high.words(context)),
                if (left != null)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(t('left'), style: context.type.bodySmall),
                      Figure(left, size: FigureSize.high, marked: false),
                    ],
                  ),
                if (month != null || back != null)
                  Pairs([
                    if (month != null) (t('begins'), month),
                    if (back != null) (t('back'), isolated('${back.raw}')),
                  ]),
                if (others.isNotEmpty)
                  Text(
                    '${t('alsoWaits')}: ${formatsOf(context).list([for (final other in others) isolated('${other['title']}')])}',
                    style: context.type.bodySmall,
                  ),
                if (tap != null)
                  Act(
                    t(isYours && isAsked ? 'decide' : 'read'),
                    kind: ActKind.main,
                    isWide: true,
                    onPressed: tap,
                  ),
              ],
            ],
          );
        },
      ),
    );
  }
}
