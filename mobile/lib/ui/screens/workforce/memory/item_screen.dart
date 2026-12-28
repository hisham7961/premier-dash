/// One thing the office remembers: its words and how they stand, where they come from, what was said before, what
/// was made from it, who was told of it, and what may be done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/record.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart' show dayOf, momentOf;
import '../parts/states.dart';
import '../studio/step_asks.dart' show listed, ownWords;
import '../studio/studio_parts.dart' show factOr, linesCard;
import '../workforce_page.dart';
import 'memory_acts.dart';
import 'memory_words.dart';

class MemoryItemScreen extends StatefulWidget {
  const MemoryItemScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.item,
  });

  final AuthController auth;
  final FiltersController filters;
  final int item;

  @override
  State<MemoryItemScreen> createState() => _MemoryItemScreenState();
}

class _MemoryItemScreenState extends State<MemoryItemScreen> {
  final _foot = FootActs();
  String? _name;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.memoryItem',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final strings = Strings.of(context);
      final memory = MemoryRepository(subject.desk);

      return [
        RecordSection(
          missing: memorySay(strings, 'item.gone'),
          load: () async {
            final item = await memory.item(widget.item);
            final name = calledItem(strings, item);
            if (mounted && name != _name) setState(() => _name = name);

            return item;
          },
          builder: (context, item) => SaysItsActs(
            _foot,
            acts: itemActs(strings, memory, item),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: _parts(context, strings, item, subject.desk.office!),
            ),
          ),
        ),
      ];
    },
  );

  VoidCallback? _to(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  List<Widget> _parts(BuildContext context, Strings strings, Json item, int office) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    VoidCallback? of(Object? id) => id == null ? null : _to('/workforce/memory/$id?office=$office');
    final history = rowsOf(item['history']);
    final made = rowsOf(item['made_from_it']);
    final use = mapOrNull(item['use']);
    final times = (use?['times'] as num? ?? 0).toInt();

    return [
      _standing(context, strings, item, of),
      linesCard(word('source'), _source(context, strings, item)),
      linesCard(word('about'), [_facts(context, strings, item)]),
      RowsCard(
        title: word('history'),
        note: history.length > 1 ? word('historyNote') : null,
        empty: word('onlyOne'),
        rows: [
          if (history.length > 1)
            for (final one in history)
              KnowledgeRow(
                one,
                isThis: one['id'] == item['id'],
                onTap: one['id'] == item['id'] ? null : of(one['id']),
              ),
        ],
      ),
      RowsCard(
        title: word('made'),
        empty: word('madeNone'),
        rows: [
          for (final one in made)
            RowTile(
              title: switch (one['about']) {
                final String about => isolated(about),
                _ => word('madeClosed'),
              },
              lines: [memoryWord(strings, 'kind', one['kind'])],
              onTap: of(one['id']),
            ),
        ],
      ),
      if (use != null)
        RowsCard(
          title: word('use'),
          note: times == 0 ? null : strings.plural('workforce.memory.item.times', times),
          empty: word('useNone'),
          rows: [
            for (final one in rowsOf(use['last']))
              RowTile(title: _toldTo(strings, one), lines: [momentOf(context, one['at'])]),
          ],
          foot: [
            if (times > 0)
              if (_to('/workforce/memory?part=reads&knowledge_id=${item['id']}&office=$office')
                  case final open?)
                LinkLine(word('allReads'), open),
          ],
        ),
    ];
  }

  static String _toldTo(Strings strings, Json one) {
    final by = isolated('${mapOf(one['by'])['name'] ?? memorySay(strings, 'item.nobody')}');
    final through = mapOrNull(one['through']);

    return through == null
        ? by
        : memorySay(strings, 'item.through', {
            'name': isolated(ownWords(strings, through) ?? ''),
            'person': by,
          });
  }

  Widget _standing(
    BuildContext context,
    Strings strings,
    Json item,
    VoidCallback? Function(Object? id) of,
  ) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    final (ended, forgotten, hold) = (
      mapOrNull(item['ended']),
      mapOrNull(item['forgotten']),
      mapOrNull(item['hold']),
    );
    Map<String, Object?> at(Json one) => {'when': momentOf(context, one['at'])};
    String why(Json one) => one['why'] is String ? ' ${isolated('${one['why']}')}' : '';

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          StateMark(StateOf.knowledge, item['state']),
          item['withheld'] == null
              ? QuoteText('${item['text'] ?? ''}')
              : QuietLine(memorySay(strings, 'withheld.${item['withheld']}')),
          if (item['state'] == 'proposed') ProseText(word('waitsFor')),
          if (item['out_of_date'] != null)
            WarnLine(memoryWord(strings, 'outOfDate', item['out_of_date'])),
          if (listOf(item['flags']).isNotEmpty && item['withheld'] == null)
            WarnLine(memorySay(strings, 'flagged')),
          if (ended != null) ProseText('${word('ended', at(ended))}.${why(ended)}'),
          if (item['replaced_by_id'] != null) ...[
            ProseText(word('replacedBy')),
            if (of(item['replaced_by_id']) case final open?) LinkLine(word('readNow'), open),
          ],
          if (forgotten != null)
            ProseText(
              word('forgotten', {
                ...at(forgotten),
                'why': word('forgottenWhy.${forgotten['why']}'),
              }),
            ),
          if (hold != null) ProseText('${word('holdOn', at(hold))}${why(hold)}'),
        ],
      ),
    );
  }

  List<Widget> _source(BuildContext context, Strings strings, Json item) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    final source = mapOrNull(item['source']);
    final (then, now) = (source?['version'], source?['version_now']);
    final open = _to(
      source?['kind'] == 'knowledge'
          ? '/workforce/memory/${source?['id']}'
          : source?['link'] as String?,
    );
    final (order, decision) = (item['order_id'], item['decision_id']);
    if (source == null && order == null && decision == null) {
      return [
        QuietLine(
          item['withheld'] == null
              ? word('noSource')
              : memorySay(strings, 'withheld.${item['withheld']}'),
        ),
      ];
    }

    return [
      if (source != null) ...[
        FactRow(word('sourceKind'), value: memoryWord(strings, 'source', source['kind'])),
        ?factOr(
          word('sourceName'),
          source['title'] is String ? isolated('${source['title']}') : null,
        ),
        if (source['on'] != null) FactRow(word('sourceOn'), value: dayOf(context, source['on'])),
        if (then != null && now != null && then != now)
          WarnLine(word('sourceMoved', {'now': isolated('$now'), 'then': isolated('$then')})),
        if (open != null) LinkLine(word('openSource'), open),
      ],
      for (final (label, id, path) in [
        ('order', order, '/workforce/work/$order'),
        ('decision', decision, '/strategy/decisions/$decision'),
      ])
        if (id != null)
          switch (_to(path)) {
            final go? => LinkLine('${word(label)}: ${isolated('$id')}', go),
            _ => FactRow(word(label), value: '$id'),
          },
    ];
  }

  Widget _facts(BuildContext context, Strings strings, Json item) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    final decided = mapOrNull(item['decided']);
    String? day(Object? on) => on == null ? null : dayOf(context, on);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FactRow(word('kind'), value: memoryWord(strings, 'kind', item['kind'])),
        FactRow(word('for'), value: placeOfItem(strings, item)),
        FactRow(word('visibility'), value: memoryWord(strings, 'visibility', item['visibility'])),
        FactRow(word('authority'), value: memoryWord(strings, 'authority', item['authority'])),
        if (item['confidence'] != null)
          FactRow(word('confidence'), value: memoryWord(strings, 'confidence', item['confidence'])),
        ?factOr(
          word('appliesTo'),
          item['applies_to'] is String ? isolated('${item['applies_to']}') : null,
        ),
        ?factOr(
          word('knownAs'),
          [for (final one in listOf(item['known_as'])) isolated('$one')]
              .join(strings.isArabic ? '، ' : ', '),
        ),
        ?factOr(word('observed'), day(item['observed_on'])),
        ?factOr(word('validFrom'), day(item['valid_from'])),
        FactRow(word('validUntil'), value: day(item['valid_until']) ?? word('noEnd')),
        ?factOr(word('needs'), listed(context, item['needs'])),
        if (decided != null) ...[
          FactRow(
            word('decided'),
            value: word(decided['by_rule'] == true ? 'byRule' : 'decidedBy', {
              'name': isolated('${mapOf(decided['by'])['name'] ?? word('nobody')}'),
              'when': momentOf(context, decided['at']),
            }),
          ),
          if (decided['note'] case final String note) ProseText(isolated(note)),
        ],
        const SizedBox(height: 8),
        QuietLine(
          word('said', {
            'when': momentOf(context, item['said_at']),
            'name': isolated(ownWords(strings, item['said_by']) ?? word('nobody')),
          }),
        ),
      ],
    );
  }
}
