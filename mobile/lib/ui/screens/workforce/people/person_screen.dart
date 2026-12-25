/// One colleague of an office: what they are there, whether they are there now by their own word, and what
/// rests with them. Nothing about them is counted or watched.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, NoteBox;
import '../../legal/compliance_pieces.dart' show FactRow, PageAct, RowsCard;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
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
          load: () async =>
              await staff.colleagueOf(widget.user) ??
              (throw ApiException(status: 404, code: 'not_found', message: '')),
          builder: (context, one) => SaysItsActs(
            _foot,
            acts: _acts(strings, staff, one),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 14,
              children: [
                _head(context, strings, one),
                for (final part in const ['answers_for', 'manages', 'reviews'])
                  if (listOf(one[part]).isNotEmpty)
                    _employees(context, strings, subject, part, one),
                if (listOf(one['departments']).isNotEmpty)
                  RowsCard(
                    title: peopleSay(strings, 'person.departments'),
                    most: 5,
                    rows: [
                      for (final department in rowsOf(one['departments']))
                        ListTile(title: Text(namedIn(strings, department) ?? '')),
                    ],
                  ),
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

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          WhoLine(asSomebody(one), size: 52, beneath: StandingMark(one)),
          if (one['standing'] != null && one['standing_at'] != null)
            QuietLine(t('saidAt', {'when': momentOf(context, one['standing_at'])})),
          if (one['reaches_the_office'] == false)
            NoteBox(tone: Urgency.warning, lines: [t('noReach')]),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(t('part'), value: partTold(strings, one['part'])),
              FactRow(
                t('manager'),
                value: nameOrNobody(strings, one['manager']),
                quiet: one['manager'] == null,
              ),
              if (one['from_on'] != null) FactRow(t('from'), value: dayOf(context, one['from_on'])),
              if (one['until_on'] != null)
                FactRow(t('until'), value: dayOf(context, one['until_on'])),
              FactRow(
                t('openWork'),
                value: orders == 0
                    ? t('noWork')
                    : strings.plural('workforce.people.person.orders', orders),
                quiet: orders == 0,
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _employees(
    BuildContext context,
    Strings strings,
    OfficeSubject subject,
    String part,
    Json one,
  ) => RowsCard(
    title: peopleSay(strings, 'person.$part'),
    most: 5,
    rows: [
      for (final employee in rowsOf(one[part]))
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: WhoLine(
            employee,
            size: 32,
            onTap: workforceLink(
              context,
              '/workforce/employees/${employee['id']}?office=${subject.desk.office}',
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
        ),
    ],
  );

  List<PageAct> _acts(Strings strings, StaffRepository staff, Json one) {
    String t(String key, [Map<String, Object?>? args]) => peopleSay(strings, 'person.$key', args);
    final may = listOfActs(one);
    final (id, seen) = (idOf(one['id']), idOf(one['lock_version']));
    final name = namedIn(strings, one['person']) ?? '';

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

  static String? _number(Object? row) => switch (mapOrNull(row)?['id']) {
    final int id => '$id',
    _ => null,
  };
}
