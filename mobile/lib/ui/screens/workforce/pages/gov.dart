/// The pages of `gov`, as the web lists them in `lib/workforce/pages/gov.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../gov/approval_screen.dart';
import '../gov/approvals_screen.dart';
import '../gov/emergency_screen.dart';
import '../gov/governance_screen.dart';
import '../gov/trail_screen.dart';
import '../workforce_modules.dart';

const govPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.approvals',
    piece: 'gov',
    name: 'approvals',
    group: WorkforceGroup.governance,
    opens: _approvals,
  ),
  WorkforceModule(
    'workforce.approvals.one',
    piece: 'gov',
    name: 'approval',
    behind: 'workforce.approvals',
    opens: _approval,
  ),
  WorkforceModule(
    'workforce.governance',
    piece: 'gov',
    name: 'governance',
    group: WorkforceGroup.governance,
    opens: _governance,
  ),
  WorkforceModule(
    'workforce.emergency',
    piece: 'gov',
    name: 'emergency',
    group: WorkforceGroup.governance,
    opens: _emergency,
  ),
  WorkforceModule(
    'workforce.trail',
    piece: 'gov',
    name: 'trail',
    group: WorkforceGroup.governance,
    opens: _trail,
  ),
];

Widget _approvals(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OfficeApprovalsScreen(auth: auth, filters: filters, start: at);

Widget _approval(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OfficeApprovalScreen(numberIn(at, 'approval') ?? 0, auth: auth, filters: filters);

Widget _governance(AuthController auth, FiltersController filters, Map<String, String> at) =>
    GovernanceScreen(auth: auth, filters: filters);

Widget _emergency(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EmergencyScreen(auth: auth, filters: filters);

Widget _trail(AuthController auth, FiltersController filters, Map<String, String> at) =>
    TrailScreen(auth: auth, filters: filters, start: at);
