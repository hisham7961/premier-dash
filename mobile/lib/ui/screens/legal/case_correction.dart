/// A case that is under way gets a new day, or what is on record about it is put right.
///
/// Either asks why, and a day that was moved asks for the paper that moved it. The earlier day stays in
/// the history. The rules are the web's (`useCaseCorrection.js`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'case_acts.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking, keptAs;
import 'form_asks.dart' show bothAsks, placeChoices;
import 'paper_pieces.dart';

/// What the form offers: the places, the authorities of every place, and who can be given a case.
typedef _Known = ({List<Json> places, List<Json> authorities, List<Json> people});

class CaseCorrection extends StatelessWidget {
  const CaseCorrection({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  Future<_Known> _ask() async {
    final [places, authorities, people] = await Future.wait([
      desk.papers.places(),
      desk.papers.authorities(),
      desk.holders('risk_corrective_action'),
    ]);

    return (places: places, authorities: authorities, people: people);
  }

  @override
  Widget build(BuildContext context) =>
      ReadySheet<_Known>(load: _ask, builder: (context, known) => _sheet(context, known));

  AskSheet _sheet(BuildContext context, _Known known) {
    final strings = Strings.of(context);
    final asking = Asking(context, desk.auth);
    final places = placeChoices(strings, known.places);
    final people = peopleChoices(known.people);
    String word(String key) => strings('legal.case.correct.$key');
    List<Choice> authoritiesOf(Choice? place) => [
      for (final row in known.authorities)
        if ('${mapOf(row['jurisdiction'])['id']}' == place?.$1)
          ('${row['id']}', nameOf(strings, row) ?? '', null),
    ];

    /// One of [among] by the number this case names it with, or by [name] where it is not offered.
    Choice? chosen(List<Choice> among, String field, Object? name) => one[field] == null
        ? null
        : among.where((choice) => choice.$1 == '${one[field]}').firstOrNull ??
              ('${one[field]}', named(name), null);

    final place = chosen(
      places,
      'jurisdiction_id',
      inLanguage(strings, one['jurisdiction'], one['jurisdiction_ar']),
    );
    final held = <String, dynamic>{
      'kind': (one['hearing_on'] ?? one['action_deadline']) == null ? 'corrected' : 'adjourned',
      keptAs: 'document',
      for (final name in const [
        'hearing_on',
        'action_deadline',
        'title',
        'title_ar',
        'description',
        'description_ar',
        'counterparty',
        'reference',
        'filed_on',
        'posture',
        'forum',
        'forum_name',
      ])
        name: one[name],
      'jurisdiction_id': place,
      'authority_id': chosen(
        authoritiesOf(place),
        'authority_id',
        inLanguage(strings, one['authority'], one['authority_ar']),
      ),
      'responsible_user_id': chosen(people, 'responsible_user_id', one['responsible']),
    };

    /// What can be changed, by what happened. What its reader may not see is not theirs to correct.
    List<FormAsk> about(Json answers) => [
      FormAsk.day('hearing_on', strings('legal.case.move.hearingOn'), hint: word('hearingHint')),
      FormAsk.day('action_deadline', strings('legal.case.form.deadline')),
      if (answers['kind'] == 'corrected') ...[
        if (one['masked'] != true) ...[
          ...bothAsks(strings, 'title', strings('legal.case.form.title'), required: true),
          ...bothAsks(
            strings,
            'description',
            strings('legal.case.form.about'),
            required: true,
            lines: 3,
          ),
          FormAsk.words('counterparty', strings('legal.case.form.counterparty')),
          FormAsk.words('reference', strings('legal.case.reference')),
        ],
        FormAsk.day('filed_on', strings('legal.case.move.filedOn')),
        FormAsk.choice(
          'posture',
          strings('legal.case.side'),
          asking.named(sides, 'legal.risk.casePosture'),
          required: true,
        ),
        FormAsk.choice(
          'forum',
          strings('legal.case.form.forum'),
          asking.named(forums, 'legal.risk.caseForumKind'),
          required: true,
        ),
        pickAsk('jurisdiction_id', strings('legal.risk.place'), choices: places),
        // Settled between the two sides, it is before nobody.
        if (answers['forum'] != 'between_the_parties') ...[
          pickAsk(
            'authority_id',
            strings('legal.shared.authority'),
            hint: strings('legal.shared.authorityHint'),
            choices: authoritiesOf(answers['jurisdiction_id'] as Choice?),
          ),
          FormAsk.words('forum_name', strings('legal.case.form.forumName')),
        ],
        pickAsk('responsible_user_id', strings('legal.risk.form.responsible'), choices: people),
      ],
    ];

    return AskSheet(
      title: word('title'),
      body: word('body'),
      action: strings('app.save'),
      held: held,
      // An authority of one place is none of another.
      settle: (name, answers) {
        if (name == 'jurisdiction_id') answers['authority_id'] = null;
      },
      asks: (answers) => [
        FormAsk.choice(
          'kind',
          word('what'),
          asking.named(const ['adjourned', 'corrected'], 'legal.case.correct.is'),
          required: true,
        ),
        ...about(answers),
        if (answers['kind'] == 'adjourned')
          ...asking.proof(desk.entityId, answers, label: word('paper')),
        FormAsk.words('reason', word('why'), hint: word('whyHint'), lines: 3, required: true),
      ],
      send: (body) async {
        const ofTheAct = ['kind', 'reason', 'document_id', 'correspondence_id', 'paper'];
        final asked = about({...held, 'kind': body['kind']});
        final changed = whatChanged({
          for (final MapEntry(key: name, :value) in body.entries)
            if (!ofTheAct.contains(name) && name != keptAs) name: value,
        }, sendable(asked, held));

        await casesOf(desk).correct(idOf(one['id']), {
          ...changed,
          if (changed['forum'] == 'between_the_parties') ...{
            'forum_name': null,
            'authority_id': null,
          },
          for (final name in ofTheAct) name: ?body[name],
        });

        return word('saved');
      },
    );
  }
}
