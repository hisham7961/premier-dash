/// What follows from a report of harm and from a recall alike: the duties approved rules say it began,
/// the letters to authorities about it, and who has what to do.
///
/// A letter is opened here with what is on record already. Writing it, approving it, recording that a
/// person handed it in and what became of it are on the letter's own page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/legal_choices.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'compliance_pieces.dart' show DateDue, StateChip;
import 'duty_pieces.dart' show StatusWord;
import 'legal_links.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'work_pieces.dart';

const _settled = {'compliant', 'not_applicable'};
const _letterSignals = {
  'approved': Signal.info,
  'sent': Signal.info,
  'received': Signal.info,
  'accepted': Signal.positive,
  'rejected': Signal.danger,
};
const _taskSignals = {'done': Signal.positive, 'blocked': Signal.warning, 'cancelled': Signal.none};

/// The duties it began, and the letters about it.
class CaseFollows extends StatelessWidget {
  const CaseFollows(
    this.record, {
    super.key,
    required this.auth,
    required this.filters,
    required this.prepare,
  });

  /// The answer about the report or the recall.
  final Json record;
  final AuthController auth;
  final FiltersController filters;

  /// Opens a letter, or gives back the one that was not sent yet. Null where this reader writes none.
  final Future<Json> Function(Json body)? prepare;

  Future<void> _read(BuildContext context, Object made) async {
    final letter = made as Json;
    final open = legalLink(
      context,
      '/legal/correspondence/${letter['id']}?entity=${letter['legal_entity_id']}',
      auth: auth,
      filters: filters,
    );
    await open?.call();
    if (context.mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final duties = rowsOf(record['duties']);
    final letters = rowsOf(record['letters']);
    final note = saidOf(strings, record['duties_note']);
    String said(String key, [Map<String, Object?>? args]) =>
        strings('legal.products.follows.$key', args);
    VoidCallback? into(Object? link) =>
        legalLink(context, link as String?, auth: auth, filters: filters);

    Widget write(String label, Json body) =>
        ActRow([RecordAct(label, () => prepare!(body))], done: (made) => _read(context, made));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Panel(
          title: said('duties'),
          rows: [
            if (note != null) NothingYet(note),
            for (final duty in duties)
              RecordRow(
                title: isolated(inLanguage(strings, duty['title'], duty['title_ar']) ?? ''),
                end: StatusWord(duty['compliance_status']),
                lines: [
                  inLanguage(strings, duty['doubt'], duty['doubt_ar']),
                  said('to', {
                    'authority': named(
                      inLanguage(strings, duty['authority'], duty['authority_ar']) ??
                          said('noAuthority'),
                    ),
                    'place': named(inLanguage(strings, duty['place'], duty['place_ar'])),
                  }),
                  if (duty['form'] != null) said('form', {'form': named(duty['form'])}),
                  if (duty['channel'] != null) said('channel', {'channel': named(duty['channel'])}),
                  if (duty['due_on'] == null) said('noDay'),
                ],
                onTap: into(duty['link']),
                children: [
                  if (duty['due_on'] case final String on)
                    DateDue(
                      on,
                      what: strings('legal.duty.due'),
                      settled:
                          _settled.contains(duty['compliance_status']) ||
                          duty['lifecycle_state'] == 'closed',
                    ),
                  if (prepare != null) write(said('prepare'), {'duty_id': idOf(duty['id'])}),
                ],
              ),
          ],
        ),
        Panel(
          title: said('letters'),
          note: said('lettersNote'),
          rows: [
            if (letters.isEmpty) NothingYet(said('lettersNone')),
            for (final letter in letters)
              RecordRow(
                title: switch (subjectOf(strings, letter)) {
                  final subject? => isolated(subject),
                  null => strings('legal.letter.subjectWithheld'),
                },
                quiet: subjectOf(strings, letter) == null,
                end: StateChip(
                  saidOf(strings, letter['state_label']) ?? '',
                  _letterSignals[letter['state']] ?? Signal.none,
                ),
                lines: [
                  together(strings, [
                    strings('legal.letter.direction.${letter['direction']}'),
                    named(nameOf(strings, letter['authority']) ?? said('namesNobody')),
                  ]),
                  strings('legal.shared.since', {'on': formats.date('${letter['since']}')}),
                ],
                onTap: into(letter['link']),
              ),
          ],
          foot: prepare == null
              ? null
              : write(said(duties.isEmpty ? 'prepare' : 'prepareOther'), const {}),
        ),
      ],
    );
  }
}

/// Who has what to do about a report of harm, a recall or a market's file, and by when.
class CaseWork extends StatelessWidget {
  const CaseWork(this.title, this.tasks, {super.key, required this.auth, required this.add});

  final String title;
  final List<Json> tasks;
  final AuthController auth;

  /// The sheet that gives somebody work. Null where this reader gives none.
  final Widget Function()? add;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.products.recalls.$key');

    return Panel(
      title: title,
      rows: [
        if (tasks.isEmpty) NothingYet(said('workNone')),
        for (final task in tasks)
          RecordRow(
            title: task['words_withheld'] == true
                ? strings('legal.products.follows.taskWithheld')
                : isolated('${task['title']}'),
            quiet: task['words_withheld'] == true,
            end: StateChip(
              said('taskState.${task['state']}'),
              _taskSignals[task['state']] ?? Signal.info,
            ),
            lines: [
              if (task['detail'] != null) named(task['detail']),
              inTurn([
                task['responsible'] == null
                    ? strings('legal.duty.work.unheld')
                    : named(task['responsible']),
                if (task['target_on'] case final String on) '${said('dueOn')} ${formats.date(on)}',
              ]),
            ],
            children: [
              ActRow([
                handOn(
                  strings,
                  auth,
                  task['hand_on'],
                  title: task['words_withheld'] == true ? null : task['title'] as String?,
                ),
              ], done: (answer) => workDone(context, answer)),
            ],
          ),
      ],
      foot: switch (add) {
        final sheet? => ActRow([RecordAct.asking(said('addTask'), sheet)]),
        null => null,
      },
    );
  }
}

/// Something to do about one [record], given to one of the people who can open it. [held] is what is
/// proposed.
Widget workSheet(
  BuildContext context,
  AuthController auth, {
  required String kind,
  required Json record,
  required Future<Object?> Function(Json body) send,
  Json held = const {},
}) {
  final strings = Strings.of(context);
  String said(String key) => strings('legal.products.recalls.$key');

  return ReadySheet<List<Json>>(
    load: () =>
        LegalChoices(auth.api)
            .holders(kind, entity: record['legal_entity_id'], company: record['company_id']),
    builder: (context, people) => AskSheet(
      title: said('addTask'),
      action: strings('app.save'),
      held: held,
      asks: (_) => [
        FormAsk.words('title', said('task'), required: true),
        FormAsk.words('detail', said('detail'), lines: 2),
        pickAsk(
          'responsible_user_id',
          said('responsible'),
          hint: said('responsibleHint'),
          choices: peopleChoices(people),
          required: true,
        ),
        FormAsk.day('target_on', said('dueOn')),
      ],
      send: send,
    ),
  );
}
