/// A whole page out of the parts of the kit: its head, what holds back its figures, its pieces, the way between its
/// sections where it is long, and what can be done with it under the thumb.
library;

import 'package:flutter/rendering.dart' show RenderAbstractViewport;
import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ScreenTitle;
import '../../widgets/states.dart' show SectionedPage, StateBlock;
import '../head.dart';
import '../light.dart';
import '../panes.dart';
import '../rows.dart' show FigureColumn;
import '../said.dart';
import '../segments.dart';
import '../tile.dart';
import 'bento.dart';
import 'record.dart';

/// A piece of a page that has a name of its own. From three of them on the page keeps their names in sight at its
/// top, and a press goes there.
class Section extends StatelessWidget {
  const Section(this.name, this.child, {super.key, this.isNamed = true});

  final String name;
  final Widget child;

  /// False where the piece says its name itself.
  final bool isNamed;

  @override
  Widget build(BuildContext context) => !isNamed
      ? child
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(6, Space.four, 6, Space.two),
              child: Headline(name, style: context.type.titleMedium),
            ),
            child,
          ],
        );
}

/// A piece that builds its rows only as they come into sight: a register of hundreds.
abstract interface class LongPiece {
  Widget sliver(BuildContext context);
}

/// Rows without end on one ground, held apart by the room between them and by the one width their figures share.
/// No hairline runs between two rows: ruled paper is a ledger's and not this product's (`SYSTEM.md`, 28 December).
/// The one line the sheet keeps is the one over its foot, where the way out of the rows stands.
class LongSheet extends StatelessWidget implements LongPiece {
  const LongSheet({
    super.key,
    required this.count,
    required this.row,
    this.title,
    this.about,
    this.beside,
    this.onEnd,
    this.isAsking = false,
    this.foot,
    this.widest,
  });

  /// The longest of the plain figures of its rows, as written, so that all of them stand in one column.
  final String? widest;

  final int count;
  final Widget Function(BuildContext context, int at) row;
  final String? title;
  final String? about;
  final Widget? beside;

  /// The reader is near the end, and there is more.
  final VoidCallback? onEnd;

  /// More is on its way.
  final bool isAsking;
  final Widget? foot;

  /// On a page of its own, and not in a [PageFrame].
  @override
  Widget build(BuildContext context) => CustomScrollView(
    shrinkWrap: true,
    physics: const NeverScrollableScrollPhysics(),
    slivers: [sliver(context)],
  );

  @override
  Widget sliver(BuildContext context) => switch (widest) {
    final widest? => FigureColumn(
      widest: widest,
      child: Builder(builder: _sliver),
    ),
    null => _sliver(context),
  };

  Widget _sliver(BuildContext context) => DecoratedSliver(
    decoration: Skin.of(context),
    sliver: SliverPadding(
      padding: const EdgeInsets.fromLTRB(18, Space.one, 18, Space.two),
      sliver: SliverMainAxisGroup(
        slivers: [
          if (title != null)
            SliverToBoxAdapter(
              child: Ground(
                child: Padding(
                  padding: const EdgeInsets.only(top: 14, bottom: Space.one),
                  child: Headline(title!, about: about, beside: beside),
                ),
              ),
            ),
          SliverList.separated(
            itemCount: count,
            separatorBuilder: (_, _) => const SizedBox(height: Space.two),
            itemBuilder: (context, at) {
              if (at >= count - 4 && onEnd != null && !isAsking) {
                WidgetsBinding.instance.addPostFrameCallback((_) => onEnd!());
              }

              return Ground(
                child: Material(type: MaterialType.transparency, child: row(context, at)),
              );
            },
          ),
          if (isAsking)
            const SliverToBoxAdapter(
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: Space.four),
                child: Shape(width: 160),
              ),
            ),
          if (foot != null) ...[
            const SliverToBoxAdapter(child: Divider()),
            SliverToBoxAdapter(child: Ground(child: foot!)),
          ],
        ],
      ),
    ),
  );
}

class PageFrame extends StatelessWidget {
  const PageFrame({
    super.key,
    required this.title,
    required this.pieces,
    this.actions = const [],
    this.cautions = const [],
    this.scope,
    this.doings = const [],
    this.isMain = false,
    this.gap = Space.two,
  });

  final String title;

  /// Under one another, what leads first. A [Section] can be gone to, a [LongPiece] is built as it is read.
  final List<Widget> pieces;

  /// Round buttons in the head, for what is done to all of the page.
  final List<Widget> actions;
  final List<Caution> cautions;

  /// Whom and what the page is shown for.
  final Widget? scope;

  /// What can be done, the one the page is opened for first.
  final List<Doing> doings;

  /// The first of [doings] is the one thing that waits here.
  final bool isMain;
  final double gap;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(title), actions: actions),
    body: PageBody(
      pieces: pieces,
      cautions: cautions,
      scope: scope,
      doings: doings,
      isMain: isMain,
      gap: gap,
    ),
  );
}

/// The page of [PageFrame] without its head, for a frame that has one of its own.
class PageBody extends StatefulWidget {
  const PageBody({
    super.key,
    required this.pieces,
    this.cautions = const [],
    this.scope,
    this.doings = const [],
    this.isMain = false,
    this.gap = Space.two,
    this.hasSides = false,
  });

  /// Whether there are [Sides] further down in [pieces], for which the page takes the whole width of a tablet.
  final bool hasSides;
  final List<Widget> pieces;
  final List<Caution> cautions;
  final Widget? scope;
  final List<Doing> doings;
  final bool isMain;
  final double gap;

  @override
  State<PageBody> createState() => _PageBodyState();
}

class _PageBodyState extends State<PageBody> {
  final _scroll = ScrollController();
  final _places = <String, GlobalKey>{};
  String? _now;

  /// The page runs beneath the strip.
  bool _isOver = false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_look);
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  List<Section> get _sections => widget.pieces.whereType<Section>().toList();

  /// What stands over the page, and its pieces with the rest of what is to be known among them. The answer of the page
  /// comes first and one line about it right under it; only what forbids to rely on the figures is said before them.
  /// Over a register it stands before the rows, for nobody reads what comes after a thousand of them.
  (List<Caution>, List<Widget>) _said() {
    final pieces = widget.pieces;
    final leads = pieces.indexWhere((one) => one is! StateBlock);
    if (leads < 0 || pieces[leads] is LongPiece || widget.cautions.any((one) => one.isGrave)) {
      return (widget.cautions, pieces);
    }
    if (widget.cautions.isEmpty) return (const [], pieces);
    final line = StateLine(widget.cautions);

    return (
      const [],
      [
        ...pieces.take(leads),
        if (pieces[leads] case Sides(pieces: [final first, ...final rest], :final gap))
          Sides([first, line, ...rest], gap: gap)
        else ...[
          pieces[leads],
          line,
        ],
        ...pieces.skip(leads + 1),
      ],
    );
  }

  double? _offsetOf(String name) {
    final place = _places[name]?.currentContext?.findRenderObject();
    if (place == null || !place.attached) return null;

    return RenderAbstractViewport.of(place).getOffsetToReveal(place, 0).offset;
  }

  /// The section that is being read: the last one whose head has passed the top.
  void _look() {
    final sections = _sections;
    if (sections.length < 3) return;
    var now = sections.first.name;
    for (final one in sections) {
      final at = _offsetOf(one.name);
      if (at != null && at <= _scroll.offset + 24) now = one.name;
    }
    // The last one may be too short to reach the top.
    if (_scroll.position.extentAfter < 4) now = sections.last.name;
    final isOver = _scroll.offset > (_offsetOf(sections.first.name) ?? 0) + 2;
    if (now != _now || isOver != _isOver) {
      setState(() {
        _now = now;
        _isOver = isOver;
      });
    }
  }

  Future<void> _go(String name) async {
    final to = _offsetOf(name);
    if (to == null) return;
    final end = to.clamp(0.0, _scroll.position.maxScrollExtent);
    if (MediaQuery.disableAnimationsOf(context)) {
      _scroll.jumpTo(end);
    } else {
      await _scroll.animateTo(end, duration: Time.slow, curve: spring);
    }
  }

  @override
  Widget build(BuildContext context) {
    final room = pageRoom(
      context,
      hasSides: widget.hasSides || widget.pieces.any((one) => one is Sides),
    );
    final sections = _sections;
    final hasWay = sections.length >= 3;
    final aside = EdgeInsets.only(left: room.left, right: room.right);
    final (grave, pieces) = _said();

    Widget box(Widget child, {double above = 0}) => SliverPadding(
      padding: aside.copyWith(top: above),
      sliver: SliverToBoxAdapter(child: child),
    );

    final page = SectionedPage.long(
      controller: _scroll,
      slivers: [
        SliverToBoxAdapter(child: SizedBox(height: room.top)),
        if (widget.scope case final scope?) box(scope),
        if (grave.isNotEmpty) box(StateLine(grave), above: widget.scope == null ? 0 : widget.gap),
        for (final (at, piece) in pieces.indexed) ...[
          if (hasWay && identical(piece, sections.first))
            PinnedHeaderSliver(
              // Clear where it stands in its place. The page goes out behind it once it runs beneath.
              child: DecoratedBox(
                decoration: _isOver
                    ? BoxDecoration(
                        gradient: LinearGradient(
                          begin: Alignment.topCenter,
                          end: Alignment.bottomCenter,
                          colors: [
                            context.shades.page,
                            context.shades.page,
                            context.shades.page.withValues(alpha: 0),
                          ],
                          stops: const [0, 0.8, 1],
                        ),
                      )
                    : const BoxDecoration(),
                child: Padding(
                  padding: aside.copyWith(
                    top: at == 0 && widget.scope == null && grave.isEmpty ? 0 : widget.gap,
                  ),
                  child: Segments<String>(
                    isWide: true,
                    choices: [for (final one in sections) (one.name, one.name)],
                    chosen: _now ?? sections.first.name,
                    onChoose: _go,
                  ),
                ),
              ),
            ),
          if (piece is LongPiece)
            SliverPadding(
              padding: aside.copyWith(top: widget.gap),
              sliver: (piece as LongPiece).sliver(context),
            )
          else
            box(
              piece is Section
                  ? KeyedSubtree(key: _places.putIfAbsent(piece.name, GlobalKey.new), child: piece)
                  : piece,
              above: at == 0 && widget.scope == null && grave.isEmpty && !hasWay ? 0 : widget.gap,
            ),
        ],
        SliverToBoxAdapter(child: SizedBox(height: room.bottom + (widget.doings.isEmpty ? 0 : 74))),
      ],
    );
    if (widget.doings.isEmpty) return page;

    return Stack(
      children: [
        page,
        Align(
          alignment: Alignment.bottomCenter,
          child: ThumbBar(widget.doings, isMain: widget.isMain),
        ),
      ],
    );
  }
}
