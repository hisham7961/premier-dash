/// Who may do what here because they showed it, who does not yet, and what is missing. What waits for a person
/// stands first. Progress is exercises passed, and nothing else is counted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../parts/asking.dart' show QuietLine;
import '../parts/further_pages.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/said_mark.dart' show SaidMark;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'academy_words.dart';

class AcademyScreen extends StatelessWidget {
  const AcademyScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.academy',
    auth: auth,
    filters: filters,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);

      return [
        QuietLine(academySay(Strings.of(context), 'overview.subtitle')),
        AsyncSection<Json>(load: academy.overview, rows: 7, panel: true, builder: _parts),
        FurtherPages(
          const ['workforce.materials', 'workforce.exercises', 'workforce.feedback'],
          office: office,
          auth: auth,
          filters: filters,
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, Json told) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'overview.$key', args);
    VoidCallback? tap(String? link) => anywhere(context, link, auth: auth, filters: filters);
    final rows = rowsOf(told['data']);
    final counts = mapOf(mapOf(told['meta'])['counts']);
    final waits = [
      for (final (key, count, to) in const [
        ('underWay', 'under_way', null),
        ('neverTried', 'never_tried', null),
        ('due', 'due', null),
        ('toRead', 'materials_to_read', '/workforce/academy/materials'),
        ('remarks', 'feedback_open', '/workforce/academy/feedback?state=open'),
        ('lessons', 'lessons_open', '/workforce/lessons'),
      ])
        if (countIn(counts[count]) > 0)
          RowTile(
            title: academyMany(strings, 'overview.$key', countIn(counts[count])),
            onTap: tap(to),
          ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        WhileUnderWay(isOn: countIn(counts['under_way']) > 0),
        RowsCard(
          title: word('waits'),
          empty: word('waitsNone'),
          rows: waits,
          foot: [
            QuietLine(
              word('inUse', {
                for (final (name, count) in const [
                  ('papers', 'materials'),
                  ('exercises', 'exercises'),
                  ('lessons', 'lessons'),
                ])
                  name: counts[count] ?? strings('strategy.parts.notKnown'),
              }),
            ),
          ],
        ),
        if (rows.isEmpty)
          SectionCard(
            title: academySay(strings, 'tabs.staff'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(word('none')),
                if (tap('/workforce/studio/new') case final open?) LinkLine(word('bring'), open),
              ],
            ),
          ),
        for (final group in const ['notYet', 'partly', 'shown'])
          if ([
                for (final row in rows)
                  if (_standsBy(mapOf(row['holds'])) == group) row,
              ]
              case final its when its.isNotEmpty)
            RowsCard(
              title: word(group),
              note: word('${group}Note'),
              rows: [for (final row in its) StandingRow(row, tap: tap)],
            ),
      ],
    );
  }

  /// By the test that counts, which need not be the last, as the server says it.
  static String _standsBy(Json holds) => holds['passed'] == true
      ? 'shown'
      : listOf(holds['covers']).isNotEmpty
      ? 'partly'
      : 'notYet';
}

/// One AI employee in the academy: what it may do because it passed for it, how many skills are missing, and until
/// when that holds.
class StandingRow extends StatelessWidget {
  const StandingRow(this.row, {super.key, required this.tap});

  final Json row;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'overview.$key', args);
    final theme = Theme.of(context).textTheme;
    final (holds, trial) = (mapOf(row['holds']), mapOrNull(row['trial']));
    final wasTried = holds['was_tried'] == true;
    final may = [for (final one in rowsOf(holds['covers'])) namedWord(strings, one)];
    final skills = countIn(row['skills']);
    final missing = skills - may.length;
    // The last test is told beside it where it is another than the one that counts.
    final last = trial != null && wasTried && trial['id'] != holds['trial_id'] ? trial : null;
    final verdict = mapOf(trial?['verdict'])['key'];
    final mark = wasTried
        ? holds['verdict']
        : trial != null && !const {'passed', 'passed_in_part'}.contains(verdict)
        ? trial['verdict']
        : null;
    // What keeps it from more: the reason of the last test, and otherwise why no test counts.
    final ofTheLast =
        trial != null && (trial['passed'] == false || mapOf(trial['state'])['key'] == 'not_run')
        ? wordOf(strings, trial['why'])
        : null;
    final why = ofTheLast ?? (trial == null ? null : wordOf(strings, holds['why']));
    final (was, now) = (mapOrNull(holds['version']), mapOrNull(row['version']));
    final about = together(strings, [
      // The role is told where the office calls the employee something else.
      if (mapOf(row['role'])['name'] case {'en': final name}
          when name != mapOf(row['employee'])['title'])
        namedWord(strings, row['role']),
      if (ownWords(strings, mapOrNull(row['department'])) case final String name) isolated(name),
    ]);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 5,
        children: [
          WhoLine(
            row['employee'],
            onTap: tap('/workforce/academy/employees/${mapOf(row['employee'])['id']}'),
          ),
          if (about.isNotEmpty) QuietLine(about),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: mark != null
                ? markFor(strings, 'verdict', mark)
                : SaidMark(
                    word(trial == null ? 'never' : 'testAgain'),
                    Signal.none,
                    Icons.question_mark_rounded,
                  ),
          ),
          if (skills == 0)
            QuietLine(word('noSkills'))
          else ...[
            ProseText(
              may.isEmpty ? word('mayNothing') : '${word('may')} ${together(strings, may)}',
              style: theme.bodyMedium,
            ),
            if (missing > 0) QuietLine(academyMany(strings, 'overview.missing', missing)),
            if (why != null) QuietLine(why),
          ],
          if (last != null)
            QuietLine(word('last', {'said': wordOf(strings, last['verdict']) ?? ''})),
          if (holds['holds_until'] case final Object day)
            if (word(
                  holds['ran_out'] == true
                      ? 'ranOut'
                      : row['is_due'] == true
                      ? 'dueSoon'
                      : 'until',
                  {'day': dayOf(context, day)},
                )
                case final until)
              row['is_due'] == true || holds['ran_out'] == true
                  ? WarnLine(until)
                  : QuietLine(until),
          if (was != null && now != null && was['id'] != now['id'])
            QuietLine(word('ofVersion', {'was': was['number'], 'now': now['number']})),
        ],
      ),
    );
  }
}
