/// One thing the office remembers: its words and how they stand, where they come from, what was said before, what
/// was made from it, who was told of it, and what may be done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart';
import '../academy/led_list.dart' show LedPair;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart' show dayOf, momentInRow, momentOf;
import '../parts/states.dart';
import '../studio/step_asks.dart' show listed, ownWords;
import '../studio/studio_parts.dart' show factOr;
import '../workforce_page.dart';
import 'life_of_it.dart';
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
    hasSides: true,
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
            isQuiet: namedItemActs(strings, memory, item).any((one) => _answers.contains(one.$1)),
            // The answer it waits for stands on the piece that says so.
            acts: [
              for (final (name, act) in namedItemActs(strings, memory, item))
                if (!_answers.contains(name)) act,
            ],
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: _parts(context, strings, memory, item, subject.desk.office!),
            ),
          ),
        ),
      ];
    },
  );

  VoidCallback? _to(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  static const _answers = {'approve', 'refuse'};

  List<Widget> _parts(
    BuildContext context,
    Strings strings,
    MemoryRepository memory,
    Json item,
    int office,
  ) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    VoidCallback? of(Object? id) => id == null ? null : _to('/workforce/memory/$id?office=$office');
    final history = rowsOf(item['history']);
    final made = rowsOf(item['made_from_it']);
    final use = mapOrNull(item['use']);
    final times = (use?['times'] as num? ?? 0).toInt();
    final answers = [
      for (final (name, act) in namedItemActs(strings, memory, item))
        if (_answers.contains(name)) (name, act),
    ];
    final between = _between(context, strings, item);
    Widget lead(Cuts? grip) => _sentence(strings, item, grip);
    Widget way(Cuts? grip) => _inTheWay(strings, item, between, answers, of, grip);
    Widget told(Cuts? grip) => _told(strings, item, use!, times, office, grip);
    final isBetween = between.isNotEmpty || answers.isNotEmpty;

    return [
      if (isBetween)
        LedPair(isBeside: true, above: lead, below: way)
      else if (times > 0)
        LedPair(isBeside: true, above: lead, below: told)
      else
        lead(null),
      if (isBetween && times > 0) told(null),
      _whoseWord(context, strings, item),
      _facts(strings, item, [
        if (history.length < 2) word('onlyOne'),
        if (made.isEmpty) word('madeNone'),
        if (use != null && times == 0) word('useNone'),
      ]),
      if (history.length > 1)
        RowPanel(
          title: word('history'),
          about: word('historyNote'),
          children: [
            for (final one in history)
              KnowledgeRow(
                one,
                isThis: one['id'] == item['id'],
                onTap: one['id'] == item['id'] ? null : of(one['id']),
              ),
          ],
        ),
      if (made.isNotEmpty)
        RowPanel(
          title: word('made'),
          children: [
            for (final one in made)
              EntryRow(
                name: switch (one['about']) {
                  final String about => isolated(about),
                  _ => word('madeClosed'),
                },
                about: memoryWord(strings, 'kind', one['kind']),
                onTap: of(one['id']),
              ),
          ],
        ),
    ];
  }

  /// The sentence itself, as large as its length allows, over the days it held.
  Widget _sentence(Strings strings, Json item, Cuts? grip) => Tile(
    rank: Rank.lead,
    title: [
      memoryWord(strings, 'kind', item['kind']),
      placeInLine(strings, item),
    ].join(strings.isArabic ? '، ' : ', '),
    grip: grip,
    child: Builder(
      builder: (context) {
        final text = '${item['text'] ?? ''}';
        final life = LifeOfIt(item);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            // That it waits is the name of the piece below.
            if (!const {'approved', 'proposed'}.contains(item['state']))
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: StateMark(StateOf.knowledge, item['state']),
              ),
            if (item['withheld'] == null)
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: NameText(
                  text,
                  style: text.length > 160
                      ? context.type.titleLarge
                      : FigureSize.head.words(context),
                ),
              )
            else
              ProseText(
                memorySay(strings, 'withheld.${item['withheld']}'),
                style: context.type.titleLarge,
              ),
            life,
            // The piece below grips into this foot, so that no day is cut by it.
            if (grip != null) const SizedBox(height: Space.seven),
          ],
        );
      },
    ),
  );

  /// What stands between it and being relied on, in the words of the page.
  List<String> _between(BuildContext context, Strings strings, Json item) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    final (ended, forgotten, hold) = (
      mapOrNull(item['ended']),
      mapOrNull(item['forgotten']),
      mapOrNull(item['hold']),
    );
    Map<String, Object?> at(Json one) => {'when': momentOf(context, one['at'])};
    String why(Json one) => one['why'] is String ? ' ${isolated('${one['why']}')}' : '';

    return [
      if (item['state'] == 'proposed') word('waitsFor'),
      if (item['out_of_date'] != null) memoryWord(strings, 'outOfDate', item['out_of_date']),
      if (listOf(item['flags']).isNotEmpty && item['withheld'] == null)
        memorySay(strings, 'flagged'),
      if (item['replaced_by_id'] != null) word('replacedBy'),
      if (ended != null) '${word('ended', at(ended))}.${why(ended)}',
      if (forgotten != null)
        word('forgotten', {...at(forgotten), 'why': word('forgottenWhy.${forgotten['why']}')}),
      if (hold != null) '${word('holdOn', at(hold))}${why(hold)}',
    ];
  }

  /// Lime where this reader can answer now, teal where a correction leads on, and amber for what is to be watched.
  Widget _inTheWay(
    Strings strings,
    Json item,
    List<String> between,
    List<(String, PageAct)> answers,
    VoidCallback? Function(Object? id) of,
    Cuts? grip,
  ) {
    final next = of(item['replaced_by_id']);
    final head = memorySay(
      strings,
      item['state'] == 'proposed' ? 'list.stands.waiting' : 'item.readFirst',
    );
    final child = Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(head)),
          for (final (at, said) in between.indexed)
            ProseText(said, style: at == 0 ? context.type.titleLarge : context.type.bodyMedium),
          if (next != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(memorySay(strings, 'item.readNow'), onPressed: next),
            ),
          if (answers.isNotEmpty)
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final (name, act) in answers)
                  Act(
                    act.label,
                    kind: name == 'approve' ? ActKind.main : ActKind.plain,
                    onPressed: () => act.form!(context),
                  ),
              ],
            ),
        ],
      ),
    );

    return answers.isNotEmpty
        ? Tile(rank: Rank.signal, grip: grip, child: child)
        : Tile(block: (hues) => next != null ? hues.teal : hues.amber, grip: grip, child: child);
  }

  /// How often it was told, to whom last, and the way to the whole log.
  Widget _told(Strings strings, Json item, Json use, int times, int office, Cuts? grip) {
    final log = _to('/workforce/memory?part=reads&knowledge_id=${item['id']}&office=$office');

    return Tile(
      block: (hues) => hues.orchid,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(memorySay(strings, 'item.use'))),
            Text(
              strings.plural('workforce.memory.item.times', times),
              style: context.type.headlineMedium,
            ),
            for (final one in rowsOf(use['last']))
              EntryRow(name: _toldTo(strings, one), about: momentInRow(context, one['at'])),
            if (log != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(memorySay(strings, 'item.allReads'), onPressed: log),
              ),
          ],
        ),
      ),
    );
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

  /// Whose word it is: who said it, who decided, and the record it rests on.
  Widget _whoseWord(BuildContext context, Strings strings, Json item) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'item.$key', args);
    final decided = mapOrNull(item['decided']);
    final note = decided?['note'];

    return Tile(
      title: word('source'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(
            word('said', {
              'when': momentOf(context, item['said_at']),
              'name': isolated(ownWords(strings, item['said_by']) ?? word('nobody')),
            }),
            style: context.type.titleSmall,
          ),
          if (decided != null)
            Pairs([
              (
                word('decided'),
                word(decided['by_rule'] == true ? 'byRule' : 'decidedBy', {
                  'name': isolated('${mapOf(decided['by'])['name'] ?? word('nobody')}'),
                  'when': momentOf(context, decided['at']),
                }),
              ),
              if (note is String) (word('note'), isolated(note)),
            ]),
          ..._source(context, strings, item),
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

  Widget _facts(Strings strings, Json item, List<String> none) {
    String word(String key) => memorySay(strings, 'item.$key');
    final comma = strings.isArabic ? '، ' : ', ';
    final called = [for (final one in listOf(item['known_as'])) isolated('$one')].join(comma);
    final needs = listed(context, item['needs']);

    return Tile(
      title: word('about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (word('visibility'), memoryWord(strings, 'visibility', item['visibility'])),
            (word('authority'), memoryWord(strings, 'authority', item['authority'])),
            if (item['confidence'] != null)
              (word('confidence'), memoryWord(strings, 'confidence', item['confidence'])),
            if (item['applies_to'] is String)
              (word('appliesTo'), isolated('${item['applies_to']}')),
            if (called.isNotEmpty) (word('knownAs'), called),
            if (item['valid_from'] != null) (word('validFrom'), dayOf(context, item['valid_from'])),
            if (needs.isNotEmpty) (word('needs'), needs),
          ]),
          if (none.isNotEmpty)
            ProseText(
              none.join(' '),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
        ],
      ),
    );
  }
}
