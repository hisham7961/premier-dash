import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/strategy/office_repository.dart';
import 'package:premier_dashboard/data/strategy/strategy_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';

import 'strategy_screen.dart' show centerAnswer;

/// What was sent, and an answer of the server by its fixture.
class _Heard {
  final sent = <List<Object?>>[];

  ApiClient _client(Object answer, int status) => ApiClient(
    baseUrl: 'https://example.test/api/v1',
    readToken: () async => 'token',
    inner: MockClient((request) async {
      sent.add([
        request.method,
        request.url.path.replaceFirst('/api/v1/strategy/', ''),
        request.method == 'GET'
            ? request.url.queryParameters
            : request.body.isEmpty
            ? null
            : jsonDecode(request.body),
      ]);

      return http.Response.bytes(
        utf8.encode(jsonEncode(answer)),
        status,
        headers: {'content-type': 'application/json'},
      );
    }),
  );

  OfficeRepository at(Object answer, {int status = 200}) =>
      OfficeRepository(StrategyDesk.ofCompany(_client(answer, status), 7));

  OfficeRepository ofSeveral(Object answer) =>
      OfficeRepository(StrategyDesk.ofGroup(_client(answer, 200), [7, 9]));
}

void main() {
  test('every answer is read under the names the server sends it by', () async {
    final heard = _Heard();

    final tower = await heard.at(centerAnswer('office-tower')).tower(30);
    expect(rowsOf(tower['questions']).map((one) => one['key']), [
      'inside',
      'outside',
      'next',
      'todo',
    ]);
    expect(mapOf(tower['waiting'])['count'], isA<int>());

    final towers = await heard.ofSeveral(centerAnswer('group-office-tower')).towers(7, 1);
    expect(rowsOf(mapOf(towers['data'])['companies']), hasLength(2));
    expect(mapOf(towers['meta'])['last_page'], 1);

    final brief = await heard.at(centerAnswer('office-briefs-one')).brief(9);
    expect(rowsOf(brief['sections']), isNotEmpty);
    final today = await heard.at(centerAnswer('office-today')).today();
    expect(rowsOf(today['grave']), isNotEmpty);
    expect(await heard.at(centerAnswer('office-people')).people(), hasLength(2));
    expect(await heard.at(centerAnswer('office-meetings')).meetings(), hasLength(2));
    final meeting = await heard.at(centerAnswer('office-meetings-one')).meeting(3);
    expect(rowsOf(meeting['answers']), hasLength(6));

    expect(heard.sent.map((one) => one[1]), [
      'companies/7/office/tower',
      'group/office/tower',
      'companies/7/office/briefs/9',
      'companies/7/office/today',
      'companies/7/office/people',
      'companies/7/office/meetings',
      'companies/7/office/meetings/3',
    ]);
    expect(heard.sent[1][2], containsPair('entities', '7,9'));
  });

  test('a brief that is being written is asked after by its kind and its days', () async {
    final heard = _Heard();
    final office = heard.at({
      'data': <Json>[],
      'meta': {'total': 0, 'asked': 'waiting'},
    });
    final answer = await office.written('daily', '2026-12-20_2026-12-20');

    expect(mapOf(answer['meta'])['asked'], 'waiting');
    expect(mapOf(heard.sent.single[2]), containsPair('slot', '2026-12-20_2026-12-20'));
    expect(mapOf(heard.sent.single[2]), containsPair('kind', 'daily'));
  });

  test('what is changed is sent to where it belongs, and nothing else with it', () async {
    final heard = _Heard();
    final office = heard.at({'data': <String, dynamic>{}});
    await office.write('weekly', null);
    await office.takeOn(9);
    await office.set({
      'rhythms': {
        'weekly': {'is_on': true},
      },
    });
    await office.meet('ar');
    await office.layBeside(3, 12);
    await office.keepConversation(3, 31);
    await office.end(3);

    expect(heard.sent, [
      [
        'POST',
        'companies/7/office/briefs',
        {'kind': 'weekly'},
      ],
      ['POST', 'companies/7/office/briefs/9/acknowledge', anything],
      [
        'PUT',
        'companies/7/office/settings',
        {
          'rhythms': {
            'weekly': {'is_on': true},
          },
        },
      ],
      [
        'POST',
        'companies/7/office/meetings',
        {'language': 'ar'},
      ],
      [
        'POST',
        'companies/7/office/meetings/3/reports',
        {'export_id': 12},
      ],
      [
        'PUT',
        'companies/7/office/meetings/3/conversation',
        {'conversation_id': 31},
      ],
      ['POST', 'companies/7/office/meetings/3/end', anything],
    ]);
  });

  test('a refusal keeps its reasons', () async {
    final office = _Heard().at({
      'message': 'Refused',
      'problems': ['no_brief_yet'],
      'details': [
        {'code': 'no_brief_yet', 'en': 'There is no daily brief yet.', 'ar': 'لا موجز بعد.'},
      ],
    }, status: 422);

    await expectLater(
      office.meet('en'),
      throwsA(
        isA<ApiException>().having((one) => one.status, 'status', 422).having(
          (one) => one.problems,
          'problems',
          ['no_brief_yet'],
        ),
      ),
    );
  });
}
