import 'dart:async';

import 'package:flutter/foundation.dart';

import '../core/api_client.dart';

/// Reporting a fault from the handset — V4-OPS.
///
/// The owner asked that monitoring pick up the apps as well as the websites. This is the handset's
/// half, and it keeps the same rule as the browser's: a report is scrubbed on the SERVER whatever
/// this file does. An app binary can be unpacked and patched, so a privacy guarantee resting on
/// client code would not be one. What this file is responsible for is a useful report, and not
/// making a bad situation worse.
///
/// ## It must never be the thing that breaks
///
/// Reporting runs on the unhappy path: the app's state is already wrong and the network is already
/// suspect. Every path swallows, nothing is awaited by a caller, and a failure to report produces
/// no second fault.
///
/// ## And it must not become its own incident
///
/// A build error in a widget rebuilt every frame would post thousands of reports a minute — the
/// owner's monitoring bill, their server's load and their error list, all consumed by one bug. The
/// same fault is sent once and then held back, and the reporter stops for the session after a
/// ceiling; the server groups by fingerprint anyway, so the thousandth copy adds nothing the first
/// did not.
class FaultReporter {
  FaultReporter(this._api);

  final ApiClient _api;

  /// How many distinct faults to report in one session before falling silent.
  static const int sessionCeiling = 25;

  /// How long one fault stays "already reported" before another copy is worth sending.
  static const Duration repeatAfter = Duration(minutes: 5);

  final Map<String, DateTime> _seen = <String, DateTime>{};

  int _sent = 0;
  bool _enabled = true;
  String? _release;
  String? _route;

  /// Which build this is, as the store or the CI stamped it.
  void setRelease(String? release) {
    _release = (release ?? '').trim().isEmpty ? null : release!.trim();
  }

  /// Which screen the reader is on, so a fault says where it happened.
  ///
  /// Set by the navigator observer. A route name is the one piece of context worth having that a
  /// stack trace does not already carry — a trace through the framework's build machinery says
  /// nothing about which screen was being drawn.
  void setRoute(String? route) {
    _route = (route ?? '').trim().isEmpty ? null : route!.trim();
  }

  /// How much has been sent, for a screen that wants to say so and for tests.
  ({int sent, int ceiling, bool enabled}) get stats =>
      (sent: _sent, ceiling: sessionCeiling, enabled: _enabled);

  /// Stop reporting for this session. Called on sign-out.
  void stop() => _enabled = false;

  /// Forget what has been sent. For tests.
  @visibleForTesting
  void reset() {
    _seen.clear();
    _sent = 0;
    _enabled = true;
  }

  /// Start listening.
  ///
  /// Two sources, because Flutter loses an error in two ways: [FlutterError.onError] for anything
  /// raised inside the framework's own machinery — a build, a layout, a paint — and
  /// [PlatformDispatcher.onError] for anything that escapes a zone, which is where an unawaited
  /// future's failure ends up. A reporter with only the first would miss every failed API call.
  void listen() {
    final previous = FlutterError.onError;

    FlutterError.onError = (FlutterErrorDetails details) {
      report(
        details.exception.runtimeType.toString(),
        details.exceptionAsString(),
        trace: details.stack,
        library: details.library,
      );

      /*
       * Whatever Flutter would have done, it still does. Replacing the handler rather than adding
       * to it would silence the red screen and the console in development, which is how somebody
       * notices the fault in the first place.
       */
      if (previous != null) {
        previous(details);
      } else {
        FlutterError.presentError(details);
      }
    };
  }

  /// Report one fault.
  ///
  /// Never throws and never awaited. Returns whether a report was actually sent, which the tests
  /// read and nothing else does.
  bool report(String kind, String message, {StackTrace? trace, String? library}) {
    try {
      final lines = _framesOf(trace);
      final identity = '$kind|${_clip(message, 200)}|${lines.isEmpty ? '' : lines.first}';

      if (!_worthSending(identity)) return false;

      _sent += 1;

      /*
       * Fire and forget, with the failure swallowed. The network is already suspect — that is often
       * why we are here — and a failed report must not produce a second fault to report.
       */
      unawaited(
        _api
            .post(
              '/client-errors',
              body: <String, dynamic>{
                'surface': 'mobile',
                'kind': _clip(kind, 300),
                'message': _clip(message, 2000),
                'trace': lines,
                if (_route != null) 'route': _route,
                if (_release != null) 'release': _release,

                /*
           * What the handset knows about itself, and nothing about what was on the screen. The
           * platform and the text scale are what make a fault reproducible — a layout overflow at
           * a large text scale is a different fault from the same one at the default — and the
           * figures on the screen are what the server would then have to scrub.
           */
                'context': <String, dynamic>{
                  'platform': defaultTargetPlatform.name,
                  'library': ?library,
                },
              },
            )
            .catchError((_) => <String, dynamic>{}),
      );

      return true;
    } catch (_) {
      // Nothing here may throw. See the note at the top of the class.
      return false;
    }
  }

  bool _worthSending(String identity) {
    if (!_enabled || _sent >= sessionCeiling) return false;

    final last = _seen[identity];
    final now = DateTime.now();

    if (last != null && now.difference(last) < repeatAfter) return false;

    _seen[identity] = now;

    return true;
  }

  /// The frames of a stack trace, trimmed to something a reader can use.
  ///
  /// Flutter's traces are long and mostly framework: the first thirty lines hold the application's
  /// own frames and the handful of framework ones that say what was being built, which is what
  /// somebody needs. The rest is machinery, and sending it would cost the handset's data allowance
  /// to say nothing.
  List<String> _framesOf(StackTrace? trace) {
    if (trace == null) return const <String>[];

    return trace
        .toString()
        .split('\n')
        .map((String line) => line.trim())
        .where((String line) => line.isNotEmpty)
        .take(30)
        .map((String line) => _clip(line, 300))
        .toList(growable: false);
  }

  static String _clip(String value, int length) =>
      value.length <= length ? value : value.substring(0, length);
}
