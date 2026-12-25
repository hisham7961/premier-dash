/// What an employee can do, and opening a department that is missing where it is chosen.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../../legal/form_asks.dart';
import '../parts/states.dart';
import '../skills/skill_words.dart' show standingOf;
import 'step_asks.dart';

/// The skills of an employee. One that cannot be used here now says why, and what a skill reads is given with
/// it in one press: a skill beyond what the employee may see is refused at work.
class SkillsField extends StatelessWidget {
  const SkillsField({
    super.key,
    required this.library,
    required this.chosen,
    required this.permissions,
    required this.asks,
    required this.rights,
    required this.onChanged,
    required this.onPermissions,
  });

  final List<Json> library;
  final List<String> chosen;
  final List<String> permissions;

  /// Which rights each skill reads with, by its key.
  final Json asks;
  final List<Json> rights;
  final ValueChanged<List<String>> onChanged;
  final ValueChanged<List<String>> onPermissions;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = {for (final one in library) '${one['key']}': one};
    final beyond = {
      for (final key in chosen)
        for (final right in picked(asks[key]))
          if (!permissions.contains(right)) right,
    };
    final notReady = [
      for (final key in chosen)
        if (names[key] case final one? when one['ready'] != true) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        PickField(
          label: studioSay(strings, 'proposals.skills'),
          hint: strings.plural('workforce.phone.studio.skills', chosen.length),
          chosen: chosen,
          choices: [
            for (final one in library)
              (
                '${one['key']}',
                ownWords(strings, one) ?? '${one['key']}',
                one['ready'] == true
                    ? ownWords(strings, one, 'purpose')
                    : stateWord(strings, StateOf.skill, standingOf(one)),
              ),
          ],
          onChanged: onChanged,
        ),
        for (final one in notReady)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              Text(ownWords(strings, one) ?? '${one['key']}'),
              StateMark(StateOf.skill, standingOf(one), why: saidOf(one['said'])),
            ],
          ),
        if (beyond.isNotEmpty)
          NoteBox(
            tone: Urgency.warning,
            lines: [
              studioSay(strings, 'skills.beyond', {
                'rights': formatsOf(context).list([
                  for (final key in beyond)
                    ownWords(strings, rights.where((one) => one['key'] == key).firstOrNull) ?? key,
                ]),
              }),
            ],
            action: Align(
              alignment: AlignmentDirectional.centerStart,
              child: OutlinedButton(
                onPressed: () => onPermissions([...permissions, ...beyond]),
                child: Text(studioSay(strings, 'skills.allow')),
              ),
            ),
          ),
      ],
    );
  }
}

/// `{en, ar}` of the server as [StateMark] takes a sentence.
Json? saidOf(Object? said) => said is Map ? {'text': said['en'], 'text_ar': said['ar']} : null;

/// A department that is not open in this office yet, opened from where it is missing, and chosen at once.
class OpenDepartment extends StatelessWidget {
  const OpenDepartment({
    super.key,
    required this.departments,
    required this.open,
    required this.onOpened,
  });

  /// Every one of the product, `open` or not.
  final List<Json> departments;
  final Future<int?> Function(String key) open;
  final ValueChanged<int> onOpened;

  Future<void> _ask(BuildContext context) async {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, 'department.$key');
    final id = await showSheet<Object>(
      context,
      FormSheet(
        title: word('title'),
        body: word('body'),
        action: word('open'),
        asks: (_) => [
          FormAsk.choice('key', word('which'), [
            for (final one in departments)
              if (one['open'] != true) ('${one['key']}', ownWords(strings, one) ?? '', null),
          ], required: true),
        ],
        send: (answers) => open('${answers['key']}'),
      ),
    );
    if (id == null || !context.mounted) return;
    sayDone(context, word('isOpen'));
    if (id is int) onOpened(id);
  }

  @override
  Widget build(BuildContext context) => departments.every((one) => one['open'] == true)
      ? const SizedBox.shrink()
      : LinkLine(studioSay(Strings.of(context), 'department.notThere'), () => _ask(context));
}
