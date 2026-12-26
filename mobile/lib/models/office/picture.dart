/// The picture of an office as the server gives it (`GET now`, `GET events`), read for the page: the same
/// reading as the web's `lib/workforce/office.js`.
///
/// Nobody's state is worked out here. What the page counts, it counts out of the figures it was given, and the
/// sentences, steps and reasons it prints are theirs.
library;

import 'dart:convert';

import '../json.dart';
import '../papers.dart' show Json, rowsOf;

typedef Figure = Json;

/// The signs of the picture, each with a drawing of its own beside its colour.
enum OfficeSign {
  busy,
  waits,
  review,
  stopped,
  failed,
  done,
  old,
  free,
  none;

  /// A full disc. The others are a ring, told apart by its line.
  bool get isDisc => index < old.index;
}

/// The states somebody can have, in the order the counts stand in. Every state stands in one of them, so that
/// together they are everybody. The three with `always` stand also at nought.
enum OfficeStanding {
  working(['working'], OfficeSign.busy, always: true),
  meeting(['meeting'], OfficeSign.busy),
  reviewing(['reviewing'], OfficeSign.review),
  waiting(['waiting_approval', 'waiting_answer'], OfficeSign.waits, always: true),
  queued(['queued'], OfficeSign.free),
  available(['available'], OfficeSign.free, always: true),
  done(['done'], OfficeSign.done),
  still(['paused', 'stopping', 'blocked'], OfficeSign.stopped),
  failed(['failed'], OfficeSign.failed),
  unknown(['unknown'], OfficeSign.old),
  away(['off'], OfficeSign.none);

  const OfficeStanding(this.states, this.sign, {this.always = false});
  final List<String> states;
  final OfficeSign sign;
  final bool always;

  bool holds(Figure figure) => states.contains(figure['state']);
}

/// Whoever has nothing in hand bears no mark in the records. In the picture a thin grey ring says so.
OfficeSign signOf(Figure figure) =>
    OfficeSign.values.asNameMap()[figure['mark']] ??
    (const ['available', 'queued'].contains(figure['state']) ? OfficeSign.free : OfficeSign.none);

enum Hands { doing, closed, waiting, nothing }

/// What may be said of somebody's hands: what they do where that is told, that it is not the reader's to know,
/// how much lies there, or nothing; and null where the state says all that is known. Only an employee who is
/// available is known to have nothing: a colleague is asked for nothing but what they began.
Hands? handsOf(Figure figure) => switch (figure) {
  {'doing': Map<dynamic, dynamic> _} => Hands.doing,
  {'is_withheld': true} => Hands.closed,
  {'waiting': final int many} when many > 0 => Hands.waiting,
  {'being': 'ai', 'state': 'available'} => Hands.nothing,
  _ => null,
};

/// How many stand so, and those nobody does only where they always stand.
List<(OfficeStanding, int)> standingsOf(List<Figure> figures) => [
  for (final one in OfficeStanding.values)
    if (figures.where(one.holds).length case final many when many > 0 || one.always) (one, many),
];

/// What somebody has to do something about, the most pressing first.
List<Figure> needsSomebody(List<Figure> figures) => [
  for (final state in const ['failed', 'waiting_approval', 'waiting_answer', 'blocked'])
    ...figures.where((one) => one['state'] == state),
];

/// Those of a department and a role, as the page is narrowed.
List<Figure> among(List<Figure> figures, {String? department, String? role}) => [
  for (final one in figures)
    if ((department == null || '${mapOf(one['department'])['id']}' == department) &&
        (role == null || (one['role'] ?? 'own') == role))
      one,
];

/// Whose place it is: the room somebody is in, or that of their desk.
String? roomOf(Figure figure) => (figure['room'] ?? mapOf(figure['desk'])['room']) as String?;

List<Figure> inRoom(List<Figure> figures, String room) => [
  for (final one in figures)
    if (one['room'] == room || mapOf(one['desk'])['room'] == room) one,
];

/// How the lists are ordered: who needs somebody first, whoever is away last.
int urgencyOf(Figure figure) => const [
  OfficeStanding.failed,
  OfficeStanding.waiting,
  OfficeStanding.still,
  OfficeStanding.unknown,
  OfficeStanding.reviewing,
  OfficeStanding.meeting,
  OfficeStanding.working,
  OfficeStanding.queued,
  OfficeStanding.done,
  OfficeStanding.available,
  OfficeStanding.away,
].indexWhere((one) => one.holds(figure));

/// One answer of the server.
class OfficePicture {
  OfficePicture(this._row)
    : figures = rowsOf(_row['figures']),
      rooms = {
        for (final floor in rowsOf(mapOf(_row['layout'])['floors']))
          for (final room in rowsOf(floor['rooms']))
            '${room['id']}': {...room, 'floor': '${floor['id']}'},
      };

  final Json _row;
  final List<Figure> figures;

  /// Every room of the house by its number, with the floor it is on.
  final Map<String, Json> rooms;

  int get seq => _row['seq'] as int;
  String? get known => _row['known'] as String?;
  int? get officeId => _row['office_id'] as int?;
  String? get asOf => _row['as_of'] as String?;

  /// The same as the clock of the office shows it.
  String? get asOfThere => _row['as_of_there'] as String?;
  int get pollAfter => (_row['poll_after'] as num?)?.toInt() ?? 20;
  Json get office => mapOf(_row['office']);
  String? get zone => office['zone'] as String?;
  Json? get layout => mapOrNull(_row['layout']);
  List<Json> get floors => rowsOf(layout?['floors']);
  List<Json> get gatherings => rowsOf(_row['gatherings']);
  Json get counts => mapOf(_row['counts']);

  /// Whether the house is the same to the last chair. It is after every answer that only says how somebody stands,
  /// and mostly also where everything was asked for anew.
  bool isOfOneHouseWith(OfficePicture other) =>
      identical(_row['layout'], other._row['layout']) ||
      jsonEncode(_row['layout']) == jsonEncode(other._row['layout']);

  bool get isEmpty => layout == null || figures.isEmpty;

  bool may(String act) => listOf(office['may']).contains(act);

  Figure? figure(String? id) {
    for (final one in figures) {
      if (one['id'] == id) return one;
    }
    return null;
  }

  /// `{at_work, of}` of a room or a floor. Null where nobody has a desk.
  Json? countOf(String kind, String id) => switch (mapOrNull(mapOf(counts[kind])[id])) {
    final one? when idOf(one['of'] ?? 0) > 0 => one,
    _ => null,
  };

  String? floorOf(Figure figure) => rooms[roomOf(figure)]?['floor'] as String?;

  /// The rooms a meeting is held in now.
  Set<String> get held => {for (final one in gatherings) ?one['room'] as String?};

  /// The answer of `events` laid over the picture it follows.
  OfficePicture followedBy(Json change) {
    final fresh = {for (final one in rowsOf(change['figures'])) one['id']: one};
    final gone = listOf(change['gone']).toSet();
    final kept = [
      for (final one in figures)
        if (!gone.contains(one['id'])) fresh.remove(one['id']) ?? one,
    ];
    return OfficePicture({
      ..._row,
      for (final key in const [
        'seq',
        'known',
        'as_of',
        'as_of_there',
        'poll_after',
        'gatherings',
        'counts',
      ])
        key: change[key] ?? _row[key],
      'office': {...office, ...mapOf(change['office'])},
      'figures': [...kept, ...fresh.values],
    });
  }

  /// The work that runs now, one after another through the house, floor by floor from the street.
  List<String> get round {
    final order = [for (final floor in floors) '${floor['id']}'];
    final found = [
      for (final one in figures)
        if (one['is_at_work'] == true && one['room'] != null)
          (order.indexOf(floorOf(one) ?? ''), '${one['id']}'),
    ];
    return [
      for (var n = 0; n < order.length; n++)
        for (final (at, id) in found)
          if (at == n) id,
    ];
  }
}
