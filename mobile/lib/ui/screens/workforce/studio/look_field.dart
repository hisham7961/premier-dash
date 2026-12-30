/// How somebody looks in the office: a face, and the colours they wear there.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../office/office_kit.dart';
import '../../../widgets/primitives.dart';

/// Shape, dress, and the cloth and the accent that suit a face best: `resources/office/cast.json`, which the
/// server and the picture of the office read as well. `workforce_studio_test.dart` holds the two together.
const officeCast = <String, (String shape, String dress, String cloth, String accent)>{
  'w01': ('woman', 'suit', 'navy', 'white'),
  'w02': ('woman', 'suit', 'black', 'white'),
  'w03': ('woman', 'smart', 'charcoal', 'white'),
  'w04': ('woman', 'suit', 'slate', 'white'),
  'w05': ('woman', 'suit', 'charcoal', 'silver'),
  'w06': ('woman', 'headscarf', 'navy', 'sand'),
  'w07': ('woman', 'headscarf', 'black', 'silver'),
  'm01': ('man', 'suit', 'navy', 'silver'),
  'm02': ('man', 'suit', 'charcoal', 'teal'),
  'm03': ('man', 'suit', 'navy', 'sky'),
  'm04': ('man', 'smart', 'charcoal', 'white'),
  'm05': ('man', 'suit', 'charcoal', 'sky'),
  'm06': ('man', 'smart', 'charcoal', 'white'),
  'm07': ('man', 'gulf', 'ivory', 'white'),
  'm08': ('man', 'gulf', 'ivory', 'rose'),
};
const officeCloths = ['navy', 'charcoal', 'sand', 'slate', 'olive', 'burgundy', 'ivory', 'black'];
const officeAccents = ['teal', 'white', 'sky', 'sand', 'rose', 'silver'];

class LookField extends StatelessWidget {
  const LookField({
    super.key,
    required this.label,
    required this.look,
    required this.onChanged,
    this.figure,
  });

  final String label;

  /// `{cast, cloth, accent}`, or null where nobody has chosen.
  final Json? look;
  final ValueChanged<Json> onChanged;

  /// Whoever wears it, at their full height: they stand beside the colours, so that a choice is seen where it is made.
  final Widget? figure;

  /// Fifteen faces are three whole rows.
  static const _abreast = 5;

  /// Three swatches abreast.
  static const _besides = 3 * _Swatch.reach;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('workforce.parts.look.$key', args);

    final faces = LayoutBuilder(
      builder: (context, box) {
        const gap = Space.one;
        final wide = ((box.maxWidth - (_abreast - 1) * gap) / _abreast).floorToDouble();

        return Wrap(
          spacing: gap,
          runSpacing: gap,
          children: [
            for (final (at, MapEntry(:key, value: (shape, dress, cloth, accent)))
                in officeCast.entries.indexed)
              _Face(
                cast: key,
                size: wide.clamp(_Swatch.reach, 76),
                isChosen: look?['cast'] == key,
                says: word('face', {
                  'n': at + 1,
                  'shape': word('shapes.$shape'),
                  'dress': word('dress.$dress'),
                }),
                // Somebody else begins in what suits them.
                onTap: () => onChanged({'cast': key, 'cloth': cloth, 'accent': accent}),
              ),
          ],
        );
      },
    );
    final colours = [
      if (look?['cast'] != null) ...[
        _Colours(
          label: word('cloth'),
          all: officeCloths,
          chosen: look!['cloth'] as String?,
          tone: (kit) => kit.cloth,
          word: (one) => word('colours.$one'),
          onChanged: (cloth) => onChanged({...look!, 'cloth': cloth}),
        ),
        _Colours(
          label: word('accent'),
          all: officeAccents,
          chosen: look!['accent'] as String?,
          tone: (kit) => kit.accent,
          word: (one) => word('colours.$one'),
          onChanged: (accent) => onChanged({...look!, 'accent': accent}),
        ),
      ],
    ];

    if (figure case final figure?) {
      return Semantics(
        container: true,
        explicitChildNodes: true,
        label: label,
        child: LayoutBuilder(
          builder: (context, box) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              // The figure keeps the width of a person; with large letters the names want the whole line.
              if (box.maxWidth >= 2 * _besides - Space.six &&
                  MediaQuery.textScalerOf(context).scale(10) <= 13)
                Row(
                  spacing: Space.three,
                  children: [
                    Expanded(child: figure),
                    SizedBox(
                      width: _besides,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: Space.four,
                        children: colours,
                      ),
                    ),
                  ],
                )
              else ...[
                figure,
                ...colours,
              ],
              faces,
            ],
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Text(label, style: Theme.of(context).textTheme.labelLarge),
        faces,
        ...colours,
      ],
    );
  }
}

/// One colour of what is worn, chosen by the colour itself: what is chosen is named beside what it is for.
class _Colours extends StatelessWidget {
  const _Colours({
    required this.label,
    required this.all,
    required this.chosen,
    required this.tone,
    required this.word,
    required this.onChanged,
  });

  final String label;
  final List<String> all;
  final String? chosen;
  final Color Function(String key) Function(OfficeKit kit) tone;
  final String Function(String key) word;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      Text(label, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      if (chosen case final chosen?) Text(word(chosen), style: context.type.titleSmall),
      FutureBuilder<OfficeKit>(
        future: OfficeKit.shared(),
        builder: (context, kit) => Wrap(
          children: [
            for (final one in all)
              _Swatch(
                says: word(one),
                // The colour the figure is dyed in, out of the same file.
                color: switch (kit.data) {
                  final kit? => tone(kit)(one),
                  null => context.shades.line,
                },
                isChosen: one == chosen,
                onTap: () => onChanged(one),
              ),
          ],
        ),
      ),
    ],
  );
}

class _Swatch extends StatelessWidget {
  const _Swatch({
    required this.says,
    required this.color,
    required this.isChosen,
    required this.onTap,
  });

  /// As wide and as high as a finger wants it.
  static const reach = 48.0;

  final String says;
  final Color color;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;

    return Semantics(
      label: says,
      inMutuallyExclusiveGroup: true,
      checked: isChosen,
      button: true,
      child: InkResponse(
        onTap: onTap,
        radius: reach / 2,
        child: Container(
          width: reach,
          height: reach,
          padding: const EdgeInsets.all(Space.one),
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            border: isChosen ? Border.all(color: shades.text, width: 2) : null,
          ),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: color,
              shape: BoxShape.circle,
              // Ivory on a light ground and black on a dark one keep an edge.
              border: Border.all(color: shades.text3.withValues(alpha: 0.5)),
            ),
            child: isChosen
                ? UprightIcon(
                    Signs.check,
                    size: 18,
                    color: color.computeLuminance() > 0.3 ? Shades.light.text : Shades.dark.text,
                  )
                : null,
          ),
        ),
      ),
    );
  }
}

class _Face extends StatelessWidget {
  const _Face({
    required this.cast,
    required this.size,
    required this.isChosen,
    required this.says,
    required this.onTap,
  });

  final String cast;
  final double size;
  final bool isChosen;
  final String says;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return Semantics(
      label: says,
      inMutuallyExclusiveGroup: true,
      checked: isChosen,
      button: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(Corner.inner),
            color: isChosen ? colors.brand : null,
          ),
          child: Stack(
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(Corner.inner),
                child: Image.asset(
                  'assets/office/faces/$cast.webp',
                  width: size - 8,
                  height: size - 8,
                ),
              ),
              // The one that is chosen is told by a mark as well as by its edge.
              if (isChosen)
                PositionedDirectional(
                  top: 0,
                  start: 0,
                  child: ExcludeSemantics(
                    child: DecoratedBox(
                      decoration: BoxDecoration(color: colors.brand, shape: BoxShape.circle),
                      child: Padding(
                        padding: const EdgeInsets.all(2),
                        child: UprightIcon(Signs.check, size: 16, color: context.shades.tile),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
