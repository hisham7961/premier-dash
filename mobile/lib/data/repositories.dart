/// What the app asks the backend for.
///
/// Thin on purpose: the backend already decided what a KPI means, which companies a person
/// may see and how a currency was converted. Re-deriving any of that on the phone would be a
/// second source of truth, and a second source of truth for money is a bug waiting for a
/// board meeting.
library;

import '../core/api_client.dart';
import '../models/exports.dart';
import '../models/records.dart';

class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// Returns either a token or a two-factor challenge; the API answers with one or the other.
  Future<Map<String, dynamic>> signIn({
    required String email,
    required String password,
    String? deviceName,
  }) => _api.post(
    '/auth/login',
    body: {'email': email, 'password': password, 'device_name': ?deviceName},
  );

  /// Exchanges the handle from a two-factor sign-in for a token.
  ///
  /// The field is `challenge_token`, which is what the server returns and what it requires
  /// back. This sent `challenge` and read `challenge`, so every account with two-factor
  /// authentication enabled was locked out of the app entirely — and the 422 surfaced as the
  /// generic "wrong code", so the owner would have concluded their authenticator was broken.
  Future<Map<String, dynamic>> twoFactor({
    required String challenge,
    String? code,
    String? recoveryCode,
  }) => _api.post(
    '/auth/login/two-factor',
    body: {'challenge_token': challenge, 'code': ?code, 'recovery_code': ?recoveryCode},
  );

  Future<SessionUser> me() async => SessionUser.from(await _api.get('/auth/me'));

  Future<void> signOut() => _api.post('/auth/logout');

  Future<void> signOutEverywhere() => _api.post('/auth/logout-all');

  Future<void> changePassword({
    required String current,
    required String next,
    required String confirmation,
  }) => _api.put(
    '/auth/password',
    body: {'current_password': current, 'password': next, 'password_confirmation': confirmation},
  );

  /// Registers this handset for push. The token comes from whatever messaging service the
  /// build is wired to; the app does not invent one, and a build with no push service simply
  /// never calls this.
  ///
  /// `token` and `device_name`, not `push_token` and `name`: the endpoint requires the first
  /// pair, so the version of this call that sent the second pair could never have registered
  /// a device at all. `locale` is sent because the push is written in the device's own
  /// language, and the server has no other way to know which that is.
  Future<Map<String, dynamic>> registerDevice({
    required String name,
    required String platform,
    required String pushToken,
    String? locale,
    String? appVersion,
    String? osVersion,
    String? deviceModel,
  }) => _api.post(
    '/auth/devices',
    body: {
      'token': pushToken,
      'platform': platform,
      'device_name': name,
      'locale': ?locale,
      'app_version': ?appVersion,
      'os_version': ?osVersion,
      'device_model': ?deviceModel,
    },
  );
}

class AnalyticsRepository {
  AnalyticsRepository(this._api);

  final ApiClient _api;

  Future<List<Company>> companies() async {
    final body = await _api.get('/companies');
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((c) => Company.from(c.cast<String, dynamic>()))
        .toList();
  }

  Future<Map<String, dynamic>> dashboard(Map<String, dynamic> query) async =>
      (await _api.get('/dashboard', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> sales(Map<String, dynamic> query) async =>
      (await _api.get('/sales', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> finance(Map<String, dynamic> query) async =>
      (await _api.get('/finance', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> inventory(Map<String, dynamic> query) async =>
      (await _api.get('/inventory', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> definitions() => _api.get('/kpis/definitions');
}

class RecordsRepository {
  RecordsRepository(this._api);

  final ApiClient _api;

  Future<Page<OrderRow>> orders(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/orders', query: query), OrderRow.from);

  Future<Map<String, dynamic>> order(int id) async =>
      (await _api.get('/orders/$id'))['data'] as Map<String, dynamic>? ?? const {};

  /// The id is the Odoo commercial partner id, not a local key: the same customer must be
  /// one record whichever company it traded with.
  Future<Page<CustomerRow>> customers(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/customers', query: query), CustomerRow.from);

  Future<Map<String, dynamic>> customer(int id, Map<String, dynamic> query) async =>
      (await _api.get('/customers/$id', query: query))['data'] as Map<String, dynamic>? ?? const {};

  /// The id is the Odoo commercial partner id, not a local key: the same supplier must be
  /// one record whichever company bought from it.
  Future<Page<SupplierRow>> suppliers(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/suppliers', query: query), SupplierRow.from);

  Future<Map<String, dynamic>> supplier(int id, Map<String, dynamic> query) async =>
      (await _api.get('/suppliers/$id', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<PurchaseOrderRow>> purchaseOrders(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/purchase-orders', query: query), PurchaseOrderRow.from);

  Future<Map<String, dynamic>> purchaseOrder(int id) async =>
      (await _api.get('/purchase-orders/$id'))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<InvoiceRow>> invoices(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/invoices', query: query), InvoiceRow.from);

  Future<Map<String, dynamic>> invoice(int id) async =>
      (await _api.get('/invoices/$id'))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<ProductRow>> products(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/products', query: query), ProductRow.from);

  Future<Map<String, dynamic>> product(int id) async =>
      (await _api.get('/products/$id'))['data'] as Map<String, dynamic>? ?? const {};

  /// One term, every kind of record this reader may open.
  ///
  /// The server decides which kinds those are and says which it skipped; the phone does not
  /// re-derive permissions, and it does not filter the answer either. Two characters is the
  /// server's floor, so the screen never sends fewer.
  Future<SearchAnswer> search(String term, {int perGroup = 5}) async =>
      SearchAnswer.from(await _api.get('/search', query: {'q': term, 'per_group': perGroup}));
}

/// What the reports screen reads in one call: the catalogue, the history, the retention.
typedef ExportCatalogue = ({
  List<ReportKind> reports,
  List<ExportRecord> recent,
  int retentionHours,
});

/// Reports: what may be run, running one, and the history of runs.
///
/// The file itself is not fetched here — [Downloads] does that, streaming it to disk. This
/// repository deals only in the records.
class ExportsRepository {
  ExportsRepository(this._api);

  final ApiClient _api;

  /// The catalogue this role may export, plus that person's recent runs.
  Future<ExportCatalogue> catalogue() async {
    final body = await _api.get('/exports');
    final data = (body['data'] as Map?)?.cast<String, dynamic>() ?? const {};
    final meta = (body['meta'] as Map?)?.cast<String, dynamic>() ?? const {};

    return (
      reports: ((data['reports'] as List?) ?? const [])
          .whereType<Map>()
          .map((r) => ReportKind.from(r.cast<String, dynamic>()))
          .toList(),
      recent: ((data['recent'] as List?) ?? const [])
          .whereType<Map>()
          .map((r) => ExportRecord.from(r.cast<String, dynamic>()))
          .toList(),
      retentionHours: meta['retention_hours'] as int? ?? 48,
    );
  }

  /// Runs a report. The server answers with the record, which may already be complete or
  /// still queued; the screen polls the history rather than assuming either.
  Future<ExportRecord> run({
    required String report,
    required String format,
    String? from,
    String? to,
    String? currency,
  }) async {
    final body = await _api.post(
      '/exports',
      body: {'report': report, 'format': format, 'from': ?from, 'to': ?to, 'currency': ?currency},
    );

    return ExportRecord.from((body['data'] as Map).cast<String, dynamic>());
  }

  /// Where a finished export's bytes are, as a path for [Downloads].
  static String downloadPath(ExportRecord export) => '/exports/download/${export.downloadToken}';
}

class NotificationsRepository {
  NotificationsRepository(this._api);

  final ApiClient _api;

  Future<Map<String, dynamic>> index({int page = 1, bool unreadOnly = false}) =>
      _api.get('/notifications', query: {'page': page, if (unreadOnly) 'unread': 1});

  Future<void> markRead({List<int>? ids}) =>
      _api.post('/notifications/read', body: {if (ids != null) 'ids': ids else 'all': true});
}
