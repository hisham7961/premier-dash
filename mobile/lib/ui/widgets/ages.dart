/// What is still owed by how long it has been due: the whole of it with what is not due yet on a plain piece, and what
/// is late gripping into it on the one block of coral. Each age stands once, by its name, its amount and its length.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../kit/kit.dart';

class Ages extends StatelessWidget {
  const Ages({
    super.key,
    required this.title,
    required this.total,
    required this.parts,
    required this.late,
    this.hint,
  });

  final String title;
  final Metric total;

  /// Every age by the server's own name for it, with the count of its invoices where one was sent.
  final List<(String, Metric, String?)> parts;

  /// What the late part is called.
  final String late;
  final Widget? hint;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final due = parts.where((one) => one.$1 != 'current').toList();
    final current = parts.where((one) => one.$1 == 'current').firstOrNull;
    final known = due.map((one) => one.$2).where((one) => one.isAvailable).firstOrNull;
    final isLate = due.any((one) => !(one.$2.decimal?.isZero ?? true));
    final why = total.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));

    Widget whole(Cuts? grip) => Tile(
      title: title,
      beside: hint,
      grip: grip,
      padding: grip == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Figure(total, size: FigureSize.high),
          if (why != null)
            Text(why, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          Container(
            constraints: BoxConstraints(minHeight: grip?.bottomEnd?.height ?? 0),
            alignment: AlignmentDirectional.bottomStart,
            padding: EdgeInsetsDirectional.only(
              top: Space.three,
              bottom: grip == null ? 0 : 14,
              end: grip?.bottomEnd?.width ?? 0,
            ),
            child: current == null
                ? null
                : MergeSemantics(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          strings('aging.current'),
                          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                        ),
                        Figure(current.$2),
                        if (current.$3 case final many?)
                          Text(
                            many,
                            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                          ),
                      ],
                    ),
                  ),
          ),
        ],
      ),
    );

    Widget overdue(Cuts? grip) => Tile(
      block: isLate ? (hues) => hues.coral : null,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(late)),
          Bars([
            for (final (key, metric, about) in due)
              Bar(
                strings.or('aging.$key', key),
                metric.isAvailable ? metric.decimal : null,
                about: about,
                isNotYet: metric.isEstimate,
              ),
          ], measure: Measure(currency: known?.currency, decimals: known?.displayDecimals ?? 3)),
        ],
      ),
    );

    if (due.isEmpty) return whole(null);

    return Gripping.isFor(context)
        ? Gripping(above: whole, below: overdue)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [whole(null), overdue(null)],
          );
  }
}
