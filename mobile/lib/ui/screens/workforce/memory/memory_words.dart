/// What the pages of the memory have in common. An item is told as the server tells it: which state it is in,
/// whether it is out of date and what may be done with it are never worked out here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart' show dayOf;
import '../parts/states.dart';
import '../studio/step_asks.dart' show ownWords;
import '../studio/studio_parts.dart' show thenAgain;
import '../workforce_links.dart';

/// The layers an office keeps itself. A wish of a person and what is public have pages of their own.
const keptLayers = ['company', 'work', 'employee'];
const itemKinds = [
  'fact',
  'instruction',
  'observation',
  'inference',
  'draft',
  'correction',
  'lesson',
];
const publicKinds = ['law', 'concept', 'observation', 'template'];
const itemVisibilities = ['office', 'department', 'close'];
const itemConfidences = ['high', 'medium', 'low'];
const itemStands = ['holds', 'coming', 'waiting', 'outdated', 'past', 'forgotten', 'all'];

/// A sentence of `workforce.memory`.
String memorySay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.memory.$key', args);

/// A word of the memory, and the general one where the server names something newer than this app.
String memoryWord(Strings strings, String group, Object? key) =>
    strings.or('workforce.memory.$group.$key', strings.or('workforce.memory.$group.other', '…'));

/// Whose an item is: the whole company, a department or one employee, by name.
String placeOfItem(Strings strings, Json item) {
  final layer = item['layer'];
  final its = switch (layer) {
    'work' => mapOrNull(item['department']),
    'employee' => mapOrNull(item['employee']),
    _ => null,
  };

  return its != null
      ? memorySay(strings, 'list.of.$layer', {'name': isolated(ownWords(strings, its) ?? '')})
      : layer == 'company'
      ? memorySay(strings, 'list.of.company')
      : memoryWord(strings, 'layer', layer);
}

/// What it is about, or what stands in the place of that where the words are not told.
String calledItem(Strings strings, Json item) => switch (item['about']) {
  final String about => isolated(about),
  _ => memorySay(strings, item['withheld'] == 'forgotten' ? 'list.removed' : 'list.closed'),
};

/// The way to whatever page of this app an address names, or null.
VoidCallback? anywhere(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final go =
      workforceLink(context, link, auth: auth, filters: filters) ??
      legalLink(context, link, auth: auth, filters: filters);

  return go == null ? null : () => thenAgain(context, go);
}

/// What is known in the order it was told, with what contradicts one another in one group.
List<List<Json>> besideWhatDisagrees(List<Json> known) {
  final byKey = {for (final one in known) one['key']: one};

  return [
    for (final one in known)
      if (byKey.containsKey(one['key']))
        () {
          final items = <Json>[];
          final next = <Object?>[one['key']];
          while (next.isNotEmpty) {
            final its = byKey.remove(next.removeAt(0));
            if (its == null) continue;
            items.add(its);
            next.addAll(listOf(its['says_otherwise']));
          }

          return items;
        }(),
  ];
}

/// A line that warns: something is late, flagged or cut. Told by its sign as well, and never by the colour alone.
class WarnLine extends StatelessWidget {
  const WarnLine(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme.bodySmall;
    final tone = PremierColors.of(context).warning;

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        // As high as one line of the words, so that it stands beside the first of them at every size of letters.
        SizedBox(
          height:
              MediaQuery.textScalerOf(context).scale(theme?.fontSize ?? 13) *
              (theme?.height ?? 1.4),
          child: UprightIcon(Signs.alert, size: 16, color: tone),
        ),
        Flexible(
          child: ProseText(
            words,
            style: theme?.copyWith(color: tone, fontWeight: FontWeight.w500),
          ),
        ),
      ],
    );
  }
}

/// One item of what is kept: what it is about, its words, and where it comes from and since when.
class KnowledgeRow extends StatelessWidget {
  const KnowledgeRow(this.item, {super.key, this.onTap, this.isStated = true, this.isThis = false});

  final Json item;
  final VoidCallback? onTap;

  /// Its state is said. Where all of a list hold, that is said by the list.
  final bool isStated;

  /// It is the one the page is about.
  final bool isThis;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, key, args);
    final source = mapOrNull(item['source']);
    final withheld = item['withheld'];
    final title = calledItem(strings, item);

    final body = Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 5,
        children: [
          ProseText(
            isThis ? '$title. ${word('item.now')}' : title,
            style: theme.titleMedium?.copyWith(
              fontSize: TypeStep.two,
              color: withheld != null
                  ? colors.muted
                  : onTap == null
                  ? null
                  : colors.brand,
            ),
          ),
          if (isStated) StateMark(StateOf.knowledge, item['state']),
          withheld != null
              ? QuietLine(word('withheld.$withheld'))
              : ProseText(isolated('${item['text'] ?? ''}')),
          if (item['out_of_date'] != null)
            WarnLine(memoryWord(strings, 'outOfDate', item['out_of_date'])),
          if (listOf(item['flags']).isNotEmpty && withheld == null) WarnLine(word('flagged')),
          QuietLine(
            [
              memoryWord(strings, 'kind', item['kind']),
              placeOfItem(strings, item),
              if (source != null)
                switch (source['title']) {
                  final String title => isolated(title),
                  _ => memoryWord(strings, 'source', source['kind']),
                }
              else
                memoryWord(strings, 'authority', item['authority']),
              word('list.seen', {'day': dayOf(context, item['observed_on'])}),
              if (item['state'] == 'coming')
                word('list.from', {'day': dayOf(context, item['valid_from'])}),
              if (item['valid_until'] != null)
                word('list.until', {'day': dayOf(context, item['valid_until'])}),
              if (item['hold'] != null) word('list.held'),
            ].join(strings.isArabic ? '، ' : ', '),
          ),
        ],
      ),
    );

    return onTap == null
        ? body
        : Semantics(
            button: true,
            child: InkWell(onTap: onTap, child: body),
          );
  }
}
