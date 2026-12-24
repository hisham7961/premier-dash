import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/strategy/presence_repository.dart';
import 'package:premier_dashboard/data/strategy/strategy_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';

import 'strategy_screen.dart' show centerAnswer;

/// What was sent, and an answer of the server by its fixture.
class _Heard {
  final sent = <List<Object?>>[];

  PresenceRepository at(Object answer, {int status = 200}) => PresenceRepository(
    StrategyDesk.ofCompany(
      ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: MockClient((request) async {
          final asked = request.method == 'GET'
              ? request.url.queryParameters
              : request.body.isEmpty
              ? null
              : jsonDecode(request.body);
          sent.add([
            request.method,
            request.url.path.replaceFirst('/api/v1/strategy/companies/7/', ''),
            asked,
          ]);

          return http.Response.bytes(
            utf8.encode(jsonEncode(answer)),
            status,
            headers: {'content-type': 'application/json'},
          );
        }),
      ),
      7,
    ),
  );
}

const _refused = {
  'message': 'Refused',
  'problems': ['not_from_here'],
  'details': [
    {'code': 'not_from_here', 'en': 'Somebody was quicker.', 'ar': 'سبقك أحد.'},
  ],
};

void main() {
  test('a list says how many pages it has under the name a list is read by', () async {
    final heard = _Heard();
    final answer = await heard
        .at({
          'data': [
            {'id': 1},
          ],
          'meta': {'total': 120, 'page': 2, 'pages': 3},
        })
        .findings({'state': 'open'}, 2, site: 1);

    expect(answer['meta'], containsPair('last_page', 3));
    expect(answer['meta'], containsPair('current_page', 2));
    expect(heard.sent.single, [
      'GET',
      'presence/findings',
      {'state': 'open', 'place': '1', 'page': '2'},
    ]);
  });

  test('a row carries what its keys are called, which stands beside the list', () async {
    final heard = _Heard();
    final answer = await heard.at(centerAnswer('presence-mentions')).mentions({'q': 'rose'}, 1);

    for (final row in rowsOf(answer['data'])) {
      expect(mapOf(row['called']).keys, contains('brand:1'));
    }
    expect(rowsOf(mapOf(answer['meta'])['months']), hasLength(6));
    expect(heard.sent.single[2], {'words': 'rose', 'page': '1'});
  });

  test('one record is read without what wraps it, or with it where names stand there', () async {
    final heard = _Heard();
    expect((await heard.at(centerAnswer('presence')).home())['sites'], hasLength(1));
    expect((await heard.at(centerAnswer('presence-sites-one')).site(1))['host'], isNotEmpty);
    expect((await heard.at(centerAnswer('presence-score')).score(30))['kept_id'], 3);
    expect(
      await heard.at(centerAnswer('presence-advice-one')).oneAdvice(1),
      allOf(contains('data'), contains('meta')),
    );
    expect(await heard.at(centerAnswer('presence-advice-one-people')).people(1), hasLength(2));
    expect(
      [for (final one in heard.sent) one[1]],
      [
        'presence',
        'presence/sites/1',
        'presence/score',
        'presence/advice/1',
        'presence/advice/1/people',
      ],
    );
  });

  test('acts say no more than was said', () async {
    final heard = _Heard();
    final repository = heard.at({'data': <String, dynamic>{}});
    await repository.decideMention(1, 'looked_at');
    await repository.decideFinding(2, 'set_aside', because: 'Agreed');
    await repository.keepLaw('advice', 1, null);
    await repository.keepDraft(1, text: 'Words', language: 'en');
    await repository.openTask(1, {'assigned_to': 3});

    expect(heard.sent, [
      [
        'POST',
        'presence/mentions/1/decision',
        {'state': 'looked_at'},
      ],
      [
        'POST',
        'presence/findings/2/decision',
        {'decision': 'set_aside', 'because': 'Agreed'},
      ],
      [
        'PUT',
        'presence/advice/1/law-link',
        {'link': null},
      ],
      [
        'PUT',
        'presence/advice/1/draft',
        {'text': 'Words', 'language': 'en'},
      ],
      [
        'POST',
        'presence/advice/1/task',
        {'assigned_to': 3},
      ],
    ]);
  });

  test('a refusal arrives as one, with its code', () async {
    await expectLater(
      _Heard().at(_refused, status: 409).moveAdvice(1, 'taken'),
      throwsA(isA<ApiException>().having((cause) => cause.status, 'status', 409)),
    );
  });
}
