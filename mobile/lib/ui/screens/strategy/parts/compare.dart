/// Things put beside one another. A table with a column for each does not fit a phone, so each is a card of
/// its own with the same lines in the same order. The names of all of them stand over the cards: a press on one brings its
/// card, and so does a stroke.
library;

import 'dart:math' as math;

import 'package:flutter/foundation.dart' show mapEquals;
import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import 'facts.dart';

/// One line of a comparison.
class ComparedLine {
  const ComparedLine(this.label, {this.value, this.note});

  /// A fact as [FactValue] takes it. It says itself that there is none, and why.
  ComparedLine.fact(this.label, Map<String, dynamic>? fact, {this.note}) : value = FactValue(fact);

  final String label;

  /// Null where it is not known for this one, which is said.
  final Widget? value;

  /// That it does not mean the same for all of them, for instance.
  final String? note;
}

class Compared {
  const Compared({required this.title, required this.lines, this.subtitle, this.note, this.onTap});

  final String title;

  /// Under its name, before what is compared.
  final String? subtitle;

  /// The same labels in the same order on every one.
  final List<ComparedLine> lines;
  final Widget? note;
  final VoidCallback? onTap;
}

class CompareCards extends StatefulWidget {
  const CompareCards({super.key, required this.items});

  final List<Compared> items;

  @override
  State<CompareCards> createState() => _CompareCardsState();
}

class _CompareCardsState extends State<CompareCards> {
  final _scroll = ScrollController();
  int _at = 0;
  double _step = 1;

  final _drawn = <int, GlobalKey>{};
  Map<int, double> _highs = const {};
  double _high = 0;

  /// How high each card is by itself. The page takes the height of the one in view: under a short card there would
  /// otherwise be as much bare ground as the longest of them needs.
  void _measure() {
    if (!mounted) return;
    final highs = {
      for (final MapEntry(key: at, value: key) in _drawn.entries)
        if (key.currentContext?.size case final size?) at: size.height,
    };
    if (!mapEquals(highs, _highs)) setState(() => _highs = highs);
  }

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      final at = (_scroll.offset / _step).round().clamp(0, widget.items.length - 1);
      if (at != _at) setState(() => _at = at);
    });
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  @override
  void didUpdateWidget(CompareCards old) {
    super.didUpdateWidget(old);
    // One that was looked at last can be gone.
    if (_at >= widget.items.length) _at = widget.items.isEmpty ? 0 : widget.items.length - 1;
  }

  void _go(int to) {
    final target = (to * _step).clamp(0.0, _scroll.position.maxScrollExtent);
    _scroll.glideTo(context, target, within: Time.base);
    setState(() => _at = to);
  }

  @override
  Widget build(BuildContext context) {
    final items = widget.items;
    if (items.isEmpty) return const SizedBox.shrink();

    return LayoutBuilder(
      builder: (context, box) {
        // As many beside each other as have room, each whole: one on a phone, two or three where the page is wide.
        final least = MediaQuery.textScalerOf(context).scale(_least);
        final inView = math.max(1, (box.maxWidth + _between) ~/ (least + _between));
        final areAllInView = items.length <= inView;
        final width = (box.maxWidth - _between * (inView - 1)) / inView;
        _step = width + _between;
        // A name that has no room beside another is told by its beginning, and whole on its card.
        final isAlone = inView == 1 && items.every((one) => _short(one.title) == one.title);
        if (areAllInView) {
          return IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: _between,
              children: [
                for (final item in items) Expanded(child: _card(context, item, isNamed: true)),
              ],
            ),
          );
        }

        WidgetsBinding.instance.addPostFrameCallback((_) => _measure());
        final high = [for (var at = _at; at < _at + inView && at < items.length; at++) ?_highs[at]]
            .fold(0.0, math.max);
        final isGrowing = high >= _high;
        _high = high;
        final line = SingleChildScrollView(
          controller: _scroll,
          scrollDirection: Axis.horizontal,
          physics: _Stops(_step),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: _between,
            children: [
              for (final (at, item) in items.indexed)
                SizedBox(
                  key: _drawn.putIfAbsent(at, GlobalKey.new),
                  width: width,
                  child: _card(context, item, isNamed: !isAlone || item.onTap != null),
                ),
            ],
          ),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            // Who stands beside whom is in sight, and a press goes to it as a stroke does.
            Segments<int>(
              isWide: true,
              choices: [for (final (at, item) in items.indexed) (at, isolated(_short(item.title)))],
              chosen: _at,
              onChoose: _go,
            ),
            if (high == 0)
              line
            else
              AnimatedContainer(
                // It grows at once, so that nothing of the card that comes is cut, and draws in after it.
                duration: isGrowing || MediaQuery.disableAnimationsOf(context)
                    ? Duration.zero
                    : Time.base,
                curve: spring,
                height: high,
                child: ClipRect(
                  child: OverflowBox(
                    alignment: Alignment.topCenter,
                    minHeight: 0,
                    maxHeight: double.infinity,
                    child: line,
                  ),
                ),
              ),
          ],
        );
      },
    );
  }

  static String _short(String name) {
    if (name.length <= 24) return name;
    final cut = name.substring(0, 24);
    final word = cut.lastIndexOf(' ');

    return '${cut.substring(0, word > 8 ? word : 24).trim()}…';
  }

  static const double _least = 300;
  static const double _between = Space.three;

  /// [isNamed] where its name is not said over it already, or its way stands beside the name.
  Widget _card(BuildContext context, Compared item, {required bool isNamed}) {
    final strings = Strings.of(context);

    return Tile(
      title: isNamed ? isolated(item.title) : null,
      about: isNamed ? item.subtitle : null,
      onOpen: item.onTap == null ? null : (_) => item.onTap!(),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (!isNamed)
                if (item.subtitle case final words?) ProseText(words, style: quiet),
              for (final line in item.lines)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    FigureRow(
                      start: Text(line.label, style: quiet),
                      end:
                          line.value ??
                          Text(strings('strategy.parts.chart.notKnown'), style: quiet),
                    ),
                    if (line.note case final words? when words.isNotEmpty)
                      ProseText(words, style: quiet),
                  ],
                ),
              ?item.note,
            ],
          );
        },
      ),
    );
  }
}

/// Comes to rest at the beginning of a card.
class _Stops extends ScrollPhysics {
  const _Stops(this.step, {super.parent});

  final double step;

  @override
  _Stops applyTo(ScrollPhysics? ancestor) => _Stops(step, parent: buildParent(ancestor));

  @override
  Simulation? createBallisticSimulation(ScrollMetrics position, double velocity) {
    if (velocity <= 0 && position.pixels <= position.minScrollExtent ||
        velocity >= 0 && position.pixels >= position.maxScrollExtent) {
      return super.createBallisticSimulation(position, velocity);
    }
    final at = position.pixels / step;
    final to =
        (velocity.abs() < toleranceFor(position).velocity
            ? at.roundToDouble()
            : (velocity > 0 ? at.ceilToDouble() : at.floorToDouble())) *
        step;
    final target = to.clamp(position.minScrollExtent, position.maxScrollExtent);

    return target == position.pixels
        ? null
        : ScrollSpringSimulation(
            this.spring,
            position.pixels,
            target,
            velocity,
            tolerance: toleranceFor(position),
          );
  }

  @override
  bool get allowImplicitScrolling => false;
}
