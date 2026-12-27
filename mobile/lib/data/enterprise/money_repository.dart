import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// Where the money of a company does not agree, the way of one record through it, and what a person decides
/// about both. Nothing of it changes anything in Odoo or at a provider.
class MoneyRepository {
  const MoneyRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> cases(Map<String, String> narrowed, int page) =>
      _desk.read('cases', {...narrowed, 'page': '$page'});

  Future<Json> one(int id) async => mapOf((await _desk.read('cases/$id'))['data']);

  Future<void> look() => _desk.post('cases/look');

  Future<void> accept(Json one, String why) =>
      _desk.post('cases/${one['id']}/accept', {'why': why, 'lock_version': one['lock_version']});

  Future<Json> tolerances() async => mapOf((await _desk.read('cases/tolerances'))['data']);

  Future<void> propose(Json rule, Json amount, String percent, String why) =>
      _desk.post('cases/tolerances', {
        'kind': rule['key'],
        'amount': amount['amount'],
        'currency': amount['currency'],
        if (percent.isNotEmpty) 'percent': percent,
        'why': why,
      });

  /// Answered with exactly what was read, and refused where it has moved since.
  Future<void> answer(Json request, String note, {required bool yes}) => _desk.post(
    'cases/requests/${request['id']}/${yes ? 'approve' : 'refuse'}',
    {'seen_digest': request['digest'], if (note.isNotEmpty) 'note': note},
  );

  Future<List<Json>> find(String number) async =>
      rowsOf((await _desk.read('money/find', {'number': number}))['data']);

  Future<Json> agreed() => _desk.read('money/agreed');

  Future<Json> way(String kind, String origin, String key) async => mapOf(
    (await _desk.read(
      'money/way/$kind/${Uri.encodeComponent(origin)}/${Uri.encodeComponent(key)}',
    ))['data'],
  );

  /// [choice] says which end of the way it stands on.
  Future<void> tie(Json side, Json choice, String why) => _desk.post('money/ties', {
    'from': _end(choice['end'] == 'to' ? side : choice),
    'to': _end(choice['end'] == 'to' ? choice : side),
    'why': why,
  });

  Future<void> confirm(Json tie, String why) =>
      _desk.post('money/ties/${tie['id']}/confirm', {'why': why});

  Future<void> undo(Json tie, String why) =>
      _desk.post('money/ties/${tie['id']}/undo', {'why': why});

  static Json _end(Json side) => {
    'kind': mapOf(side['kind'])['key'],
    'origin': side['origin'],
    'key': side['key'],
  };
}
