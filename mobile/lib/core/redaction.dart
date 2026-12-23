/// Where the passages chosen for removal stand in the words of a paper, so that whoever chooses them
/// sees what the copy will and will not hold before it is made.
///
/// The letters are matched as the server matches them: whatever the case, the spelling of a letter,
/// the set of digits or the space between two words, and inside a longer word too. The server is the
/// one that takes them out, and reads the finished copy back.
library;

import 'dart:math' as math;

/// What stands in the copy where a passage was. One length for all, because a length is a hint.
const redactionMark = '\u2588\u2588\u2588\u2588\u2588';

/// Fewer letters than this are not looked for: they would stand everywhere.
const shortestPassage = 2;

/// The longest passage the server takes.
const longestPassage = 2000;

/// From one place in the words up to another.
typedef Stretch = (int, int);

const _letters = {
  'أ': 'ا', 'إ': 'ا', 'آ': 'ا', 'ٱ': 'ا', 'ى': 'ي', 'ئ': 'ي', 'ؤ': 'و', 'ة': 'ه', //
  '\u00a0': ' ', '\u202f': ' ', '\u2019': "'", '\u2013': '-', '\u2014': '-', '\u2011': '-',
};

final _letterCodes = {
  for (final MapEntry(:key, :value) in _letters.entries) key.codeUnitAt(0): value.codeUnitAt(0),
};

final _space = RegExp(r'\s+');

/// Vowel marks, the stretching character, and the marks that steer direction.
bool _isDropped(int code) =>
    code >= 0x64b && code <= 0x652 ||
    code == 0x670 ||
    code == 0x640 ||
    code >= 0x200b && code <= 0x200f ||
    code >= 0x202a && code <= 0x202e ||
    code >= 0x2066 && code <= 0x2069;

int _letterOf(int code) => code >= 0x660 && code <= 0x669 || code >= 0x6f0 && code <= 0x6f9
    ? 0x30 + (code & 0xf)
    : _letterCodes[code] ?? code;

/// The text as it is matched, and where in the original each of its characters stood.
({String text, List<int> at}) _folded(String original) {
  final kept = <int>[];
  final at = <int>[];

  for (var index = 0; index < original.length; index += 1) {
    final code = original.codeUnitAt(index);
    if (_isDropped(code)) continue;
    kept.add(_letterOf(code));
    at.add(index);
  }

  return (text: String.fromCharCodes(kept), at: at);
}

/// A passage as it is looked for. Null for one too short to look for at all.
RegExp? _patternOf(String passage) {
  final text = _folded(passage).text.trim();
  if (text.length < shortestPassage) return null;

  return RegExp(
    text.split(_space).map(RegExp.escape).join(r'\s*'),
    caseSensitive: false,
    unicode: true,
  );
}

bool isTooShort(String passage) => _patternOf(passage) == null;

/// The words of one paper, to look for passages in.
class Redaction {
  Redaction(this.words) : _as = _folded(words);

  /// As they were read.
  final String words;
  final ({String text, List<int> at}) _as;

  /// What was looked for before. A paper can be long, and is gone through once for each passage.
  final _places = <String, List<Stretch>>{};

  /// Every place a passage stands.
  List<Stretch> placesOf(String passage) => _places[passage] ??= [
    if (_patternOf(passage) case final pattern?)
      for (final match in pattern.allMatches(_as.text))
        // A mark belongs to the letter before it, so a stretch runs up to the next letter that was
        // kept.
        (_as.at[match.start], match.end < _as.at.length ? _as.at[match.end] : words.length),
  ];

  /// What the passages cover together. Two that overlap leave one gap.
  List<Stretch> partsOf(Iterable<String> passages) {
    final parts = <Stretch>[];
    final places = [for (final passage in passages) ...placesOf(passage)]
      ..sort((one, other) => one.$1.compareTo(other.$1));

    for (final (from, to) in places) {
      if (parts.isNotEmpty && from <= parts.last.$2) {
        parts.last = (parts.last.$1, math.max(parts.last.$2, to));
      } else {
        parts.add((from, to));
      }
    }

    return parts;
  }

  /// The words of [within] in pieces, in order: what stays, and what is taken out.
  List<({String text, bool out})> pieces(List<Stretch> parts, [Stretch? within]) {
    final (start, end) = within ?? (0, words.length);
    final all = <({String text, bool out})>[];
    var at = start;

    for (final (from, to) in parts) {
      if (to <= start) continue;
      if (from >= end) break;
      if (from > at) all.add((text: words.substring(at, from), out: false));
      at = math.min(to, end);
      all.add((text: words.substring(math.max(from, start), at), out: true));
    }
    if (at < end) all.add((text: words.substring(at, end), out: false));

    return all;
  }

  /// The words as the copy will have them.
  String without(List<Stretch> parts) =>
      [for (final piece in pieces(parts)) piece.out ? redactionMark : piece.text].join();
}

/// Whether a line that goes out with the copy still says one of the passages.
bool says(String? line, Iterable<String> passages) {
  final read = Redaction(line ?? '');

  return passages.any((passage) => read.placesOf(passage).isNotEmpty);
}

/// The words in sheets, to be laid out one after another: where a page of the paper ends, and within
/// a long page between two paragraphs, two lines or two words. The blank lines around one are left
/// out.
///
/// None is longer than a passage may be, so whatever is marked on one can be taken out.
List<Stretch> sheetsOf(String words) {
  final sheets = <Stretch>[];
  var from = 0;

  while (from < words.length) {
    final page = words.indexOf('\f', from);
    final end = page < 0 ? words.length : page;
    final to = end - from <= longestPassage ? end : _breakBefore(words, from + longestPassage);

    final sheet = words.substring(from, to);
    final start = from + sheet.length - sheet.trimLeft().length;
    final text = sheet.trim();
    if (text.isNotEmpty) sheets.add((start, start + text.length));
    // What ends a page is no part of the next one.
    from = to == end ? end + 1 : to;
  }

  return sheets;
}

int _breakBefore(String words, int end) {
  for (final gap in const ['\n\n', '\n', ' ']) {
    final at = words.lastIndexOf(gap, end - gap.length);
    if (at > end - longestPassage ~/ 2) return at + gap.length;
  }

  return end;
}
