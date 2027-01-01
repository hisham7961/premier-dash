/// The two kinds of row everything is listed in, and the sheet they lie on.
///
/// A matter ([MatterRow]) wants something: what it is, why, until when, and its act. A record ([EntryRow]) is
/// something that is: its name, a quiet line, its state where that is not the usual one, and its figure. In a
/// [RowPanel] the points of the figures stand on one line in both directions, because the sheet gives them one
/// width.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show Bidi;
import 'package:flutter/rendering.dart';
import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import '../widgets/figure_text.dart';
import '../widgets/primitives.dart' show AmountsWhole;
import 'light.dart';
import 'mark.dart';
import 'signs.dart';
import 'tile.dart';

/// A name out of the business's own data. It runs in its own direction and stands at the edge of the page, so a
/// Latin name in an Arabic list keeps its full stop at its end and does not jump to the other side.
class NameText extends StatelessWidget {
  const NameText(
    this.name, {
    super.key,
    this.style,
    this.maxLines,
    this.overflow,
    this.softWrap,
    this.textAlign,
  });

  final String name;
  final TextStyle? style;
  final int? maxLines;
  final TextOverflow? overflow;
  final bool? softWrap;
  final TextAlign? textAlign;

  /// What is set apart within the words, such as a name after its label. It keeps its own way and does not turn the rest.
  static final _apart = RegExp('[\u2066-\u2068][^\u2069]*\u2069');
  static final _arabic = RegExp('[\u0600-\u06ff]');
  static const _arabicHeight = 1.35;
  static final _letter = RegExp(r'\p{L}', unicode: true);

  /// Words in Arabic that go on into a long name in Latin letters, on a page in Arabic: counted by its words the name would turn them
  /// round, and the line would begin in the middle of it.
  bool _isSentence(BuildContext context) {
    final own = name.replaceAll(_apart, '');
    final first = _letter.firstMatch(own)?[0];

    return _isRight(context) &&
        first != null &&
        _arabic.hasMatch(first) &&
        !Bidi.detectRtlDirectionality(own);
  }

  /// Two things set apart with nothing but a comma between them, such as who and when, stand in the order of the page: counted
  /// by their words a name of three would turn the two round.
  TextDirection _wayOf(BuildContext context) {
    final own = name.replaceAll(_apart, '');
    final isOurs = _letter.hasMatch(own);
    if (!isOurs && _apart.allMatches(name).length > 1) return Directionality.of(context);
    if (_isSentence(context)) return TextDirection.rtl;

    return Bidi.detectRtlDirectionality(isOurs ? own : name)
        ? TextDirection.rtl
        : TextDirection.ltr;
  }

  /// Large Latin type is set tight. The tails and the points of Arabic letters reach further down, into the next line.
  TextStyle? get _style {
    final style = this.style;

    return (style?.height ?? 2) < _arabicHeight && _arabic.hasMatch(name)
        ? style!.copyWith(height: _arabicHeight)
        : style;
  }

  @override
  Widget build(BuildContext context) => AmountsWhole.of(
    _isSentence(context) ? proseFromTheRight(name) : name,
    style: _style,
    maxLines: maxLines,
    overflow: overflow,
    softWrap: softWrap,
    // What stands behind a name of two lines stands at its words, and not at the end of the line.
    textWidthBasis: TextWidthBasis.longestLine,
    textDirection: _wayOf(context),
    textAlign: switch (textAlign ?? TextAlign.start) {
      TextAlign.start => _isRight(context) ? TextAlign.right : TextAlign.left,
      TextAlign.end => _isRight(context) ? TextAlign.left : TextAlign.right,
      final other => other,
    },
  );

  static bool _isRight(BuildContext context) => Directionality.of(context) == TextDirection.rtl;
}

/// The width the figures of a sheet share.
class _FigureColumn extends InheritedWidget {
  const _FigureColumn({required this.width, required super.child});

  final double width;

  static double of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_FigureColumn>()?.width ?? 0;

  @override
  bool updateShouldNotify(_FigureColumn old) => old.width != width;
}

/// The rows of one list that open where they stand keep their figures in one place: where the name of one of them leaves
/// its figure no room, all of them have it under the name, and elsewhere none. A tile is one list, and what opens under a
/// row is another.
class FiguresTogether extends StatefulWidget {
  const FiguresTogether({super.key, required this.child});

  final Widget child;

  static _FigurePlace? _of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_FigurePlaceOf>()?.place;

  @override
  State<FiguresTogether> createState() => _FiguresTogetherState();
}

class _FiguresTogetherState extends State<FiguresTogether> {
  final _place = _FigurePlace();

  @override
  Widget build(BuildContext context) => _FigurePlaceOf(
    place: _place,
    child: _SettlesFigures(place: _place, child: widget.child),
  );
}

class _FigurePlaceOf extends InheritedWidget {
  const _FigurePlaceOf({required this.place, required super.child});

  final _FigurePlace place;

  @override
  bool updateShouldNotify(_FigurePlaceOf old) => old.place != place;
}

/// Where the figures of one list stand, and which rows would want theirs under the name if they stood alone.
class _FigurePlace {
  final Map<_RenderNameAndFigure, bool> wants = {};
  bool isUnder = false;
}

class _SettlesFigures extends SingleChildRenderObjectWidget {
  const _SettlesFigures({required this.place, required super.child});

  final _FigurePlace place;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderSettlesFigures(place);
}

class _RenderSettlesFigures extends RenderProxyBox {
  _RenderSettlesFigures(this.place);

  final _FigurePlace place;

  @override
  void performLayout() {
    super.performLayout();
    final isUnder = place.wants.containsValue(true);
    if (isUnder == place.isUnder) return;
    place.isUnder = isUnder;
    // What a row wants does not hang on where the others stand, so once more is enough.
    invokeLayoutCallback<BoxConstraints>((_) {
      for (final row in place.wants.keys) {
        row.markNeedsLayout();
      }
    });
    super.performLayout();
  }
}

/// A hairline that stands clear of the edges itself. Not for between two rows of a sheet, which are held apart by
/// the room between them; for closing off a part from what follows it.
class RowLine extends StatelessWidget {
  const RowLine({super.key});

  @override
  Widget build(BuildContext context) => const Divider(indent: 18, endIndent: 18);
}

/// How wide a figure stands in a row, at the text size of whoever reads it.
double widthOfFigure(BuildContext context, String text, {TextStyle? style}) {
  final painter = TextPainter(
    text: TextSpan(text: text, style: style ?? EntryRow.figureStyle(context)),
    textDirection: TextDirection.ltr,
    textScaler: MediaQuery.textScalerOf(context),
    maxLines: 1,
  )..layout();
  final width = painter.width.ceilToDouble();
  painter.dispose();

  return width;
}

/// A panel of rows: names and figures on one ground, held apart by the room each row stands in and by the one
/// column their points share, with one hairline under the head and none between two rows.
///
/// Not ruled paper. A rule between every pair of rows is a ledger's, and the owner settled on 28 December that the
/// product is the Control Room alone (`docs/design/SYSTEM.md`, ground 3): a panel holds a reading of an instrument,
/// and what tells one row from the next is where it stands, not a line drawn across it. The foot stands clear of the
/// last row by the room of a row, and not behind a rule either.
class RowPanel extends StatefulWidget {
  const RowPanel({
    super.key,
    required this.children,
    this.title,
    this.about,
    this.beside,
    this.onOpen,
    this.foot,
    this.rank = Rank.usual,
  });

  final List<Widget> children;
  final String? title;
  final String? about;
  final Widget? beside;
  final void Function(BuildContext tile)? onOpen;

  /// Beneath the last row: what is not shown, and the way to it.
  final Widget? foot;
  final Rank rank;

  @override
  State<RowPanel> createState() => _RowPanelState();
}

class _RowPanelState extends State<RowPanel> {
  /// Where there are no rows, its head has said why, and a rule under it would part it from nothing.
  bool get _isHeadAlone => widget.children.isEmpty && widget.foot == null;

  @override
  Widget build(BuildContext context) => Tile(
    title: widget.title,
    about: widget.about,
    beside: widget.beside,
    onOpen: widget.onOpen,
    rank: widget.rank,
    // Several lines of words want more room over the hairline than a title alone.
    gap: widget.about == null ? Space.one : Space.two,
    padding: EdgeInsets.fromLTRB(
      18,
      // Rows alone bring their own room with them; words over them do not.
      widget.title == null && widget.about == null ? Space.one : 18,
      18,
      _isHeadAlone ? 18 : Space.two,
    ),
    child: _FigureColumn(
      width: _widest(context),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // The one hairline of the panel, under its head, where there is a head for it to stand under. It ends where
          // the head does: under a head of one line it would run into the corner that is cut for the button.
          if (widget.title != null && !_isHeadAlone)
            Divider(
              height: 1,
              endIndent: widget.onOpen == null ? 0 : Tile.besideTheButton,
              color: context.shades.edge,
            ),
          ...widget.children,
          // What is not shown stands clear of the last row by the room of a row, and not behind a rule.
          if (widget.foot case final foot?) ...[const SizedBox(height: Space.two), foot],
        ],
      ),
    ),
  );

  /// The widest of the figures that are plain text, as they will be drawn.
  double _widest(BuildContext context) {
    var widest = 0.0;
    for (final row in widget.children.whereType<EntryRow>()) {
      if (row.figureText case final text?) {
        widest = math.max(widest, widthOfFigure(context, text));
      }
    }

    return widest;
  }
}

/// A record: what it is called, one quiet line, its state where that is news, and its figure at the end.
class EntryRow extends StatelessWidget {
  const EntryRow({
    super.key,
    required this.name,
    this.about,
    this.lead,
    this.state,
    this.figure,
    this.figureText,
    this.under,
    this.beneath,
    this.onTap,
    this.goesOn = false,
    this.way,
    this.mark,
  });

  /// At the end, in place of the sign that something opens: which way it opens, for a row that opens where it stands.
  final IconData? way;

  /// Behind the name: the way to what it means.
  final Widget? mark;

  final String name;

  /// The quiet line under the name.
  final String? about;

  /// In front: a face, a sign, a letter.
  final Widget? lead;

  /// Beside the quiet line, and only where it is not the usual one.
  final NewsMark? state;

  /// The figure as a part of its own, or as plain digits, which then share one width in the sheet.
  final Widget? figure;
  final String? figureText;

  /// Quiet, under the figure: its currency, its share. Where there is no figure it stands under the name.
  final String? under;

  /// Over the whole line below: a bar, a row of dots.
  final Widget? beneath;
  final VoidCallback? onTap;

  /// Shows that something opens, for a list in which some rows do and some do not.
  final bool goesOn;

  static TextStyle? figureStyle(BuildContext context) => context.type.titleSmall;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final figures = switch ((figure, figureText)) {
      (final own?, _) => own,
      (_, final text?) => Text(
        // It is set from left to right, so the words of an Arabic day keep the order of their own language.
        inOwnOrder(text),
        style: figureStyle(context),
        textDirection: TextDirection.ltr,
        textAlign: TextAlign.right,
        maxLines: 1,
        softWrap: false,
      ),
      _ => null,
    };
    final isRight = Directionality.of(context) == TextDirection.rtl;

    final wide = _FigureColumn.of(context);
    // Words under a figure that are longer than the column of the list would push that figure out of it.
    final isLongUnder =
        wide > 0 &&
        under != null &&
        widthOfFigure(context, under!, style: context.type.bodySmall) > wide;
    final end = figures == null
        ? null
        : _FigureLines(
            crossAxisAlignment: figureText != null && isRight && !isLongUnder
                ? CrossAxisAlignment.start
                : CrossAxisAlignment.end,
            mainAxisSize: MainAxisSize.min,
            column: figureText != null && wide > 0 ? wide : null,
            children: [
              figureText != null && wide > 0 ? SizedBox(width: wide, child: figures) : figures,
              if (under != null)
                AmountsWhole.of(
                  under!,
                  style: context.type.bodySmall?.copyWith(color: shades.text3),
                  textAlign: TextAlign.end,
                ),
            ],
          );
    final named = mark == null
        ? NameText(name, style: context.type.titleSmall)
        : Row(
            children: [
              Flexible(child: NameText(name, style: context.type.titleSmall)),
              mark!,
            ],
          );
    final lines = [
      if (about?.isNotEmpty ?? false) about!,
      if (end == null && (under?.isNotEmpty ?? false)) under!,
    ];
    final told = lines.isEmpty ? null : lines.join('\n');
    final quiet = told == null && state == null
        ? null
        : Padding(
            padding: const EdgeInsets.only(top: 2),
            child: Wrap(
              spacing: Space.three,
              runSpacing: 2,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                ?state,
                if (told case final words?)
                  // Words of several lines begin under the state: beside it they would be a column of their own.
                  SizedBox(
                    width: state != null && words.contains('\n') ? double.infinity : null,
                    child: AmountsWhole.of(
                      isRight ? proseFromTheRight(words) : words,
                      style: context.type.bodySmall,
                    ),
                  ),
              ],
            ),
          );
    // With a sign in front the name has less of the line, so what is said under it runs on beneath the figure.
    final runsOn = lead != null && end != null && under == null;
    final names = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [named, if (!runsOn) ?quiet],
    );
    final below = beneath == null
        ? null
        : Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: beneath,
          );

    final sign = goesOn || way != null
        ? Icon(way ?? Signs.onward, size: 18, color: shades.text3)
        : null;

    return RowTouch(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          Row(
            children: [
              if (lead != null) ...[lead!, const SizedBox(width: Space.three)],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    end == null
                        ? names
                        : NameAndFigure._inList(
                            way == null ? null : FiguresTogether._of(context),
                            least: wide,
                            way: Directionality.of(context),
                            children: [names, end, ?sign],
                          ),
                    if (runsOn) ...[?quiet, ?below],
                  ],
                ),
              ),
              // Beside a figure it stands on the line of the figure.
              if (end == null && sign != null) ...[const SizedBox(width: Space.one), sign],
            ],
          ),
          if (!runsOn) ?below,
        ],
      ),
    );
  }
}

/// A figure and what is said under it: they end together beside a name, and begin together where [NameAndFigure] puts
/// them under it.
class _FigureLines extends Column {
  const _FigureLines({
    super.crossAxisAlignment,
    super.mainAxisSize,
    this.column,
    required super.children,
  });

  /// How wide the figure stands in the column of its list. Under a name it is in no column.
  final double? column;

  @override
  RenderFlex createRenderObject(BuildContext context) => _RenderFigureLines(
    direction: Axis.vertical,
    mainAxisSize: mainAxisSize,
    crossAxisAlignment: crossAxisAlignment,
    textDirection: Directionality.of(context),
    column: column,
  );

  @override
  void updateRenderObject(BuildContext context, _RenderFigureLines renderObject) {
    renderObject
      ..beside = crossAxisAlignment
      ..column = column;
    super.updateRenderObject(context, renderObject);
  }
}

class _RenderFigureLines extends RenderFlex {
  _RenderFigureLines({
    super.direction,
    super.mainAxisSize,
    required super.crossAxisAlignment,
    super.textDirection,
    this.column,
  }) : beside = crossAxisAlignment;

  double? column;

  /// How its lines stand beside a name.
  CrossAxisAlignment beside;

  void stand({required bool isUnder}) {
    crossAxisAlignment = isUnder ? CrossAxisAlignment.start : beside;
    // What is said under the figure can take a second line, which begins or ends with the first.
    RenderObject? last = childCount > 1 ? lastChild : null;
    while (last is RenderProxyBox) {
      last = last.child;
    }
    if (last case final RenderParagraph said) {
      said.textAlign = crossAxisAlignment == CrossAxisAlignment.end
          ? TextAlign.end
          : TextAlign.start;
    }
    if ((column, firstChild) case (final wide?, final RenderConstrainedBox figure)) {
      figure.additionalConstraints = isUnder
          ? const BoxConstraints()
          : BoxConstraints.tightFor(width: wide);
    }
  }
}

/// A name at the beginning of a line and its figure at the end. Where the figure would leave the name so little that
/// a word of it is broken, or would be cut itself, it stands under the name, whole.
///
/// A row of a register and a line of a statement are read the same way and break the same way, so they
/// are laid out by the same rule rather than by two that drift apart.
///
/// A third child is the sign that something opens: it ends the line the figure stands on, wherever that is.
class NameAndFigure extends MultiChildRenderObjectWidget {
  const NameAndFigure({super.key, required this.least, required this.way, required super.children})
    : _place = null;

  const NameAndFigure._inList(
    this._place, {
    required this.least,
    required this.way,
    required super.children,
  });

  final double least;
  final TextDirection way;

  /// Where the figures of its list stand, for a row that keeps to it.
  final _FigurePlace? _place;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderNameAndFigure(least, way, _place);

  @override
  void updateRenderObject(BuildContext context, RenderObject renderObject) =>
      (renderObject as _RenderNameAndFigure)
        ..least = least
        ..way = way
        ..place = _place
        ..markNeedsLayout();
}

class _NamePlace extends ContainerBoxParentData<RenderBox> {}

class _RenderNameAndFigure extends RenderBox
    with
        ContainerRenderObjectMixin<RenderBox, _NamePlace>,
        RenderBoxContainerDefaultsMixin<RenderBox, _NamePlace> {
  _RenderNameAndFigure(this.least, this.way, this._place);

  /// How wide the column of figures is.
  double least;
  TextDirection way;

  _FigurePlace? _place;
  set place(_FigurePlace? value) {
    if (value == _place) return;
    _place?.wants.remove(this);
    _place = value;
  }

  static const _between = Space.three;

  RenderBox get _figure => childAfter(firstChild!)!;
  RenderBox? get _sign => childAfter(_figure);

  /// What the sign takes of the line of the figure, and the room before it.
  double get _forSign => switch (_sign) {
    final sign? => sign.getMaxIntrinsicWidth(double.infinity) + Space.one,
    null => 0,
  };

  @override
  void detach() {
    _place?.wants.remove(this);
    super.detach();
  }

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! _NamePlace) child.parentData = _NamePlace();
  }

  double? _beside(double wide) => (_place?.isUnder ?? false) ? null : _alone(wide);

  /// How wide the figure stands beside the name in a line of [wide], or nothing where it stands under it.
  ///
  /// The name keeps the figure beside it only where it would read in at most two lines there. The least a
  /// column of words can be squeezed to is the longest word in it, so a rule written on that alone was happy
  /// to leave a customer ninety points of a three-hundred-and-sixty-point screen and let the name fall down
  /// the side of the row one word at a time — which is what a register looks like on the narrowest handset
  /// still sold, to a reader who has turned the text up by half.
  double? _alone(double wide) {
    final figure = math.max(least, _figure.getMaxIntrinsicWidth(double.infinity).ceilToDouble());
    final room = wide - figure - _between;
    if (figure > wide * 0.62 || room <= 0) return null;

    final name = firstChild!.getMaxIntrinsicWidth(double.infinity);
    // A name of two lines, or what is said under it, keeps some four tenths of the line.
    if (name > room && room < wide * 0.42) return null;
    // A count of a digit or two takes nothing the name would miss: however much is said under the name, it stays at the end.
    if (room >= wide * 0.75 && firstChild!.getMinIntrinsicWidth(double.infinity) <= room) {
      return figure;
    }

    // Two lines at the most, counted and not guessed from the width: three long words of one and a half times the room
    // take three.
    final words = _wordsOf(firstChild!);
    final isTwoLines =
        name <= room ||
        words.getMaxIntrinsicHeight(room) <= words.getMaxIntrinsicHeight(double.infinity) * 2 + 1;
    return isTwoLines && firstChild!.getMinIntrinsicWidth(double.infinity) <= room ? figure : null;
  }

  /// The name itself, where something is said under it.
  static RenderBox _wordsOf(RenderBox child) {
    RenderBox? found;
    void look(RenderObject one) {
      if (found != null) return;
      one is RenderParagraph ? found = one : one.visitChildren(look);
    }

    look(child);
    return found ?? child;
  }

  @override
  double computeMinIntrinsicWidth(double height) =>
      math.max(firstChild!.getMinIntrinsicWidth(height), _figure.getMinIntrinsicWidth(height)) +
      _forSign;

  @override
  double computeMaxIntrinsicWidth(double height) =>
      firstChild!.getMaxIntrinsicWidth(height) +
      _between +
      math.max(least, _figure.getMaxIntrinsicWidth(height)) +
      _forSign;

  @override
  double computeMinIntrinsicHeight(double width) => computeMaxIntrinsicHeight(width);

  @override
  double computeMaxIntrinsicHeight(double width) => switch (_beside(width - _forSign)) {
    final figure? => math.max(
      firstChild!.getMaxIntrinsicHeight(width - _forSign - figure - _between),
      _figure.getMaxIntrinsicHeight(figure),
    ),
    null =>
      firstChild!.getMaxIntrinsicHeight(width) +
          Space.one +
          _figure.getMaxIntrinsicHeight(width - _forSign),
  };

  @override
  void performLayout() {
    final (name, figure, sign) = (firstChild!, _figure, _sign);
    final whole = constraints.maxWidth;
    final wide = whole - _forSign;
    if (_place case final place?) place.wants[this] = _alone(wide) == null;
    void put(RenderBox child, double fromStart, double top) =>
        (child.parentData! as _NamePlace).offset = Offset(
          way == TextDirection.ltr ? fromStart : whole - fromStart - child.size.width,
          top,
        );

    final beside = _beside(wide);
    sign?.layout(const BoxConstraints(), parentUsesSize: true);
    if (figure is _RenderFigureLines) {
      invokeLayoutCallback((_) => figure.stand(isUnder: beside == null));
    }

    if (beside case final own?) {
      figure.layout(
        BoxConstraints(minWidth: math.min(least, own), maxWidth: own),
        parentUsesSize: true,
      );
      name.layout(BoxConstraints.tightFor(width: wide - own - _between), parentUsesSize: true);
      final high = math.max(name.size.height, figure.size.height);
      size = constraints.constrain(Size(whole, high));
      put(name, 0, (high - name.size.height) / 2);
      put(figure, wide - figure.size.width, (high - figure.size.height) / 2);
      if (sign != null) put(sign, whole - sign.size.width, (high - sign.size.height) / 2);
    } else {
      name.layout(BoxConstraints.tightFor(width: whole), parentUsesSize: true);
      figure.layout(BoxConstraints(maxWidth: wide), parentUsesSize: true);
      final high = math.max(figure.size.height, sign?.size.height ?? 0);
      final top = name.size.height + Space.one;
      size = constraints.constrain(Size(whole, top + high));
      put(name, 0, 0);
      put(figure, 0, top + (high - figure.size.height) / 2);
      if (sign != null) put(sign, whole - sign.size.width, top + (high - sign.size.height) / 2);
    }
  }

  @override
  double? computeDistanceToActualBaseline(TextBaseline baseline) =>
      defaultComputeDistanceToFirstActualBaseline(baseline);

  @override
  void paint(PaintingContext context, Offset offset) => defaultPaint(context, offset);

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) =>
      defaultHitTestChildren(result, position: position);
}

/// A matter that waits: what, why and until when, with its acts beneath.
class MatterRow extends StatelessWidget {
  const MatterRow({
    super.key,
    required this.what,
    this.why,
    this.state,
    this.due,
    this.figure,
    this.acts = const [],
    this.onTap,
  });

  final String what;
  final String? why;
  final NewsMark? state;

  /// Until when, or since when, as it is said.
  final String? due;
  final Widget? figure;
  final List<Widget> acts;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    String whole(String text) => isRight ? isolateFiguresInProse(text) : text;

    return RowTouch(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (state != null || due != null)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.one),
              child: Wrap(
                alignment: WrapAlignment.spaceBetween,
                spacing: Space.three,
                children: [
                  ?state,
                  if (due != null) Text(whole(due!), style: context.type.bodySmall),
                ],
              ),
            ),
          Text(whole(what), style: context.type.titleSmall),
          if (why != null)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(whole(why!), style: context.type.bodyMedium),
            ),
          if (figure != null)
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: Align(alignment: AlignmentDirectional.centerStart, child: figure),
            ),
          if (acts.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Wrap(spacing: Space.two, runSpacing: Space.two, children: acts),
            ),
        ],
      ),
    );
  }
}

/// The part of a row that answers a finger: over the whole width of its sheet, at least 48 high.
/// How far the rows of a sheet stand from its sides, where the sheet leaves that to them so that the whole width of a
/// row answers the finger.
class RowSides extends InheritedWidget {
  const RowSides(this.sides, {super.key, required super.child});

  final double sides;

  static double of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<RowSides>()?.sides ?? 0;

  @override
  bool updateShouldNotify(RowSides old) => old.sides != sides;
}

/// The first letter of a name on a disc in the colour of the matter: what the eye runs down a long list by.
class Initial extends StatelessWidget {
  const Initial(this.name, {super.key, this.size = 42, this.hue});

  final String name;
  final double size;
  final HueStep Function(Spectrum hues)? hue;

  @override
  Widget build(BuildContext context) {
    final own = hue?.call(context.hues) ?? InHue.of(context);
    final letters = name.trim().characters.where(
      (one) => RegExp(r'[^\W_]|[\u0621-\u064A]').hasMatch(one),
    );

    return ExcludeSemantics(
      child: Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: Color.lerp(context.shades.tile, own.hue, 0.2),
          borderRadius: BorderRadius.circular(size * 0.36),
        ),
        child: Text(
          letters.isEmpty ? '·' : letters.first.toUpperCase(),
          textScaler: TextScaler.noScaling,
          style: context.type.titleSmall?.copyWith(
            color: own.ink,
            fontSize: size * 0.42,
            height: 1.1,
          ),
        ),
      ),
    );
  }
}

class RowTouch extends StatelessWidget {
  const RowTouch({
    super.key,
    required this.child,
    this.onTap,
    this.onLongPress,
    this.padding = const EdgeInsets.symmetric(vertical: Space.three),
  });

  final Widget child;
  final VoidCallback? onTap;
  final VoidCallback? onLongPress;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) {
    final body = ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 48),
      child: Padding(
        padding: padding.add(EdgeInsets.symmetric(horizontal: RowSides.of(context))),
        child: Align(alignment: AlignmentDirectional.centerStart, heightFactor: 1, child: child),
      ),
    );
    if (onTap == null && onLongPress == null) return body;

    return InkWell(
      onTap: onTap,
      onLongPress: onLongPress,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: body,
    );
  }
}
