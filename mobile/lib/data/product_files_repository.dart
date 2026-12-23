/// Products and what each market makes of them.
///
/// Every write to a market file, and to a case, answers with the whole of it again, so a page shows
/// what is now on record instead of what it expected to be.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

class ProductFilesRepository {
  const ProductFilesRepository(this._api);

  final ApiClient _api;

  Future<Json> _record(Future<Json> answer) async => mapOf((await answer)['data']);

  Future<Json> summary([Map<String, String> view = const {}]) =>
      _record(_api.get('/legal/product-summary', query: view));

  /// Those whose missing registration or licence matters first, an answer for each Odoo account.
  Future<Json> priorities(Map<String, String> query) =>
      _api.get('/legal/product-priorities', query: query);
  Future<Json> products(Json query) => _api.get('/legal/products', query: query);
  Future<Json> product(int id) => _record(_api.get('/legal/products/$id'));
  Future<Json> batches(int product) => _record(_api.get('/legal/products/$product/batches'));

  Future<Json> open(int product, Json body) =>
      _record(_api.post('/legal/products/$product/files', body: body));

  Future<Json> recordComposition(int product, Json body) =>
      _record(_api.post('/legal/products/$product/formulations', body: body));

  Future<Json> recordClaim(int product, Json body) =>
      _record(_api.post('/legal/products/$product/claims', body: body));

  Future<Json> retireClaim(int claim) => _record(_api.post('/legal/product-claims/$claim/retire'));

  // ─── One market file ───

  Future<Json> file(int id) => _record(_api.get('/legal/product-files/$id'));

  Future<Json> update(int file, Json body) =>
      _record(_api.patch('/legal/product-files/$file', body: body));

  /// [what] is `classifications`, `documents`, `parties`, `site-certificates`, `labels`,
  /// `safety-documents` or `import-restrictions`.
  Future<Json> add(int file, String what, Json body) =>
      _record(_api.post('/legal/product-files/$file/$what', body: body));

  Future<Json> change(int file, String what, int id, Json body) =>
      _record(_api.patch('/legal/product-files/$file/$what/$id', body: body));

  Future<Json> suggestVerdict(int file, int claim, Json body) =>
      _record(_api.post('/legal/product-files/$file/claims/$claim/verdicts', body: body));

  /// `decision-request` asks a second person, `approve` carries out what they approved, `reject`
  /// needs neither.
  Future<Json> verdict(int file, int verdict, String step, [Json body = const {}]) =>
      _record(_api.post('/legal/product-files/$file/verdicts/$verdict/$step', body: body));

  // ─── Who makes them ───

  Future<Json> parties(Json query) => _api.get('/legal/product-parties', query: query);

  Future<Json> recordParty(int entity, Json body) =>
      _record(_api.post('/legal/entities/$entity/product-parties', body: body));

  Future<Json> recordSite(int party, Json body) =>
      _record(_api.post('/legal/product-parties/$party/sites', body: body));

  Future<Json> recordCertificate(int site, Json body) =>
      _record(_api.post('/legal/product-sites/$site/certificates', body: body));

  Future<Json> withdrawCertificate(int certificate, Json body) =>
      _record(_api.patch('/legal/product-site-certificates/$certificate', body: body));

  // ─── What went wrong with them ───

  Future<Json> reports(Json query) => _api.get('/legal/product-adverse-events', query: query);
  Future<Json> report(int id) => _record(_api.get('/legal/product-adverse-events/$id'));

  Future<Json> recordReport(Json body) =>
      _record(_api.post('/legal/product-adverse-events', body: body));

  Future<Json> moveReport(int id, Json body) =>
      _record(_api.patch('/legal/product-adverse-events/$id', body: body));

  /// [what] is `corrections`, `tasks` or `letters`, which answers with the letter.
  Future<Json> addToReport(int id, String what, Json body) =>
      _record(_api.post('/legal/product-adverse-events/$id/$what', body: body));

  Future<Json> recalls(Json query) => _api.get('/legal/product-recalls', query: query);
  Future<Json> recall(int id) => _record(_api.get('/legal/product-recalls/$id'));
  Future<Json> openRecall(Json body) => _record(_api.post('/legal/product-recalls', body: body));

  Future<Json> changeRecall(int id, Json body) =>
      _record(_api.patch('/legal/product-recalls/$id', body: body));

  /// [what] is `tasks`, `texts` or `letters`, which answers with the letter.
  Future<Json> addToRecall(int id, String what, Json body) =>
      _record(_api.post('/legal/product-recalls/$id/$what', body: body));

  Future<Json> recallText(int id, int text, String step, [Json body = const {}]) =>
      _record(_api.post('/legal/product-recalls/$id/texts/$text/$step', body: body));
}
