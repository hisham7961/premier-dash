/// Follows one office while somebody looks at it: the whole picture first, then what is another every few
/// seconds, as often as the server says. It asks nothing while the page is covered or the app is away.
library;

import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart';

import '../core/api_client.dart' show ApiException;
import '../data/workforce/office_repository.dart';
import '../models/office/picture.dart';
import '../models/papers.dart' show Json, rowsOf;

class OfficeWatch extends ChangeNotifier {
  OfficeWatch(this._office, this._whose);

  final OfficeRepository _office;

  /// The office whose answers are waited for. Another one's are nobody's.
  final int? _whose;

  static const _slowest = Duration(seconds: 60);

  OfficePicture? picture;

  /// What was asked for last did not come, so the picture may have moved on.
  bool isOld = false;

  /// Nothing is shown any more and the page has to ask from the beginning, which says why.
  bool isClosed = false;

  /// Who brings something to whom. Each is told once.
  final ValueNotifier<Json?> errand = ValueNotifier(null);

  Timer? _timer;
  int _failures = 0;
  bool _isAsking = false;
  bool _isLookedAt = true;
  bool _isGone = false;

  /// The whole picture. A failure is the caller's to show.
  Future<OfficePicture> begin() async {
    final answer = await _office.now();
    if (_whose != null && answer['office_id'] != _whose) throw StateError('of another office');
    final now = OfficePicture(answer);
    if (_isGone) return now;
    _stands(now);
    return now;
  }

  void _stands(OfficePicture now) {
    picture = now;
    _failures = 0;
    isOld = false;
    isClosed = false;
    notifyListeners();
    _later();
  }

  void _later() {
    _timer?.cancel();
    final now = picture;
    if (_isGone || !_isLookedAt || now == null) return;
    final pause = math.max(2, now.pollAfter) * math.pow(2, math.min(_failures, 6));
    _timer = Timer(
      Duration(seconds: math.min(pause.toInt(), _slowest.inSeconds)),
      () => again().ignore(),
    );
  }

  /// Whether somebody looks. Whoever comes back is told at once what happened meanwhile.
  void look({required bool isOn}) {
    if (_isLookedAt == isOn || _isGone) return;
    _isLookedAt = isOn;
    _timer?.cancel();
    if (isOn) again().ignore();
  }

  Future<void> again() async {
    final before = picture;
    if (_isGone || _isAsking || !_isLookedAt || before == null) return;
    _isAsking = true;
    try {
      final change = await _office.after(before.seq, before.known);
      if (_isGone || picture?.known != before.known) return;
      if (_whose != null && change['office_id'] != _whose) return;
      if (change['resync'] == true) {
        await begin();
        return;
      }
      _stands(before.followedBy(change));
      if (_isLookedAt) {
        for (final one in rowsOf(change['errands'])) {
          errand.value = one;
        }
      }
    } on ApiException catch (cause) {
      if (_isGone) return;
      if (const [403, 404, 409].contains(cause.status)) {
        // The office is not the reader's any more, or was turned off.
        picture = null;
        isClosed = true;
        _timer?.cancel();
        notifyListeners();
        return;
      }
      _missed();
    } catch (_) {
      if (!_isGone) _missed();
    } finally {
      _isAsking = false;
      _later();
    }
  }

  void _missed() {
    _failures++;
    isOld = true;
    notifyListeners();
  }

  @override
  void dispose() {
    _isGone = true;
    _timer?.cancel();
    errand.dispose();
    super.dispose();
  }
}
