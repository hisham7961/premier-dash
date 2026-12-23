/// How this business runs the center: its own settings, the parts that are on, what is said about each
/// company's tax, and what each account of its books is for.
///
/// All of it is kept by this platform and none of it is written to Odoo. A change of somebody's tax,
/// or of a tax register, waits until another person agrees, and the answer to it says so in
/// `meta.waits`.
library;

import '../core/api_client.dart';
import '../models/papers.dart' show Json;

class TaxSettingsRepository {
  const TaxSettingsRepository(this._api);

  /// Where a change that waits is read and decided, by whoever works with tax.
  static const changes = '/tax/changes';

  final ApiClient _api;

  /// Every company whose tax this reader may read, whichever are chosen at the top.
  Future<Json> settings() => _api.get('/tax/settings');

  /// Where the books of a period and these settings disagree, for the companies that are chosen.
  Future<Json> disagreements(Json period) => _api.get('/tax/consistency', query: period);

  /// Whether a company is registered and how its tax is divided. [body] always says both.
  Future<Json> change(int company, Json body) => _api.put('/tax/settings/$company', body: body);

  /// The line of a return a tax is reported on, or null, which takes the decision back.
  Future<Json> decide(int tax, Json body) => _api.put('/tax/taxes/$tax/category', body: body);
}

class CenterSettingsRepository {
  const CenterSettingsRepository(this._api);

  final ApiClient _api;

  Future<Json> settings() => _api.get('/legal/settings');

  /// [body] says only what changes.
  Future<Json> change(Json body) => _api.patch('/legal/settings', body: body);

  /// Turns a part of the center on or off, or takes back what was decided about it.
  Future<Json> decide(String part, Json body) => _api.put('/legal/modules/$part', body: body);

  /// What stays owed where a register is turned off, company by company, read before that is decided.
  Future<Json> staysOwed(String part, Json whom) =>
      _api.get('/legal/modules/$part/stays', query: whom);
}

/// What each account of a company's books is for, where no type of Odoo's says it.
class AccountRolesRepository {
  const AccountRolesRepository(this._api);

  final ApiClient _api;

  /// The accounts of one company that could have a role, or of the first of those chosen at the top.
  Future<Json> roles(int? company) =>
      _api.get('/admin/account-roles', query: {'company_id': ?company});

  /// Null takes back the role an account has.
  Future<Json> give(int account, String? role) =>
      _api.patch('/admin/account-roles/$account', body: {'role': role});
}
