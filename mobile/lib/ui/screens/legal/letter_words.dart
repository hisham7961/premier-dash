/// The lists letters are described from, with their names in both languages.
library;

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

class LetterWords {
  const LetterWords(this.vocabulary, this.papers);

  static Future<LetterWords> of(Desk desk) async {
    final [words as Json, papers as PaperWords] = await Future.wait<Object>([
      desk.papers.letterWords(),
      PaperWords.of(desk),
    ]);

    return LetterWords(words, papers);
  }

  final Json vocabulary;

  /// Those of the papers a letter is kept with, and the authorities it comes from.
  final PaperWords papers;

  List<String> listed(String name) => [for (final key in listOf(vocabulary[name])) '$key'];

  String _name(Strings strings, String family, Object? key) =>
      labelOf(strings, mapOf(vocabulary[family])['$key'], '$key');

  String kind(Strings strings, Object? key) => _name(strings, 'classification_labels', key);
  String state(Strings strings, Object? key) => _name(strings, 'state_labels', key);
  String severity(Strings strings, Object? key) => _name(strings, 'severity_labels', key);

  List<Choice> kinds(Strings strings) => [
    for (final key in listed('classifications')) (key, kind(strings, key), null),
  ];
  List<Choice> states(Strings strings) => [
    for (final key in listed('states')) (key, state(strings, key), null),
  ];
  List<Choice> severities(Strings strings) => [
    for (final key in listed('severities')) (key, severity(strings, key), null),
  ];
  List<Choice> directions(Strings strings) => [
    for (final key in listed('directions')) (key, strings('legal.letter.direction.$key'), null),
  ];

  /// How near the day to answer by is before it is said to be near.
  int get soon => (vocabulary['due_soon_days'] as num?)?.toInt() ?? 14;

  /// Whether it is somebody outside who did it, so that recording it takes something that shows it.
  bool takesProof(Object? to) => listed('external_states').contains('$to');

  /// How loud each grade is. A letter that asks for nothing serious is not drawn as a warning.
  static Urgency? loud(Object? severity) => switch (severity) {
    'critical' => Urgency.danger,
    'high' => Urgency.warning,
    'medium' => Urgency.info,
    _ => null,
  };
}
