/// How the work of somebody turned out, drawn: a cell for each measure, a bar for what was not whole, and a mark for
/// each task that lies on a table now. What stands in a drawing here is what the server counted, and no score.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../parts/who.dart';
import 'quality_words.dart';

/// How full a measure is, of one: its share, or its counts where too few were counted for a share. Null where nothing
/// was counted.
double? fullOf(Json measure) {
  if (double.tryParse('${measure['share']}') case final share?) return (share / 100).clamp(0, 1);
  final (of, all) = (measure['numerator'], measure['denominator']);

  return of is num && all is num && all > 0 ? (of / all).clamp(0, 1).toDouble() : null;
}

/// Whether it is counted by what should not happen: what had to be done again, what broke off.
bool isUnwanted(Json measure) => measure['more_is_better'] != true;

/// Whether something was counted and it did not come out whole. The web asks it the same way (`asCell`).
bool fellShort(Json measure) => switch (fullOf(measure)) {
  final full? => isUnwanted(measure) ? full > 0 : full < 1,
  null => false,
};

/// What stands on somebody's table now, in one line.
String loadSaid(Strings strings, Json load) => together(strings, [
  strings.plural('workforce.quality.measures.open', load['open'] as int? ?? 0),
  for (final (key, words) in const [
    ('late', 'late'),
    ('in_review', 'inReview'),
    ('stuck', 'stuck'),
  ])
    if (load[key] case final int many when many > 0)
      strings.plural('workforce.quality.measures.$words', many),
]);

/// Every measure of somebody as a cell, in the order of the server: whole, only as far as it came, or hatched where
/// nothing can be said yet. How much each came to stands in words where the row opens.
class MeasureCells extends StatelessWidget {
  const MeasureCells(this.measures, {super.key, this.high = 10});

  final List<Json> measures;
  final double high;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final short = [...measures.where(fellShort)];
    final isTold = measures.any((one) => fullOf(one) != null);
    String t(String key) => qualitySay(strings, 'performance.$key');

    return Semantics(
      label: !isTold
          ? t('silent')
          : short.isEmpty
          ? t('allWhole')
          : '${t('fellShort')}: ${together(strings, [for (final one in short) namedIn(strings, one)])}',
      child: ExcludeSemantics(
        child: SizedBox(
          height: high,
          child: CustomPaint(size: Size.infinite, painter: _Cells(context, measures)),
        ),
      ),
    );
  }
}

/// What the cells mean, once for all rows.
class MeasureKey extends StatelessWidget {
  const MeasureKey({super.key});

  @override
  Widget build(BuildContext context) {
    String t(String key) => qualitySay(Strings.of(context), 'performance.$key');

    return DrawingKey([
      (t('allWhole'), context.hues.teal.hue),
      (t('fellShort'), context.hues.amber.hue),
      (t('notYet'), null),
    ]);
  }
}

class _Cells extends Painted {
  _Cells(super.context, this.measures)
    : isReversed = Directionality.of(context) == TextDirection.rtl;

  final List<Json> measures;
  final bool isReversed;

  @override
  List<Object?> get drawn => [measures, isReversed];

  @override
  void paint(Canvas canvas, Size size) {
    if (measures.isEmpty) return;
    if (isReversed) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    const apart = 3.0;
    final wide = (size.width - apart * (measures.length - 1)) / measures.length;
    for (final (index, one) in measures.indexed) {
      final cell = RRect.fromRectAndRadius(
        Rect.fromLTWH(index * (wide + apart), 0, wide, size.height),
        Radius.circular(size.height / 3),
      );
      final full = fullOf(one);
      if (full == null) {
        hatch(canvas, cell, color: shades.text3.withValues(alpha: 0.6), step: 6);
      } else if (!fellShort(one)) {
        canvas.drawRRect(cell, Paint()..color = hues.teal.hue);
      } else {
        // What is good when it is little is filled by what came out well, so that a full cell is a good one everywhere.
        final held = isUnwanted(one) ? 1 - full : full;
        canvas
          ..save()
          ..clipRRect(cell)
          ..drawRRect(cell, Paint()..color = hues.amber.hue.withValues(alpha: 0.28))
          ..drawRect(
            Rect.fromLTWH(cell.left, 0, wide * held, size.height),
            Paint()..color = hues.amber.hue,
          )
          ..restore();
      }
    }
  }
}

/// One measure by its name and figure over its bar, with its goal marked on it and what it rests on under it.
class MeasureBar extends StatelessWidget {
  const MeasureBar(this.measure, {super.key, this.high = 8});

  final Json measure;
  final double high;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final full = fullOf(measure);
    final target = double.tryParse('${measure['target']}');
    final beneath = saidUnder(context, measure);

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.three,
            children: [
              Expanded(
                child: Text(
                  namedIn(strings, measure),
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                ),
              ),
              Text(measuredSaid(context, measure) ?? '', style: context.type.titleSmall),
            ],
          ),
          Bullet(
            value: full,
            of: 1,
            goal: target == null ? null : target / 100,
            color: (isUnwanted(measure) ? context.hues.amber : context.hues.sky).hue,
            high: high,
          ),
          if (beneath.isNotEmpty)
            Text(beneath, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        ],
      ),
    );
  }
}

/// One measure in a list of all of them: its name, what it came to, and what it rests on under it.
class MeasureLine extends StatelessWidget {
  const MeasureLine(this.measure, {super.key});

  final Json measure;

  @override
  Widget build(BuildContext context) {
    final beneath = saidUnder(context, measure);

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Expanded(
                child: Text(namedIn(Strings.of(context), measure), style: context.type.bodyMedium),
              ),
              Text(
                measuredSaid(context, measure) ?? '',
                style: context.type.titleSmall?.copyWith(
                  color: fellShort(measure) ? context.hues.amber.ink : null,
                ),
              ),
            ],
          ),
          if (beneath.isNotEmpty)
            Text(beneath, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        ],
      ),
    );
  }
}

/// What a measure rests on, in one line: its counts where a share stands over them, its goal and whether it was
/// missed, and how sure it is where that is not the usual.
String saidUnder(BuildContext context, Json measure) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'measures.$key', args);

  final said = [
    if (measure['share'] != null) countsSaid(context, measure),
    if (measure['target'] case final target?)
      t(isUnwanted(measure) ? 'goalDown' : 'goalUp', {'goal': goalSaid(context, target)}),
    if (measure['reaches'] == false) t('short'),
    if (mapOf(measure['state'])['code'] != 'verified') saidIn(strings, measure['state']),
  ];

  return together(strings, [for (final (at, one) in said.indexed) at == 0 ? one : amidLine(one)]);
}

/// What lies on each table now: a mark for each open task over the face it lies with, full where it is late, half
/// where it is stuck, hatched where a review holds it. It is no measure of anybody.
class OnTheirTables extends StatefulWidget {
  const OnTheirTables(this.staff, {super.key, this.grip});

  /// The lines of `GET performance`.
  final List<Json> staff;
  final Cuts? grip;

  @override
  State<OnTheirTables> createState() => _OnTheirTablesState();
}

/// How a task on a table stands.
enum _Task { late, stuck, open, review }

class _OnTheirTablesState extends State<OnTheirTables> {
  Object? _chosen;

  /// More than these are said and not drawn one by one.
  static const _most = 6;

  List<_Task> _tasksOf(Json load) {
    int many(String key) => load[key] as int? ?? 0;
    final (open, late, stuck, review) = (
      many('open'),
      many('late'),
      many('stuck'),
      many('in_review'),
    );
    final drawn = open > _most ? _most : open;

    return [
      for (var n = 0; n < drawn; n++)
        n < late
            ? _Task.late
            : n < late + stuck
            ? _Task.stuck
            : n >= drawn - review
            ? _Task.review
            : _Task.open,
    ];
  }

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.sky,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final head = Headline(qualitySay(strings, 'performance.tables'));
        final busy = [
          for (final one in widget.staff)
            if ((mapOf(one['load'])['open'] as int? ?? 0) > 0) one,
        ];
        final free = [
          for (final one in widget.staff)
            if ((mapOf(one['load'])['open'] as int? ?? 0) == 0)
              ?Somebody.from(one['who'])?.name(strings),
        ];
        final chosen = busy.where((one) => mapOf(one['who'])['id'] == _chosen).firstOrNull;
        String many(String words, String key) => strings.plural(
          'workforce.quality.measures.$words',
          busy.fold<int>(0, (all, one) => all + (mapOf(one['load'])[key] as int? ?? 0)),
        );
        final kinds = {for (final one in busy) ..._tasksOf(mapOf(one['load']))};

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (widget.grip case final cut?) BesideGrip(cut, child: head) else head,
            if (busy.isNotEmpty)
              LayoutBuilder(
                builder: (context, room) {
                  final across = (room.maxWidth / 44).floor().clamp(4, 12);

                  return Wrap(
                    runSpacing: Space.three,
                    crossAxisAlignment: WrapCrossAlignment.end,
                    children: [
                      for (final one in busy)
                        SizedBox(width: room.maxWidth / across, child: _table(context, one)),
                    ],
                  );
                },
              ),
            if (chosen != null)
              Text(
                '${isolated(Somebody.from(chosen['who'])?.name(strings) ?? '')}: '
                '${loadSaid(strings, mapOf(chosen['load']))}',
                style: context.type.titleSmall,
              ),
            if (kinds.isNotEmpty)
              Wrap(
                spacing: Space.four,
                runSpacing: Space.one,
                children: [
                  for (final (kind, says) in [
                    (_Task.late, many('late', 'late')),
                    (_Task.stuck, many('stuck', 'stuck')),
                    (_Task.review, many('inReview', 'in_review')),
                  ])
                    if (kinds.contains(kind))
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: 6,
                        children: [
                          SizedBox(width: 20, child: _TaskMark(kind)),
                          Flexible(child: Text(says, style: context.type.bodySmall)),
                        ],
                      ),
                ],
              ),
            if (free.isNotEmpty)
              Text(
                qualitySay(strings, 'performance.free', {'names': together(strings, free)}),
                style: context.type.bodySmall,
              ),
          ],
        );
      },
    ),
  );

  Widget _table(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final who = Somebody.from(one['who']);
    final id = mapOf(one['who'])['id'];
    final isChosen = _chosen == id;
    void press() => setState(() => _chosen = isChosen ? null : id);

    return Semantics(
      label: '${who?.name(strings) ?? ''}: ${loadSaid(strings, mapOf(one['load']))}',
      button: true,
      selected: isChosen,
      onTap: press,
      excludeSemantics: true,
      child: InkWell(
        key: ValueKey('table:$id'),
        onTap: press,
        borderRadius: BorderRadius.circular(Corner.small),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 6),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              mainAxisAlignment: MainAxisAlignment.end,
              spacing: 3,
              children: [
                for (final task in _tasksOf(mapOf(one['load'])).reversed) _TaskMark(task),
                if (who != null) WhoFace(who, size: 32, isMarked: false),
                DecoratedBox(
                  decoration: bead(context, isChosen ? context.shades.text : Colors.transparent),
                  child: const SizedBox(width: 20, height: 3),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _TaskMark extends StatelessWidget {
  const _TaskMark(this.task);

  final _Task task;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 9,
    width: 32,
    child: DecoratedBox(
      decoration: bead(
        context,
        switch (task) {
          _Task.late => context.shades.text,
          _Task.stuck => context.shades.text.withValues(alpha: 0.5),
          _ => null,
        },
        edge: context.shades.text,
        width: 1.4,
      ),
      child: task == _Task.review
          ? CustomPaint(painter: _Held(context.shades.text))
          : const SizedBox.expand(),
    ),
  );
}

class _Held extends CustomPainter {
  _Held(this.ink);

  final Color ink;

  @override
  void paint(Canvas canvas, Size size) => hatch(
    canvas,
    RRect.fromRectAndRadius(Offset.zero & size, Radius.circular(size.height / 2)),
    color: ink,
    step: 5,
  );

  @override
  bool shouldRepaint(_Held old) => old.ink != ink;
}
