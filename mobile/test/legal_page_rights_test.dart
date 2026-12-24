/// Who may open which page of the legal center on this phone: whoever may on the web, and nobody else.
///
/// What a page asks of somebody who works here stands in the table of
/// `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`, which the web's `parityDocument.test.mjs` holds to the
/// router. What an engagement opens to an adviser stands in the server's own table. To offer them one
/// page more is no small slip: the server writes down every address it refused them, in a log the
/// business reads.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';

import 'legal_pages.dart';
import 'legal_screen.dart';
import 'reader_pages.dart';

/// The addresses that open a page here, each as the table writes it. An adviser's own pages are theirs
/// whatever they are engaged for.
final _pages = {
  for (final page in legalPages())
    if (page.isLinked && !page.at.startsWith('/legal/portal')) page.address: page.at,
};

/// What this phone keeps from an adviser although the web opens it. A subject of the law is read here on
/// the page where its versions are prepared, so they read each of its rules and not the subject.
const _notToAnAdviser = {'/legal/rules/packs/:pack'};

/// The addresses a link opens for somebody who holds [permissions].
Future<Set<String>> _opened(
  WidgetTester tester,
  Set<String> permissions, {
  List<Map<String, dynamic>>? engagements,
}) async {
  final opened = <String>{};
  await openLegalScreen(
    tester,
    LegalModule.overview,
    answers: const {},
    permissions: [...permissions],
    engagements: engagements,
    page: (auth, filters) => Builder(
      builder: (context) {
        for (final address in _pages.keys) {
          final link = '$address?entity=1';
          // A link to a page this phone has not got opens the list it stands behind.
          final isHere =
              legalRecord(Uri.parse(link), auth, filters) != null ||
              LegalModule.values.any((one) => one.address == address);
          if (isHere && legalLink(context, link, auth: auth, filters: filters) != null) {
            opened.add(address);
          }
        }

        return const SizedBox.shrink();
      },
    ),
  );

  return opened;
}

void main() {
  // Two pages ask for one of several beside what they ask for in full, which the server's table says.
  final oneOf = {
    for (final page in serverPages.values)
      if (page['any'] case final List<dynamic> any)
        '${page['address']}': [for (final one in any) '$one'],
  };
  final permissions = {
    for (final asked in asksFor.values) ...asked,
    for (final at in _pages.values) ...?oneOf[at],
  };

  testWidgets(
    'a page opens to whoever holds all it asks for, and to nobody who lacks one of them',
    (tester) async {
      expect(permissions.length, greaterThan(8), reason: 'the table was not read');

      for (final lacking in [
        const <String>[],
        for (final one in permissions) [one],
        ...oneOf.values,
      ]) {
        final held = permissions.difference({...lacking});

        expect(await _opened(tester, held), {
          for (final MapEntry(key: address, value: at) in _pages.entries)
            if (asksFor[at]!.every(held.contains) && (oneOf[at]?.any(held.contains) ?? true))
              address,
        }, reason: 'without $lacking');
      }
    },
  );

  testWidgets('an engagement opens the same pages as on the web, but for the ones named here', (
    tester,
  ) async {
    Map<String, Set<String>> named(String of) {
      final found = <String, Set<String>>{};
      for (final page in serverPages.values) {
        if (page[of] case final String name) (found[name] ??= {}).add('${page['address']}');
      }

      return found;
    }

    final parts = named('engaged_for');
    final byName = named('given_as');
    expect(parts.length, greaterThan(6), reason: 'the list was not read');
    expect(byName.length, greaterThan(6), reason: 'the names were not read');

    for (final MapEntry(key: part, value: pages) in parts.entries) {
      // With every page about the whole entity given, with none of them, and with one at a time.
      for (final given in [
        wholePages,
        const <String>[],
        for (final one in byName.keys) [one],
      ]) {
        final shut = {
          for (final MapEntry(key: name, value: at) in byName.entries)
            if (!given.contains(name)) ...at,
        };
        if (given.length == 1 && pages.intersection(byName[given.single]!).isEmpty) continue;

        expect(
          await _opened(
            tester,
            permissions,
            engagements: [
              engagement({
                'areas': [part],
                'pages': given,
                'permissions': [...permissions],
              }),
            ],
          ),
          {
            for (final MapEntry(key: address, value: at) in _pages.entries)
              if (pages.contains(at) && !shut.contains(at) && !_notToAnAdviser.contains(at))
                address,
          },
          reason: 'engaged for $part, given $given',
        );
      }
    }
  });
}
