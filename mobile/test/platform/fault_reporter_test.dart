import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/platform/fault_reporter.dart';

/// The reporter runs on the unhappy path, which is the one place where new work is most likely to
/// make things worse. These cases hold the three properties that keep it safe: it never throws, it
/// never floods, and it sends nothing about what was on the screen.
class _RecordingApi extends ApiClient {
  _RecordingApi() : super(baseUrl: 'https://example.test/api/v1', readToken: _noToken);

  static Future<String?> _noToken() async => null;

  final List<Map<String, dynamic>> posts = <Map<String, dynamic>>[];

  bool shouldFail = false;

  @override
  Future<Map<String, dynamic>> post(String path, {Map<String, dynamic>? body}) async {
    posts.add(<String, dynamic>{'path': path, 'body': body ?? <String, dynamic>{}});

    if (shouldFail) throw Exception('the network is gone');

    return <String, dynamic>{'accepted': true};
  }
}

void main() {
  late _RecordingApi api;
  late FaultReporter reporter;

  setUp(() {
    api = _RecordingApi();
    reporter = FaultReporter(api)
      ..setRelease('build-137')
      ..setRoute('/finance');
  });

  test('a fault is sent with what makes it reproducible and nothing from the screen', () {
    final sent = reporter.report(
      'StateError',
      'No element',
      trace: StackTrace.fromString(
        '#0 FinanceScreen.build (package:premier_dashboard/screens/finance.dart:88)',
      ),
    );

    expect(sent, isTrue);
    expect(api.posts, hasLength(1));

    final body = api.posts.first['body'] as Map<String, dynamic>;

    expect(body['surface'], 'mobile');
    expect(body['kind'], 'StateError');
    expect(body['release'], 'build-137');
    expect(body['route'], '/finance');
    expect(body['trace'], isNotEmpty);

    /*
     * The platform is what makes a fault reproducible; what was on the screen is what the server
     * would then have to scrub. A reporter that helpfully attached the current screen's figures
     * would be the leak the server's scrubbing exists to prevent.
     */
    final context = body['context'] as Map<String, dynamic>;

    expect(context['platform'], defaultTargetPlatform.name);
    expect(context.containsKey('data'), isFalse);
    expect(body.containsKey('user'), isFalse);
  });

  test('one fault that fires a thousand times is sent once', () {
    /*
     * A build error in a widget rebuilt every frame would otherwise post thousands of reports a
     * minute. The server groups by fingerprint anyway, so the thousandth copy adds nothing.
     */
    for (var i = 0; i < 1000; i++) {
      reporter.report('StateError', 'No element', trace: StackTrace.fromString('#0 build'));
    }

    expect(api.posts, hasLength(1));
  });

  test('the reporter falls silent after a session ceiling', () {
    // A screen that is going to flood floods immediately, so the ceiling is per session rather than
    // per minute: sixty a minute for an hour would still have been three and a half thousand.
    for (var i = 0; i < 200; i++) {
      reporter.report('StateError', 'fault number $i', trace: StackTrace.fromString('#0 at $i'));
    }

    expect(api.posts, hasLength(FaultReporter.sessionCeiling));
    expect(FaultReporter.sessionCeiling, lessThanOrEqualTo(50));
  });

  test('a failing report does not produce a second fault', () {
    api.shouldFail = true;

    expect(() => reporter.report('StateError', 'something'), returnsNormally);
  });

  test('reporting never throws, whatever it is handed', () {
    // This runs inside an error handler. A reporter that threw would turn one fault into two and
    // lose the first — which is the fault somebody actually needs.
    expect(() => reporter.report('', ''), returnsNormally);
    expect(() => reporter.report('X', 'y' * 10000), returnsNormally);
    expect(() => reporter.report('X', 'y', trace: StackTrace.empty), returnsNormally);
  });

  test('stopping the reporter stops it', () {
    reporter.stop();

    expect(reporter.report('StateError', 'after sign-out'), isFalse);
    expect(api.posts, isEmpty);
  });

  test('a long stack trace is trimmed rather than sent whole', () {
    /*
     * Flutter's traces are long and mostly framework machinery. The first frames hold the
     * application's own code and the handful of framework ones that say what was being built, which
     * is what somebody needs; the rest would cost the handset's data allowance to say nothing.
     */
    final long = StackTrace.fromString(
      List<String>.generate(
        400,
        (int i) => '#$i some.frame.number$i (package:x/y.dart:$i)',
      ).join('\n'),
    );

    reporter.report('StateError', 'deep', trace: long);

    final body = api.posts.first['body'] as Map<String, dynamic>;
    final trace = body['trace'] as List<String>;

    expect(trace.length, lessThanOrEqualTo(30));
    expect(trace.first, contains('number0'));
  });
}
