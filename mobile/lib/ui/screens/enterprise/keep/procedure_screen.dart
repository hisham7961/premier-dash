/// One procedure: what holds today or held on a day, its draft, how often it was followed, and its other versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show DayField, formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import '../trust/trust_words.dart' show namedIn;
import 'keep_parts.dart';
import 'procedure_form.dart';

class ProcedureScreen extends StatefulWidget {
  const ProcedureScreen(
    this.procedure, {
    super.key,
    required this.auth,
    required this.filters,
    this.day,
  });

  final int procedure;
  final AuthController auth;
  final FiltersController filters;

  /// As it was on this day, for a case of its time.
  final String? day;

  @override
  State<ProcedureScreen> createState() => _ProcedureScreenState();
}

class _ProcedureScreenState extends State<ProcedureScreen> {
  late String? _day = widget.day;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.procedure',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.procedure}$_day'),
          rows: 8,
          load: () => keep.procedure(widget.procedure, day: _day),
          builder: (context, told) =>
              _Procedure(told, keep: keep, see: (day) => setState(() => _day = day)),
        ),
      ];
    },
  );
}

class _Procedure extends StatelessWidget {
  const _Procedure(this.one, {required this.keep, required this.see});

  final Json one;
  final KeepRepository keep;
  final ValueChanged<String?> see;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final versions = rowsOf(one['versions']);
    final held = versions.where((its) => its['id'] == one['holds']).firstOrNull;
    final draft = versionThat(one, 'draft');
    final waiting = versionThat(one, 'waiting');
    final inForce = versionThat(one, 'in_force');
    final may = one['may_keep'] == true;
    final isOther = one['on_day'] != one['today'];
    final form = ProcedureForm(strings, keep);
    final day = isolated(dayIn(strings, one['on_day']) ?? '');
    final others = [
      for (final its in versions)
        if (its['id'] != held?['id'] && its['id'] != draft?['id']) its,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: isolated('${one['title']}'),
          head: [
            if (waiting != null) ProseText(t('versionWaits', {'n': '${waiting['version']}'})),
            if (held?['is_due'] == true) StateChip(t('procedureDue'), Signal.warning),
            for (final (name, value) in [
              ('number', '${one['number']}'),
              ('kind', saidBy(strings, one['kind_title'])),
              ('owner', one['owner']),
              ('area', saidBy(strings, one['area_title'])),
              ('process', one['process']),
              (
                'needsRights',
                listed(strings, rowsOf(one['needs']).map((its) => namedIn(strings, its['title']))),
              ),
              if (one['needs_then'] is List)
                (
                  'needsThen',
                  rowsOf(one['needs_then']).isEmpty
                      ? t('needsNothingMore')
                      : listed(
                          strings,
                          rowsOf(one['needs_then']).map((its) => namedIn(strings, its['title'])),
                        ),
                ),
              if (held != null) ...[
                ('since', dayIn(strings, held['from'])),
                ('until', dayIn(strings, held['to'])),
                ('reviewOn', dayIn(strings, held['review_on'])),
                ('approvedBy', held['decided_by']),
              ],
            ])
              if ('${value ?? ''}'.isNotEmpty) FactRow(t(name), value: '$value'),
          ],
          foot: [
            if (may)
              ActBar(
                others: [
                  if (waiting == null && draft == null)
                    form.write(one, held ?? versions.firstOrNull),
                  form.change(one),
                  if (inForce != null && inForce['to'] == null) form.end(one),
                ],
              ),
          ],
        ),
        RowsCard(
          title: held == null
              ? t(
                  one['is_withheld'] == true
                      ? 'withheldTitle'
                      : isOther
                      ? 'noneHeldOn'
                      : 'noneHolds',
                  {'day': day},
                )
              : t(isOther ? 'heldOn' : 'holds', {'n': '${held['version']}', 'day': day}),
          note: isOther && held != null ? t('heldSays') : null,
          head: [
            DayField(label: t('onDay'), value: '${one['on_day']}', onChanged: see),
            if (held == null)
              ProseText(t(one['is_withheld'] == true ? 'withheldSays' : 'ruledNothing'))
            else
              ..._words(strings, held),
          ],
          rows: [if (held != null) StepsOf(rowsOf(held['steps']))],
        ),
        if (draft != null)
          RowsCard(
            title: t('draftOf', {'n': '${draft['version']}'}),
            note: t('draftSays'),
            head: [
              ProseText(t('becauseLine', {'text': isolated('${draft['because']}')})),
              if (draft['drafted_with'] != 'person')
                ProseText(
                  t('draftedWith.${draft['drafted_with']}', {
                    'name': isolated('${draft['drafted_by_name'] ?? t('somebody')}'),
                  }),
                ),
              Folded(
                title: isolated('${draft['title']}'),
                bare: true,
                children: [..._words(strings, draft), StepsOf(rowsOf(draft['steps']))],
              ),
            ],
            foot: [
              if (may)
                ActBar(
                  first: askForYes(
                    strings,
                    today: one['today'],
                    send: (said) => keep.askProcedure(one, draft, said),
                  ),
                  others: [form.write(one, null, draft: draft)],
                ),
            ],
          ),
        _Followed(mapOf(one['followed'])),
        if (others.isNotEmpty)
          OtherVersions(
            others,
            within: (its) => Folded(
              title: t('readIt'),
              bare: true,
              children: [..._words(strings, its), StepsOf(rowsOf(its['steps']))],
            ),
          ),
      ],
    );
  }

  /// What a version says in words, or the paper that says it.
  static List<Widget> _words(Strings strings, Json version) {
    final paper = mapOrNull(version['paper']);

    return [
      if (version['forgotten_on'] != null)
        ProseText(keepSay(strings, 'forgotten', {'day': dayIn(strings, version['forgotten_on'])})),
      if (version['summary'] != null)
        ProseText(
          '${version['summary']}',
          style: const TextStyle(fontSize: TypeStep.two, fontWeight: FontWeight.w500, height: 1.5),
        ),
      if (paper != null) FactRow(keepSay(strings, 'paper'), value: paperNamed(strings, paper)),
      if (version['paper_has_words'] == false) ProseText(keepSay(strings, 'paperUnread')),
      if (version['paper_says_otherwise'] == true) ProseText(keepSay(strings, 'paperReadAnew')),
      if (version['text'] != null) ProseText('${version['text']}'),
    ];
  }
}

/// How often it was followed, which steps were left out or came in another order, and the cases that is seen in.
class _Followed extends StatelessWidget {
  const _Followed(this.told);

  final Json told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    if (told['is_known'] != true) {
      return RowsCard(
        title: t('followedTitle'),
        note: t('followedSays'),
        empty: saidBy(strings, told['why']),
      );
    }

    final count = formatsOf(context).count;
    final otherwise = rowsOf(told['otherwise']);
    final silent = [
      for (final step in told['not_measured'] as List? ?? const []) isolated('$step'),
    ];

    return RowsCard(
      title: t('followedTitle'),
      note: t('followedSays'),
      head: [
        for (final one in rowsOf(told['counts']))
          FactRow(saidBy(strings, one['title']) ?? '', value: count(idOf(one['count']))),
        ProseText(
          t('casesOf', {
            'n': count(idOf(told['cases'])),
            'from': dayIn(strings, told['from']),
            'to': dayIn(strings, told['to']),
          }),
        ),
        if (told['is_all'] != true) ProseText(t('notAllCases')),
        if (idOf(told['before'] ?? 0) case final before when before > 0)
          ProseText(t('beforeAny', {'n': count(before)})),
        if (silent.isNotEmpty) ProseText(t('notMeasured', {'steps': listed(strings, silent)})),
      ],
      rows: [
        for (final one in rowsOf(told['steps']))
          RowTile(
            title: isolated('${one['activity']}'),
            lines: ['${saidBy(strings, one['title'])}: ${count(idOf(one['count']))}'],
          ),
        if (otherwise.isNotEmpty)
          Folded(
            title: t('theCases'),
            flush: true,
            children: [
              for (final one in otherwise)
                RowTile(
                  title: isolated('${one['key']}'),
                  chips: [StateChip(saidBy(strings, one['title']) ?? '', Signal.warning)],
                  lines: [
                    listed(strings, [
                      for (final step in one['steps'] as List? ?? const []) isolated('$step'),
                    ]),
                    t('caseLine', {'day': dayIn(strings, one['began']), 'n': '${one['version']}'}),
                  ],
                ),
            ],
          ),
      ],
    );
  }
}
