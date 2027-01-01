/// The app over a running server, for the two tools that look at it with real answers:
/// `live_shots.dart` takes pictures of the pages somebody names, and `live_tour.dart` goes through
/// all there are.
///
/// `SHOT_BASE`    the server, `http://127.0.0.1:8099` unless said otherwise
/// `SHOT_TOKENS`  the file `tools/screens/demo/legal.php` writes
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:premier_dashboard/core/secure_store.dart';

final _env = Platform.environment;
final _base = _env['SHOT_BASE'] ?? 'http://127.0.0.1:8099';

Map<String, dynamic> liveTokens() {
  final file = _env['SHOT_TOKENS'];
  if (file == null) throw StateError('SHOT_TOKENS names no file of tokens');

  return jsonDecode(File(file).readAsStringSync()) as Map<String, dynamic>;
}

class LiveStore extends SecureStore {
  LiveStore(this.token);

  /// Whose app it is, and nobody's where there is none.
  final String? token;

  @override
  Future<String?> readToken() async => token;

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<void> clearAll() async {}

  @override
  Future<String?> readDeviceId() async => 'live-app';

  @override
  Future<void> writeDeviceId(String id) async {}

  @override
  Future<String?> readRecovery() async => null;

  @override
  Future<void> writeRecovery(String kept) async {}

  @override
  Future<void> clearRecovery() async {}
}

/// Asks the server with `curl`, and waits. Always `SHOT_BASE`, whichever address the app was given:
/// the app takes no plain `http` address, and falls back to another host when it is offered one.
///
/// A widget test runs on a clock of its own, where a socket's answer never arrives by itself. A
/// process that has already finished has no such trouble.
class LiveClient extends http.BaseClient {
  LiveClient({this.remembers = false});

  /// Whether a question that was asked before is answered as it was, without asking the server again.
  /// Nothing is ever written, so the answer is the same.
  final bool remembers;
  final _remembered = <String, http.Response>{};

  void forget() => _remembered.clear();

  /// What the server would not answer or failed at, each with its status and its address.
  final refused = <String>[];

  /// What would have been written. Nothing is: only what reads is asked of the server. A question
  /// too long for an address is sent as a `POST` and reads all the same.
  final wrote = <String>[];

  /// Everything the app asked for, in its order: how, where, and with which words.
  final asked = <({String method, String to, String? body})>[];

  /// What the server answered to each address, as it came.
  final answers = <String, String>{};

  /// Set to hold the answers back: `loading` lets none arrive, `offline` lets no request leave, and
  /// `error` and `forbidden` answer as the server does when it fails and when it refuses.
  String? hold;

  /// The addresses [hold] is for, where it is not for every question.
  RegExp? holdOnly;

  /// What was asked for since [hold] was set.
  final held = <String>{};

  /// Answers out of files, for what the server at hand holds nothing of: `SHOT_GIVE=/movement=/path/one.json,…`.
  static final _given = {
    for (final one in (_env['SHOT_GIVE'] ?? '').split(','))
      if (one.split('=') case [final end, final file]) end: file,
  };

  static const _instead = {
    'error': (
      500,
      '{"error":"server_error","message":"Something went wrong on our side.","message_ar":"حدث خطأ من جهتنا."}',
    ),
    'forbidden': (
      403,
      '{"error":"forbidden","message":"You do not have permission to view this.","message_ar":"لا تملك صلاحية الاطلاع على هذا."}',
    ),
  };

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final isQuestion =
        request.method == 'POST' &&
        (request.url.path.endsWith('/query') || request.url.path.endsWith('/statistics/explore'));
    if (!request.url.path.endsWith('/client-errors')) {
      this.asked.add((
        method: request.method,
        to: '${request.url.path}${request.url.hasQuery ? '?${request.url.query}' : ''}',
        body: switch (request) {
          http.Request(:final body) when body.isNotEmpty => body,
          http.MultipartRequest(:final fields, :final files) => jsonEncode({
            ...fields,
            for (final file in files) file.field: '<a file>',
          }),
          _ => null,
        },
      ));
    }
    if (request.method != 'GET' && !isQuestion) {
      // The app's own report of a fault, which the fault itself has been taken down for already.
      if (!request.url.path.endsWith('/client-errors')) {
        wrote.add('${request.method} ${request.url.path}');
      }

      return http.StreamedResponse(const Stream.empty(), 405, request: request);
    }

    if (hold case final state? when holdOnly?.hasMatch(request.url.path) ?? true) {
      held.add(request.url.path);
      if (state == 'loading') return Completer<http.StreamedResponse>().future;
      if (_instead[state] case (final status, final body)) {
        return http.StreamedResponse(
          Stream.value(utf8.encode(body)),
          status,
          headers: const {'content-type': 'application/json'},
          request: request,
        );
      }
      throw const SocketException('The network is held back');
    }

    if (_given.entries.where((one) => request.url.path.endsWith(one.key)).firstOrNull
        case final own?) {
      return http.StreamedResponse(
        Stream.value(File(own.value).readAsBytesSync()),
        200,
        headers: const {'content-type': 'application/json'},
        request: request,
      );
    }

    final asked = '${request.url.path}${request.url.hasQuery ? '?${request.url.query}' : ''}';
    final question =
        '$asked ${request.headers['accept-language']} ${isQuestion ? (request as http.Request).body : ''}';
    if (_remembered[question] case final known?) {
      return http.StreamedResponse(
        Stream.value(known.bodyBytes),
        known.statusCode,
        headers: known.headers,
        request: request,
      );
    }
    final answer = Process.runSync('curl', [
      '--silent',
      '--globoff',
      // A server on this machine is not reached through whatever proxy leads off it.
      '--noproxy',
      '127.0.0.1,localhost',
      '--include',
      for (final MapEntry(:key, :value) in request.headers.entries) ...['--header', '$key: $value'],
      if (isQuestion) ...['--data-binary', (request as http.Request).body],
      '$_base$asked',
    ], stdoutEncoding: null);
    // A file is among what may be asked for, so the bytes stay what they are.
    final bytes = answer.stdout as List<int>;
    final end = latin1.decode(bytes.take(16384).toList()).indexOf('\r\n\r\n');
    final head = end < 0 ? const <String>[] : latin1.decode(bytes.sublist(0, end)).split('\r\n');
    final status = head.isEmpty ? 599 : int.parse(head.first.split(' ')[1]);
    final body = end < 0 ? const <int>[] : bytes.sublist(end + 4);

    if (status >= 400) refused.add('$status $asked');
    // Two questions go to one address and differ only in what they carry.
    final about = isQuestion ? '?${(request as http.Request).body.hashCode}' : '';
    answers['$asked$about'] = utf8.decode(body, allowMalformed: true);

    final headers = {
      for (final line in head.skip(1))
        line.substring(0, line.indexOf(':')).toLowerCase(): line
            .substring(line.indexOf(':') + 1)
            .trim(),
    };
    if (remembers) _remembered[question] = http.Response.bytes(body, status, headers: headers);

    return http.StreamedResponse(Stream.value(body), status, headers: headers, request: request);
  }
}
