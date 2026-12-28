/// Things put beside one another. A table with a column for each does not fit a phone, so each is a card of
/// its own with the same lines in the same order, swiped from one to the next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../kit/signs.dart';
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
    MediaQuery.disableAnimationsOf(context)
        ? _scroll.jumpTo(target)
        : _scroll.animateTo(
            target,
            duration: const Duration(milliseconds: 220),
            curve: Curves.easeOutCubic,
          );
    setState(() => _at = to);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final items = widget.items;
    if (items.isEmpty) return const SizedBox.shrink();

    return LayoutBuilder(
      builder: (context, box) {
        // The edge of the next one shows that there is a next one.
        final width = items.length == 1 ? box.maxWidth : (box.maxWidth * 0.86).clamp(0.0, 420.0);
        _step = width + 12;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            SingleChildScrollView(
              controller: _scroll,
              scrollDirection: Axis.horizontal,
              physics: _Stops(_step),
              child: IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: [
                    for (final item in items) SizedBox(width: width, child: _card(context, item)),
                  ],
                ),
              ),
            ),
            if (items.length > 1)
              Row(
                children: [
                  IconButton(
                    onPressed: _at == 0 ? null : () => _go(_at - 1),
                    icon: const Icon(Signs.back),
                    tooltip: strings('strategy.parts.compare.previous'),
                  ),
                  Expanded(
                    child: Text(
                      strings('strategy.parts.compare.at', {
                        'n': formats.count(_at + 1),
                        'of': formats.count(items.length),
                      }),
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ),
                  IconButton(
                    onPressed: _at == items.length - 1 ? null : () => _go(_at + 1),
                    icon: const Icon(Signs.onward),
                    tooltip: strings('strategy.parts.compare.next'),
                  ),
                ],
              ),
          ],
        );
      },
    );
  }

  Widget _card(BuildContext context, Compared item) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: item.onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Text(isolated(item.title), style: Theme.of(context).textTheme.titleMedium),
              if (item.subtitle case final words?) ProseText(words, style: small),
              for (final line in item.lines)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    FigureRow(
                      start: Text(line.label, style: small),
                      end:
                          line.value ??
                          Text(strings('strategy.parts.chart.notKnown'), style: small),
                    ),
                    if (line.note case final words?) ProseText(words, style: small),
                  ],
                ),
              ?item.note,
            ],
          ),
        ),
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
            spring,
            position.pixels,
            target,
            velocity,
            tolerance: toleranceFor(position),
          );
  }

  @override
  bool get allowImplicitScrolling => false;
}
