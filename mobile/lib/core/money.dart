/// Money, as digits rather than as a number.
///
/// The API sends amounts as decimal strings ("665756.0035") precisely so that nothing in the
/// chain has to round them. Parsing one into a Dart `double` would undo that: doubles are
/// binary, 0.1 + 0.2 is 0.30000000000000004, and KWD carries three decimals, so the error
/// lands in the fils the owner is reading. Everything here therefore works on the digits
/// themselves, with a carry done by hand, and the result stays a string until it is painted.
library;

class Decimal {
  const Decimal._(this.negative, this.digits, this.scale);

  /// The sign, kept apart so "-0.000" cannot pretend to be negative zero.
  final bool negative;

  /// All significant digits with no point, most significant first, e.g. "6657560035".
  final String digits;

  /// How many of those digits sit after the point.
  final int scale;

  static const Decimal zero = Decimal._(false, '0', 0);

  /// Reads an API decimal string. Returns null for anything that is not one, rather than
  /// guessing — a malformed amount is a bug worth seeing, not a zero worth showing.
  static Decimal? tryParse(Object? raw) {
    if (raw == null) return null;
    if (raw is Decimal) return raw;
    var text = raw.toString().trim();
    if (text.isEmpty) return null;

    var negative = false;
    if (text.startsWith('-') || text.startsWith('−')) {
      negative = true;
      text = text.substring(1);
    } else if (text.startsWith('+')) {
      text = text.substring(1);
    }

    final parts = text.split('.');
    if (parts.length > 2) return null;
    final whole = parts[0].isEmpty ? '0' : parts[0];
    final fraction = parts.length == 2 ? parts[1] : '';
    if (!_allDigits(whole) || (fraction.isNotEmpty && !_allDigits(fraction))) return null;

    final combined = '$whole$fraction';
    return Decimal._(negative, combined, fraction.length);
  }

  static bool _allDigits(String s) {
    for (final unit in s.codeUnits) {
      if (unit < 0x30 || unit > 0x39) return false;
    }
    return true;
  }

  /// The same amount above nought, where the words beside it say which way it is.
  Decimal abs() => negative ? Decimal._(false, digits, scale) : this;

  /// Taken away instead of added.
  Decimal operator -() => isZero ? this : Decimal._(!negative, digits, scale);

  bool get isZero => int.tryParse(digits) == 0 || digits.replaceAll('0', '').isEmpty;

  /// Half away from zero, the rule a reader expects: 0.0005 → 0.001, not 0.000.
  Decimal roundTo(int decimals) {
    if (decimals < 0) return this;
    if (scale == decimals) return this;

    if (scale < decimals) {
      return Decimal._(negative, digits + '0' * (decimals - scale), decimals);
    }

    final drop = scale - decimals;
    final keptLength = digits.length - drop;
    final kept = keptLength <= 0 ? '0' : digits.substring(0, keptLength);
    final firstDropped = digits.codeUnitAt(keptLength <= 0 ? 0 : keptLength) - 0x30;
    // Only the first dropped digit decides: half away from zero does not look further.
    final rounded = firstDropped >= 5 ? _increment(kept) : kept;
    return Decimal._(negative, rounded, decimals);
  }

  static String _increment(String digits) {
    final units = digits.codeUnits.toList();
    var index = units.length - 1;
    while (index >= 0) {
      if (units[index] == 0x39) {
        units[index] = 0x30;
        index--;
      } else {
        units[index] = units[index] + 1;
        return String.fromCharCodes(units);
      }
    }
    return '1${String.fromCharCodes(units)}';
  }

  /// `(whole, fraction)` with the point put back and the whole part never empty.
  (String, String) split() {
    var padded = digits;
    if (padded.length <= scale) {
      padded = '0' * (scale - padded.length + 1) + padded;
    }
    final cut = padded.length - scale;
    var whole = padded.substring(0, cut);
    whole = whole.replaceFirst(RegExp(r'^0+(?=\d)'), '');
    return (whole, scale == 0 ? '' : padded.substring(cut));
  }

  @override
  String toString() {
    final (whole, fraction) = split();
    final sign = negative && !isZero ? '-' : '';
    return fraction.isEmpty ? '$sign$whole' : '$sign$whole.$fraction';
  }
}

/// How many decimals a set of API amounts carries, read off the figures rather than assumed.
///
/// KWD is three and AED is two, and a screen showing both a chart and the table beside it
/// must agree with itself to the last fils. The server already wrote each amount at its own
/// currency's precision, so the figures are the authority: a constant two here would print
/// 665,756.00 where the books say 665,756.004.
int decimalsOf(Iterable<Object?> amounts, {int fallback = 2}) {
  for (final raw in amounts) {
    final value = Decimal.tryParse(raw);
    if (value != null && value.scale > 0) return value.scale;
  }
  return fallback;
}

/// How many decimals to print, taking the server's answer over anybody's assumption.
///
/// Record rows used to arrive with a currency code and no precision, so all 27 money call
/// sites in this app passed a hard-coded three — right for the dinar, and wrong for every
/// other currency this business trades in. A dirham total printed 1,234.500 where the books
/// say 1,234.50, and nothing on the screen said the third place was invented.
///
/// The server now publishes the precision beside the code on every record row and in the meta
/// of every figure stated in the reporting currency, so a call site hands those candidates
/// here in the order it trusts them. [decimalsOf] is deliberately NOT the fallback: amounts
/// arrive at the column's stored scale of six, so reading the places off the figure prints six
/// of them.
///
/// The fallback is the platform's home currency, which is what every call site assumed before
/// the server answered. It is reached only where a payload predates the precision keys — an
/// older cached response, or a surface still to carry them — so the screen keeps reading as it
/// did rather than silently changing a figure.
int moneyDecimals(List<Object?> candidates, {int fallback = 3}) {
  for (final candidate in candidates) {
    if (candidate is int && candidate >= 0 && candidate <= 6) return candidate;
  }
  return fallback;
}

/// How a figure is written for a reader.
class MoneyFormat {
  const MoneyFormat({this.group = ',', this.point = '.', this.minus = '−'});

  final String group;
  final String point;

  /// A real minus sign, not a hyphen: a hyphen beside a digit reads as a dash.
  final String minus;

  /// Groups the whole part in threes and keeps every decimal the API sent.
  String format(Decimal value, {int? decimals, bool signed = false}) {
    final rounded = decimals == null ? value : value.roundTo(decimals);
    final (whole, fraction) = rounded.split();

    final buffer = StringBuffer();
    for (var i = 0; i < whole.length; i++) {
      if (i > 0 && (whole.length - i) % 3 == 0) buffer.write(group);
      buffer.write(whole[i]);
    }

    final sign = rounded.negative && !rounded.isZero
        ? minus
        : (signed && !rounded.isZero ? '+' : '');
    final body = fraction.isEmpty ? buffer.toString() : '${buffer.toString()}$point$fraction';
    return '$sign$body';
  }

  /// Short form for a headline: 23.9M, 1.2K. Only ever for display beside the exact value.
  ///
  /// Rounded at the cut, not truncated. It used to take the first digit past the unit and
  /// stop, so 23,890,000 read "23.8M" — a figure that is not the one it abbreviates, and
  /// low by nearly a hundred thousand — and 1,999,999 read "1.9M" where every other figure
  /// in this file would say 2.0M. `roundTo` already rounds half away from zero and
  /// `_increment` already carries, so this reuses both rather than deciding the rule a
  /// second time: shift the value down by the unit's power, round to one decimal, and read
  /// the result back.
  String compact(Decimal value) {
    final (whole, _) = value.split();
    final sign = value.negative && !value.isZero ? minus : '';
    const units = [(12, 'T'), (9, 'B'), (6, 'M'), (3, 'K')];

    for (var at = 0; at < units.length; at++) {
      final (power, suffix) = units[at];
      if (whole.length <= power) continue;

      // Whether anything was dropped at all. `23M` is the right abbreviation for exactly
      // twenty-three million; `2M` for 1,999,999 asserts an exactness the figure does not
      // have, so a value that had to be rounded keeps its tenth even when the tenth is
      // nought — `2.0M`.
      final exact = !whole.substring(whole.length - power).contains(RegExp('[1-9]'));

      // `whole` scaled by the unit, as a Decimal with `power` decimals: 23890000 at power 6
      // is 23.890000. Rounding that to one decimal is the whole of the question, carry
      // included.
      var (head, tail) = Decimal._(false, whole, power).roundTo(1).split();
      var unit = suffix;

      // A carry can take the head past the next unit — 999,999 rounds to 1000.0K — so it is
      // offered to the unit above before being written out.
      if (head.length > 3 && at > 0) {
        final (biggerPower, biggerSuffix) = units[at - 1];
        (head, tail) = Decimal._(false, whole, biggerPower).roundTo(1).split();
        unit = biggerSuffix;
      }

      return exact && tail == '0' ? '$sign$head$unit' : '$sign$head$point$tail$unit';
    }

    return format(value);
  }
}
