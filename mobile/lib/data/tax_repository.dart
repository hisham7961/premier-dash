/// The tax centre of one legal entity: what each authority is owed, the registers kept beside the
/// books, where the entity is registered, and how each tax was worked out.
///
/// What is written here is a record of something people did or decided. Nothing is paid, filed or
/// sent.
library;

import '../core/api_client.dart';
import '../models/papers.dart';
import 'every_company.dart';

/// The figures a finance team keeps beside the books, each counted once somebody approved it.
enum TaxRegister {
  credits('tax-credits'),
  provisions('tax-provisions'),
  results('tax-period-results');

  const TaxRegister(this.path);

  final String path;
}

class TaxRepository {
  const TaxRepository(this._api, this.entity);

  final ApiClient _api;

  /// Null for every company the reader may open, over which what is owed and where each is registered
  /// are read, and nothing else.
  final int? entity;

  String _of(String what) => '/legal/entities/$entity/$what';

  Future<Json> _get(String what, [Json? query]) => _api.get(_of(what), query: query);
  Future<Json> _post(String what, Json body) => _api.post(_of(what), body: body);

  // ─── What is owed, paid and asked back ───

  Future<Json> settlements(Json about) => listOver(_api, entity, 'tax-settlements', about);
  Future<Json> lateness(Json about) => _get('tax-lateness', about);

  Future<Json> pay(Json body) => _post('tax-payments', body);
  Future<Json> takeBackPayment(int payment, Json body) =>
      _api.delete('/legal/tax-payments/$payment', body: body);
  Future<Json> addReceipt(int payment, Json body) =>
      _api.post('/legal/tax-payments/$payment/document', body: body);

  Future<Json> askBack(Json body) => _post('tax-refund-claims', body);
  Future<Json> addStep(int claim, Json body) =>
      _api.post('/legal/tax-refund-claims/$claim/steps', body: body);

  Future<Json> nameEntry(Json body) => _post('tax-book-entries', body);
  Future<Json> proveEntry(int entry, Json body) =>
      _api.post('/legal/tax-book-entries/$entry/document', body: body);
  Future<Json> forgetEntry(int entry, Json body) =>
      _api.delete('/legal/tax-book-entries/$entry', body: body);

  /// What changed a liability without being a payment: assessed, a penalty, reversed, cancelled or
  /// settled another way.
  Future<Json> recordChange(Json body) => _post('tax-liability-events', body);
  Future<Json> takeBackChange(int event, Json body) =>
      _api.delete('/legal/tax-liability-events/$event', body: body);

  /// Whether each tax register is turned on here, and since when, by whom and why it is not.
  Future<Json> registers() => _get('tax-registers');

  // ─── The registers ───

  Future<Json> register(TaxRegister register) => _get(register.path);
  Future<Json> propose(TaxRegister register, Json body) => _post(register.path, body);

  /// [step] is `approval`, `approve`, `reject`, `withdraw`, `supersede`, `release-approval` or
  /// `release`.
  Future<Json> step(TaxRegister register, int entry, String step, [Json body = const {}]) =>
      _api.post('/legal/${register.path}/$entry/$step', body: body);

  /// Tax that customers in other countries held back, from the documents of one period, and putting one
  /// country's on the register.
  Future<Json> heldBackAbroad(Json about) => _get('tax-withheld-abroad', about);
  Future<Json> putHeldBackAbroad(Json body) => _post('tax-withheld-abroad', body);

  /// How the losses of one tax in one place were carried on and used.
  Future<Json> losses({required String tax, required int place}) =>
      _get('tax-loss-schedule', {'tax_type': tax, 'jurisdiction_id': place});

  // ─── Where it is registered, and where it owes tax ───

  Future<Json> registrations([Json view = const {}]) =>
      listOver(_api, entity, 'tax-registrations', view);
  Future<Json> ask(Json body) => _post('tax-standing', body);

  /// [step] is `conclusion-request`, which asks a second person, or `conclusion`, which records the
  /// very words they approved.
  Future<Json> conclude(int answer, String step, Json body) =>
      _post('tax-standing/$answer/$step', body);

  // ─── How a tax was worked out ───

  Future<Json> reconciliation(Json span) => _get('tax-reconciliation', span);
  Future<Json> alternatives(Json about) => _get('tax-alternatives', about);
  Future<Json> withholding(Json about) => _get('tax-withholding', about);

  /// The other places where it is registered for a tax, each by its own rules and in its currency.
  Future<Json> abroad(Json span) => _get('taxes-abroad', span);

  Future<Json> working(Json about) => _get('tax-working', about);
  Future<Json> kept() => _get('tax-workings');
  Future<Json> keep(Json about) => _post('tax-workings', about);
}

/// A working somebody kept, which is opened by its number alone.
class KeptWorkingRepository {
  const KeptWorkingRepository(this._api);

  final ApiClient _api;

  Future<Json> opened(int id) => _api.get('/legal/tax-workings/$id');

  /// Makes the file of these figures. The answer says where it is fetched from.
  Future<Json> makeWorkpaper(int id) => _api.post('/legal/tax-workings/$id/workpaper');
}
