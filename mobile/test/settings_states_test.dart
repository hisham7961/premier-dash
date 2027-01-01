/// The states of the pages behind the settings that the invented house does not have: what is said where nothing waits,
/// where a fault came back and where a reading is under way.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, ActKind;
import 'package:premier_dashboard/ui/screens/account_sync_screen.dart';
import 'package:premier_dashboard/ui/screens/errors_screen.dart';
import 'package:premier_dashboard/ui/screens/files_set_aside_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/recoveries_screen.dart';

import 'legal_screen.dart';

Json _fault(int id, String title, Json over) => {
  'id': id,
  'surface': 'web',
  'kind': 'TypeError',
  'title': title,
  'occurrences': 3,
  'affected_users': 1,
  'is_widespread': false,
  'first_seen_at': '2026-12-18T08:00:00Z',
  'last_seen_at': '2026-12-31T08:00:00Z',
  'state': 'open',
  'has_regressed': false,
  ...over,
};

Json _faults(List<Json> rows, {required int open, int back = 0}) => {
  'data': rows,
  'meta': {
    'count': rows.length,
    'states': ['open', 'acknowledged', 'resolved', 'ignored'],
    'surfaces': ['api', 'web', 'mobile'],
    'open_total': open,
    'regressed_total': back,
  },
};

Json _files(List<Json> rows, {int? total}) => {
  'data': rows,
  'meta': {
    'current_page': 1,
    'last_page': total == null ? 1 : 2,
    'total': total ?? rows.length,
    'words': {'least': 5, 'most': 1000},
    'scanner': {
      'state': {
        'key': 'answering',
        'name': 'The scanner answers',
        'text': 'Every file is looked at.',
      },
      'waiting': 0,
    },
  },
};

void main() {
  testWidgets('files that were decided are not called files nothing was found in', (tester) async {
    Future<LegalScreen> open(List<Json> rows) => openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.manage_files'],
      page: (auth, filters) => FilesSetAsideScreen(auth: auth),
      answers: {'/admin/files': _files(rows)},
    );

    expect((await open(const [])).says('Nothing was found in any file.'), isTrue);

    final page = await open([
      {
        'id': 4,
        'name': 'statement.pdf',
        'bytes': 2048,
        'finding': 'Example finding',
        'engine': 'example-scanner',
        'standing': {'key': 'kept', 'name': 'Kept shut'},
        'may': {'keep': false, 'destroy': false},
      },
    ]);
    expect(page.says('No file waits for a decision.'), isTrue);
    expect(page.says('Nothing was found in any file.'), isFalse);
    expect(page.says('Example finding'), isTrue);
  });

  testWidgets('of files that are still to be read it is not said that none waits', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.manage_files'],
      page: (auth, filters) => FilesSetAsideScreen(auth: auth),
      answers: {
        '/admin/files': _files([
          for (var id = 1; id <= 2; id++)
            {
              'id': id,
              'name': 'statement-$id.pdf',
              'bytes': 2048,
              'finding': 'Example finding',
              'standing': {'key': 'kept', 'name': 'Kept shut'},
              'may': {'keep': false, 'destroy': false},
            },
        ], total: 27),
      },
    );

    expect(page.says('None of the last 2 files waits for a decision.'), isTrue);
    expect(page.says('No file waits for a decision.'), isFalse);
  });

  testWidgets(
    'with nothing broken it is said once, and a list that is narrowed says it for itself',
    (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.overview,
        permissions: const ['admin.view', 'admin.triage_errors'],
        page: (auth, filters) => ErrorsScreen(auth: auth),
        answers: {
          '/admin/legal-work': {'data': <String, dynamic>{}},
          '/admin/errors': _faults(const [], open: 0),
        },
      );
      expect(find.text('Nothing has broken'), findsOneWidget);
      expect(page.says('Came back'), isTrue);

      await page.tap('Open or acknowledged');
      await page.tap('Any state');
      expect(find.text('Nothing has broken'), findsNWidgets(2));
    },
  );

  testWidgets('a fault that was taken on, or that came back, is not said to be none at all', (
    tester,
  ) async {
    for (final faults in [
      _faults([
        _fault(8, 'The list stays empty', {'state': 'acknowledged'}),
      ], open: 0),
      _faults(const [], open: 0, back: 1),
    ]) {
      final page = await openLegalScreen(
        tester,
        LegalModule.overview,
        permissions: const ['admin.view', 'admin.triage_errors'],
        page: (auth, filters) => ErrorsScreen(auth: auth),
        answers: {
          '/admin/legal-work': {'data': <String, dynamic>{}},
          '/admin/errors': faults,
        },
      );

      expect(find.text('Nothing has broken'), findsNothing);
      expect(page.says('Open'), isTrue);
      await tester.pumpWidget(const SizedBox());
    }
  });

  testWidgets('a fault that came back can be opened again where it is told of', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.triage_errors'],
      page: (auth, filters) => ErrorsScreen(auth: auth),
      answers: {
        '/admin/legal-work': {'data': <String, dynamic>{}},
        '/admin/errors': _faults(
          [
            _fault(7, 'The list closes itself', {'state': 'resolved', 'has_regressed': true}),
          ],
          open: 0,
          back: 1,
        ),
      },
    );

    expect(page.says('The list closes itself'), isTrue);
    expect(find.widgetWithText(Act, 'Reopen'), findsWidgets);
  });

  testWidgets('nobody waiting is said with how long a link would wait', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.recover_accounts'],
      page: (auth, filters) => RecoveriesScreen(auth: auth),
      answers: {
        '/admin/recoveries': {
          'data': <Json>[],
          'meta': {
            'has_second_factor': true,
            'others_who_can': 2,
            'terms': {'wait_minutes': 2, 'wait_minutes_privileged': 120, 'may_change': false},
          },
        },
      },
      locale: 'ar',
    );

    expect(page.says('ساعتان'), isTrue);
    expect(page.says('دقيقتان'), isTrue);
  });

  testWidgets('a reading under way is not pressed for a second time', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.run_sync'],
      page: (auth, filters) => AccountSyncScreen(auth: auth),
      answers: {
        '/admin/sync/status': {
          'data': {
            'connection': {
              'id': 1,
              'name': 'Primary',
              'is_active': true,
              'health': <String, dynamic>{},
            },
            'accounts': <Json>[],
            'steps': [
              {
                'step_key': 'orders',
                'name': {'en': 'Orders', 'ar': 'الطلبات'},
                'state': 'fresh',
                'consecutive_failures': 0,
              },
            ],
            'active_run': {
              'mode': 'incremental',
              'status': 'running',
              'steps_total': 2,
              'steps_done': 1,
              'steps_succeeded': 1,
              'steps_failed': 0,
            },
          },
        },
        '/admin/sync/invoice-lines': {'data': <String, dynamic>{}},
      },
    );

    final act = tester.widget<Act>(find.widgetWithText(Act, 'Incremental sync'));
    expect(act.onPressed, isNull);
    expect(act.kind, isNot(ActKind.main));
    expect(page.says('1 of 2'), isTrue);

    // The page asks again in five seconds while a reading is under way: it goes first.
    await tester.pumpWidget(const SizedBox());
  });
}
