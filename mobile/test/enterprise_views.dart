/// A page told by the server, opened on the answers the server keeps in `tests/Fixtures/enterprise/blocks`.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/enterprise/area_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

/// A fresh copy, for a test to change.
Map<String, dynamic> viewTold(String fixture) =>
    jsonDecode(File('../backend/tests/Fixtures/enterprise/blocks/$fixture.json').readAsStringSync())
        as Map<String, dynamic>;

List<dynamic> partsOf(Map<String, dynamic> answer) => (answer['data'] as Map)['blocks'] as List;

Map<String, dynamic> partOf(Map<String, dynamic> answer, [int at = 0]) =>
    partsOf(answer)[at] as Map<String, dynamic>;

String wordsOf(Object? said, String locale) =>
    '${(said as Map)[locale == 'ar' ? 'text_ar' : 'text']}';

/// What an area offers: the page of the answer, or those named.
Map<String, dynamic> offeredViews(Iterable<Map<String, dynamic>> views) => {
  'data': {
    'views': [
      for (final one in views) {'fits': true, ...one},
    ],
  },
};

Map<String, dynamic> headOf(Map<String, dynamic> answer, [Map<String, dynamic> over = const {}]) =>
    {...(answer['data'] as Map)['view'] as Map<String, dynamic>, ...over};

final centerWithPages = enterpriseCenterAnswer(
  areas: {
    'commerce': {'state': 'ready'},
  },
);

const pagesPath = '/enterprise/views';
const pagePath = '$pagesPath/example.sales';

/// The shops, in which [answer] is the page `example.sales`.
Future<LegalScreen> openView(
  WidgetTester tester,
  Object answer, {
  List<Map<String, dynamic>>? views,
  Map<String, String> said = const {},
  Map<String, Object> answers = const {},
  Map<String, String>? pages,
  List<String> permissions = const ['enterprise.view', 'reports.view_combined'],
  Map<String, dynamic>? center,
  String locale = 'en',
  Size size = const Size(390, 6000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openEnterprise(
  tester,
  page: (auth, filters) => AreaScreen('commerce', auth: auth, filters: filters, said: said),
  pages: pages ?? {...allOfTheCenter, 'reports': 'open', 'exports': 'open'},
  center: center ?? centerWithPages,
  answers: {
    pagesPath: offeredViews(views ?? [headOf(viewTold('figures'))]),
    pagePath: answer,
    ...answers,
  },
  permissions: permissions,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);
