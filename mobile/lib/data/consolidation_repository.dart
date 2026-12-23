/// The books of several companies added together, as the server keeps them: the groups there are, and
/// everything of one of them.
///
/// No request names the companies in view. A group is what it is, whatever is chosen elsewhere.
library;

import '../core/api_client.dart';
import '../models/consolidation.dart';
import '../models/json.dart';
import '../models/papers.dart';

const _root = '/finance/consolidation';

class GroupsRepository {
  const GroupsRepository(this._api);

  final ApiClient _api;

  /// The companies and the currencies there are, and every choice the forms offer with its words.
  Future<Json> options() async => mapOf((await _api.get('$_root/options'))['data']);

  /// All of them, those put away too: the page says how many there are.
  Future<List<Json>> all() async =>
      rowsOf((await _api.get('$_root/groups', query: const {'archived': 1}))['data']);

  Future<Json> open(Json group) async =>
      mapOf((await _api.post('$_root/groups', body: group))['data']);
}

/// Everything of one group. An act answers with what it was about as it now stands.
class GroupRepository {
  const GroupRepository(this._api, this.id);

  final ApiClient _api;
  final int id;

  String get _here => '$_root/groups/$id';

  Future<Json> _one(Future<Json> answer) async => mapOf((await answer)['data']);

  Future<Json> group() => _one(_api.get(_here));

  Future<Json> rename(Json names) => _one(_api.put(_here, body: names));

  Future<void> putAway() => _api.post('$_here/archive');

  Future<void> addCompany(int company) =>
      _api.post('$_here/companies', body: {'company_id': company});

  Future<void> removeCompany(int company) => _api.delete('$_here/companies/$company');

  // ─── What one person writes and another approves ───

  Future<Json> papers(GroupPart kind, {int page = 1}) =>
      _api.get('$_here/${kind.name}', query: {'page': page});

  Future<Json> paper(GroupPart kind, int paper) => _one(_api.get('$_here/${kind.name}/$paper'));

  Future<Json> begin(GroupPart kind, Json paper) =>
      _one(_api.post('$_here/${kind.name}', body: paper));

  /// What is sent replaces the whole paper.
  Future<Json> change(GroupPart kind, int paper, Json whole) =>
      _one(_api.put('$_here/${kind.name}/$paper', body: whole));

  Future<void> drop(GroupPart kind, int paper) => _api.delete('$_here/${kind.name}/$paper');

  Future<Json> putUp(GroupPart kind, int paper, Json note) =>
      _one(_api.post('$_here/${kind.name}/$paper/put-up', body: note));

  Future<Json> takeBack(GroupPart kind, int paper, Json note) =>
      _one(_api.post('$_here/${kind.name}/$paper/take-back', body: note));

  /// Decides on what was read: [seen] is the digest of what stood on the screen.
  Future<Json> decide(
    GroupPart kind,
    int paper, {
    required bool approve,
    required Object? seen,
    String? note,
  }) => _one(
    _api.post(
      '$_here/${kind.name}/$paper/${approve ? 'approve' : 'refuse'}',
      body: {'seen_digest': seen, 'note': ?note},
    ),
  );

  /// The accounts of one company, each with where it stands among the group's. All of them at once.
  Future<Json> accountsOf(int chart, int company) =>
      _api.get('$_here/charts/$chart/accounts', query: {'company_id': company});

  /// Puts one account of a company on an account of the group, or on none.
  Future<void> place(int chart, {required int company, required int account, String? on}) =>
      _api.put(
        '$_here/charts/$chart/placings',
        body: {
          'placings': [
            {'company_id': company, 'account_odoo_id': account, 'account_code': on},
          ],
        },
      );

  /// Drafts the entry that undoes an approved one.
  Future<Json> reverse(int entry, Json why) =>
      _one(_api.post('$_here/entries/$entry/reverse', body: why));

  // ─── Dealings between companies of the group ───

  Future<Json> matches(Json narrowed) => _api.get('$_here/matches', query: narrowed);

  Future<Json> match(int match) => _one(_api.get('$_here/matches/$match'));

  /// Documents with nothing on the other side.
  Future<Json> alone(Json span) => _api.get('$_here/matches/alone', query: span);

  Future<Json> findMatches(Json span) => _one(_api.post('$_here/matches/find', body: span));

  /// Verifying sends back what was on the screen: [seen] is the digest of the two as they were shown.
  Future<Json> decideOn(int match, String state, {Object? seen, String? note}) => _one(
    _api.post(
      '$_here/matches/$match/decision',
      body: {'state': state, 'seen_digest': ?seen, 'note': ?note},
    ),
  );

  /// `{done: [], left: [{id, reasons}]}`: some of them can be out of date by now. [seen] holds the
  /// digest of each by its number.
  Future<Json> decideOnAll(List<int> matches, String state, {Json? seen, String? note}) => _one(
    _api.post(
      '$_here/matches/decisions',
      body: {'ids': matches, 'state': state, 'seen_digests': ?seen, 'note': ?note},
    ),
  );

  /// Contacts in the books that may be a company of the group, and what was said of each.
  Future<Json> contacts() => _api.get('$_here/matches/contacts');

  /// Says which company of the group a contact is, or with null that it is none.
  Future<void> settleContact(int contact, {required int? company, required String note}) =>
      _api.post(
        '$_here/matches/contacts',
        body: {'contact_id': contact, 'company_id': company, 'note': note},
      );

  Future<Json> putTogether({required int sold, required int bought}) =>
      _one(_api.post('$_here/matches', body: {'sold_id': sold, 'bought_id': bought}));

  // ─── Reports ───

  Future<Json> reports({String? kind, int page = 1}) =>
      _api.get('$_here/reports', query: {'kind': ?kind, 'page': page});

  Future<Json> askFor(Json report) => _one(_api.post('$_here/reports', body: report));

  Future<Json> report(int report) => _one(_api.get('$_here/reports/$report'));

  /// What one line was added up from.
  Future<Json> partsOf(int report, int line, Json narrowed) =>
      _api.get('$_here/reports/$report/lines/$line/parts', query: narrowed);

  /// The journal entries behind one part.
  Future<Json> entriesBehind(int report, int part, {int page = 1}) =>
      _api.get('$_here/reports/$report/parts/$part/entries', query: {'page': page});

  /// Writes a report into a file and says where it is fetched.
  Future<String> file(int report, String format) async {
    final written = await _one(
      _api.post('$_here/reports/$report/export', body: {'format': format}),
    );

    return '/exports/download/${Uri.parse('${written['download_url']}').pathSegments.last}';
  }
}
