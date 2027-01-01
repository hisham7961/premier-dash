/// What waits longest to be kept, whole as its own page shows it, with the answer under it. The others that wait are one
/// press away.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/moments.dart';
import 'memory_acts.dart';
import 'memory_words.dart';

class WaitsToBeKept extends StatelessWidget {
  const WaitsToBeKept(
    this.waiting,
    this.memory, {
    super.key,
    required this.count,
    required this.open,
    required this.onAll,
    this.grip,
  });

  /// Those the server named, and how many there are.
  final List<Json> waiting;
  final int count;
  final MemoryRepository memory;
  final VoidCallback? Function(Object? id) open;
  final VoidCallback onAll;
  final Cuts? grip;

  /// The one of the longest wait.
  static Json longest(List<Json> waiting) => waiting.reduce((a, b) {
    final order = '${a['said_at']}'.compareTo('${b['said_at']}');

    // Said in the same moment: the one that was written down first.
    return (order == 0 ? idOf(a['id']).compareTo(idOf(b['id'])) : order) <= 0 ? a : b;
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final first = longest(waiting);
    // Beside the lead of a wide window the next two stand under it by name.
    final next = MediaQuery.sizeOf(context).width < Sides.window
        ? const <Json>[]
        : [...waiting.where((one) => one != first).take(2)];
    final acts = [
      for (final (name, act) in namedItemActs(strings, memory, first))
        if (name == 'approve' || name == 'refuse') (name, act),
    ];

    return Tile(
      // Lime is for a step this reader can take now.
      rank: acts.isEmpty ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(memorySay(strings, 'list.stands.waiting'))),
            ItemWords(first, open: open(first['id'])),
            if (acts.isNotEmpty)
              Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final (name, act) in acts)
                    Act(
                      act.label,
                      kind: name == 'approve' ? ActKind.main : ActKind.plain,
                      onPressed: () => act.form!(context),
                    ),
                ],
              ),
            for (final one in next)
              EntryRow(
                name: calledItem(strings, one),
                about: one['withheld'] == null
                    ? '${one['text'] ?? ''}'
                    : memorySay(strings, 'withheld.${one['withheld']}'),
                goesOn: true,
                onTap: open(one['id']),
              ),
            if (count > 1 + next.length)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink(
                  strings.plural('workforce.memory.layers.waiting', count),
                  onPressed: onAll,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// What it is about, its words, and all that a decision on it rests on.
class ItemWords extends StatelessWidget {
  const ItemWords(this.item, {super.key, this.open});

  final Json item;
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final withheld = item['withheld'];
    final source = mapOrNull(item['source']);
    final by = mapOf(item['said_by'])['name'];
    final name = calledItem(strings, item);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (open case final go?)
          Semantics(
            button: true,
            child: InkWell(
              onTap: go,
              child: Row(
                spacing: Space.two,
                children: [
                  Expanded(child: NameText(name, style: context.type.titleLarge)),
                  const Icon(Signs.onward, size: TypeStep.four),
                ],
              ),
            ),
          )
        else
          NameText(name, style: context.type.titleLarge),
        withheld != null
            ? ProseText(memorySay(strings, 'withheld.$withheld'), style: quiet)
            : NameText('${item['text'] ?? ''}', style: context.type.bodyLarge),
        if (listOf(item['flags']).isNotEmpty && withheld == null)
          ProseText(memorySay(strings, 'flagged'), style: context.type.titleSmall),
        if (item['out_of_date'] != null)
          ProseText(
            memoryWord(strings, 'outOfDate', item['out_of_date']),
            style: context.type.titleSmall,
          ),
        ProseText(
          [
            memoryWord(strings, 'kind', item['kind']),
            placeInLine(strings, item),
            if (source != null)
              source['title'] is String
                  ? isolated('${source['title']}')
                  : amidLine(memoryWord(strings, 'source', source['kind'])),
            if (item['confidence'] != null)
              '${memorySay(strings, 'act.confidence')}: ${amidLine(memoryWord(strings, 'confidence', item['confidence']))}',
            if (item['valid_until'] != null)
              amidLine(
                memorySay(strings, 'list.until', {'day': dayInRow(context, item['valid_until'])}),
              ),
          ].join(strings.isArabic ? '، ' : ', '),
          style: quiet,
        ),
        ProseText(
          memorySay(strings, 'item.said', {
            'name': isolated('${by ?? memorySay(strings, 'item.nobody')}'),
            'when': momentInRow(context, item['said_at']),
          }),
          style: quiet,
        ),
      ],
    );
  }
}
