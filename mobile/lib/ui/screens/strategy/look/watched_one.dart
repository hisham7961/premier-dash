/// One followed thing: what it is now with every step it took to there, and when it is looked at.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/words.dart' show PartsBelow;
import 'look_words.dart';
import 'watched_drawn.dart';

DateTime? _at(Object? moment) => moment is String ? DateTime.tryParse(moment) : null;

/// The steps of what moved last, as far back as they are here: from what stood before the first of them to what the last visit read. Null
/// where nothing that can be measured ever moved, and where the page does not say it any more.
class CourseOf {
  const CourseOf._(this.changes, this.fact, this.seen);

  static CourseOf? of(Json item, List<Json> history) {
    final measured = [
      for (final one in history)
        if (shareOf(one['percent']) != null &&
            shareOf(one['before']) != null &&
            shareOf(one['now']) != null)
          one,
    ];
    final seen = _at(item['seen_at']);
    if (measured.isEmpty || seen == null) return null;
    final last = measured.first;
    bool isOfIt(Json one) =>
        one['about'] == last['about'] &&
        one['currency'] == last['currency'] &&
        one['place'] == last['place'];
    final fact = rowsOf(mapOf(item['now'])['facts'])
        .where((one) => codeOf(one['attribute']) == codeOf(last['kind']) && isOfIt(one))
        .firstOrNull;
    if (fact == null || shareOf(fact['value']) == null) return null;

    return CourseOf._(
      [
        for (final one in measured.reversed)
          if (codeOf(one['kind']) == codeOf(last['kind']) && isOfIt(one)) one,
      ],
      fact,
      seen,
    );
  }

  /// The oldest first.
  final List<Json> changes;
  final Json fact;
  final DateTime seen;

  /// The last change came to what stands there now: what moved less than is counted as a change since then has no percentage of ours.
  bool get isUpToNow => shareOf(changes.last['now']) == shareOf(fact['value']);

  List<(DateTime, double, String, String)> steps(LookWords words) {
    (DateTime, double, String, String) step(DateTime day, Object? value) {
      final said = words.value({...fact, 'value': value, 'said': null}, codeOf(fact['attribute']));

      return (
        day,
        shareOf(value)!.toDouble(),
        said ?? '$value',
        words('run.each', {'what': words.day(day.toIso8601String()) ?? '', 'n': said ?? '$value'}),
      );
    }

    final first = changes.first;
    final start =
        _at(first['seen_before_at']) ??
        _at(first['observed_at'])!.subtract(const Duration(days: 1));

    return [
      step(start, first['before']),
      for (final one in changes) step(_at(one['observed_at'])!, one['now']),
      if (!isUpToNow) step(seen, fact['value']),
    ];
  }
}

/// What a followed thing is now, on the piece that leads: its amount with every step it took, what a search found, or what the law says.
/// Without a step the days since it was last seen stand under it.
class WatchedLead extends StatelessWidget {
  const WatchedLead(this.item, {super.key, required this.words, this.course, this.grip});

  final Json item;
  final LookWords words;
  final CourseOf? course;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final now = mapOrNull(item['now']);
    final way = codeOf(item['way']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => PartsBelow(spacing: Space.three, [
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: PartsBelow(spacing: Space.one, [
                NameText(isolated('${item['name']}'), style: context.type.titleLarge),
                // A price that is followed for its price says so once.
                if (codeOf(item['kind']) != codeOf(course?.fact['attribute']))
                  Text(words.said(item['kind']) ?? '', style: context.type.bodySmall),
              ]),
            ),
            if (now == null)
              _said(context, words('item.noValue'))
            else
              ...switch (way) {
                'page' => _page(context, now),
                'search' => _search(context, now),
                _ => _law(context, now),
              },
            if (now == null || way != 'page') ?_drawing(context),
            if (grip != null) AboveGrip(grip),
          ]),
        ),
      ),
    );
  }

  static Widget _said(BuildContext context, String words) => MediaQuery.withClampedTextScaling(
    maxScaleFactor: 1.25,
    child: Text(words, style: context.type.headlineSmall),
  );

  Widget _figure(BuildContext context, Object? value, {String? currency, int? decimals}) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: Digits(
      Decimal.tryParse('$value'),
      currency: currency,
      decimals: decimals,
      style: FigureSize.lead.style(context),
      mayFold: true,
    ),
  );

  Widget? _drawing(BuildContext context) => switch ((course, _at(item['seen_at']))) {
    (final course?, _) => _steps(context, course),
    (_, final seen?) => _lane(seen),
    _ => null,
  };

  Widget _steps(BuildContext context, CourseOf course) {
    final steps = course.steps(words);
    final now = DateTime.now();

    return PartsBelow(spacing: Space.one, [
      SeenSteps(
        steps,
        seen: course.seen,
        now: now.isAfter(course.seen) ? now : course.seen,
        says: '${words('item.course')}. ${[for (final one in steps) one.$4].join('. ')}',
      ),
      DaysOver((steps.first.$1, now)),
    ]);
  }

  Widget _lane(DateTime seen) {
    final days = laneDays([item]);

    return PartsBelow(spacing: Space.one, [
      SeenLane(
        stood: stoodOf(item),
        from: days.$1,
        now: days.$2,
        seen: seen,
        due: _at(item['next_at']),
      ),
      DaysOver(days),
    ]);
  }

  static List<Json> _facts(Object? side) => [
    for (final fact in rowsOf(mapOf(side)['facts']))
      // A name that repeats what the line is about says nothing.
      if (!(codeOf(fact['attribute']) == 'name' && fact['value'] == fact['about'])) fact,
  ];

  static String _keyOf(Json fact) => [
    codeOf(fact['attribute']),
    for (final name in const ['about', 'currency', 'unit', 'place']) fact[name],
  ].join('|');

  String? _written(Json? fact) =>
      fact == null ? null : words.value(fact, codeOf(fact['attribute']));

  /// What the page says now. What moved last leads, or the first amount on it; then whatever else it says, one line for each product.
  List<Widget> _page(BuildContext context, Json now) {
    final before = mapOrNull(item['before']);
    final is_ = {for (final fact in _facts(now)) _keyOf(fact): fact};
    final was = {for (final fact in _facts(before)) _keyOf(fact): fact};
    bool hasMoved(String key) => is_[key]?['value'] != was[key]?['value'];
    final keys = {...is_.keys, ...was.keys}.toList();
    final unclear = shareOf(now['unclear']) ?? 0;
    final first =
        (course == null ? null : _keyOf(course!.fact)) ??
        (before == null ? null : keys.where(hasMoved).firstOrNull) ??
        keys.where((key) => is_[key]?['currency'] != null).firstOrNull ??
        keys.firstOrNull;
    final rest = <String, List<String>>{};
    for (final key in keys) {
      if (key != first) {
        rest.putIfAbsent('${(is_[key] ?? was[key])!['about'] ?? ''}', () => []).add(key);
      }
    }
    // Whatever else is said of what leads stands with it.
    final ofFirst = first == null
        ? const <String>[]
        : rest.remove('${(is_[first] ?? was[first])!['about'] ?? ''}') ?? const <String>[];

    return [
      if (first == null)
        _said(context, words('value.nothingRead'))
      else
        PartsBelow(spacing: Space.one, [
          _leads(context, is_[first], was[first], wasSeenBefore: before != null),
          for (final key in ofFirst)
            Text(
              _told(is_[key], was[key], wasSeenBefore: before != null),
              style: context.type.bodyMedium,
            ),
        ]),
      if (before == null && first != null)
        Text(words('item.noHistory'), style: context.type.bodySmall),
      ?_drawing(context),
      if (rest.isNotEmpty)
        FewRows(most: 4, isUnderHead: false, [
          for (final MapEntry(key: about, value: keys) in rest.entries)
            _also(context, about, keys, is_, was, wasSeenBefore: before != null),
        ]),
      if (unclear > 0)
        Text(words('value.unclear', {'n': words.count(unclear)}), style: context.type.bodySmall),
    ];
  }

  Widget _leads(BuildContext context, Json? now, Json? before, {required bool wasSeenBefore}) {
    final either = (now ?? before)!;
    final percent = course != null && course!.isUpToNow ? course!.changes.last['percent'] : null;
    final about = '${either['about'] ?? ''}';
    final isAmount = now?['currency'] != null && now?['said'] == null;

    return PartsBelow(spacing: Space.one, [
      Text(
        words.line([
          words.said(either['attribute']),
          if (about != '${item['name']}' && about.isNotEmpty) isolated(about),
          countryName(words.strings, either['place']),
        ]),
        style: context.type.titleSmall,
      ),
      if (isAmount)
        _figure(
          context,
          now!['value'],
          currency: '${now['currency']}',
          decimals: (now['decimals'] as num?)?.toInt() ?? placesOf('${now['value']}'),
        )
      else
        _said(context, _written(now) ?? words('value.notShown')),
      if (wasSeenBefore && now?['value'] != before?['value'])
        Wrap(
          spacing: Space.three,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (shareOf(percent) case final by?)
              Delta(words.share(percent), moved: by < 0 ? 'down' : 'up'),
            Text(_was(before), style: context.type.bodyMedium),
          ],
        ),
      ..._notes(context, now),
    ]);
  }

  List<Widget> _notes(BuildContext context, Json? now) => [
    if (words.day(now?['valid_until']) case final day?)
      Text(words('value.until', {'day': day}), style: context.type.bodySmall),
    for (final doubt in rowsOf(now?['doubts']))
      if (words.said(doubt) case final said?) ProseText(said, style: context.type.bodySmall),
  ];

  /// Whatever else is said of one product: its amount at the end, and the rest under its name.
  Widget _also(
    BuildContext context,
    String about,
    List<String> keys,
    Map<String, Json> now,
    Map<String, Json> before, {
    required bool wasSeenBefore,
  }) {
    final amount = keys.where((key) => now[key]?['currency'] != null).firstOrNull;
    final lines = [
      for (final key in keys)
        if (key != amount) _told(now[key], before[key], wasSeenBefore: wasSeenBefore),
    ];

    return EntryRow(
      name: about.isEmpty ? isolated('${item['name']}') : isolated(about),
      about: [
        if (amount != null && wasSeenBefore && now[amount]?['value'] != before[amount]?['value'])
          _was(before[amount]),
        ...lines,
      ].join('\n'),
      figureText: amount == null ? null : _written(now[amount]),
    );
  }

  String _was(Json? before) =>
      '${words('value.before')}: ${_written(before) ?? words('value.notThere')}';

  /// One thing the page says, in a line: what it is, how it stands now, and how it stood where that is another.
  String _told(Json? now, Json? before, {required bool wasSeenBefore}) {
    final either = (now ?? before)!;

    return words.line([
      words('run.each', {
        'what': words.said(either['attribute']) ?? '',
        'n': _written(now) ?? words('value.notShown'),
      }),
      if (wasSeenBefore && now?['value'] != before?['value']) _was(before),
      countryName(words.strings, either['place']),
      if (words.day(now?['valid_until']) case final day?) words('value.until', {'day': day}),
      for (final doubt in rowsOf(now?['doubts'])) words.said(doubt),
    ]);
  }

  /// The pages a search finds: those of the last one as beads, what is new filled.
  List<Widget> _search(BuildContext context, Json now) {
    final pages = listOf(now['pages']);
    // How many are kept of all its searches. What the last one found is another figure.
    final known = shareOf(now['known']) ?? 0;
    final (found, fresh) = (shareOf(now['found'])?.toInt() ?? 0, shareOf(now['new'])?.toInt() ?? 0);

    return [
      PartsBelow(spacing: Space.one, [
        Text(words('value.found'), style: context.type.titleSmall),
        _figure(context, now['found']),
      ]),
      if (found > 0)
        Beads([
          for (var at = 0; at < found.clamp(0, 40); at++)
            ((context.hues.sky), at < fresh ? Bead.done : Bead.ahead),
        ]),
      PartsBelow(spacing: Space.one, [
        for (final key in const ['new', 'read'])
          FactRow(words('value.$key'), value: words.count(now[key])),
        if ((shareOf(now['waiting']) ?? 0) > 0)
          FactRow(words('value.waiting'), value: words.count(now['waiting'])),
      ]),
      if (pages.isNotEmpty)
        FewRows(most: 5, isUnderHead: false, [
          for (final address in pages) AddressLine('$address'),
        ]),
      if (pages.isNotEmpty && pages.length < known)
        Text(
          words('phone.shownOf', {'n': words.count(pages.length), 'all': words.count(known)}),
          style: context.type.bodySmall,
        ),
    ];
  }

  List<Widget> _law(BuildContext context, Json now) {
    final before = mapOrNull(item['before']);
    String said(Json side) =>
        sentenceOf(words.strings, mapOf(side['law'])['said']) ??
        words.strings('strategy.parts.notKnown');

    return [
      _said(context, said(now)),
      Text(
        before == null ? words('value.noBefore') : '${words('value.before')}: ${said(before)}',
        style: context.type.bodyMedium,
      ),
      PartsBelow(spacing: Space.one, [
        FactRow(words('value.references'), value: words.count(now['references'])),
        if (words.day(now['as_of']) case final day?) FactRow(words('value.asOf'), value: day),
      ]),
    ];
  }
}

/// When it is looked at: how it stands, what became of the last visit, when the next one is, and what may be done. On lime where something
/// is wrong or asked and this reader can answer it, in the hue of how it stands where they can not.
class WhenWeLook extends StatelessWidget {
  const WhenWeLook(
    this.item, {
    super.key,
    required this.words,
    required this.acts,
    this.toList,
    this.grip,
  });

  final Json item;
  final LookWords words;

  /// The step that is due and the others. The first is null where this reader can take none here.
  final (PageAct?, List<PageAct>) acts;

  /// To its list, where that is what keeps it from being looked at.
  final VoidCallback? toList;
  final Cuts? grip;

  /// Its list is not followed, so nobody looks at anything on it.
  static bool listRests(Json item) =>
      codeOf(mapOf(item['list'])['state']) != 'watched' && codeOf(item['state']) != 'stopped';

  @override
  Widget build(BuildContext context) {
    final stood = stoodOf(item);
    final rests = listRests(item);
    final isWrong =
        rests || const {Stood.cannot, Stood.held, Stood.stale, Stood.suggested}.contains(stood);
    final asks = isWrong && acts.$1 != null;
    final isSuggested = codeOf(item['state']) == 'suggested';

    return Tile(
      rank: asks ? Rank.signal : Rank.usual,
      block: isWrong && !asks ? (hues) => rests ? hues.amber : stood.hueIn(hues)! : null,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(words('item.looks'), style: context.type.titleSmall)),
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: Row(
              spacing: Space.two,
              children: [
                if (!isWrong) StoodMark(stood, size: 24),
                Expanded(
                  child: Text(words.said(item['stands']) ?? '', style: context.type.titleLarge),
                ),
              ],
            ),
          ),
          PartsBelow(spacing: Space.one, [
            Text(words.seen(item)),
            if (words.trouble(item) case final said?) ProseText(said),
            if (rests) ProseText(words('item.listRests')),
            if (words.next(item) case final said?) Text(said),
          ]),
          if (isSuggested) SaidLines(item['because'], title: words('item.whySuggested')),
          if (webAddress(item['address']) case final address?) AddressLine(address),
          if (acts.$1 != null || acts.$2.isNotEmpty)
            ActBar(first: acts.$1, others: acts.$2, firm: asks),
          if (toList case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(
                words('item.ofList', {'name': words.name(item['list'])}),
                onPressed: open,
              ),
            ),
        ]),
      ),
    );
  }
}
