/// The colleagues of an office: people with an account and rights of their own, those who are here and
/// those who were.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show ActBar, PageAct, RowsCard;
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'staff_words.dart';

class PeopleScreen extends StatefulWidget {
  const PeopleScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<PeopleScreen> createState() => _PeopleScreenState();
}

class _PeopleScreenState extends State<PeopleScreen> {
  var _isFormer = false;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.people',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final staff = StaffRepository(subject.desk);

      return [
        CenterTabs(
          tabs: [
            for (final way in const ['here', 'former']) (way, peopleSay(strings, 'people.$way')),
          ],
          value: _isFormer ? 'former' : 'here',
          onChanged: (way) => setState(() => _isFormer = way == 'former'),
        ),
        AsyncSection<Json>(
          key: ValueKey(_isFormer),
          load: () => staff.people(isFormer: _isFormer),
          rows: 4,
          panel: true,
          builder: (context, answer) => _list(context, strings, staff, subject, answer),
        ),
      ];
    },
  );

  Widget _list(
    BuildContext context,
    Strings strings,
    StaffRepository staff,
    OfficeSubject subject,
    Json answer,
  ) {
    String t(String key) => peopleSay(strings, 'people.$key');

    return RowsCard(
      title: strings('workforce.people.pages.people'),
      note: t('note'),
      empty: t(
        _isFormer
            ? 'noneFormer'
            : subject.isNarrowed
            ? 'noneFound'
            : 'none',
      ),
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
      foot: [
        if (!_isFormer && listOfActs(answer).contains('take_in'))
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: ActBar(firm: false, first: _takeIn(strings, staff)),
          ),
      ],
    );
  }

  PageAct _takeIn(Strings strings, StaffRepository staff) => askAct(
    peopleSay(strings, 'people.takeIn'),
    body: peopleSay(strings, 'people.takeInBody'),
    asks: () async {
      final (candidates, departments) = await (staff.candidates(), staff.departments()).wait;

      return (_) => [
        FormAsk.choice(
          'user',
          peopleSay(strings, 'people.person'),
          [
            for (final one in candidates)
              if (one['is_a_colleague'] != true)
                ('${one['id']}', namedIn(strings, one) ?? '', null),
          ],
          hint: peopleSay(strings, 'people.personHint'),
          required: true,
        ),
        ...placeAsks(strings, departments, candidates),
      ];
    },
    send: (answers) => staff.takeIn(idOf(answers['user']), placeIn(answers)),
    done: peopleSay(strings, 'people.tookIn'),
  );
}

/// What somebody is in an office: their part, title, department, whom they work for and since when.
List<FormAsk> placeAsks(Strings strings, Json departments, List<Json> candidates, {int? butNot}) {
  String t(String key) => peopleSay(strings, 'person.$key');

  return [
    FormAsk.choice('part', t('part'), [
      for (final part in const ['member', 'manager', 'reviewer', 'expert'])
        (part, partTold(strings, part), null),
    ], required: true),
    ...bothAsks(strings, 'title', t('title')),
    FormAsk.choice('department', t('department'), departmentChoices(strings, departments)),
    FormAsk.choice('manager', t('manager'), [
      for (final one in candidates)
        if (one['id'] != butNot) ('${one['id']}', namedIn(strings, one) ?? '', null),
    ]),
    FormAsk.day('from', t('from')),
  ];
}

/// The answers to [placeAsks] by their names on the server.
Json placeIn(Json answers) => {
  'part': answers['part'],
  'title_en': answers['title'],
  'title_ar': answers['title_ar'],
  'department_id': int.tryParse('${answers['department']}'),
  'manager_user_id': int.tryParse('${answers['manager']}'),
  'from_on': answers['from'],
};

/// The open departments of an office, by their names.
List<(String, String, String?)> departmentChoices(Strings strings, Json answer, {int? butNot}) => [
  for (final one in rowsOf(answer['departments']))
    if (one['closed_at'] == null && one['id'] != butNot)
      (
        '${one['id']}',
        namedIn(strings, one) ?? '',
        together(strings, [
          strings.plural('workforce.people.organisation.employees', idOf(one['employees'] ?? 0)),
          strings.plural('workforce.people.organisation.people', idOf(one['people'] ?? 0)),
        ]),
      ),
];
