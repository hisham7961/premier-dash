/// How this business runs the compliance center: which decisions take two people, how often each
/// subject is looked at, whether research may cost money, which parts are on, and what all of them
/// need from outside.
library;

import 'json.dart';
import 'papers.dart';

/// What somebody wants the settings to say where it differs from what they say now. None of it is
/// saved until they say so, and then all of it at once.
///
/// What is in force can be read again meanwhile, so only what was touched is held here: a decision
/// that somebody else asked a second person for in the meantime keeps asking for one.
class CenterWishes {
  const CenterWishes({this.two = const {}, this.often = const {}, this.research});

  /// By the code of a decision, whether it takes a second person.
  final Map<String, bool> two;

  /// By the code of a subject, how often it is looked at.
  final Map<String, String> often;

  /// Whether research may cost money. Null while nobody touched it.
  final bool? research;

  CenterWishes askTwoFor(Object? decision, bool on) =>
      CenterWishes(two: {...two, '$decision': on}, often: often, research: research);

  CenterWishes lookAt(Object? subject, String cadence) =>
      CenterWishes(two: two, often: {...often, '$subject': cadence}, research: research);

  CenterWishes payForResearch(bool on) => CenterWishes(two: two, often: often, research: on);

  bool takesTwo(Json decision) => two['${decision['code']}'] ?? _takesTwo(decision);

  /// How often a subject of `subjects` is looked at.
  String cadenceOf(Json row) => often[_subjectOf(row)] ?? _cadenceOf(row);

  bool paysForResearch(Json now) => research ?? _pays(now);

  /// How many things differ from what is in force in [now], and what is sent to change them.
  ({int count, Json body}) against(Json now) {
    // Some take two people by what they are. They are named to the reader and never sent.
    final offered = rowsOf(now['decisions']).where((one) => one['always_needs_two'] != true);
    final turned = offered.where((one) => takesTwo(one) != _takesTwo(one)).length;
    final moved = {
      for (final row in rowsOf(now['subjects']))
        if (cadenceOf(row) != _cadenceOf(row)) _subjectOf(row): cadenceOf(row),
    };
    final paid = paysForResearch(now) != _pays(now);

    return (
      count: turned + moved.length + (paid ? 1 : 0),
      body: {
        // All of them, and not those that changed: the server takes the list as it is to stand.
        if (turned > 0)
          'two_people_for': [
            for (final one in offered)
              if (takesTwo(one)) '${one['code']}',
          ],
        if (moved.isNotEmpty) 'cadences': moved,
        if (paid) 'paid_research': paysForResearch(now),
      },
    );
  }

  static bool _takesTwo(Json decision) => decision['needs_two'] == true;
  static String _subjectOf(Json row) => '${mapOf(row['subject'])['code']}';
  static String _cadenceOf(Json row) => '${mapOf(row['cadence'])['code']}';
  static bool _pays(Json now) => mapOf(now['paid_research'])['on'] == true;
}

/// Asking for a second person where nobody else may decide would leave a decision nobody can take.
/// One that asks for one already can still be turned off, whoever is left to decide it.
bool cannotAskTwo(Json decision, {required bool on}) => _mayDecide(decision) < 2 && !on;

int _mayDecide(Json decision) => (decision['who_may_decide'] as num?)?.toInt() ?? 0;

/// Whether an estimate can stop where a register is turned off, given what stays owed there: where a
/// registration is on record as ended, or where not everybody could be listed.
bool mayStopEstimates(Object? staysOwed) {
  final stays = mapOf(staysOwed);

  return stays['may_stop_estimates'] == true &&
      (((stays['not_listed'] as num?) ?? 0) > 0 ||
          rowsOf(stays['entities'])
              .expand((one) => rowsOf(one['books']))
              .expand((book) => rowsOf(book['estimates']))
              .any((row) => row['may_stop'] == true));
}

/// Whom a decision about a part is for, once that is said: nobody named is everybody.
Json? decidedFor(Json answers) {
  String? chosen(String name) => (answers[name] as (String, String, String?)?)?.$1;

  return switch (answers['where']) {
    'everywhere' => const {},
    'place' => switch (chosen('jurisdiction_id')) {
      final place? => {'jurisdiction_id': place},
      null => null,
    },
    'company' => switch (chosen('legal_entity_id')) {
      final entity? => {'legal_entity_id': entity},
      null => null,
    },
    _ => null,
  };
}

/// One thing the center needs from outside, with the parts that say nothing until it is here and
/// those that would only say more.
typedef Need = ({Json need, List<Json> waiting, List<Json> better});

/// Every need once: what is missing first, and among those what most parts wait for.
List<Need> needsOfAll(List<Json> parts) {
  final found = <String, Need>{};

  for (final part in parts) {
    for (final need in rowsOf(part['needs'])) {
      final held = found.putIfAbsent('${need['key']}', () => (need: need, waiting: [], better: []));
      (need['nothing_without_it'] == true ? held.waiting : held.better).add(part);
    }
  }

  const order = ['missing', 'each_time', 'there'];
  int rank(Need one) => order.indexOf('${mapOf(one.need['standing'])['code']}');

  // Two alike keep the order of the parts, which `sort` alone does not promise.
  final kept = found.values.toList();

  return [...kept]..sort((a, b) {
    final standing = rank(a) - rank(b);
    if (standing != 0) return standing;
    final waiting = b.waiting.length - a.waiting.length;

    return waiting != 0 ? waiting : kept.indexOf(a) - kept.indexOf(b);
  });
}
