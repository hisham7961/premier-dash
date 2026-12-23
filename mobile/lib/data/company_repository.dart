/// One company's own record: what is written in it, who says so, and what may be written next.
///
/// Nothing here is worked out on the phone. A date, a share or an amount travels as it was typed,
/// and what may not be written is refused by the server.
library;

import '../core/api_client.dart';
import '../models/papers.dart' show Json, fieldsOf, rowsOf;
import 'file_source.dart';

class CompanyRepository {
  const CompanyRepository(this._api, this.entityId);

  final ApiClient _api;
  final int entityId;

  String get _company => '/legal/entities/$entityId';

  Future<Json> _data(Future<Json> answer) async => (await answer)['data'] as Json;

  // ─── What is on record ───

  /// Where the company stands: every part of its record, what each lacks, what its books say. [on] a
  /// day that is past, written `2026-03-31`, it is the record as it holds for that day.
  Future<Json> twin({String? on}) => _data(_api.get('$_company/twin', query: {'as_of': ?on}));

  /// Everything that was written in its record, newest first: what each particular says now and what
  /// it said before. [subject] narrows it to one part of the record.
  Future<Json> changes({String subject = '', int page = 1}) => _api.get(
    '$_company/changes',
    query: {if (subject.isNotEmpty) 'subject': subject, 'page': '$page', 'per_page': '25'},
  );

  /// Where its books in Odoo show it buying and selling, beside where its record says it does.
  Future<Json> footprint() => _data(_api.get('$_company/footprint'));

  /// The kinds of fact with their fields, and what else a form offers.
  Future<Json> kinds() => _api.get('/legal/fact-keys');

  /// Every fact of the company, those that no longer hold included.
  Future<List<Json>> facts() async =>
      rowsOf((await _api.get('$_company/facts', query: {'history': '1'}))['data']);

  /// Its places of work, closed ones included, and the warehouses one can stand for.
  Future<Json> places() => _api.get('$_company/establishments', query: {'history': '1'});

  /// Whom it is registered with, those that ended included. `meta` says which of them this reader
  /// keeps, and which changes wait for somebody else to agree.
  Future<Json> registrations() => _api.get('$_company/registrations', query: {'history': '1'});

  /// Who owns it, how much of it is accounted for, and who is behind the owners.
  Future<Json> ownership({String? on}) =>
      _data(_api.get('$_company/ownership', query: {'as_of': ?on}));

  Future<Json> capital({String? on}) => _data(_api.get('$_company/capital', query: {'as_of': ?on}));

  /// Who may sign for it and who acts on its behalf, by a decision on record.
  Future<List<Json>> authorities({String? on}) async =>
      rowsOf((await _api.get('$_company/authorities', query: {'as_of': ?on}))['data']);

  /// Being formed, being closed, and what a bank was asked.
  Future<Json> lifecycle() => _api.get('$_company/lifecycle');

  /// Whose business passed to whom, and in `meta` the ways in which it can.
  Future<Json> successions() => _api.get('$_company/successions');

  /// Everything that happened to it, newest first.
  Future<Json> timeline() => _api.get('$_company/timeline');

  Future<Json> standing() => _data(_api.get('$_company/governance-standing'));

  Future<List<Json>> decisions({String? state}) async => rowsOf(
    (await _api.get('$_company/governance-acts', query: {'record_state': ?state}))['data'],
  );

  Future<Json> decision(int id) => _data(_api.get('$_company/governance-acts/$id'));

  // ─── What a form offers ───

  Future<List<Json>> jurisdictions() async =>
      rowsOf((await _api.get('/legal/jurisdictions'))['data']);

  /// What the law asks of the form this company has, and the forms the rules of its place describe.
  Future<Json> formOfCompany() => _data(_api.get('$_company/form-of-company'));

  Future<List<Json>> authoritiesOf(int jurisdiction) async =>
      rowsOf((await _data(_api.get('/legal/jurisdictions/$jurisdiction')))['authorities']);

  /// The company's own documents whose title holds these words.
  Future<List<Json>> documents(String words) async => rowsOf(
    (await _api.get('$_company/documents', query: {if (words.isNotEmpty) 'q': words}))['data'],
  );

  // ─── Entering it ───

  /// How far its record has been gone through, part by part, and what each part still lacks.
  Future<Json> entering() => _data(_api.get('$_company/onboarding'));

  /// Says of one part that it was gone through, or that it waits for something.
  Future<Json> sayOfPart(String part, String state, {String? note}) =>
      _data(_api.patch('$_company/onboarding', body: {'step': part, 'state': state, 'note': note}));

  Future<Json> finishEntering() => _data(_api.post('$_company/onboarding/finish'));

  // ─── What comes in from a file ───

  Future<Json> _upload(String path, ChosenFile file, [Json said = const {}]) => _data(
    _api.upload(
      path,
      field: 'file',
      filePath: file.path,
      filename: file.name,
      fields: fieldsOf(said),
    ),
  );

  /// Where a file goes, by what it holds: `facts`, `evidence` or `duties`.
  String _fileOf(String holds) =>
      '$_company/${holds == 'duties' ? 'obligations' : holds}/from-file';

  /// The columns such a file has, and what may stand in them.
  Future<Json> fileNeeds(String holds) => _data(_api.get(_fileOf(holds)));

  /// Every row of the file, as the record it would become or with what is wrong with it. Nothing of
  /// it is kept. [columns] is what was said of those whose heading does not tell what they are, by
  /// the letter above each.
  Future<Json> lookAtFile(
    String holds,
    ChosenFile file, [
    Map<String, String> columns = const {},
  ]) => _upload('${_fileOf(holds)}/look', file, _byLetter(columns));

  /// Takes in the file that was looked at, read as it was then. The digest says that it is still the
  /// same one.
  Future<Json> takeFile(
    String holds,
    ChosenFile file,
    String digest, [
    Map<String, String> columns = const {},
  ]) => _upload(_fileOf(holds), file, {'file_sha256': digest, ..._byLetter(columns)});

  Json _byLetter(Map<String, String> columns) => {
    for (final MapEntry(key: letter, value: holds) in columns.entries) 'columns[$letter]': holds,
  };

  // ─── Its own books ───

  /// The files of books that were read for it, and where its record says they are kept.
  Future<Json> books() => _api.get('$_company/books');

  /// One file: what it adds up to, its first entries, and why a line of it could not be read.
  Future<Json> book(int id) => _data(_api.get('$_company/books/$id'));

  /// Reads a file and says what is in it. Nothing of it counts until it is approved.
  Future<Json> readBooks(ChosenFile file, Json said) => _upload('$_company/books', file, said);

  /// Puts away a file that never counted.
  Future<Json> closeBooks(int id, {String? reason}) =>
      _data(_api.post('$_company/books/$id/close', body: {'reason': ?reason}));

  /// Takes back a file that counts, or a word that nothing was booked.
  Future<Json> withdrawBooks(int id, String? reason) =>
      _data(_api.post('$_company/books/$id/withdraw', body: {'reason': reason}));

  /// Everything on its way into the books that this reader has a part in.
  Future<Json> booksInHand() => _data(_api.get('$_company/books/records'));

  /// One step of a record on its way: `hand-in`, `review`, `return`, `approve`.
  Future<Json> bookStep(int id, String step, [Json said = const {}]) =>
      _data(_api.post('$_company/books/$id/$step', body: said));

  Future<Json> changeEntry(int id, Json said) =>
      _data(_api.put('$_company/books/entries/$id', body: said));

  Future<Json> discardDraft(int id) => _api.delete('$_company/books/entries/$id');

  // ─── How far its books are known to be complete ───

  Future<Json> booksComplete({int? year}) =>
      _api.get('$_company/books/completeness', query: {'year': ?year});

  Future<Json> monthComplete(String month) =>
      _data(_api.get('$_company/books/completeness/$month'));

  /// `put-forward`, `approve` or `withdraw`.
  Future<Json> aboutMonth(String month, String act, [Json said = const {}]) =>
      _data(_api.post('$_company/books/completeness/$month/$act', body: said));

  Future<Json> expectInBooks(Json said) =>
      _data(_api.post('$_company/books/expectations', body: said));

  Future<Json> expectNoLonger(int id, Json said) =>
      _data(_api.post('$_company/books/expectations/$id/end', body: said));

  Future<Json> showBalance(Json said) => _data(_api.post('$_company/books/balances', body: said));

  Future<Json> takeBackBalance(int id, Json said) =>
      _data(_api.post('$_company/books/balances/$id/withdraw', body: said));

  Future<Json> noteGap(Json said) => _data(_api.post('$_company/books/gaps', body: said));

  /// `settle` or `accept`.
  Future<Json> aboutGap(int id, String act, Json said) =>
      _data(_api.post('$_company/books/gaps/$id/$act', body: said));

  // ─── Who may do what in them ───

  Future<Json> booksRights() => _api.get('$_company/books/rights');

  Future<Json> giveBooksRight(Json said) => _data(_api.post('$_company/books/rights', body: said));

  Future<Json> takeBooksRight(int id, Json said) =>
      _data(_api.post('$_company/books/rights/$id/revocation', body: said));

  Future<Json> sayBooksRule(Json said) => _api.post('$_company/books/rule', body: said);

  Future<Json> closeAccount(Json said) => _api.post('$_company/books/closed-accounts', body: said);

  /// One year of its own books, month by month, and the accounts anything was booked to.
  Future<Json> bookMonths({int? year}) =>
      _api.get('$_company/books/months', query: {'year': ?year});

  /// What was booked in one month, written `2026-03`: entries somebody typed, and lines from files.
  Future<Json> bookedIn(String month) =>
      _data(_api.get('$_company/books/entries', query: {'month': month}));

  /// Writes one entry. It counts once it is approved, and from then on only [reverseEntry] undoes it.
  Future<Json> bookEntry(Json said) => _data(_api.post('$_company/books/entries', body: said));

  Future<Json> reverseEntry(int id, Json said) =>
      _data(_api.post('$_company/books/entries/$id/reverse', body: said));

  /// One statement out of its own entries, over its financial year so far where no days are named, and
  /// which others there are.
  Future<Json> statement(String which, {String? from, String? to}) =>
      _api.get('$_company/books/statements/$which', query: {'from': ?from, 'to': ?to});

  /// Writes one of them into a file over the same days, and says where it is fetched.
  Future<String> statementFile(String which, Json said) async {
    final made = await _data(_api.post('$_company/books/statements/$which/export', body: said));

    return '/exports/download/${Uri.parse('${made['download_url']}').pathSegments.lastOrNull}';
  }

  /// What the checks find in its own books over those days.
  Future<Json> booksChecked({String? from, String? to}) =>
      _api.get('$_company/books/checks', query: {'from': ?from, 'to': ?to});

  /// Says that nothing was booked in some months. They are nought once that is approved.
  Future<Json> nothingBooked(Json said) =>
      _data(_api.post('$_company/books/quiet-months', body: said));

  // ─── What is written ───

  Future<Json> changeParticulars(Json said) => _api.patch(_company, body: said);

  /// Names an Odoo company as this one. Nothing is read from it before somebody confirms that.
  Future<Json> linkCompany(int id) => _api.post('$_company/companies', body: {'company_id': id});

  /// Says that an Odoo company is this one.
  Future<Json> confirmCompany(int link) => _api.post('$_company/companies/$link/verify');

  Future<Json> unlinkCompany(int link, String reason) =>
      _api.delete('$_company/companies/$link', body: {'reason': reason});

  Future<Json> writeFact(Json said) => _api.post('$_company/facts', body: said);
  Future<Json> endFact(int id, Json said) => _api.post('$_company/facts/$id/end', body: said);
  Future<Json> setFactAside(int id, Json said) =>
      _api.post('$_company/facts/$id/withdraw', body: said);
  Future<Json> checkFact(int id) => _api.post('$_company/facts/$id/verify');

  Future<Json> writePlace(Json said) => _api.post('$_company/establishments', body: said);
  Future<Json> changePlace(int id, Json said) =>
      _api.patch('$_company/establishments/$id', body: said);
  Future<Json> closePlace(int id, Json said) =>
      _api.post('$_company/establishments/$id/close', body: said);
  Future<Json> checkPlace(int id) => _api.post('$_company/establishments/$id/verify');

  Future<Json> writeRegistration(Json said) => _api.post('$_company/registrations', body: said);
  Future<Json> changeRegistration(int id, Json said) =>
      _api.patch('$_company/registrations/$id', body: said);
  Future<Json> checkRegistration(int id) => _api.post('$_company/registrations/$id/verify');

  // ─── Forming it, closing it, and who has it ───

  Future<Json> openCase(Json said) => _api.post('$_company/lifecycle/cases', body: said);
  Future<Json> giveUpCase(int id, Json said) =>
      _api.post('$_company/lifecycle/cases/$id/give-up', body: said);
  Future<Json> assignStep(int id, Json said) =>
      _api.patch('$_company/lifecycle/stages/$id', body: said);
  Future<Json> settleStep(int id, Json said) =>
      _api.post('$_company/lifecycle/stages/$id/outcome', body: said);

  /// Enters a planned company as one that exists.
  Future<Json> promote(Json said) => _api.post('$_company/promotion', body: said);

  Future<Json> askBank(Json said) => _api.post('$_company/bank-openings', body: said);
  Future<Json> changeBankRequest(int id, Json said) =>
      _api.patch('$_company/bank-openings/$id', body: said);
  Future<Json> bankAnswered(int id, Json said) =>
      _api.post('$_company/bank-openings/$id/answer', body: said);

  Future<Json> transferShare(Json said) => _api.post('$_company/ownership/transfers', body: said);
  Future<Json> succeed(Json said) => _api.post('$_company/successions', body: said);
  Future<Json> takeBackSuccession(int id, Json said) =>
      _api.post('$_company/successions/$id/withdraw', body: said);

  // ─── What its bodies decide ───

  String _act(int id, [String what = '']) => '$_company/governance-acts/$id$what';

  /// The kinds of decision with the details each asks for, and the words a form chooses from.
  Future<Json> decisionKinds() => _api.get('/legal/governance-act-kinds');

  Future<Json> draftDecision(Json said) =>
      _data(_api.post('$_company/governance-acts', body: said));
  Future<Json> reviseDecision(int id, Json said) => _api.patch(_act(id), body: said);
  Future<Json> discardDecision(int id) => _api.delete(_act(id));

  /// Each of these needs a second person: the first request asks for it, and the second does it with
  /// the number of what they agreed to.
  Future<Json> askToRecord(int id) => _api.post(_act(id, '/recording'));
  Future<Json> recordDecision(int id, int approval) =>
      _api.post(_act(id, '/record'), body: {'approval_id': approval});
  Future<Json> askToWithdraw(int id, Json said) => _api.post(_act(id, '/withdrawal'), body: said);
  Future<Json> withdrawDecision(int id, int approval) =>
      _api.post(_act(id, '/withdraw'), body: {'approval_id': approval});
  Future<Json> askToAttest(int id, Json said) =>
      _api.post(_act(id, '/registrations/attestation'), body: said);
  Future<Json> attest(int id, int approval) =>
      _api.post(_act(id, '/registrations/attest'), body: {'approval_id': approval});
  Future<Json> askToWithdrawProof(int id, int proof, Json said) =>
      _api.post(_act(id, '/registrations/$proof/withdrawal'), body: said);
  Future<Json> withdrawProof(int id, int proof, int approval) =>
      _api.post(_act(id, '/registrations/$proof/withdraw'), body: {'approval_id': approval});

  /// Says that [successor] stands in the place of this one.
  Future<Json> markReplaced(int id, int successor, Json said) =>
      _api.post(_act(id, '/supersession'), body: {'successor_act_id': successor, ...said});
  Future<Json> ledTo(int id, Json said) => _api.post(_act(id, '/outcome'), body: said);

  /// That an owner was paid of a dividend. It pays nobody.
  Future<Json> dividendPaid(int id, Json said) =>
      _api.post(_act(id, '/dividend-payments'), body: said);
  Future<Json> takeBackDividendPayment(int id, int payment, Json said) =>
      _api.post(_act(id, '/dividend-payments/$payment/withdraw'), body: said);
}
