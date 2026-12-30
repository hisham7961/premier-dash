/// Every string the app can print exists in both languages.
///
/// Arabic is the product's default locale, not a translation layer, so a key that reached
/// `_en` and not `_ar` is not a missing translation — it is an Arabic reader seeing a bare
/// key like `brands.cannotDeleteBody` where a sentence belongs. `Strings.call` returns the
/// key itself when it finds nothing, which is deliberate (it keeps a screen rendering) and is
/// exactly why nothing shouts: the screen looks fine, and the word is machine-readable
/// nonsense.
///
/// The two maps are private, so this reads the source. That is the same trade the stylesheet
/// parity test makes: parsing is a little crude, and it is the only way to compare two things
/// one of which is not exported.
library;

import 'dart:io';

import 'package:flutter/widgets.dart' show Locale;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';

/// The keys of one `const Map<String, String> _name = { … };` in strings.dart, and of the words of the
/// strategic center that are joined to it, each as often as it is written.
List<String> writtenIn(String map) {
  final source = File('lib/l10n/strings.dart').readAsStringSync();
  final start = source.indexOf('const Map<String, String> $map = {');
  expect(start, isNot(-1), reason: '$map is not declared in strings.dart');

  // To the closing `};` at the start of a line — how every map in this file ends.
  final end = source.indexOf('\n};', start);
  expect(end, isNot(-1), reason: '$map is not closed');

  final language = map == '_en' ? 'En' : 'Ar';
  final tables = [
    source.substring(start, end),
    for (final center in const ['strategy', 'workforce', 'enterprise'])
      for (final file in Directory('lib/l10n/$center').listSync().whereType<File>())
        for (final table in RegExp(
          'const Map<String, String> \\w+$language = \\{([\\s\\S]*?)\\n?\\};',
        ).allMatches(file.readAsStringSync()))
          table[1]!,
  ];

  // A key is a single-quoted string at the start of a line, followed by a colon. Values can
  // contain quotes and colons, so anchoring to the line start is what keeps them out.
  return [
    for (final table in tables)
      for (final key in RegExp(r"^\s{2}'([^']+)':", multiLine: true).allMatches(table)) key[1]!,
  ];
}

Set<String> keysOf(String map) => writtenIn(map).toSet();

/// Every `.dart` file under `lib/`, with its path.
Map<String, String> sources() => {
  for (final entity in Directory('lib').listSync(recursive: true))
    if (entity is File && entity.path.endsWith('.dart')) entity.path: entity.readAsStringSync(),
};

/// The same files, each followed by the class its own are built on where that one stands in another
/// file: the helper a page asks for its words with may be written there.
Map<String, String> sourcesWithTheirBases() {
  final files = sources();
  final bases = {
    for (final source in files.values)
      for (final base in RegExp(
        r'^abstract class (\w+)[^{]*\{[\s\S]*?^\}',
        multiLine: true,
      ).allMatches(source))
        base[1]!: base[0]!,
  };

  return files.map(
    (path, source) => MapEntry(
      path,
      [
        source,
        for (final name in {
          for (final found in RegExp(r'\bextends (\w+)').allMatches(source)) found[1]!,
        })
          if (!source.contains('abstract class $name')) ?bases[name],
      ].join('\n'),
    ),
  );
}

/// The keys one screen asks for: by name, through a helper that adds the first half of the key, or
/// with a choice written inside it.
///
/// A key put together from a code the server sends cannot be read here. Those are held by
/// `WordsOfCodesTest` on the server, which sees the lists they come from.
Iterable<String> askedForIn(String source, Set<String> families) sync* {
  final whole = RegExp(
    r"\b(?:strings|Strings\.of\(\w+\))(?:\.call|\.plural)?\(\s*'([A-Za-z]\w*(?:\.\w+)+)'",
  );
  for (final found in whole.allMatches(source)) {
    yield found[1]!;
  }

  final helper = RegExp(
    r"String (\w+)\(\s*(?:BuildContext \w+,\s*)?String (\w+)[^)]*\)\s*(?:=>|\{\s*return)\s*"
    r"(?:strings|Strings\.of\(\w+\))(?:\.plural)?\(\s*'([\w.]+)\$\{?(\w+)\}?([\w.]*)'",
  );
  for (final found in helper.allMatches(source)) {
    if (found[2] != found[4]) continue;
    // One file may define the same name again further down, for another family.
    final places = [
      for (final place in RegExp('String ${found[1]}\\(').allMatches(source)) place.start,
    ];
    final reach = places.length == 1
        ? source
        : source.substring(found.start, places.where((at) => at > found.start).firstOrNull);
    for (final call in RegExp(
      "(?<![\\w.])${found[1]}\\(\\s*(?:context,\\s*)?'([\\w.]+)'",
    ).allMatches(reach)) {
      yield '${found[3]}${call[1]}${found[5]}';
    }
  }

  final chosen = RegExp(r"'((?:[a-z]\w*\.)+[\w.]*)\$\{([^{}\n]*)\}([\w.]*)'");
  for (final found in chosen.allMatches(source)) {
    if (!families.contains(found[1]!.split('.').first)) continue;
    for (final word in RegExp(r"[?:]\s*'([\w.]*)'(?!\s*[\])])").allMatches(found[2]!)) {
      yield '${found[1]}${word[1]}${found[3]}';
    }
  }
}

void main() {
  late Set<String> english;
  late Set<String> arabic;

  setUpAll(() {
    english = keysOf('_en');
    arabic = keysOf('_ar');
  });

  test('both maps were actually parsed', () {
    expect(english.length, greaterThan(1500), reason: 'the parser found suspiciously few keys');
    expect(arabic.length, greaterThan(1500));
  });

  test('every English key has an Arabic sentence', () {
    final missing = english.difference(arabic).toList()..sort();

    expect(
      missing,
      isEmpty,
      reason:
          'an Arabic reader would see these keys printed as themselves:\n  ${missing.join('\n  ')}',
    );
  });

  test('every Arabic key has an English sentence, or is a shape English does not have', () {
    // Arabic counts in six shapes. `Zero`, `Two`, `Few` and `Many` are grammatical categories
    // English simply does not have — "لا عملاء" rather than "0 عميل" — so an Arabic-only key
    // with one of those suffixes is correct, provided the base key it varies exists in both.
    // Anything else would print an English sentence to an Arabic reader, or a bare key.
    const arabicOnlyShapes = ['Zero', 'Two', 'Few', 'Many'];

    final unexplained = <String>[];
    for (final key in arabic.difference(english)) {
      final shape = arabicOnlyShapes.where(key.endsWith).firstOrNull;
      if (shape == null) {
        unexplained.add(key);
        continue;
      }

      final base = key.substring(0, key.length - shape.length);
      if (!english.contains(base) || !arabic.contains(base)) {
        unexplained.add('$key (its base "$base" is missing)');
      }
    }
    unexplained.sort();

    expect(
      unexplained,
      isEmpty,
      reason:
          'these exist only in Arabic and are not a plural shape:\n  ${unexplained.join('\n  ')}',
    );
  });

  test('a plural shape English does have is in both languages', () {
    // `One` is not gated on the locale: `plural` reaches for it at a count of one whichever
    // language is on, and falls back to `_en` when Arabic has none — which hands an English
    // singular to an Arabic reader. That fallback keeps a screen rendering; it is not a
    // translation.
    final missing = [
      for (final key in english.where((key) => key.endsWith('One')))
        if (!arabic.contains(key) && english.contains(key.substring(0, key.length - 3))) key,
    ]..sort();

    expect(
      missing,
      isEmpty,
      reason: 'an Arabic reader would get the English singular for:\n  ${missing.join('\n  ')}',
    );
  });

  test('no key is declared twice in one language', () {
    // A set cannot show this, so the raw matches are counted instead. The later declaration
    // silently wins in a Dart map literal, which makes a duplicate a sentence nobody can find.
    for (final map in ['_en', '_ar']) {
      final all = writtenIn(map);
      final seen = <String>{};
      final twice = [
        for (final key in all)
          if (!seen.add(key)) key,
      ]..sort();
      expect(twice, isEmpty, reason: '$map declares these more than once: ${twice.join(', ')}');
    }
  });

  test('every phrase a screen asks for has words in both languages', () {
    final families = {for (final key in english) key.split('.').first};
    final missing = <String>{};
    var asked = 0;

    sourcesWithTheirBases().forEach((path, source) {
      if (path.contains('/l10n/')) return;
      for (final key in askedForIn(source, families)) {
        asked++;
        if (!english.contains(key)) missing.add('$key (en, $path)');
        if (!arabic.contains(key)) missing.add('$key (ar, $path)');
      }
    });

    expect(asked, greaterThan(4000), reason: 'the screens are not being read');
    expect(missing, isEmpty, reason: 'printed as they are:\n  ${missing.join('\n  ')}');
  });

  group('counts reach the reader through the formatter', () {
    test('no plural() call hands it a bare interpolation of its own count', () {
      // `Strings.plural` already groups the count and, in Arabic, isolates it: see its own
      // body, which builds `{'n': rendered}`. Thirteen call sites then passed
      // `{'n': '$count'}` on top of that, which replaced the grouped, isolated value with the
      // raw digits — so `1,441` printed as `1441` and an Arabic count lost the isolate that
      // keeps a minus sign or a slash beside it from jumping to the wrong end of the line.
      // The three sites that genuinely pre-format — a count already through `Formats.count`,
      // or a value that is already a string — are the exception and are matched out.
      final offenders = <String>[];
      final call = RegExp(r"plural\(\s*'[^']+',\s*[^,)]+,\s*\{'n':\s*([^}]*)\}");

      sources().forEach((path, source) {
        for (final match in call.allMatches(source)) {
          final argument = match.group(1)!.trim();
          // A bare interpolation of a field or variable: '$x' or '${x.y}'. Anything that
          // names a formatter is deliberate.
          if (RegExp(r"^'\$\{?[A-Za-z_][A-Za-z0-9_.!]*\}?'$").hasMatch(argument)) {
            offenders.add('$path: $argument');
          }
        }
      });

      expect(
        offenders,
        isEmpty,
        reason:
            'plural() groups and isolates the count itself; these override it with raw '
            'digits:\n  ${offenders.join('\n  ')}',
      );
    });

    test('no screen paints a bare count straight out of the payload', () {
      // `Text('${row.count}')` prints `14732` where the figure beside it prints `14,732`,
      // and in Arabic it carries no isolate. The shared formatter is one import away and is
      // what every other count in the app goes through.
      //
      // Only the field names that are counts by construction, so a label or an id is not
      // caught: the point is the grouping of a quantity, not a blanket ban on interpolation.
      const counted = ['count', 'subscriptions', 'customers', 'rows', 'orders'];
      final offenders = <String>[];

      sources().forEach((path, source) {
        final lines = source.split('\n');
        for (final name in counted) {
          // A string literal that is nothing but an interpolated count: `'\${x.count}'`. The
          // quotes have to sit straight either side of it, so a count inside a sentence —
          // which is `plural`'s business, not this one — is not caught here.
          // ignore: prefer_interpolation_to_compose_strings — the pattern is a raw string
          final bare = RegExp(r"'\$\{[A-Za-z_][A-Za-z0-9_.!]*[.]" + name + "}'");
          for (var i = 0; i < lines.length; i++) {
            if (bare.hasMatch(lines[i])) offenders.add('$path:${i + 1}: ${lines[i].trim()}');
          }
        }
      });

      expect(
        offenders,
        isEmpty,
        reason:
            'these counts are painted verbatim; route them through Formats.count:\n  '
            '${offenders.join('\n  ')}',
      );
    });
  });

  test('a name that ends in a stop closes the sentence it stands at the end of, where both are read one way', () {
    const company = '\u2068Cedarline Trading Company W.L.L.\u2069';
    final (en, ar) = (Strings(const Locale('en')), Strings(const Locale('ar')));

    expect(en('legal.outside.recordedBy', {'name': company}), 'Recorded by $company');
    expect(en('legal.outside.recordedBy', {'name': 'Cedarline'}), 'Recorded by Cedarline.');
    // A name in the other script ends at the other side: the sentence keeps its own stop.
    expect(ar('legal.outside.recordedBy', {'name': company}), 'سجّله $company.');
    expect(
      ar('legal.outside.recordedBy', {'name': 'خط الأرز ش.م.ك.م.'}),
      'سجّله خط الأرز ش.م.ك.م.',
    );
  });

  group('one figure, one name', () {
    test('the what-if table calls each line what the rest of the product calls it', () {
      // A gross profit measured from the books is labelled "(books)" on the dashboard, in
      // Finance and in the definitions index, because the product added that marker to say
      // which basis the figure is on. Three of the what-if table's six lines published the
      // same figures bare, so a simulated gross profit and a measured one appeared under two
      // different names for the same thing — and on the one screen whose whole point is to
      // compare them.
      for (final locale in [const Locale('en'), const Locale('ar')]) {
        final strings = Strings(locale);

        for (final id in const [
          'revenue',
          'cost_of_sales',
          'gross_profit',
          'gross_margin_percent',
          'operating_expenses',
          'net_profit',
        ]) {
          final kpi = strings('kpi.$id');
          if (kpi == 'kpi.$id') continue; // No registry label for this id.

          expect(
            strings('whatIf.line.$id'),
            kpi,
            reason: '${locale.languageCode}: the what-if table names $id differently',
          );
        }
      }
    });
  });
}
