/// What the server says of the pages of a reader, worked out for a test that names only permissions.
///
/// The table is the server's own, written out by `php tools/navigation/table.php` and held to it by
/// `PageRegistryTest`. The web's `testing/pages.mjs` is the same thing there. No code of the app reads
/// it: there the answer comes with `/auth/me`.
library;

import 'dart:convert';
import 'dart:io';

import 'package:material_ui/material_ui.dart' show Locale;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart' show Json, rowsOf;

/// Every page of the server's table by its id.
final Map<String, Json> serverPages = {
  for (final page in rowsOf(
    jsonDecode(File('../backend/resources/js/testing/pages.json').readAsStringSync()),
  ))
    '${page['id']}': page,
};

/// Every permission a page asks for.
List<String> asksOf(String id) => [for (final one in listOf(serverPages[id]?['all'])) '$one'];

/// What a page asks for since, beside what it asked for then: what the server asked all along for the
/// address the page reads, and what the owner decided since. Somebody with the role of then has both.
const askedSince = <String, List<String>>{
  'nav.outlook': ['dashboard.view_forecasts'],
  'nav.subscriptions': ['dashboard.view', 'sales.view_subscriptions'],
  'nav.cashFlow': ['dashboard.view'],
  'nav.whatIf': ['dashboard.view', 'finance.view_simulations'],
  'nav.reorder': ['dashboard.view'],
  'nav.brands': ['admin.view'],
  'nav.dataQuality': ['admin.view'],
  'nav.odooAccounts': ['admin.view'],
};

/// The payments of customers and those to suppliers are asked for apart, and the page takes one of them.
const oneOfSince = <String, List<String>>{
  'nav.payments': ['finance.view_receivables', 'finance.view_payables'],
};

/// A permission in the words this app has for it, or in words that are nobody's: a page that prints a
/// key is caught by its tests.
Json _named(String permission) {
  final words = permission.replaceAll(RegExp('[._]'), ' ');

  return {
    'permission': permission,
    'name': {
      'en': const Strings(Locale('en')).or('permissions.named.$permission', 'Permission to $words'),
      'ar': const Strings(Locale('ar')).or('permissions.named.$permission', 'صلاحية $words'),
    },
  };
}

/// The pages of the areas of an engagement, as `/auth/me` gives them with it. Without [given] it does
/// not stand.
Json pagesEngagedFor(List<String> areas, List<String>? given) {
  Iterable<Json> of(String area) => serverPages.values.where((page) => page['engaged_for'] == area);
  bool isOpen(Json page) =>
      given != null && (page['given_as'] == null || given.contains(page['given_as']));

  return {
    'open_pages': {
      for (final area in areas)
        if (of(area).any(isOpen)) area: [for (final page in of(area).where(isOpen)) page['id']],
    },
    'closed_pages': [
      for (final area in areas)
        for (final page in of(area))
          if (!isOpen(page)) page['id'],
    ],
  };
}

/// Why a page is closed to somebody who holds these, as `/auth/pages/{page}` answers.
Json whyClosed(String id, [Iterable<String> held = const []]) => {
  'data': {
    'page': id,
    'state': 'closed',
    'one_is_enough': false,
    'needs': [
      for (final one in asksOf(id))
        if (!held.contains(one)) _named(one),
    ],
    'ask': const ['The owner'],
  },
};

/// Somebody as `/auth/me` answers of them. What a test says itself is left as it is.
Json withPages(Json user) => {
  'authority': jsonEncode([
    user['permissions'],
    user['company_permissions'],
    user['is_owner'],
    user['engagements'],
  ]),
  ...user,
  if (user['pages'] == null) ...user['from_outside'] == true ? _ofAnAdviser(user) : _of(user),
};

Json _ofAnAdviser(Json user) {
  final engagements = [
    for (final one in rowsOf(user['engagements']))
      {
        ...pagesEngagedFor([
          for (final area in listOf(one['areas'])) '$area',
        ], one['state'] == 'standing' ? [for (final name in listOf(one['pages'])) '$name'] : null),
        ...one,
      },
  ];
  final opened = <String, Set<Object?>>{};
  for (final one in engagements) {
    if (one['state'] != 'standing') continue;
    for (final ids in mapOf(one['open_pages']).values) {
      for (final id in listOf(ids)) {
        (opened['$id'] ??= {}).add(mapOf(one['entity'])['id']);
      }
    }
  }

  return {
    'engagements': engagements,
    'pages': {
      for (final MapEntry(key: id, value: page) in serverPages.entries)
        if (page['engaged_for'] == null &&
            (page['for_advisers'] == true || const ['notifications', 'settings'].contains(id)))
          id: {'state': 'open'},
      for (final MapEntry(key: id, value: entities) in opened.entries)
        id: {
          'state': 'open',
          'entities': [...entities],
        },
    },
  };
}

Json _of(Json user) {
  final held = {for (final one in listOf(user['permissions'])) '$one'};
  final given = mapOf(user['company_permissions']);
  Set<Object?> companiesOf(String key) => {...listOf(given[key])};
  List<String> lacks(Iterable<Object?> keys) => [
    if (user['is_owner'] != true)
      for (final key in keys)
        if (!held.contains('$key')) '$key',
  ];
  // For which companies all of these are held: null for every one, and an empty set for none.
  Set<Object?>? reach(Iterable<Object?> keys) => lacks(keys).fold(
    null,
    (some, key) => some == null ? companiesOf(key) : some.intersection(companiesOf(key)),
  );

  Json? of(Json page) {
    if (page['for_advisers'] == true) return null;
    final companies = reach(listOf(page['all']));
    final any = listOf(page['any']);
    if (companies != null && companies.isEmpty) return null;
    if (any.isNotEmpty && any.every((key) => reach([key])?.isEmpty ?? false)) return null;
    if (listOf(user['legal_parts_off']).contains(page['capability'])) return {'state': 'off'};

    final parts = [
      for (final MapEntry(key: part, value: needs) in mapOf(page['parts']).entries)
        if (reach(listOf(needs)) case final openFor?)
          {
            'part': part,
            'name': {'en': 'Section $part', 'ar': 'قسم $part'},
            'needs': [for (final one in lacks(listOf(needs))) _named(one)],
            'companies': [...openFor],
          },
    ];

    return {
      'state': parts.isEmpty ? 'open' : 'partial',
      if (companies != null) 'companies': [...companies],
      if (parts.isNotEmpty) 'parts': parts,
      if (listOf(user['legal_parts_resting']).contains(page['capability'])) 'resting': true,
    };
  }

  return {
    'pages': {for (final MapEntry(key: id, value: page) in serverPages.entries) id: ?of(page)},
  };
}
