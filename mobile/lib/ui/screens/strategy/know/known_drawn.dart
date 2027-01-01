/// What the profile of a company draws: every part of it as a pile of its statements in the hue of who says so, what
/// waits for somebody, and what the next version would change.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/strategy_view.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/words.dart';
import 'know_parts.dart';
import 'know_words.dart';

/// By whose word a statement is so.
Word wordOf(Object? standing) => switch (standing) {
  'verified_internal' => Word.proven,
  'owner_stated' => Word.said,
  'observed_public' => Word.found,
  'inferred' || 'estimated' => Word.guess,
  _ => Word.open,
};

/// The parts of a profile, those with something in them first: its code, its name, its statements.
List<(String, String, List<Json>)> partsOf(KnowWords words, Json sections, List<Object?> withheld) {
  final all = [
    for (final (code, name, _) in words.optionsOf('sections'))
      if (!withheld.contains(code)) (code, name, rowsOf(sections[code])),
  ];

  return [...all.where((one) => one.$3.isNotEmpty), ...all.where((one) => one.$3.isEmpty)];
}

/// The parts side by side, what the chosen one holds, and the key of the hues. What is told of the chosen one leads
/// to where it is read.
class PartsDrawn extends StatelessWidget {
  const PartsDrawn({
    super.key,
    required this.words,
    required this.sections,
    required this.withheld,
    this.how = const [],
    required this.chosen,
    required this.onChoose,
    required this.onRead,
  });

  final KnowWords words;
  final Json sections;
  final List<Object?> withheld;
  final List<Json> how;
  final String? chosen;
  final ValueChanged<String> onChoose;
  final ValueChanged<String> onRead;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    final formats = formatsOf(context);
    final parts = partsOf(words, sections, withheld);
    if (parts.isEmpty) return const SizedBox.shrink();
    final piles = [
      for (final (_, _, rows) in parts)
        [for (final one in rows) wordOf(one['standing'])]..sort((a, b) => a.index - b.index),
    ];
    // What nobody settled is what a reader looks for first, then what is not written.
    final least = piles.indexWhere((pile) => pile.contains(Word.open));
    final named = parts.indexWhere((one) => one.$1 == chosen);
    final at = [
      named,
      least,
      piles.indexWhere((pile) => pile.isEmpty),
      0,
    ].firstWhere((one) => one >= 0);
    final (code, name, rows) = parts[at];
    final open = [
      for (final one in how)
        if (one['section'] == code) ...listOf(one['open']),
    ];
    final there = {for (final pile in piles) ...pile};

    return PartsBelow(spacing: Space.three, [
      Piles(
        piles,
        counts: [for (final pile in piles) formats.count(pile.length)],
        says: [for (final (_, name, rows) in parts) '$name: ${formats.count(rows.length)}']
            .join(strings.isArabic ? '، ' : ', '),
        chosen: at,
        onChoose: (index) => onChoose(parts[index].$1),
      ),
      Semantics(
        button: true,
        label: strings('strategy.phone.know.readIt', {'section': name}),
        child: InkWell(
          onTap: () => onRead(code),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48),
            child: Row(
              spacing: Space.two,
              children: [
                Expanded(
                  child: PartsBelow(spacing: 0, [
                    Text(name, style: context.type.titleMedium),
                    ProseText(
                      [
                        if (rows.isEmpty)
                          strings('strategy.know.sections.missing')
                        else
                          strings.plural('strategy.know.sections.count', rows.length),
                        if (rows.isNotEmpty)
                          for (final kind in open) strings('strategy.know.sections.open.$kind'),
                      ].join(' '),
                      style: context.type.bodySmall,
                    ),
                  ]),
                ),
                Icon(Signs.down, size: 18, color: context.shades.text3),
              ],
            ),
          ),
        ),
      ),
      Wrap(
        spacing: Space.three,
        runSpacing: Space.one,
        children: [
          for (final word in Word.values)
            if (there.contains(word))
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: Space.two,
                children: [
                  Stone(word, size: const Size(12, 12)),
                  Flexible(
                    child: Text(
                      strings('strategy.know.standing.blocks.${word.name}'),
                      style: context.type.bodySmall,
                    ),
                  ),
                ],
              ),
        ],
      ),
    ]);
  }
}

/// How much of the profile is written, on black: the share, its parts by who says so, and the version that holds.
class KnownLead extends StatelessWidget {
  const KnownLead(
    this.profile, {
    super.key,
    required this.desk,
    required this.chosen,
    required this.onChoose,
    required this.onRead,
    this.isSettled = false,
    this.grip,
  });

  /// Nothing waits for anybody, and no piece under this one says so.
  final bool isSettled;

  final Json profile;
  final KnowDesk desk;
  final String? chosen;
  final ValueChanged<String> onChoose;
  final ValueChanged<String> onRead;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final formats = Formats(strings.locale.languageCode);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.standing.$key', args);
    String first(String key) => strings('strategy.know.knowledge.$key');
    final how = mapOf(profile['how']);
    final version = mapOrNull(profile['version']);
    final since = mapOf(profile['changes_since']);
    final hasChanges = (shareOf(since['count']) ?? 0) > 0;
    final books = StrategyView.booksOf(desk.subject.company).length;
    final old = listOf(how['old']).length;
    final below = [
      if (version != null)
        t('version', {
          'n': formats.count(shareOf(version['version'])),
          'day': formats.date('${version['made_at']}'),
          'name': isolated('${mapOf(version['made_by'])['name'] ?? t('nobody')}'),
        }),
      mapOf(profile['company'])['is_planned'] == true
          ? t('planned')
          : books == 0
          ? t('noBooks')
          : strings.plural('strategy.know.standing.books', books),
      if ((shareOf(since['hidden']) ?? 0) > 0) t('hidden'),
      if (old > 0) strings.plural('strategy.know.standing.old', old),
      if (isSettled && version != null) t('nothingWaits'),
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: t('title'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Wrap(
            crossAxisAlignment: WrapCrossAlignment.end,
            spacing: Space.two,
            children: [
              Text(
                shareText(how['percent']) ?? strings('strategy.parts.notKnown'),
                style: FigureSize.lead.style(context),
              ),
              Padding(
                padding: const EdgeInsets.only(bottom: Space.two),
                child: Text(
                  t('parts', {
                    'there': formats.count(shareOf(how['sections_there'])),
                    'of': formats.count(shareOf(how['sections_asked'])),
                  }),
                  style: context.type.bodySmall,
                ),
              ),
            ],
          ),
          if (version == null) ...[
            Text(first('firstTitle'), style: context.type.titleMedium),
            ProseText(first(hasChanges ? 'firstReady' : 'firstEmpty')),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                if (desk.tap(context, '/strategy/onboarding') case final open?)
                  Act(first('toOnboarding'), kind: ActKind.main, onPressed: open),
                if (hasChanges)
                  if (desk.tap(context, '/strategy/knowledge?tab=version') case final open?)
                    Act(first('toDraft'), onPressed: open),
              ],
            ),
          ],
          // Before the first statement there is nothing to draw, and the parts stand open under this piece.
          if (mapOf(profile['sections']).values.any((rows) => listOf(rows).isNotEmpty))
            PartsDrawn(
              words: desk.words,
              sections: mapOf(profile['sections']),
              withheld: listOf(profile['withheld']),
              how: rowsOf(how['sections']),
              chosen: chosen,
              onChoose: onChoose,
              onRead: onRead,
            ),
          AboveGrip(
            grip,
            child: PartsBelow(spacing: 0, [
              for (final line in below) ProseText(line, style: context.type.bodySmall),
            ]),
          ),
        ]),
      ),
    );
  }
}

/// What waits for somebody: the heaviest of it by its words with the way to answer it, the others as rows under it.
class KnownWaits extends StatelessWidget {
  const KnownWaits(this.waits, {super.key, required this.desk, this.grip});

  /// `(code, count, where it is answered)`, the heaviest first.
  final List<(String, int, String)> waits;
  final KnowDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    String t(String key) => strings('strategy.know.standing.$key');
    final mayAct = desk.words.mayWrite;
    final (code, count, address) = waits.first;
    final open = desk.tap(context, address);

    return Tile(
      rank: mayAct ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(t('waiting'), style: context.type.titleSmall)),
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: ProseText(
              strings.plural('strategy.know.standing.waits.$code', count),
              style: context.type.titleLarge,
            ),
          ),
          ProseText(t('why.$code'), style: context.type.bodySmall),
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('strategy.phone.know.openThem'),
                kind: mayAct ? ActKind.main : ActKind.usual,
                onPressed: open,
              ),
            ),
          for (final (code, count, address) in waits.skip(1))
            EntryRow(
              name: strings.plural('strategy.know.standing.waits.$code', count),
              about: t('why.$code'),
              goesOn: true,
              onTap: desk.tap(context, address),
            ),
        ]),
      ),
    );
  }
}

/// What the profile is enough for, what is not known yet, and numbers that stand on two products: each on one line
/// that opens.
class KnownFor extends StatelessWidget {
  const KnownFor(this.profile, {super.key, required this.desk});

  final Json profile;
  final KnowDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.standing.$key', args);
    final how = mapOf(profile['how']);
    final uses = rowsOf(how['ready_for']);
    final gaps = [
      for (final gap in rowsOf(how['gaps']))
        if (gap['kind'] != 'missing') gap,
    ];
    final doubles = rowsOf(profile['doubles']);
    (Word, News) look(Object? state) => switch (state) {
      'ready' => (Word.proven, News.good),
      'exploratory' => (Word.open, News.watch),
      _ => (Word.none, News.critical),
    };
    if (uses.isEmpty && gaps.isEmpty && doubles.isEmpty) return const SizedBox.shrink();

    return RowPanel(
      children: [
        if (uses.isNotEmpty)
          FoldRow(
            name: t('readyFor'),
            // One stone for each use, so that what is lacking is seen before it is opened.
            beneath: Row(
              spacing: Space.one,
              children: [
                for (final one in uses) Stone(look(one['state']).$1, size: const Size(22, 12)),
              ],
            ),
            within: (_) => PartsBelow([
              for (final one in uses)
                if (one['state'] != 'ready')
                  EntryRow(
                    name: desk.words.nameOf('purposes', one['purpose']) ?? '',
                    state: NewsMark(t('ready.${one['state']}'), news: look(one['state']).$2),
                    about: sentencesOf(strings, one['gaps']).join(' '),
                  ),
              // What it is enough for is the usual thing: its word stands once, over all of them.
              if ([
                    for (final one in uses)
                      if (one['state'] == 'ready') one,
                  ]
                  case final ready when ready.isNotEmpty) ...[
                NewsMark(t('ready.ready'), news: News.good),
                for (final one in ready)
                  if (sentencesOf(strings, one['gaps']) case final gaps when gaps.isNotEmpty)
                    EntryRow(
                      name: desk.words.nameOf('purposes', one['purpose']) ?? '',
                      about: gaps.join(' '),
                    ),
                // Of the others there is nothing to say but their names: one line, and no row for each.
                if ([
                      for (final one in ready)
                        if (sentencesOf(strings, one['gaps']).isEmpty)
                          desk.words.nameOf('purposes', one['purpose']),
                    ]
                    case final names when names.isNotEmpty)
                  ProseText(
                    [
                      for (final (at, name) in names.nonNulls.indexed)
                        at == 0 ? name : amidLine(name),
                    ].join(strings.isArabic ? '، ' : ', '),
                  ),
              ],
            ]),
          ),
        if (gaps.isNotEmpty)
          FoldRow(
            name: strings('strategy.parts.gaps'),
            figureText: formats.count(gaps.length),
            within: (_) => SaidLines(gaps),
          ),
        if (doubles.isNotEmpty)
          FoldRow(
            name: t('doubles'),
            about: t('doubleNote'),
            figureText: formats.count(doubles.length),
            within: (_) => PartsBelow([
              for (final one in doubles) ...[
                ProseText(
                  t('double.${one['by']}', {'number': isolated('${one['number']}')}),
                  style: context.type.titleSmall,
                ),
                for (final (index, id) in listOf(one['ids']).indexed)
                  if (desk.tap(context, '/strategy/brands?tab=offers&offer=$id') case final open?)
                    EntryRow(
                      name: t('doubleOpen', {'n': formats.count(index + 1)}),
                      goesOn: true,
                      onTap: open,
                    ),
              ],
            ]),
          ),
      ],
    );
  }
}
