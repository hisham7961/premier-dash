/// Keeping a figure whole when the screen around it runs the other way.
///
/// Arabic prose runs right to left and a figure runs left to right. Where the two meet, the
/// bidirectional algorithm decides where every character lands, and for a figure it decides
/// wrong: a European number that follows an Arabic letter is reclassified as an Arabic
/// number, which leaves the per-cent sign and the minus sign as neutrals that drift to the
/// far end of the run. "29.23%" is drawn "%29.23"; "−300,000" is drawn "300,000−". Neither
/// is a typo — each reads as a different figure.
///
/// Two tools, and which one to reach for depends on whether the figure has a widget of its
/// own:
///
///  - A figure that is its own `Text` takes `textDirection: TextDirection.ltr`, and a figure
///    built from several widgets takes a `Directionality` around them. Nothing is added to
///    the string, so what a test or a screen reader sees is the figure and nothing else.
///    This is what `MoneyText` does and it is the first choice.
///  - A figure inside a sentence has no widget of its own, so the only tool left is the pair
///    of invisible characters the Unicode algorithm provides — U+2066 LEFT-TO-RIGHT ISOLATE
///    and U+2069 POP DIRECTIONAL ISOLATE — around the figure itself. That is the same pair
///    the server puts around the money it writes, in `App\Domain\Support\Figures::inline()`.
///
/// A `Row` of separate children is neither: a row is laid out in the direction of the
/// screen, so an amount, its currency code and its per-cent sign placed side by side as
/// three children swap ends in Arabic. Build the figure as one string instead.
library;

/*
 * Written as code points rather than as string literals on purpose. A literal holding one
 * unbalanced directional control is exactly what the `text_direction_code_point_in_literal`
 * lint exists to catch, and it is right to catch it: a stray isolate in a source file
 * reorders the source. These four names are the only place in the app that needs them.
 */
const int _lriCode = 0x2066; // LEFT-TO-RIGHT ISOLATE
const int _rliCode = 0x2067; // RIGHT-TO-LEFT ISOLATE
const int _fsiCode = 0x2068; // FIRST STRONG ISOLATE
const int _pdiCode = 0x2069; // POP DIRECTIONAL ISOLATE

/// LEFT-TO-RIGHT ISOLATE.
final String lri = String.fromCharCode(_lriCode);

/// POP DIRECTIONAL ISOLATE.
final String pdi = String.fromCharCode(_pdiCode);

final List<String> _openers = [lri, String.fromCharCode(_rliCode), String.fromCharCode(_fsiCode)];

/// One figure: an optional sign, digits with whatever groups and separates them, an optional
/// per-cent sign, and an optional ISO currency code. It has to end on a digit or on one of
/// those two suffixes, or the full stop that ends the sentence is read as part of the number.
final RegExp _figure = RegExp(r'[+\-−]?\d(?:[\d.,:/–-]*\d)?(?:\s?%)?(?:\s[A-Z]{3})?');

/// A word in Latin letters. With a digit in it, it is a reference such as "CR-1001", whose hyphen is no minus sign.
const String _word = r'[A-Za-z][A-Za-z\d]*(?:[-/._][A-Za-z\d]+)*';

/// A name of several Latin words, or one that ends in an abbreviation: "Cedarline Medical Supplies Trading Company W.L.L.".
/// In a line that runs the other way its last full stop is painted before the name. A number alone ends the name, for what
/// follows a name in a sentence is as often an amount; a number with its measure ("Bright Serum 30 ml") is the size of the
/// thing named and stays in it, as a number after "of" does ("Box of 24"). Its own marks belong to it, the one at its end as
/// well ("Do we begin in Oman?"): Arabic has a question mark of its own. The rules are those of the web (`figureText.js`).
const String _part = r"[A-Za-z\d]*[A-Za-z][A-Za-z\d'’]*(?:[-/._][A-Za-z\d]+)*";

/// The short form of what a business is ("Cedarline Medical Supplies Co.") is written with its stop, which is no end of a sentence.
const String _short =
    r'(?:[A-Za-z]\.){2,}|(?<![A-Za-z\d])(?:Co|Ltd|Inc|Corp|Est|Bros|Pvt|Pte)\.(?![A-Za-z\d])';
const String _size = r' \d[\d.,]*(?: \d[\d.,]*)* (?:[A-Za-z][a-z]+|[glmL])(?![A-Za-z])';
const String _name =
    "(?:$_short|(?<![A-Za-z\\d])[A-Za-z][A-Za-z\\d'’]*(?:[-/._][A-Za-z\\d]+)*"
    '(?:[?!]?[,:;]? (?:& )?(?:$_short|$_part|(?<= of )\\d+)|$_size)+[?!]?)';

/// A whole address, or the beginning of one: its strokes and its colon stay on the side they were written on.
const String _address = r'''https?://(?:[^\s\u0590-\u08ff\u2066-\u2069«»"']*[A-Za-z\d/])?''';
final RegExp _wordOrFigure = RegExp('$_address|$_word|${_figure.pattern}');
final RegExp _nameWordOrFigure = RegExp('$_address|$_name|$_word|${_figure.pattern}');
final RegExp _runsTheOtherWay = RegExp(r'[\u0590-\u08ff]');
final RegExp _letterFirst = RegExp('^[A-Za-z]');
final RegExp _digit = RegExp(r'\d');

/// One word alone keeps its place by itself. A name, a reference, an address and a figure are fenced off.
String _fence(String piece) {
  final stands =
      _letterFirst.hasMatch(piece) &&
      !piece.contains(' ') &&
      !piece.endsWith('.') &&
      !_digit.hasMatch(piece) &&
      !piece.contains('://');
  return stands ? piece : '$lri$piece$pdi';
}

/// A figure, fenced off from the text around it.
///
/// Idempotent: a figure the server already isolated is handed back untouched, so a value
/// that passes through both `Figures::inline()` and this one is wrapped once.
String isolateFigure(String figure) {
  if (figure.isEmpty) return figure;
  if (figure.startsWith(lri) && figure.endsWith(pdi)) return figure;
  return '$lri$figure$pdi';
}

final _setApart = RegExp('[\u2066-\u2068][^\u2066-\u2069]*\u2069');
final _arabicWords = RegExp('[\u0600-\u06ff]');
final _signed = RegExp('(?<![\u2066-\u2068])[+\\-−]\\d(?:[\\d.,]*\\d)?(?:\\s?%)?');

/// What stands in a line that is laid from left to right, in the order of its own language: `9 أغسطس`, and `+1.3 نقطة` with its
/// sign before its number. Words of Arabic that are not set apart already make a run of their own of it, and anything else is
/// handed back as it came.
String inOwnOrder(String text) => _arabicWords.hasMatch(text.replaceAll(_setApart, ''))
    ? '\u2068${text.replaceAllMapped(_signed, (one) => isolateFigure(one[0]!))}$pdi'
    : text;

/// An amount, its per-cent sign and its currency code as one isolated run.
///
/// The code goes after the amount — `463,332.392 KWD` — which is how the server writes it in
/// `Figures::money()` and how the web dashboard paints it, in both languages. It is a unit,
/// not a word of the sentence, so it does not change ends when the layout does, and the two never
/// part at the end of a line.
String figureRun(String amount, {String? currency, bool percent = false}) {
  final body = '$amount${percent ? '%' : ''}${currency == null ? '' : '\u00A0$currency'}';
  return isolateFigure(body);
}

/// An amount and the code of its currency behind it, in a sentence: `8,300.000 KWD`, set apart or not.
final _amountAndCode = RegExp('(\\d[\u2066-\u2069]*) ([\u2066-\u2069]*[A-Z]{3}(?![A-Za-z\\d]))');

/// Words in which no amount is parted from its currency at the end of a line.
///
/// The space between the two becomes the one that never breaks, and this is done where the words are drawn: what the text says
/// of itself, to whoever hears it and to whoever looks for it, stays as it was written.
String amountsWhole(String text) =>
    text.replaceAllMapped(_amountAndCode, (one) => '${one[1]}\u00A0${one[2]}');

/// Whether [amountsWhole] holds anything of it together.
bool holdsAmount(String text) => _amountAndCode.hasMatch(text);

final _endingOfAddress = RegExp(r'(?<=^|\s)\.(?=[A-Za-z])');

final _latin = RegExp('[A-Za-z]');
final _endsOpen = RegExp(r'^[^A-Za-z]|[^A-Za-z0-9]$');
final _fromTheRight = RegExp('[\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFF]');

/// Whether it is written from right to left: a unit in Arabic, which stands to the left of its figure.
bool readsFromTheRight(String text) => _fromTheRight.hasMatch(text);

/// What is said in lines from right to left, line by line. A line in Latin letters alone keeps at its own ends what is no letter: its full
/// stop, a number before it. One that begins and ends with letters needs nothing for it, and stays as it was written.
String proseFromTheRight(String text) => text
    .split('\n')
    .map(
      (line) => !_fromTheRight.hasMatch(line) && _endsOpen.hasMatch(line) && _latin.hasMatch(line)
          ? '\u2068$line\u2069'
          : isolateFiguresInProse(line),
    )
    .join('\n');

/// Every bare figure in a sentence, and in an Arabic one every Latin name of several words, isolated; one that is already
/// isolated is left alone.
///
/// For prose composed somewhere else — a detector's finding, a dictionary line with the
/// per-cent sign written into it — where the figures are inside the string by the time this
/// app sees them and there is no widget to hand a direction to. Anything already inside an
/// isolate is skipped rather than wrapped twice, because the server isolates the money it
/// writes and double-wrapping is noise in a string a reader can select and copy.
///
/// Call it only where the sentence is actually laid out right to left. In English the
/// characters change nothing a reader sees and only add noise to the string.
String isolateFiguresInProse(String text) {
  if (text.isEmpty) return text;

  final pieces = _runsTheOtherWay.hasMatch(text) ? _nameWordOrFigure : _wordOrFigure;
  final out = StringBuffer();
  final plain = StringBuffer();
  final inside = StringBuffer();
  var depth = 0;

  void flush() {
    out.write(
      plain
          .toString()
          // The point an ending of an address begins with (".example.com") stays in front of it.
          .replaceAllMapped(_endingOfAddress, (m) => '\u200E${m[0]}')
          .replaceAllMapped(pieces, (m) => _fence(m[0]!)),
    );
    plain.clear();
  }

  for (final character in text.split('')) {
    if (_openers.contains(character)) {
      if (depth == 0) flush();
      depth += 1;
      inside.write(character);
      continue;
    }

    if (character == pdi && depth > 0) {
      depth -= 1;
      inside.write(character);
      if (depth == 0) {
        // "30 of 31" in Arabic, fenced off as if it were one figure, is read from its wrong end: each figure in it stands by itself.
        final kept = inside.toString();
        final isProse = kept.startsWith(lri) && _runsTheOtherWay.hasMatch(kept);
        out.write(isProse ? isolateFiguresInProse(kept.substring(1, kept.length - 1)) : kept);
        inside.clear();
      }
      continue;
    }

    (depth == 0 ? plain : inside).write(character);
  }

  // One that was opened and never closed is handed back as it came.
  out.write(inside);
  flush();
  return out.toString();
}
