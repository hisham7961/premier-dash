/// Dark until somebody chooses; light, dark or as the device is from then on.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  Future<Brightness Function()> drawn(WidgetTester tester, SettingsController settings) async {
    late Brightness now;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await tester.pumpWidget(
      ListenableBuilder(
        listenable: settings,
        builder: (context, _) => MaterialApp(
          theme: ThemeData.light(),
          darkTheme: ThemeData.dark(),
          themeMode: settings.themeMode,
          home: Builder(
            builder: (context) {
              now = Theme.of(context).brightness;

              return const SizedBox();
            },
          ),
        ),
      ),
    );

    return () => now;
  }

  testWidgets('who chose nothing sees the app dark, whatever the device does', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final settings = SettingsController();
    await settings.load();
    final now = await drawn(tester, settings);
    for (final its in [Brightness.dark, Brightness.light]) {
      tester.platformDispatcher.platformBrightnessTestValue = its;
      await tester.pumpAndSettle();
      expect(now(), Brightness.dark);
    }
  });

  testWidgets('who chose the device sees the app go dark with it, and back', (tester) async {
    SharedPreferences.setMockInitialValues({});
    await SettingsController().setThemeMode(ThemeMode.system);
    final settings = SettingsController();
    await settings.load();
    expect(settings.themeMode, ThemeMode.system);
    final now = await drawn(tester, settings);
    for (final its in [Brightness.dark, Brightness.light]) {
      tester.platformDispatcher.platformBrightnessTestValue = its;
      await tester.pumpAndSettle();
      expect(now(), its);
    }
  });

  testWidgets('a theme somebody chose stays whatever the device does, and is remembered', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    final settings = SettingsController();
    await settings.load();
    final now = await drawn(tester, settings);
    await settings.setThemeMode(ThemeMode.light);
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    await tester.pumpAndSettle();
    expect(now(), Brightness.light);

    final later = SettingsController();
    await later.load();
    expect(later.themeMode, ThemeMode.light);
  });
}
