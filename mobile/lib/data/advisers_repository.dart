/// People from outside who are let in: the advisers and their engagements, the rooms of papers, and
/// the adviser's own side of it.
///
/// Nothing here sends anything to anybody. A link is answered once, to whoever made it, and they
/// pass it on themselves.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'every_company.dart';
import 'file_source.dart';

/// What a write answered: the record as it then stands, and what is said about it beside.
typedef Answered = ({Json data, Json meta});

Future<Answered> _whole(Future<Json> answer) async {
  final said = await answer;

  return (data: mapOf(said['data']), meta: mapOf(said['meta']));
}

/// A record and what its page needs to be written with, as one row: the shared page of a record
/// keeps one thing.
Future<Json> _withMeta(Future<Json> answer) async {
  final (:data, :meta) = await _whole(answer);

  return {...data, 'meta': meta};
}

/// The people invited from outside, whichever business they work for.
class AdvisersRepository {
  const AdvisersRepository(this._api);

  final ApiClient _api;

  static const _advisers = '/legal/advisors';

  Future<Json> list() => _api.get(_advisers);
  Future<Json> one(int id) => _withMeta(_api.get('$_advisers/$id'));

  /// Answers with the link in `link`, once.
  Future<Answered> invite(Json body) => _whole(_api.post(_advisers, body: body));
  Future<Answered> renew(int id) => _whole(_api.post('$_advisers/$id/invitation', body: const {}));
  Future<void> withdraw(int id) =>
      _api.post('$_advisers/$id/invitation/withdrawal', body: const {});

  Future<void> addLicence(int id, Json body) => _api.post('$_advisers/$id/credentials', body: body);
  Future<void> removeLicence(int id, int licence, String reason) =>
      _api.post('$_advisers/$id/credentials/$licence/withdrawal', body: {'reason': reason});

  /// Says that the account is the adviser's own, and how the reader knows.
  Future<void> vouch(int id, String how) =>
      _api.post('$_advisers/$id/vouching', body: {'how': how});
  Future<void> takeVouchingBack(int id, String reason) =>
      _api.post('$_advisers/$id/vouching/withdrawal', body: {'reason': reason});
}

/// What the advisers of one business are engaged for, and what passes between them and it.
class EngagementsRepository {
  const EngagementsRepository(this._api, this.entityId);

  final ApiClient _api;

  /// Null for every company the reader may open, over which only the list is read.
  final int? entityId;

  String get _entity => '/legal/entities/$entityId';
  String _of(int id) => '$_entity/engagements/$id';

  Future<Json> list([Json query = const {}]) => listOver(_api, entityId, 'engagements', query);
  Future<Json> one(int id) => _withMeta(_api.get(_of(id)));

  /// The engagement is null where a second person has to agree first, and `meta` says so.
  Future<Answered> engage(Json body) => _whole(_api.post('$_entity/engagements', body: body));
  Future<void> end(int id, String reason) => _api.post('${_of(id)}/end', body: {'reason': reason});

  Future<Json> log(int id, {int page = 1}) =>
      _api.get('${_of(id)}/activity', query: {'page': page, 'per_page': 20});

  /// Records of one [kind] an adviser can be asked about, by a word of their name. The latest,
  /// while too little was typed to look for.
  Future<List<Json>> askable(int id, String kind, String words) async => rowsOf(
    (await _api.get(
      '${_of(id)}/askable',
      query: {'kind': kind, if (words.length > 1) 'q': words},
    ))['data'],
  );

  /// What the adviser was given to see, taken back and past ones too, and what can be given.
  Future<Json> assigned(int id) => _api.get('${_of(id)}/assignments');

  /// Records of one [kind] that can be given, by at least two letters of their name.
  Future<List<Json>> assignable(int id, String kind, String words) async => words.length < 2
      ? const []
      : rowsOf(
          (await _api.get('${_of(id)}/assignable', query: {'kind': kind, 'q': words}))['data'],
        );

  Future<void> assign(int id, Json body) => _api.post('${_of(id)}/assignments', body: body);
  Future<void> takeAssignedBack(int id, int assignment, String reason) =>
      _api.post('${_of(id)}/assignments/$assignment/end', body: {'reason': reason});

  Future<void> ask(int id, Json body) => _api.post('${_of(id)}/reviews', body: body);
  Future<void> askNoLonger(int id, int review) =>
      _api.post('${_of(id)}/reviews/$review/withdrawal', body: const {});

  Future<void> write(int id, Json body) => _api.post('${_of(id)}/notes', body: body);
  Future<void> answer(int id, int request, Json body) =>
      _api.post('${_of(id)}/requests/$request/answer', body: body);

  /// One file with what an adviser needs to start on the business. Answers with the file it made.
  Future<Json> makePack(Json body) async =>
      mapOf((await _api.post('$_entity/advisor-packs', body: body))['data']);
}

/// The rooms of papers one business opened to somebody outside.
class RoomsRepository {
  const RoomsRepository(this._api, this.entityId);

  final ApiClient _api;

  /// Null for every company the reader may open, over which only the list is read.
  final int? entityId;

  String get _rooms => '/legal/entities/$entityId/data-rooms';
  String _of(int id) => '$_rooms/$id';

  /// [document] keeps only the rooms that paper is in.
  Future<Json> list({int page = 1, int? document, Json view = const {}}) => listOver(
    _api,
    entityId,
    'data-rooms',
    {...view, 'page': page, 'per_page': 20, 'document': ?document},
  );

  Future<Json> one(int id) => _withMeta(_api.get(_of(id)));
  Future<Json> make(Json body) => _withMeta(_api.post(_rooms, body: body));
  Future<Json> change(int id, Json body) => _withMeta(_api.patch(_of(id), body: body));

  Future<Json> addPaper(int id, Json body) =>
      _withMeta(_api.post('${_of(id)}/documents', body: body));
  Future<Json> removePaper(int id, int paper) =>
      _withMeta(_api.post('${_of(id)}/documents/$paper/removal', body: const {}));

  Future<Json> release(int id, {String? until}) =>
      _withMeta(_api.post('${_of(id)}/release', body: {'until': ?until}));
  Future<Json> end(int id, String reason) =>
      _withMeta(_api.post('${_of(id)}/end', body: {'reason': reason}));

  /// Answers with the link in `link`, once.
  Future<Answered> makeLink(int id, Json body) => _whole(_api.post('${_of(id)}/links', body: body));
  Future<Json> takeLinkBack(int id, int link) =>
      _withMeta(_api.post('${_of(id)}/links/$link/revocation', body: const {}));

  Future<Json> log(int id, {int page = 1}) =>
      _api.get('${_of(id)}/activity', query: {'page': page, 'per_page': 20});

  /// Whether the files on record are still those that were put in, and what a file with this
  /// digest is to the room.
  Future<Json> proof(int id, {String? digest}) =>
      _withMeta(_api.get('${_of(id)}/proof', query: {'sha256': ?digest}));
}

/// The adviser's own side of one engagement. Whoever works here is not answered at all.
class PortalRepository {
  const PortalRepository(this._api, this.entityId);

  final ApiClient _api;
  final int entityId;

  String get _portal => '/legal/portal/entities/$entityId';

  Future<Json> show() => _withMeta(_api.get(_portal));

  /// All that was ever asked of them, and all they ever asked: what waits first.
  Future<Json> reviews() => _api.get('$_portal/reviews');
  Future<Json> requests() => _api.get('$_portal/requests');

  Future<Json> log({int page = 1}) =>
      _api.get('$_portal/activity', query: {'page': page, 'per_page': 20});

  /// A room of papers that was assigned to them, and where a copy of one of its papers is fetched.
  Future<Json> room(int id) => _withMeta(_api.get('$_portal/rooms/$id'));
  String roomCopy(int id, int paper) => '$_portal/rooms/$id/documents/$paper/copy';

  Future<Json> review(int id) => _withMeta(_api.get('$_portal/reviews/$id'));
  String reviewFile(int id) => '$_portal/reviews/$id/file';

  /// [way] is `verdict`, which is an opinion, or `rule-signature` and `report-approval`, which put
  /// the adviser's name under it.
  Future<void> answer(int id, String way, Json body) =>
      _api.post('$_portal/reviews/$id/$way', body: body);

  Future<Json> notes() => _api.get('$_portal/notes');
  Future<void> write(Json body) => _api.post('$_portal/notes', body: body);
  Future<void> mark(int note, {required bool privileged}) =>
      _api.post('$_portal/notes/$note/mark', body: {'privileged': privileged});

  Future<void> ask(Json body) => _api.post('$_portal/requests', body: body);
  Future<void> close(int request) =>
      _api.post('$_portal/requests/$request/closure', body: const {});

  Future<Json> papers() => _api.get('$_portal/documents');
  String paperFile(int id) => '$_portal/documents/$id/download';

  /// A report that was handed over as a file, where a copy of it may be taken.
  String reportFile(int id) => '$_portal/reports/$id/file';

  /// Answers whether the very same file was on record already.
  Future<bool> bring(ChosenFile file, Json fields) async {
    final answer = await _api.upload(
      '$_portal/documents',
      field: 'file',
      filePath: file.path,
      filename: file.name,
      fields: fieldsOf(fields),
    );
    await file.forget();

    return mapOf(answer['meta'])['was_here_already'] == true;
  }
}
