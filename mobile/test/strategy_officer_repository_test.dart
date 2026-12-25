import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/strategy/officer_repository.dart';
import 'package:premier_dashboard/data/strategy/strategy_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';

import 'strategy_screen.dart' show centerAnswer;

/// What was sent, and the answers of the server by what its address ends with.
class _Heard {
  final sent = <List<Object?>>[];

  AdviserRepository at(Map<String, Object> answers, {int status = 200}) => AdviserRepository(
    StrategyDesk.ofCompany(
      ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: MockClient((request) async {
          final path = request.url.path.replaceFirst('/api/v1/strategy/companies/7/', '');
          sent.add([
            request.method,
            path,
            request.method == 'GET' ? request.url.queryParameters : jsonDecode(request.body),
          ]);

          return http.Response.bytes(
            utf8.encode(jsonEncode(answers[path] ?? const {'data': <String, dynamic>{}})),
            status,
            headers: {'content-type': 'application/json'},
          );
        }),
      ),
      7,
    ),
  );
}

void main() {
  test('every answer is read under the names the server sends it by', () async {
    final heard = _Heard();
    final repository = heard.at({
      'officer': centerAnswer('officer'),
      'officer/runs': centerAnswer('officer-runs'),
      'officer/runs/30': centerAnswer('officer-runs-one'),
      'officer/mandates': centerAnswer('officer-mandates'),
      'officer/workspace': centerAnswer('officer-workspace'),
    });

    final officer = await repository.officer();
    expect(officer['state'], 'at_work');
    expect(mapOf(mapOf(officer['proposed'])['approval'])['digest'], hasLength(64));
    expect(mapOf(officer['lists']).keys, containsAll(['alone', 'prepares', 'never']));

    final days = await repository.days(2);
    expect(rowsOf(days['data']).first['steps_by_state'], isA<Map<String, dynamic>>());
    expect(heard.sent.last, [
      'GET',
      'officer/runs',
      {'page': '2', 'per_page': '10'},
    ]);

    expect((await repository.mandates()).map((one) => mapOf(one['state'])['key']).take(2), [
      'proposed',
      'in_force',
    ]);
    final workspace = await repository.workspace();
    expect(workspace['subject'], {'kind': 'strategy_company', 'id': '7'});
    expect(workspace['in_view'], {
      'entities': [7],
      'companies': [1],
    });
  });

  test(
    'whether somebody may answer is asked only of a day where something waits for a yes',
    () async {
      final heard = _Heard();
      final waits = {
        'data': {
          'id': 31,
          'steps': [
            {
              'id': 1,
              'state': {'key': 'waits_for_a_yes'},
            },
          ],
        },
      };

      final quiet = await heard.at({'officer/runs/30': centerAnswer('officer-runs-one')}).day(30);
      expect(quiet.mayAnswer, isFalse);
      expect(heard.sent, hasLength(1));

      final asks = await heard
          .at({'officer/runs/31': waits, 'officer': centerAnswer('officer')})
          .day(31);
      expect(asks.mayAnswer, isTrue);
    },
  );

  test('an act says what the server reads, and a mandate is answered by its fingerprint', () async {
    final heard = _Heard();
    final repository = heard.at(const {});
    final mandate = mapOf(mapOf(centerAnswer('officer')['data'])['proposed']);
    final digest = mapOf(mandate['approval'])['digest'];

    await repository.answerStep(7, yes: false);
    await repository.pause(until: '2027-01-05', because: 'Stocktaking');
    await repository.pause();
    await repository.stop();
    await repository.resume();
    await repository.answerMandate(mandate, 'approve');
    await repository.answerMandate(mandate, 'refuse', note: 'Too much');
    await repository.takeBack(mandate);

    expect(heard.sent, [
      [
        'POST',
        'officer/steps/7/answer',
        {'yes': false},
      ],
      [
        'POST',
        'officer/pause',
        {'until': '2027-01-05', 'because': 'Stocktaking'},
      ],
      ['POST', 'officer/pause', <String, dynamic>{}],
      ['POST', 'officer/stop', <String, dynamic>{}],
      ['POST', 'officer/resume', <String, dynamic>{}],
      [
        'POST',
        'officer/mandates/5/approve',
        {'digest': digest},
      ],
      [
        'POST',
        'officer/mandates/5/refuse',
        {'digest': digest, 'note': 'Too much'},
      ],
      ['POST', 'officer/mandates/5/withdraw', <String, dynamic>{}],
    ]);
  });

  test('a refusal reaches the page as it is', () {
    for (final status in const [403, 404, 409, 422]) {
      expect(
        () => _Heard().at(const {}, status: status).officer(),
        throwsA(isA<ApiException>().having((cause) => cause.status, 'status', status)),
      );
    }
  });
}
