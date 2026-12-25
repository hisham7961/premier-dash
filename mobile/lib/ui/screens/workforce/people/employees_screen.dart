/// Who works in an office without being a person: searched, narrowed, and read page by page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'staff_words.dart';

class EmployeesScreen extends StatelessWidget {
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
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.employees',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      EmployeesList(subject, auth: auth, filters: filters, start: start),
    ],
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
  });

  final OfficeSubject subject;
  final AuthController auth;
  final FiltersController filters;
  final int? department;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => peopleSay(strings, 'employees.$key');
    final staff = StaffRepository(subject.desk);

    return CenterList(
      title: strings('workforce.people.pages.employees'),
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
      ask: (filters, page) =>
          staff.employees({...filters, if (department case final id?) 'department': '$id'}, page),
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFound' : 'none'),
      row: (row) => EmployeeRow(
        row,
        onTap: workforceLink(
          context,
          '/workforce/employees/${row['id']}?office=${subject.desk.office}',
          auth: auth,
          filters: filters,
        ),
      ),
    );
  }
}
