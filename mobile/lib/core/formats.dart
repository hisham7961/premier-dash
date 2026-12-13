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

  /// Kuwait is UTC+3 year round; there is no daylight saving to track.
  static const Duration businessOffset = Duration(hours: 3);
  static const String businessZone = 'Asia/Kuwait';

  static DateTime toBusiness(DateTime instant) => instant.toUtc().add(businessOffset);

  String date(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return DateFormat('d MMM y', locale).format(parsed);
  }

  String dateShort(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return DateFormat('d MMM', locale).format(parsed);
  }

  String dateTime(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return DateFormat('d MMM y, HH:mm', locale).format(parsed);
  }

  String time(String? iso) {
    final parsed = _parse(iso);
    if (parsed == null) return '—';
    return DateFormat('HH:mm', locale).format(parsed);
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

  /// ISO date for an API query, taken in the business timezone.
  static String apiDate(DateTime moment) {
    final local = toBusiness(moment);
    return '${local.year.toString().padLeft(4, '0')}-'
        '${local.month.toString().padLeft(2, '0')}-'
        '${local.day.toString().padLeft(2, '0')}';
  }
}
