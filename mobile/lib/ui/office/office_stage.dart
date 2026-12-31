/// The picture of an office one can touch: a floor from above or the house from the street, moved and brought
/// nearer with the fingers, with the names and counts of its rooms and the signs of its people over it.
///
/// It is drawn anew only when something in it is another. What it shows can be read and done in the plan and
/// in the lists as well, which is what a screen reader is led to.
library;

import 'dart:async';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:flutter/gestures.dart';
import 'package:material_ui/material_ui.dart';

import '../../models/office/picture.dart';
import '../../models/office/plan.dart';
import '../../models/papers.dart' show Json;
import 'floor_drawing.dart';
import 'house_drawing.dart';
import 'hq_colors.dart';
import 'office_kit.dart';
import 'office_life.dart';
import 'sign_mark.dart';

/// A word over the picture: a room or a floor with who works there, or the name of somebody.
class _Plate {
  _Plate(
    this.id,
    this.name,
    this.count,
    this.anchor, {
    this.isChosen = false,
    this.isQuiet = false,
    this.isPerson = false,
  });
  final String id;
  final String name;
  final String? count;

  /// Where it belongs, in metres of the picture.
  final Offset anchor;
  final bool isChosen;
  final bool isQuiet;
  final bool isPerson;
}

class OfficeStage extends StatefulWidget {
  const OfficeStage({
    super.key,
    required this.kit,
    required this.house,
    required this.life,
    required this.picture,
    required this.floor,
    required this.name,
    required this.label,
    required this.nameOf,
    required this.countOf,
    required this.onChoose,
    required this.onFloor,
    this.chosen,
    this.only,
    this.showsNames = false,
  });

  final OfficeKit kit;
  final HousePlan house;
  final OfficeLife life;
  final OfficePicture picture;

  /// Null for the whole house from the street.
  final String? floor;

  /// The name on the house, and what the picture is to whoever hears it.
  final String name;
  final String label;

  /// What a room, a floor or somebody is called, and how many work there.
  final String Function(String id) nameOf;
  final String? Function(Json count) countOf;

  /// Null where nothing was touched.
  final ValueChanged<String?> onChoose;
  final ValueChanged<String> onFloor;
  final String? chosen;

  /// The rooms the page is narrowed to. The names of the others step back.
  final Set<String>? only;
  final bool showsNames;

  @override
  State<OfficeStage> createState() => OfficeStageState();
}

class OfficeStageState extends State<OfficeStage> with SingleTickerProviderStateMixin {
  FloorDrawing? _floor;
  HouseDrawing? _house;
  FloorState? _stands;
  bool _isReady = false;
  int _asked = 0;
  Brightness? _light;

  late final AnimationController _glide = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 420),
  )..addListener(_onGlide);

  /// How many points a metre has now, and what stands in the middle.
  double _near = 1;
  Offset _middle = Offset.zero;
  (double, Offset, double, Offset)? _way;
  Size _box = Size.zero;
  Rect _all = Rect.zero;
  (double, Offset)? _held;
  final _moved = ValueNotifier<int>(0);

  /// A metre is never drawn larger than this, where the pictures would lose their sharpness.
  double get _nearest => _least >= 40 ? 2 : math.max(2, (_house == null ? 62 : 48) / _least);

  Rect get _bounds => _house?.bounds ?? _floor?.bounds ?? Rect.zero;
  bool get _isEvening => _light == Brightness.dark;

  /// Whether the picture is larger than its frame, so that one finger moves it and not the page.
  bool get isNear => _near > 1.02;

  double get _least {
    if (_box.isEmpty || _bounds.isEmpty) return 1;
    return math.min(_box.width / _bounds.width, _box.height / _bounds.height);
  }

  double get _points => _least * _near;

  @override
  void initState() {
    super.initState();
    widget.life.addListener(_onLife);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final light = Theme.of(context).brightness;
    if (light == _light) return;
    _light = light;
    _draw(isAnother: _floor == null && _house == null);
  }

  @override
  void didUpdateWidget(OfficeStage oldWidget) {
    super.didUpdateWidget(oldWidget);
    final old = oldWidget;
    if (!identical(old.life, widget.life)) {
      old.life.removeListener(_onLife);
      widget.life.addListener(_onLife);
    }
    final isAnother = !identical(old.house, widget.house) || old.floor != widget.floor;
    if (isAnother ||
        !identical(old.picture, widget.picture) ||
        old.chosen != widget.chosen ||
        !setEquals(old.only, widget.only)) {
      _draw(isAnother: isAnother);
    }
    _moved.value++;
  }

  @override
  void dispose() {
    widget.life.removeListener(_onLife);
    _glide.dispose();
    _floor?.dispose();
    _house?.dispose();
    _moved.dispose();
    super.dispose();
  }

  Set<String> _works = const {};

  void _onLife() {
    // Whoever has sat down lights their lamp.
    if (!setEquals(_works, widget.life.works)) _draw(isAnother: false);
    _moved.value++;
  }

  FloorState _stateOf(FloorPlan floor) {
    final own = {for (final piece in floor.pieces) piece.id};
    final rooms = {for (final room in floor.rooms) room.id};
    final counts = widget.picture.counts['pieces'];
    return FloorState(
      works: {
        for (final seat in widget.life.works)
          if (own.contains(seat.split(':').first)) seat,
      },
      meets: widget.picture.held.intersection(rooms),
      counts: {
        if (counts is Map)
          for (final MapEntry(:key, :value) in counts.entries)
            if (own.contains(key) && value is num && value > 0) '$key': value.toInt(),
      },
      isEvening: _isEvening,
      chosenRoom: rooms.contains(widget.chosen) ? widget.chosen : null,
    );
  }

  /// Makes ready what is looked at. What stood before stays until it is.
  Future<void> _draw({required bool isAnother}) async {
    final mine = ++_asked;
    _works = widget.life.works;
    final view = widget.floor == null ? 'front' : 'floor';
    try {
      await widget.kit.bring(view, widget.life.wears);
      if (!mounted || mine != _asked) return;
      if (widget.floor case final floor?) {
        final plan = widget.house.floor(floor)!;
        final drawing = isAnother || _floor == null
            ? FloorDrawing(widget.kit, plan, view)
            : _floor!;
        final state = _stateOf(plan);
        await drawing.become(state);
        if (!mounted || mine != _asked) {
          if (!identical(drawing, _floor)) drawing.dispose();
          return;
        }
        if (!identical(drawing, _floor)) _floor?.dispose();
        _house?.dispose();
        _floor = drawing;
        _house = null;
        _stands = state;
      } else {
        final drawing = isAnother || _house == null
            ? HouseDrawing(widget.kit, widget.house)
            : _house!;
        await drawing.become([for (final floor in widget.house.floors) _stateOf(floor)]);
        if (!mounted || mine != _asked) {
          if (!identical(drawing, _house)) drawing.dispose();
          return;
        }
        if (!identical(drawing, _house)) _house?.dispose();
        _floor?.dispose();
        _floor = null;
        _house = drawing;
        _stands = null;
      }
    } catch (_) {
      if (mounted) setState(() => _isReady = false);
      rethrow;
    }
    setState(() {
      _isReady = true;
      if (isAnother || _all != _bounds) {
        _all = _bounds;
        _near = 1;
        _middle = _bounds.center;
        if (widget.chosen != null) goTo(widget.chosen!, isAtOnce: true);
      }
    });
    _moved.value++;
  }

  // ── Looking ──────────────────────────────────────────────────────────────

  Offset _keptIn(Offset middle, double near) {
    final points = _least * near;
    double along(double at, double from, double to, double box) {
      final half = box / points / 2;
      return to - from <= half * 2 ? (from + to) / 2 : at.clamp(from + half, to - half);
    }

    return Offset(
      along(middle.dx, _bounds.left, _bounds.right, _box.width),
      along(middle.dy, _bounds.top, _bounds.bottom, _box.height),
    );
  }

  void _look(double near, Offset middle) {
    _near = near.clamp(1.0, _nearest);
    _middle = _keptIn(middle, _near);
    _moved.value++;
  }

  void _onGlide() {
    final way = _way;
    if (way == null) return;
    final (near, middle, toNear, to) = way;
    final t = Curves.easeInOutCubic.transform(_glide.value);
    _look(ui.lerpDouble(near, toNear, t)!, Offset.lerp(middle, to, t)!);
  }

  void _glideTo(double near, Offset middle, {bool isAtOnce = false}) {
    final to = near.clamp(1.0, _nearest);
    if (isAtOnce || MediaQuery.disableAnimationsOf(context)) return _look(to, middle);
    _way = (_near, _middle, to, _keptIn(middle, to));
    _glide.forward(from: 0).ignore();
  }

  /// Nearer or further by steps, around what stands in the middle.
  void nearer(int steps) => _glideTo(_near * math.pow(1.5, steps), _middle);
  void whole() => _glideTo(1, _bounds.center);

  /// To somebody or a room of the floor in view.
  void goTo(String id, {bool isAtOnce = false}) {
    final drawing = _floor;
    if (drawing == null) return;
    final room = drawing.floor.rooms.where((one) => one.id == id).firstOrNull;
    if (room != null) {
      return _glideTo(
        math.max(_near, 1.9),
        drawing.at(room.centre.x, 0.5, room.centre.z),
        isAtOnce: isAtOnce,
      );
    }
    final one = widget.life.on(drawing.floor.id).where((one) => one.id == id).firstOrNull;
    if (one != null) {
      _glideTo(math.max(_near, 2.4), drawing.at(one.x, 0.6, one.z), isAtOnce: isAtOnce);
    }
  }

  Offset _metres(Offset point) => (point - _box.center(Offset.zero)) / _points + _middle;
  Offset _point(Offset metres) => (metres - _middle) * _points + _box.center(Offset.zero);

  // ── Touching ─────────────────────────────────────────────────────────────

  List<(Rect, _Plate)> _laid = const [];

  void _touch(Offset point) {
    for (final (rect, plate) in _laid.reversed) {
      if (!rect.inflate(6).contains(point)) continue;
      return _house != null ? widget.onFloor(plate.id) : widget.onChoose(plate.id);
    }
    final at = _metres(point);
    if (_house case final house?) {
      for (var n = 0; n < house.floors.length; n++) {
        if (house.rectOf(n).inflate(0.05).contains(at)) {
          return widget.onFloor(house.floors[n].floor.id);
        }
      }
      return;
    }
    final drawing = _floor;
    if (drawing == null) return;
    String? found;
    var least = 30.0; // as near as a fingertip is wide
    for (final one in widget.life.on(drawing.floor.id)) {
      final spot = drawing.spotOf(one);
      if (spot == null) continue;
      final seen = Rect.fromPoints(_point(spot.seen.topLeft), _point(spot.seen.bottomRight));
      final far = math.min(
        (seen.center - point).distance - (seen.contains(point) ? 12 : 0),
        (_point(spot.head) - const Offset(0, 8) - point).distance,
      );
      if (far < least) (least, found) = (far, one.id);
    }
    final spot = drawing.look.under(at.dx, at.dy);
    widget.onChoose(found ?? drawing.floor.roomAt(spot.x, spot.z)?.id);
  }

  // ── Words over it ────────────────────────────────────────────────────────

  List<_Plate> _plates() {
    String? told(Json? count) => count == null ? null : widget.countOf(count);
    final counts = widget.picture;
    if (_house case final house?) {
      return [
        for (final (n, one) in house.floors.indexed)
          _Plate(
            one.floor.id,
            widget.nameOf(one.floor.id),
            told(counts.countOf('floors', one.floor.id)),
            house.rectOf(n).bottomLeft,
          ),
      ];
    }
    final drawing = _floor;
    if (drawing == null) return const [];
    final people = widget.life.on(drawing.floor.id);
    _Plate person(Standing one) => _Plate(
      one.id,
      widget.nameOf(one.id),
      null,
      drawing.spotOf(one)?.head ?? drawing.at(one.x, 1.5, one.z),
      isChosen: one.isChosen,
      isPerson: true,
    );
    final rooms = [...drawing.floor.rooms]
      ..sort((a, b) {
        int weight(RoomPlan room) =>
            (room.id == widget.chosen ? 1000 : 0) +
            ((counts.countOf('rooms', room.id)?['of'] as num?)?.toInt() ??
                (room.kind == 'corridor' ? -5 : 0));
        return weight(b) - weight(a);
      });
    return [
      for (final one in people)
        if (one.isChosen) person(one),
      for (final room in rooms)
        _Plate(
          room.id,
          widget.nameOf(room.id),
          told(counts.countOf('rooms', room.id)),
          // on the wall at its back, where it hides the least
          drawing.at(room.x + room.w, 1.7, room.centre.z),
          isChosen: room.id == widget.chosen,
          isQuiet: widget.only != null && !widget.only!.contains(room.id),
        ),
      if (widget.showsNames)
        for (final one in people)
          if (!one.isChosen) person(one),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final colors = HqColors.of(Theme.of(context).brightness);
    final style = Theme.of(context).textTheme.labelMedium ?? const TextStyle();

    return Semantics(
      label: widget.label,
      image: true,
      child: LayoutBuilder(
        builder: (context, limits) {
          final box = limits.biggest;
          if (box != _box) {
            _box = box;
            _middle = _isReady ? _keptIn(_middle, _near) : _middle;
          }
          return RawGestureDetector(
            gestures: {
              _Grip: GestureRecognizerFactoryWithHandlers<_Grip>(
                () => _Grip(() => isNear),
                (grip) => grip
                  ..onStart = (_) {
                    _glide.stop();
                    _held = (_near, _middle);
                  }
                  ..onUpdate = (now) {
                    final held = _held;
                    if (held == null) return;
                    final near = (now.pointerCount > 1 ? held.$1 * now.scale : _near).clamp(
                      1.0,
                      _nearest,
                    );
                    final before = _metres(now.localFocalPoint - now.focalPointDelta);
                    _near = near;
                    _look(near, _middle + before - _metres(now.localFocalPoint));
                  }
                  ..onEnd = (_) => _held = null,
              ),
              TapGestureRecognizer: GestureRecognizerFactoryWithHandlers<TapGestureRecognizer>(
                TapGestureRecognizer.new,
                (tap) => tap.onTapUp = (at) => _touch(at.localPosition),
              ),
            },
            child: RepaintBoundary(
              child: ClipRect(
                child: CustomPaint(
                  size: Size.infinite,
                  painter: _StagePainter(
                    this,
                    colors,
                    style,
                    Directionality.of(context),
                    MediaQuery.textScalerOf(context),
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  ui.Picture? _kept;
  Object? _keptFor;

  void _paint(
    Canvas canvas,
    Size size,
    HqColors colors,
    TextStyle style,
    TextDirection direction,
    TextScaler scaler,
  ) {
    if (!_isReady || _box.isEmpty) return;
    canvas
      ..save()
      ..translate(size.width / 2, size.height / 2)
      ..scale(_points)
      ..translate(-_middle.dx, -_middle.dy);
    if (_house case final house?) {
      final people = [for (final one in house.floors) widget.life.on(one.floor.id)];
      _picture(
        canvas,
        widget.life.isAnybodyWalking,
        (house, widget.picture, _isEvening, widget.chosen, widget.only),
        (canvas) {
          house.paint(
            canvas,
            people,
            name: widget.name,
            isEvening: _isEvening,
            style: style,
            direction: direction,
          );
        },
      );
    } else if (_floor case final floor?) {
      final id = floor.floor.id;
      _picture(canvas, widget.life.walksOn(id), (
        floor,
        widget.picture,
        _stands,
        widget.chosen,
        widget.only,
      ), (canvas) => floor.paint(canvas, widget.life.on(id)));
    }
    canvas.restore();
    if (_floor case final floor?) {
      final size = (_points * 0.62).clamp(13.0, 24.0);
      for (final one in widget.life.on(floor.floor.id)) {
        final figure = widget.life.figure(one.id);
        final spot = floor.spotOf(one);
        if (figure == null || spot == null || one.isFaint) continue;
        final sign = signOf(figure);
        if (sign != OfficeSign.none) {
          drawSign(canvas, _point(spot.head) - Offset(0, size * 0.55), size, sign);
        }
      }
    }
    _lay(canvas, colors, style, direction, scaler);
  }

  /// While nobody walks the whole of it is one picture that is only shown again.
  void _picture(Canvas canvas, bool isMoving, Object told, void Function(Canvas) draw) {
    if (isMoving) {
      _keptFor = null;
      return draw(canvas);
    }
    if (_kept == null || _keptFor != told) {
      final recorder = ui.PictureRecorder();
      draw(Canvas(recorder));
      _kept?.dispose();
      _kept = recorder.endRecording();
      _keptFor = told;
    }
    canvas.drawPicture(_kept!);
  }

  /// The plates, none over another: the chosen first, then those with the most people.
  void _lay(
    Canvas canvas,
    HqColors colors,
    TextStyle style,
    TextDirection direction,
    TextScaler scaler,
  ) {
    final laid = <(Rect, _Plate)>[];
    final frame = (Offset.zero & _box).deflate(6);
    for (final plate in _plates()) {
      final isLarge = _house != null;
      final text =
          TextPainter(
            text: TextSpan(
              style: style.copyWith(
                fontSize: isLarge ? 13 : 11.5,
                height: 1.25,
                fontWeight: FontWeight.w700,
                color: plate.isChosen
                    ? colors.onChosen
                    : (plate.isQuiet ? colors.muted : colors.ink),
              ),
              children: [
                TextSpan(text: plate.name),
                if (plate.count != null)
                  TextSpan(
                    text: '  ${plate.count}',
                    style: TextStyle(
                      fontWeight: FontWeight.w600,
                      color: plate.isChosen ? colors.onChosen : colors.lead,
                    ),
                  ),
              ],
            ),
            textDirection: direction,
            textScaler: scaler.clamp(maxScaleFactor: 1.6),
            maxLines: 1,
            ellipsis: '…',
          )..layout(
            maxWidth: math.min(
              190 * scaler.clamp(maxScaleFactor: 1.6).scale(1),
              // On the front of the house nothing stands beside the plate of a floor.
              frame.width * (isLarge ? 0.9 : 0.62),
            ),
          );
      final size = Size(text.width + 16, text.height + 8);
      final anchor = _point(plate.anchor);
      final at = isLarge
          // at the side where one begins to read, each on its own storey
          ? Offset(
              direction == TextDirection.rtl ? frame.right - size.width : frame.left,
              anchor.dy - size.height - 3,
            )
          : anchor - Offset(size.width / 2, plate.isPerson ? size.height + 22 : size.height / 2);
      var rect = at & size;
      if (plate.isChosen || isLarge) {
        rect = rect.shift(
          Offset(
            math.max(0, frame.left - rect.left) + math.min(0, frame.right - rect.right),
            math.max(0, frame.top - rect.top) + math.min(0, frame.bottom - rect.bottom),
          ),
        );
      }
      final isInView =
          frame.contains(rect.topLeft) && frame.contains(rect.bottomRight - const Offset(1, 1));
      if (!isInView || laid.any((one) => one.$1.inflate(2).overlaps(rect))) {
        text.dispose();
        continue;
      }
      laid.add((rect, plate));
      final body = RRect.fromRectAndRadius(rect, const Radius.circular(9));
      canvas
        ..drawRRect(
          body.shift(const Offset(0, 1.5)),
          Paint()
            ..color = const Color(0x33000000)
            ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 2.5),
        )
        ..drawRRect(
          body,
          Paint()
            ..color = plate.isChosen
                ? colors.chosen
                : colors.plate.withValues(alpha: plate.isQuiet ? 0.72 : 0.95),
        )
        ..drawRRect(
          body,
          Paint()
            ..style = PaintingStyle.stroke
            ..color = plate.isChosen ? colors.lead : colors.plateEdge,
        );
      text
        ..paint(canvas, rect.topLeft + const Offset(8, 4))
        ..dispose();
    }
    _laid = laid;
  }
}

class _StagePainter extends CustomPainter {
  _StagePainter(this.stage, this.colors, this.style, this.direction, this.scaler)
    : super(repaint: stage._moved);

  final OfficeStageState stage;
  final HqColors colors;
  final TextStyle style;
  final TextDirection direction;
  final TextScaler scaler;

  @override
  void paint(Canvas canvas, Size size) =>
      stage._paint(canvas, size, colors, style, direction, scaler);

  @override
  bool shouldRepaint(_StagePainter old) => true;
}

/// Two fingers are always the picture's. One is where the picture is larger than its frame; elsewhere it scrolls
/// the page, as everywhere on it.
class _Grip extends ScaleGestureRecognizer {
  _Grip(this._holds);

  final bool Function() _holds;
  final Set<int> _down = {};

  @override
  void handleEvent(PointerEvent event) {
    super.handleEvent(event);
    if (event is PointerDownEvent) _down.add(event.pointer);
    if (event is PointerUpEvent || event is PointerCancelEvent) _down.remove(event.pointer);
    if (_down.length > 1 ||
        event is PointerMoveEvent &&
            _holds() &&
            event.localDelta.distance > 0 &&
            _isDragged(event)) {
      resolve(GestureDisposition.accepted);
    }
  }

  final Map<int, Offset> _from = {};

  bool _isDragged(PointerMoveEvent event) {
    final from = _from[event.pointer] ??= event.position - event.delta;
    return (event.position - from).distance > 6;
  }

  @override
  void didStopTrackingLastPointer(int pointer) {
    _down.clear();
    _from.clear();
    super.didStopTrackingLastPointer(pointer);
  }
}
