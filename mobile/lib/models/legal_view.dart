/// What the registers of the Legal & Compliance Center can be narrowed to: a country or a part of
/// one, an activity, and the day they are read on.
library;

import 'json.dart';
import 'papers.dart';

/// One part of the view, and what the server calls it. A page names the parts its answer follows and
/// sends no other: a server asked for a country it does not narrow by answers for every one of them.
enum ViewPart {
  place('jurisdiction_id'),
  activity('activity_code'),
  day('as_of');

  const ViewPart(this.parameter);

  final String parameter;
}

/// The countries, their parts and the activities there are to choose from:
/// `GET /legal/choices/view`. The places the reader's own entities have something in are marked.
class ViewChoices {
  ViewChoices(Json answer)
    : places = rowsOf(mapOf(answer['data'])['places']),
      activities = rowsOf(mapOf(answer['data'])['activities']);

  final List<Json> places;
  final List<Json> activities;

  late final Map<int, Json> _byId = {for (final place in places) idOf(place['id']): place};

  Json? place(Object? id) => _byId[id];

  Json? activity(String? code) => activities.where((one) => one['code'] == code).firstOrNull;

  /// The country a place is in, which for a country is itself.
  Json? countryOf(Object? id) {
    var at = place(id);
    while (at != null && at['level'] != 'country' && place(at['parent_id']) != null) {
      at = place(at['parent_id']);
    }

    return at;
  }

  /// A country, or a bloc of them: whatever is not a part of something else here.
  bool isWhole(Json place) => countryOf(place['id'])?['id'] == place['id'];

  Iterable<Json> get countries => places.where(isWhole);

  Iterable<Json> partsOf(int country) =>
      places.where((place) => !isWhole(place) && countryOf(place['id'])?['id'] == country);
}
