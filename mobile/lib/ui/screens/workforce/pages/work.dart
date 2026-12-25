/// The pages of `work`, as the web lists them in `lib/workforce/pages/work.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../work/give_work.dart';
import '../work/order_screen.dart';
import '../work/result_screen.dart';
import '../work/results_screen.dart';
import '../work/work_screen.dart';
import '../work/work_words.dart' show whomIn, workIn;
import '../workforce_modules.dart';

const workPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.work',
    piece: 'work',
    name: 'work',
    group: WorkforceGroup.operations,
    takes: {WorkforceFilter.entity, WorkforceFilter.department, WorkforceFilter.role},
    opens: _work,
  ),
  WorkforceModule(
    'workforce.work.item',
    piece: 'work',
    name: 'order',
    behind: 'workforce.work',
    opens: _order,
  ),
  WorkforceModule(
    'workforce.results',
    piece: 'work',
    name: 'results',
    group: WorkforceGroup.operations,
    opens: _results,
  ),
  WorkforceModule(
    'workforce.results.item',
    piece: 'work',
    name: 'result',
    behind: 'workforce.results',
    opens: _result,
  ),
];

/// `?to=d12` and `?task=9` open the questions of giving work, with somebody chosen or work of another center.
Widget _work(AuthController auth, FiltersController filters, Map<String, String> at) {
  final (to, task) = (whomIn(at['to']), workIn(at['task']));

  return (to != null || task != null) && (auth.user?.can('workforce.assign') ?? false)
      ? GiveWorkScreen(auth: auth, filters: filters, to: to, task: task)
      : WorkScreen(auth: auth, filters: filters, start: at);
}

Widget _order(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OrderScreen(numberIn(at, 'order') ?? 0, auth: auth, filters: filters);

Widget _results(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ResultsScreen(auth: auth, filters: filters, start: at);

Widget _result(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ResultScreen(numberIn(at, 'result') ?? 0, auth: auth, filters: filters);
