/// A page of the connectivity center on answers of a test: `openLegalScreen` with what the center asks before any
/// page of it stands there.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

/// What the nine areas are called, as the server sends it: `TheCenterAnswersTest` keeps the file.
final areasAsSent = [
  for (final one in jsonDecode(
    File('../backend/tests/Fixtures/enterprise/areas.json').readAsStringSync(),
  ) as List)
    one as Map<String, dynamic>,
];

/// `GET /enterprise/center`: two companies and nine areas in which nothing is yet, unless a test says otherwise.
Map<String, dynamic> enterpriseCenterAnswer({
  bool on = true,
  List<String> may = const [],
  List<Map<String, dynamic>> companies = const [
    {},
    {'name': 'Second Retail', 'name_ar': 'الثانية للتجزئة'},
  ],
  Map<String, Map<String, dynamic>> areas = const {},
}) => {
  'data': {
    'on': on,
    'since': on ? '2026-12-20T08:00:00+00:00' : null,
    'by': null,
    'reason': null,
    'may': may,
    'companies': [
      for (final (index, company) in companies.indexed)
        {
          'id': index + 1,
          'name': 'First Trading',
          'name_ar': 'الأولى للتجارة',
          'books': <int>[],
          'on': on,
          'state': on ? 'on' : 'off',
          'sources': on ? 0 : null,
          'sources_active': on ? company['sources'] ?? 0 : null,
          'may': may,
          ...company,
        },
    ],
    'areas': [
      for (final one in areasAsSent)
        {...one, 'state': 'empty', 'needs': null, 'views': <Object>[], ...?areas[one['key']]},
    ],
    'leads_to': <String>[],
  },
};

/// Every page of the center open, and nothing else.
final allOfTheCenter = {
  'enterprise.settings': 'open',
  for (final page in enterprisePages) page.page: 'open',
};

Future<LegalScreen> openEnterprise(
  WidgetTester tester, {
  required Widget Function(AuthController auth, FiltersController filters) page,
  Map<String, String>? pages,
  Map<String, Object> answers = const {},
  Map<String, dynamic>? center,
  List<String> permissions = const ['enterprise.view', 'reports.view_combined'],
  String locale = 'en',
  Size size = const Size(390, 3200),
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
          for (final MapEntry(:key, :value) in (pages ?? allOfTheCenter).entries)
            key: {'state': value},
        },
      },
    },
    '/enterprise/center': center ?? enterpriseCenterAnswer(),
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
