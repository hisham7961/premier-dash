/// What the pages of costs, quality and governance are tested with: the answers the web's tests are given, as
/// `tools/v6/phone_answers.mjs` wrote them down, so that both clients read the same shapes.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';

import 'legal_screen.dart';
import 'workforce_screen.dart';

const office = '/workforce/offices/21';

/// The answers of `cost`, `quality` or `gov` by their addresses, each a copy of its own.
Map<String, Object> kept(String piece) =>
    (jsonDecode(File('../tools/screens/fixtures/workforce-$piece.json').readAsStringSync()) as Map)
        .cast<String, Object>();

/// The `data` of an answer, with some of it changed.
Map<String, Object> withData(Object? answer, Map<String, Object?> over) => {
  ...(answer! as Map).cast<String, Object>(),
  'data': {...((answer as Map)['data'] as Map).cast<String, Object?>(), ...over},
};

/// Every page this app has of the pieces, all of them open.
final everyPage = <String, String>{
  for (final page in [
    'tower',
    'tower.count',
    'day',
    'schedules',
    'schedules.item',
    'health',
    'office',
    'rooms',
    'rooms.versions',
    'employee.look',
    'look',
    'costs',
    'costs.budgets',
    'costs.lines',
    'costs.load',
    'quality',
    'quality.item',
    'quality.reviews',
    'quality.rules',
    'performance',
    'performance.item',
    'performance.advice',
    'models',
    'approvals',
    'approvals.one',
    'governance',
    'emergency',
    'trail',
    'employees',
    'employee',
    'organisation',
    'settings',
    'mine',
    'work',
    'work.item',
    'results',
    'results.item',
    'ask',
    'projects',
    'projects.item',
    'people',
    'person',
    'messages',
    'messages.one',
    'meetings',
    'meetings.one',
    'assistant',
    'academy',
    'academyEmployee',
    'trial',
    'materials',
    'material',
    'exercises',
    'feedback',
    'lessons',
    'lesson',
  ])
    'workforce.$page': 'open',
};

typedef Opens = Widget Function(AuthController auth, FiltersController filters);

/// Holds each of [pages] in both languages, light and dark, narrow and in large text: nothing runs past the
/// window, no key and no `null` is read, no figure is torn apart, and Arabic is said in Arabic but for
/// [latin].
void standsEverywhere(
  Map<String, Opens> pages,
  Map<String, Object> Function() answers, {
  List<String> permissions = const ['workforce.view', 'workforce.view_costs'],
  RegExp? latin,
}) {
  for (final MapEntry(key: name, value: page) in pages.entries) {
    testWidgets('the page of $name stands in both languages, light and dark, narrow and large', (
      tester,
    ) async {
      for (final (locale, size, textScale, brightness) in const [
        ('en', Size(390, 5000), 1.0, Brightness.light),
        ('ar', Size(320, 9000), 2.0, Brightness.dark),
        ('ar', Size(1100, 4200), 1.0, Brightness.light),
      ]) {
        final screen = await openWorkforce(
          tester,
          page: page,
          pages: everyPage,
          answers: answers(),
          permissions: permissions,
          locale: locale,
          size: size,
          textScale: textScale,
          brightness: brightness,
        );
        expect(tester.takeException(), isNull, reason: '$locale $size');
        expect(screen.lines.where((line) => line.contains('workforce.')), isEmpty);
        expect(screen.lines.where((line) => line.contains('null')), isEmpty);
        expect(screen.driftingFigures(), isEmpty, reason: locale);
        if (locale == 'ar') {
          expect(
            screen.lines
                .map((line) => latin == null ? line : line.replaceAll(latin, ''))
                .where((line) => RegExp('[A-Za-z]{2}').hasMatch(line.replaceAll('USD', ''))),
            isEmpty,
            reason: 'said in Arabic',
          );
        }
      }
    });
  }
}

/// The bodies that were sent to [path] by [method], in order.
List<Object?> sentTo(LegalScreen screen, String method, String path) => [
  for (final one in screen.asked)
    if (one.method == method && one.path == path) one.body,
];
