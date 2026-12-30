/// How somebody looks in the office: a face, and the colours they wear there.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';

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
  const LookField({super.key, required this.label, required this.look, required this.onChanged});

  final String label;

  /// `{cast, cloth, accent}`, or null where nobody has chosen.
  final Json? look;
  final ValueChanged<Json> onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('workforce.parts.look.$key', args);
    List<(String, String, String?)> colours(List<String> all) => [
      for (final one in all) (one, word('colours.$one'), null),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        Text(label, style: Theme.of(context).textTheme.labelLarge),
        Wrap(
          spacing: 10,
          runSpacing: 10,
          children: [
            for (final (at, MapEntry(:key, value: (shape, dress, cloth, accent)))
                in officeCast.entries.indexed)
              _Face(
                cast: key,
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
        ),
        if (look?['cast'] != null) ...[
          ChoiceField(
            label: word('cloth'),
            value: look!['cloth'] as String?,
            choices: colours(officeCloths),
            required: true,
            onChanged: (cloth) => onChanged({...look!, 'cloth': cloth}),
          ),
          ChoiceField(
            label: word('accent'),
            value: look!['accent'] as String?,
            choices: colours(officeAccents),
            required: true,
            onChanged: (accent) => onChanged({...look!, 'accent': accent}),
          ),
        ],
      ],
    );
  }
}

class _Face extends StatelessWidget {
  const _Face({
    required this.cast,
    required this.isChosen,
    required this.says,
    required this.onTap,
  });

  final String cast;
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
                child: Image.asset('assets/office/faces/$cast.webp', width: 54, height: 54),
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
