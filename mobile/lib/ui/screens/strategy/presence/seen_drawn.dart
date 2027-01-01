/// What the records of our presence draw alike: the months something stood where it was seen, the page it stands on, and
/// what it rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../parts/statement.dart';
import 'presence_words.dart';

/// From when to when something was seen: a piece for each month, as long as the days of it that lie in between, brighter
/// toward the last. Where it is gone since, the rest is hatched. Days run from left to right in both languages.
class SeenMonths extends StatelessWidget {
  const SeenMonths(this.first, this.last, {super.key, required this.hue, this.gone});

  final String? first;
  final String? last;

  /// The day it was found to be gone.
  final String? gone;
  final HueStep Function(Spectrum hues) hue;

  /// Whether there are two days to draw anything between.
  static bool isDrawn(Object? first, Object? last) => switch ((_day(first), _day(last))) {
    (final from?, final to?) => to.isAfter(from),
    _ => false,
  };

  static DateTime? _day(Object? iso) => iso is String ? DateTime.tryParse(iso) : null;

  /// The months between two days, each with how many of its days lie there.
  static List<(int month, int days)> _months(DateTime from, DateTime to) => [
    for (
      var at = DateTime(from.year, from.month);
      !at.isAfter(to);
      at = DateTime(at.year, at.month + 1)
    )
      if (DateTime(at.year, at.month + 1) case final next)
        (
          at.month,
          ((next.isAfter(to) ? to : next).difference(at.isBefore(from) ? from : at).inHours / 24)
                  .round() +
              1,
        ),
  ];

  @override
  Widget build(BuildContext context) {
    final (from, to) = (_day(first)!, _day(last)!);
    final gone = _day(this.gone);
    final colour = hue(context.hues);
    final formats = formatsOf(context);
    final months = _months(from, to);
    final rest = gone != null && gone.isAfter(to) ? gone.difference(to).inDays : 0;
    final quiet = context.type.bodySmall;
    // Twelve names have no room beside each other: then the days at both ends say it.
    final isNamed = months.length <= 5;
    final radius = BorderRadius.circular(Corner.mark);
    Widget end(String key, Object? day, CrossAxisAlignment side) => Flexible(
      child: Column(
        crossAxisAlignment: side,
        children: [
          Text(presenceSays(context, key), style: quiet),
          Text(
            dayOf(context, day) ?? '',
            style: context.type.titleSmall,
            textDirection: Directionality.of(context),
          ),
        ],
      ),
    );

    return Semantics(
      label: presenceSays(context, 'seen', {
        'first': dayOf(context, first),
        'last': dayOf(context, last),
      }),
      child: ExcludeSemantics(
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  for (final (at, (month, days)) in months.indexed)
                    Expanded(
                      flex: days,
                      child: Column(
                        spacing: Space.one,
                        children: [
                          SizedBox(
                            height: Space.seven,
                            width: double.infinity,
                            child: DecoratedBox(
                              decoration: bead(
                                context,
                                Color.lerp(
                                  colour.deep,
                                  colour.hue,
                                  months.length == 1 ? 1 : at / (months.length - 1),
                                ),
                                corner: Corner.mark,
                              ),
                            ),
                          ),
                          if (isNamed && days > 9)
                            // A month that is over the edge with large letters is written smaller and never cut.
                            FittedBox(
                              fit: BoxFit.scaleDown,
                              child: Text(
                                formats.monthName(month),
                                style: quiet,
                                maxLines: 1,
                                softWrap: false,
                              ),
                            ),
                        ],
                      ),
                    ),
                  if (rest > 0)
                    Expanded(
                      flex: rest,
                      child: SizedBox(
                        height: Space.seven,
                        child: Hatched(radius: radius, step: 5),
                      ),
                    ),
                ],
              ),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                spacing: Space.two,
                children: [
                  end('first', first, CrossAxisAlignment.start),
                  end('last', last, CrossAxisAlignment.end),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// What a record rests on, on the page itself: asked for by itself, so that the record stands before it.
class RestsOn extends StatelessWidget {
  const RestsOn(this.reader, this.of, this.id, {super.key, this.grip, this.foot = const []});

  final PresenceReader reader;

  /// `finding` or `mention`, as the server calls them.
  final String of;
  final int id;
  final Cuts? grip;

  /// Where the reader goes on from here.
  final List<Widget> foot;

  @override
  Widget build(BuildContext context) {
    final title = Strings.of(context)('strategy.presence.findings.evidence');

    return AsyncSection<Json>(
      called: title,
      panel: true,
      grip: grip,
      load: () => reader.repository.evidence(of, id),
      builder: (context, answer) => Tile(
        grip: grip,
        child: Builder(
          builder: (context) => PartsBelow(spacing: Space.three, [
            BesideGrip(grip, child: Text(title, style: context.type.titleMedium)),
            EvidenceList(answer, most: 2),
            ...foot,
          ]),
        ),
      ),
    );
  }
}
