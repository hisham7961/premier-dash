/// Words of the office that are said in more than one place of it.
library;

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../../models/papers.dart' show Json, inLanguage, together;
import '../parts/who.dart';

String officeSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.office.$key', args);

/// A sentence of the server, `{en, ar}`.
String? saidIn(Strings strings, Object? said) => switch (mapOrNull(said)) {
  final one? => inLanguage(strings, one['en'], one['ar']),
  null => null,
};

/// What a floor or a room is called.
String labelOf(Strings strings, Json? place) =>
    inLanguage(strings, place?['label'], place?['label_ar']) ?? '';

String nameOfFigure(Strings strings, Figure figure) => Somebody.from(figure)?.name(strings) ?? '';

/// Somebody, a room or a floor of the picture by its id.
String nameIn(Strings strings, OfficePicture picture, String id) {
  if (picture.figure(id) case final figure?) return nameOfFigure(strings, figure);
  final place = picture.rooms[id] ?? picture.floors.where((one) => one['id'] == id).firstOrNull;
  return labelOf(strings, place);
}

String? manyOf(Strings strings, Json? count, [String key = 'of']) =>
    count == null ? null : officeSay(strings, key, {'n': count['at_work'], 'of': count['of']});

/// What somebody is at, or else why it is not said or not known. Nothing is said where nothing may be said.
String? doingOf(Strings strings, Figure figure) => switch (handsOf(figure)) {
  Hands.doing => mapOrNull(figure['doing'])?['title'] as String?,
  Hands.waiting => strings.plural(
    'workforce.office.panel.waiting',
    (figure['waiting'] as num).toInt(),
    {'n': figure['waiting']},
  ),
  Hands.nothing => officeSay(strings, 'list.nothing'),
  Hands.closed => officeSay(strings, 'list.closed'),
  null => null,
};

/// Everything a press on somebody would show first, for whoever hears it.
String toldOf(Strings strings, Figure figure) => together(strings, [
  nameOfFigure(strings, figure),
  strings('workforce.parts.being.${figure['being'] == 'ai' ? 'ai' : 'human'}'),
  saidIn(strings, figure['said']) ?? '',
  ?mapOrNull(figure['doing'])?['title'] as String?,
]);

String plainWords(Object? text) => '${text ?? ''}'
    .replaceAll(RegExp('[\u064b-\u0652\u2066-\u2069]'), '')
    .replaceAll(RegExp('[أإآ]'), 'ا')
    .toLowerCase();
