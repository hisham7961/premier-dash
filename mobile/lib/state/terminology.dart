/// What this business calls things — V3 §15.
///
/// §15 lists "applicable business terminology" among what a profile defines, and says "The
/// profile changes presentation and feature availability." The server has defined the words
/// since M3: `BusinessProfile::describe()` publishes `terminology`, `terminology_ar` and
/// `disputed_terms` on every `GET /analytics/metrics`. Until this existed nothing on either
/// client read them, so a retail owner was still shown "الطلبات" and a SaaS owner "المنتجات".
///
/// This is not a second translation layer. Every label still comes from [Strings] and is still
/// the default; terminology only *replaces* a default where the profile has a word for that
/// exact thing. [BusinessTerminology.term] is therefore written as "default, unless" — there is
/// no path through it that returns an empty string, because a blank list heading is worse than
/// the ordinary word, and a retail owner reading "الطلبات" has lost nothing but a nicety.
///
/// The web client resolves the same words by the same four rules, in
/// `resources/js/stores/terminology.js`. The two are tested separately and must stay in step.
library;

import 'package:material_ui/material_ui.dart';

import '../core/api_client.dart';
import '../models/json.dart';

/// The terminology keys the server's activity registry actually defines.
///
/// Checked rather than trusted: this is the contract between the two sides, and a client that
/// asked for a key the registry has no concept of would be inventing a word for something the
/// owner was never asked about.
///
/// `order`/`orders` and `product`/`products` are defined as pairs; `customer` and
/// `qty_undelivered` are singular-only, and nothing here pluralises a word the registry left
/// singular — "Shopper" to "Shoppers" is mechanical in English and guesswork in Arabic.
const Set<String> kTermKeys = {
  'order',
  'orders',
  'customer',
  'product',
  'products',
  'qty_undelivered',
};

/// One business's words, in both languages, and the ones its activities disagree about.
@immutable
class BusinessTerminology {
  const BusinessTerminology({this.en = const {}, this.ar = const {}, this.disputed = const {}});

  /// Nothing known: every label is its default. The state before the profile arrives, after a
  /// refused request, and for every company nobody has classified.
  static const BusinessTerminology none = BusinessTerminology();

  /// Read the `profile` node of an `analytics/metrics` response.
  ///
  /// [mapOf] rather than a cast because PHP's `json_encode` cannot tell an empty associative
  /// array from an empty list: `wholesale` and `ecommerce` declare no terminology at all, so
  /// their tables arrive as `[]` rather than as `{}`.
  factory BusinessTerminology.fromProfile(Object? profile) {
    final described = mapOf(profile);
    if (described.isEmpty) return none;

    Map<String, String> words(Object? raw) => {
      for (final entry in mapOf(raw).entries)
        if (entry.value is String) entry.key: entry.value as String,
    };

    return BusinessTerminology(
      en: words(described['terminology']),
      ar: words(described['terminology_ar']),
      disputed: {
        for (final term in listOf(described['disputed_terms']))
          if (term is String) term,
      },
    );
  }

  /// What the business calls things in English, by term key.
  final Map<String, String> en;

  /// The same in Arabic. A term present in [en] and absent here has no Arabic word, which is
  /// not the same as having the English one.
  final Map<String, String> ar;

  /// Words the enabled activities do not agree on.
  ///
  /// A company that is both retail and services has two answers for what an order is called.
  /// The server gives the word to the first activity in registry order and names the term here
  /// precisely so an interface can decline to pick a side the owner did not. We decline.
  final Set<String> disputed;

  /// Whether anything at all is known about what to call things.
  bool get isEmpty => en.isEmpty && ar.isEmpty;

  /// One word, or the default label.
  ///
  /// [fallback] is the caller's own `strings('nav.orders')` — already translated, already
  /// correct. This can only replace it, never blank it. The default stands when:
  ///
  /// 1. nothing is loaded, or the profile defines no word for [key];
  /// 2. [key] is not one the registry defines;
  /// 3. the enabled activities disagree about [key];
  /// 4. the reader is on Arabic and the profile has no Arabic word — in which case the Arabic
  ///    default label stands rather than the English word, which would drop a Latin noun into
  ///    the middle of an Arabic screen.
  String term(String key, String fallback, {required bool arabic}) {
    // A caller with no default has nothing to fall back to, which would be the one way to
    // render an empty label. The key itself is the floor rather than an empty string.
    final base = fallback.isEmpty ? key : fallback;

    if (!kTermKeys.contains(key)) return base;
    if (disputed.contains(key)) return base;

    final word = (arabic ? ar : en)[key];
    if (word == null) return base;

    final trimmed = word.trim();

    return trimmed.isEmpty ? base : trimmed;
  }
}

/// Holds the loaded terminology and tells the screens reading it when it arrives.
///
/// Hung off [AuthController] rather than provided separately, because every screen already
/// receives the auth controller and the words are useless without the server it points at.
class TerminologyController extends ChangeNotifier {
  BusinessTerminology words = BusinessTerminology.none;

  /// idle | loading | ready | unavailable — `unavailable` covers a refusal and a network
  /// failure alike, and both mean the same thing to a screen: keep every default.
  String status = 'idle';

  /// The company selection [words] was fetched for, as [scopeKey] writes it, or null while
  /// nothing has been fetched.
  ///
  /// The words describe the companies in scope, so narrowing the filter sheet to the retail
  /// company of a retail-and-SaaS grant is a different question with a different answer, not
  /// the same question asked twice.
  String? scope;

  Future<void>? _inFlight;
  String? _pendingScope;

  /// Which generation of the request an answer belongs to.
  ///
  /// A request cannot be cancelled, so the two things that supersede one — signing out, and
  /// moving the scope — bump this instead, and a reply from an earlier generation is dropped
  /// on arrival rather than written into state that has moved on.
  int _epoch = 0;

  /// A company selection, as one comparable string. Sorted, so the same companies chosen in
  /// another order are the same scope and cost no request. Empty means "every company I may
  /// see", which is what the filter sheet sends as no company parameter at all.
  static String scopeKey(Set<int> companyIds) => (companyIds.toList()..sort()).join(',');

  /// Fetch the profile once per scope.
  ///
  /// Failure is swallowed on purpose. A reader who may not ask for the metric catalogue is a
  /// reader who keeps the ordinary labels, not a reader who is shown an error: §15's
  /// terminology is presentation, and a missing nicety is not a fault worth a red screen.
  ///
  /// [companies] is the filter sheet's own selection, which the server gave this client in the
  /// first place and intersects with the reader's grant again on arrival — so naming it can
  /// narrow which companies the profile describes and can never widen it. Sending nothing left
  /// the profile computed for whichever single company `ScopeSelection` fell back to, which is
  /// never the set the reader is actually looking at.
  Future<void> load(ApiClient api, {Set<int> companies = const {}}) {
    final key = scopeKey(companies);

    if (status == 'ready' && scope == key) return Future<void>.value();
    if (_inFlight != null && _pendingScope == key) return _inFlight!;

    _pendingScope = key;

    return _inFlight = _fetch(api, companies, key);
  }

  Future<void> _fetch(ApiClient api, Set<int> companies, String key) async {
    final generation = ++_epoch;
    status = 'loading';

    try {
      final body = await api.get(
        '/analytics/metrics',
        query: companies.isEmpty ? null : {'companies': companies.toList()..sort()},
      );
      if (generation != _epoch) return;
      words = BusinessTerminology.fromProfile(mapOf(body['meta'])['profile']);
      status = 'ready';
    } catch (_) {
      if (generation != _epoch) return;
      words = BusinessTerminology.none;
      status = 'unavailable';
    }

    scope = key;
    _inFlight = null;
    _pendingScope = null;
    notifyListeners();
  }

  /// Forget everything this reader's profile said. Called when a session ends.
  ///
  /// [load] returns immediately while `status` reads `ready`, so without this a second person
  /// signing in on the same handset was never re-fetched and kept the first one's business
  /// words — the navigation and every app bar reading what kind of business the previous
  /// reader's company is. The same care `signOut` already took over the downloads it clears
  /// "for the next person holding the phone".
  ///
  /// A request already on its way is superseded rather than awaited, so its answer cannot land
  /// in state that has just been emptied of it.
  void reset() {
    _epoch += 1;
    _inFlight = null;
    _pendingScope = null;
    words = BusinessTerminology.none;
    status = 'idle';
    scope = null;
    notifyListeners();
  }

  /// One word for this reader, or the default label. See [BusinessTerminology.term].
  String term(String key, String fallback, {required bool arabic}) =>
      words.term(key, fallback, arabic: arabic);
}
