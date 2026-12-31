/// One thing every office may be told, in its words: what it says, where that stands and how long it holds.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../closed_office.dart' show listOfActs;
import '../parts/moments.dart' show dayOf;
import '../studio/step_asks.dart' show ownWords;
import 'memory_words.dart';

/// A sentence of `workforce.memory.common`.
String commonSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    memorySay(strings, 'common.$key', args);

String commonTitle(Strings strings, Json one) => ownWords(strings, one, 'title') ?? '';

bool mayDo(Json one, String act) => listOfActs(one).contains(act);

/// The acts of one, each by its name, in the order they are wanted.
typedef CommonActs = List<(String, PageAct)> Function(Json one);

/// Its words, its source, its days and what may be done with it. Its title stands over it.
class CommonWords extends StatelessWidget {
  const CommonWords(this.one, {super.key, required this.acts, this.saysKind = false});

  final Json one;
  final CommonActs acts;

  /// Which kind it is, where it lies on no shelf that says so.
  final bool saysKind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final source = mapOf(one['source']);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final isOver = one['is_over'] == true;
    final days = [
      if (saysKind) memoryWord(strings, 'kind', one['kind']),
      commonSay(strings, 'asOf', {'day': dayOf(context, one['as_of'])}),
      if (one['valid_until'] != null && !isOver)
        commonSay(strings, 'until', {'day': dayOf(context, one['valid_until'])}),
    ];
    final its = acts(one);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        NameText(ownWords(strings, one, 'text') ?? '', style: context.type.bodyLarge),
        if (one['replaces_id'] != null && one['state'] == 'proposed')
          ProseText(commonSay(strings, 'replaces'), style: context.type.titleSmall),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            ProseText(
              [for (final (at, words) in days.indexed) at == 0 ? words : amidLine(words)]
                  .join(strings.isArabic ? '، ' : ', '),
              style: quiet,
            ),
            ProseText(
              commonSay(strings, 'from', {'name': isolated('${source['name'] ?? ''}')}),
              style: quiet,
            ),
            if (source['url'] case final String url)
              SelectableText(
                url,
                textDirection: TextDirection.ltr,
                textAlign: strings.isArabic ? TextAlign.right : TextAlign.left,
                style: quiet,
              ),
          ],
        ),
        if (its.isNotEmpty)
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              for (final (name, act) in its)
                Act(
                  act.label,
                  kind: name == 'approve'
                      ? ActKind.main
                      : name == 'correct'
                      ? ActKind.usual
                      : ActKind.plain,
                  onPressed: () => act.form!(context),
                ),
            ],
          ),
      ],
    );
  }
}
