/// What whoever governs does with a skill, for every office at once: put it on in the version that was read, and
/// turn it off, which stops it at once.
library;

import '../../../../data/workforce/skills_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../parts/asking.dart';
import '../studio/step_asks.dart' show ownWords;
import 'skill_parts.dart';

/// Puts [skills] on with one note. Another version or state that came meanwhile is refused, and the page behind
/// shows it.
PageAct putOnAct(Strings strings, SkillsRepository library, List<Json> skills) {
  String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'acts.$key', args);

  return askAct(
    word('putOn'),
    title: skills.length == 1
        ? word('putOnOne', {'skill': isolated(ownWords(strings, skills.single) ?? '')})
        : strings.plural('workforce.skills.acts.putOnSeveral', skills.length),
    body: word('putOnBody'),
    asks: () async =>
        (_) => [noteAsk('note', word('note'), hint: word('noteHint'))],
    send: (answers) => library.putOn(skills, '${answers['note']}'),
    done: word('isOn'),
  );
}

PageAct turnOffAct(Strings strings, SkillsRepository library, Json skill) {
  String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'acts.$key', args);

  return askAct(
    word('turnOff'),
    title: word('turnOffOne', {'skill': isolated(ownWords(strings, skill) ?? '')}),
    body: word('turnOffBody'),
    danger: true,
    asks: () async =>
        (_) => [noteAsk('reason', word('reason'), hint: word('reasonHint'))],
    send: (answers) => library.turnOff('${skill['key']}', '${answers['reason']}'),
    done: word('isOff'),
  );
}
