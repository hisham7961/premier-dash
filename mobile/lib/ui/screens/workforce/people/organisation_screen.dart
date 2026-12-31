/// How an office is ordered: its departments under one another, who leads and manages each, and how many
/// work there. A department opens on a screen of its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/office_repository.dart';
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, openPage;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks, pickAsk, picked;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/amounts.dart' show levelTold;
import '../parts/asking.dart';
import '../parts/faced_row.dart';
import '../parts/foot.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'departments.dart';
import 'employees_screen.dart' show EmployeesList;
import 'people_screen.dart' show departmentChoices;
import 'staff_words.dart';
import 'team_now.dart' show ifMay, ifOpen, teamOf;

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'organisation.$key', args);

/// The departments in the order they are read: each followed by those under it, with how deep it stands.
/// One whose parent is not in the list stands by itself and is not lost.
List<(int, Json)> asATree(List<Json> departments) {
  final ids = {for (final one in departments) one['id']};
  final seen = <Object?>{};
  final tree = <(int, Json)>[];
  void under(Object? parent, int depth) {
    for (final one in departments) {
      final above = ids.contains(one['under']) ? one['under'] : null;
      if (above != parent || !seen.add(one['id'])) continue;
      tree.add((depth, one));
      under(one['id'], depth + 1);
    }
  }

  under(null, 0);

  return tree;
}

class OrganisationScreen extends StatelessWidget {
  const OrganisationScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.organisation',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: StaffRepository(subject.desk).departments,
        rows: 6,
        panel: true,
        builder: (context, answer) => _departments(context, subject, answer),
      ),
    ],
  );

  Widget _departments(BuildContext context, OfficeSubject subject, Json answer) {
    final strings = Strings.of(context);
    final all = rowsOf(answer['departments']);
    final open = asATree([
      for (final one in all)
        if (one['closed_at'] == null) one,
    ]);
    final closed = [
      for (final one in all)
        if (one['closed_at'] != null) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: _t(strings, 'departments'),
          note: _t(strings, 'note'),
          empty: _t(strings, 'none'),
          rows: [
            for (final (depth, one) in open)
              Padding(
                // Deeper ones keep the last step, so that a name always has room.
                padding: EdgeInsetsDirectional.only(start: 18.0 * depth.clamp(0, 3)),
                child: _row(context, strings, subject, one),
              ),
          ],
          foot: [
            if (listOfActs(answer).contains('open'))
              ActBar(
                firm: false,
                first: _openSome(strings, subject, answer),
                others: [_add(strings, subject, answer)],
              ),
          ],
        ),
        if (closed.isNotEmpty)
          Folded(
            title: strings.plural('workforce.phone.people.organisation.closedMany', closed.length),
            flush: true,
            children: [for (final one in closed) _row(context, strings, subject, one)],
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, OfficeSubject subject, Json one) => RowTile(
    title: namedIn(strings, one) ?? '',
    quiet: one['closed_at'] != null,
    lines: [
      if (one['lead'] != null)
        _t(strings, 'leadIs', {'name': Somebody.from(one['lead'])?.told(strings)}),
      if (one['manager'] != null)
        _t(strings, 'managerIs', {'name': namedIn(strings, one['manager'])}),
      staffOf(strings, one),
    ],
    onTap: workforceLink(
      context,
      '/workforce/organisation?department=${one['id']}&office=${subject.desk.office}',
      auth: auth,
      filters: filters,
    ),
  );

  PageAct _openSome(Strings strings, OfficeSubject subject, Json answer) => askAct(
    _t(strings, 'open'),
    body: _t(strings, 'openBody'),
    asks: () async =>
        (_) => [
          pickAsk('keys', _t(strings, 'which'), [
            for (final one in rowsOf(answer['could_open']))
              (
                '${one['key']}',
                inLanguage(strings, one['name'], one['name_ar']) ?? '',
                together(strings, [
                  strings.plural(
                    'workforce.phone.people.organisation.roles',
                    idOf(one['roles'] ?? 0),
                  ),
                  if (one['fits'] == true) _t(strings, 'fits'),
                ]),
              ),
          ], required: true),
        ],
    send: (answers) => StaffRepository(subject.desk).openDepartments(picked(answers['keys'])),
    done: _t(strings, 'opened'),
  );

  PageAct _add(Strings strings, OfficeSubject subject, Json answer) => askAct(
    _t(strings, 'add'),
    asks: () async =>
        (_) => [
          ...bothAsks(strings, 'name', _t(strings, 'name'), required: true),
          FormAsk.choice('under', _t(strings, 'under'), departmentChoices(strings, answer)),
        ],
    send: (answers) => StaffRepository(subject.desk).addDepartment(
      name: answers['name'] as String?,
      nameAr: answers['name_ar'] as String?,
      under: int.tryParse('${answers['under']}'),
    ),
    done: _t(strings, 'added'),
  );
}

class DepartmentScreen extends StatefulWidget {
  const DepartmentScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<DepartmentScreen> createState() => _DepartmentScreenState();
}

class _DepartmentScreenState extends State<DepartmentScreen> {
  final _foot = FootActs();

  /// So many rows are read at a glance. Where more work here, the list is searched and narrowed.
  static const _few = 8;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _open(OfficeSubject subject, String? link) => link == null
      ? null
      : workforceLink(
          context,
          link.contains('office=')
              ? link
              : '$link${link.contains('?') ? '&' : '?'}office=${subject.desk.office}',
          auth: widget.auth,
          filters: widget.filters,
        );

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.organisation',
    title: _t(Strings.of(context), 'department'),
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    hasSides: true,
    regions: (context, subject) {
      final staff = StaffRepository(subject.desk);

      return [
        RecordSection(
          missing: _t(Strings.of(context), 'notHere'),
          shape: const LeadShape(),
          load: () async {
            final (answer, employees, people, now) = await (
              staff.departments(),
              ifMay(() => staff.employees({'department': '${widget.id}', 'per_page': '100'}, 1)),
              ifMay(() => staff.people(department: widget.id)),
              ifOpen(OfficeRepository(subject.desk).now),
            ).wait;
            final one = rowsOf(answer['departments'])
                .where((row) => row['id'] == widget.id)
                .firstOrNull;

            return one == null
                ? throw ApiException(status: 404, code: 'not_found', message: '')
                : {
                    'one': one,
                    'all': answer,
                    'employees': rowsOf(employees?['data']),
                    'people': rowsOf(people?['people']),
                    'now': now,
                  };
          },
          builder: (context, told) => _whole(context, subject, staff, told),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, OfficeSubject subject, StaffRepository staff, Json told) {
    final strings = Strings.of(context);
    final (one, all) = (mapOf(told['one']), mapOf(told['all']));
    final acts = DepartmentActs(staff, one, all);
    final may = listOfActs(one);
    final isMine = may.contains('change');
    final employees = rowsOf(told['employees']);
    final departments = rowsOf(all['departments']);
    final now = {for (final one in teamOf(mapOrNull(told['now']))) one['id']: one};
    final leader = employees.where((row) => row['id'] == mapOrNull(one['lead'])?['id']).firstOrNull;
    final isWanted = one['lead'] == null && one['closed_at'] == null && isMine;

    final hasChoice = isWanted && employees.isNotEmpty;
    Widget lead(Cuts? grip) => DepartmentLead(
      one,
      isWanted: hasChoice,
      over: departmentOver(one, departments),
      leader: {...?leader, 'now': now['d${leader?['id']}']?['state']},
      open: (link) => _open(subject, link),
      grip: grip,
    );

    Widget wanted(Cuts? grip) => LeadWanted(
      employees,
      name: (who) => acts.fill(strings, lead: who),
      grip: grip,
    );
    final team = _team(
      context,
      subject,
      employees: employees.length > _few
          ? null
          : [
              for (final row in employees)
                if (row != leader) row,
            ],
      people: rowsOf(told['people']),
      now: now,
      isLed: leader != null,
      isClosed: one['closed_at'] != null,
    );
    final under = [
      for (final row in departments)
        if (row['under'] == one['id'] && row['closed_at'] == null) row,
    ];
    final beneath = [
      if (under.isNotEmpty)
        RowPanel(
          title: _t(strings, 'beneath'),
          children: [
            for (final row in under)
              DepartmentRow(
                row,
                onTap: _open(subject, '/workforce/organisation?department=${row['id']}'),
              ),
          ],
        ),
    ];
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    return SaysItsActs(
      _foot,
      acts: _acts(strings, staff, one, all, acts),
      isQuiet: true,
      child: isWide
          ? Sides([lead(null), if (hasChoice) wanted(null), ...beneath, Aside(team)])
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (hasChoice) LedPair(above: lead, below: wanted) else lead(null),
                team,
                ...beneath,
              ],
            ),
    );
  }

  /// Who works here, employees before colleagues. Null [employees] are too many to be read at once and have a list of
  /// their own.
  Widget _team(
    BuildContext context,
    OfficeSubject subject, {
    required List<Json>? employees,
    required List<Json> people,
    required Map<Object?, Json> now,
    required bool isLed,
    required bool isClosed,
  }) {
    final strings = Strings.of(context);
    final level = usualOf([for (final row in employees ?? const <Json>[]) row['level']]);
    // One by itself says so in its row.
    final isActive = (employees ?? const []).where((row) => row['state'] == 'active').length > 1;
    final rows = [
      for (final row in employees ?? const <Json>[])
        EmployeeRow(
          row,
          isOfDepartment: true,
          usual: (state: isActive ? 'active' : null, level: level),
          doing: mapOf(now['d${row['id']}']?['doing'])['title'] as String?,
          onTap: _open(subject, '/workforce/employees/${row['id']}'),
        ),
      for (final row in people)
        ColleagueRow(
          row,
          isOfDepartment: true,
          onTap: _open(subject, '/workforce/people/${mapOf(row['person'])['id']}'),
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (employees == null)
          EmployeesList(subject, auth: widget.auth, filters: widget.filters, department: widget.id),
        if (employees?.isEmpty == true && people.isEmpty && !isLed && !isClosed)
          RowPanel(
            children: [
              EntryRow(
                name: strings('workforce.people.pages.employees'),
                about: _t(strings, 'moveHere'),
                goesOn: true,
                onTap: _open(subject, '/workforce/employees'),
              ),
            ],
          ),
        if (rows.isNotEmpty)
          RowPanel(
            title: employees == null
                ? strings('workforce.people.pages.people')
                : _t(strings, isLed ? 'withThem' : 'team'),
            foot: isActive || level != null
                ? UsualLine([
                    if (isActive) stateWord(strings, StateOf.deployment, 'active'),
                    if (level != null) levelTold(strings, level, isShort: true),
                  ])
                : null,
            children: rows,
          ),
      ],
    );
  }

  List<PageAct> _acts(
    Strings strings,
    StaffRepository staff,
    Json one,
    Json all,
    DepartmentActs acts,
  ) {
    final may = listOfActs(one);
    final (id, seen) = (idOf(one['id']), idOf(one['lock_version']));
    final name = namedIn(strings, one) ?? '';

    return [
      if (may.contains('change')) acts.change(strings),
      if (may.contains('close'))
        askAct(
          _t(strings, 'close'),
          title: _t(strings, 'closeTitle', {'name': name}),
          body: _t(strings, 'closeBody'),
          danger: true,
          asks: () async =>
              (_) => [
                FormAsk.choice(
                  'to',
                  _t(strings, 'closeTo'),
                  departmentChoices(strings, all, butNot: id),
                  hint: _t(strings, 'closeToHint'),
                ),
              ],
          send: (answers) => staff.closeDepartment(id, seen, to: int.tryParse('${answers['to']}')),
          done: _t(strings, 'closed'),
        ),
      if (may.contains('reopen'))
        pressAct(
          _t(strings, 'reopen'),
          send: () => staff.reopenDepartment(id, seen),
          done: _t(strings, 'reopened'),
        ),
    ];
  }
}
