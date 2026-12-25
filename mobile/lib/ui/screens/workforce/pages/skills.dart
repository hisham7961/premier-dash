/// What an employee can do: the library as it stands in an office, one skill, and reviewing those that wait.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../skills/reviews_screen.dart';
import '../skills/skill_screen.dart';
import '../skills/skills_screen.dart';
import '../workforce_modules.dart';

const skillsPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.skills',
    piece: 'skills',
    name: 'skills',
    group: WorkforceGroup.workforce,
    opens: _skills,
  ),
  WorkforceModule(
    'workforce.skillReviews',
    piece: 'skills',
    name: 'reviews',
    behind: 'workforce.skills',
    whose: Whose.center,
    opens: _reviews,
  ),
  WorkforceModule(
    'workforce.skill',
    piece: 'skills',
    name: 'skill',
    behind: 'workforce.skills',
    opens: _skill,
  ),
];

Widget _skills(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SkillsScreen(auth: auth, filters: filters, start: at);

Widget _reviews(AuthController auth, FiltersController filters, Map<String, String> _) =>
    SkillReviewsScreen(auth: auth, filters: filters);

Widget _skill(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SkillScreen(auth: auth, filters: filters, skill: at['skill'] ?? '');
