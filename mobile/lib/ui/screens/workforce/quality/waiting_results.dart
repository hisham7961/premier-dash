/// What waits for a review, drawn as itself: a face for each result the server names, of whoever made it, and a bare
/// place for each it only counts. The reader's own stand on lime.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import 'review_parts.dart' show titleOfReview, waitsFor;

class WaitingResults extends StatelessWidget {
  const WaitingResults(
    this.named, {
    super.key,
    required this.all,
    required this.reader,
    required this.tap,
  });

  /// Those the server names. A press on one opens it.
  final List<Json> named;

  /// How many there are of them together.
  final int all;

  /// Whose own are told apart: `u1`.
  final String reader;
  final Tap tap;

  static const double _place = 44;

  /// So many lines of places say how many they are. What has no place there is said by its number in the last one.
  static const _lines = 3;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final strings = Strings.of(context);
      final beside = ((room.maxWidth + Space.two) / (_place + Space.two)).floor();
      final free = all - named.length;
      final hasEach = all <= beside * _lines;
      final bare = hasEach ? free : math.min(1, free);
      final toAll = tap('/workforce/quality/reviews?state=waiting');

      return Wrap(
        spacing: Space.two,
        runSpacing: Space.two,
        children: [
          for (final one in named)
            _Place(
              says: together(strings, [
                titleOfReview(strings, one),
                nameOrNobody(strings, one['made_by']),
              ]),
              onTap: tap(one['to'] as String?),
              ground: waitsFor(one, reader) ? context.hues.lime.hue : null,
              child: switch (Somebody.from(one['made_by'])) {
                final who? => WhoFace(who, size: _place - Space.two, isMarked: false),
                null => null,
              },
            ),
          // What is only counted leads to all of them, and is heard once.
          for (var at = 0; at < bare; at++)
            _Place(
              says: at == 0 ? strings.plural('workforce.quality.overview.more', free) : null,
              onTap: toAll,
              ground: context.shades.up,
              child: hasEach
                  ? null
                  : Center(
                      child: Text(
                        '\u200e+$free',
                        textDirection: TextDirection.ltr,
                        textScaler: TextScaler.noScaling,
                        style: context.type.titleSmall,
                      ),
                    ),
            ),
        ],
      );
    },
  );
}

class _Place extends StatelessWidget {
  const _Place({this.says, this.onTap, this.ground, this.child});

  final String? says;
  final VoidCallback? onTap;
  final Color? ground;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final place = SizedBox.square(
      dimension: WaitingResults._place,
      child: DecoratedBox(
        decoration: BoxDecoration(color: ground, borderRadius: BorderRadius.circular(Corner.small)),
        child: Center(child: child),
      ),
    );

    return says == null
        ? ExcludeSemantics(
            child: GestureDetector(onTap: onTap, child: place),
          )
        : Semantics(
            label: says,
            button: onTap != null,
            onTap: onTap,
            excludeSemantics: true,
            child: InkWell(
              onTap: onTap,
              borderRadius: BorderRadius.circular(Corner.small),
              child: place,
            ),
          );
  }
}
