/// Who could be taken in, or helped, and why: each reason with its count and its day. A proposal makes nobody
/// and gives nothing. And who approves employees whose field weighs most: law, audit and finance.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show beside;
import '../academy/academy_words.dart' show Quiet;
import '../closed_office.dart' show listOfActs;
import '../parts/amounts.dart' show levelTold;
import '../parts/asking.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/who.dart';
import 'step_asks.dart';
import 'studio_parts.dart';

class ProposalsPart extends StatelessWidget {
  const ProposalsPart(
    this.studio, {
    super.key,
    required this.office,
    required this.auth,
    required this.filters,
  });

  final StudioRepository studio;
  final int office;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'proposals.$key', args);

    return AsyncSection<Json>(
      title: word('title'),
      load: studio.proposals,
      rows: 3,
      panel: true,
      builder: (context, now) {
        final proposals = rowsOf(now['proposals']);
        final aside = rowsOf(now['put_aside']);
        final more = (now['more'] as num? ?? 0).toInt();

        return RowPanel(
          title: word('title'),
          about: word('asOf', {'when': dayOf(context, now['as_of'])}),
          foot: more > 0 ? Quiet(strings.plural('workforce.studio.proposals.more', more)) : null,
          children: [
            if (proposals.isEmpty) Blank(title: word('none'), room: Room.row),
            ShortList([
              for (final one in proposals) _proposal(context, one, asOf: now['as_of']),
            ], first: 4),
            if (aside.isNotEmpty)
              FoldRow(
                name: strings.plural('workforce.studio.proposals.putAside', aside.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final one in aside) _aside(context, one)],
                ),
              ),
          ],
        );
      },
    );
  }

  /// What it is about in one row, and why, at what cost and what can be done about it under it.
  Widget _proposal(BuildContext context, Json one, {Object? asOf}) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'proposals.$key', args);
    final kind = mapOf(one['kind'])['key'];
    final title = word('titles.$kind', {
      'role': isolated(ownWords(strings, one['role']) ?? ''),
      'who': listed(context, one['employees']),
      'skill': isolated(ownWords(strings, one['skill']) ?? ''),
    });
    final (cost, instead) = (mapOf(one['cost']), mapOf(one['instead']));
    final here = rowsOf(instead['here']);
    final begin = Uri(
      path: '/workforce/studio/new',
      queryParameters: {
        'from': 'role:${mapOf(one['role'])['key']}',
        'proposal': '${one['key']}',
        'office': '$office',
      },
    );
    VoidCallback? to(String link) => wayTo(context, link, auth: auth, filters: filters);
    final beginsWith = listOfActs(one).contains('begin') ? to('$begin') : null;

    final (helped, skills) = (rowsOf(one['employees']), rowsOf(one['skills']));
    final acts = <PageAct>[
      if (beginsWith != null) PageAct.taking(word('begin'), (_) async => beginsWith()),
      if (listOfActs(one).contains('renew'))
        askAct(
          word('renew'),
          title: word('renewTitle', {'who': listed(context, one['employees'])}),
          body: word('renewBody'),
          asks: () async =>
              (_) => const <FormAsk>[],
          send: (_) => studio.renew('${one['key']}'),
          done: word('isRenewed'),
        ),
      if (listOfActs(one).contains('put_aside'))
        askAct(
          word('aside'),
          title: word('asideTitle', {'what': title}),
          body: word('asideBody'),
          asks: () async =>
              (_) => [noteAsk('because', word('because'))],
          send: (answers) => studio.putAside('${one['key']}', '${answers['because']}'),
          done: word('isAside'),
        ),
    ];
    final about = kind == 'appoint'
        ? ownWords(strings, one['role'], 'about')
        : skills.isEmpty
        ? ownWords(strings, one['kind'])
        : listed(context, skills);

    return FoldRow(
      lead: helped.isEmpty
          ? const SignMark(Signs.add)
          : WhoFace(Somebody.from({...helped.first, 'being': 'ai'})!, size: 38, isMarked: false),
      name: title,
      about: about,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final why in rowsOf(one['reasons']))
            ProseText(
              '${(ownWords(strings, why) ?? '').replaceFirst(RegExp(r'\.$'), '')}.'
              // The day all of them were counted on stands over the rows.
              '${why['as_of'] == asOf ? '' : ' ${word('counted', {'when': dayOf(context, why['as_of'])})}.'}',
            ),
          Pairs([
            // Of somebody who is here already they stand under the name.
            if (kind == 'appoint' && skills.isNotEmpty) (word('skills'), listed(context, skills)),
            if (one['level'] != null)
              (word('level'), levelTold(strings, one['level'], isShort: true)),
            if (ownWords(strings, one['risk']) case final risk?) (word('risk'), risk),
            (
              word('cost'),
              cost['state'] == 'estimated'
                  ? beside(strings, [
                      for (final key in const ['usual', 'most'])
                        '${word(key)} ${isolated('${cost[key]} ${cost['currency'] ?? ''}'.trim())}',
                    ])
                  : ownWords(strings, cost, 'said') ?? '',
            ),
            if (here.isNotEmpty) (word('here'), listed(context, here)),
            if (rowsOf(instead['shared']).isNotEmpty)
              (word('shared'), listed(context, instead['shared'])),
          ]),
          if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1), firm: false),
          LinksBeside([
            // Whoever is here already, and whom a proposal would help, are opened by name.
            for (final who in {
              for (final one in [if (kind != 'appoint') ...rowsOf(one['employees']), ...here])
                one['id']: one,
            }.values)
              if (to('/workforce/employees/${who['id']}?office=$office') case final open?)
                LinkLine(word('openWho', {'name': isolated(ownWords(strings, who) ?? '')}), open),
          ]),
        ],
      ),
    );
  }

  Widget _aside(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, 'proposals.$key');

    return RowTile(
      title: ownWords(strings, one['role']) ?? ownWords(strings, one['kind']) ?? '',
      lines: [
        isolated('${one['because'] ?? ''}'),
        beside(strings, [ownWords(strings, one['by']), dayOf(context, one['at'])]),
      ],
      acts: [
        if (listOfActs(one).contains('take_back'))
          askAct(
            word('back'),
            title: word('backTitle'),
            record: ownWords(strings, one['role']) ?? ownWords(strings, one['kind']),
            body: word('backBody'),
            asks: () async =>
                (_) => const <FormAsk>[],
            send: (_) => studio.takeBack(idOf(one['id'])),
            done: word('isBack'),
          ),
      ],
    );
  }
}

/// Until somebody is named for a field, whoever governs the office approves its employees.
class ApproversPart extends StatelessWidget {
  const ApproversPart(this.studio, {super.key});

  final StudioRepository studio;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, 'approvers.$key');

    return AsyncSection<Json>(
      title: word('title'),
      load: studio.approvers,
      rows: 3,
      panel: true,
      builder: (context, now) => RowPanel(
        title: word('title'),
        about: word('note'),
        children: [
          for (final field in rowsOf(now['fields']))
            _field(context, field, names: listOfActs(now).contains('name')),
        ],
      ),
    );
  }

  Widget _field(BuildContext context, Json field, {required bool names}) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'approvers.$key', args);
    final (called, people) = (ownWords(strings, field) ?? '', rowsOf(field['people']));
    String? nameOf(Json one, String who) => ownWords(strings, one[who]);

    final acts = [
      if (names)
        askAct(
          word('name'),
          title: word('nameTitle', {'field': called}),
          body: word('nameBody'),
          asks: () async {
            final people = await studio.approverCandidates();

            return (_) => [
              FormAsk.choice('user', word('who'), [
                for (final one in people)
                  ('${one['id']}', isolated(ownWords(strings, one) ?? ''), null),
              ], required: true),
              noteAsk('because', word('because')),
            ];
          },
          send: (answers) => studio.nameApprover(
            '${field['key']}',
            idOf(answers['user']),
            '${answers['because']}',
          ),
          done: word('isNamed'),
        ),
    ];
    if (people.isEmpty && acts.isEmpty) return EntryRow(name: called, about: word('nobody'));

    final lost = [
      for (final one in people)
        if (one['can'] == false) one,
    ];

    return FoldRow(
      name: called,
      about: people.isEmpty
          ? word('nobody')
          : beside(strings, [for (final one in people) nameOf(one, 'person')]),
      // Whoever can approve no more is not put away: the field waits for somebody else.
      beneath: lost.isEmpty
          ? null
          : Text(
              '${people.length > 1 ? '${formatsOf(context).list([for (final one in lost) ?nameOf(one, 'person')])}: ' : ''}'
              '${word('cannot')}',
              style: context.type.bodyMedium?.copyWith(color: context.hues.amber.ink),
            ),
      isBeneathKept: false,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final one in people)
            WhoLine(
              {...mapOf(one['person']), 'being': 'human'},
              size: 32,
              beneath: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  ProseText(isolated('${one['because'] ?? ''}')),
                  QuietLine(
                    word('by', {
                      'name': nameOf(one, 'named_by') ?? '',
                      'when': dayOf(context, one['named_at']),
                    }),
                  ),
                  if (one['can'] == false)
                    Text(
                      word('cannot'),
                      style: TextStyle(color: PremierColors.of(context).warning),
                    ),
                  if (listOfActs(one).contains('end'))
                    ActBar(
                      firm: false,
                      first: askAct(
                        word('end'),
                        title: word('endTitle', {
                          'name': isolated(nameOf(one, 'person') ?? ''),
                          'field': called,
                        }),
                        body: word('endBody'),
                        danger: true,
                        asks: () async =>
                            (_) => const <FormAsk>[],
                        send: (_) => studio.endApprover(idOf(one['id'])),
                        done: word('isEnded'),
                      ),
                    ),
                ],
              ),
            ),
          if (acts.isNotEmpty) ActBar(first: acts.first, firm: false),
        ],
      ),
    );
  }
}
