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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'compliance_pieces.dart' show DateDue;
import 'duty_pieces.dart' show StatusWord;
import 'legal_links.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_pieces.dart' show newsOfSignal;
import 'work_pieces.dart';

/// A duty that stands so asks for nothing more.
const settledDuties = {'compliant', 'not_applicable'};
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
        // Where it began none, or none is known yet, one line says so and no empty panel.
        if (duties.isEmpty)
          NoneYet(said('duties'), note ?? '')
        else
          RowPanel(
            title: said('duties'),
            about: note,
            children: [
              for (final duty in duties)
                EntryRow(
                  name: isolated(inLanguage(strings, duty['title'], duty['title_ar']) ?? ''),
                  about: [
                    ?inLanguage(strings, duty['doubt'], duty['doubt_ar']),
                    said('to', {
                      'authority': named(
                        inLanguage(strings, duty['authority'], duty['authority_ar']) ??
                            said('noAuthority'),
                      ),
                      'place': named(inLanguage(strings, duty['place'], duty['place_ar'])),
                    }),
                    if (duty['form'] != null) said('form', {'form': named(duty['form'])}),
                    if (duty['channel'] != null)
                      said('channel', {'channel': named(duty['channel'])}),
                    if (duty['due_on'] == null) said('noDay'),
                  ].join('\n'),
                  goesOn: into(duty['link']) != null,
                  onTap: into(duty['link']),
                  beneath: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.two,
                    children: [
                      StatusWord(duty['compliance_status']),
                      if (duty['due_on'] case final String on)
                        DateDue(
                          on,
                          what: strings('legal.duty.due'),
                          settled:
                              settledDuties.contains(duty['compliance_status']) ||
                              duty['lifecycle_state'] == 'closed',
                        ),
                      if (prepare != null) write(said('prepare'), {'duty_id': idOf(duty['id'])}),
                    ],
                  ),
                ),
            ],
          ),
        if (letters.isEmpty)
          NoneYet(
            said('letters'),
            '${said('lettersNone')}\n${said('lettersNote')}',
            act: prepare == null
                ? null
                : write(said(duties.isEmpty ? 'prepare' : 'prepareOther'), const {}),
          )
        else
          RowPanel(
            title: said('letters'),
            about: said('lettersNote'),
            foot: prepare == null
                ? null
                : write(said(duties.isEmpty ? 'prepare' : 'prepareOther'), const {}),
            children: [
              for (final letter in letters)
                EntryRow(
                  name: switch (subjectOf(strings, letter)) {
                    final subject? => isolated(subject),
                    null => strings('legal.letter.subjectWithheld'),
                  },
                  state: NewsMark(
                    saidOf(strings, letter['state_label']) ?? '',
                    news: newsOfSignal(_letterSignals[letter['state']] ?? Signal.none),
                  ),
                  about: together(strings, [
                    strings('legal.letter.direction.${letter['direction']}'),
                    named(nameOf(strings, letter['authority']) ?? said('namesNobody')),
                    strings('legal.shared.since', {'on': formats.date('${letter['since']}')}),
                  ]),
                  goesOn: into(letter['link']) != null,
                  onTap: into(letter['link']),
                ),
            ],
          ),
      ],
    );
  }
}

/// A part with nothing in it yet: one line with what begins it, and no empty panel.
class NoneYet extends StatelessWidget {
  const NoneYet(this.title, this.says, {super.key, this.act});

  final String title;
  final String says;
  final Widget? act;

  @override
  Widget build(BuildContext context) => Tile(
    padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
    child: EntryRow(name: title, about: says, beneath: act),
  );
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

    final give = switch (add) {
      final sheet? => ActRow([RecordAct.asking(said('addTask'), sheet)]),
      null => null,
    };
    if (tasks.isEmpty) return NoneYet(title, said('workNone'), act: give);

    return RowPanel(
      title: title,
      foot: give,
      children: [
        for (final task in tasks)
          EntryRow(
            name: task['words_withheld'] == true
                ? strings('legal.products.follows.taskWithheld')
                : isolated('${task['title']}'),
            state: NewsMark(
              said('taskState.${task['state']}'),
              news: newsOfSignal(_taskSignals[task['state']] ?? Signal.info),
            ),
            about: [
              if (task['detail'] != null) named(task['detail']),
              inTurn([
                task['responsible'] == null
                    ? strings('legal.duty.work.unheld')
                    : named(task['responsible']),
                if (task['target_on'] case final String on) '${said('dueOn')} ${formats.date(on)}',
              ]),
            ].nonNulls.join('\n'),
            beneath: ActRow([
              handOn(
                strings,
                auth,
                task['hand_on'],
                title: task['words_withheld'] == true ? null : task['title'] as String?,
              ),
            ], done: (answer) => workDone(context, answer)),
          ),
      ],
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
