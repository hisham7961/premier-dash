/// Dates and plain counts, written the way the business reads them.
///
/// Everything is rendered in the business timezone — Asia/Kuwait — not the phone's. An owner
/// checking yesterday's sales from Dubai must see the same "yesterday" the backend used to
/// build the figure, or the number and its label disagree.
library;

import 'package:intl/intl.dart';

import 'money.dart';

/// The clock of a place, as the server tells it: how far it is ahead of UTC, and since when. This app knows no
/// time zones. Without one it is the clock of the business.
class PlaceClock {
  const PlaceClock([this._ahead = const []]);

  /// `{zone, ahead: [{from, minutes}]}`, the oldest first.
  factory PlaceClock.of(Object? clock) => PlaceClock([
    if (clock case {'ahead': final List<dynamic> ahead})
      for (final one in ahead)
        if (one case {'from': final String from, 'minutes': final int minutes})
          (from: DateTime.parse(from).toUtc(), by: Duration(minutes: minutes)),
  ]);

  final List<({DateTime from, Duration by})> _ahead;

  @override
  bool operator ==(Object other) => other is PlaceClock && '${other._ahead}' == '$_ahead';

  @override
  int get hashCode => '$_ahead'.hashCode;

  Duration _aheadAt(DateTime utc) {
    if (_ahead.isEmpty) return Formats.businessOffset;

    return _ahead.lastWhere((one) => !one.from.isAfter(utc), orElse: () => _ahead.first).by;
  }

  /// The day and the hour on the wall there.
  DateTime there(DateTime instant) => instant.toUtc().add(_aheadAt(instant.toUtc()));

  /// What the wall there said, `2026-12-28T10:00`, as the instant it was.
  DateTime instantOf(String wall) {
    final said = DateTime.parse('$wall:00Z');

    // Asked twice, because how far a place is ahead depends on the moment that is looked for.
    return said.subtract(_aheadAt(said.subtract(_aheadAt(said))));
  }
}

class Formats {
  const Formats(this.locale, {this.clock = const PlaceClock()});

  final String locale;

  /// By which clock a moment is told: that of the business, and in an office that of the office.
  final PlaceClock clock;

  /// Arabic needs the Arabic side of every bilingual label the server sends.
  bool get arabic => locale.startsWith('ar');

  /// Kuwait is UTC+3 year round; there is no daylight saving to track.
  static const Duration businessOffset = Duration(hours: 3);
  static const String businessZone = 'Asia/Kuwait';

  static DateTime toBusiness(DateTime instant) => instant.toUtc().add(businessOffset);

  /// The first-strong isolate and its terminator, spelled once.
  ///
  /// `ui/widgets/primitives.dart`'s `isolated()` is the widget layer's name for the same
  /// pair. First-strong, never LEFT-TO-RIGHT ISOLATE: a localised date carries an Arabic
  /// month name, so forcing the run left to right throws its day number past the year. Ten
  /// hand-written U+2066 wraps around `date()` had done exactly that across four planning
  /// screens, including the date the cash runs out.
  static const String firstStrongIsolate = '\u2068';
  static const String popDirectionalIsolate = '\u2069';

  /// A period, as one run whose ends stay in the order they were given.
  ///
  /// Null when either end is missing — a range with one date in it is not a range, and the
  /// three screens that built this by interpolation degraded to the bare string `" → "`
  /// when the server sent `days` without a window.
  ///
  /// One isolate around the whole range, not one around each end. Measured: a range of two
  /// Latin-digit runs has its ends swapped by the bidi algorithm in a right-to-left
  /// paragraph whether each end is isolated or not — `2026-11-14 → 2026-12-13` paints as
  /// `2026-12-13 → 2026-11-14` — and only an isolate spanning both ends holds the order.
  /// (A *localised* pair is different: its month names make each end strong-RTL, and those
  /// are isolated individually, as `targets_screen.dart` does.)
  ///
  /// One day is that day, and not a stretch from itself to itself.
  ///
  /// An en dash rather than an arrow, for the same reason: an arrow asserts a direction, and
  /// in a paragraph that may be laid out either way that assertion cannot be kept.
  String? range(String? startIso, String? endIso) {
    final from = date(startIso);
    final to = date(endIso);
    if (from == '—' || to == '—') return null;
    if (from == to) return '$firstStrongIsolate$from$popDirectionalIsolate';

    return '$firstStrongIsolate$from – $to$popDirectionalIsolate';
  }

  /// The day something lies on, as `2026-12-31`: a moment by the clock in view, and a day, or what a clock on a wall showed, as
  /// it is written. A moment that is cut after its tenth letter is the day in London, which is a day early here until three in
  /// the morning.
  String dayOn(Object? on) {
    final said = '${on ?? ''}';
    final at = said.length > 10 ? DateTime.tryParse(said) : null;
    if (at == null || !at.isUtc) return said.length > 10 ? said.substring(0, 10) : said;

    return clock.there(at).toIso8601String().substring(0, 10);
  }

  String date(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return _latinDigits(DateFormat('d MMM y', locale).format(parsed));
  }

  String dateShort(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return _latinDigits(DateFormat('d MMM', locale).format(parsed));
  }

  /// Whether a day is read rightly without its year: it lies in the one that runs, or within two months of today on the other
  /// side of its turn. A day of this year that could be taken for such a one, ten months away, keeps its year.
  static bool goesWithoutYear(DateTime? day, {DateTime? today}) {
    if (day == null) return false;
    final now = today ?? toBusiness(DateTime.now());
    final apart = DateTime.utc(
      day.year,
      day.month,
      day.day,
    ).difference(DateTime.utc(now.year, now.month, now.day)).inDays.abs();
    return apart <= (day.year == now.year ? 300 : 60);
  }

  /// A day in a row of a list: without its year where nobody needs it ([goesWithoutYear]). The year would break the quiet line
  /// of the row in two and say the same in every row; a day of another year keeps it.
  String dayInList(String? iso) => goesWithoutYear(_parse(iso))
      ? '$firstStrongIsolate${dateShort(iso)}$popDirectionalIsolate'
      : date(iso);

  /// Days from one to another in a line that has little room: without the year where neither needs it.
  String? rangeInList(String? startIso, String? endIso) {
    if (!goesWithoutYear(_parse(startIso)) || !goesWithoutYear(_parse(endIso))) {
      return range(startIso, endIso);
    }
    final (from, to) = (dateShort(startIso), dateShort(endIso));

    return '$firstStrongIsolate${from == to ? from : '$from – $to'}$popDirectionalIsolate';
  }

  /// A moment in a row of a list: its day as [dayInList] writes it, and the hour.
  String momentInList(String? iso) => goesWithoutYear(_parse(iso))
      ? '$firstStrongIsolate${dateShort(iso)}${arabic ? '،' : ','} ${time(iso)}$popDirectionalIsolate'
      : dateTime(iso);

  /// A month of the year by its number, as "April".
  String monthName(int month) => DateFormat('MMMM', locale).format(DateTime(2000, month));

  String dateTime(String? iso) => _moment(_parse(iso));

  /// A moment by the clock of the place it was written for: `2026-12-23T06:00:00+03:00` is six
  /// o'clock there, wherever this phone is and whatever clock the business keeps.
  ///
  /// [isInList] leaves its year out where nobody needs it, as [momentInList] does.
  String dateTimeThere(String iso, {bool isInList = false}) {
    final at = DateTime.tryParse(iso.replaceFirst(RegExp(r'(Z|[+-]\d{2}:?\d{2})$'), 'Z'));

    return _moment(at, hasYear: !isInList || !goesWithoutYear(at));
  }

  String _moment(DateTime? at, {bool hasYear = true}) {
    if (at == null) return '—';
    final comma = arabic ? '،' : ',';
    return _latinDigits(DateFormat('d MMM${hasYear ? ' y' : ''}$comma HH:mm', locale).format(at));
  }

  String time(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return _latinDigits(DateFormat('HH:mm', locale).format(parsed));
  }

  /// Arabic-Indic digits written back as Latin ones.
  ///
  /// One numeral system to a screen. Every figure in this app — money, counts, percentages,
  /// and every date on the web dashboard — is written in Latin digits, so a date reading
  /// "١٣ ديسمبر ٢٠٢٦" beside an amount reading "KWD 158,014.090" is two conventions in one
  /// row. Arabic month names stay Arabic; only the digits are normalised.
  static String _latinDigits(String text) {
    const arabicZero = 0x0660;
    return String.fromCharCodes([
      for (final code in text.codeUnits)
        if (code >= arabicZero && code <= arabicZero + 9) 0x30 + (code - arabicZero) else code,
    ]);
  }

  /// A plain count — never money. Money goes through MoneyFormat.
  String count(num? value) =>
      value == null ? '—' : NumberFormat.decimalPattern(locale).format(value);

  /// A decimal written from the API's own string, to the places asked for.
  ///
  /// It never goes through a double: a percentage the server computed to two places is
  /// printed to two places, not re-derived from a float that may not hold it exactly.
  String decimal(Decimal? value, {int places = 2}) =>
      value == null ? '—' : const MoneyFormat().format(value, decimals: places);

  /// An amount, grouped, with as many decimals as its currency takes.
  String money(Decimal? value, {int decimals = 3}) =>
      value == null ? '—' : const MoneyFormat().format(value, decimals: decimals);

  /// A time bucket, named at the grain it was aggregated to.
  ///
  /// A monthly bucket is a month, not the first day of one: "1 Dec" invites a reader to
  /// think the whole month's revenue landed on the first of it.
  String bucket(String? iso, String? grain) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';

    final pattern = switch (grain) {
      'hour' => 'HH:mm',
      'year' => 'y',
      'month' || 'quarter' => 'MMMM y',
      _ => 'd MMM y',
    };

    return _latinDigits(DateFormat(pattern, locale).format(parsed));
  }

  /// Whole months as one run, for a period of them that is no quarter: "February 2026 – April 2026".
  String monthRange(String from, String to) =>
      '$firstStrongIsolate${bucket('$from-01', 'month')} – ${bucket('$to-01', 'month')}$popDirectionalIsolate';

  /// The same, short enough for a chart axis: "Dec 26", "12:00", "9 Dec".
  String bucketShort(String? iso, String? grain) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';

    final pattern = switch (grain) {
      'hour' => 'HH:mm',
      'year' => 'y',
      'month' || 'quarter' => 'MMM yy',
      _ => 'd MMM',
    };

    return _latinDigits(DateFormat(pattern, locale).format(parsed));
  }

  /// Two or three names joined the way the reader joins a list.
  ///
  /// Arabic attaches its conjunction to the next word with no space before it, which a
  /// plain ", ".join gets wrong, and a middle dot is not a conjunction in either language.
  String list(List<String> items) {
    if (items.isEmpty) return '';
    if (items.length == 1) return items.first;
    final head = items.sublist(0, items.length - 1).join(arabic ? '، ' : ', ');
    return arabic ? '$head و${items.last}' : '$head and ${items.last}';
  }

  /// One of them, and nobody knows which: "A, B, or C".
  String choice(List<String> items) {
    if (arabic) return items.join(' أو ');
    if (items.length < 3) return items.join(' or ');

    return '${items.sublist(0, items.length - 1).join(', ')}, or ${items.last}';
  }

  /// Facts of different kinds as one string, a city and its country: a comma and never an "and".
  ///
  /// Each is kept whole, or a Latin code would trade places with the Arabic word beside it.
  String facts(Iterable<String?> facts) => [
    for (final fact in facts)
      if (fact != null && fact.isNotEmpty)
        fact.contains(firstStrongIsolate) ? fact : '$firstStrongIsolate$fact$popDirectionalIsolate',
  ].join(arabic ? '، ' : ', ');

  DateTime? _parse(String? iso) {
    if (iso == null || iso.isEmpty) return null;
    // A month arrives as `2027-03`, which `tryParse` does not take for a date.
    final parsed = DateTime.tryParse(iso.length == 7 ? '$iso-01' : iso);
    if (parsed == null) return null;
    /*
     * Shift only what named a zone.
     *
     * `DateTime.tryParse` sets `isUtc` exactly when the string carried one — a trailing Z or an
     * offset — so that flag is the question "is this an instant?" already answered. The old
     * test also shifted anything containing a 'T', which caught the wrong thing twice over.
     *
     * An analytics bucket is business-local wall clock, not an instant: the engine writes
     * `date_trunc(..., date_order AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuwait')`, so
     * "2026-12-18 14:00:00" means two in the afternoon in Kuwait. The chart turns the space
     * into a 'T' so this parser will take it, which used to tip it into the instant branch and
     * add the offset a second time. At day grain or coarser that was invisible — midnight plus
     * three hours is still the same date — but an hourly axis, which "today" and "yesterday"
     * both produce, was drawn three hours late. `toBusiness` calls `toUtc()` first, so it also
     * made the label depend on the handset's own timezone.
     */
    return parsed.isUtc ? clock.there(parsed) : parsed;
  }

  /// "50 minutes ago" from a number of seconds, for the freshness line.
  static (String unit, int amount) age(int seconds) {
    if (seconds < 60) return ('second', seconds);
    if (seconds < 3600) return ('minute', seconds ~/ 60);
    if (seconds < 86400) return ('hour', seconds ~/ 3600);
    return ('day', seconds ~/ 86400);
  }

  /// A file size a person can read: KB and MB, never bytes past a kilobyte.
  ///
  /// The digits go through the same formatter as every other count in the app, so a file
  /// size and a row count are always written the same way. The unit stays Latin — KB and MB
  /// are what these units are called in both languages here.
  String fileSize(int? bytes) {
    if (bytes == null) return '—';
    if (bytes < 1024) return '${count(bytes)} B';
    if (bytes < 1024 * 1024) return '${count((bytes / 1024).round())} KB';
    return '${NumberFormat('#,##0.0', locale).format(bytes / (1024 * 1024))} MB';
  }

  /// ISO date for an API query, taken in the business timezone.
  static String apiDate(DateTime moment) {
    final local = toBusiness(moment);
    return '${local.year.toString().padLeft(4, '0')}-'
        '${local.month.toString().padLeft(2, '0')}-'
        '${local.day.toString().padLeft(2, '0')}';
  }
}
