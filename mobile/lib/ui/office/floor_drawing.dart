/// One storey of an office as the phone draws it: floors, walls, glass and light painted here, furniture and
/// people laid between them as small pictures, each thing after what lies behind it.
///
/// Everything is told in metres of the picture. What does not change is drawn once and kept.
library;

import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart' show mapEquals, setEquals;
import 'package:flutter/painting.dart';

import '../../models/office/lamps.dart';
import '../../models/office/plan.dart';
import '../../models/office/walls.dart';
import 'office_kit.dart';
import 'wall_drawing.dart';

/// Somebody as they are drawn.
class Standing {
  const Standing({
    required this.id,
    required this.x,
    required this.z,
    required this.turn,
    required this.pose,
    required this.wears,
    this.seat,
    this.ring,
    this.isChosen = false,
    this.isFaint = false,
    this.carries,
  });
  final String id;
  final double x;
  final double z;
  final double turn;

  /// The name of a picture without its side: `type`, `sit`, `walk3` …
  final String pose;
  final Wearing wears;

  /// The place they sit at. Null while they stand or walk.
  final String? seat;

  /// The colour of the light at their feet, for the state they are in.
  final Color? ring;
  final bool isChosen;
  final bool isFaint;

  /// What they bring somebody: `folder` or `tablet`.
  final String? carries;
}

/// What is so on a floor besides who is there. Two of the same draw the same.
class FloorState {
  const FloorState({
    this.works = const {},
    this.meets = const {},
    this.counts = const {},
    this.isEvening = false,
    this.chosenRoom,
    this.only,
  });

  /// Places somebody works at, and rooms a meeting is held in: only there the lamps and screens burn.
  final Set<String> works;
  final Set<String> meets;

  /// Folders on a desk, cards on a wall.
  final Map<String, int> counts;
  final bool isEvening;
  final String? chosenRoom;

  /// The rooms the page is narrowed to. Null for all.
  final Set<String>? only;

  @override
  bool operator ==(Object other) =>
      other is FloorState &&
      setEquals(other.works, works) &&
      setEquals(other.meets, meets) &&
      mapEquals(other.counts, counts) &&
      other.isEvening == isEvening &&
      other.chosenRoom == chosenRoom &&
      setEquals(other.only, only);
  @override
  int get hashCode => Object.hash(
    Object.hashAllUnordered(works),
    Object.hashAllUnordered(meets),
    counts.length,
    isEvening,
    chosenRoom,
  );
}

/// One thing that hides another or is hidden by it.
class _Thing {
  _Thing(
    this.x1,
    this.z1,
    this.x2,
    this.z2,
    this.near,
    this.seen,
    this.draw, {
    this.hangs = false,
    this.id,
  });
  final double x1;
  final double z1;
  final double x2;
  final double z2;

  /// How near its middle is to the one who looks.
  final double near;

  /// What it covers of the picture.
  final Rect seen;
  final void Function(Canvas canvas) draw;
  final bool hangs;

  /// The place one sits at, where it is a chair.
  final String? id;
}

int _side(double turn, int sides) => ((turn / (360 / sides)).round() % sides) * (360 ~/ sides);

const _cloth = {
  'navy': Color(0xFF56657D),
  'teal': Color(0xFF6B8682),
  'sand': Color(0xFFCDBBA2),
  'stone': Color(0xFFB3A899),
  'walnut': Color(0xFFA08468),
  'green': Color(0xFF838F73),
};
const _cream = Color(0xFFDCCBB3); // what the pictures were taken in

/// The number the web draws from a name, so that the same desk has the same things on it here and there.
int seedOf(String text) {
  int times(int a, int b) => ((a & 0xFFFF) * b + ((((a >> 16) * b) & 0xFFFF) << 16)) & 0xFFFFFFFF;
  var h = 2166136261;
  for (final unit in text.codeUnits) {
    h = times(h ^ unit, 16777619);
  }
  h = times(h ^ (h >> 15), 2246822507);
  return h ^ (h >> 13);
}

String _shapeOf(PiecePlan piece) {
  final many = switch (piece.kind) {
    'desk' => const ['desk_walnut', 'desk_panel', 'desk_slim'],
    'plant_tall' => const ['plant_tall', 'plant_tall_two', 'plant_tall', 'plant_tall_three'],
    'picture' => const ['picture_one', 'picture_two', 'picture_three'],
    _ => null,
  };
  if (many == null) return piece.kind;
  return many[seedOf(piece.kind == 'desk' ? piece.room ?? piece.floor : piece.id) % many.length];
}

/// The chair at a place, by what one sits at.
String? _chairAt(PiecePlan piece, String kind) => switch ((piece.kind, kind)) {
  ('desk' || 'reception_desk', 'work') => 'chair_task',
  ('executive_desk', 'work') => 'chair_exec',
  ('executive_desk', 'visit') || ('table_round_4', 'meet') => 'chair_guest',
  (_, 'meet') => 'chair_meet',
  _ => null,
};

class FloorDrawing {
  FloorDrawing(this.kit, this.floor, this.view) : _seen = kit.look(view) {
    look = Look(_seen.turn, _seen.tilt, fromTheStreet: view == 'front');
    built = WallsOfFloor(floor);
    var (left, top, right, bottom) = (
      double.infinity,
      double.infinity,
      -double.infinity,
      -double.infinity,
    );
    for (final p in floor.outline) {
      final x = look.right(p.x, p.z);
      left = math.min(left, x);
      right = math.max(right, x);
      top = math.min(top, look.down(p.x, high + 0.1, p.z));
      bottom = math.max(bottom, look.down(p.x, -thick, p.z));
    }
    bounds = Rect.fromLTRB(left, top, right, bottom).inflate(0.35);
  }

  static const double thick = 0.42; // the slab, as if it had been cut

  final OfficeKit kit;
  final FloorPlan floor;
  final String view;
  final ({double turn, double tilt, double points}) _seen;
  late final Look look;
  late final WallsOfFloor built;

  /// What the floor covers of the picture.
  late final Rect bounds;

  FloorState? _state;
  List<_Thing> _still = const [];
  ui.Image? _light;
  List<Lamp> _lamps = const [];
  ui.Picture? _ground;
  final List<ui.Picture> _pictures = [];

  Offset at(double x, double y, double z) => Offset(look.right(x, z), look.down(x, y, z));

  bool _isGone = false;

  void dispose() {
    _isGone = true;
    _light?.dispose();
    _ground?.dispose();
    _forget();
    _light = null;
    _ground = null;
  }

  void _forget() {
    for (final picture in _pictures) {
      picture.dispose();
    }
    _pictures.clear();
  }

  /// What is so from now on. The light is reckoned anew only where a lamp or the hour is another.
  Future<void> become(FloorState state) async {
    if (_state == state) return;
    final before = _state;
    final isLit =
        before != null &&
        before.isEvening == state.isEvening &&
        setEquals(before.works, state.works) &&
        setEquals(before.meets, state.meets);
    if (!isLit) {
      final lamps = lampsOf(floor, works: state.works, meets: state.meets);
      _lamps = lamps;
      if (view != 'front') {
        final mood = state.isEvening ? Mood.evening : Mood.byDay;
        final map = lightOf(floor, built.daylight, lamps, mood, eyeX: look.eyeX, eyeZ: look.eyeZ);
        final light = await _imageOf(map.bytes, map.wide, map.high);
        if (_isGone) return light.dispose();
        _light?.dispose();
        _light = light;
      }
    }
    _state = state;
    _ground?.dispose();
    _ground = _recorded(_drawGround);
    _forget();
    _still = _ordered([..._walls(), ..._furniture()]);
  }

  static Future<ui.Image> _imageOf(Uint8List bytes, int wide, int high) async {
    final buffer = await ui.ImmutableBuffer.fromUint8List(bytes);
    final told = ui.ImageDescriptor.raw(
      buffer,
      width: wide,
      height: high,
      pixelFormat: ui.PixelFormat.rgba8888,
    );
    final codec = await told.instantiateCodec();
    final image = (await codec.getNextFrame()).image;
    codec.dispose();
    told.dispose();
    buffer.dispose();
    return image;
  }

  static ui.Picture _recorded(void Function(Canvas) draw) {
    final recorder = ui.PictureRecorder();
    draw(Canvas(recorder));
    return recorder.endRecording();
  }

  bool get isReady => _state != null;

  /// The floor with these people on it.
  void paint(Canvas canvas, List<Standing> people) {
    final (state, ground) = (_state, _ground);
    if (state == null || ground == null) return;
    if (view != 'front') canvas.drawPicture(_shadeBelow);
    canvas
      ..saveLayer(bounds, Paint())
      ..drawPicture(ground);
    for (final one in people) {
      _drawRing(canvas, one);
    }
    final places = <int, List<_Thing>>{};
    for (final one in people) {
      if (_somebody(one) case final thing?) (places[_placeOf(one, thing)] ??= []).add(thing);
    }
    for (var n = 0; n <= _still.length; n++) {
      if (places[n] case final here?) {
        here.sort((a, b) => a.near.compareTo(b.near));
        for (final one in here) {
          one.draw(canvas);
        }
      }
      if (n < _still.length) _still[n].draw(canvas);
    }
    if (view == 'front') {
      _frontLight(canvas, state.isEvening);
      canvas.restore();
      return;
    }
    final light = _light!;
    canvas
      ..save()
      ..transform(
        planeOf(
          at(1 / LightMap.points, 0, 0),
          at(0, 0, 1 / LightMap.points),
          at(-LightMap.rim, _raised, -LightMap.rim),
        ),
      )
      ..drawImage(
        light,
        Offset.zero,
        Paint()
          ..blendMode = BlendMode.modulate
          ..filterQuality = FilterQuality.medium,
      )
      ..restore()
      ..restore();
    for (final lamp in _lamps) {
      if (lamp.halo > 0 && _isHung(lamp.piece)) _halo(canvas, lamp, state.isEvening);
    }
  }

  /// From the street one looks into the rooms and not down on them: the light is that of the storey, and lighter
  /// around each lamp.
  void _frontLight(Canvas canvas, bool isEvening) {
    canvas
      ..saveLayer(bounds, Paint()..blendMode = BlendMode.modulate)
      ..drawRect(
        bounds,
        Paint()..color = isEvening ? const Color(0xFF6A5450) : const Color(0xFFD9CEC4),
      );
    for (final lamp in _lamps) {
      final middle = at(lamp.x, math.min(lamp.y, 2), lamp.z);
      final radius = lamp.far * 0.95;
      canvas.drawCircle(
        middle,
        radius,
        Paint()
          ..blendMode = BlendMode.plus
          ..shader = ui.Gradient.radial(middle, radius, [
            Color.fromRGBO(255, 196, 132, math.min(1, lamp.strong * (isEvening ? 0.42 : 0.2))),
            const Color(0x00FFC484),
          ]),
      );
    }
    canvas.restore();
    for (final lamp in _lamps) {
      if (lamp.halo > 0 && _isHung(lamp.piece)) _halo(canvas, lamp, isEvening);
    }
  }

  /// The light is laid over what stands about as high as a table.
  static const double _raised = 0.45;

  void _halo(Canvas canvas, Lamp lamp, bool isEvening) {
    final middle = at(lamp.x, lamp.y, lamp.z);
    final radius = lamp.halo * (isEvening ? 1.5 : 1.15);
    canvas.drawCircle(
      middle,
      radius,
      Paint()
        ..blendMode = BlendMode.plus
        ..shader = ui.Gradient.radial(
          middle,
          radius,
          [
            for (final alpha in [0.62, 0.2, 0.0])
              Color.fromRGBO(255, 190, 110, alpha * (isEvening ? 0.8 : 0.42)),
          ],
          const [0, 0.4, 1],
        ),
    );
  }

  late final ui.Picture _shadeBelow = _recorded(
    (canvas) => canvas.drawPath(
      Path()..addPolygon([
        for (final p in grown(floor.outline, 0.55)) at(p.x, -thick - 0.1, p.z),
      ], true),
      Paint()
        ..color = const Color(0x4A201812)
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 0.42),
    ),
  );

  void _drawGround(Canvas canvas) {
    final walls = _drawing;
    walls
      ..edge(canvas)
      ..ground(canvas, floor.outline, null);
    for (final room in floor.rooms) {
      if (room.cut > 0) {
        canvas.drawPath(
          Path()..addPolygon([for (final p in room.outline) at(p.x, 0, p.z)], true),
          Paint()..color = const Color(Tones.brass),
        );
        walls.ground(canvas, grown(room.outline, -0.05), room.finish);
      } else if (room.finish != null && room.finish != 'oak') {
        walls.ground(canvas, room.outline, room.finish);
      }
    }
    _drawPath(canvas, walls);
    final sheet = kit.rooms(view)!;
    for (final piece in floor.pieces) {
      if (piece.is_.h < 0.05) {
        _sprite(
          canvas,
          sheet,
          '${piece.kind}_${_side(piece.turn, 4) % 180}',
          piece.x,
          piece.z,
          dye: _dyeOf(piece),
        );
      }
    }
    for (final piece in floor.pieces) {
      if (piece.is_.h >= 0.05 && !piece.is_.hangs) {
        _shade(canvas, _shapeOf(piece), piece.x, piece.z, piece.turn);
      }
    }
    for (final seat in floor.seats) {
      final chair = _chairAt(_pieces[seat.piece]!, seat.kind);
      if (chair != null) _shade(canvas, chair, seat.x, seat.z, seat.turn);
    }
    final chosen = floor.rooms.where((room) => room.id == _state!.chosenRoom).firstOrNull;
    if (chosen == null) return;
    canvas.drawPath(
      Path()..addPolygon([for (final p in grown(chosen.outline, -0.12)) at(p.x, 0.01, p.z)], true),
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 0.09
        ..strokeJoin = StrokeJoin.round
        ..color = const Color(0xFF16A394),
    );
  }

  /// What lies on the way in: a path of stone between two lines of brass, from the entrance to the lantern.
  void _drawPath(Canvas canvas, WallDrawing walls) {
    final entrance = floor.pieces.where((piece) => piece.kind == 'entrance').firstOrNull;
    if (entrance == null || (entrance.turn / 90).round().isOdd || entrance.z < floor.depth / 2) {
      return;
    }
    final from = [
      for (final room in floor.rooms)
        if (room.cut > 0 && (room.centre.x - entrance.x).abs() < 1) room.z + room.d,
    ].fold(0.0, math.max);
    if (from == 0 || entrance.z - from < 1) return;
    final wide = entrance.is_.w / 2 + 0.1;
    List<Spot> strip(double by) =>
        outlineOf(entrance.x - wide - by, from, 2 * (wide + by), entrance.z + 0.25 - from, 0);
    canvas.drawPath(
      Path()..addPolygon([for (final p in strip(0.03)) at(p.x, 0, p.z)], true),
      Paint()..color = const Color(Tones.brass),
    );
    walls.ground(canvas, strip(0), 'stone');
  }

  WallDrawing get _drawing => WallDrawing(kit, look, floor, isEvening: _state!.isEvening);
  late final Map<String, PiecePlan> _pieces = {for (final piece in floor.pieces) piece.id: piece};

  void _shade(Canvas canvas, String shape, double x, double z, double turn) {
    if (kit.shadeOf(shape) case (final cell, final ground)) {
      final (a, b) = (turned(1, 0, turn), turned(0, 1, turn));
      canvas
        ..save()
        ..transform(planeOf(at(a.x, 0, a.z), at(b.x, 0, b.z), at(x, 0, z)))
        ..drawImageRect(
          kit.shade,
          cell,
          ground,
          Paint()
            ..color = const Color(0x8C000000)
            ..filterQuality = FilterQuality.medium,
        )
        ..restore();
    }
  }

  /// Its cloth: that of its room, or cream where nobody chose one.
  Color? _dyeOf(PiecePlan piece) {
    final isSoft = piece.kind == 'sofa' || piece.kind == 'armchair';
    if (!isSoft && !piece.kind.startsWith('rug') && piece.kind != 'divider') return null;
    if (isSoft && piece.tint == null) return null;
    final room = floor.rooms.where((room) => room.id == piece.room).firstOrNull;
    final tone = _cloth[piece.tint ?? room?.tint] ?? _cloth['sand']!;
    double part(double a, double b) => math.min(1, a / b);
    return Color.from(
      alpha: 1,
      red: part(tone.r, _cream.r),
      green: part(tone.g, _cream.g),
      blue: part(tone.b, _cream.b),
    );
  }

  Rect? _placeOfCut(Sheet sheet, String name, double x, double z, [double y = 0]) {
    final cut = sheet.cuts[name];
    if (cut == null) return null;
    final foot = at(x, y, z);
    final m = _seen.points;
    return Rect.fromLTWH(
      foot.dx - cut.foot.dx / m,
      foot.dy - cut.foot.dy / m,
      cut.from.width / m,
      cut.from.height / m,
    );
  }

  void _sprite(
    Canvas canvas,
    Sheet sheet,
    String name,
    double x,
    double z, {
    double y = 0,
    Color? dye,
  }) {
    final to = _placeOfCut(sheet, name, x, z, y);
    if (to == null) return;
    canvas.drawImageRect(
      sheet.image,
      sheet.cuts[name]!.from,
      to,
      Paint()
        ..filterQuality = FilterQuality.medium
        ..colorFilter = dye == null ? null : ColorFilter.mode(dye, BlendMode.modulate),
    );
  }

  static const _round = {
    'plant_tall',
    'plant_tall_two',
    'plant_tall_three',
    'plant_low',
    'floor_lamp',
    'low_table_round',
    'table_round_4',
    'side_table',
  };
  static const _turning = {'sofa', 'armchair', 'desk_walnut', 'desk_panel', 'desk_slim'};
  static const _sets = ['set_one', 'set_two', 'set_three', 'set_four'];

  /// The name of a shape as it is seen from here when it is turned so.
  String _cutOf(String shape, double turn, {bool burns = true}) {
    final sides = _round.contains(shape)
        ? 1
        : view == 'floor' &&
              (_turning.contains(shape) || shape.startsWith('chair') || shape.startsWith('set_'))
        ? 8
        : 4;
    return '$shape${burns ? '' : '~'}_${sides == 1 ? 0 : _side(turn, sides)}';
  }

  bool _isHung(PiecePlan? piece) {
    if (piece == null || !piece.is_.hangs) return true;
    final out = turned(0, 1, piece.turn);
    return out.x * look.eyeX + out.z * look.eyeZ > 0.05;
  }

  static const _onDesks = {
    'desk': ('folders', -0.6, 0.752, 0.14),
    'executive_desk': ('folders', 0.72, 0.772, 0.16),
    'reception_desk': ('folders', 0.55, 0.752, -0.1),
    'review_wall': ('cards', 0.0, 0.0, 0.0),
  };

  List<_Thing> _furniture() {
    final state = _state!;
    final sheet = kit.rooms(view)!;
    final out = <_Thing>[];
    void add(
      String name,
      double x,
      double z,
      Block floor,
      void Function(Canvas) draw, {
      bool hangs = false,
      String? seat,
    }) {
      final seen = _placeOfCut(sheet, name, x, z);
      if (seen == null) return;
      out.add(
        _Thing(
          floor.x1,
          floor.z1,
          floor.x2,
          floor.z2,
          look.near(x, 0, z),
          seen,
          draw,
          hangs: hangs,
          id: seat,
        ),
      );
    }

    for (final piece in floor.pieces) {
      if (piece.is_.isWay || piece.is_.h < 0.05 || !_isHung(piece)) continue;
      final shape = _shapeOf(piece);
      final burns = switch (piece.kind) {
        'executive_desk' => state.works.contains('${piece.id}:1'),
        'wall_screen' => state.meets.contains(piece.room),
        _ => true,
      };
      final name = _cutOf(shape, piece.turn, burns: burns);
      final dye = _dyeOf(piece);
      final things = piece.kind == 'desk'
          ? _cutOf(
              _sets[seedOf(piece.id) % _sets.length],
              piece.turn,
              burns: state.works.contains('${piece.id}:1'),
            )
          : null;
      final many = math.min(9, state.counts[piece.id] ?? 0);
      final waiting = many > 0 ? _onDesks[piece.kind] : null;
      add(
        name,
        piece.x,
        piece.z,
        piece.footprint,
        (canvas) {
          _sprite(canvas, sheet, name, piece.x, piece.z, dye: dye);
          if (things != null) _sprite(canvas, sheet, things, piece.x, piece.z);
          if (waiting case (final kind, final x, final y, final z)) {
            final place = turned(x, z, piece.turn);
            _sprite(
              canvas,
              sheet,
              _cutOf('${kind}_$many', piece.turn),
              piece.x + place.x,
              piece.z + place.z,
              y: y,
            );
          }
        },
        hangs: piece.is_.hangs,
        seat: piece.kind == 'sofa' || piece.kind == 'armchair' ? piece.id : null,
      );
    }
    for (final spot in built.linen) {
      if (look.eyeZ < 0.05) break;
      add(
        'curtain_0',
        spot.x,
        spot.z,
        Block(spot.x - 0.2, spot.z - 0.05, spot.x + 0.2, spot.z + 0.05, ''),
        (canvas) => _sprite(canvas, sheet, 'curtain_0', spot.x, spot.z),
        hangs: true,
      );
    }
    for (final seat in floor.seats) {
      final chair = _chairAt(_pieces[seat.piece]!, seat.kind);
      if (chair == null) continue;
      final name = _cutOf(chair, seat.turn);
      add(
        name,
        seat.x,
        seat.z,
        Block(seat.x - 0.24, seat.z - 0.24, seat.x + 0.24, seat.z + 0.24, ''),
        (canvas) => _sprite(canvas, sheet, name, seat.x, seat.z),
        seat: seat.id,
      );
    }
    return out;
  }

  List<_Thing> _walls() {
    final walls = _drawing;
    return [
      for (final it in built.built)
        () {
          final (mx, mz) = ((it.x1 + it.x2) / 2, (it.z1 + it.z2) / 2);
          final picture = _recorded((canvas) => walls.built(canvas, it));
          _pictures.add(picture);
          var seen = Rect.fromPoints(at(it.x1, 0, it.z1), at(it.x2, high + 0.1, it.z2));
          for (final (x, z) in [(it.x1, it.z2), (it.x2, it.z1)]) {
            seen = seen.expandToInclude(Rect.fromPoints(at(x, 0, z), at(x, high + 0.1, z)));
          }
          return _Thing(
            it.x1,
            it.z1,
            it.x2,
            it.z2,
            look.near(mx, 0, mz),
            seen,
            (canvas) => canvas.drawPicture(picture),
          );
        }(),
    ];
  }

  /// Each after what lies behind it. Only where two are seen in the same place it matters which is first.
  List<_Thing> _ordered(List<_Thing> all) {
    final after = List.generate(all.length, (_) => <int>[]);
    final waits = List.filled(all.length, 0);
    for (var a = 0; a < all.length; a++) {
      for (var b = a + 1; b < all.length; b++) {
        if (!all[a].seen.overlaps(all[b].seen)) continue;
        final first = _isBehind(all[a], all[b]);
        after[first ? a : b].add(first ? b : a);
        waits[first ? b : a]++;
      }
    }
    final out = <_Thing>[];
    final open = {for (var n = 0; n < all.length; n++) n};
    while (open.isNotEmpty) {
      var next = -1;
      for (final n in open) {
        // where a ring of things hides each other, the furthest goes first
        if (next < 0 ||
            waits[n] < waits[next] ||
            (waits[n] == waits[next] && all[n].near < all[next].near)) {
          next = n;
        }
      }
      open.remove(next);
      out.add(all[next]);
      for (final n in after[next]) {
        waits[n]--;
      }
    }
    return out;
  }

  bool _isBehind(_Thing a, _Thing b) {
    const rim = 0.07;
    // apart along x or along z: whoever is on the far side of the gap is behind
    final x = a.x2 <= b.x1 + rim
        ? look.eyeX
        : b.x2 <= a.x1 + rim
        ? -look.eyeX
        : 0.0;
    final z = a.z2 <= b.z1 + rim
        ? look.eyeZ
        : b.z2 <= a.z1 + rim
        ? -look.eyeZ
        : 0.0;
    if (x > 0 && z >= 0 || z > 0 && x >= 0) return true;
    if (x < 0 && z <= 0 || z < 0 && x <= 0) return false;
    if (x == 0 && z == 0 && a.hangs != b.hangs) return b.hangs;
    return a.near < b.near;
  }

  void _drawRing(Canvas canvas, Standing one) {
    if (one.ring == null) return;
    final tone = Color.lerp(
      one.ring,
      const Color(0xFFFFFFFF),
      0.28,
    )!; // the light of the floor lies on it as well
    canvas
      ..save()
      ..transform(planeOf(at(1, 0, 0), at(0, 0, 1), at(one.x, 0, one.z)));
    final alpha = one.isFaint ? 0.3 : 1.0;
    canvas.drawCircle(
      Offset.zero,
      0.72,
      Paint()
        ..shader = ui.Gradient.radial(
          Offset.zero,
          0.72,
          [
            tone.withValues(alpha: 0.42 * alpha),
            tone.withValues(alpha: 0.5 * alpha),
            tone.withValues(alpha: 0),
          ],
          const [0, 0.66, 1],
        ),
    );
    canvas.drawCircle(
      Offset.zero,
      0.5,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = one.isChosen ? 0.1 : 0.05
        ..color = tone.withValues(alpha: alpha),
    );
    if (one.isChosen) {
      canvas.drawCircle(
        Offset.zero,
        0.68,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 0.05
          ..color = const Color(0xFFFFFFFF),
      );
    }
    canvas.restore();
  }

  _Thing? _somebody(Standing one) {
    final dressed = kit.person(view, one.wears);
    if (dressed == null) return null;
    final pose = view != 'front'
        ? one.pose
        : switch (one.pose) {
            'read' || 'wait' || 'sit' => 'type',
            'type' || 'listen' => one.pose,
            _ => 'stand',
          };
    final many = one.pose == 'listen' || one.pose == 'stand' || one.pose.startsWith('walk') ? 8 : 4;
    final name = '${pose}_${_side(one.turn, view == 'floor' ? many : 4)}';
    final seen = _placeOfCut(dressed.sheet, name, one.x, one.z);
    if (seen == null) return null;
    final from = dressed.sheet.cuts[name]!.from;
    return _Thing(
      one.x - 0.2,
      one.z - 0.2,
      one.x + 0.2,
      one.z + 0.2,
      look.near(one.x, 0, one.z),
      seen,
      (canvas) {
        final fade = one.isFaint ? const Color(0x73000000) : const Color(0xFF000000);
        final paint = Paint()
          ..color = fade
          ..filterQuality = FilterQuality.medium;
        canvas.drawImageRect(dressed.sheet.image, from, seen, paint);
        for (final over in [dressed.cloth, dressed.accent]) {
          if (over case (final image, final tone)) {
            canvas.drawImageRect(
              image,
              from,
              seen,
              Paint()
                ..color = fade
                ..filterQuality = FilterQuality.medium
                ..colorFilter = ColorFilter.mode(tone, BlendMode.modulate),
            );
          }
        }
        if (one.carries != null) _carried(canvas, one);
      },
    );
  }

  /// What somebody covers of the picture, and where the sign over their head hangs.
  ({Rect seen, Offset head})? spotOf(Standing one) {
    final thing = _somebody(one);
    if (thing == null) return null;
    return (seen: thing.seen, head: thing.seen.topCenter);
  }

  /// A folder or a tablet before the breast of whoever brings it.
  void _carried(Canvas canvas, Standing one) {
    final (ahead, aside) = (turned(0, 0.24, one.turn), turned(0.13, 0, one.turn));
    final isTablet = one.carries == 'tablet';
    canvas.drawPath(
      Path()..addPolygon([
        for (final (side, y) in const [(-1, 1.0), (1, 1.0), (1, 1.3), (-1, 1.3)])
          at(one.x + ahead.x + aside.x * side, y, one.z + ahead.z + aside.z * side),
      ], true),
      Paint()..color = isTablet ? const Color(0xFF26303A) : const Color(0xFFE9D3A4),
    );
  }

  /// Where among what stands still somebody is drawn: beside the chair they sit on, before or behind it by the
  /// way they look, and otherwise after all that is behind them.
  int _placeOf(Standing one, _Thing thing) {
    if (one.seat case final seat?) {
      final of = _still.indexWhere(
        (still) => still.id == seat || still.id == seat.split(':').first,
      );
      if (of >= 0) {
        final way = turned(0, 1, one.turn);
        return way.x * look.eyeX + way.z * look.eyeZ < -0.2 ? of : of + 1;
      }
    }
    var (last, first) = (0, _still.length);
    for (var n = 0; n < _still.length; n++) {
      if (!_still[n].seen.overlaps(thing.seen)) continue;
      if (_isBehind(_still[n], thing)) {
        last = n + 1;
      } else {
        first = math.min(first, n);
      }
    }
    return last <= first ? last : first;
  }
}
