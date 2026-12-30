/// The name of a page, and under it whose records it reads. The two are read in one glance, and the line under the
/// name is pressed to change it, so that no row of the page is spent on it.
library;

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

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final (:label, :value, :onTap) = whose;
    // The head gives its words no height of their own to stop at.
    final beneath =
        MediaQuery.textScalerOf(context).clamp(maxScaleFactor: HeadBar.most).scale(TypeStep.zero) *
            1.35 +
        Space.two;

    return Column(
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
                  padding: const EdgeInsets.only(top: 2, bottom: 6),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.one,
                    children: [
                      Flexible(
                        child: Text(
                          value,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: context.type.bodySmall?.copyWith(
                            fontSize: TypeStep.zero,
                            height: 1.35,
                            color: shades.text2,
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
  }
}
