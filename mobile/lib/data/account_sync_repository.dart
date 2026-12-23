/// The reading of one Odoo account, and the comparison of what is kept here with what that Odoo
/// answers.
///
/// Apart from [OdooAdminRepository], which only reads. Two things are begun from here, and both read
/// from Odoo: what it changed since the last reading, and a comparison. Neither writes to it.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class AccountSyncRepository {
  const AccountSyncRepository(this._api);

  final ApiClient _api;

  static const _comparison = '/admin/reconciliation';

  /// Without an [account] the server takes one and names it.
  Future<Json> status(int? account) =>
      _api.get('/admin/sync/status', query: {'connection_id': account});

  Future<Json> readNow(int account) =>
      _api.post('/admin/sync/run', body: {'connection_id': account, 'mode': 'incremental'});

  /// Whether the invoice lines of [account] are known well enough to count units. Asks Odoo nothing.
  Future<Json> invoiceLines(int account) =>
      _api.get('/admin/sync/invoice-lines', query: {'connection_id': account});

  Future<Json> comparison(int? account, List<int> companies) =>
      _api.get(_comparison, query: {'connection_id': account, 'companies': _named(companies)});

  Future<Json> compare(int account) =>
      _api.post('$_comparison/run', body: {'connection_id': account, 'confirm': true});

  /// Where the file of one comparison is fetched from.
  static String comparisonFile(int account, List<int> companies, Object? run) => Uri(
    path: '$_comparison/export',
    queryParameters: {
      'connection_id': '$account',
      if (run != null) 'run_id': '$run',
      if (companies.isNotEmpty) 'companies[]': [for (final company in companies) '$company'],
    },
  ).toString();

  /// Null and not an empty list: a request that names no company is given the ones in view.
  static List<int>? _named(List<int> companies) => companies.isEmpty ? null : companies;
}
