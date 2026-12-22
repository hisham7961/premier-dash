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

/// A word in Latin letters, or a figure. A word with a digit in it is a reference such as
/// "CR-1001", whose hyphen is no minus sign, so it is kept whole.
final RegExp _wordOrFigure = RegExp(
  '[A-Za-z][A-Za-z\\d]*(?:[-/._][A-Za-z\\d]+)*|${_figure.pattern}',
);
final RegExp _bareWord = RegExp(r'^[A-Za-z]\D*$');

/// A figure, fenced off from the text around it.
///
/// Idempotent: a figure the server already isolated is handed back untouched, so a value
/// that passes through both `Figures::inline()` and this one is wrapped once.
String isolateFigure(String figure) {
  if (figure.isEmpty) return figure;
  if (figure.startsWith(lri) && figure.endsWith(pdi)) return figure;
  return '$lri$figure$pdi';
}

/// An amount, its per-cent sign and its currency code as one isolated run.
///
/// The code goes after the amount — `463,332.392 KWD` — which is how the server writes it in
/// `Figures::money()` and how the web dashboard paints it, in both languages. It is a unit,
/// not a word of the sentence, so it does not change ends when the layout does.
String figureRun(String amount, {String? currency, bool percent = false}) {
  final body = '$amount${percent ? '%' : ''}${currency == null ? '' : ' $currency'}';
  return isolateFigure(body);
}

/// Every bare figure in a sentence, isolated; one that is already isolated is left alone.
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

  final out = StringBuffer();
  final plain = StringBuffer();
  var depth = 0;

  void flush() {
    out.write(
      plain.toString().replaceAllMapped(
        _wordOrFigure,
        (m) => _bareWord.hasMatch(m[0]!) ? m[0]! : '$lri${m[0]}$pdi',
      ),
    );
    plain.clear();
  }

  for (final character in text.split('')) {
    if (_openers.contains(character)) {
      if (depth == 0) flush();
      depth += 1;
      out.write(character);
      continue;
    }

    if (character == pdi && depth > 0) {
      depth -= 1;
      out.write(character);
      continue;
    }

    if (depth == 0) {
      plain.write(character);
    } else {
      out.write(character);
    }
  }

  flush();
  return out.toString();
}
