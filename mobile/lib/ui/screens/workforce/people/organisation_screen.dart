/// How an office is ordered: its departments under one another, who leads and manages each, and how many
/// work there. A department opens on a screen of its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks, pickAsk, picked;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart' show momentOf;
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'employees_screen.dart' show EmployeesList;
import 'people_screen.dart' show departmentChoices;
import 'staff_words.dart';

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
      spacing: 14,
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
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: ActBar(
                  firm: false,
                  first: _openSome(strings, subject, answer),
                  others: [_add(strings, subject, answer)],
                ),
              ),
          ],
        ),
        if (closed.isNotEmpty)
          Folded(
            title: strings.plural('workforce.people.organisation.closedMany', closed.length),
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
      together(strings, [
        strings.plural('workforce.people.organisation.employees', idOf(one['employees'] ?? 0)),
        strings.plural('workforce.people.organisation.people', idOf(one['people'] ?? 0)),
      ]),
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
                  strings.plural('workforce.people.organisation.roles', idOf(one['roles'] ?? 0)),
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

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.organisation',
    title: _t(Strings.of(context), 'department'),
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final strings = Strings.of(context);
      final staff = StaffRepository(subject.desk);

      return [
        RecordSection(
          missing: _t(strings, 'notHere'),
          load: () async {
            final answer = await staff.departments();
            final one = rowsOf(answer['departments'])
                .where((row) => row['id'] == widget.id)
                .firstOrNull;

            return one == null
                ? throw ApiException(status: 404, code: 'not_found', message: '')
                : {'one': one, 'all': answer};
          },
          builder: (context, told) {
            final one = mapOf(told['one']);

            return SaysItsActs(
              _foot,
              acts: _acts(strings, staff, one, mapOf(told['all'])),
              child: _head(context, strings, one, mapOf(told['all'])),
            );
          },
        ),
        EmployeesList(subject, auth: widget.auth, filters: widget.filters, department: widget.id),
        AsyncSection<Json>(
          load: () => staff.people(department: widget.id),
          rows: 2,
          panel: true,
          builder: (context, answer) => RowsCard(
            title: strings('workforce.people.pages.people'),
            empty: _t(strings, 'noPeople'),
            rows: [
              for (final one in rowsOf(answer['people']))
                ColleagueRow(
                  one,
                  onTap: workforceLink(
                    context,
                    '/workforce/people/${mapOf(one['person'])['id']}?office=${subject.desk.office}',
                    auth: widget.auth,
                    filters: widget.filters,
                  ),
                ),
            ],
          ),
        ),
      ];
    },
  );

  Widget _head(BuildContext context, Strings strings, Json one, Json all) {
    final above = rowsOf(all['departments']).where((row) => row['id'] == one['under']).firstOrNull;

    return SectionCard(
      title: namedIn(strings, one),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (one['closed_at'] case final at?)
            QuietLine(_t(strings, 'closedAt', {'when': momentOf(context, at)})),
          FactRow(
            _t(strings, 'lead'),
            value: nameOrNobody(strings, one['lead']),
            quiet: one['lead'] == null,
          ),
          FactRow(
            _t(strings, 'manager'),
            value: nameOrNobody(strings, one['manager']),
            quiet: one['manager'] == null,
          ),
          if (above != null) FactRow(_t(strings, 'under'), value: namedIn(strings, above)),
        ],
      ),
    );
  }

  List<PageAct> _acts(Strings strings, StaffRepository staff, Json one, Json all) {
    final may = listOfActs(one);
    final (id, seen) = (idOf(one['id']), idOf(one['lock_version']));
    final name = namedIn(strings, one) ?? '';

    return [
      if (may.contains('change')) _change(strings, staff, one, all),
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

  PageAct _change(Strings strings, StaffRepository staff, Json one, Json all) {
    final id = idOf(one['id']);
    final lead = mapOrNull(one['lead'])?['id'];
    final manager = mapOrNull(one['manager'])?['id'];

    return askAct(
      _t(strings, 'change'),
      held: {
        'name': one['name'],
        'name_ar': one['name_ar'],
        'under': one['under'] == null ? null : '${one['under']}',
        'lead': lead == null ? null : '$lead',
        'manager': manager == null ? null : '$manager',
      },
      asks: () async {
        // Whoever leads a department works in it.
        final (employees, people) = await (
          staff.employees({'department': '$id', 'per_page': '100'}, 1),
          staff.candidates(),
        ).wait;

        return (_) => [
          ...bothAsks(strings, 'name', _t(strings, 'name'), required: true),
          FormAsk.choice(
            'under',
            _t(strings, 'under'),
            departmentChoices(strings, all, butNot: id),
          ),
          FormAsk.choice(
            'lead',
            _t(strings, 'lead'),
            whoChoices(strings, rowsOf(employees['data'])),
            hint: _t(strings, 'leadHint'),
          ),
          FormAsk.choice('manager', _t(strings, 'manager'), whoChoices(strings, people)),
        ];
      },
      send: (answers) => staff.changeDepartment(id, idOf(one['lock_version']), {
        'name_en': answers['name'],
        'name_ar': answers['name_ar'],
        'parent_id': int.tryParse('${answers['under']}'),
        'lead_deployment_id': int.tryParse('${answers['lead']}'),
        'manager_user_id': int.tryParse('${answers['manager']}'),
      }),
      done: _t(strings, 'changed'),
    );
  }
}
