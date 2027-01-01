/// One colleague of an office: what they are there, whether they are there now by their own word, and what
/// rests with them. Nothing about them is counted or watched.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../talk/talk_words.dart' show talkSay;
import '../work/give_work.dart' show giveWork;
import '../work/work_of_somebody.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'hand_over.dart';
import 'people_screen.dart' show placeAsks, placeIn, standAct;
import 'person_parts.dart';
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
    hasSides: true,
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
            child: _whole(context, strings, subject, one),
          ),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, Strings strings, OfficeSubject subject, Json one) {
    VoidCallback? tap(String? link) => link == null
        ? null
        : workforceLink(
            context,
            link.contains('office=')
                ? link
                : '$link${link.contains('?') ? '&' : '?'}office=${subject.desk.office}',
            auth: widget.auth,
            filters: widget.filters,
          );
    final hasOthers = AroundThem.of(one).isNotEmpty;
    // That nothing is in their hands is said by the piece that leads, and there is no empty list for it.
    final hasWork = idOf(one['in_hand'] ?? 0) > 0 || idOf(one['open_orders'] ?? 0) > 0;
    final rest = [
      if (hasWork)
        WorkOfSomebody(
          'u${widget.user}',
          words: 'person',
          office: subject,
          auth: widget.auth,
          filters: widget.filters,
        ),
      if (_place(context, strings, one) case final place when place.isNotEmpty)
        Tile(title: peopleSay(strings, 'person.about'), child: Pairs(place)),
      if (listOf(one['may_approve']).isNotEmpty) MaySayYes(one),
    ];
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    if (isWide) {
      return Sides([
        PersonLead(one),
        if (hasWork) rest.first,
        Aside(
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (hasOthers) AroundThem(one, tap: tap),
              ...rest.skip(hasWork ? 1 : 0),
            ],
          ),
        ),
      ]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (hasOthers)
          LedPair(
            above: (grip) => PersonLead(one, grip: grip),
            below: (grip) => AroundThem(one, tap: tap, grip: grip),
          )
        else
          PersonLead(one),
        ...rest,
      ],
    );
  }

  /// Their part here, whom they work for, and since when. Only what is known.
  List<(String, Object)> _place(BuildContext context, Strings strings, Json one) {
    String t(String key) => peopleSay(strings, 'person.$key');
    final part = mapOrNull(one['colleague']);
    final leads = [
      for (final department in rowsOf(one['departments'])) ?namedIn(strings, department),
    ];

    return [
      if (part != null) ...[
        if (partTold(strings, part['part']) case final told when told.isNotEmpty) (t('part'), told),
        if (namedIn(strings, part['department']) case final department?)
          (t('department'), department),
        (t('manager'), namedIn(strings, part['manager']) ?? strings('workforce.parts.nobody')),
        if (part['from_on'] != null) (t('from'), dayOf(context, part['from_on'])),
        if (part['until_on'] != null) (t('until'), dayOf(context, part['until_on'])),
      ],
      // One piece of work can be theirs in two ways: how many there are in all is not the sum of what leads the page.
      if (const [
            'in_hand',
            'to_review',
            'answered_for',
          ].where((key) => idOf(one[key] ?? 0) > 0).length >
          1)
        (
          t('openWork'),
          strings.plural('workforce.phone.people.person.orders', idOf(one['open_orders'] ?? 0)),
        ),
      if (leads.isNotEmpty) (t('departments'), leads.join(strings.isArabic ? '، ' : ', ')),
    ];
  }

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
      if (may.contains('stand')) standAct(strings, staff, one),
      if (may.contains('change'))
        askAct(
          t('change'),
          mayWait: const {'title', 'title_ar', 'from'},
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
