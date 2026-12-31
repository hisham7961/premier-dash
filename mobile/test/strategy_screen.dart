/// A page of the strategic center on answers of a test: `openLegalScreen` with what the center asks before
/// any page of it stands there.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/segments.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

/// `GET /strategy/center/companies`. Two companies, unless a test says which.
Map<String, dynamic> strategyCompanies({
  bool isOn = true,
  List<Map<String, dynamic>> companies = const [
    {},
    {'name': 'Second Retail', 'name_ar': 'الثانية للتجزئة'},
  ],
}) => {
  'data': {
    'is_on': isOn,
    'companies': [
      for (final (index, company) in companies.indexed)
        {
          'id': index + 1,
          'name': 'First Trading',
          'name_ar': 'الأولى للتجارة',
          'kind': 'registered',
          'closed': null,
          'is_on': true,
          'books': <int>[],
          ...company,
        },
    ],
  },
};

/// How many stand beside one another: the name of each is in sight over the cards, the first of them chosen.
int besideOneAnother(WidgetTester tester) {
  final names = tester.widget<Segments<int>>(find.byType(Segments<int>).first);
  expect(names.chosen, 0);

  return names.choices.length;
}

/// What the server answered when the pictures were taken: `centerAnswer('facts-one')`. A test that needs
/// another state changes what it is about and leaves the shape as it is.
Map<String, dynamic> centerAnswer(String name) =>
    jsonDecode(File('../tools/screens/fixtures/strategy/$name.json').readAsStringSync())
        as Map<String, dynamic>;

/// Opens [page] for a reader whose pages are [pages], by id: `open` or `off`.
Future<LegalScreen> openStrategy(
  WidgetTester tester, {
  required Widget Function(AuthController auth, FiltersController filters) page,
  Map<String, String> pages = const {'strategy.settings': 'open'},
  Map<String, Object> answers = const {},
  Map<String, dynamic>? companies,
  List<String> permissions = const ['strategy.view'],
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
    '/strategy/center/companies': companies ?? strategyCompanies(),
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
