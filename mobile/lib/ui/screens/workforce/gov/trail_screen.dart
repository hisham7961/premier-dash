/// Who did what in an office, and when. It is read out of the one trail of the platform; nothing in it is
/// changed or deleted here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show RowTile;
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';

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

class _TrailScreenState extends State<TrailScreen> {
  /// What can be chosen comes with the first answer.
  Json _choices = const {};

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.trail',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final strings = Strings.of(context);
      final gov = GovRepository(office.desk);
      String t(String key) => govSay(strings, 'trail.$key');
      final actions = [
        for (final key in {...listOf(_choices['actions']), ?widget.start['action']})
          ('$key', _called(strings, key), null as String?),
      ]..sort((one, other) => one.$2.compareTo(other.$2));

      return [
        CenterList(
          title: govSay(strings, 'pages.trail'),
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
            if (mounted) setState(() => _choices = mapOf(answer['meta']));

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneOfThese' : 'none'),
          row: (row) => _entry(context, office, row),
        ),
      ];
    },
  );

  static String _called(Strings strings, Object? action) =>
      strings.or('admin.audit.actions.$action', govSay(strings, 'trail.another'));

  Widget _entry(BuildContext context, OfficeSubject office, Json row) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'trail.$key', args);
    final about = mapOrNull(row['about']);
    final to = pageOfEntry(about);

    return RowTile(
      title: _called(strings, row['action']),
      onTap: to == null
          ? null
          : workforceLink(
              context,
              '$to?office=${office.desk.office}',
              auth: widget.auth,
              filters: widget.filters,
            ),
      lines: [
        together(strings, [
          row['by'] == null ? t('platform') : nameOrNobody(strings, row['by']),
          momentOf(context, row['at']),
        ]),
        if (about != null)
          t('about', {
            'kind': strings.or('workforce.gov.trail.kinds.${about['kind']}', t('record')),
            'n': isolated('${about['id']}'),
          }),
        for (final one in rowsOf(row['said'])) '${t('said.${one['what']}')} ${_said(context, one)}',
      ],
    );
  }

  /// Names, or from what to what. A state is told in the words its pages use for it.
  String _said(BuildContext context, Json one) {
    final strings = Strings.of(context);
    if (one['names'] != null) return namesIn(context, one['names']);
    String? side(Object? value) {
      if (value == null) return null;
      if (one['what'] != 'state') return nameIn(strings, value) ?? isolated('$value');
      final kind = StateOf.values.where((its) => its.name == one['of']).firstOrNull;

      return kind == null
          ? strings.or(
              'workforce.parts.states.${one['of']}.$value',
              strings('workforce.parts.states.figure.unknown'),
            )
          : stateWord(strings, kind, value);
    }

    final (from, to) = (side(one['from']), side(one['to']));
    final now = to ?? govSay(strings, 'trail.nothing');

    return from == null ? now : govSay(strings, 'trail.fromTo', {'from': from, 'to': now});
  }
}
