import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/workforce/shell/settings_screen.dart';

import 'legal_screen.dart';
import 'workforce_screen.dart';

const _all = ['workforce.administer', 'workforce.view_group', 'reports.view_combined'];

void main() {
  /// The settings on a server that keeps what it was told.
  Future<LegalScreen> open(
    WidgetTester tester, {
    bool isOn = true,
    List<String> may = const ['turn'],
    List<Map<String, dynamic>> offices = const [{}],
    Map<String, Object> answers = const {},
    List<String> permissions = _all,
    String locale = 'en',
    double textScale = 1,
    Size size = const Size(390, 3000),
    Brightness brightness = Brightness.light,
  }) => openWorkforce(
    tester,
    page: (auth, filters) => OfficeSettingsScreen(auth: auth, filters: filters),
    offices: workforceOffices(isOn: isOn, may: may, offices: offices),
    permissions: permissions,
    answers: answers,
    locale: locale,
    textScale: textScale,
    size: size,
    brightness: brightness,
  );

  Object? sent(LegalScreen screen, String method) =>
      screen.asked.singleWhere((one) => one.method == method).body;

  testWidgets('are read while the center is off, and turn it on', (tester) async {
    final screen = await open(
      tester,
      isOn: false,
      offices: const [
        {
          'may': ['turn'],
          'state': 'off',
          'why': 'off',
        },
      ],
      answers: {
        'PUT /workforce/center/switch': const {'data': <String, Object>{}},
      },
    );
    expect(screen.says('An office can be turned on once the center is.'), isTrue);
    expect(screen.asked.where((one) => one.path == '/auth/me'), isEmpty);

    await screen.tap('Turn on');
    expect(screen.says('Turn the center on?'), isTrue);
    await screen.tap('Turn on');
    expect(sent(screen, 'PUT'), {'on': true});
    expect(screen.says('Turned on.'), isTrue);
    // Which pages somebody has follows from it.
    expect(screen.asked.where((one) => one.path == '/auth/me'), isNotEmpty);
  });

  testWidgets('pause and stop an office only with a reason', (tester) async {
    for (final (act, state) in const [('Pause', 'paused'), ('Stop', 'stopped')]) {
      final screen = await open(
        tester,
        may: const [],
        offices: const [
          {
            'may': ['stop'],
          },
        ],
        answers: {
          'PUT /workforce/offices/21/state': const {'data': <String, Object>{}},
        },
      );
      await screen.actOnRow(act);
      expect(screen.says('$act the office First Trading?'), isTrue);

      await screen.tap(act);
      expect(screen.asked.where((one) => one.method == 'PUT'), isEmpty);
      await screen.enter('Reason', 'Stocktaking');
      await screen.tap(act);
      expect(sent(screen, 'PUT'), {'state': state, 'reason': 'Stocktaking'});
    }
  });

  testWidgets('lift a stop with a reason and say why it was', (tester) async {
    final screen = await open(
      tester,
      may: const [],
      offices: const [
        {
          'state': 'stopped',
          'state_reason': 'A wrong price list',
          'state_at': '2026-12-24T08:00:00+00:00',
          'may': ['lift'],
        },
      ],
      answers: {
        'PUT /workforce/offices/21/state': const {'data': <String, Object>{}},
      },
    );
    expect(screen.says('A wrong price list'), isTrue);

    // What a stopped office waits for stands on it.
    await screen.tap('Let it go on');
    await screen.tap('Let it go on');
    expect(screen.asked.where((one) => one.method == 'PUT'), isEmpty);
    await screen.enter('Reason', 'Corrected');
    await screen.tap('Let it go on');
    expect(sent(screen, 'PUT'), {'state': 'on', 'reason': 'Corrected'});
  });

  testWidgets('open an office for a company, and one for a group in both languages', (
    tester,
  ) async {
    final screen = await open(
      tester,
      offices: const [
        {
          'id': null,
          'state': 'none',
          'may': ['open'],
        },
        {'id': 22, 'name': 'Second Retail', 'name_ar': 'الثانية للتجزئة'},
      ],
      answers: {
        'POST /workforce/center/offices': const {'data': <String, Object>{}},
      },
    );

    await tester.tap(find.byTooltip('Open an office'));
    await tester.pumpAndSettle();
    expect(screen.says('Open an office for First Trading?'), isTrue);
    await screen.tap('Open an office');
    expect(sent(screen, 'POST'), {
      'legal_entities': [1],
    });
    expect(screen.says('Open an office of a group'), isTrue);
  });

  testWidgets('offer nothing to whoever may only read them', (tester) async {
    final screen = await open(tester, may: const [], permissions: const ['workforce.view']);

    for (final act in const ['Turn off', 'Pause', 'Stop', 'Actions', 'Open an office of a group']) {
      expect(screen.says(act), isFalse, reason: act);
    }
    expect(find.byTooltip('Actions'), findsNothing);
  });

  testWidgets('say why something was refused, and leave what was written', (tester) async {
    final screen = await open(
      tester,
      answers: {
        'PUT /workforce/center/switch': (Asked _) async => (
          403,
          {'code': 'forbidden', 'message': 'This is not yours to do.', 'message_ar': 'ليس لك'},
        ),
      },
    );

    await screen.tap('Turn off');
    await screen.enter('Reason', 'Holidays');
    await screen.tap('Turn off');
    expect(screen.says('Turned off.'), isFalse);
    expect(find.text('Holidays'), findsOneWidget);
  });

  testWidgets('stand in Arabic, dark and in large text', (tester) async {
    final screen = await open(
      tester,
      locale: 'ar',
      textScale: 2,
      brightness: Brightness.dark,
      size: const Size(320, 5000),
      offices: const [
        {...groupOffice, 'state': 'paused', 'state_reason': 'جرد'},
        {
          'id': null,
          'state': 'none',
          'may': ['open'],
        },
      ],
    );

    expect(tester.takeException(), isNull);
    expect(screen.lines.where((line) => RegExp('[A-Za-z]{2}').hasMatch(line)), isEmpty);
    expect(screen.driftingFigures(), isEmpty);
  });
}
