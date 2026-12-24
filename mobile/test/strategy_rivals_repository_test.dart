import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/strategy/rivals_repository.dart';
import 'package:premier_dashboard/data/strategy/strategy_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';

import 'strategy_screen.dart' show centerAnswer;

/// What was sent, and an answer of the server by its fixture.
class _Heard {
  final sent = <List<Object?>>[];

  RivalsRepository at(Object answer, {int status = 200}) => RivalsRepository(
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
  test('a list keeps its pages, and what somebody typed goes by the name of the server', () async {
    final heard = _Heard();
    final answer = await heard.at(centerAnswer('rivals')).rivals({
      'q': 'quay',
      'kind': 'direct',
    }, 2);

    expect(rowsOf(answer['data']), isNotEmpty);
    expect(mapOf(answer['meta'])['last_page'], 1);
    expect(heard.sent.single, [
      'GET',
      'rivals',
      {'words': 'quay', 'kind': 'direct', 'page': '2'},
    ]);
  });

  test('one record is read without what wraps it', () async {
    final heard = _Heard();
    expect((await heard.at(centerAnswer('rivals-one')).rival(1))['name'], 'Quay Goods');
    expect(
      rowsOf(
        (await heard.at(centerAnswer('rivals-one-evidence')).evidence(1, 'change', 16))['rows'],
      ),
      isNotEmpty,
    );
    expect(heard.sent.last, [
      'GET',
      'rivals/1/evidence',
      {'of': 'change', 'id': '16'},
    ]);
  });

  test(
    'a comparison names several as the server reads several, and keeps what stands beside',
    () async {
      final heard = _Heard();
      final answer = await heard
          .at(centerAnswer('rival-comparisons'))
          .beside(offers: ['offer.a', 'offer.b'], rivals: ['3'], price: 'offer');

      expect(listOf(mapOf(answer['meta'])['rivals_to_choose']), hasLength(4));
      expect(heard.sent.single[2], {
        'offers[0]': 'offer.a',
        'offers[1]': 'offer.b',
        'rivals[0]': '3',
        'price': 'offer',
      });
    },
  );

  test('what is supposed goes along with the choice, beside the case without a change', () async {
    final heard = _Heard();
    final repository = heard.at(centerAnswer('rival-responses-one'));
    await repository.effect('outlook', 3, suppose: (volume: -10, price: 5));
    await repository.choose(
      'outlook',
      3,
      {'chosen': 'do_nothing', 'because': 'Wait', 'review_on': '2027-08-01'},
      suppose: (volume: -10, price: 5),
    );

    expect(heard.sent.first, [
      'GET',
      'rival-outlooks/3/effect',
      {'suppose[0][volume]': '0', 'suppose[1][volume]': '-10', 'suppose[1][price]': '5'},
    ]);
    expect(heard.sent.last, [
      'POST',
      'rival-responses',
      {
        'outlook': 3,
        'chosen': 'do_nothing',
        'because': 'Wait',
        'review_on': '2027-08-01',
        'suppose': [
          {'volume': 0, 'price': 0},
          {'volume': -10, 'price': 5},
        ],
      },
    ]);
  });

  test('acts say no more than was said', () async {
    final heard = _Heard();
    final repository = heard.at(centerAnswer('rivals-one'));
    await repository.decide(1, 'confirm');
    await repository.judge(offer: 'offer.a', item: 6, verdict: 'refused', because: 'Not the same');
    await repository.move(1, 'carried_out', {'on': '2027-07-01'});
    await repository.watch(4);
    await repository.leave(1, 9);

    expect(heard.sent, [
      [
        'POST',
        'rivals/1/decision',
        {'decision': 'confirm'},
      ],
      [
        'PUT',
        'rival-matches',
        {'offer': 'offer.a', 'item': 6, 'verdict': 'refused', 'because': 'Not the same'},
      ],
      [
        'PATCH',
        'rival-responses/1',
        {'state': 'carried_out', 'on': '2027-07-01'},
      ],
      ['POST', 'rival-outlooks/4/watch', <String, dynamic>{}],
      ['DELETE', 'rivals/1/pages/9', null],
    ]);
  });

  test('a refusal arrives as one, with its code', () async {
    await expectLater(
      _Heard().at(_refused, status: 409).decide(1, 'confirm'),
      throwsA(
        isA<ApiException>()
            .having((cause) => cause.status, 'status', 409)
            .having((cause) => cause.problems, 'problems', isNotEmpty),
      ),
    );
  });
}
