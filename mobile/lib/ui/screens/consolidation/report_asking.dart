/// Asking for a report on a group: what kind, of which companies, over which days.
///
/// It is worked out in the background, so whoever asked is taken to its page, which says how far it
/// is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' show toast;
import '../legal/act_sheet.dart';
import '../legal/form_asks.dart' show pickAsk, picked, sheetOf, today;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show RecordAct;
import 'group_pieces.dart';
import 'report_screen.dart';

/// The button that asks for a report. Left out where this reader cannot be given one.
class AskForReport extends StatelessWidget {
  const AskForReport(this.desk, {super.key});

  final GroupDesk desk;

  static bool isOffered(GroupDesk desk) =>
      !desk.isPutAway && desk.seesFigures && desk.companies.isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupActs(
      [
        RecordAct(
          strings('consolidation.ask.title'),
          () => sheetOf<Json>(
            context,
            GroupsRepository(desk.auth.api).options,
            (options) => _AskSheet(desk, options),
          ),
          primary: true,
        ),
      ],
      fill: true,
      done: (report) => showAsked(context, desk, report as Json),
    );
  }
}

/// Takes whoever asked for a report to its page.
Future<void> showAsked(BuildContext context, GroupDesk desk, Json report) {
  toast(context, Strings.of(context)('consolidation.ask.said'));

  return openAndReturn(context, GroupReportScreen(desk: desk, report: idOf(report['id'])));
}

/// The question of each reach that is of less than the whole group.
const _of = {
  'company': 'one_company',
  'companies': 'some_companies',
  'connection': 'one_account',
  'connections': 'some_accounts',
};

class _AskSheet extends StatelessWidget {
  const _AskSheet(this.desk, this.options);

  final GroupDesk desk;
  final Json options;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.ask.$key');

    final companies = companyChoices(strings, desk.companies);
    final accounts = accountsBehind(desk.companies);
    final reaches = reachesOf(desk.group);
    // A formal consolidation is offered once everything it rests on is approved, and never as
    // another name for the sum of a few companies.
    final formal = mapOf(mapOf(desk.group['can_be_asked'])['formal'])['ready'] == true;
    final span = monthsThatAreOver();
    final last = DateTime.parse('${today()}T00:00:00Z');

    bool isFormal(Json answers) => answers['kind'] == 'formal';
    String reachOf(Json answers) => isFormal(answers) ? 'group' : '${answers['reach']}';

    return FormSheet(
      title: word('title'),
      action: word('action'),
      body: word(formal ? 'body' : 'bodyCombined'),
      held: {
        'kind': 'combined',
        'reach': reaches.contains('group')
            ? 'group'
            : reaches.contains('companies')
            ? 'companies'
            : 'company',
        if (!desk.holdsAll) 'some_companies': [for (final (id, _, _) in companies) id],
        'from': span.from,
        'to': span.to,
      },
      asks: (answers) => [
        if (formal)
          FormAsk.choice(
            'kind',
            word('kind'),
            choicesOf(strings, options['kinds']),
            required: true,
          ),
        if (!isFormal(answers))
          FormAsk.choice('reach', word('reach'), [
            for (final choice in choicesOf(strings, options['reaches']))
              if (reaches.contains(choice.$1)) choice,
          ], required: true),
        ...switch (reachOf(answers)) {
          'company' => [FormAsk.choice('one_company', word('company'), companies, required: true)],
          'companies' => [pickAsk('some_companies', word('companies'), companies, required: true)],
          'connection' => [
            FormAsk.choice('one_account', word('account'), accounts, required: true),
          ],
          'connections' => [pickAsk('some_accounts', word('accounts'), accounts, required: true)],
          _ => const <FormAsk>[],
        },
        FormAsk.day('from', word('from'), required: true, to: last),
        FormAsk.day('to', word('to'), hint: word('toHint'), required: true, to: last),
      ],
      send: (answers) => desk.repository.askFor({
        'kind': answers['kind'],
        'reach': reachOf(answers),
        if (_of[reachOf(answers)] case final question?)
          'ids': switch (answers[question]) {
            final String one => [int.parse(one)],
            final several => [for (final one in picked(several)) int.parse(one)],
          },
        'from': answers['from'],
        'to': answers['to'],
      }),
    );
  }
}
