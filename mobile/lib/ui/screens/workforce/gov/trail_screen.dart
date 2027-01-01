/// Who did what in an office, and when. It is read out of the one trail of the platform; nothing in it is
/// changed or deleted here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart' show CenterList;
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';
import 'trail_days.dart';

/// The page of what an entry is about, where it has one.
String? pageOfEntry(Json? about) {
  final id = about?['id'];

  return switch (about?['kind']) {
    'WorkforceDeployment' => '/workforce/employees/$id',
    'WorkforceOrder' => '/workforce/work/$id',
    'WorkforceDeliverable' => '/workforce/results/$id',
    'WorkforceKnowledge' => '/workforce/memory/$id',
    'WorkforceHold' => '/workforce/emergency',
    'WorkforcePolicy' || 'WorkforceGrant' => '/workforce/governance',
    'WorkforceBudget' => '/workforce/costs/budgets',
    'WorkforceDepartment' => '/workforce/organisation',
    _ => null,
  };
}

class TrailScreen extends StatefulWidget {
  const TrailScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `action`, `person`, `from` and `to`, as a link named them.
  final Map<String, String> start;

  @override
  State<TrailScreen> createState() => _TrailScreenState();
}

class _TrailScreenState extends State<TrailScreen> with ToldOfOne {
  /// What can be chosen comes with the first answer.
  Json _choices = const {};

  @override
  void letGo() => _choices = const {};

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.trail',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      nowOf(office.desk);
      final strings = Strings.of(context);
      final gov = GovRepository(office.desk);
      String t(String key) => govSay(strings, 'trail.$key');
      final actions = [
        for (final key in {...listOf(_choices['actions']), ?widget.start['action']})
          ('$key', actCalled(strings, key), null as String?),
      ]..sort((one, other) => one.$2.compareTo(other.$2));

      return [
        CenterList(
          title: '',
          start: office.stillFor(widget.start),
          filters: [
            FormAsk.choice('action', t('action'), actions),
            FormAsk.choice('person', t('person'), [
              for (final one in rowsOf(_choices['people']))
                ('${one['id']}', '${one['name']}', null),
              // What a link named is a choice before the first answer has said whom it is about.
              if (office.stillFor(widget.start)['person'] case final named? when _choices.isEmpty)
                (named, '…', null),
            ]),
            FormAsk.day('from', t('from')),
            FormAsk.day('to', t('to')),
          ],
          ask: (narrowed, page) async {
            final answer = await gov.trail(narrowed, page);
            if (isStillOf(office.desk)) setState(() => _choices = mapOf(answer['meta']));

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneOfThese' : 'none'),
          row: (row) => TrailDays([row], pageOf: (act) => _pageOf(context, office, act)),
          leads: (context, rows, about) {
            final total = (about.meta['total'] as num? ?? rows.length).toInt();
            final days = TrailDays(
              rows,
              pageOf: (act) => _pageOf(context, office, act),
              leads: about.filters.isEmpty && total <= _few,
            );
            // An office that has just begun: these few are read at one look, and nothing is drawn or searched of them.
            if (days.leads) return days;

            final (person, from, to) = (
              about.filters['person'],
              about.filters['from'],
              about.filters['to'],
            );
            final day = from == to ? from : null;

            return Sides([
              Tile(
                rank: Rank.lead,
                title: t('acts'),
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      Figure(counted(total), kind: MetricKind.count, size: FigureSize.lead),
                      TrailScore(
                        rows,
                        total: total,
                        person: person,
                        day: day,
                        onPerson: (one) => about.narrow({'person': one == person ? '' : one}),
                        onDay: (one) => about.narrow({
                          'from': one == day ? '' : one,
                          'to': one == day ? '' : one,
                        }),
                      ),
                    ],
                  ),
                ),
              ),
              Aside(
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [about.line(isCounted: false), days],
                ),
              ),
            ]);
          },
        ),
      ];
    },
  );

  /// Up to so many acts are told without a drawing over them.
  static const int _few = 6;

  VoidCallback? _pageOf(BuildContext context, OfficeSubject office, Json act) {
    final to = pageOfEntry(mapOrNull(act['about']));

    return to == null
        ? null
        : workforceLink(
            context,
            '$to?office=${office.desk.office}',
            auth: widget.auth,
            filters: widget.filters,
          );
  }
}
