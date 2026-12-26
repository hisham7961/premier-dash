/// The pages of `academy`, as the web lists them in `lib/workforce/pages/academy.js`: what the employees of an
/// office are tested on, taught and told.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../academy/academy_screen.dart';
import '../academy/exercises_screen.dart';
import '../academy/feedback_screen.dart';
import '../academy/learner_screen.dart';
import '../academy/lesson_screen.dart';
import '../academy/lessons_screen.dart';
import '../academy/paper_screen.dart';
import '../academy/papers_screen.dart';
import '../academy/trial_screen.dart';
import '../workforce_modules.dart';

const academyPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.academy',
    piece: 'academy',
    name: 'academy',
    group: WorkforceGroup.learning,
    opens: _academy,
  ),
  WorkforceModule(
    'workforce.academyEmployee',
    piece: 'academy',
    name: 'academyEmployee',
    behind: 'workforce.academy',
    opens: _learner,
  ),
  WorkforceModule(
    'workforce.trial',
    piece: 'academy',
    name: 'trial',
    behind: 'workforce.academy',
    opens: _trial,
  ),
  WorkforceModule(
    'workforce.materials',
    piece: 'academy',
    name: 'materials',
    behind: 'workforce.academy',
    opens: _papers,
  ),
  WorkforceModule(
    'workforce.material',
    piece: 'academy',
    name: 'material',
    behind: 'workforce.academy',
    opens: _paper,
  ),
  WorkforceModule(
    'workforce.exercises',
    piece: 'academy',
    name: 'exercises',
    behind: 'workforce.academy',
    opens: _exercises,
  ),
  WorkforceModule(
    'workforce.feedback',
    piece: 'academy',
    name: 'feedback',
    behind: 'workforce.academy',
    opens: _feedback,
  ),
  WorkforceModule(
    'workforce.lessons',
    piece: 'academy',
    name: 'lessons',
    group: WorkforceGroup.learning,
    opens: _lessons,
  ),
  WorkforceModule(
    'workforce.lesson',
    piece: 'academy',
    name: 'lesson',
    behind: 'workforce.lessons',
    opens: _lesson,
  ),
];

typedef _At = Map<String, String>;

Widget _academy(AuthController auth, FiltersController filters, _At _) =>
    AcademyScreen(auth: auth, filters: filters);

Widget _learner(AuthController auth, FiltersController filters, _At at) => LearnerScreen(
  numberIn(at, 'deployment') ?? 0,
  auth: auth,
  filters: filters,
  advice: at['advice'],
);

Widget _trial(AuthController auth, FiltersController filters, _At at) =>
    TrialScreen(numberIn(at, 'trial') ?? 0, auth: auth, filters: filters);

Widget _papers(AuthController auth, FiltersController filters, _At at) =>
    PapersScreen(auth: auth, filters: filters, start: at);

Widget _paper(AuthController auth, FiltersController filters, _At at) =>
    PaperScreen(numberIn(at, 'material') ?? 0, auth: auth, filters: filters);

Widget _exercises(AuthController auth, FiltersController filters, _At _) =>
    ExercisesScreen(auth: auth, filters: filters);

Widget _feedback(AuthController auth, FiltersController filters, _At at) =>
    FeedbackScreen(auth: auth, filters: filters, start: at);

Widget _lessons(AuthController auth, FiltersController filters, _At at) =>
    LessonsScreen(auth: auth, filters: filters, start: at);

Widget _lesson(AuthController auth, FiltersController filters, _At at) =>
    LessonScreen(numberIn(at, 'lesson') ?? 0, auth: auth, filters: filters);
