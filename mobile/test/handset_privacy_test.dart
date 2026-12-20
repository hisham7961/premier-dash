/// Two defects about what the handset leaves behind, and what it shows when the owner is not
/// looking at it.
///
/// FLU-08 — exports were streamed into the app's documents directory. On iOS everything
/// outside `Library/Caches` and `tmp` is copied into the owner's iCloud and iTunes backups,
/// so a workbook of a year's invoices left the device by a route nobody asked for.
///
/// FLU-09 — iOS snapshots the screen for the app switcher, and Android for the Recents
/// thumbnail. Both captures happen in native code before Dart hears about the change, so the
/// cover has to be native too.
///
/// What this file can and cannot do: the first group runs the real download path against a
/// temporary directory. The rest reads the native sources, because this container has no
/// macOS, no simulator and no emulator — a snapshot cannot be taken here, so the honest
/// check is that the code that prevents it is present and says why. The Kotlin is compiled
/// by the Android release-bundle job in CI; the Swift is compiled nowhere in this project's
/// automation, and that is recorded as a limitation rather than claimed as a build.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/downloads.dart';

void main() {
  group('a downloaded export', () {
    late Directory root;

    setUp(() => root = Directory.systemTemp.createTempSync('premier-downloads'));
    tearDown(() => root.deleteSync(recursive: true));

    test('lands in a folder of its own and goes when the session does', () async {
      final downloads = Downloads(
        ApiClient(baseUrl: 'https://fixtures.test/api/v1', readToken: () async => 'token-abc'),
        directory: () async => root,
      );

      final exports = Directory('${root.path}/exports');
      exports.createSync(recursive: true);
      File('${exports.path}/invoices.xlsx').writeAsStringSync('figures');
      File('${root.path}/keep-me.txt').writeAsStringSync('not an export');

      await downloads.clear();

      expect(exports.existsSync(), isFalse, reason: 'the exports go');
      expect(
        File('${root.path}/keep-me.txt').existsSync(),
        isTrue,
        reason: 'and nothing else the app keeps goes with them',
      );
    });

    test('is written where iOS will not back it up', () {
      final source = File('lib/data/downloads.dart').readAsStringSync();

      expect(
        source,
        contains('getApplicationCacheDirectory()'),
        reason: 'the cache directory is excluded from iOS backups',
      );
      expect(
        source,
        isNot(contains('getApplicationDocumentsDirectory()')),
        reason: 'the documents directory is copied into iCloud and iTunes backups (FLU-08)',
      );
    });
  });

  group('the app switcher', () {
    test('Android drops the Recents thumbnail without blocking screenshots', () {
      final source = File(
        'android/app/src/main/kotlin/com/premiercare/premier_dashboard/MainActivity.kt',
      ).readAsStringSync();

      expect(source, contains('setRecentsScreenshotEnabled(false)'));
      expect(
        source,
        contains('Build.VERSION_CODES.TIRAMISU'),
        reason: 'the narrower control is API 33; minSdk here is 24',
      );
      // Named in the comment, which explains the choice; never called.
      expect(
        source,
        isNot(contains('LayoutParams.FLAG_SECURE')),
        reason: 'the owner still has to be able to screenshot a figure for their accountant',
      );
      expect(source, isNot(contains('addFlags')));
    });

    test('iOS covers the window before the snapshot is taken', () {
      final source = File('ios/Runner/AppDelegate.swift').readAsStringSync();

      expect(source, contains('willResignActiveNotification'));
      expect(source, contains('didBecomeActiveNotification'));
      expect(
        source,
        contains('UIVisualEffectView'),
        reason: 'something has to be in front of the figures',
      );
      // Both halves: a cover that never comes off is a broken app, not a private one.
      expect(source, contains('removeFromSuperview()'));
    });
  });
}
