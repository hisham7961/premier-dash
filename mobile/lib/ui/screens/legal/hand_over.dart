/// Giving a piece of work to somebody: only to people who can open what it is about, and never to
/// whoever has it now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/legal_choices.dart';
import '../../../data/work_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'paper_pieces.dart';

/// Answers with the sentence that says whose it is now. [title] is null where it is withheld, and
/// [holder] is the number of whoever has it, null where nobody does.
Widget handOverSheet(
  Strings strings,
  AuthController auth, {
  required Object? task,
  required Object? kind,
  required String? title,
  required Object? holder,
  Object? entity,
  Object? company,
}) => LoadedSheet<List<Json>>(
  load: () async => [
    for (final person in await LegalChoices(
      auth.api,
    ).holders('$kind', entity: entity, company: company, task: task))
      if (person['id'] != holder) person,
  ],
  builder: (_, people) {
    final asked = strings('legal.handOver.title');
    final give = strings('legal.handOver.give');
    final what = [QuoteText(title ?? strings('legal.calendar.withheld'))];

    return people.isEmpty
        ? ActSheet(
            title: asked,
            body: strings('legal.handOver.nobody'),
            action: give,
            onDone: null,
            busy: false,
            refusals: const [],
            children: what,
          )
        : FormSheet(
            title: asked,
            body: strings('legal.handOver.body'),
            action: give,
            head: what,
            asks: (_) => [
              FormAsk.choice(
                'to',
                strings('legal.handOver.to'),
                peopleChoices(people),
                required: true,
              ),
            ],
            send: (answers) async {
              final to = people.firstWhere((person) => '${person['id']}' == '${answers['to']}');
              await WorkRepository(auth.api).handOver(idOf(task), idOf(to['id']));

              return strings('legal.handOver.done', {'name': named(to['name'])});
            },
          );
  },
);
