/// What the monitoring says of a look, from what the server sends.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'duties.dart';
import 'json.dart';
import 'papers.dart';

/// What comes round for an entity without being one of the subjects that are watched.
const passes = ['re_evaluation', 'look_back', 'standing_task'];

String lookState(Json look) => '${mapOf(look['state'])['code']}';

/// Ended before it could answer for anything.
bool isUnfinished(Json look) => const {'failed', 'refused'}.contains(lookState(look));

/// What a look had to leave out: companies it was not let into, and what could not be read in the
/// rest.
List<Json> gapsOf(Json look) => [...rowsOf(look['left_out']), ...rowsOf(look['not_looked'])];

int foundBy(Json look) => (look['found'] as num?)?.toInt() ?? 0;

/// What the last looks came to, in subjects.
({int found, int unfinished, int blind, int never}) summedUp(List<Json> rows) {
  final looks = [for (final row in rows) ?mapOrNull(row['last'])];

  return (
    found: looks.where((look) => foundBy(look) > 0).length,
    unfinished: looks.where(isUnfinished).length,
    blind: looks.where((look) => !isUnfinished(look) && gapsOf(look).isNotEmpty).length,
    never: rows.length - looks.length,
  );
}

/// The subjects a reader has something to do about first, and otherwise in the server's order.
List<Json> worthReadingFirst(List<Json> rows) {
  int rank(Json row) => switch (mapOrNull(row['last'])) {
    final look? when foundBy(look) > 0 => 0,
    final look? when isUnfinished(look) => 1,
    final look? when gapsOf(look).isNotEmpty => 2,
    _ => 3,
  };

  return [for (var at = 0; at <= 3; at++) ...rows.where((row) => rank(row) == at)];
}

/// Whether nothing of it was there at the look before.
bool isWhollyNew(Json finding) {
  final all = (finding['how_many'] as num?)?.toInt() ?? 0;

  return all > 0 && (finding['how_many_new'] as num?)?.toInt() == all;
}

/// "Confirmed orders with no invoice: 145, 3 of them new".
String findingLine(Strings strings, Json finding) {
  final count = Formats(strings.locale.languageCode).count;
  final all = (finding['how_many'] as num?)?.toInt() ?? 0;
  final fresh = (finding['how_many_new'] as num?)?.toInt() ?? 0;
  final said = {
    'what': saidOf(strings, finding['what']) ?? '',
    'n': count(all),
    'new': count(fresh),
  };

  return switch (fresh) {
    0 => strings('legal.monitoring.finding', said),
    _ when fresh == all => strings('legal.monitoring.findingAllNew', said),
    _ => strings('legal.monitoring.findingNew', said),
  };
}

/// What is said of each record of a finding, where the server says more of one than that it was found.
List<String> saidOfEach(Strings strings, Json finding) => [
  for (final one in listOf(finding['said'])) ?saidOf(strings, one),
];

/// What was left out and why, with whose it was.
String gapLine(Strings strings, Json gap) {
  final why = saidOf(strings, gap['why']) ?? '';
  final company = mapOrNull(gap['company']);
  final hidden = gap['is_company_withheld'] == true;
  if (company == null && !hidden) return why;

  return strings('legal.monitoring.missedIn', {
    'company': hidden ? strings('legal.monitoring.hiddenCompany') : named(company!['name']),
    'why': why,
  });
}

String _subjectOf(Json look) => '${mapOf(look['subject'])['code']}';

/// Whether what came of it is one sentence and not a list: it found nothing, or it is a look back.
bool isOneSentence(Json look) =>
    lookState(look) == 'finished' && (foundBy(look) == 0 || _subjectOf(look) == 'look_back');

/// That sentence.
String emptyHanded(Strings strings, Json look) => switch (_subjectOf(look)) {
  're_evaluation' => switch (listOf(look['touched']).length) {
    0 => strings('legal.monitoring.nothingMoved'),
    final moved => strings.plural('legal.monitoring.moved', moved),
  },
  'look_back' => switch (foundBy(look)) {
    0 => strings('legal.monitoring.nothingPlaced'),
    final placed => strings.plural('legal.monitoring.placed', placed),
  },
  _ => strings('legal.monitoring.nothing'),
};

/// The books a look opened, its own among them, and how many more there were that this reader may
/// not name.
String booksRead(Strings strings, Json look) {
  final read = rowsOf(look['companies_read']);
  final names = [
    if (look['read_own_entries'] == true) strings('legal.monitoring.ownBooks'),
    for (final one in read) named(one['name']),
  ];
  final hidden = ((look['companies_read_count'] as num?)?.toInt() ?? 0) - read.length;
  if (names.isEmpty && hidden <= 0) return strings('legal.monitoring.noCompanies');

  return Formats(strings.locale.languageCode)
      .list([...names, if (hidden > 0) strings.plural('legal.monitoring.moreCompanies', hidden)]);
}
