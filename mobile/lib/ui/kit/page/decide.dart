/// What waits for this person, decided where it stands: with the finger sideways, or with the buttons under it.
///
/// A swipe never does more than its button does. It asks the same question where the button asks one, and a matter
/// leaves its place only when the answer has been taken.
library;

import 'dart:math' as math;

import 'package:flutter/semantics.dart' show CustomSemanticsAction;
import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ProseText, directionOf, readersEdge;
import '../act.dart';
import '../said.dart';
import '../signs.dart';
import '../tile.dart';
import '../touch.dart';

/// One answer to a matter.
class Answer {
  const Answer(this.words, this.sign, this.give, {this.harms = false});

  final String words;
  final IconData sign;

  /// Gives it, after asking what has to be asked. True where the matter is settled by it and may go.
  final Future<bool> Function() give;

  /// Something is refused or taken away by it.
  final bool harms;
}

/// Lets a row or a tile be answered with the finger. Towards the end of the line is [onward], back is [back].
class Swipe extends StatefulWidget {
  const Swipe({
    super.key,
    this.onward,
    this.back,
    this.onGone,
    this.radius = 0,
    required this.child,
  });

  final Answer? onward;
  final Answer? back;

  /// The matter has left the page. The list behind it is told here and not before.
  final VoidCallback? onGone;
  final double radius;
  final Widget child;

  @override
  State<Swipe> createState() => _SwipeState();
}

class _SwipeState extends State<Swipe> with TickerProviderStateMixin {
  /// How far the finger has moved it, along the line of reading.
  late final _way = AnimationController.unbounded(vsync: this);
  late final _room = AnimationController(vsync: this, value: 1, duration: Time.base);
  bool _isPast = false;
  bool _isAsking = false;

  static const _far = 104.0;

  @override
  void dispose() {
    _way.dispose();
    _room.dispose();
    super.dispose();
  }

  bool get _isRight => Directionality.of(context) == TextDirection.rtl;

  void _move(DragUpdateDetails drag) {
    if (_isAsking) return;
    final by = drag.primaryDelta! * (_isRight ? -1 : 1);
    var next = _way.value + by;
    if (widget.onward == null) next = math.min(0, next);
    if (widget.back == null) next = math.max(0, next);
    _way.value = next;
    final isPast = next.abs() > _far;
    if (isPast != _isPast) {
      _isPast = isPast;
      Feel.choose();
      setState(() {});
    }
  }

  Future<void> _let(DragEndDetails _) async {
    if (_isAsking) return;
    final answer = _way.value > 0 ? widget.onward : widget.back;
    if (!_isPast || answer == null) return _home();
    await _give(answer, _way.value.sign);
  }

  Future<void> _give(Answer answer, double way) async {
    setState(() => _isAsking = true);
    final isSettled = await answer.give();
    if (!mounted) return;
    if (!isSettled) {
      setState(() => _isAsking = false);
      return _home();
    }
    if (!MediaQuery.disableAnimationsOf(context)) {
      final wide = (context.findRenderObject()! as RenderBox).size.width;
      await _way.animateTo(way * (wide + 24), duration: Time.quick, curve: spring);
      if (!mounted) return;
      await _room.animateTo(0, curve: spring);
      if (!mounted) return;
    }
    widget.onGone?.call();
  }

  Future<void> _home() async {
    _isPast = false;
    if (MediaQuery.disableAnimationsOf(context)) {
      _way.value = 0;
    } else {
      await _way.animateTo(0, duration: Time.quick, curve: spring);
    }
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) => Semantics(
    customSemanticsActions: {
      for (final (answer, way) in [(widget.onward, 1.0), (widget.back, -1.0)])
        if (answer != null) CustomSemanticsAction(label: answer.words): () => _give(answer, way),
    },
    child: SizeTransition(
      sizeFactor: _room,
      alignment: AlignmentDirectional.topStart,
      child: GestureDetector(
        onHorizontalDragUpdate: _move,
        onHorizontalDragEnd: _let,
        onHorizontalDragCancel: _isAsking ? null : _home,
        child: AnimatedBuilder(
          animation: _way,
          builder: (context, child) {
            final by = _way.value;
            final answer = by > 0 ? widget.onward : widget.back;

            return ClipRRect(
              borderRadius: BorderRadius.circular(widget.radius),
              child: Stack(
                children: [
                  if (by != 0 && answer != null)
                    Positioned.fill(
                      child: _Behind(answer, isAtStart: by > 0, isPast: _isPast, by: by.abs()),
                    ),
                  Transform.translate(offset: Offset(_isRight ? -by : by, 0), child: child),
                ],
              ),
            );
          },
          child: widget.child,
        ),
      ),
    ),
  );
}

/// What will be answered when the finger lets go, on the ground the row uncovers.
class _Behind extends StatelessWidget {
  const _Behind(this.answer, {required this.isAtStart, required this.isPast, required this.by});

  final Answer answer;
  final bool isAtStart;
  final bool isPast;
  final double by;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final ink = !isPast
        ? shades.text2
        : answer.harms
        ? shades.critical
        : shades.onBone;

    return ExcludeSemantics(
      child: ColoredBox(
        color: isPast && !answer.harms ? shades.bone : shades.up,
        child: Align(
          alignment: isAtStart ? AlignmentDirectional.centerStart : AlignmentDirectional.centerEnd,
          child: SizedBox(
            width: math.max(by, 72),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              spacing: Space.one,
              children: [
                Icon(answer.sign, size: 22, color: ink),
                Text(
                  answer.words,
                  textAlign: TextAlign.center,
                  maxLines: 2,
                  overflow: TextOverflow.clip,
                  style: context.type.labelSmall?.copyWith(color: ink),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Something that waits for an answer.
class Matter {
  const Matter({
    required this.key,
    required this.what,
    this.kind,
    this.whose,
    this.why,
    this.due,
    this.figure,
    this.yes,
    this.no,
    this.onOpen,
  });

  final Object key;
  final String what;

  /// What it is a matter of: a payment, a paper, a price.
  final String? kind;

  /// The company, the brand, the person it is about, by its name: it stands under the sentence, in its own direction.
  final String? whose;
  final String? why;

  /// Until when, or since when.
  final String? due;
  final Widget? figure;
  final Answer? yes;
  final Answer? no;
  final VoidCallback? onOpen;
}

/// The matters that wait for this person, one at a time: the first in full on the ground of the signal, the edge of
/// the next beneath it. An answered one leaves and the next steps up.
class Matters extends StatefulWidget {
  const Matters(
    this.waiting, {
    super.key,
    required this.title,
    required this.emptySays,
    this.emptyBody,
    this.onAll,
    this.allSays,
    this.grip,
  });

  /// The corner taken out of its head for what stands above it.
  final Cuts? grip;

  /// The most pressing first.
  final List<Matter> waiting;
  final String title;

  /// Where nothing waits.
  final String emptySays;
  final String? emptyBody;

  /// To the whole list.
  final VoidCallback? onAll;
  final String? allSays;

  @override
  State<Matters> createState() => _MattersState();
}

class _MattersState extends State<Matters> {
  final _gone = <Object>{};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final left = [
      for (final one in widget.waiting)
        if (!_gone.contains(one.key)) one,
    ];
    if (left.isEmpty) {
      return Tile(
        grip: widget.grip,
        padding: Tile.room.copyWith(top: Tile.room.top + (widget.grip?.topStart?.height ?? 0)),
        child: Blank(
          title: widget.emptySays,
          body: widget.emptyBody,
          sign: Signs.check,
          room: Room.row,
        ),
      );
    }
    final first = left.first;
    final next = left.length > 1 ? left[1] : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AnimatedSwitcher(
          duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
          switchInCurve: spring,
          transitionBuilder: (child, coming) => FadeTransition(
            opacity: coming,
            child: ScaleTransition(
              scale: Tween(begin: 0.96, end: 1.0).animate(coming),
              child: child,
            ),
          ),
          layoutBuilder: (now, _) => now ?? const SizedBox.shrink(),
          child: Swipe(
            key: ValueKey(first.key),
            radius: Corner.tile,
            onward: first.yes,
            back: first.no,
            onGone: () => setState(() => _gone.add(first.key)),
            child: _First(
              first,
              title: widget.title,
              count: strings('kit.step', {'at': 1, 'all': left.length}),
              isAlone: left.length == 1,
              grip: widget.grip,
              onSettled: () => setState(() => _gone.add(first.key)),
            ),
          ),
        ),
        if (next != null)
          _Next(next.what, says: widget.allSays ?? strings('kit.open'), onAll: widget.onAll),
      ],
    );
  }
}

class _First extends StatefulWidget {
  const _First(
    this.matter, {
    required this.title,
    required this.count,
    required this.isAlone,
    required this.onSettled,
    required this.grip,
  });

  final Cuts? grip;
  final Matter matter;
  final String title;
  final String count;
  final bool isAlone;
  final VoidCallback onSettled;

  @override
  State<_First> createState() => _FirstState();
}

class _FirstState extends State<_First> {
  Answer? _under;

  Future<void> _give(Answer answer) async {
    setState(() => _under = answer);
    final isSettled = await answer.give();
    if (!mounted) return;
    setState(() => _under = null);
    if (isSettled) widget.onSettled();
  }

  @override
  Widget build(BuildContext context) {
    final matter = widget.matter;

    final notch = widget.grip?.topStart;

    return Tile(
      rank: Rank.signal,
      grip: widget.grip,
      padding: Tile.room.copyWith(top: notch == null ? null : 0),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall;
          final head = Row(
            spacing: Space.two,
            children: [
              const Icon(Signs.bell, size: 20),
              Expanded(
                child: Semantics(
                  header: true,
                  child: Text(widget.title, style: context.type.labelLarge),
                ),
              ),
              if (!widget.isAlone) Text(widget.count, style: quiet),
            ],
          );

          return IconTheme.merge(
            data: IconThemeData(color: context.shades.text),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Beside the foot of what grips into it there is half a line.
                if (notch == null) head else BesideGrip(widget.grip, child: head),
                const SizedBox(height: Space.three),
                InkWell(
                  onTap: matter.onOpen,
                  borderRadius: BorderRadius.circular(Corner.inner),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (matter.kind != null || matter.due != null)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 2),
                          child: Text([?matter.kind, ?matter.due].join('  ·  '), style: quiet),
                        ),
                      // A sentence of this size is read at any setting: it grows by a quarter and leaves the window
                      // to what it is about.
                      MediaQuery.withClampedTextScaling(
                        maxScaleFactor: 1.25,
                        child: ProseText(
                          matter.what,
                          style: context.type.headlineSmall?.copyWith(
                            fontSize: TypeStep.four + 2,
                            height: 1.3,
                          ),
                        ),
                      ),
                      if (matter.whose case final whose?)
                        Padding(
                          padding: const EdgeInsets.only(top: Space.one),
                          child: Text(
                            whose,
                            textDirection: directionOf(whose),
                            textAlign: readersEdge(context),
                            style: context.type.labelLarge,
                          ),
                        ),
                      if (matter.why case final why?)
                        Padding(
                          padding: const EdgeInsets.only(top: Space.one),
                          child: ProseText(why, style: context.type.bodyMedium),
                        ),
                      if (matter.figure != null)
                        Padding(
                          padding: const EdgeInsets.only(top: Space.three),
                          child: matter.figure,
                        ),
                    ],
                  ),
                ),
                if (matter.yes != null || matter.no != null || matter.onOpen != null) ...[
                  const SizedBox(height: Space.four),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Expanded(
                        child: Wrap(
                          spacing: Space.two,
                          runSpacing: Space.two,
                          children: [
                            if (matter.yes case final yes?)
                              Act(
                                yes.words,
                                kind: ActKind.bone,
                                sign: yes.sign,
                                isUnderWay: _under == yes,
                                onPressed: _under == null ? () => _give(yes) : null,
                              ),
                            if (matter.yes == null && matter.onOpen != null)
                              Act(
                                Strings.of(context)('kit.open'),
                                kind: ActKind.bone,
                                onPressed: matter.onOpen,
                              ),
                            if (matter.no case final no?)
                              Act(
                                no.words,
                                kind: ActKind.plain,
                                isUnderWay: _under == no,
                                onPressed: _under == null ? () => _give(no) : null,
                              ),
                          ],
                        ),
                      ),
                      if (matter.yes != null && matter.onOpen != null)
                        RoundAct(
                          Signs.openIn,
                          ground: context.shades.bone,
                          ink: context.shades.onBone,
                          size: 46,
                          says: Strings.of(context)('kit.open'),
                          onPressed: matter.onOpen!,
                        ),
                    ],
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

/// The edge of what waits behind the first one, which leads to all of them.
class _Next extends StatelessWidget {
  const _Next(this.what, {required this.says, required this.onAll});

  final String what;
  final String says;
  final VoidCallback? onAll;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(12, 0, 12, 0),
    child: Material(
      color: context.shades.tile,
      borderRadius: const BorderRadius.vertical(bottom: Radius.circular(Corner.tile - 4)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onAll,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 11, 12, 13),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  what,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  softWrap: false,
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                ),
              ),
              if (onAll != null) ...[
                const SizedBox(width: Space.two),
                Text(says, style: context.type.labelLarge?.copyWith(fontSize: TypeStep.one)),
                Icon(Signs.onward, size: 16, color: context.shades.text3),
              ],
            ],
          ),
        ),
      ),
    ),
  );
}
