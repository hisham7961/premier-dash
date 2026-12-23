/// What the audit pages ask of the server.
///
/// Two engines that stay two, as they are behind it: the checks on the records of one company a
/// legal entity answers for, and the entity's past periods, each against the rules that were in
/// force on its own dates.
library;

import '../core/api_client.dart';
import '../models/json.dart';

class AuditRepository {
  AuditRepository(this._api, this.entityId);

  final ApiClient _api;
  final int entityId;

  String get _books => '/legal/entities/$entityId/books-audit';
  String get _periods => '/legal/entities/$entityId/audit-runs';

  // ─── The books of one company ───

  /// What is open now, what every check said last, and the runs still going.
  Future<Map<String, dynamic>> books({int? companyId}) =>
      _api.get(_books, query: {'company_id': ?companyId});

  /// What one check found, as far as the reader has asked to see: [pages] pages of it.
  Future<Map<String, dynamic>> findings({
    required String check,
    required String state,
    int? companyId,
    String? year,
    int pages = 1,
  }) async {
    Future<Map<String, dynamic>> page(int number) => _api.get(
      '$_books/findings',
      query: {
        'company_id': ?companyId,
        'check': check,
        'state': state,
        if (year != null) ...{'from': '$year-01-01', 'to': '$year-12-31'},
        'page': number,
      },
    );

    final answers = [await page(1)];
    final last = (mapOf(answers.first['meta'])['last_page'] as num?)?.toInt() ?? 1;
    for (var number = 2; number <= pages && number <= last; number++) {
      answers.add(await page(number));
    }

    return {
      ...answers.last,
      'data': [for (final answer in answers) ...listOf(answer['data'])],
    };
  }

  Future<Map<String, dynamic>> finding(int id) => _api.get('$_books/findings/$id');

  Future<Map<String, dynamic>> askToPutRight(int id, Map<String, dynamic> asked) =>
      _api.post('$_books/findings/$id/remediation-requests', body: asked);

  Future<Map<String, dynamic>> explain(int id, String explanation) =>
      _api.put('$_books/findings/$id/explanation', body: {'explanation': explanation});

  Future<Map<String, dynamic>> takeBackExplanation(int id) =>
      _api.delete('$_books/findings/$id/explanation');

  /// One check asked now, about days the reader names.
  Future<Map<String, dynamic>> check(
    String check, {
    required int companyId,
    required String from,
    required String to,
  }) => _api.get('$_books/checks/$check', query: {'company_id': companyId, 'from': from, 'to': to});

  /// The last time anybody looked back over a company's books, year by year, and the day the next
  /// look would begin. No run where nobody has. One that was stopped is still the last one: what it
  /// settled is known, and the years it did not reach say so themselves.
  Future<Map<String, dynamic>> lookedBack({required int companyId}) async {
    final runs = await _api.get(
      '$_books/sweeps',
      query: {'company_id': companyId, 'span': 'history'},
    );
    final last = listOf(runs['data']).firstOrNull;
    final meta = mapOf(runs['meta']);

    return {
      'run': last is Map ? (await _api.get('$_books/sweeps/${last['id']}'))['data'] : null,
      'formed_on': meta['formed_on'],
      'may': meta['may'],
    };
  }

  Future<Map<String, dynamic>> startRun({
    required int companyId,
    required String span,
    String? from,
  }) => _api.post('$_books/sweeps', body: {'company_id': companyId, 'span': span, 'from': ?from});

  Future<Map<String, dynamic>> stopRun(int id) => _api.post('$_books/sweeps/$id/stop');

  /// Makes the file on the server. What comes back says where to fetch it.
  Future<Map<String, dynamic>> makeFile({
    required int companyId,
    required String format,
    required String state,
  }) => _api.post(
    '$_books/export',
    body: {'company_id': companyId, 'format': format, 'state': state},
  );

  // ─── Past periods against their own rules ───

  Future<Map<String, dynamic>> comparisons() => _api.get(_periods);

  /// What one comparison came to. The duties of a year stand in it only where [period] names one.
  Future<Map<String, dynamic>> comparison(int id, {String? period}) =>
      _api.get('$_periods/$id', query: {'period': ?period});

  /// [frequency] is left out where what is compared has one length of its own.
  Future<Map<String, dynamic>> startComparison({
    required String subject,
    required String to,
    String? frequency,
    String? from,
  }) => _api.post(
    _periods,
    body: {'subject': subject, 'frequency': ?frequency, 'to': to, 'from': ?from},
  );

  /// The next few periods of a tax on sales, which goes forward only while somebody is looking at
  /// it. Any other comparison is put back to work, where it had stopped.
  Future<Map<String, dynamic>> continueComparison(int id) => _api.post('$_periods/$id/passes');

  Future<Map<String, dynamic>> askAboutPeriod(int finding, Map<String, dynamic> asked) => _api.post(
    '/legal/entities/$entityId/audit-findings/$finding/remediation-requests',
    body: asked,
  );
}
