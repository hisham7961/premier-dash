/// One process of a company: how it is meant to go, what it should come to, and what somebody thinks is behind what
/// stands out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/agreed_work_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show ChoiceField, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'process_acts.dart';

class ProcessesScreen extends StatefulWidget {
  const ProcessesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `process`, as a link named it.
  final Map<String, String> start;

  @override
  State<ProcessesScreen> createState() => _ProcessesScreenState();
}

class _ProcessesScreenState extends State<ProcessesScreen> {
  late String? _process = widget.start['process'];

  static const _signals = {
    'approved': Signal.positive,
    'held_up': Signal.positive,
    'proposed': Signal.warning,
    'open': Signal.warning,
    'refused': Signal.danger,
    'refuted': Signal.danger,
  };

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.processes',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final desk = AgreedWorkRepository(subject.desk);

      return [
        ProseText(workSay(strings, 'subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          load: desk.all,
          builder: (context, told) => _told(context, told, desk, subject.companies.first['id']),
        ),
      ];
    },
  );

  Widget _told(BuildContext context, Json told, AgreedWorkRepository desk, Object? company) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final processes = rowsOf(told['processes']);
    final closed = told['closed'] as int? ?? 0;
    if (processes.isEmpty) return ProseText(t(closed > 0 ? 'allClosed' : 'none'));

    // One a link named and that is not there is not swapped for another in silence.
    final its = _process == null
        ? processes.first
        : processes.where((one) => one['key'] == _process).firstOrNull;
    final acts = told['may_improve'] == true ? ProcessActs(strings, desk, told) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ChoiceField(
          label: t('process'),
          value: its == null ? null : '${its['key']}',
          choices: [
            for (final one in processes) ('${one['key']}', saidIn(strings, one['name']), null),
          ],
          onChanged: (picked) => setState(() => _process = picked),
        ),
        if (closed > 0) ProseText(strings.plural('enterprise.ops.closed', closed)),
        if (its == null)
          ProseText(t('notThere'))
        else ...[
          _agreed(context, its, acts),
          _targets(context, its, rowsOf(told['targets']), acts),
          _thoughts(context, its, rowsOf(told['thoughts']), acts),
          if (enterpriseLink(
                context,
                '/enterprise/excellence?view=excellence.process&entity=$company&process=${Uri.encodeQueryComponent('${its['key']}')}',
                auth: widget.auth,
                filters: widget.filters,
              )
              case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(onPressed: open, child: Text(t('howItRuns'))),
            ),
        ],
      ],
    );
  }

  String _day(BuildContext context, Object? on) => isolated(formatsOf(context).date('$on'));

  Widget _agreed(BuildContext context, Json its, ProcessActs? acts) {
    final strings = Strings.of(context);
    String t(String key) => workSay(strings, key);
    final stands = mapOrNull(its['stands']);
    final waits = mapOrNull(its['waits']);
    final before = rowsOf(its['before']);

    return RowsCard(
      title: t('agreedOn'),
      head: [
        ProseText(t(its['is_told'] == true ? 'toldSay' : 'recordsSay')),
        if (stands == null) ProseText(t('nothingAgreed')) else ..._version(context, stands),
        if (waits != null) ...[
          Text(t('proposed'), style: Theme.of(context).textTheme.titleSmall),
          ..._version(context, waits),
          ProseText(t('waitsFor')),
        ],
      ],
      foot: [
        if (before.isNotEmpty)
          Folded(
            title: strings.plural('enterprise.ops.before', before.length),
            bare: true,
            children: [for (final one in before) ..._version(context, one)],
          ),
        if (acts != null && waits == null)
          ActBar(firm: false, first: acts.agree(its), others: [if (stands != null) acts.stop(its)]),
      ],
    );
  }

  /// What a version says in words, who proposed and who approved it, and why.
  List<Widget> _version(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String who(Object? name) => isolated('${name ?? workSay(strings, 'somebody')}');

    return [
      for (final part in rowsOf(one['said']))
        FactRow('${part['label']}', value: (part['lines'] as List<Object?>).join('\n')),
      ProseText(isolated('${one['why']}')),
      ProseText(
        one['approved_by'] == null
            ? workSay(strings, 'proposedBy', {
                'by': who(one['proposed_by']),
                'day': _day(context, one['proposed_at']),
              })
            : workSay(strings, 'byBoth', {
                'by': who(one['proposed_by']),
                'also': who(one['approved_by']),
                'day': _day(context, one['approved_at']),
              }),
      ),
    ];
  }

  Widget _targets(BuildContext context, Json its, List<Json> all, ProcessActs? acts) {
    final strings = Strings.of(context);
    final mine = [
      for (final one in all)
        if (one['process'] == its['key']) one,
    ];
    bool isNow(Json one) => const ['approved', 'proposed'].contains(one['state']);
    final now = mine.where(isNow);
    final over = [
      for (final one in mine)
        if (!isNow(one)) _target(context, one, null),
    ];

    return RowsCard(
      title: workSay(strings, 'targets'),
      head: [
        ProseText(workSay(strings, 'targetsSay')),
        if (now.isEmpty) ProseText(workSay(strings, 'aim.none')),
      ],
      rows: [for (final one in now) _target(context, one, acts)],
      foot: [
        if (over.isNotEmpty)
          Folded(
            title: strings.plural('enterprise.ops.aim.earlier', over.length),
            bare: true,
            children: over,
          ),
        if (acts != null) ActBar(firm: false, first: acts.aim(its)),
      ],
    );
  }

  Widget _target(BuildContext context, Json one, ProcessActs? acts) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    String days(Json of) => of['until_day'] == null
        ? t('fromOn', {'from': _day(context, of['from_day'])})
        : t('fromTo', {
            'from': _day(context, of['from_day']),
            'to': _day(context, of['until_day']),
          });
    final excepted = [
      for (final its in rowsOf(one['exceptions']))
        if (its['is_over'] != true) its,
    ];

    return RowTile(
      title: '${one['says']}',
      chips: [StateChip(t('states.${one['state']}'), _signals['${one['state']}'] ?? Signal.none)],
      lines: [
        days(one),
        if (one['was'] == null)
          t('aim.wasUnknown')
        else
          t('aim.was', {
            'was': isolated('${one['was']}'),
            'from': _day(context, one['was_from']),
            'to': _day(context, one['was_to']),
          }),
        if (one['owner'] != null) t('aim.answers', {'name': isolated('${one['owner']}')}),
        if (one['state'] == 'proposed') t('waitsFor'),
        for (final its in excepted)
          t('aim.excepted', {'days': days(its), 'why': isolated('${its['why']}')}),
        isolated('${one['why']}'),
      ],
      children: [
        if (acts != null && one['state'] == 'approved')
          ActBar(
            firm: false,
            others: [
              excepted.isEmpty ? acts.except(one) : acts.exceptNoMore(excepted.first),
              acts.stopAim(one),
            ],
          ),
      ],
    );
  }

  Widget _thoughts(BuildContext context, Json its, List<Json> all, ProcessActs? acts) {
    final strings = Strings.of(context);
    final mine = [
      for (final one in all)
        if (mapOf(one['process'])['key'] == its['key']) one,
    ];
    final open = mine.where((one) => one['state'] == 'open');
    final over = [
      for (final one in mine)
        if (one['state'] != 'open') _thought(context, one, null),
    ];

    return RowsCard(
      title: workSay(strings, 'thoughtsTitle'),
      head: [
        ProseText(workSay(strings, 'thoughtsSay')),
        if (open.isEmpty) ProseText(workSay(strings, 'think.none')),
      ],
      rows: [for (final one in open) _thought(context, one, acts)],
      foot: [
        if (over.isNotEmpty)
          Folded(
            title: strings.plural('enterprise.ops.think.earlier', over.length),
            bare: true,
            children: over,
          ),
        if (acts != null) ActBar(firm: false, first: acts.think(its)),
      ],
    );
  }

  Widget _thought(BuildContext context, Json one, ProcessActs? acts) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    String who(Object? name) => isolated('${name ?? t('somebody')}');

    return RowTile(
      title: '${one['thought']}',
      chips: [StateChip(t('thoughts.${one['state']}'), _signals['${one['state']}'] ?? Signal.none)],
      lines: [
        t('think.triedBy', {'test': isolated('${one['test']}')}),
        for (final its in rowsOf(one['evidence']))
          t('evidence.told.${its['side']}', {
            'said': isolated('${its['said']}'),
            'name': who(its['by']),
            'day': _day(context, its['at']),
          }),
        if (one['result'] != null)
          t('tested.told', {
            'result': isolated('${one['result']}'),
            'name': who(one['decided_by']),
            'day': _day(context, one['tested_on']),
          }),
        t('proposedBy', {'by': who(one['said_by']), 'day': _day(context, one['said_at'])}),
      ],
      children: [
        if (acts != null)
          ActBar(
            firm: false,
            first: acts.tested(one),
            others: [acts.evidence(one), acts.drop(one)],
          ),
      ],
    );
  }
}
