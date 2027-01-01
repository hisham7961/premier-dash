/// A figure on a block of colour, and what is asked for after the page is there.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../figure.dart';
import '../signs.dart';
import '../act.dart';
import '../tile.dart';
import 'known.dart';

/// One figure on a block of colour: its name, how it moved, a small drawing, and what stands under that.
class Block extends StatelessWidget {
  const Block({
    super.key,
    required this.name,
    required this.series,
    this.block,
    this.kind = MetricKind.money,
    this.hint,
    this.drawing,
    this.foot,
    this.onOpen,
    this.openSays,
    this.isPreviousShown = false,
    this.isMarked = false,
  });

  final String name;
  final MetricSeries series;
  final MetricKind kind;

  /// The hue of its matter. None for a figure that stands beside the block of a window.
  final HueStep Function(Spectrum hues)? block;

  /// Says what it was before as well.
  final bool isPreviousShown;

  /// Whether an estimate has its mark on this figure: where what it rests on is told in another piece.
  final bool isMarked;

  /// Behind the name: the way to what it means.
  final Widget? hint;
  final Widget? drawing;

  /// Under the drawing. It is given the context on the block, whose ink it takes.
  final WidgetBuilder? foot;
  final void Function(BuildContext tile)? onOpen;
  final String? openSays;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final why = series.current.refusalText(
      strings.isArabic,
      strings.or,
      strings('metric.unavailable'),
    );

    return Tile(
      block: block,
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 18),
      onOpen: onOpen,
      openSays: openSays ?? name,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: EdgeInsetsDirectional.only(end: onOpen == null ? 0 : 42),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(child: Text(name, style: context.type.titleSmall)),
                  ?hint,
                ],
              ),
            ),
            const SizedBox(height: Space.two),
            Figure(series.current, kind: kind, size: FigureSize.high, marked: isMarked),
            if (why != null) Text(why, style: context.type.bodySmall),
            if (series.movement != null) Moved(series, isPreviousShown: isPreviousShown),
            if (drawing != null) ...[const SizedBox(height: Space.four), drawing!],
            if (foot != null) ...[const SizedBox(height: Space.three), foot!(context)],
          ],
        ),
      ),
    );
  }
}

/// The hue of a mark beside its name.
class HueMark extends StatelessWidget {
  const HueMark(this.hue, {super.key, this.size = usual});

  final HueStep Function(Spectrum hues) hue;
  final double size;

  /// As wide as it stands in front of a row.
  static const double usual = 13;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: DecoratedBox(
      decoration: BoxDecoration(
        gradient: hue(context.hues).run(),
        borderRadius: BorderRadius.circular(size * 0.34),
      ),
    ),
  );
}

/// A drawing that is asked for after the page is there: nothing stands still for it, and where it cannot be had the
/// figure beside it says what there is to say. [builder] is given null until the answer is here.
class Later<T> extends StatefulWidget {
  const Later({
    super.key,
    required this.load,
    required this.beside,
    required this.builder,
    this.refused,
    this.failed,
    this.missedSays,
  });

  /// What the line of [failed] says where not a rest of the piece is missing but all of it.
  final String? missedSays;

  /// Where it cannot be had: without the room that was kept for it. Without it [builder] stands as it is.
  final WidgetBuilder? refused;

  /// Where it was asked for and did not come, though this reader may have it: the same place with [missed] in it, the
  /// line that says so and asks again. A page that leads with what is asked for here gives it, or the reader takes a
  /// smaller lead for the whole of it. Who may not have it is told nothing and gets [refused].
  final Widget Function(BuildContext context, Widget missed)? failed;

  final Future<T> Function() load;

  /// The answer it stands beside. Another one is asked for with it, and what belonged to the old one goes.
  final Object? beside;
  final Widget Function(BuildContext context, T? found) builder;

  @override
  State<Later<T>> createState() => _LaterState<T>();
}

class _LaterState<T> extends State<Later<T>> {
  T? _found;
  bool _isRefused = false;
  bool _hasFailed = false;
  bool _isOffline = false;
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    _ask();
  }

  @override
  void didUpdateWidget(Later<T> old) {
    super.didUpdateWidget(old);
    if (identical(old.beside, widget.beside)) return;
    _found = null;
    _isRefused = _hasFailed = false;
    _ask();
  }

  void _again() {
    setState(() => _isRefused = _hasFailed = false);
    _ask();
  }

  Future<void> _ask() async {
    final own = ++_asked;
    try {
      final found = await widget.load();
      if (mounted && own == _asked) setState(() => _found = found);
    } on Exception catch (cause) {
      // The figure it belongs to stands without its drawing.
      if (!mounted || own != _asked) return;
      setState(() {
        _isRefused = true;
        _hasFailed = cause is! ApiException || !(cause.isForbidden || cause.isTurnedOff);
        _isOffline = cause is ApiException && cause.isOffline;
      });
    }
  }

  @override
  Widget build(BuildContext context) => switch ((widget.failed, widget.refused)) {
    (final told?, _) when _hasFailed => told(
      context,
      Missed(onAgain: _again, isOffline: _isOffline, says: widget.missedSays),
    ),
    (_, final without?) when _isRefused => without(context),
    _ => widget.builder(context, _found),
  };
}

/// One line inside a piece whose further answer did not come, with the press that asks for it once more.
class Missed extends StatelessWidget {
  const Missed({super.key, required this.onAgain, this.isOffline = false, this.says});

  final VoidCallback onAgain;

  /// Where what did not come has its name over this line: what became of it, and not that the rest is missing.
  final String? says;
  final bool isOffline;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Wrap(
      spacing: Space.three,
      runSpacing: Space.one,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        Text(
          isOffline ? strings('state.offline') : says ?? strings('state.missed'),
          style: context.type.bodyMedium,
        ),
        WordLink(strings('app.retry'), sign: Signs.sync, onPressed: onAgain),
      ],
    );
  }
}
