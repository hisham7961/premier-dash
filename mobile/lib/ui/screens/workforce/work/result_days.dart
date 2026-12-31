/// Results by the day they were made on: a disc for each on black, whole where it is final and a ring while it is a
/// draft, and the head of a day over its rows.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../ops/ops_words.dart' show isoDayOf, opsSay;

/// The day of the office a result was made on, `2026-12-28`.
String? dayOfResult(BuildContext context, Json result) =>
    switch (DateTime.tryParse('${result['at'] ?? ''}')) {
      final at? => isoDayOf(OfficeTime.of(context).there(at)),
      null => null,
    };

/// The results that are here, each under its day, the newest day first.
List<(String?, List<Json>)> byTheirDay(BuildContext context, List<Json> results) {
  final days = <String?, List<Json>>{};
  for (final one in results) {
    (days[dayOfResult(context, one)] ??= []).add(one);
  }

  return [for (final MapEntry(:key, :value) in days.entries) (key, value)];
}

/// How a result counts, as the drawing tells it apart.
enum _Counts {
  settled,
  draft,
  refused;

  static _Counts of(Json result) => result['is_final'] == true || result['state'] == 'passed'
      ? settled
      : result['state'] == 'refused' || result['state'] == 'kept_back'
      ? refused
      : draft;
}

/// The days side by side from the first to the last, over each a disc for every result of it. A day that is pressed is
/// the only one that is shown.
class ResultDays extends StatelessWidget {
  const ResultDays(this.results, {super.key, required this.onDay, required this.total, this.grip});

  final List<Json> results;

  /// How many there are in all. Where they are not all drawn, the drawing says how many it shows.
  final int total;
  final void Function(String day) onDay;

  /// What the marks say keeps out of the corner the next piece grips into.
  final Cuts? grip;

  static const double _disc = 11;
  static const double _gap = 3;

  /// No column is higher than this; where a day has more, its discs stand beside each other.
  static const int _high = 8;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final strings = Strings.of(context);
      final least = MediaQuery.textScalerOf(context).scale(30);
      final all = [
        for (final (day, some) in byTheirDay(context, results))
          if (day != null) (day, some),
      ];
      final fit = (room.maxWidth / least).floor().clamp(1, 14);
      final shown = all.take(fit).toList().reversed.toList();
      final many = shown.fold<int>(0, (sum, one) => sum + one.$2.length);
      final kinds = {for (final (_, some) in shown) ...some.map(_Counts.of)};

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                for (final (day, some) in shown) Expanded(child: _day(context, day, some)),
              ],
            ),
          ),
          AboveGrip(
            grip,
            child: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                for (final kind in _Counts.values)
                  if (kinds.contains(kind))
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: 6,
                      children: [
                        _mark(context, kind),
                        Text(
                          strings('workforce.phone.work.results.${kind.name}'),
                          style: context.type.bodySmall,
                        ),
                      ],
                    ),
                if (many < total)
                  Text(
                    strings.plural('workforce.phone.work.results.newest', many),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                  ),
              ],
            ),
          ),
        ],
      );
    },
  );

  Widget _day(BuildContext context, String day, List<Json> some) {
    final strings = Strings.of(context);
    final kinds = [for (final one in some) _Counts.of(one)]
      ..sort((one, other) => one.index.compareTo(other.index));
    final across = (kinds.length / _high).ceil();
    final high = (kinds.length / across).ceil();

    return Semantics(
      button: true,
      label: '${formatsOf(context).date(day)}: ${strings.plural('list.count', some.length)}',
      onTap: () => onDay(day),
      excludeSemantics: true,
      child: InkWell(
        onTap: () => onDay(day),
        borderRadius: BorderRadius.circular(Corner.small),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            mainAxisAlignment: MainAxisAlignment.end,
            spacing: Space.one,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: _gap,
                children: [
                  for (var column = 0; column < across; column++)
                    Column(
                      mainAxisSize: MainAxisSize.min,
                      spacing: _gap,
                      children: [
                        for (final kind in kinds.skip(column * high).take(high).toList().reversed)
                          _mark(context, kind),
                      ],
                    ),
                ],
              ),
              Text(
                '${int.parse(day.substring(8))}',
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _mark(BuildContext context, _Counts kind) {
    final hue = switch (kind) {
      _Counts.settled => context.hues.teal,
      _Counts.draft => context.hues.sky,
      _Counts.refused => context.hues.coral,
    };

    return Container(
      width: _disc,
      height: _disc,
      decoration: BoxDecoration(
        color: kind == _Counts.draft ? null : hue.hue,
        border: kind == _Counts.draft ? Border.all(color: hue.hue, width: 2) : null,
        shape: BoxShape.circle,
      ),
    );
  }
}

/// The number of a day over what was made on it, with its weekday and its month in the quiet beside it.
class DayHead extends StatelessWidget {
  const DayHead(this.day, {super.key});

  final String day;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final on = DateTime.parse('${day}T00:00:00Z');

    return Semantics(
      header: true,
      label: formats.date(day),
      excludeSemantics: true,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(18, Space.three, 18, 0),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          spacing: Space.two,
          children: [
            Text('${on.day}', style: FigureSize.head.style(context)),
            Expanded(
              child: Text(
                together(strings, [
                  opsSay(strings, 'every.names.${on.weekday}'),
                  '${formats.monthName(on.month)} ${isolated('${on.year}')}',
                ]),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
