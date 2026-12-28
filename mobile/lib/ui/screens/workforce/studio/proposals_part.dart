/// Who could be taken in, or helped, and why: each reason with its count and its day. A proposal makes nobody
/// and gives nothing. And who approves employees whose field weighs most: law, audit and finance.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/words.dart' show beside;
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

        return RowsCard(
          title: word('title'),
          note: word('asOf', {'when': dayOf(context, now['as_of'])}),
          empty: word('none'),
          rows: [for (final one in proposals) _proposal(context, one)],
          foot: [
            if (more > 0) QuietLine(strings.plural('workforce.studio.proposals.more', more)),
            if (aside.isNotEmpty)
              Folded(
                title: strings.plural('workforce.studio.proposals.putAside', aside.length),
                flush: true,
                children: [for (final one in aside) _aside(context, one)],
              ),
          ],
        );
      },
    );
  }

  Widget _proposal(BuildContext context, Json one) {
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

    return RowTile(
      title: title,
      lines: [if (kind == 'appoint') ownWords(strings, one['role'], 'about')],
      acts: [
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
      ],
      children: [
        for (final why in rowsOf(one['reasons']))
          MarkedLine(
            Signs.goOn,
            '${ownWords(strings, why)}. ${word('counted', {'when': dayOf(context, why['as_of'])})}',
          ),
        ?factOr(word('skills'), listed(context, one['skills'])),
        if (one['level'] != null)
          FactRow(word('level'), value: levelTold(strings, one['level'], isShort: true)),
        ?factOr(word('risk'), ownWords(strings, one['risk'])),
        FactRow(
          word('cost'),
          child: cost['state'] == 'estimated'
              ? Wrap(
                  spacing: 6,
                  children: [
                    Text(word('usual')),
                    MoneyText('${cost['usual']}', currency: cost['currency'] as String?),
                    Text(word('most')),
                    MoneyText('${cost['most']}', currency: cost['currency'] as String?),
                  ],
                )
              : ProseText(ownWords(strings, cost, 'said') ?? ''),
        ),
        ?factOr(word('here'), listed(context, here)),
        ?factOr(word('shared'), listed(context, instead['shared'])),
        LinksBeside([
          if (beginsWith != null) LinkLine(word('begin'), beginsWith),
          // Whoever is here already, and whom a proposal would help, are opened by name.
          for (final who in {
            for (final one in [if (kind != 'appoint') ...rowsOf(one['employees']), ...here])
              one['id']: one,
          }.values)
            if (to('/workforce/employees/${who['id']}?office=$office') case final open?)
              LinkLine(word('openWho', {'name': isolated(ownWords(strings, who) ?? '')}), open),
        ]),
      ],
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
      builder: (context, now) => RowsCard(
        title: word('title'),
        note: word('note'),
        rows: [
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

    return RowTile(
      title: called,
      lines: [if (people.isEmpty) word('nobody')],
      acts: [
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
      ],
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
                  Text(word('cannot'), style: TextStyle(color: PremierColors.of(context).warning)),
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
      ],
    );
  }
}
