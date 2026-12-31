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

  /// Whatever a reader may not see, or cannot be had, is not there: the list stands without it.
  static Future<Json?> _ifOpen(Future<Json> Function() ask) async {
    try {
      return await ask();
    } on ApiException {
      return null;
    }
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.employees',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = subject.desk;
      Future<Json?> now() => _ifOpen(OfficeRepository(desk).now);
      VoidCallback? open(String? link) =>
          workforceLink(context, link, auth: widget.auth, filters: widget.filters);

      return [
        AsyncSection<(Json?, Json?)>(
          load: () => (
            _now['${desk.office}'] = now(),
            widget.auth.opensPage('workforce.performance')
                ? _ifOpen(() => QualityRepository(desk).performance(null))
                : Future<Json?>.value(),
          ).wait,
          shape: const LeadShape(),
          builder: (context, told) {
            final (office, fared) = told;
            final team = teamOf(office);
            final counted = [
              for (final one in rowsOf(fared?['staff']))
                if (theMeasure(one['measures']) != null) one,
            ];
            if (team.isEmpty) return const SizedBox.shrink();
            Widget lead(Cuts? grip) => TeamNow(
              team,
              count: (mapOf(office?['counts'])['employees'] as num? ?? team.length).toInt(),
              open: open,
              grip: grip,
            );

            return counted.isEmpty
                ? lead(null)
                : LedPair(
                    isBeside: true,
                    above: lead,
                    below: (grip) => FellShort(counted, open: open, grip: grip),
                  );
          },
        ),
        EmployeesList(
          subject,
          auth: widget.auth,
          filters: widget.filters,
          start: widget.start,
          office: () => _now['${desk.office}'] ??= now(),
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
                      ),
                    if (usual.level != null)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(18, Space.two, 18, Space.three),
                        child: UsualLine([
                          if (usual.state == 'active')
                            stateWord(strings, StateOf.deployment, usual.state),
                          levelTold(strings, usual.level, isShort: true),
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
