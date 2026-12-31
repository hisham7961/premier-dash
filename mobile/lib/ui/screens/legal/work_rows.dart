/// A piece of work on the pages that are worked through: the one that comes first, large and answered where it stands,
/// and the rest as rows that open under themselves.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';
import 'work_pieces.dart' show workDone;

/// Opens any address a piece of work names, or null where the reader may not.
typedef WorkLink = VoidCallback? Function(String address);

/// What it is called. A title that can name somebody is not said to whoever may not read it.
String workName(Strings strings, Json item) => item['is_title_withheld'] == true
    ? strings('legal.calendar.withheld')
    : isolated(saidOf(strings, item['title']) ?? '');

/// What is asked and for what, and whose it is where [whose] says that several companies are in reach.
String workAbout(Strings strings, Json item, {required bool whose}) {
  final duty = saidOf(strings, item['about']);

  return together(strings, [
    saidOf(strings, item['what'] ?? item['kind']),
    if (duty != null) strings('legal.inbox.forDuty', {'duty': named(duty)}),
    if (item['period_key'] != null) periodName(strings, item['period_key']),
    if (whose && item['entity'] != null) named(nameOf(strings, item['entity'])),
  ]);
}

/// How far off its day is. Null where it has none, or where it is over and that no longer matters.
String? workFar(Strings strings, Json item) => item['on'] is! String || isSettled(item['state'])
    ? null
    : howFar(strings, idOf(item['days_left'] ?? 0));

/// Its state where that is news: that it was begun, that it stopped, that it is over.
NewsMark? workState(Strings strings, Json item) => switch (mapOf(item['state'])['code']) {
  'open' || 'waiting' || null => null,
  final code => NewsMark(
    saidOf(strings, item['state']) ?? '',
    news: switch (code) {
      'blocked' => News.watch,
      'done' => News.good,
      _ => News.calm,
    },
  ),
};

/// Who has it, on the list of everybody's.
String workHolder(Strings strings, Json item) => switch (mapOrNull(item['holder'])) {
  null => strings('legal.duty.work.unheld'),
  final holder => strings(
    holder['has_left'] == true ? 'legal.everybody.withSomebodyGone' : 'legal.everybody.with',
    {'name': named(holder['name'])},
  ),
};

/// Still to do, and nobody is doing it.
bool workIsAdrift(Json item) =>
    !isSettled(item['state']) &&
    (item['holder'] == null || mapOf(item['holder'])['has_left'] == true);

/// Why it is there and what has to be known to do it.
class WorkAsks extends StatelessWidget {
  const WorkAsks(this.item, {super.key});

  final Json item;

  static bool isSaid(Json item) =>
      item['detail'] is String || item['blocked_reason'] is String || _law(item) != null;

  /// The law's day, where the work was given for an earlier one.
  static String? _law(Json item) => switch (item['statutory_due_on']) {
    final String day when day != item['on'] => day,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = context.type.bodyMedium;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (item['detail'] case final String words)
          Text(
            isolated(words),
            textDirection: directionOf(words),
            textAlign: readersEdge(context),
            style: text,
          ),
        if (item['blocked_reason'] case final String reason)
          ProseText(strings('legal.inbox.stopped', {'reason': quoted(reason)}), style: text),
        if (_law(item) case final day?)
          ProseText(
            strings('legal.inbox.lawSays', {'date': isolated(formatsOf(context).date(day))}),
            style: context.type.bodySmall,
          ),
      ],
    );
  }
}

/// Where it came from and what became of it.
class WorkCame extends StatelessWidget {
  const WorkCame(this.item, {super.key, required this.link});

  final Json item;
  final WorkLink link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    String day(Object? value) => isolated(formatsOf(context).date('$value'));
    final since = item['since'] == null ? null : day(item['since']);
    final finished = mapOrNull(item['finished']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        // What the legal officer put there says who and when by its mark, unless somebody handed it on since.
        if (item['from_the_officer'] != null) OfficerMark(item['from_the_officer'], link: link),
        if (item['from'] != null)
          ProseText(
            strings('legal.inbox.from', {
              'name': named(mapOf(item['from'])['name']),
              'date': since ?? '',
            }),
            style: small,
          )
        else if (since != null && item['from_the_officer'] == null)
          ProseText(strings('legal.inbox.since', {'date': since}), style: small),
        if (finished != null) ...[
          ProseText(
            finished['by'] == null
                ? strings('legal.workOn.doneOn', {'date': day(finished['at'])})
                : strings('legal.workOn.doneBy', {
                    'name': named(finished['by']),
                    'date': day(finished['at']),
                  }),
            style: small,
          ),
          if (finished['note'] case final String note)
            Text(isolated(note), style: context.type.bodyMedium),
        ] else if (noDeadlineOf(strings, item) case final why?)
          ProseText(why, style: small),
      ],
    );
  }
}

/// One of them as a row: its name, what is asked, how far off its day is. What is known of it and what can be done with
/// it lies under it.
class WorkRow extends StatelessWidget {
  const WorkRow(
    this.item, {
    super.key,
    required this.whose,
    required this.link,
    this.acts = const [],
    this.open,
    this.holder = false,
    this.saysState = true,
    this.isOpen = false,
  });

  final Json item;
  final bool whose;
  final WorkLink link;
  final List<RecordAct?> acts;
  final VoidCallback? open;

  /// It says who has it.
  final bool holder;

  /// False where all rows are in one state and their head says it.
  final bool saysState;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final on = item['on'];
    final isAdrift = holder && workIsAdrift(item);

    return FoldRow(
      name: workName(strings, item),
      about: [
        if (holder && !isAdrift) workHolder(strings, item),
        workAbout(strings, item, whose: whose),
      ].join('\n'),
      state: isAdrift
          ? NewsMark(workHolder(strings, item), news: News.watch)
          : saysState
          ? workState(strings, item)
          : null,
      figureText:
          workFar(strings, item) ?? (on is String ? isolated(formatsOf(context).date(on)) : null),
      isOpen: isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (on is String && !isSettled(item['state']))
            Text(isolated(formatsOf(context).date(on)), style: context.type.titleSmall),
          if (isAdrift) ?workState(strings, item),
          if (WorkAsks.isSaid(item)) WorkAsks(item),
          WorkCame(item, link: link),
          ActRow(acts, done: (answer) => workDone(context, answer)),
          if (open != null) LeadsOnTo(item, open),
        ],
      ),
    );
  }
}

/// The way to what the work is about.
class LeadsOnTo extends StatelessWidget {
  const LeadsOnTo(this.item, this.open, {super.key});

  final Json item;
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: WordLink.on(Strings.of(context)('legal.work.about'), onPressed: open),
  );
}

/// The matters that wait, one after another in the same place: read it, answer it, and the next one stands there. The
/// arrows go on without an answer.
class WorkTurn extends StatefulWidget {
  const WorkTurn({
    super.key,
    required this.keys,
    required this.builder,
    required this.act,
    this.grip,
    this.title,
    this.rank = Rank.signal,
    this.onTurn,
    this.foot,
    this.isCounted = true,
    this.done,
  });

  /// It says which of how many it is. False where there are more of them than are here.
  final bool isCounted;

  /// What tells them apart, in the order they are worked through.
  final List<Object> keys;

  /// Said of the one that stands there, beside what grips into it.
  final String Function(int at)? title;

  /// What is told of it.
  final Widget Function(BuildContext context, int at) builder;

  /// What can be done with it: the first wide under the thumb, the rest in words.
  final List<RecordAct?> Function(int at) act;
  final Cuts? grip;
  final Rank rank;

  /// What becomes of an answer. Left out, it is said where the act has words for it and the page is read again.
  final Future<void> Function(Object answer)? done;

  /// What stands under the answers: where it came from.
  final Widget Function(BuildContext context, int at)? foot;

  /// Which one stands there now.
  final ValueChanged<int>? onTurn;

  @override
  State<WorkTurn> createState() => _WorkTurnState();
}

class _WorkTurnState extends State<WorkTurn> {
  int _at = 0;

  @override
  void didUpdateWidget(WorkTurn old) {
    super.didUpdateWidget(old);
    final stood = _at < old.keys.length ? old.keys[_at] : null;
    final now = widget.keys.indexOf(stood ?? '');
    // Answered and gone, its place is taken by the next one.
    _at = now >= 0 ? now : _at.clamp(0, widget.keys.isEmpty ? 0 : widget.keys.length - 1);
  }

  void _turn(int by) {
    setState(() => _at = (_at + by) % widget.keys.length);
    widget.onTurn?.call(_at);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = widget.act(_at).nonNulls.toList();
    final many = widget.keys.length > 1;

    return Tile(
      rank: widget.rank,
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              widget.grip,
              child: Headline(
                widget.title?.call(_at) ?? '',
                about: many && widget.isCounted
                    ? strings('kit.step', {'at': _at + 1, 'all': widget.keys.length})
                    : null,
              ),
            ),
            KeyedSubtree(
              key: ValueKey(widget.keys[_at]),
              child: Semantics(
                liveRegion: true,
                container: true,
                child: Builder(builder: (context) => widget.builder(context, _at)),
              ),
            ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                Expanded(
                  child: acts.isEmpty
                      ? const SizedBox.shrink()
                      : ActRow(
                          key: ValueKey(('act', widget.keys[_at])),
                          [acts.first.leading],
                          fill: true,
                          done: widget.done ?? (answer) => workDone(context, answer),
                        ),
                ),
                if (many) ...[
                  RoundAct(
                    Signs.back,
                    size: 48,
                    says: strings('legal.work.before'),
                    onPressed: () => _turn(-1),
                  ),
                  RoundAct(
                    Signs.onward,
                    size: 48,
                    says: strings('legal.work.next'),
                    onPressed: () => _turn(1),
                  ),
                ],
              ],
            ),
            if (acts.length > 1)
              ActRow(
                key: ValueKey(('more', widget.keys[_at])),
                acts.skip(1).toList(),
                done: widget.done ?? (answer) => workDone(context, answer),
              ),
            if (widget.foot case final foot?)
              Builder(
                key: ValueKey(('foot', widget.keys[_at])),
                builder: (context) => foot(context, _at),
              ),
          ],
        ),
      ),
    );
  }
}

/// The one that stands there: how far off its day is, what it is, what is asked and why.
class WorkInTurn extends StatelessWidget {
  const WorkInTurn(this.item, {super.key, required this.whose, this.open, this.holder = false});

  final Json item;
  final bool whose;

  /// It says who had it.
  final bool holder;

  /// To what it is about.
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final far = workFar(strings, item);

    return InkWell(
      onTap: open,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (far != null || workState(strings, item) != null)
            Wrap(
              spacing: Space.three,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (far != null)
                  ProseText(
                    together(strings, [far, isolated(formatsOf(context).date('${item['on']}'))]),
                    style: context.type.titleSmall,
                  ),
                ?workState(strings, item),
              ],
            ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              Expanded(
                child: MediaQuery.withClampedTextScaling(
                  maxScaleFactor: 1.25,
                  child: NameText(workName(strings, item), style: context.type.titleLarge),
                ),
              ),
              if (open != null) const Icon(Signs.onward, size: 20),
            ],
          ),
          ProseText(workAbout(strings, item, whose: whose), style: context.type.bodySmall),
          if (holder) ProseText(workHolder(strings, item), style: context.type.bodyMedium),
          if (WorkAsks.isSaid(item)) WorkAsks(item),
        ],
      ),
    );
  }
}

/// What a list is narrowed by, each with the way out of it.
class NarrowedTo extends StatelessWidget {
  const NarrowedTo(this.said, {super.key, required this.onMore, required this.onDrop, this.onAll});

  final Map<String, String> said;
  final VoidCallback onMore;
  final ValueChanged<String> onDrop;

  /// Back to all of them at once.
  final VoidCallback? onAll;

  @override
  Widget build(BuildContext context) => said.isEmpty
      ? const SizedBox.shrink()
      : Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            for (final MapEntry(key: name, value: words) in said.entries)
              ScopePick(
                label: Strings.of(context)('filters.title'),
                value: words,
                onTap: onMore,
                onClear: () => onDrop(name),
              ),
            if (onAll != null)
              WordLink(Strings.of(context)('legal.inbox.showAll'), onPressed: onAll),
          ],
        );
}

/// The company most of the rows are of: it is named once over them, with how many are of it, and only the others name
/// their own. Null where no company has more than half of them.
({Object? id, String says})? usualEntity(BuildContext context, List<Json> items) {
  final strings = Strings.of(context);
  final each = <Object?, List<Json>>{};
  for (final item in items) {
    if (mapOrNull(item['entity']) case final entity?) (each[entity['id']] ??= []).add(entity);
  }
  final most = each.entries
      .where((one) => one.value.length > 2 && one.value.length * 2 > items.length)
      .firstOrNull;

  return most == null
      ? null
      : (
          id: most.key,
          says: strings('legal.work.usual', {
            'n': formatsOf(context).count(most.value.length),
            'name': named(nameOf(strings, most.value.first)),
          }),
        );
}

/// How much falls due when, a post for each stretch of time from what is late to what has no day, each pressed to see that
/// part alone. Time runs from left to right in both languages.
class DuePosts extends StatelessWidget {
  const DuePosts(this.each, {super.key, required this.chosen, required this.onChoose});

  /// Its code, its word and how much there is.
  final List<(String, String, int)> each;
  final String? chosen;
  final ValueChanged<String> onChoose;

  static const double _high = 72;

  @override
  Widget build(BuildContext context) {
    final most = each.fold(1, (most, one) => one.$3 > most ? one.$3 : most);
    final way = Directionality.of(context);
    // Large letters find no room under a fifth of the piece: the posts lie down, each beside its word.
    if (MediaQuery.textScalerOf(context).scale(10) > 12) return _lying(context, most);

    return Row(
      textDirection: TextDirection.ltr,
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        for (final (code, words, count) in each)
          Expanded(
            child: Semantics(
              button: true,
              selected: chosen == code,
              child: InkWell(
                onTap: () => onChoose(code),
                borderRadius: BorderRadius.circular(Corner.inner),
                child: Directionality(
                  textDirection: way,
                  child: Column(
                    children: [
                      SizedBox(
                        height: _high + context.type.titleSmall!.fontSize! * 2,
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.end,
                          spacing: Space.one,
                          children: [
                            Text(formatsOf(context).count(count), style: context.type.titleSmall),
                            Container(
                              height: count == 0 ? 2 : 6 + (_high - 6) * count / most,
                              decoration: BoxDecoration(
                                color: count == 0 ? context.shades.edge : _hueOf(context, code),
                                borderRadius: BorderRadius.circular(Corner.small),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: Space.one),
                      // The chosen one has its name on the ground of the ink, as every choice of the app.
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: Space.two,
                          vertical: Space.one,
                        ),
                        decoration: BoxDecoration(
                          color: chosen == code ? context.shades.bone : null,
                          borderRadius: BorderRadius.circular(Corner.inner),
                        ),
                        child: Text(
                          words,
                          textAlign: TextAlign.center,
                          style: context.type.bodySmall?.copyWith(
                            color: chosen == code ? context.shades.onBone : null,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }

  Color _hueOf(BuildContext context, String code) => switch (code) {
    'overdue' => context.hues.coral.hue,
    'no_date' => context.hues.mute.hue,
    _ => context.hues.sky.hue,
  };

  Widget _lying(BuildContext context, int most) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final (code, words, count) in each)
        MergeSemantics(
          child: Semantics(
            button: true,
            selected: chosen == code,
            child: InkWell(
              onTap: () => onChoose(code),
              borderRadius: BorderRadius.circular(Corner.inner),
              child: Container(
                constraints: const BoxConstraints(minHeight: 48),
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  mainAxisAlignment: MainAxisAlignment.center,
                  spacing: Space.one,
                  children: [
                    Row(
                      spacing: Space.two,
                      children: [
                        Expanded(
                          child: Text(
                            words,
                            style: context.type.bodySmall?.copyWith(
                              fontWeight: chosen == code ? FontWeight.w700 : null,
                            ),
                          ),
                        ),
                        if (chosen == code) const Icon(Signs.check, size: 16),
                        Text(formatsOf(context).count(count), style: context.type.titleSmall),
                      ],
                    ),
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: FractionallySizedBox(
                        widthFactor: count == 0 ? 0.01 : count / most,
                        child: Container(
                          height: Space.two,
                          decoration: BoxDecoration(
                            color: count == 0 ? context.shades.edge : _hueOf(context, code),
                            borderRadius: BorderRadius.circular(Corner.small),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
    ],
  );
}

/// How long those that wait have waited, as one band from what came today to what was left lying, each stretch with its
/// count and its words under it.
class WaitedBand extends StatelessWidget {
  const WaitedBand(this.parts, {super.key, required this.says});

  final List<(String, int, Color)> parts;

  /// What the band is of, for whoever hears it.
  final String says;

  @override
  Widget build(BuildContext context) {
    final all = parts.fold(0, (sum, one) => sum + one.$2);

    return Semantics(
      label: says,
      container: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Row(
            spacing: 3,
            children: [
              for (final (_, count, hue) in parts)
                Expanded(
                  // What is few is still seen.
                  flex: 60 + 1000 * count ~/ all,
                  child: Container(
                    height: 44,
                    decoration: BoxDecoration(
                      color: hue,
                      borderRadius: BorderRadius.circular(Corner.small),
                    ),
                  ),
                ),
            ],
          ),
          if (MediaQuery.textScalerOf(context).scale(1) > 1.3)
            for (final one in parts) _word(context, one, isLine: true)
          else
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [for (final one in parts) Expanded(child: _word(context, one))],
            ),
        ],
      ),
    );
  }

  Widget _word(BuildContext context, (String, int, Color) part, {bool isLine = false}) {
    final (words, count, hue) = part;
    final said = Text(words, style: context.type.bodySmall);
    final figure = Row(
      mainAxisSize: MainAxisSize.min,
      spacing: Space.one,
      children: [
        Container(width: 9, height: 9, decoration: bead(context, hue)),
        Text(formatsOf(context).count(count), style: context.type.titleSmall),
      ],
    );

    return isLine
        ? Row(
            spacing: Space.two,
            children: [
              figure,
              Expanded(child: said),
            ],
          )
        : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [figure, said]);
  }
}

/// How many stand at each stage of one way, from asked for to done, in the order they are read: a bead for each stage on
/// one line, full where something stands there.
class StagesOnWay extends StatelessWidget {
  const StagesOnWay(this.stages, {super.key, required this.chief});

  /// Its words and how many stand there: nothing where that is not known.
  final List<(String, int?)> stages;

  /// The stage the page is about: its count is the figure of the piece.
  final int chief;

  static const double _bead = 44, _large = 76;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      for (final (index, (words, count)) in stages.indexed)
        Expanded(
          child: MergeSemantics(
            child: Column(
              spacing: Space.one,
              children: [
                SizedBox(
                  height: _large,
                  child: Row(
                    children: [
                      Expanded(child: _line(context, isDrawn: index > 0)),
                      Container(
                        height: index == chief ? _large : _bead,
                        constraints: BoxConstraints(minWidth: index == chief ? _large : _bead),
                        padding: const EdgeInsets.symmetric(horizontal: Space.two),
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(Corner.pill),
                          color: count != 0 ? context.hues.sky.hue : context.shades.up,
                        ),
                        child: count == null
                            ? Icon(Signs.check, size: 18, color: context.hues.sky.on)
                            : Text(
                                formatsOf(context).count(count),
                                style:
                                    (index == chief
                                            ? context.type.headlineMedium
                                            : context.type.titleSmall)
                                        ?.copyWith(color: count > 0 ? context.hues.sky.on : null),
                              ),
                      ),
                      Expanded(child: _line(context, isDrawn: index < stages.length - 1)),
                    ],
                  ),
                ),
                Text(words, textAlign: TextAlign.center, style: context.type.bodySmall),
              ],
            ),
          ),
        ),
    ],
  );

  Widget _line(BuildContext context, {required bool isDrawn}) =>
      Container(height: 1.5, color: isDrawn ? context.shades.edge : null);
}
