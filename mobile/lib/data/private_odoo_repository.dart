/// The way to an Odoo inside the company's own network, as far as a phone goes: how it stands, and its end.
///
/// Asking for one, approving, testing and opening belong at a desk, where the certificate and the address
/// are at hand. Ending one does not wait for a desk. Nothing here reaches an Odoo.
library;

import '../core/api_client.dart';
import '../models/json.dart';

class PrivateOdooRepository {
  PrivateOdooRepository(this._api);

  final ApiClient _api;

  static String _of(int accountId) => '/admin/odoo/$accountId/private-destination';

  Future<PrivateOdoo> read(int accountId) async =>
      PrivateOdoo(mapOf((await _api.get(_of(accountId)))['data']));

  Future<PrivateOdoo> close(int accountId) async =>
      PrivateOdoo(mapOf((await _api.delete(_of(accountId)))['data']));
}

class PrivateOdoo {
  PrivateOdoo(this._said);

  final Map<String, dynamic> _said;

  Map<String, dynamic> get _request => mapOf(_said['request']);

  bool get serverAllows => mapOf(_said['server'])['allows'] == true;

  bool get mayClose => mapOf(_said['may'])['close'] == true;

  /// What stands: `closed` too where a way is on record and the server allows none, because nothing goes through it.
  String get state {
    final said = _request['state'] as String? ?? 'closed';

    return said == 'open' && !serverAllows ? 'closed' : said;
  }

  bool get isOpen => state == 'open';

  bool get isOnRecord =>
      _request.isNotEmpty && !const {'closed', 'expired'}.contains(_request['state']);

  String? get host => _request['host'] as String?;

  List<String> get addresses => [
    for (final one in _request['addresses'] as List? ?? const []) '$one',
  ];

  /// Who last acted on it and when: whoever closed it, or opened it, or approved it, or asked for it.
  ({String act, String? by, String at})? get lastAct {
    for (final act in const ['closed', 'opened', 'approved', 'requested']) {
      final one = mapOf(_request[act]);
      if (one['at'] case final String at) {
        return (act: act, by: one['by'] as String?, at: at);
      }
    }

    return null;
  }
}
