/// What the app asks the backend for.
///
/// Thin on purpose: the backend already decided what a KPI means, which companies a person
/// may see and how a currency was converted. Re-deriving any of that on the phone would be a
/// second source of truth, and a second source of truth for money is a bug waiting for a
/// board meeting.
library;

import '../core/api_client.dart';
import '../models/records.dart';

class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// Returns either a token or a two-factor challenge; the API answers with one or the other.
  Future<Map<String, dynamic>> signIn({
    required String email,
    required String password,
    String? deviceName,
  }) =>
      _api.post('/auth/login', body: {
        'email': email,
        'password': password,
        'device_name': ?deviceName,
      });

  Future<Map<String, dynamic>> twoFactor({
    required String challenge,
    String? code,
    String? recoveryCode,
  }) =>
      _api.post('/auth/login/two-factor', body: {
        'challenge': challenge,
        'code': ?code,
        'recovery_code': ?recoveryCode,
      });

  Future<SessionUser> me() async => SessionUser.from(await _api.get('/auth/me'));

  Future<void> signOut() => _api.post('/auth/logout');

  Future<void> signOutEverywhere() => _api.post('/auth/logout-all');

  Future<void> changePassword({
    required String current,
    required String next,
    required String confirmation,
  }) =>
      _api.put('/auth/password', body: {
        'current_password': current,
        'password': next,
        'password_confirmation': confirmation,
      });

  /// Registers this handset for push. The token comes from whatever messaging service the
  /// build is wired to; the app does not invent one, and a build with no push service simply
  /// never calls this.
  Future<Map<String, dynamic>> registerDevice({
    required String name,
    required String platform,
    required String pushToken,
  }) =>
      _api.post('/auth/devices', body: {
        'name': name,
        'platform': platform,
        'push_token': pushToken,
      });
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

  Future<Page<InvoiceRow>> invoices(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/invoices', query: query), InvoiceRow.from);

  Future<Map<String, dynamic>> invoice(int id) async =>
      (await _api.get('/invoices/$id'))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<ProductRow>> products(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/products', query: query), ProductRow.from);

  Future<Map<String, dynamic>> product(int id) async =>
      (await _api.get('/products/$id'))['data'] as Map<String, dynamic>? ?? const {};
}

class NotificationsRepository {
  NotificationsRepository(this._api);

  final ApiClient _api;

  Future<Map<String, dynamic>> index({int page = 1, bool unreadOnly = false}) =>
      _api.get('/notifications', query: {'page': page, if (unreadOnly) 'unread': 1});

  Future<void> markRead({List<int>? ids}) =>
      _api.post('/notifications/read', body: {if (ids != null) 'ids': ids else 'all': true});
}
