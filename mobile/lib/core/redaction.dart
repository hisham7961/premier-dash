/// Where the passages chosen for removal stand in the words of a paper, so that whoever chooses them
/// sees what the copy will and will not hold before it is made.
///
/// A passage is found however the paper writes it, by the rules of the server, which is the one that
/// takes it out and reads the finished copy back. Both are held to one list of cases
/// (`backend/tests/Fixtures/passages.json`).
library;

import 'dart:math' as math;

import 'plain_letters.dart';

/// What stands in the copy where a passage was. One length for all, because a length is a hint.
const redactionMark = '\u2588\u2588\u2588\u2588\u2588';

/// Fewer characters than this are not looked for: they would stand everywhere.
const shortestPassage = 2;

/// The longest passage the server takes.
const longestPassage = 2000;

/// From so many letters and digits on they are looked for by themselves, without the signs between
/// them.
const _enough = 4;

/// And from so many on with anything between them, where they are no part of a longer word.
const _plenty = 6;

/// From one place in the words up to another.
typedef Stretch = (int, int);

/// Some of the characters of a text, and for each unit of them which character it is of.
typedef _Some = ({String text, List<int> of});

const _fromTheRight = r'\p{Script=Arabic}\p{Script=Hebrew}';

/// A place where something was taken out joins nothing, so its mark is among them.
final _letter = RegExp(r'[\p{L}\p{N}\u2588]', unicode: true);
final _wordOrNumber = RegExp(r'[\p{L}\p{N}]', unicode: true);
final _digit = RegExp(r'^[0-9]$');
final _gap = RegExp(r'[ \n\f]');
final _lineEnd = RegExp(r'[\n\f]');

/// What leaves two letters one word: a hyphen, one other sign or the end of a line. Between two digits
/// a space does too, because a number is written in groups.
final _withinAWord = RegExp(r'^(?:[\n\f]*-\s*|\S|\s*[\n\f]\s*)$', unicode: true);
final _withinANumber = RegExp(r'^\s*\S?\s*$', unicode: true);

/// Fewer letters than are looked for by themselves are another word when they are turned round, and
/// words of a script that is written from the left keep their order.
final _canBeDrawn = RegExp('[$_fromTheRight]|^\\P{L}*\$', unicode: true);

/// What keeps its order in Arabic as it is drawn: each number, and the words of another script. Lam and
/// alef are one letter in most fonts and two in some.
final _drawnParts = [
  for (final asOne in const ['\u0644\u0627|', ''])
    RegExp(
      '$asOne(?![$_fromTheRight])\\p{L}(?:[^$_fromTheRight]*[^$_fromTheRight\\s])?'
      '|\\p{N}(?:[^$_fromTheRight\\s]*\\p{N})?|[^]',
      unicode: true,
    ),
];

enum _Kind { digit, letter }

/// A text as it is looked through: its plain characters, and where in it each of them begins.
class _Plain {
  _Plain(this.characters, [this.begins = const [], this.end = 0])
    : signs = _only(characters, (one) => !_gap.hasMatch(one)),
      letters = _only(characters, _letter.hasMatch);

  factory _Plain.of(String text) {
    final characters = <String>[];
    final begins = <int>[];
    final known = <int, List<String>>{};
    var at = 0;

    for (final code in text.runes) {
      final character = String.fromCharCode(code);
      final next = at + character.length;
      // A soft hyphen is drawn only where a line ends.
      final isDrawn = code == 0xad && next < text.length && _gap.hasMatch(plainOf(text[next]));

      for (final one
          in isDrawn
              ? const ['-']
              : known[code] ??= [
                  for (final one in plainOf(character).runes) String.fromCharCode(one),
                ]) {
        characters.add(one);
        begins.add(at);
      }
      at = next;
    }

    return _Plain(characters, begins, text.length);
  }

  final List<String> characters;
  final List<int> begins;
  final int end;

  /// All but the spaces.
  final _Some signs;

  /// The letters and digits alone.
  final _Some letters;

  late final int count = letters.text.runes.length;

  bool get isShort => characters.join().trim().runes.length < shortestPassage;

  /// As many files hold Arabic: in the order it is drawn, seen from the left.
  Iterable<_Plain> get asDrawn => count < _enough || !_canBeDrawn.hasMatch(letters.text)
      ? const []
      : {
          for (final parts in _drawnParts)
            [for (final part in parts.allMatches(characters.join())) part[0]!].reversed.join(),
        }.map((text) => _Plain([for (final one in text.runes) String.fromCharCode(one)]));

  static _Some _only(List<String> characters, bool Function(String) isOne) {
    final text = StringBuffer();
    final of = <int>[];

    for (final (index, character) in characters.indexed) {
      if (!isOne(character)) continue;
      text.write(character);
      for (var unit = 0; unit < character.length; unit += 1) {
        of.add(index);
      }
    }

    return (text: text.toString(), of: of);
  }

  _Kind? _kindOf(int index) {
    final character = index < 0 || index >= characters.length ? '' : characters[index];

    return _digit.hasMatch(character)
        ? _Kind.digit
        : _wordOrNumber.hasMatch(character)
        ? _Kind.letter
        : null;
  }

  _Kind? _kindOfBoth(int one, int other) => _kindOf(one) == _kindOf(other) ? _kindOf(one) : null;

  String _between(int one, int other) => characters.sublist(one + 1, other).join();

  /// Every place a passage stands in, inside a longer word too.
  List<Stretch> placesOf(_Plain passage) => passage.isShort
      ? const []
      : _together([
          for (final sought in [passage, ...passage.asDrawn]) ...[
            ..._matches(signs, sought.signs, _isAsGiven),
            if (sought.count >= _enough)
              ..._matches(
                letters,
                sought.letters,
                (here, there) => _saysTheSame(here, there, sought.count),
              ),
          ],
        ]);

  List<Stretch> _matches(
    _Some some,
    _Some sought,
    bool Function(List<int> here, List<int> there) isOne,
  ) {
    final found = <Stretch>[];
    final length = sought.text.length;
    var at = length == 0 ? -1 : some.text.indexOf(sought.text);

    while (at >= 0) {
      final here = some.of.sublist(at, at + length);
      final isThere = isOne(here, sought.of);

      if (isThere) {
        var next = here.last + 1;
        // One character can stand for several letters, and is taken out whole.
        while (next < begins.length && begins[next] == begins[here.last]) {
          next += 1;
        }
        found.add((begins[here.first], next < begins.length ? begins[next] : end));
      }
      at = some.text.indexOf(sought.text, at + (isThere ? length : 1));
    }

    return found;
  }

  /// Sign by sign, with a space more or less between two words and beside what is no letter. A line
  /// can end within a word: many files begin another where two letters were moved together.
  bool _isAsGiven(List<int> here, List<int> there) => _holdsTogether(
    here,
    there,
    (one, other) =>
        _kindOf(one) == null || _kindOf(other) == null || _lineEnd.hasMatch(_between(one, other)),
  );

  /// The same letters and digits, whatever is written where one word of the passage ends and the next
  /// begins. They are never a part of a longer number, and a few of them are no part of a longer word
  /// either.
  bool _saysTheSame(List<int> here, List<int> there, int count) {
    final goesOn = [_kindOfBoth(here.first - 1, here.first), _kindOfBoth(here.last, here.last + 1)];
    final isAlone = goesOn.every((kind) => kind == null);
    if (goesOn.contains(_Kind.digit) || count < _plenty && !isAlone) return false;

    return count >= _plenty && isAlone || _holdsTogether(here, there, _isOneWord);
  }

  bool _isOneWord(int one, int other) =>
      (_kindOf(one) == _Kind.digit || _kindOf(other) == _Kind.digit ? _withinANumber : _withinAWord)
          .hasMatch(_between(one, other));

  /// Whether everything written between two of these characters, where the passage has nothing, may
  /// stand there.
  static bool _holdsTogether(
    List<int> here,
    List<int> there,
    bool Function(int one, int other) mayStand,
  ) {
    for (var at = 1; at < here.length; at += 1) {
      if (here[at] - here[at - 1] > 1 &&
          there[at] - there[at - 1] <= 1 &&
          !mayStand(here[at - 1], here[at])) {
        return false;
      }
    }

    return true;
  }
}

/// Two that overlap or touch leave one gap.
List<Stretch> _together(Iterable<Stretch> places) {
  final parts = <Stretch>[];

  for (final (from, to) in [...places]..sort((one, other) => one.$1.compareTo(other.$1))) {
    if (parts.isNotEmpty && from <= parts.last.$2) {
      parts.last = (parts.last.$1, math.max(parts.last.$2, to));
    } else {
      parts.add((from, to));
    }
  }

  return parts;
}

bool isTooShort(String passage) => _Plain.of(passage).isShort;

/// The words of one paper, to look for passages in.
class Redaction {
  Redaction(this.words) : _as = _Plain.of(words);

  /// As they were read.
  final String words;
  final _Plain _as;

  /// What was looked for before. A paper can be long, and is gone through once for each passage.
  final _places = <String, List<Stretch>>{};

  /// Every place a passage stands.
  List<Stretch> placesOf(String passage) => _places[passage] ??= _as.placesOf(_Plain.of(passage));

  /// What the passages cover together. Two that overlap leave one gap.
  List<Stretch> partsOf(Iterable<String> passages) =>
      _together([for (final passage in passages) ...placesOf(passage)]);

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
