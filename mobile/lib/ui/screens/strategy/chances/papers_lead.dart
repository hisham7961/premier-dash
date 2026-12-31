/// The papers as they are seen first: how long the oldest has lain without an answer, every one of them on the same
/// days up to today, and the one that is to be read now.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../office/brief_points.dart' show LargeSentence;
import '../parts/coded.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'chance_desk.dart';

/// Waiting for a yes is azure, approved teal, written on after its approval amber. A draft is an outline.
HueStep? hueOfPaper(Object? review, Spectrum hues) => switch (wordOf(review)) {
  'waiting' => hues.azure,
  'approved' => hues.teal,
  'older' => hues.amber,
  _ => null,
};

bool _isApproved(Json one) => wordOf(one['review']) == 'approved';

int? _daysOf(Json one) => switch (DateTime.tryParse('${one['written_on']}')) {
  null => null,
  final at => math.max(
    0,
    DateUtils.dateOnly(Formats.toBusiness(DateTime.now()))
        .difference(DateUtils.dateOnly(Formats.toBusiness(at)))
        .inDays,
  ),
};

/// The paper that wants somebody first: the one that has waited longest for an answer, else the draft that has lain
/// longest.
Json? firstPaper(List<Json> papers) {
  Json? oldest(List<String> states) => [
    for (final one in papers)
      if (states.contains(wordOf(one['review'])) && _daysOf(one) != null) one,
  ].fold(null, (most, one) => most == null || _daysOf(one)! > _daysOf(most)! ? one : most);

  return oldest(const ['waiting']) ?? oldest(const ['draft', 'older']);
}

/// A sheet with its corner folded away: whole in the hue of its state, an outline while it is a draft, with a check once
/// it was approved.
class PaperSheet extends StatelessWidget {
  const PaperSheet(this.review, {super.key, this.high = 28});

  final Object? review;
  final double high;

  @override
  Widget build(BuildContext context) {
    final hue = hueOfPaper(review, context.hues);

    return ExcludeSemantics(
      child: SizedBox(
        width: high * 0.8,
        height: high,
        child: CustomPaint(
          painter: _Sheet(hue?.hue, context),
          child: wordOf(review) == 'approved'
              ? Center(
                  child: Icon(Signs.check, size: high * 0.5, color: hue?.on),
                )
              : null,
        ),
      ),
    );
  }
}

class _Sheet extends Painted {
  _Sheet(this.hue, super.context);

  final Color? hue;

  @override
  List<Object?> get drawn => [hue];

  @override
  void paint(Canvas canvas, Size size) {
    final (wide, high) = (size.width, size.height);
    final fold = wide * 0.34;
    const round = Radius.circular(Corner.mark);
    final sheet = Path()
      ..moveTo(0, Corner.mark)
      ..arcToPoint(const Offset(Corner.mark, 0), radius: round)
      ..lineTo(wide - fold, 0)
      ..lineTo(wide, fold)
      ..lineTo(wide, high - Corner.mark)
      ..arcToPoint(Offset(wide - Corner.mark, high), radius: round)
      ..lineTo(Corner.mark, high)
      ..arcToPoint(Offset(0, high - Corner.mark), radius: round)
      ..close();
    canvas
      ..drawPath(sheet, Paint()..color = hue ?? shades.tile)
      ..drawPath(
        sheet,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = hue ?? shades.text2,
      );
  }
}

/// Every paper at the day it was written, on one run of days that ends today, and behind it how long it has lain. From
/// left to right in both languages.
class PapersInTime extends StatefulWidget {
  const PapersInTime(this.papers, {super.key, required this.desk, required this.first, this.grip});

  final List<Json> papers;
  final ChanceDesk desk;

  /// Null where each is approved.
  final Json? first;
  final Cuts? grip;

  @override
  State<PapersInTime> createState() => _PapersInTimeState();
}

class _PapersInTimeState extends State<PapersInTime> {
  /// So many have a line of their own. Those that lie without an answer go before the others.
  static const _most = 6;

  Object? _held;

  ChanceDesk get _desk => widget.desk;

  @override
  Widget build(BuildContext context) {
    final dated = [
      for (final one in widget.papers)
        if (_daysOf(one) != null) one,
    ];
    final lanes = [
      ...dated.where((one) => !_isApproved(one)),
      ...dated.where(_isApproved),
    ].take(_most).toList()..sort((a, b) => _daysOf(b)!.compareTo(_daysOf(a)!));
    final all = lanes.map((one) => _daysOf(one)!).fold(1, math.max);
    final first = widget.first;
    final waits = wordOf(first?['review']) == 'waiting';
    final held = lanes.where((one) => one['id'] == _held).firstOrNull;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: _desk.t(
        'phone.papers.${first == null
            ? 'approved'
            : waits
            ? 'longest'
            : 'draft'}',
      ),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              LargeSentence(
                first == null
                    ? _desk.many('phone.papers.count', widget.papers.length)
                    : _desk.many('papers.lies', _daysOf(first)!),
                style: FigureSize.lead.style(context),
              ),
              if (lanes.isNotEmpty)
                Directionality(
                  textDirection: TextDirection.ltr,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final one in lanes) _lane(context, one, all),
                      const SizedBox(height: Space.one),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text(isolated(_desk.day(lanes.first['written_on'])), style: quiet),
                          Text(_desk.t('papers.today'), style: quiet),
                        ],
                      ),
                    ],
                  ),
                ),
              Padding(
                padding: EdgeInsetsDirectional.only(end: widget.grip?.bottomEnd?.width ?? 0),
                child: ProseText(
                  held == null
                      ? beside(_desk.strings, [
                          for (final state in const ['waiting', 'draft', 'approved'])
                            if (widget.papers.where((one) => wordOf(one['review']) == state).length
                                case final count when count > 0)
                              '${_desk.t('papers.states.$state')} ${isolated(_desk.count(count))}',
                        ])
                      : beside(_desk.strings, [
                          isolated('${held['name']}'),
                          _desk.many('papers.lies', _daysOf(held)!),
                        ]),
                  style: quiet,
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _lane(BuildContext context, Json one, int all) {
    const high = 28.0;
    final days = _daysOf(one)!;
    final hue = hueOfPaper(one['review'], context.hues);
    final isHeld = one['id'] == _held;

    return Semantics(
      button: true,
      selected: isHeld,
      excludeSemantics: true,
      label: beside(_desk.strings, [
        isolated('${one['name']}'),
        _desk.label(one['review']),
        _desk.many('papers.lies', days),
      ]),
      onTap: () => _hold(one),
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          borderRadius: BorderRadius.circular(Corner.inner),
          onTap: () => _hold(one),
          child: Ink(
            decoration: BoxDecoration(
              color: isHeld ? context.shades.line : null,
              borderRadius: BorderRadius.circular(Corner.inner),
            ),
            child: SizedBox(
              height: 44,
              child: LayoutBuilder(
                builder: (context, room) {
                  const wide = high * 0.8;
                  // A sheet has its own width: one of today still lies before the end of the line.
                  final at = (1 - days / all) * (room.maxWidth - wide - 3);

                  return Stack(
                    alignment: Alignment.centerLeft,
                    children: [
                      Positioned.fill(
                        child: Center(child: Container(height: 1, color: context.shades.line)),
                      ),
                      if (!_isApproved(one))
                        Positioned(
                          left: at + wide / 2,
                          right: 3,
                          height: 12,
                          child: hue == null
                              ? Hatched(step: 6, color: context.shades.text2)
                              : ColoredBox(color: hue.hue),
                        ),
                      Positioned(
                        right: 0,
                        top: 0,
                        bottom: 0,
                        width: 3,
                        child: ColoredBox(color: context.shades.text),
                      ),
                      Positioned(
                        left: at,
                        child: PaperSheet(one['review'], high: high),
                      ),
                    ],
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
  }

  void _hold(Json one) {
    Feel.choose();
    setState(() => _held = one['id'] == _held ? null : one['id']);
  }
}

/// The paper that is to be read now: what it comes to, how much money it needs, and the way to it. On lime only for
/// whoever may answer it.
class PaperToRead extends StatelessWidget {
  const PaperToRead(this.one, {super.key, required this.desk, this.others = 0, this.grip});

  final Json one;
  final ChanceDesk desk;

  /// How many more wait for an answer.
  final int others;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('papers.$key', args);
    final isTheirs = desk.may('strategy.approve') && wordOf(one['review']) == 'waiting';
    final lacking = rowsOf(mapOf(one['gaps'])['rows']).length;
    final open = desk.tap(context, '/strategy/papers/${one['id']}');

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                desk.label(one['review']) ?? desk.notKnown,
                style: context.type.titleMedium,
              ),
            ),
            LargeSentence(isolated('${one['name']}'), style: context.type.headlineSmall),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (desk.label(one['verdict']) case final said?)
                  Text(said, style: context.type.titleSmall),
                if (lacking > 0) ProseText(desk.many('papers.lacks', lacking)),
                for (final line in sentencesOf(desk.strings, mapOf(one['verdict'])['because']))
                  ProseText(line, style: context.type.bodySmall),
              ],
            ),
            EntryRow(
              name: t('columns.needed'),
              figureText: desk.sum(one['needed']) ?? t('notWorkedOut'),
            ),
            if (others > 0)
              ProseText(desk.many('papers.alsoWait', others), style: context.type.bodySmall),
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  t(isTheirs ? 'readAndAnswer' : 'read'),
                  kind: isTheirs ? ActKind.main : ActKind.usual,
                  onPressed: open,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// What most of the papers that are here agree on, said once under them.
class UsualPaper {
  UsualPaper(ChanceDesk desk, List<Json> papers)
    : needed = _most([for (final one in papers) desk.sum(one['needed'])]),
      verdict = _most([for (final one in papers) desk.label(one['verdict'])]);

  final String? needed;
  final String? verdict;

  static String? _most(List<String?> all) {
    if (all.length < 3) return null;
    final counts = <String, int>{};
    for (final one in all.nonNulls) {
      counts[one] = (counts[one] ?? 0) + 1;
    }
    final most = counts.entries.fold<MapEntry<String, int>?>(
      null,
      (most, one) => most == null || one.value > most.value ? one : most,
    );

    return most != null && most.value * 2 > all.length ? most.key : null;
  }
}

/// A paper in a list: how it stands, whether what was asked is met and how much money it needs where that is not as with
/// most of them, and what it lacks.
class PaperRow extends StatelessWidget {
  const PaperRow(this.desk, this.one, {super.key, this.ofOne = false, this.usual});

  final ChanceDesk desk;
  final Json one;

  /// They are all about the opportunity in view, which is not named again.
  final bool ofOne;
  final UsualPaper? usual;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('papers.$key', args);
    final gaps = mapOf(one['gaps']);
    final lacking = rowsOf(gaps['rows']).length;
    final (needed, verdict) = (desk.sum(one['needed']), desk.label(one['verdict']));
    final hasSum = usual?.needed == null || needed != usual?.needed;
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return EntryRow(
      name: isolated('${one['name']}'),
      lead: PaperSheet(one['review'], high: 24),
      about: beside(desk.strings, [
        desk.label(one['review']),
        if (verdict != null && verdict != usual?.verdict) amidLine(verdict),
      ]),
      figureText: hasSum ? needed ?? t('notWorkedOut') : null,
      under: hasSum && needed != null && usual?.needed == null ? t('columns.needed') : null,
      goesOn: true,
      onTap: desk.tap(context, '/strategy/papers/${one['id']}'),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!ofOne && one['opportunity'] != null)
            ProseText(isolated(desk.title(one['opportunity'])), style: small),
          if (one['written_on'] case final String at)
            ProseText(
              beside(desk.strings, [
                t('writtenAs', {'n': desk.count(one['version']), 'when': desk.time(at)}),
                if (((one['round'] as num?) ?? 1) > 1)
                  amidLine(t('round', {'n': desk.count(one['round'])})),
              ]),
              style: small,
            ),
          if (sentenceOf(desk.strings, one['out_of_date']) case final said?)
            ProseText(said, style: small),
          if (lacking > 0)
            ProseText(
              desk.many('papers.lacks', lacking),
              style: context.type.bodySmall?.copyWith(color: context.shades.critical),
            ),
          if (gaps['withheld'] == true)
            ProseText(desk.strings('strategy.parts.region.withheld'), style: small),
        ],
      ),
    );
  }
}

/// The papers that are here, and once under them what most agree on.
class PaperRows extends StatelessWidget {
  const PaperRows(this.papers, {super.key, required this.desk});

  final List<Json> papers;
  final ChanceDesk desk;

  @override
  Widget build(BuildContext context) {
    final usual = UsualPaper(desk, papers);
    final said = [
      if (usual.needed case final sum?) desk.says(desk.t('papers.columns.needed'), sum),
      ?usual.verdict,
    ];

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in papers) PaperRow(desk, one, key: ValueKey(one['id']), usual: usual),
          if (said.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: ProseText(
                desk.t('papers.allOf', {
                  'what': beside(desk.strings, [
                    for (final (at, words) in said.indexed) at == 0 ? words : amidLine(words),
                  ]),
                }),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
        ],
      ),
    );
  }
}
