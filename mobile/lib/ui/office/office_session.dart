/// One reader in one office: what they see of it, where in it they are, and whom they have chosen. The picture,
/// the plan, the lists and the full screen are all drawn out of this.
library;

import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/scheduler.dart';

import '../../data/workforce/office_repository.dart';
import '../../models/office/picture.dart';
import '../../models/office/plan.dart';
import '../../models/papers.dart' show Json;
import '../../state/office_watch.dart';
import '../../state/workforce_view.dart';
import 'office_kit.dart';
import 'office_life.dart';

class OfficeSession extends ChangeNotifier {
  OfficeSession(this.repository, this.view, int? office, this._vsync, {this._at})
    : watch = OfficeWatch(repository, office) {
    watch
      ..addListener(_onPicture)
      ..errand.addListener(_onErrand);
    view.addListener(_onView);
  }

  final OfficeRepository repository;
  final WorkforceView view;
  final OfficeWatch watch;
  final TickerProvider _vsync;

  static const outside = 'house';
  static const houses = 'houses';
  static const _stay = Duration(seconds: 7);

  OfficeKit? _kit;
  HousePlan? house;
  OfficeLife? life;

  /// The picture the house was built of, or the last one of the same house.
  OfficePicture? _built;

  /// The pictures could not be read: the plan stands in their place and says so.
  bool isWithoutPictures = false;

  /// The plan is chosen rather than the picture.
  bool _asPlan = false;
  bool get isPlan => _asPlan || isWithoutPictures;
  bool showsNames = false;
  bool isFull = false;

  /// The key of the count whose list is open.
  OfficeStanding? counted;

  OfficePicture? get picture => watch.picture;
  OfficeKit? get kit => _kit;
  String? get picked => view.picked;

  Figure? get figure => picture?.figure(picked);
  Json? get room => figure == null ? picture?.rooms[picked] : null;

  /// Whoever the page is narrowed to.
  List<Figure> get figures => among(
    picture?.figures ?? const [],
    department: view.chosen(WorkforceFilter.department)?.value,
    role: view.chosen(WorkforceFilter.role)?.value,
  );
  bool get isNarrowed =>
      view.chosen(WorkforceFilter.department) != null || view.chosen(WorkforceFilter.role) != null;
  Set<String>? get onlyPeople => isNarrowed ? {for (final one in figures) '${one['id']}'} : null;
  Set<String>? get onlyRooms => isNarrowed ? {for (final one in figures) ?roomOf(one)} : null;

  // ── Where ────────────────────────────────────────────────────────────────

  String? _at;
  String? _before;
  bool get showsHouses => _at == houses;
  set showsHouses(bool so) {
    if (so == showsHouses) return;
    if (so) _before = _at;
    _at = so ? houses : _before;
    _tell();
  }

  /// The floor one is on, or null before the house. Without a choice it is that of whoever was chosen, and the
  /// house from the street where it has more floors than one.
  String? get floor {
    final floors = house?.floors ?? const <FloorPlan>[];
    final at = showsHouses ? _before : _at;
    if (floors.any((one) => one.id == at)) return at;
    if (floors.length == 1) return floors.single.id;
    if (at == outside) return null;
    return _floorOf(picked);
  }

  String? _floorOf(String? id) => switch (picture?.figure(id)) {
    final figure? => picture!.floorOf(figure),
    null => picture?.rooms[id]?['floor'] as String?,
  };

  void go(String? floor) {
    stopRound();
    _at = floor ?? outside;
    _tell();
  }

  // ── Whom ─────────────────────────────────────────────────────────────────

  /// Told whoever was chosen, so that the picture goes there.
  final ValueNotifier<String?> gone = ValueNotifier(null);

  /// Whoever is chosen a second time is let go again.
  void choose(String? id) {
    stopRound();
    _choose(id == picked ? null : id);
  }

  void _choose(String? id) {
    if (id != null) {
      counted = null;
      final floor = _floorOf(id);
      if (floor != null && floor != this.floor) _at = floor;
    }
    view.pick(id);
    _tell();
    gone.value = null;
    gone.value = id;
  }

  void open(OfficeStanding? standing) {
    counted = counted == standing ? null : standing;
    if (counted != null) view.pick(null);
    _tell();
  }

  void close() {
    counted = null;
    stopRound();
    view.pick(null);
    _tell();
  }

  void change({bool? names, bool? plan, bool? full}) {
    showsNames = names ?? showsNames;
    _asPlan = plan ?? _asPlan;
    isFull = full ?? isFull;
    _tell();
  }

  // ── A walk through the work ──────────────────────────────────────────────

  Timer? _round;
  bool get isOnRound => _round != null;

  /// From one who is at work to the next, a few seconds at each, until the last or until somebody touches it.
  void startRound() {
    final all = picture?.round ?? const [];
    if (all.isEmpty) return;
    var n = 0;
    _choose(all.first);
    _round = Timer.periodic(_stay, (_) {
      n++;
      if (n < all.length) {
        _choose(all[n]);
      } else {
        stopRound();
        _tell();
      }
    });
    _tell();
  }

  void stopRound() {
    _round?.cancel();
    _round = null;
  }

  // ── What the server says ─────────────────────────────────────────────────

  Furniture? _furniture;

  /// The whole of it for the first time. A refusal is the caller's to show.
  Future<OfficePicture> begin() async {
    _furniture = await OfficeKit.kinds();
    return watch.begin();
  }

  void _onPicture() {
    final now = picture;
    if (now == null) {
      stopRound();
    } else {
      final layout = now.layout;
      if (layout != null) {
        // Another house alone is built anew: who walks in this one, and how near one looks, outlast every answer.
        final isAnother = !(_built?.isOfOneHouseWith(now) ?? false);
        _built = now;
        if (isAnother) {
          house = HousePlan(layout, _furniture!);
          _settleIn();
        }
      }
      life?.show(now);
      _step();
      if (picked != null && figure == null && room == null) view.pick(null);
    }
    _tell();
  }

  /// The house is another, or its pictures have just been read.
  void _settleIn() {
    final (kit, house) = (_kit, this.house);
    if (kit == null || house == null) return;
    final before = life;
    life = OfficeLife(house, kit, _vsync)..moves = _moves;
    if (picture case final now?) life!.show(now);
    if (before != null) SchedulerBinding.instance.addPostFrameCallback((_) => before.dispose());
  }

  Future<void> bringPictures() async {
    try {
      _kit = await OfficeKit.shared();
      if (_isGone) return;
      isWithoutPictures = false;
      _settleIn();
      _step();
    } catch (_) {
      if (_isGone) return;
      isWithoutPictures = true;
    }
    _tell();
  }

  bool _moves = true;

  /// Whether people may be seen walking: somebody looks, and wants to see things move.
  void look({required bool isOn, required bool moves}) {
    _moves = isOn && moves;
    life?.moves = _moves;
    if (!_moves) life?.settle();
    if (!isOn) stopRound();
    watch.look(isOn: isOn);
  }

  void _onErrand() {
    if (watch.errand.value case final one? when !isPlan) life?.bring(one);
  }

  void _step() => life?.choose(picked, onlyPeople);

  void _onView() => _tell();

  bool _isGone = false;
  void _tell() {
    if (_isGone) return;
    _step();
    notifyListeners();
  }

  @override
  void dispose() {
    _isGone = true;
    stopRound();
    view.removeListener(_onView);
    watch.dispose();
    life?.dispose();
    gone.dispose();
    super.dispose();
  }
}
