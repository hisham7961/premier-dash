/// The one way this app talks to the backend.
///
/// Every call carries the bearer token and asks for JSON. A 401 clears the token and tells
/// the app to return to the sign-in screen, because a dashboard showing the last session's
/// figures after the session ended is showing figures nobody is entitled to.
library;

import 'dart:async';
import 'dart:convert';

import 'package:flutter/widgets.dart' show Locale;
import 'package:http/http.dart' as http;

import '../l10n/strings.dart';
import 'env.dart';

class ApiException implements Exception {
  ApiException({
    required this.status,
    required this.code,
    required this.message,
    this.errors = const {},
    this.problems = const [],
    this.details = const [],
    this.serverContract,
    this.reauthWindowMinutes,
    this.payload = const {},
  });

  final int status;
  final String code;
  final String message;
  final Map<String, List<String>> errors;

  /// Machine keys a refusal names, when the server lists them.
  ///
  /// Distinct from [errors], which is field-to-message and is a *validation* shape. These are the
  /// reasons a domain gate turned an act down — `not_pending`, `digest_mismatch`,
  /// `needs_a_second_person` — and the whole reason they are keys rather than sentences is that a
  /// client is meant to act on them and a test is meant to assert on them. Dropping them here
  /// would leave a screen with only the generic message and nothing to say *why*.
  final List<String> problems;

  /// What each of [problems] says to a person, in both languages, where the server wrote it.
  final List<({String en, String ar})> details;

  /// Only set on a contract refusal: the number the server said it serves.
  final int? serverContract;

  /// Minutes a confirmation stays good for, when a `reauth_required` refusal said. Null
  /// where it did not, which the prompt reads as "ask without promising a duration".
  final int? reauthWindowMinutes;

  /// The whole refusal, for what a screen can act on beyond its reason: the paper already on file,
  /// or whose record it is that this reader may not open.
  final Map<String, dynamic> payload;

  bool get isUnauthenticated => status == 401;
  bool get isForbidden => status == 403;

  /// The reader may open it, and the part of the center it is in is turned off. Nothing about their
  /// account would change the answer, so it is not said as a refusal.
  bool get isTurnedOff =>
      status == 403 &&
      const {
        'not_turned_on',
        'strategy_is_off',
        'workforce_is_off',
        'enterprise_is_off',
      }.contains(code);
  bool get isValidation => status == 422;

  /// What the door for people from outside turns a request away with.
  static const _doors = {
    'outside_engagement',
    'not_assigned',
    'one_entity_at_a_time',
    'which_engagement',
    'no_engagement',
    'engagement_not_begun',
    'engagement_ended',
    'engagement_revoked',
    'no_copies',
    'turned_off',
  };

  /// Why an adviser from outside was turned away, in the server's own words: that their engagement
  /// has ended, for one. Null for every other failure.
  String? get saidAtTheDoor => _doors.contains(code) ? message : null;

  /// What the server says about something it keeps closed: which permission is missing, or why an
  /// adviser was turned away; its reasons where it lists them. Null where it said nothing that a reader could act on.
  String? get whyClosed {
    if (saidAtTheDoor case final said?) return said;
    final inArabic = payload['message_ar'];
    if (!isForbidden || inArabic == null) return null;
    final reasons = {for (final one in details) message == inArabic ? one.ar : one.en};

    return reasons.isEmpty ? message : reasons.join(' ');
  }

  /// What the server says of something that is not there, or that it does not tell this reader of. Asking again brings the
  /// same answer. Null for an address that was not found without a word about it.
  String? get saidOfNothing =>
      status == 404 && payload['message_ar'] != null && message.isNotEmpty ? message : null;

  /// The token is good; its holder has not proved who they are lately.
  ///
  /// `EnsureRecentAuthentication` answers 403 with this code before an administrative act,
  /// and the distinction from an ordinary 403 is the whole point: a refusal of authority is
  /// final and a screen says so, while this one is cleared by typing a password. Treating it
  /// as a sign-out — which a 401 would be — would throw the administrator back to the login
  /// screen for want of the password they were about to be asked for.
  bool get needsReauth => status == 403 && code == 'reauth_required';

  /// This build and the server no longer agree on the shape of a response, in one direction
  /// or the other. Either way the only honest thing to show is "update", not figures.
  bool get isContractMismatch => code == 'client_outdated' || code == 'server_outdated';
  bool get appIsTooOld => code == 'client_outdated';

  /// No network at all, as distinct from a server that answered unhappily. The difference
  /// matters on a phone: one is "you are in a lift", the other is "something is wrong".
  bool get isOffline => status == 0;

  /// The server answered and the answer was not one this build could read, or this build
  /// failed on its own account on the way. Neither is "offline" and neither is "your details
  /// were refused", and a screen that says either of those sends the reader looking in the
  /// wrong place. `malformed_response` is a body that is not JSON or not the shape promised;
  /// `client` is anything else that escaped past this layer's own failures.
  bool get isUnreadable => code == 'malformed_response' || code == 'client';

  String? fieldError(String field) => errors[field]?.first;

  @override
  String toString() => 'ApiException($status $code): $message';
}

/// How the server answered, out of whatever a question ended with: questions asked together, as in
/// `(a, b).wait`, end with what came of each. Among those, one that is closed to the reader counts
/// first, because it decides whether anything that was read before may stay. Null where [thrown] is
/// no answer of the server.
ApiException? refusalIn(Object thrown) {
  if (thrown is ApiException) return thrown;
  if (thrown is! ParallelWaitError<Object?, Object?>) return null;

  final ended = [
    for (final one in switch (thrown.errors) {
      (final Object? a, final Object? b) => [a, b],
      (final Object? a, final Object? b, final Object? c) => [a, b, c],
      final List<Object?> several => several,
      _ => const <Object?>[],
    })
      if (one is AsyncError) one.error,
  ];
  final answers = ended.whereType<ApiException>().toList();
  bool isClosed(ApiException one) =>
      one.isUnauthenticated || one.isForbidden || one.saidAtTheDoor != null;

  // What went wrong here beside an answer is no answer.
  return answers.where(isClosed).firstOrNull ??
      (answers.length == ended.length ? answers.firstOrNull : null);
}

/// An open download: where the bytes are coming from, and what the server called them.
class DownloadHandle {
  const DownloadHandle({required this.bytes, this.contentType, this.filename, this.length});

  final Stream<List<int>> bytes;
  final String? contentType;

  /// The name the server put in Content-Disposition, when it put one there.
  final String? filename;

  /// Content-Length, when the server sent one. Null is normal for a streamed response and
  /// means the progress is unknown, not that the file is empty.
  final int? length;
}

typedef Unauthenticated = void Function();
typedef ContractMismatch = void Function(ApiException error);

/// Asked when the server answers `reauth_required`: put the password prompt up, and report
/// whether the window reopened. `true` means the one request that provoked it is sent again.
///
/// A `Future<bool>` rather than a callback with a completer, because the caller is a
/// request already in flight and it has to wait on the answer before it can decide whether
/// to retry or to fail. A handler that is never registered answers `false`, which is the
/// behaviour this app had before the prompt existed: the 403 reaches the screen as itself.
typedef ReauthRequired = Future<bool> Function(ApiException error);

/// Told that the server refused what was asked for, before whoever asked is.
///
/// What somebody from outside may open can end while they have a page open, and being refused is how
/// this app hears of it. The session is read again first, so that no page says that a permission is
/// missing where an engagement has ended.
typedef Forbidden = Future<void> Function(String path);

/// Told what a policy of this platform had to say about something that went ahead.
///
/// It is said beside the answer, which may be a file with no room in it for a sentence, so it is
/// passed on here and no screen has to remember to. What a policy stopped needs nothing of the kind:
/// that is a refusal, with its reason as its message.
/// An answer came under these rights. Returns whether they were not the ones this app held, which it has
/// read again by then. Throws where that could not be read.
typedef Authority = Future<bool> Function(String mark);

typedef Advised = void Function(String message);

/// What this build was compiled against, and what the server last said it serves. The second
/// is only ever read from a response header, so it is `null` until the first answer arrives.
const String contractHeader = 'X-Premier-Contract';

class ApiClient {
  ApiClient({
    required this.baseUrl,
    required this.readToken,
    this.onUnauthenticated,
    this.onContractMismatch,
    this.onReauthRequired,
    this.onForbidden,
    this.onAuthority,
    this.onAdvised,
    http.Client? inner,
  }) : _http = inner ?? http.Client();

  /// e.g. https://dashboard.example.com/api/v1
  final String baseUrl;
  final Future<String?> Function() readToken;
  final Unauthenticated? onUnauthenticated;
  final ContractMismatch? onContractMismatch;

  /// Raises the password prompt in front of an administrative act. See [ReauthRequired].
  final ReauthRequired? onReauthRequired;
  final Forbidden? onForbidden;
  final Authority? onAuthority;
  final Advised? onAdvised;
  final http.Client _http;

  /// The language the reader is looking at, sent as X-Locale on every request. Without it
  /// the server answers in the language saved on the account, so switching the app to
  /// English would still return Arabic alert text. Settings keeps this in step.
  String locale = 'ar';

  /// The companies the reader is looking at, named on every request that does not name its own.
  ///
  /// The server answers a request that names none for the selection stored last, which a web tab
  /// may have moved: the list said one company, and a record opened from it was looked for in
  /// another and not found.
  Iterable<int> Function() readCompanies = _noCompanies;
  static Iterable<int> _noCompanies() => const [];

  /// The business an adviser from outside is at work for, named on every request of the legal center
  /// that names none. They are held to one engagement at a time, and a request that is about nobody
  /// in particular would be about all of them. Null for whoever works here.
  int? Function() readEngagement = _noEngagement;
  static int? _noEngagement() => null;

  /// The contract the server reported on its last answer. Shown in Settings next to the
  /// build's own number, so a mismatch can be read off the screen rather than guessed at.
  int? serverContract;

  static const _timeout = Duration(seconds: 25);

  /// A file on a handset's network is not a query: ten megabytes over a poor connection
  /// takes longer than any answer this app waits on, and cutting it off at 25 seconds would
  /// fail uploads that were going to succeed.
  static const _uploadTimeout = Duration(minutes: 3);

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) =>
      _send('GET', path, query: query);

  Future<Map<String, dynamic>> post(String path, {Map<String, dynamic>? body}) =>
      _send('POST', path, body: body);

  Future<Map<String, dynamic>> put(String path, {Map<String, dynamic>? body}) =>
      _send('PUT', path, body: body);

  Future<Map<String, dynamic>> patch(String path, {Map<String, dynamic>? body}) =>
      _send('PATCH', path, body: body);

  Future<Map<String, dynamic>> delete(String path, {Map<String, dynamic>? body}) =>
      _send('DELETE', path, body: body);

  /// Opens a file download: the bytes as a stream, with the token attached.
  ///
  /// A stream, not a `List<int>`. An export of a year of invoices is a workbook of tens of
  /// megabytes, and holding one whole in memory on a phone that is also holding a map, a
  /// camera roll and a browser is how an app gets killed by the operating system halfway
  /// through a download. The caller writes the chunks to disk as they arrive.
  ///
  /// The token goes in a header and never in the URL, so nothing that leaves the app through
  /// a share sheet can carry it.
  Future<DownloadHandle> openDownload(String path) =>
      _guarded(path, () => _withReauth(() => _openDownload(path)));

  Future<DownloadHandle> _openDownload(String path, {bool again = false}) async {
    final uri = _uri(path);
    final token = await readToken();

    final request = http.Request('GET', uri)
      ..headers['Accept'] = '*/*'
      ..headers['X-Requested-With'] = 'PremierDashboard'
      ..headers['X-Locale'] = locale
      ..headers[contractHeader] = '${Env.contract}';
    if (token != null && token.isNotEmpty) request.headers['Authorization'] = 'Bearer $token';

    final http.StreamedResponse streamed;
    try {
      streamed = await _http.send(request).timeout(_timeout);
    } on TimeoutException {
      throw ApiException(status: 0, code: 'timeout', message: _says('state.errorBody'));
    } catch (_) {
      throw ApiException(status: 0, code: 'network', message: _says('state.offlineBody'));
    }

    // A file made under other rights is not saved. It is asked for again by whoever may still have it.
    final areOthers = await _hearAuthority(
      path,
      streamed.headers,
      token,
    ).onError<ApiException>((error, _) => streamed.statusCode < 400 ? throw error : false);
    if (areOthers && streamed.statusCode < 400) {
      await streamed.stream.drain<void>();
      if (!again) return _openDownload(path, again: true);
    }

    // A refusal is small and is JSON, so it is read in full to get the reason out of it: an
    // expired link answers 410 with `expired`, and the screen says so rather than "failed".
    if (streamed.statusCode >= 400) {
      final response = await http.Response.fromStream(streamed);
      final failure = _failure(response);
      if (response.statusCode == 401) await _ended(token);
      if (failure.isContractMismatch) onContractMismatch?.call(failure);
      throw failure;
    }

    _passOnAdvice(streamed.headers);

    final disposition = streamed.headers['content-disposition'];
    final match = disposition == null
        ? null
        : RegExp('filename="?([^";]+)"?').firstMatch(disposition);

    return DownloadHandle(
      bytes: streamed.stream,
      contentType: streamed.headers['content-type'],
      filename: match?.group(1),
      length: streamed.contentLength,
    );
  }

  /// Sends a file to [path] as `multipart/form-data`, reading it from disk as it goes.
  ///
  /// `MultipartFile.fromPath` opens the file as a stream, so the bytes travel from disk to
  /// the socket a chunk at a time and a ten-megabyte workbook never sits in the heap. The
  /// same rule as a download, for the same reason: the operating system is free to kill an
  /// app that holds a file whole, and it does.
  ///
  /// The file name is sent as the reader's own; the server decides what it is from its
  /// bytes, and stores it under a name of its own making.
  Future<Map<String, dynamic>> upload(
    String path, {
    required String field,
    required String filePath,
    required String filename,
    Map<String, String> fields = const {},
  }) => _guarded(
    path,
    () => _withReauth(
      () => _upload(path, field: field, filePath: filePath, filename: filename, fields: fields),
    ),
  );

  Future<Map<String, dynamic>> _upload(
    String path, {
    required String field,
    required String filePath,
    required String filename,
    Map<String, String> fields = const {},
  }) async {
    final token = await readToken();

    final request = http.MultipartRequest('POST', _uri(path))
      ..headers['Accept'] = 'application/json'
      ..headers['X-Requested-With'] = 'PremierDashboard'
      ..headers['X-Locale'] = locale
      ..headers[contractHeader] = '${Env.contract}'
      ..fields.addAll(fields)
      ..files.add(await http.MultipartFile.fromPath(field, filePath, filename: filename));

    if (token != null && token.isNotEmpty) request.headers['Authorization'] = 'Bearer $token';

    final http.Response response;
    try {
      // Longer than an ordinary call: this is a file over a handset's network, not a query.
      final streamed = await _http.send(request).timeout(_uploadTimeout);
      response = await http.Response.fromStream(streamed);
    } on TimeoutException {
      throw ApiException(status: 0, code: 'timeout', message: _says('state.errorBody'));
    } catch (_) {
      throw ApiException(status: 0, code: 'network', message: _says('state.offlineBody'));
    }

    final reported = int.tryParse(response.headers[contractHeader.toLowerCase()] ?? '');
    if (reported != null) serverContract = reported;
    await _hearAuthority(path, response.headers, token).onError<ApiException>((_, _) => false);

    return _check(response, token);
  }

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, dynamic>? query,
    Map<String, dynamic>? body,
  }) async {
    return _guarded(
      path,
      () => _withReauth(() async {
        final (response, token) = await _raw(method, path, query: query, body: body);
        // What was written, and what was refused, says so itself whether or not the menus could be
        // read again. A figure given under rights nobody could look up is not shown.
        final isAFigure = method == 'GET' && response.statusCode < 400;
        final areOthers = await _hearAuthority(
          path,
          response.headers,
          token,
        ).onError<ApiException>((error, _) => isAFigure ? throw error : false);
        if (!areOthers || !isAFigure) return _check(response, token);

        // It was given under other rights than those the screen was drawn with, and may be one from
        // before that came late. It is dropped and asked for once more, now that the menus are right.
        // What was written stands: doing it twice is worse than hearing of it once.
        final (again, now) = await _raw(method, path, query: query, body: body);

        return _check(again, now);
      }),
    );
  }

  /// Sends [attempt], and sends it once more if the only thing wrong was a cold window.
  ///
  /// The same shape as the web client's `retried` flag, and the same two rules. **Once**: a
  /// second `reauth_required` is handed to the caller rather than provoking another prompt,
  /// because a window that will not open is a condition a screen has to report, not a loop
  /// to spin in. **Only on a confirmation**: a reader who dismisses the prompt gets the
  /// original 403, so cancelling a password prompt leaves the act undone rather than
  /// retrying it without the password.
  ///
  /// Concurrency is the handler's problem, not this method's: two requests tripping the
  /// window at once each arrive here, and `AuthController` answers both from one prompt.
  /// Stacking two password sheets on a handset would hide one behind the other.
  ///
  /// [attempt] is a closure rather than a future so the retry is a fresh request. A
  /// multipart body re-reads the file from disk and a download re-opens its stream, which is
  /// what makes a retry of either legal at all.
  Future<T> _withReauth<T>(Future<T> Function() attempt) async {
    final handler = onReauthRequired;

    try {
      return await attempt();
    } on ApiException catch (refusal) {
      if (!refusal.needsReauth || handler == null) rethrow;

      if (!await handler(refusal)) rethrow;

      return await attempt();
    }
  }

  /// Makes this layer's declared failure true.
  ///
  /// Every caller in this app catches `on ApiException`, because that is the only failure
  /// this file documents. It was not the only one it threw: the success-path decode asserted
  /// the body was JSON, `jsonEncode` asserts a request body is encodable, and either one
  /// threw past every `on ApiException` in the app. `AuthController.refreshSession` has only
  /// that catch, so one malformed 2xx escaped `bootstrap()` and left the splash screen's
  /// spinner as the app's last state, with no error anywhere to read.
  ///
  /// A declared contract that holds on the happy path and not on the unhappy one is not a
  /// contract, so this is the terminal wrap: an ApiException passes through as itself, and
  /// anything else leaves as `client` — the shape `AsyncViewState.refresh` already uses.
  ///
  /// A refusal passes through once everybody else who has to know of it does. One that only asks
  /// for a password is not a refusal, whether or not the password was typed.
  Future<T> _guarded<T>(String path, Future<T> Function() body) async {
    try {
      return await body();
    } on ApiException catch (failure) {
      if (failure.isForbidden && !failure.needsReauth) await onForbidden?.call(path);
      rethrow;
    } catch (cause) {
      throw ApiException(status: 500, code: 'client', message: '$cause');
    }
  }

  /// The session [token] belonged to is over. One that was opened since then is not.
  /// Every signed-in answer carries a mark of the rights it was given under, refusals included. Who this
  /// is and what they may open is read again before anything is done with an answer under other rights.
  /// One to a session that is over says nothing about the one opened since.
  Future<bool> _hearAuthority(String path, Map<String, String> headers, String? token) async {
    final mark = headers['x-authority'];
    final hear = onAuthority;
    if (mark == null || mark.isEmpty || hear == null || path.startsWith('/auth/')) return false;
    if ((await readToken() ?? '') != (token ?? '')) return false;

    return hear(mark);
  }

  Future<void> _ended(String? token) async {
    if ((await readToken() ?? '') == (token ?? '')) onUnauthenticated?.call();
  }

  /// Everything an answer is put through before a caller sees it, whatever sent it: the
  /// contract comparison, the sign-out hook, the refusal. An upload goes through the same
  /// door as a JSON call, or a 401 on an upload would leave the reader signed in with a
  /// token the server has stopped honouring.
  Future<Map<String, dynamic>> _check(http.Response response, String? token) async {
    if (response.statusCode == 426 || response.statusCode == 409) {
      final failure = _failure(response);
      if (failure.isContractMismatch) {
        onContractMismatch?.call(failure);
        throw failure;
      }
      throw failure;
    }

    // The sign-out hook first, and before the contract comparison.
    //
    // `_contractMismatch` reads only the header and this build's own number — it never looks
    // at the status — so a 401 that happened to carry a newer contract was turned into
    // `client_outdated` and the 401 branch below was never reached: `onUnauthenticated` was
    // called nought times and the dead token stayed on the device. Both facts are true of
    // such a response, and the one that has to act is the session ending: the update screen
    // is reached from either branch, and a token the server has stopped honouring must go
    // from the handset whatever else the answer says.
    if (response.statusCode == 401) {
      await _ended(token);
      throw _failure(response);
    }

    // The server checks the contract too, but it can only check a header it can read, and a
    // proxy on the way is free to fold, strip or mangle one. When that happens the server
    // treats the request as coming from something that sends no header at all and answers in
    // full — so an outdated build would be handed figures shaped for a server it does not
    // understand. Every answer states the contract it was built to, so this build compares
    // that against its own and refuses on its own account.
    final mismatch = _contractMismatch(response);
    if (mismatch != null) {
      onContractMismatch?.call(mismatch);
      throw mismatch;
    }
    if (response.statusCode >= 400) throw _failure(response);
    _passOnAdvice(response.headers);
    if (response.body.isEmpty) return const {};

    // Read the body rather than asserting it is JSON. A 2xx that is not JSON happens: a
    // CDN or reverse proxy answering with its own page, an MDM-trusted proxy on iOS, a
    // truncated response. `_failure` has always guarded its own parse for exactly this
    // reason (:339 below); the success path did not, and a FormatException from here is not
    // a failure any caller of this layer is looking for.
    final Object? decoded;
    try {
      decoded = jsonDecode(response.body);
    } on FormatException {
      throw ApiException(
        status: response.statusCode,
        code: 'malformed_response',
        message: 'The server answered with something this app could not read.',
      );
    }
    return decoded is Map<String, dynamic> ? decoded : {'data': decoded};
  }

  /// A header holds no Arabic, so the sentence travels percent-encoded.
  void _passOnAdvice(Map<String, String> headers) {
    final said = headers['x-guardrail-message'];
    if (said == null || said.isEmpty) return;

    try {
      onAdvised?.call(Uri.decodeComponent(said));
    } on ArgumentError {
      // Cut short on the way. What it was said about has gone ahead, and is not to look as if it
      // had failed.
    }
  }

  /// The answer, and the token it was asked for with.
  Future<(http.Response, String?)> _raw(
    String method,
    String path, {
    Map<String, dynamic>? query,
    Map<String, dynamic>? body,
  }) async {
    final uri = _uri(path, query: query, body: body);
    final token = await readToken();

    final request = http.Request(method, uri)
      ..headers['Accept'] = 'application/json'
      ..headers['X-Requested-With'] = 'PremierDashboard'
      ..headers['X-Locale'] = locale
      ..headers[contractHeader] = '${Env.contract}';
    if (token != null && token.isNotEmpty) request.headers['Authorization'] = 'Bearer $token';
    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = jsonEncode(body);
    }

    try {
      // A deadline on the body as well as on the headers. `.timeout()` on `send` alone
      // covers only the response headers: a server that answered 200 and then stopped
      // sending left `Response.fromStream` awaiting for ever, and the screen above it waited
      // with it — the spinner never resolved and no error ever arrived.
      //
      // Two deadlines rather than one wrapped round both, deliberately: wrapping introduces
      // another turn of the event loop before the request is even sent, which the widget
      // tests' clock does not advance for. Each phase is bounded, which is what the caller
      // was promised. `openDownload` keeps its header-only deadline: a workbook of a year of
      // invoices is legitimately long, and that path says so in its own comment.
      final streamed = await _http.send(request).timeout(_timeout);
      final response = await http.Response.fromStream(streamed).timeout(_timeout);

      final reported = int.tryParse(response.headers[contractHeader.toLowerCase()] ?? '');
      if (reported != null) serverContract = reported;
      return (response, token);
    } on TimeoutException {
      throw ApiException(status: 0, code: 'timeout', message: _says('state.errorBody'));
    } catch (_) {
      throw ApiException(status: 0, code: 'network', message: _says('state.offlineBody'));
    }
  }

  /// Says in its address whose it is.
  static final _namesItsEntity = RegExp(r'^/legal/(portal/)?entities/\d+');

  /// Where a request goes, with the reader's companies on it where it names none itself.
  ///
  /// Not under `/auth/`: signing in and the session are about the reader, not a company.
  Uri _uri(String path, {Map<String, dynamic>? query, Map<String, dynamic>? body}) {
    final uri = Uri.parse('$baseUrl$path');
    final silent =
        !path.startsWith('/auth/') &&
        query?['companies'] == null &&
        body?['companies'] == null &&
        !uri.queryParametersAll.keys.any((key) => key.startsWith('companies'));
    final companies = silent ? (readCompanies().toList()..sort()) : const <int>[];
    final named =
        _namesItsEntity.hasMatch(path) ||
        const ['entities', 'legal_entity_id'].any((name) => query?[name] != null);
    final engaged = path.startsWith('/legal/') && !named ? readEngagement() : null;
    final flat = _flatten({
      ...?query,
      if (companies.isNotEmpty) 'companies': companies,
      if (engaged != null) 'entities': [engaged],
    });
    if (flat == null) return uri;

    // Added to whatever the path already carries: `replace` alone would drop it.
    return uri.replace(queryParameters: {...uri.queryParametersAll, ...flat});
  }

  /// The API takes repeated keys for lists (`companies[]=1&companies[]=2`).
  Map<String, dynamic>? _flatten(Map<String, dynamic>? query) {
    if (query == null || query.isEmpty) return null;
    final out = <String, dynamic>{};
    query.forEach((key, value) {
      if (value == null) return;
      if (value is Iterable) {
        final items = value.map((v) => v.toString()).toList();
        if (items.isNotEmpty) out['$key[]'] = items;
      } else {
        out[key] = value.toString();
      }
    });
    return out;
  }

  /// A disagreement this build can see for itself, from the contract on the answer.
  ///
  /// Only a difference is reported, in either direction: this build does not know which
  /// contracts the server still supports, so it cannot tell "old but supported" from "too
  /// old", and it must not refuse a server that is perfectly happy to serve it. The server's
  /// own 426 and 409 remain the authority; this is what is left when they never arrive.
  ApiException? _contractMismatch(http.Response response) {
    final reported = int.tryParse(response.headers[contractHeader.toLowerCase()] ?? '');

    if (reported == null || reported == Env.contract) return null;

    final appIsOlder = Env.contract < reported;

    return ApiException(
      status: appIsOlder ? 426 : 409,
      code: appIsOlder ? 'client_outdated' : 'server_outdated',
      message: appIsOlder
          ? 'This version of the app is too old for this server. Please update it.'
          : 'This server is older than the app. The server needs updating.',
      serverContract: reported,
    );
  }

  /// What a refusal says where the server said nothing a person can read: neither the number of the protocol nor the
  /// name of a code reaches the reader, since a screen shows [ApiException.message] as it stands.
  String _says(String key) => Strings(Locale(locale))(key);

  ApiException _failure(http.Response response) {
    Map<String, dynamic> payload = const {};
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) payload = decoded;
    } catch (_) {
      // A non-JSON error body (a proxy page, say) carries nothing worth parsing.
    }

    final rawErrors = payload['errors'];
    final errors = <String, List<String>>{};
    if (rawErrors is Map) {
      rawErrors.forEach((key, value) {
        if (value is List) errors['$key'] = value.map((v) => '$v').toList();
      });
    }

    final rawProblems = payload['problems'];
    final problems = rawProblems is List ? rawProblems.map((p) => '$p').toList() : const <String>[];

    final rawDetails = payload['details'];
    final details = [
      for (final said in rawDetails is List ? rawDetails : const <dynamic>[])
        if (said is Map && said['en'] is String && said['ar'] is String)
          (en: said['en'] as String, ar: said['ar'] as String),
    ];

    final contract = payload['contract'];
    final said = (locale == 'ar' ? payload['message_ar'] : null) ?? payload['message'];

    return ApiException(
      status: response.statusCode,
      code: '${payload['error'] ?? payload['code'] ?? 'http_${response.statusCode}'}',
      message: switch ((said, payload['error'])) {
        (final String words, _) when words.isNotEmpty => words,
        (_, final String words) when words.trim().contains(' ') => words,
        _ => _says(response.statusCode == 403 ? 'state.forbiddenBody' : 'state.errorBody'),
      },
      errors: errors,
      problems: problems,
      details: details,
      serverContract: contract is Map ? int.tryParse('${contract['server']}') : null,
      // `window_minutes` arrives on a `reauth_required` refusal and is the one thing the
      // prompt can tell the reader that is true of this deployment rather than guessed.
      reauthWindowMinutes: int.tryParse('${payload['window_minutes'] ?? ''}'),
      payload: payload,
    );
  }

  void close() => _http.close();
}
