/// The small pictures the office is put together from, and the measures that go with them. They are made
/// beforehand out of the shapes and people of the web's model by `node tools/office/phone.mjs`; nothing of the
/// model itself is on the phone.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:ui' as ui;

import 'package:flutter/services.dart';

import '../../models/json.dart';
import '../../models/office/plan.dart';

const _folder = 'assets/office';

/// One small picture in a sheet: where it lies, and where its foot is, in pixels.
class Cut {
  const Cut(this.from, this.foot);
  final ui.Rect from;
  final ui.Offset foot;
}

class Sheet {
  const Sheet(this.image, this.cuts);
  final ui.Image image;
  final Map<String, Cut> cuts;
}

/// Somebody's pictures: as they usually dress, and what lies over that in another cloth or accent.
class Dressed {
  const Dressed(this.sheet, this.cloth, this.accent);
  final Sheet sheet;
  final (ui.Image, ui.Color)? cloth;
  final (ui.Image, ui.Color)? accent;
}

/// Who somebody is in the picture. What the server does not say, or this app does not know, is taken as the
/// web takes it: the first of the cast in what suits them.
class Wearing {
  const Wearing(this.cast, this.cloth, this.accent);
  final String cast;
  final String cloth;
  final String accent;

  @override
  bool operator ==(Object other) =>
      other is Wearing && other.cast == cast && other.cloth == cloth && other.accent == accent;
  @override
  int get hashCode => Object.hash(cast, cloth, accent);
}

class OfficeKit {
  OfficeKit._(this._bundle, this.furniture, this._told, this.shade, this._shades, this.surfaces);

  final AssetBundle _bundle;
  final Furniture furniture;
  final Map<String, dynamic> _told;

  /// The soft dark under each piece of furniture, seen from above.
  final ui.Image shade;
  final Map<String, dynamic> _shades;
  final Map<String, ui.Image> surfaces;
  final Map<String, ui.Image> _images = {};
  final Map<String, Map<String, Cut>> _cuts = {};
  final Map<String, Future<ui.Image>> _asked = {};

  static OfficeKit? _shared;
  static Future<OfficeKit>? _reading;

  /// The kit of the app. Read once, when an office is first shown.
  static Future<OfficeKit> shared() async {
    if (_shared case final kit?) return kit;
    try {
      return _shared = await (_reading ??= load(rootBundle));
    } finally {
      _reading = null; // where it failed, the next one who opens an office asks again
    }
  }

  static Furniture? _kinds;

  /// How large every kind of furniture is, which the plan needs without any picture.
  static Future<Furniture> kinds() async => _kinds ??= Furniture(
    mapOf(jsonDecode(await rootBundle.loadString('$_folder/furniture.json'))),
  );

  static Future<OfficeKit> load(AssetBundle bundle) async {
    Future<Map<String, dynamic>> read(String name) async =>
        mapOf(jsonDecode(await bundle.loadString('$_folder/$name.json')));
    final (furniture, told, shades, shade) = await (
      read('furniture'),
      read('sheets'),
      read('shade'),
      _picture(bundle, 'surfaces/shade'),
    ).wait;
    const names = ['floor_oak', 'floor_walnut', 'floor_stone', 'walnut'];
    final surfaces = await Future.wait([
      for (final name in names) _picture(bundle, 'surfaces/$name'),
    ]);
    return OfficeKit._(
      bundle,
      Furniture(furniture),
      told,
      shade,
      shades,
      Map.fromIterables(names, surfaces),
    );
  }

  static Future<ui.Image> _picture(AssetBundle bundle, String name) async {
    final buffer = await bundle.loadBuffer('$_folder/$name.webp');
    final codec = await ui.instantiateImageCodecFromBuffer(buffer);
    try {
      return (await codec.getNextFrame()).image;
    } finally {
      codec.dispose();
    }
  }

  /// `floor` or `front`: from where it is seen, and how many pixels a metre has.
  ({double turn, double tilt, double points}) look(String name) {
    final row = mapOf(mapOf(_told['looks'])[name]);
    double of(String key) => (row[key] as num).toDouble();
    return (turn: of('turn'), tilt: of('tilt'), points: of('ppm'));
  }

  /// How many pictures one walk has.
  int get steps => _told['steps'] as int;

  Map<String, dynamic> get _cast => mapOf(_told['cast']);
  Iterable<String> get casts => _cast.keys;
  List<String> get cloths => mapOf(_told['cloths']).keys.toList();
  List<String> get accents => mapOf(_told['accents']).keys.toList();
  ui.Color cloth(String key) => _colour(mapOf(_told['cloths'])[key]);
  ui.Color accent(String key) => _colour(mapOf(_told['accents'])[key]);
  ui.Color _colour(Object? code) =>
      ui.Color(0xFF000000 | int.parse('$code'.substring(1), radix: 16));

  /// What suits somebody best: `(cloth, accent)`.
  (String, String) usual(String cast) {
    final said = listOf(_cast[cast]);
    return ('${said[0]}', '${said[1]}');
  }

  Wearing lookOf(Object? said) {
    final row = mapOf(said);
    final cast = _cast.containsKey(row['cast']) ? '${row['cast']}' : _cast.keys.first;
    final (cloth, accent) = usual(cast);
    return Wearing(
      cast,
      cloths.contains(row['cloth']) ? '${row['cloth']}' : cloth,
      accents.contains(row['accent']) ? '${row['accent']}' : accent,
    );
  }

  Future<void> _load(String name) async {
    if (_images.containsKey(name)) return;
    try {
      _images[name] = await (_asked[name] ??= _picture(_bundle, name));
    } finally {
      _asked.remove(name)?.ignore();
    }
  }

  /// Fetches the rooms and these people for a look; what is there already is not fetched again.
  Future<void> bring(String look, Iterable<Wearing> people) => Future.wait([
    if (look != 'whole') _load('$look/rooms'),
    for (final one in {...people}) ...[
      _load('$look/${one.cast}'),
      if (one.cloth != usual(one.cast).$1) _load('$look/${one.cast}.cloth'),
      if (one.accent != usual(one.cast).$2) _load('$look/${one.cast}.accent'),
    ],
  ]);

  Map<String, Cut> _cutsOf(String name) => _cuts[name] ??= {
    for (final MapEntry(:key, :value) in mapOf(mapOf(_told['sheets'])[name]).entries)
      if ([for (final n in listOf(value)) (n as num).toDouble()] case [
        final x,
        final y,
        final w,
        final h,
        final footX,
        final footY,
      ])
        key: Cut(ui.Rect.fromLTWH(x, y, w, h), ui.Offset(footX, footY)),
  };

  /// Null until it was brought.
  Sheet? rooms(String look) => switch (_images['$look/rooms']) {
    final image? => Sheet(image, _cutsOf('$look/rooms')),
    null => null,
  };

  Dressed? person(String look, Wearing one) {
    final name = '$look/${one.cast}';
    final image = _images[name];
    if (image == null) return null;
    final (cloth, accent) = usual(one.cast);
    (ui.Image, ui.Color)? over(
      String part,
      String worn,
      String usual,
      ui.Color Function(String) tone,
    ) => worn == usual
        ? null
        : switch (_images['$name.$part']) {
            final image? => (image, tone(worn)),
            null => null,
          };
    return Dressed(
      Sheet(image, _cutsOf(name)),
      over('cloth', one.cloth, cloth, this.cloth),
      over('accent', one.accent, accent, this.accent),
    );
  }

  /// Where the shade of a shape lies in its picture, and the floor it covers, in the measure of the piece.
  (ui.Rect, ui.Rect)? shadeOf(String shape) {
    final row = mapOrNull(mapOf(_shades['pieces'])[shape]);
    if (row == null) return null;
    final across = _shades['across'] as int;
    final cell = row['cell'] as int;
    final size = shade.width / across;
    final [x1, z1, x2, z2] = [for (final n in listOf(row['ground'])) (n as num).toDouble()];
    return (
      ui.Rect.fromLTWH((cell % across) * size, (cell ~/ across) * size, size, size).deflate(1),
      ui.Rect.fromLTRB(x1, z1, x2, z2),
    );
  }
}
