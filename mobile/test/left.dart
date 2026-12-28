/// What is still written by hand in `lib` where the design has a step, and what still stands on a cover of the old
/// parts instead of on the kit. `left_test.dart` lets each number only fall.
///
///   dart run test/left.dart            how many of each kind there are
///   dart run test/left.dart size       where those of one kind are
library;

import 'dart:io';

/// The steps themselves, the kit, and what is drawn to a measure of its own: the rooms of the office.
final _own = RegExp(r'^lib/(theme|l10n|ui/kit|ui/office)/');

/// One look for each kind, and the files it is not asked of.
final kinds = <String, RegExp>{
  // Literals where a step stands.
  'size': RegExp(r'fontSize: ?\d'),
  'weight': RegExp(r'FontWeight\.(w600|w700|w800|w900|bold)\b'),
  'corner': RegExp(r'Radius\.circular\((?:[4-9]|\d\d+)(?:\.\d+)?\)'),
  'colour': RegExp(r'\bColor(?:\.fromARGB|\.fromRGBO)?\((?:0x)?[0-9A-Fa-f]'),
  'frame': RegExp(r'\bBorder\.all\('),
  // Old parts, each with the part of the kit a redesigned page uses.
  'card': RegExp(r'\b(?:Card|SectionCard|RowsCard|Panel)\('),
  'row': RegExp(r'\b(?:RowTile|PanelRow|FactRow|LinkLine|ListTile)\('),
  'state': RegExp(r'\b(?:StatusChip|StateChip|Chip|ActionChip|ChoiceChip|FilterChip)\('),
  'figure': RegExp(r'\b(?:MetricGrid|MetricTile|FigureStrip|LeadFigure|MoneyText)\('),
  'button': RegExp(r'\b(?:FilledButton|OutlinedButton|ElevatedButton)(?:\.icon|\.tonal)?\('),
  'sheet': RegExp(r'\b(?:showModalBottomSheet|openBareSheet)(?=[<(])'),
  'toast': RegExp(r'\bSnackBar\('),
};

/// Where they are, by kind: file and line.
Map<String, List<String>> left(Directory package) {
  final found = {for (final kind in kinds.keys) kind: <String>[]};
  final files =
      Directory('${package.path}/lib')
          .listSync(recursive: true)
          .whereType<File>()
          .where((file) => file.path.endsWith('.dart'))
          .toList()
        ..sort((a, b) => a.path.compareTo(b.path));
  for (final file in files) {
    final name = file.path.substring(package.path.length + 1).replaceAll(r'\', '/');
    if (_own.hasMatch(name)) continue;
    for (final (at, line) in file.readAsLinesSync().indexed) {
      final code = line.trimLeft();
      if (code.startsWith('//')) continue;
      for (final MapEntry(key: kind, value: look) in kinds.entries) {
        for (final _ in look.allMatches(code)) {
          // Where the part is written, and not used.
          if (code.startsWith('const ') && code.contains('({')) continue;
          found[kind]!.add('$name:${at + 1}');
        }
      }
    }
  }

  return found;
}

void main(List<String> words) {
  final found = left(Directory.current);
  if (words.isEmpty) {
    for (final MapEntry(key: kind, value: places) in found.entries) {
      stdout.writeln('${kind.padRight(8)}${places.length}');
    }
    return;
  }
  for (final kind in words) {
    found[kind]?.forEach(stdout.writeln);
  }
}
