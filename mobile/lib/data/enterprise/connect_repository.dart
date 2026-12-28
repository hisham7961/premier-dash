import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// The systems a company connects: what can be connected, each account at a provider, what is read of it, and what
/// holds for all of them.
class ConnectRepository {
  const ConnectRepository(this._desk);

  final EnterpriseDesk _desk;

  int get company => _desk.companies.single;

  Future<Json> connectors() => _desk.read('connectors');

  Future<Json> connector(String key) async => mapOf((await _desk.read('connectors/$key'))['data']);

  Future<Json> accounts() => _desk.read('accounts');

  /// An account with what may be done with it, how it does, and its provider. Null under `connector` where the
  /// connector itself is gone.
  Future<Json> account(int id) async {
    final [account, life, health] = [
      for (final answer in await Future.wait([
        _desk.read('accounts/$id'),
        _desk.read('accounts/$id/life'),
        _desk.read('accounts/$id/health'),
      ]))
        mapOf(answer['data']),
    ];
    final known = rowsOf((await connectors())['data'])
        .any((one) => one['key'] == mapOf(account['provider'])['key']);

    return {
      'account': account,
      'life': life,
      'health': health,
      'connector': known ? await connector('${mapOf(account['provider'])['key']}') : null,
    };
  }

  Future<Json> begin(String provider, String name, Json settings) async => mapOf(
    (await _desk.post('accounts', {
      'provider': provider,
      'name': name,
      'settings': settings,
    }))['data'],
  );

  /// Every change is sent with the version it was read in, so that of two people the second is told.
  static Json _of(Json account, [Json more = const {}]) => {
    ...more,
    'lock_version': account['lock_version'],
  };

  Future<void> change(Json account, String name, Json settings) =>
      _desk.patch('accounts/${account['id']}', _of(account, {'name': name, 'settings': settings}));

  /// What was typed is sent once and kept nowhere on the phone.
  Future<void> giveRight(Json account, Json secrets, String? ends) => _desk.put(
    'accounts/${account['id']}/secrets',
    _of(account, {'secrets': secrets, 'ends_at': ?ends}),
  );

  /// Another right: with [isNew] for one that has ended.
  Future<Json> renew(Json account, Json secrets, String? ends, {required bool isNew}) {
    final body = _of(account, {'secrets': secrets, 'ends_at': ?ends});

    return isNew
        ? _desk.post('accounts/${account['id']}/right', body)
        : _desk.put('accounts/${account['id']}/right', body);
  }

  Future<void> takeBackRight(Json account) =>
      _desk.delete('accounts/${account['id']}/secrets', _of(account));

  Future<Json> look(Json account) => _desk.post('accounts/${account['id']}/sources');

  Future<Json> tryOut(Json account, String dataset, String? source) =>
      _desk.post('accounts/${account['id']}/test', {'dataset': dataset, 'source_id': ?source});

  Future<void> prove(Json account, Object? change, {required bool isTrial}) =>
      _desk.post('accounts/${account['id']}/proof', {'change': change, 'is_trial': isTrial});

  /// `activate`, `pause`, `resume`, `disconnect`, `retire`.
  Future<void> move(Json account, String how, [Json more = const {}]) =>
      _desk.post('accounts/${account['id']}/$how', _of(account, more));

  Future<void> allow(Json account, List<Object?> rights) =>
      _desk.post('accounts/${account['id']}/rights', _of(account, {'rights': rights}));

  Future<void> askBudget(Json account, String amount, String why) =>
      _desk.post('accounts/${account['id']}/budget', {'amount': amount, 'why': why});

  Future<Json> version(Json account, Object? version) async =>
      mapOf((await _desk.read('accounts/${account['id']}/versions/$version'))['data']);

  Future<void> moveVersion(Json account, Object? version, Object? digest) => _desk.put(
    'accounts/${account['id']}/version',
    _of(account, {'version': version, 'digest': digest}),
  );

  Future<void> backVersion(Json account) =>
      _desk.delete('accounts/${account['id']}/version', _of(account));

  /// What the sources of it say that its connector has no word for.
  Future<List<Json>> words(int account) async =>
      rowsOf((await _desk.read('accounts/$account/words'))['data']);

  /// What one of them means goes into the next version of a connector written here, as a proposal.
  Future<void> means(int account, Json word, Object? means) =>
      _desk.post('accounts/$account/words/${word['id']}', {'means': means});

  Future<Json> source(int id) async => mapOf((await _desk.read('sources/$id'))['data']);

  Future<void> give(
    Json source, {
    required int company,
    required String zone,
    String? currency,
    bool isAnother = false,
    int? goesOnFrom,
  }) => _desk.put('sources/${source['id']}/company', {
    'company_id': company,
    'zone': zone,
    'currency': currency,
    'is_another': isAnother,
    'goes_on_from': ?goesOnFrom,
  });

  Future<void> takeSource(Json source) => _desk.delete('sources/${source['id']}/company');

  Future<Json> streams(Object? source) => _desk.read('sources/$source/streams');

  static String _stream(Object? source, Json stream) =>
      'sources/$source/streams/${mapOf(stream['dataset'])['code']}';

  Future<void> choose(
    Object? source,
    Json stream, {
    required bool isOn,
    int? every,
    String? from,
  }) => _desk.put(_stream(source, stream), {
    'is_on': isOn,
    'every_minutes': isOn ? every : null,
    'from_day': isOn ? from : null,
  });

  Future<void> ask(Object? source, Json stream, Json what) =>
      _desk.post('${_stream(source, stream)}/runs', what);

  Future<void> readAgain(Object? source, Json stream, Json span) =>
      _desk.post('${_stream(source, stream)}/replay', span);

  Future<Json> runs(Map<String, String> of, int page) =>
      _desk.read('runs', {...of, 'page': '$page'});

  Future<void> stopRun(Json run) => _desk.put('runs/${run['id']}/stop');

  Future<void> goOnRun(Json run) => _desk.delete('runs/${run['id']}/stop');

  Future<Json> refused(Map<String, String> of, int page) =>
      _desk.read('refused-rows', {'state': 'open', ...of, 'page': '$page'});

  Future<void> play(Json row) => _desk.post('refused-rows/play', {
    'ids': [row['id']],
  });

  Future<void> leaveOut(Json row, String why) =>
      _desk.post('refused-rows/${row['id']}/give-up', {'why': why});

  Future<Json> hosts() => _desk.read('hosts');

  Future<void> nameHost(String host, String why) => _desk.post('hosts', {'host': host, 'why': why});

  Future<void> decideHost(Json host, {required bool approve}) =>
      _desk.put('hosts/${host['id']}/decision', {'approve': approve});

  Future<void> dropHost(Json host) => _desk.delete('hosts/${host['id']}');

  Future<Json> stops() => _desk.read('reading-stops');

  Future<void> stop(Json what) => _desk.post('reading-stops', what);

  EnterpriseDesk get _everywhere => EnterpriseDesk.ofTheCenter(_desk.api);

  /// One provider, or everything where none is named, for every company there is and will be.
  Future<void> stopEverywhere(Json what) => _everywhere.put('reading-stops', what);

  Future<void> goOnEverywhere(Object? provider) =>
      _everywhere.delete('reading-stops', {'provider': ?provider});

  /// What is behind meanwhile, before it goes on.
  Future<List<Json>> beforeGoingOn(Json stop) async =>
      rowsOf((await _desk.read('reading-stops/${stop['id']}/look'))['data']);

  Future<void> goOn(Json stop, String why) =>
      _desk.post('reading-stops/${stop['id']}/end', {'why': why});

  Future<Json> keeping() => _desk.read('keeping');

  /// [days] is a whole number, null where it is kept as usual, or what was typed and is none: the server refuses it.
  Future<void> keep(Json row, Object? days, String why) =>
      _desk.put('keeping/${row['dataset']}', {'days': days, 'why': why});

  Future<int> forget(String kind, String value) async =>
      idOf(mapOf((await _desk.post('forget', {'kind': kind, 'value': value}))['data'])['rows']);

  Future<Json> holders() async => mapOf((await _desk.read('holders'))['data']);
}
