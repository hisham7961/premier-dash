/// The name of a page, and under it whose records it reads. The two are read in one glance, and the line under the
/// name is pressed to change it, so that no row of the page is spent on it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';

/// What is chosen, in words, what the choice is called, and the press that changes it: null where there is nothing else.
typedef HeadChoice = ({String label, String value, VoidCallback? onTap});

class TitleOfWhom extends StatelessWidget {
  const TitleOfWhom(this.title, this.whose, {super.key});

  final String title;
  final HeadChoice whose;

  /// A name that needs more than two lines is set this much smaller before it is cut off.
  static const _least = 0.75;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final shades = context.shades;
      final (:label, :value, :onTap) = whose;
      final style = context.type.bodySmall?.copyWith(
        fontSize: TypeStep.zero,
        height: 1.2,
        color: shades.text2,
      );
      final scaler = MediaQuery.textScalerOf(context);
      final width = room.maxWidth - (onTap == null ? 0 : 14 + Space.one);

      double wide(Iterable<String> words) {
        final line = TextPainter(
          text: TextSpan(text: words.join(' '), style: style),
          textDirection: Directionality.of(context),
          textScaler: scaler,
        )..layout();
        final width = line.width;
        line.dispose();

        return width;
      }

      final words = value.split(' ');
      final isOneLine = words.length < 2 || wide(words) <= width;
      // As wide as the longer of two lines where they are most alike.
      final needed = isOneLine
          ? width
          : [
                  for (var at = 1; at < words.length; at++)
                    math.max(wide(words.take(at)), wide(words.skip(at))),
                ].reduce(math.min) +
                1;
      final name = Text(value, maxLines: isOneLine ? 1 : 2, overflow: TextOverflow.ellipsis);
      // The head gives its words no height of their own to stop at.
      final beneath = scaler.scale(TypeStep.zero) * 1.2 * (isOneLine ? 1 : 2) + Space.two;

      final both = Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ConstrainedBox(
            constraints: BoxConstraints(maxHeight: HeadBar.heightOf(context) - beneath),
            child: ScreenTitle(title),
          ),
          Semantics(
            container: true,
            button: onTap != null,
            label: '$label: $value',
            onTap: onTap,
            child: Tooltip(
              message: '$label: $value',
              excludeFromSemantics: true,
              child: InkWell(
                onTap: onTap,
                excludeFromSemantics: true,
                borderRadius: BorderRadius.circular(Corner.inner),
                child: ExcludeSemantics(
                  child: Padding(
                    padding: EdgeInsets.only(top: 2, bottom: isOneLine ? 6 : 2),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        Flexible(
                          child: DefaultTextStyle.merge(
                            style: style,
                            child: isOneLine
                                ? name
                                : needed <= width
                                ? SizedBox(width: needed, child: name)
                                : FittedBox(
                                    fit: BoxFit.scaleDown,
                                    alignment: AlignmentDirectional.centerStart,
                                    child: SizedBox(
                                      width: math.min(needed, width / _least),
                                      child: name,
                                    ),
                                  ),
                          ),
                        ),
                        if (onTap != null) Icon(Signs.down, size: 14, color: shades.text2),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      );
      if (onTap == null) return both;

      // The line alone is lower than a finger: the name of the page over it takes the press as well.
      return GestureDetector(
        behavior: HitTestBehavior.opaque,
        excludeFromSemantics: true,
        onTap: onTap,
        child: both,
      );
    },
  );
}
