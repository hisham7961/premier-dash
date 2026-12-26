/// A page of the workforce center on answers of a test: `openLegalScreen` with what the center asks before
/// any page of it stands there.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

const _company = {
  'id': 21,
  'kind': 'company',
  'name': 'First Trading',
  'name_ar': 'الأولى للتجارة',
  'state': 'on',
  'state_reason': null,
  'state_at': null,
  'why': null,
  'may': ['enter'],
};

/// `GET /workforce/center/offices`. The offices of two companies, unless a test says which.
Map<String, dynamic> workforceOffices({
  bool isOn = true,
  List<String> may = const [],
  List<Map<String, dynamic>> offices = const [
    {},
    {'id': 22, 'name': 'Second Retail', 'name_ar': 'الثانية للتجزئة'},
  ],
}) => {
  'data': {
    'on': isOn,
    'may': may,
    'offices': [
      for (final (index, office) in offices.indexed)
        {
          ..._company,
          'companies': [
            {
              'id': index + 1,
              'name': office['name'] ?? _company['name'],
              'name_ar': office['name_ar'] ?? _company['name_ar'],
            },
          ],
          ...office,
        },
    ],
  },
};

/// The office of a group, over the two companies.
const groupOffice = {
  'id': 30,
  'kind': 'group',
  'name': 'Premier Group',
  'name_ar': 'مجموعة بريمير',
  'companies': [
    {'id': 1, 'name': 'First Trading', 'name_ar': 'الأولى للتجارة'},
    {'id': 2, 'name': 'Second Retail', 'name_ar': 'الثانية للتجزئة'},
  ],
};

/// Opens [page] for a reader whose pages are [pages], by id: `open` or `off`.
Future<LegalScreen> openWorkforce(
  WidgetTester tester, {
  required Widget Function(AuthController auth, FiltersController filters) page,
  Map<String, String> pages = const {'workforce.settings': 'open'},
  Map<String, Object> answers = const {},
  Object? offices,
  List<String> permissions = const ['workforce.view'],
  String locale = 'en',
  Size size = const Size(390, 3000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
  Object? otherwise,
}) => openLegalScreen(
  tester,
  LegalModule.overview,
  answers: {
    '/auth/me': {
      'data': {
        ...signedIn(locale: locale, permissions: permissions)['data'] as Map<String, dynamic>,
        'pages': {
          for (final MapEntry(:key, :value) in pages.entries) key: {'state': value},
        },
      },
    },
    '/workforce/center/offices': offices ?? workforceOffices(),
    // What was written about something stands on its page, and here nobody has written.
    '/workforce/offices/21/messages': {
      'data': <Object>[],
      'meta': {'total': 0, 'page': 1, 'pages': 1, 'inbox': 0, 'unread': 0, 'may': <Object>[]},
    },
    // What was said of a result stands under it, and here nobody has said any.
    '/workforce/offices/21/academy/feedback': {
      'data': <Object>[],
      'meta': {'total': 0, 'current_page': 1, 'per_page': 50, 'last_page': 1},
    },
    ...answers,
  },
  otherwise: otherwise,
  page: page,
  permissions: permissions,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

extension WorkforceActs on LegalScreen {
  /// Opens one of the acts behind the word beside the first.
  Future<void> act(String label) async {
    await tap(_moreActs);
    await tap(label);
  }

  /// Opens what may be done about the first row that has any acts.
  Future<void> actOnRow(String label) async {
    await tester.tap(find.byTooltip(_moreActs).first);
    await settle();
    await tap(label);
  }

  /// Whether the last button with these words can be pressed.
  bool isShut(String label) {
    final button = find.ancestor(of: find.text(label), matching: find.byType(FilledButton)).last;

    return (button.evaluate().single.widget as FilledButton).onPressed == null;
  }
}

const _moreActs = 'Actions';
