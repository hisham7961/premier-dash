import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_page.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_page.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_page.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';
import 'strategy_screen.dart';
import 'workforce_screen.dart';

/// Two parts of a page, each with a question of its own.
List<Widget> _parts(Future<Map<String, dynamic>> Function(String) read) => [
  for (final (name, path) in const [('Decisions', 'views/one'), ('Owners', 'views/two')])
    AsyncSection<Map<String, dynamic>>(
      called: name,
      load: () => read(path),
      builder: (context, answer) => Text('$name came'),
    ),
];

/// The phone reaches nobody any more, once the frame has its answer.
Object _nobody(Asked _) => throw ApiException(status: 0, code: 'network', message: 'No connection');

/// The frame of each centre only asks whose the page is. It has its answer and still leaves it to one part of the page to
/// say for all of them that nothing is reached.
void main() {
  void saysItOnce(LegalScreen screen) {
    expect(screen.asked.where((one) => one.path.endsWith('/one')), isNotEmpty);
    expect(screen.asked.where((one) => one.path.endsWith('/two')), isNotEmpty);
    expect(find.byType(StateBlock), findsOneWidget);
    expect(find.text('Try again'), findsOneWidget);
    expect(find.text('Decisions'), findsNothing);
    expect(find.text('Owners'), findsNothing);
  }

  testWidgets('the strategy says once that the phone reaches nobody', (tester) async {
    saysItOnce(
      await openStrategy(
        tester,
        pages: const {'strategy.brands': 'open'},
        answers: const {
          '/strategy/companies/1/views/one': _nobody,
          '/strategy/companies/1/views/two': _nobody,
        },
        page: (auth, filters) => StrategyPage(
          page: 'strategy.brands',
          auth: auth,
          filters: filters,
          regions: (context, subject) => _parts(subject.desk.read),
        ),
      ),
    );
  });

  testWidgets('the workforce says once that the phone reaches nobody', (tester) async {
    saysItOnce(
      await openWorkforce(
        tester,
        pages: const {'workforce.quality': 'open'},
        answers: const {
          '/workforce/offices/21/views/one': _nobody,
          '/workforce/offices/21/views/two': _nobody,
        },
        page: (auth, filters) => WorkforcePage(
          page: 'workforce.quality',
          auth: auth,
          filters: filters,
          regions: (context, subject) => _parts(subject.desk.read),
        ),
      ),
    );
  });

  testWidgets('the connected companies say once that the phone reaches nobody', (tester) async {
    saysItOnce(
      await openEnterprise(
        tester,
        answers: const {'/enterprise/views/one': _nobody, '/enterprise/views/two': _nobody},
        page: (auth, filters) => EnterprisePage(
          page: 'enterprise.marketing',
          auth: auth,
          filters: filters,
          regions: (context, subject) => _parts(subject.desk.read),
        ),
      ),
    );
  });
}
