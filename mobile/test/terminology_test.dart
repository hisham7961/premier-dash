/// The business-profile label resolver — V3 §15.
///
/// The rule under test is "default, unless": a label only changes when the profile has a word
/// for that exact thing, in the locale being read, and the enabled activities agree on it.
/// Every other path keeps the default, and no path returns an empty label — a blank app-bar
/// title is a worse outcome than a retail owner reading "الطلبات".
///
/// The web client resolves the same words by the same four rules in
/// `resources/js/stores/terminology.js`, and `terminology.test.mjs` asserts the same cases
/// against it. The two tables below are copied from `ActivityRegistry` rather than invented.
library;

import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/state/terminology.dart';

/// The retail activity's table, exactly as `ActivityRegistry` declares it.
const retail = {
  'terminology': {'order': 'Sale', 'orders': 'Sales', 'customer': 'Shopper'},
  'terminology_ar': {'order': 'عملية بيع', 'orders': 'عمليات البيع', 'customer': 'المتسوّق'},
  'disputed_terms': <String>[],
};

/// Services, which renames a product and says nothing about a customer.
const services = {
  'terminology': {
    'order': 'Engagement',
    'orders': 'Engagements',
    'product': 'Service',
    'products': 'Services',
  },
  'terminology_ar': {
    'order': 'ارتباط',
    'orders': 'الارتباطات',
    'product': 'خدمة',
    'products': 'الخدمات',
  },
  'disputed_terms': <String>[],
};

void main() {
  // `signOut` clears the downloads through `path_provider`, which needs a binding to throw the
  // MissingPluginException the controller already swallows; without one it throws a
  // FlutterError instead and sign-out fails for a reason that has nothing to do with the test.
  TestWidgetsFlutterBinding.ensureInitialized();

  group('BusinessTerminology.term', () {
    test('the profile\'s word replaces the default where the profile has one', () {
      final words = BusinessTerminology.fromProfile(retail);

      expect(words.term('orders', 'Orders', arabic: false), 'Sales');
      expect(words.term('order', 'Order', arabic: false), 'Sale');
      expect(words.term('customer', 'Customer', arabic: false), 'Shopper');

      // Arabic is the default locale, so it is the case that matters most.
      expect(words.term('orders', 'الطلبات', arabic: true), 'عمليات البيع');
      expect(words.term('customer', 'العملاء', arabic: true), 'المتسوّق');

      final service = BusinessTerminology.fromProfile(services);
      expect(service.term('products', 'المنتجات', arabic: true), 'الخدمات');
      expect(service.term('products', 'Products', arabic: false), 'Services');
    });

    test('the default stands where the profile defines no word for that thing', () {
      final words = BusinessTerminology.fromProfile(retail);

      // Retail says nothing about products: a shop still sells products.
      expect(words.term('product', 'Product', arabic: false), 'Product');
      expect(words.term('products', 'المنتجات', arabic: true), 'المنتجات');
      expect(words.term('qty_undelivered', 'Undelivered', arabic: false), 'Undelivered');

      // Services says nothing about a customer.
      final service = BusinessTerminology.fromProfile(services);
      expect(service.term('customer', 'العميل', arabic: true), 'العميل');
    });

    test('the default stands when nobody has classified the business', () {
      expect(BusinessTerminology.none.term('orders', 'Orders', arabic: false), 'Orders');
      expect(BusinessTerminology.none.term('orders', 'الطلبات', arabic: true), 'الطلبات');
      expect(BusinessTerminology.none.isEmpty, isTrue);

      expect(
        BusinessTerminology.fromProfile(null).term('orders', 'الطلبات', arabic: true),
        'الطلبات',
      );
      expect(
        BusinessTerminology.fromProfile(const {'kind': 'unclassified', 'configured': false})
            .term('orders', 'Orders', arabic: false),
        'Orders',
      );
    });

    test('an activity that declares no terminology at all keeps every default', () {
      /*
       * `wholesale` and `ecommerce` declare none, and PHP's json_encode cannot tell an empty
       * associative array from an empty list — so their tables arrive as `[]`, not `{}`. A cast
       * would throw on that; reading the shape does not.
       */
      final wholesale = BusinessTerminology.fromProfile(const {
        'kind': 'wholesale',
        'configured': true,
        'terminology': <dynamic>[],
        'terminology_ar': <dynamic>[],
        'disputed_terms': <dynamic>[],
      });

      expect(wholesale.isEmpty, isTrue);
      expect(wholesale.term('orders', 'الطلبات', arabic: true), 'الطلبات');
      expect(wholesale.term('customer', 'Customer', arabic: false), 'Customer');
    });

    test('a term the enabled activities disagree about keeps the default', () {
      /*
       * Retail and services both rename an order, to different words. The server gives the word
       * to the first in registry order and names the term in `disputed_terms` so an interface
       * can decline to pick a side the owner did not. Declining is the whole point.
       */
      final mixed = BusinessTerminology.fromProfile(const {
        'terminology': {
          'order': 'Sale',
          'orders': 'Sales',
          'customer': 'Shopper',
          'products': 'Services',
        },
        'terminology_ar': {
          'order': 'عملية بيع',
          'orders': 'عمليات البيع',
          'customer': 'المتسوّق',
          'products': 'الخدمات',
        },
        'disputed_terms': ['order', 'orders'],
      });

      expect(mixed.term('orders', 'Orders', arabic: false), 'Orders');
      expect(mixed.term('order', 'Order', arabic: false), 'Order');
      expect(mixed.term('orders', 'الطلبات', arabic: true), 'الطلبات');

      // The terms they do agree on still change.
      expect(mixed.term('customer', 'Customer', arabic: false), 'Shopper');
      expect(mixed.term('products', 'المنتجات', arabic: true), 'الخدمات');
    });

    test('a term with no Arabic word falls back to the Arabic default, not the English word', () {
      final half = BusinessTerminology.fromProfile(const {
        'terminology': {'orders': 'Sales'},
        'terminology_ar': <dynamic>[],
        'disputed_terms': <dynamic>[],
      });

      expect(half.term('orders', 'الطلبات', arabic: true), 'الطلبات');
      // The English reader still gets the word, because that half is present.
      expect(half.term('orders', 'Orders', arabic: false), 'Sales');
    });

    test('a blank or non-string word is not a label', () {
      final blank = BusinessTerminology.fromProfile(const {
        'terminology': {'orders': '   ', 'order': '', 'customer': null, 'product': 42},
        'terminology_ar': {'orders': '', 'order': '  '},
        'disputed_terms': <dynamic>[],
      });

      expect(blank.term('orders', 'Orders', arabic: false), 'Orders');
      expect(blank.term('order', 'Order', arabic: false), 'Order');
      expect(blank.term('customer', 'Customer', arabic: false), 'Customer');
      expect(blank.term('product', 'Product', arabic: false), 'Product');
      expect(blank.term('orders', 'الطلبات', arabic: true), 'الطلبات');
    });

    test('a key the registry does not define is never renamed', () {
      /*
       * `customers` is deliberately absent from `kTermKeys`: the registry names a customer in
       * the singular only, and pluralising المتسوّق is guesswork rather than translation. A
       * caller that asked for it gets the default back rather than an invented word.
       */
      expect(kTermKeys.contains('customers'), isFalse);
      expect(kTermKeys.contains('customer'), isTrue);

      final inventive = BusinessTerminology.fromProfile(const {
        'terminology': {'customers': 'Shoppers', 'invoice': 'Bill'},
        'terminology_ar': {'customers': 'المتسوّقون'},
        'disputed_terms': <dynamic>[],
      });

      expect(inventive.term('customers', 'Customers', arabic: false), 'Customers');
      expect(inventive.term('customers', 'العملاء', arabic: true), 'العملاء');
      expect(inventive.term('invoice', 'Invoice', arabic: false), 'Invoice');
    });

    test('no input makes the resolver return an empty label', () {
      final profiles = <BusinessTerminology>[
        BusinessTerminology.none,
        BusinessTerminology.fromProfile(retail),
        BusinessTerminology.fromProfile(services),
        BusinessTerminology.fromProfile(const {'terminology': <dynamic>[]}),
      ];

      for (final words in profiles) {
        for (final key in [...kTermKeys, 'nonsense']) {
          for (final arabic in [true, false]) {
            expect(words.term(key, 'Fallback', arabic: arabic), isNotEmpty);
            // Even a caller that forgot its own default gets something readable.
            expect(words.term(key, '', arabic: arabic), isNotEmpty);
          }
        }
      }
    });
  });

  group('TerminologyController', () {
    test('starts knowing nothing, so every label is its default', () {
      final controller = TerminologyController();

      expect(controller.status, 'idle');
      expect(controller.words.isEmpty, isTrue);
      expect(controller.term('orders', 'الطلبات', arabic: true), 'الطلبات');
    });

    test('a loaded profile is read through the controller', () {
      final controller = TerminologyController()..words = BusinessTerminology.fromProfile(retail);

      expect(controller.term('orders', 'الطلبات', arabic: true), 'عمليات البيع');
      expect(controller.term('orders', 'Orders', arabic: false), 'Sales');
      expect(controller.term('products', 'Products', arabic: false), 'Products');
    });

    test('loading reads the profile off the metrics response and says so', () async {
      var requests = 0;
      final api = clientAnswering((path) {
        requests += 1;
        expect(path, '/analytics/metrics');
        return {
          'data': <dynamic>[],
          'meta': {'profile': retail},
        };
      });

      final controller = TerminologyController();
      var notified = 0;
      controller.addListener(() => notified += 1);

      await controller.load(api);
      // Idempotent: a second screen asking does not make a second request.
      await controller.load(api);

      expect(requests, 1);
      expect(notified, 1);
      expect(controller.status, 'ready');
      expect(controller.term('orders', 'الطلبات', arabic: true), 'عمليات البيع');
      expect(controller.term('customer', 'العملاء', arabic: true), 'المتسوّق');
    });

    test('a refusal leaves every default in place and is not an error', () async {
      final api = clientAnswering((_) => throw StateError('403'));

      final controller = TerminologyController();
      await expectLater(controller.load(api), completes);

      expect(controller.status, 'unavailable');
      expect(controller.words.isEmpty, isTrue);
      expect(controller.term('orders', 'الطلبات', arabic: true), 'الطلبات');
    });

    // ── The scope the words describe — V3 §7 and §9 ──────────────────────────────────

    test('the profile is asked for under the companies in scope', () async {
      final seen = <Uri>[];
      final api = clientRecording(
        seen,
        (_) => {
          'data': <dynamic>[],
          'meta': {'profile': retail},
        },
      );

      await TerminologyController().load(api, companies: {5, 3});

      expect(seen.single.queryParametersAll['companies[]'], ['3', '5']);
    });

    test('an empty selection asks for nothing in particular, as it always did', () async {
      final seen = <Uri>[];
      final api = clientRecording(
        seen,
        (_) => {
          'data': <dynamic>[],
          'meta': {'profile': retail},
        },
      );

      await TerminologyController().load(api);

      expect(
        seen.single.hasQuery,
        isFalse,
        reason: 'no selection is no parameter, not companies=[]',
      );
    });

    test('narrowing the scope re-resolves the profile', () async {
      /*
       * The defect this closes. The server computes the profile from `CompanyContext`, so a
       * request naming no company is answered for whichever single company `ScopeSelection`
       * fell back to. A reader whose grant spans a retail and a services company therefore
       * read the mixed profile — `order` and `orders` disputed, so every default word standing
       * — however they narrowed the filter sheet.
       */
      final seen = <Uri>[];
      final api = clientRecording(seen, (url) {
        final chosen = url.queryParametersAll['companies[]'] ?? const <String>[];

        return {
          'data': <dynamic>[],
          'meta': {
            'profile': chosen.length == 1
                ? retail
                : {
                    ...retail,
                    'disputed_terms': ['order', 'orders'],
                  },
          },
        };
      });

      final controller = TerminologyController();
      await controller.load(api, companies: {1, 2});
      expect(
        controller.term('orders', 'الطلبات', arabic: true),
        'الطلبات',
        reason: 'disputed across the two companies: the default stands',
      );

      await controller.load(api, companies: {1});

      expect(seen, hasLength(2));
      expect(controller.term('orders', 'الطلبات', arabic: true), 'عمليات البيع');
    });

    test('the same companies in another order are the same question', () async {
      final seen = <Uri>[];
      final api = clientRecording(
        seen,
        (_) => {
          'data': <dynamic>[],
          'meta': {'profile': retail},
        },
      );

      final controller = TerminologyController();
      await controller.load(api, companies: {2, 1});
      await controller.load(api, companies: {1, 2});

      expect(seen, hasLength(1), reason: 'a sorted scope key, so re-choosing costs no request');
    });

    // ── What a sign-out takes with it ─────────────────────────────────────────────────

    test('a reset puts the words back to nothing, so the next reader is fetched', () async {
      var answer = retail;
      final seen = <Uri>[];
      final api = clientRecording(
        seen,
        (_) => {
          'data': <dynamic>[],
          'meta': {'profile': answer},
        },
      );

      final controller = TerminologyController();
      await controller.load(api);
      expect(controller.term('orders', 'الطلبات', arabic: true), 'عمليات البيع');

      // A signs out; B signs in on the same handset.
      controller.reset();

      expect(controller.status, 'idle', reason: 'load() returns at once while this reads ready');
      expect(controller.words.isEmpty, isTrue);
      expect(controller.term('orders', 'الطلبات', arabic: true), 'الطلبات');

      answer = services;
      await controller.load(api);

      expect(seen, hasLength(2), reason: "B was re-fetched rather than handed A's profile");
      expect(controller.term('products', 'المنتجات', arabic: true), 'الخدمات');
    });

    test('signing out takes the words with the session', () async {
      /*
       * End to end, through the controller the handset actually signs out with. `signOut`
       * already cleared the downloads, the secure store, `user` and `stage`, reasoning in its
       * own comment about "the next person holding the phone" — and left this, which is a fact
       * about what kind of business the signed-out reader's company is. `load()` returns
       * immediately while `status` reads `ready`, so the next person was never re-fetched.
       */
      final auth = AuthController(store: _SignOutStore(), httpClient: _signedInClient());
      await auth.bootstrap(biometricRequired: false);
      expect(auth.stage, AuthStage.ready);

      await auth.loadTerminology();
      expect(auth.terminology.term('orders', 'الطلبات', arabic: true), 'عمليات البيع');

      await auth.signOut();

      expect(auth.stage, AuthStage.signedOut);
      expect(auth.terminology.status, 'idle');
      expect(auth.terminology.words.isEmpty, isTrue);
      expect(auth.terminology.term('orders', 'الطلبات', arabic: true), 'الطلبات');

      auth.dispose();
    });

    test('a reply already in flight when the session ends never lands', () async {
      final answered = Completer<Map<String, dynamic>>();
      final api = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: MockClient((request) async {
          final body = await answered.future;

          return http.Response(
            jsonEncode(body),
            200,
            headers: {'content-type': 'application/json', 'x-premier-contract': '${Env.contract}'},
          );
        }),
      );

      final controller = TerminologyController();
      final pending = controller.load(api);

      // A's request is still open when A signs out. A request cannot be cancelled, so the
      // answer arrives — for a reader who is no longer the one holding the phone.
      controller.reset();
      answered.complete({
        'data': <dynamic>[],
        'meta': {'profile': retail},
      });
      await pending;

      expect(controller.status, 'idle');
      expect(controller.words.isEmpty, isTrue);
      expect(controller.term('orders', 'الطلبات', arabic: true), 'الطلبات');
    });

    test('a response carrying no profile is not a profile', () async {
      final api = clientAnswering((_) => {'data': <dynamic>[], 'meta': <String, dynamic>{}});

      final controller = TerminologyController();
      await controller.load(api);

      expect(controller.status, 'ready');
      expect(controller.words.isEmpty, isTrue);
      expect(controller.term('orders', 'Orders', arabic: false), 'Orders');
    });
  });
}

/// An [ApiClient] that answers whatever [answer] returns, and fails the request when it throws.
ApiClient clientAnswering(Map<String, dynamic> Function(String path) answer) => ApiClient(
  baseUrl: 'https://example.test/api/v1',
  readToken: () async => 'token',
  inner: MockClient((request) async {
    final body = answer(request.url.path.replaceFirst('/api/v1', ''));

    return http.Response(
      jsonEncode(body),
      200,
      headers: {'content-type': 'application/json', 'x-premier-contract': '${Env.contract}'},
    );
  }),
);

/// An [ApiClient] that records every request it is given and answers [answer].
///
/// The path alone is not enough once the scope travels with the question: the assertions below
/// are about the `companies` parameter, so the whole URI is kept.
ApiClient clientRecording(List<Uri> seen, Map<String, dynamic> Function(Uri url) answer) =>
    ApiClient(
      baseUrl: 'https://example.test/api/v1',
      readToken: () async => 'token',
      inner: MockClient((request) async {
        seen.add(request.url);

        return http.Response(
          jsonEncode(answer(request.url)),
          200,
          headers: {'content-type': 'application/json', 'x-premier-contract': '${Env.contract}'},
        );
      }),
    );

/// A handset that holds a token and forgets it on request.
class _SignOutStore extends SecureStore {
  String? _token = 'test-token';

  @override
  Future<String?> readToken() async => _token;

  @override
  Future<void> writeToken(String token) async => _token = token;

  @override
  Future<void> clearToken() async => _token = null;

  @override
  Future<void> clearAll() async => _token = null;

  @override
  Future<String?> readDeviceId() async => 'test-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// A server that signs this reader in and tells the handset their company is a retail one.
http.Client _signedInClient() => MockClient((request) async {
  final path = request.url.path.replaceFirst('/api/v1', '');

  final body = switch (path) {
    '/auth/me' => {
      'user': {
        'id': 1,
        'name': 'Reader',
        'email': 'reader@premier-dash.test',
        'is_owner': false,
        'permissions': ['dashboard.view'],
        'companies': <dynamic>[],
        'preferences': {'locale': 'en'},
        'security': {'must_change_password': false, 'two_factor_enabled': false},
      },
      'server_time': '2026-01-01T00:00:00+00:00',
      'demo_mode': false,
    },
    '/analytics/metrics' => {
      'data': <dynamic>[],
      'meta': {'profile': retail},
    },
    _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
  };

  return http.Response(
    jsonEncode(body),
    200,
    headers: {'content-type': 'application/json', 'x-premier-contract': '${Env.contract}'},
  );
});
