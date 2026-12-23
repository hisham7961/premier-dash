/// The papers and the letters of one legal entity, and the contracts it is writing, as the server
/// keeps them.
///
/// An act answers with the whole record as it now stands, so a page puts the answer on screen and
/// asks for nothing twice.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'every_company.dart';
import 'file_source.dart';

class PapersRepository {
  const PapersRepository(this._api, this.entityId);

  final ApiClient _api;

  /// Null for every company the reader may open. Only the two lists are read over all of them: a paper
  /// or a letter is at the address of its own.
  final int? entityId;

  String get _documents => '/legal/entities/$entityId/documents';
  String get _letters => '/legal/entities/$entityId/correspondence';

  Future<Json> _record(Future<Json> answer) async => mapOf((await answer)['data']);

  Future<Json> _upload(ChosenFile file, Json fields) async {
    final answer = await _api.upload(
      _documents,
      field: 'file',
      filePath: file.path,
      filename: file.name,
      fields: fieldsOf(fields),
    );
    await file.forget();

    return mapOf(answer['data']);
  }

  // ─── Papers ───

  Future<Json> documents(Map<String, String> filters, {int page = 1, int perPage = 25}) =>
      listOver(_api, entityId, 'documents', {...filters, 'page': page, 'per_page': perPage});

  Future<Json> document(int id) => _record(_api.get('$_documents/$id'));

  Future<Json> addDocument(ChosenFile file, Json fields) => _upload(file, fields);

  /// The number of a paper on file: filed now, or the one already there when the same file came
  /// before.
  Future<int> filed(ChosenFile file, Json fields) async {
    try {
      return idOf((await _upload(file, fields))['id']);
    } on ApiException catch (cause) {
      final same = rowsOf(cause.payload['same_file_as']).firstOrNull;
      if (cause.status != 409 || same == null) rethrow;
      await file.forget();

      return idOf(same['id']);
    }
  }

  Future<Json> amendDocument(int id, Json changes) =>
      _record(_api.patch('$_documents/$id', body: changes));

  /// One act on one paper. An act that made something else, such as an obligation, answers with
  /// that, and the paper is read again to show it.
  Future<Json> onDocument(int id, String act, [Json body = const {}]) async {
    final answer = await _record(_api.post('$_documents/$id/$act', body: body));

    return answer.containsKey('version_chain') ? answer : document(id);
  }

  Future<Json> unlink(int id, int link) => _record(_api.delete('$_documents/$id/links/$link'));

  Future<List<Json>> linkTargets(String kind) async =>
      rowsOf((await _api.get('$_documents/link-targets', query: {'kind': kind}))['data']);

  /// The words of a paper as they were read last, to choose from what a copy is to be without. The
  /// whole answer: beside them it says what stands in the way of a copy.
  Future<Json> words(int id) => _api.get('$_documents/$id/words');

  /// The copy, which is a paper of its own.
  Future<Json> makeCopy(int id, Json body) =>
      _record(_api.post('$_documents/$id/redacted-copies', body: body));

  String documentFile(int id) => '$_documents/$id/download';

  // ─── Letters ───

  Future<Json> letters(Map<String, String> filters, {int page = 1, int perPage = 25}) =>
      listOver(_api, entityId, 'correspondence', {...filters, 'page': page, 'per_page': perPage});

  Future<Json> letter(int id) => _record(_api.get('$_letters/$id'));

  Future<Json> recordLetter(Json body) => _record(_api.post(_letters, body: body));

  Future<Json> amendLetter(int id, Json changes) =>
      _record(_api.patch('$_letters/$id', body: changes));

  /// One act on one letter. Preparing an answer and revising one answer with another letter, the one
  /// that was written; asking for approval answers with the request, and the letter is read again.
  Future<Json> onLetter(int id, String act, [Json body = const {}]) async {
    final answer = await _record(_api.post('$_letters/$id/$act', body: body));

    return answer.containsKey('timeline') ? answer : letter(id);
  }

  Future<Json> decideRequirement(int id, int requirement, Json body) =>
      _record(_api.patch('$_letters/$id/requirements/$requirement', body: body));

  Future<Json> removeRequirement(int id, int requirement) =>
      _record(_api.delete('$_letters/$id/requirements/$requirement'));

  Future<Json> draft(int id, int version) => _record(_api.get('$_letters/$id/drafts/$version'));

  Future<Json> sources(int id) => _api.get('$_letters/$id/sources');

  /// A task belongs to the shared board; the letter it came from is read again.
  Future<Json> finishTask(int id, int task, Json told) async {
    await _api.patch('/legal/tasks/$task', body: {'state': 'done', ...told});

    return letter(id);
  }

  String letterFile(int id, int document) => '$_letters/$id/evidence/$document/download';

  // ─── Contracts being written ───

  String get _contracts => '/legal/entities/$entityId/contract-texts';

  /// The kinds, the languages, the usual headings, and the places that fill themselves.
  Future<Json> contractWords() async => mapOf((await _once('/legal/contract-words'))['data']);

  Future<Json> contractTexts(Map<String, String> filters, {int page = 1, int perPage = 25}) =>
      _api.get(_contracts, query: {...filters, 'page': page, 'per_page': perPage});

  Future<Json> contractText(int id) => _record(_api.get('$_contracts/$id'));

  /// The clauses of one saved version, as they were.
  Future<Json> contractVersion(int id, int version) =>
      _record(_api.get('$_contracts/$id/versions/$version'));

  Future<Json> beginContract(Json body) => _written(_api.post(_contracts, body: body));

  Future<Json> onContract(int id, String act, [Json body = const {}]) =>
      _written(_api.post('$_contracts/$id/$act', body: body));

  /// The text as it then stands, and what did not come off beside it: its words are saved and its
  /// paper was not made, say.
  Future<Json> _written(Future<Json> answer) async {
    final read = await answer;

    return {...mapOf(read['data']), 'beside': mapOf(read['meta'])['beside']};
  }

  // ─── Lists to choose from ───

  static final _lists = Expando<Map<String, Future<Json>>>();

  /// Asked once for as long as the app talks to this server. The names come in both languages, so a
  /// kind added there has its name here without a second copy of it to forget.
  Future<Json> _once(String path) {
    final kept = _lists[_api] ??= {};

    return kept[path] ??= _api.get(path).onError((Object cause, StackTrace trace) {
      kept.remove(path);
      Error.throwWithStackTrace(cause, trace);
    });
  }

  Future<Json> documentWords() async => mapOf((await _once('/legal/document-vocabulary'))['data']);

  Future<Json> letterWords() async =>
      mapOf((await _once('/legal/correspondence-vocabulary'))['data']);

  Future<List<Json>> authorities() async => rowsOf((await _once('/legal/authorities'))['data']);

  Future<List<Json>> places() async => rowsOf((await _once('/legal/jurisdictions'))['data']);

  // ─── The mailbox a company's letters could be read from ───

  Future<Json> mailboxes() => _api.get('/legal/mailboxes');

  Future<Json> authoriseMailbox(Json body) => _api.post('/legal/mailboxes', body: body);

  Future<Json> withdrawMailbox(int id) => _api.post('/legal/mailboxes/$id/withdrawal', body: {});
}
