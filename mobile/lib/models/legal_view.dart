/// What the registers of the Legal & Compliance Center can be narrowed to: a country or a part of
/// one, an activity, the day they are read on, and the legal form of the companies they are of.
library;

import 'json.dart';
import 'papers.dart';

/// One part of the view, and what the server calls it. A page names the parts its answer follows and
/// sends no other: a server asked for a country it does not narrow by answers for every one of them.
enum ViewPart {
  place('jurisdiction_id'),
  activity('activity_code'),
  day('as_of'),

  /// It chooses among companies, so a list of one takes none.
  form('legal_form');

  const ViewPart(this.parameter);

  final String parameter;
}

/// The countries, their parts, the activities and the legal forms there are to choose from:
/// `GET /legal/choices/view`. The places the reader's own entities have something in are marked, and
/// the forms are those their own entities have.
class ViewChoices {
  ViewChoices(Json answer)
    : places = rowsOf(mapOf(answer['data'])['places']),
      activities = rowsOf(mapOf(answer['data'])['activities']),
      forms = [for (final form in listOf(mapOf(answer['data'])['forms'])) '$form'];

  final List<Json> places;
  final List<Json> activities;

  /// As they were written down for the companies: there is no list of them beside that.
  final List<String> forms;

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
