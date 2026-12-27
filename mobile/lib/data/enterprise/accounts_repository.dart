import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// The accounts of a company at its banks, and what a person says of the money there. Nothing of it moves any,
/// and nothing changes at the bank or in Odoo.
class AccountsRepository {
  const AccountsRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> accounts() async => mapOf((await _desk.read('treasury/accounts'))['data']);

  /// [narrowed] holds `account`, `movement` and `state`, which is `said` for those a person said something of.
  Future<Json> movements(Map<String, String> narrowed, int page) =>
      _desk.read('treasury/movements', {
        for (final MapEntry(:key, :value) in narrowed.entries)
          if (key != 'state' && value.isNotEmpty) key: value,
        if (narrowed['state'] == 'said') 'said': '1',
        'page': '$page',
      });

  Future<void> restrict(Json account, Json said) =>
      _desk.post('treasury/accounts/${account['id']}/restrictions', said);

  Future<void> release(Json restriction, String why) => _desk.post(
    'treasury/restrictions/${restriction['id']}/end',
    {'why': why, 'lock_version': restriction['lock_version']},
  );

  Future<void> connect(Json account, String? journal) =>
      _desk.post('treasury/accounts/${account['id']}/journal', {'journal': journal});

  Future<void> say(Json movement, Json said) =>
      _desk.post('treasury/movements/${movement['id']}/said', said);

  Future<void> takeBack(Json movement) =>
      _desk.post('treasury/movements/${movement['id']}/said/undo');
}
