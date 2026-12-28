/// What the phone app of one release offers, as JSON.
///
///     dart mobile/test/what_the_phone_offers.dart DIRECTORY     the folder `mobile` of that release
///
/// The rows of its menu, the parts of its legal centre, and every address of the server it asks. All of it
/// is read out of its code, so that nothing here is a list somebody typed. `tools/release/fixture.sh` keeps the answer for the release
/// before, and `release_before_test.dart` compares it with what stands here.
library;

import 'dart:convert';
import 'dart:io';

/// A file without its remarks, which stand between the parts of some rows.
String _code(File file) =>
    file.readAsStringSync().replaceAll(RegExp(r'/\*[\s\S]*?\*/|^\s*//.*$', multiLine: true), '');

/// Each row of the menu: the id of its page, or the permission that offered it in a release that named
/// one, and the screen it opens.
Map<String, List<String?>> rowsOf(String app) {
  final row = RegExp(
    r"(?:Icons|Signs)\.\w+,\s*'([\w.]+)',\s*(?:'([\w.-]+)'|null),\s*\(\)\s*=>\s*(\w+)\(",
  );

  return {
    for (final found in row.allMatches(_code(File('$app/lib/ui/screens/shell_screen.dart'))))
      found[1]!: [found[2], found[3]],
  };
}

/// Each part of the legal centre, and the screen it opens. What each asks for is the web's as well, and
/// `releaseBefore.test.mjs` holds it there.
Map<String, String> partsOf(String app) => {
  for (final found in RegExp(
    r'\b(\w+) => (\w+Screen)\(',
  ).allMatches(_code(File('$app/lib/ui/screens/legal/legal_modules.dart'))))
    found[1]!: found[2]!,
};

/// Every address the app asks, with `{}` for what is put into it as it runs. Where one begins with a name,
/// that name is looked up in the same file, because a repository says once where its addresses begin.
Set<String> asksOf(String app) {
  final call = RegExp(
    r'''\b_?api\s*\.(get|post|put|patch|delete|upload|openDownload)\(\s*(['"])(.*?)\2''',
    dotAll: true,
  );
  final first = RegExp(r'^\$\{?(\w+)\}?(?=/|$)');
  final filled = RegExp(r'\$\{(?:[^{}]|\{[^{}]*\})*\}|\$\w+');

  Iterable<String> whole(String path, String code, [int deep = 0]) sync* {
    final name = first.firstMatch(path);
    final said = name == null || deep > 3
        ? const <RegExpMatch>[]
        : RegExp("\\b${name[1]}\\s*(?:=>|=)\\s*'([^'\n]*)'").allMatches(code);

    if (said.isEmpty) {
      yield path;
    }

    for (final one in said) {
      yield* whole(path.replaceRange(0, name!.end, one[1]!), code, deep + 1);
    }
  }

  final asks = <String>{};

  for (final file in Directory('$app/lib').listSync(recursive: true).whereType<File>()) {
    if (!file.path.endsWith('.dart')) continue;

    final code = _code(file);

    for (final found in call.allMatches(code)) {
      for (final path in whole(found[3]!, code)) {
        asks.add('${found[1]} ${path.replaceAll(filled, '{}').split('?').first}');
      }
    }
  }

  return asks;
}

void main(List<String> of) {
  final asks = asksOf(of.first).toList()..sort();

  stdout.writeln(jsonEncode({'rows': rowsOf(of.first), 'parts': partsOf(of.first), 'asks': asks}));
}
