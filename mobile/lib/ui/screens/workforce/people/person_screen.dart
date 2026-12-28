/// One colleague of an office: what they are there, whether they are there now by their own word, and what
/// rests with them. Nothing about them is counted or watched.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, NoteBox;
import '../../legal/compliance_pieces.dart' show FactRow, PageAct, RowTile, RowsCard;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../work/give_work.dart' show giveWork;
import '../work/work_of_somebody.dart';
import '../workforce_links.dart';
import '../talk/talk_words.dart' show talkSay;
import '../workforce_page.dart';
import 'hand_over.dart';
import 'people_screen.dart' show placeAsks, placeIn;
import 'staff_words.dart';

class PersonScreen extends StatefulWidget {
  const PersonScreen({super.key, required this.auth, required this.filters, required this.user});

  final AuthController auth;
  final FiltersController filters;

  /// Their account, by which every link names them.
  final int user;

  @override
  State<PersonScreen> createState() => _PersonScreenState();
}

class _PersonScreenState extends State<PersonScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.person',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final strings = Strings.of(context);
      final staff = StaffRepository(subject.desk);

      return [
        RecordSection(
          missing: peopleSay(strings, 'person.notHere'),
          load: () => staff.person(widget.user),
          builder: (context, one) => SaysItsActs(
            _foot,
            acts: [
              if (mapOrNull(one['colleague'])?['here'] == true &&
                  (widget.auth.user?.can('workforce.assign') ?? false))
                PageAct.taking(
                  strings('workforce.people.employee.give'),
                  (page) => giveWork(
                    page,
                    auth: widget.auth,
                    filters: widget.filters,
                    to: 'u${widget.user}',
                  ),
                ),
              if (mapOrNull(one['colleague'])?['here'] == true &&
                  widget.user != widget.auth.user?.id &&
                  widget.auth.opensPage('workforce.messages'))
                if (workforceLink(
                      context,
                      '/workforce/messages?to=u${widget.user}&office=${subject.desk.office}',
                      auth: widget.auth,
                      filters: widget.filters,
                    )
                    case final write?)
                  PageAct.taking(talkSay(strings, 'write.open'), (_) async => write()),
              ..._acts(strings, staff, one),
            ],
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _head(context, strings, one),
                WorkOfSomebody(
                  'u${widget.user}',
                  words: 'person',
                  office: subject,
                  auth: widget.auth,
                  filters: widget.filters,
                ),
                for (final (part, also) in const [
                  ('answers_for', null),
                  ('assistants', null),
                  ('manages', 'manages_people'),
                  ('reviews', null),
                ])
                  if ([...rowsOf(one[part]), ...rowsOf(one[also])] case final others
                      when others.isNotEmpty)
                    _others(context, strings, subject, part, others),
                if (listOf(one['departments']).isNotEmpty)
                  RowsCard(
                    title: peopleSay(strings, 'person.departments'),
                    most: 5,
                    rows: [
                      for (final department in rowsOf(one['departments']))
                        ListTile(title: Text(namedIn(strings, department) ?? '')),
                    ],
                  ),
                if (listOf(one['may_approve']).isNotEmpty) _mayApprove(strings, one),
              ],
            ),
          ),
        ),
      ];
    },
  );

  Widget _head(BuildContext context, Strings strings, Json one) {
    String t(String key, [Map<String, Object?>? args]) => peopleSay(strings, 'person.$key', args);
    final orders = idOf(one['open_orders'] ?? 0);
    final answered = idOf(one['answered_for'] ?? 0);
    // Somebody who only reaches the office has no part in it, and is said to have none.
    final part = mapOrNull(one['colleague']);
    final isHere = part?['here'] != false;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          WhoLine(
            one['who'],
            size: 52,
            beneath: part == null ? QuietLine(t('noColleague')) : StandingMark(part),
          ),
          if (one['is_an_owner'] == true) QuietLine(t('isOwner')),
          if (isHere && part?['standing'] != null && part?['standing_at'] != null)
            QuietLine(t('saidAt', {'when': momentOf(context, part!['standing_at'])})),
          // Their last day is over and things still rest with them: somebody has to say to whom they go.
          if (!isHere && listOfActs(part!).contains('leave'))
            NoteBox(tone: Urgency.warning, lines: [t('stillTheirs')]),
          if (one['reaches_the_office'] == false)
            NoteBox(tone: Urgency.warning, lines: [t('noReach')]),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (part != null) ...[
                FactRow(t('part'), value: partTold(strings, part['part'])),
                FactRow(
                  t('manager'),
                  value: nameOrNobody(strings, asPerson(part['manager'])),
                  quiet: part['manager'] == null,
                ),
                if (part['from_on'] != null)
                  FactRow(t('from'), value: dayOf(context, part['from_on'])),
                if (part['until_on'] != null)
                  FactRow(t('until'), value: dayOf(context, part['until_on'])),
              ],
              FactRow(
                t('openWork'),
                value: orders == 0
                    ? t('noWork')
                    : strings.plural('workforce.phone.people.person.orders', orders),
                quiet: orders == 0,
              ),
            ],
          ),
          if (answered > 0) QuietLine(strings.plural('workforce.people.person.answered', answered)),
        ],
      ),
    );
  }

  Widget _others(
    BuildContext context,
    Strings strings,
    OfficeSubject subject,
    String part,
    List<Json> others,
  ) => RowsCard(
    title: peopleSay(strings, 'person.$part'),
    most: 5,
    rows: [
      for (final other in others)
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: WhoLine(
            other,
            size: 32,
            onTap: switch (Somebody.from(other)?.to) {
              final to? => workforceLink(
                context,
                '$to?office=${subject.desk.office}',
                auth: widget.auth,
                filters: widget.filters,
              ),
              null => null,
            },
          ),
        ),
    ],
  );

  /// What they may say yes to here, and for the rest which permission it takes.
  Widget _mayApprove(Strings strings, Json one) => RowsCard(
    title: peopleSay(strings, 'person.${one['is_you'] == true ? 'approveYou' : 'approve'}'),
    most: 6,
    rows: [
      for (final what in rowsOf(one['may_approve']))
        RowTile(
          title: strings.or(
            'workforce.people.approve.${'${what['key']}'.replaceAll('.', '_')}',
            strings('workforce.people.approve.other'),
          ),
          figure: Text(peopleSay(strings, 'person.${what['may'] == true ? 'may' : 'mayNot'}')),
          lines: [
            if (what['may'] != true)
              switch (namedIn(strings, what['permission'])) {
                final right? => peopleSay(strings, 'person.without', {'name': right}),
                null => peopleSay(strings, 'person.outside'),
              },
          ],
        ),
    ],
  );

  List<PageAct> _acts(Strings strings, StaffRepository staff, Json all) {
    String t(String key, [Map<String, Object?>? args]) => peopleSay(strings, 'person.$key', args);
    final name = namedIn(strings, all['who']) ?? '';
    final one = mapOrNull(all['colleague']);
    if (one == null) {
      return [if (listOfActs(all).contains('take_in')) _takeIn(strings, staff, name)];
    }
    final may = listOfActs(one);
    final (id, seen) = (idOf(one['id']), idOf(one['lock_version']));

    return [
      if (may.contains('stand'))
        askAct(
          t('stand'),
          body: t('standBody'),
          action: t('standSay'),
          held: {'standing': one['standing'] ?? 'available'},
          asks: () async =>
              (answers) => [
                FormAsk.choice('standing', t('stand'), [
                  for (final way in const ['available', 'busy', 'away', 'off'])
                    (way, peopleSay(strings, 'standing.$way'), null),
                ], required: true),
                if (answers['standing'] != 'available')
                  FormAsk.day('until', t('standUntil'), hint: t('standUntilHint')),
              ],
          send: (answers) => staff.stand(
            id,
            '${answers['standing']}',
            until: answers['standing'] == 'available' ? null : answers['until'] as String?,
          ),
          done: t('stood'),
        ),
      if (may.contains('change'))
        askAct(
          t('change'),
          held: {
            'part': one['part'],
            'title': one['title'],
            'title_ar': one['title_ar'],
            'department': _number(one['department']),
            'manager': _number(one['manager']),
            'from': one['from_on'],
          },
          asks: () async {
            final (departments, candidates) = await (staff.departments(), staff.candidates()).wait;

            return (_) => placeAsks(strings, departments, candidates, butNot: widget.user);
          },
          send: (answers) => staff.changeColleague(id, seen, placeIn(answers)),
          done: t('changed'),
        ),
      if (listOfActs(all).contains('hand_over')) handOverAct(strings, staff, all, id: id),
      if (may.contains('leave'))
        askAct(
          t('leave'),
          title: t('leaveTitle', {'name': name}),
          body: t('leaveBody'),
          danger: true,
          asks: () async {
            final candidates = await staff.candidates();

            return (_) => [
              FormAsk.choice('to', t('successor'), [
                for (final other in candidates)
                  if (other['id'] != widget.user)
                    ('${other['id']}', namedIn(strings, other) ?? '', null),
              ], hint: t('successorHint')),
            ];
          },
          send: (answers) => staff.leave(id, seen, successor: int.tryParse('${answers['to']}')),
          done: t('left'),
        ),
    ];
  }

  PageAct _takeIn(Strings strings, StaffRepository staff, String name) => askAct(
    peopleSay(strings, 'people.takeIn'),
    title: name,
    body: peopleSay(strings, 'people.takeInBody'),
    held: const {'part': 'member'},
    asks: () async {
      final (departments, candidates) = await (staff.departments(), staff.candidates()).wait;

      return (_) => placeAsks(strings, departments, candidates, butNot: widget.user);
    },
    send: (answers) => staff.takeIn(widget.user, placeIn(answers)),
    done: peopleSay(strings, 'people.tookIn'),
  );

  static String? _number(Object? row) => switch (mapOrNull(row)?['id']) {
    final int id => '$id',
    _ => null,
  };
}
