/// Dates and plain counts, written the way the business reads them.
///
/// Everything is rendered in the business timezone — Asia/Kuwait — not the phone's. An owner
/// checking yesterday's sales from Dubai must see the same "yesterday" the backend used to
/// build the figure, or the number and its label disagree.
library;

import 'package:intl/intl.dart';

class Formats {
  const Formats(this.locale);

  final String locale;

  /// Arabic needs the Arabic side of every bilingual label the server sends.
  bool get arabic => locale.startsWith('ar');

  /// Kuwait is UTC+3 year round; there is no daylight saving to track.
  static const Duration businessOffset = Duration(hours: 3);
  static const String businessZone = 'Asia/Kuwait';

  static DateTime toBusiness(DateTime instant) => instant.toUtc().add(businessOffset);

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

  String dateTime(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return _latinDigits(DateFormat('d MMM y, HH:mm', locale).format(parsed));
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

  static DateTime? _parse(String? iso) {
    if (iso == null || iso.isEmpty) return null;
    final parsed = DateTime.tryParse(iso);
    if (parsed == null) return null;
    // A bare date ("2026-12-13") is a business date already; only an instant needs shifting.
    return parsed.isUtc || iso.contains('T') ? toBusiness(parsed) : parsed;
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
