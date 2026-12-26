/// The pages of `quality`, as the web lists them in `lib/workforce/pages/quality.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../quality/advice_screen.dart';
import '../quality/models_screen.dart';
import '../quality/performance_of_screen.dart';
import '../quality/performance_screen.dart';
import '../quality/quality_screen.dart';
import '../quality/review_screen.dart';
import '../quality/reviews_screen.dart';
import '../quality/rules_screen.dart';
import '../workforce_modules.dart';

const _quality = 'workforce.quality';
const _performance = 'workforce.performance';

const qualityPages = <WorkforceModule>[
  WorkforceModule(
    _quality,
    piece: 'quality',
    name: 'quality',
    group: WorkforceGroup.governance,
    opens: _overview,
  ),
  WorkforceModule(
    'workforce.quality.reviews',
    piece: 'quality',
    name: 'reviews',
    behind: _quality,
    opens: _reviews,
  ),
  WorkforceModule(
    'workforce.quality.item',
    piece: 'quality',
    name: 'review',
    behind: _quality,
    opens: _review,
  ),
  WorkforceModule(
    'workforce.quality.rules',
    piece: 'quality',
    name: 'rules',
    behind: _quality,
    opens: _rules,
  ),
  WorkforceModule(
    _performance,
    piece: 'quality',
    name: 'performance',
    group: WorkforceGroup.learning,
    takes: {WorkforceFilter.department},
    opens: _staff,
  ),
  // Ahead of the page of one employee, whose address would take it for a number.
  WorkforceModule(
    'workforce.performance.advice',
    piece: 'quality',
    name: 'advice',
    behind: _performance,
    opens: _advice,
  ),
  WorkforceModule(
    'workforce.performance.item',
    piece: 'quality',
    name: 'employee',
    behind: _performance,
    opens: _employee,
  ),
  WorkforceModule(
    'workforce.models',
    piece: 'quality',
    name: 'models',
    group: WorkforceGroup.learning,
    opens: _models,
  ),
];

Widget _overview(AuthController auth, FiltersController filters, Map<String, String> at) =>
    QualityScreen(auth: auth, filters: filters);

Widget _reviews(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ReviewsScreen(auth: auth, filters: filters, start: at);

Widget _review(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ReviewScreen(numberIn(at, 'review') ?? 0, auth: auth, filters: filters);

Widget _rules(AuthController auth, FiltersController filters, Map<String, String> at) =>
    QualityRulesScreen(auth: auth, filters: filters);

Widget _staff(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PerformanceScreen(auth: auth, filters: filters, start: at);

Widget _advice(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AdviceScreen(auth: auth, filters: filters, done: numberIn(at, 'done'));

Widget _employee(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PerformanceOfScreen(numberIn(at, 'deployment') ?? 0, auth: auth, filters: filters, start: at);

Widget _models(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ModelsScreen(auth: auth, filters: filters, start: at);
