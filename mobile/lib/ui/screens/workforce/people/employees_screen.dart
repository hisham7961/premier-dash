/// Who works in an office without being a person: the team by what it is at now, whose work did not hold in everything,
/// and then all of them, searched, narrowed, and read page by page.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/office_repository.dart';
import '../../../../data/workforce/quality_repository.dart';
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart';
import '../academy/led_list.dart' show LedPair;
import '../parts/amounts.dart' show levelTold;
import '../parts/faced_row.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'staff_words.dart';
import 'team_now.dart';

/// The office as it stands, and what was measured of its employees: that this did not come is another matter than that
/// nothing was measured.
typedef _Team = ({Json? office, ({Json? told, bool isMissed}) measured});

class EmployeesScreen extends StatefulWidget {
  const EmployeesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrowed the list to.
  final Map<String, String> start;

  @override
  State<EmployeesScreen> createState() => _EmployeesScreenState();
}

class _EmployeesScreenState extends State<EmployeesScreen> {
  /// The office as it stands, by the desk it was asked at. What leads asks for it, and the rows read the same answer.
  final _now = <Object, Future<Json?>>{};

  /// What leads, to ask for it again from the one piece of it that did not come. It belongs to the office it was asked of:
  /// one key for all of them would carry the people of the office before under the name of the next.
  final _teams = <String, GlobalKey<AsyncSectionState<_Team>>>{};

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.employees',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = subject.desk;
      final asked = _teams.putIfAbsent('$desk', GlobalKey.new);
      Future<Json?> now() => ifMay(OfficeRepository(desk).now);
      VoidCallback? open(String? link) =>
          workforceLink(context, link, auth: widget.auth, filters: widget.filters);

      return [
        AsyncSection<_Team>(
          key: asked,
          called: peopleSay(Strings.of(context), 'employees.inOffice'),
          load: () async {
            // What was measured is asked for beside the office, and holds nobody back where it does not come.
            final measured = widget.auth.opensPage('workforce.performance')
                ? ifMay(() => QualityRepository(desk).performance(null))
                      .then((told) => (told: told, isMissed: false))
                      // Anything but a refusal or a failure of the answer is a fault of our own.
                      .onError<ApiException>((_, _) => (told: null, isMissed: true))
                : Future.value((told: null, isMissed: false));
            final office = await (_now['${desk.office}'] = now());

            return (office: office, measured: await measured);
          },
          shape: const LeadShape(),
          builder: (context, answer) {
            final (:office, :measured) = answer;
            final team = teamOf(office);
            final counted = [
              for (final one in rowsOf(measured.told?['staff']))
                if (theMeasure(one['measures']) != null) one,
            ];
            if (team.isEmpty) return const SizedBox.shrink();
            Widget lead(Cuts? grip) => TeamNow(
              team,
              count: (mapOf(office?['counts'])['employees'] as num? ?? team.length).toInt(),
              open: open,
              grip: grip,
            );

            return counted.isEmpty && !measured.isMissed
                ? lead(null)
                : LedPair(
                    isBeside: true,
                    above: lead,
                    below: (grip) => measured.isMissed
                        ? Tile(
                            grip: grip,
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              spacing: Space.two,
                              children: [
                                BesideGrip(
                                  grip,
                                  child: Headline(
                                    peopleSay(Strings.of(context), 'employees.fellShort'),
                                  ),
                                ),
                                Missed(onAgain: () => asked.currentState?.refresh()),
                              ],
                            ),
                          )
                        : FellShort(counted, open: open, grip: grip),
                  );
          },
        ),
        EmployeesList(
          subject,
          auth: widget.auth,
          filters: widget.filters,
          start: widget.start,
          // The rows stand without what each has in hand where the office did not come: the piece over them says so.
          office: () => (_now['${desk.office}'] ??= now()).onError<ApiException>((_, _) => null),
        ),
      ];
    },
  );
}

/// The employees of an office, or of the one department they are narrowed to.
class EmployeesList extends StatelessWidget {
  const EmployeesList(
    this.subject, {
    super.key,
    required this.auth,
    required this.filters,
    this.department,
    this.start = const {},
    this.office,
  });

  final OfficeSubject subject;
  final AuthController auth;
  final FiltersController filters;
  final int? department;
  final Map<String, String> start;

  /// The office as it stands now, for what each of them has in hand. Null where the page does not ask for it.
  final Future<Json?> Function()? office;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => peopleSay(strings, 'employees.$key');
    final staff = StaffRepository(subject.desk);

    return CenterList(
      // On its own page the head has said what they are.
      title: department == null ? '' : strings('workforce.people.pages.employees'),
      // The department is on the page it stands on and is not asked for again.
      search: t('search'),
      start: start,
      isNarrowed: subject.isNarrowed,
      filters: [
        FormAsk.choice('state', t('state'), stateChoices(strings, StateOf.deployment)),
        FormAsk.choice('kind', t('kind'), [
          for (final kind in const ['dedicated', 'shared', 'group', 'personal'])
            (kind, peopleSay(strings, 'kinds.$kind'), null),
        ]),
      ],
      ask: (filters, page) async {
        final (answer, now) = await (
          staff.employees({...filters, if (department case final id?) 'department': '$id'}, page),
          office?.call() ?? Future<Json?>.value(),
        ).wait;
        final doing = {for (final one in teamOf(now)) one['id']: mapOf(one['doing'])['title']};

        return {
          ...answer,
          'data': [
            for (final row in rowsOf(answer['data'])) {...row, '_doing': ?doing['d${row['id']}']},
          ],
        };
      },
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFound' : 'none'),
      row: (row) => EmployeeRow(row, onTap: _open(context, row)),
      leads: (context, rows, about) {
        final usual = (
          state: usualOf([for (final row in rows) row['state']]),
          level: usualOf([for (final row in rows) row['level']]),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            about.line(),
            Tile(
              padding: const EdgeInsets.symmetric(vertical: Space.one),
              child: RowSides(
                18,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final row in rows)
                      EmployeeRow(
                        row,
                        onTap: _open(context, row),
                        usual: usual,
                        doing: row['_doing'] as String?,
                        isOfDepartment: department != null,
                      ),
                    if (usual.level != null || usual.state == 'active')
                      Padding(
                        padding: const EdgeInsets.fromLTRB(18, Space.two, 18, Space.three),
                        child: UsualLine([
                          if (usual.state == 'active')
                            stateWord(strings, StateOf.deployment, usual.state),
                          if (usual.level != null) levelTold(strings, usual.level, isShort: true),
                        ]),
                      ),
                  ],
                ),
              ),
            ),
          ],
        );
      },
    );
  }

  VoidCallback? _open(BuildContext context, Json row) => workforceLink(
    context,
    '/workforce/employees/${row['id']}?office=${subject.desk.office}',
    auth: auth,
    filters: filters,
  );
}
