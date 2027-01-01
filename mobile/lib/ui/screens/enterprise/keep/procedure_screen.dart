/// One procedure: how is this done here, and is it done so? Its steps lead as a road, what it wants next grips in on lime,
/// and under them stands what held when, who keeps it and how the cases went.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../../legal/legal_links.dart' show legalLink;
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import '../trust/trust_words.dart' show namedIn;
import 'keep_parts.dart';
import 'procedure_form.dart';
import 'procedure_parts.dart';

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
    hasSides: true,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);
      final (auth, filters) = (widget.auth, widget.filters);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.procedure}$_day'),
          rows: 8,
          panel: true,
          load: () => keep.procedure(widget.procedure, day: _day),
          builder: (context, told) => _Procedure(
            told,
            keep: keep,
            see: (day) => setState(() => _day = day == told['today'] ? null : day),
            open: (link) => legalLink(context, link, auth: auth, filters: filters),
            approvals: approvalsLink(
              context,
              subject.companies.firstOrNull?['id'],
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );
}

/// What it wants next: its name, the sentence or the figure, and the acts.
typedef _Wants = ({
  String title,
  String says,
  String? figure,
  List<String> more,
  PageAct? act,
  List<PageAct> others,
  VoidCallback? way,
  bool isKept,
});

class _Procedure extends StatelessWidget {
  const _Procedure(
    this.one, {
    required this.keep,
    required this.see,
    required this.open,
    required this.approvals,
  });

  final Json one;
  final KeepRepository keep;
  final ValueChanged<String?> see;
  final VoidCallback? Function(String? link) open;
  final VoidCallback? approvals;

  List<Json> get _versions => rowsOf(one['versions']);
  Json get _followed => mapOf(one['followed']);
  bool get _isOther => one['on_day'] != one['today'];
  bool get _mayKeep => one['may_keep'] == true;
  Json? get _held => _versions.where((its) => its['id'] == one['holds']).firstOrNull;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final now = versionThat(one, 'in_force');
    final (draft, waiting) = (versionThat(one, 'draft'), versionThat(one, 'waiting'));
    final coming = waiting ?? draft ?? versionThat(one, 'to_come');
    final shown = _held ?? (now == null && !_isOther && one['is_withheld'] != true ? coming : null);
    final form = ProcedureForm(strings, keep);
    final wants = _wants(strings, form, now, draft, waiting);
    final isAsking = wants?.act?.label == t('askDo');
    final isWriting = wants?.act != null && !isAsking;
    // What comes is told over what holds now, or leads. Where it is neither, it stands among the versions: a draft
    // beside another day, and one that is agreed for later while nothing holds.
    final isTold = now != null || shown?['id'] == coming?['id'] && coming?['standing'] != 'to_come';
    final before = [
      for (final its in _versions)
        if (!isTold || its['id'] != coming?['id']) its,
    ];
    final rest = [
      if (_mayKeep) ...[
        if (waiting == null && draft == null && !isWriting)
          form.write(one, _held ?? _versions.firstOrNull),
        form.change(one),
        if (now != null && now['to'] == null) form.end(one),
      ],
    ];

    Widget lead(Cuts? grip) => _lead(context, shown, coming, grip);

    return Sides([
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (wants != null && Gripping.isFor(context))
            Gripping(above: lead, below: (grip) => _next(context, wants, grip))
          else ...[
            lead(null),
            if (wants != null) _next(context, wants, null),
          ],
        ],
      ),
      if (coming != null && now != null)
        ProcedureChanges(
          coming,
          now,
          open: open,
          says: isAsking || waiting != null && wants?.way == null
              ? const []
              : [
                  t('becauseLine', {'text': isolated('${coming['because']}')}),
                  ?_writer(strings, coming),
                  if (coming['standing'] == 'to_come') ..._signed(strings, coming),
                ],
          acts: [
            if (_mayKeep && draft != null) ...[
              if (!isAsking && waiting == null) _ask(strings, draft),
              form.write(one, null, draft: draft),
            ],
          ],
        ),
      if (before.isNotEmpty)
        Aside(
          WhenItHeld(
            before,
            today: '${one['today']}',
            on: '${one['on_day']}',
            holds: one['holds'],
            shown: shown?['id'],
            see: see,
            open: open,
          ),
        ),
      if (_followed['is_known'] == true) HowFollowed(_followed, rowsOf(now?['steps'])),
      Aside(_keepers(context, shown, rest)),
    ]);
  }

  PageAct _ask(Strings strings, Json draft) => askForYes(
    strings,
    today: one['today'],
    record: listed(strings, [
      isolated('${draft['title']}'),
      keepSay(strings, 'version', {'n': '${draft['version']}'}),
    ]),
    send: (said) => keep.askProcedure(one, draft, said),
  );

  /// The days a version is meant for, who wrote it and who decided on it.
  List<String> _signed(Strings strings, Json its) => [
    if (its['from'] != null)
      keepSay(strings, 'span', {
        'from': dayIn(strings, its['from']),
        'to': its['to'] == null ? keepSay(strings, 'openEnd') : dayIn(strings, its['to']),
      }),
    if (its['written_by'] != null)
      keepSay(strings, 'writtenBy', {'name': isolated('${its['written_by']}')}),
    if (its['decided_by'] != null)
      keepSay(strings, 'decidedBy', {'name': isolated('${its['decided_by']}')}),
  ];

  String? _writer(Strings strings, Json version) => version['drafted_with'] == 'person'
      ? null
      : keepSay(strings, 'draftedWith.${version['drafted_with']}', {
          'name': isolated('${version['drafted_by_name'] ?? keepSay(strings, 'somebody')}'),
        });

  Widget _lead(BuildContext context, Json? shown, Json? coming, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final day = {'day': dayIn(strings, one['on_day'])};
    final isWithheld = one['is_withheld'] == true;
    final held = _held;
    final standing = held != null
        ? t(_isOther ? 'heldOn' : 'holds', {'n': '${held['version']}', ...day})
        : isWithheld
        ? t('withheldTitle', day)
        : _isOther
        ? t('noneHeldOn', day)
        : coming?['standing'] == 'to_come'
        ? t('comesOn', {'n': '${coming!['version']}', 'day': dayIn(strings, coming['from'])})
        : t('noneHolds');
    final isNow = held != null && held['standing'] == 'in_force';

    return Tile(
      title: isolated('${(shown ?? one)['title']}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Text(
              listed(strings, [
                '${saidBy(strings, one['kind_title'])} ${isolated('${one['number']}')}',
                ?saidBy(strings, one['area_title']),
              ]),
              style: context.type.bodyMedium,
            ),
            if (shown == null) ...[
              Text(standing, style: FigureSize.head.words(context)),
              ProseText(t(isWithheld ? 'withheldSays' : 'ruledNothing')),
            ] else
              WhatItSays(shown, followed: _followed, holds: isNow, open: open),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  if (shown != null) Text(standing, style: context.type.labelLarge),
                  if (held != null && _isOther) ProseText(t('heldSays')),
                  if (_followed['is_known'] != true && saidBy(strings, _followed['why']) != null)
                    ProseText(
                      '${t('followedTitle')}: ${saidBy(strings, _followed['why'])}',
                      style: context.type.bodySmall,
                    ),
                  if (_isOther) Act(t('todayAgain'), onPressed: () => see(null)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The yes that is waited for comes first, then the day to look again, then a draft nobody was asked about, then the
  /// steps that are left out.
  _Wants? _wants(Strings strings, ProcedureForm form, Json? now, Json? draft, Json? waiting) {
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    _Wants wants(
      String title,
      String says, {
      String? figure,
      List<String> more = const [],
      PageAct? act,
      List<PageAct> others = const [],
      VoidCallback? way,
      bool isKept = false,
    }) => (
      title: title,
      says: says,
      figure: figure,
      more: more,
      act: act,
      others: others,
      way: way,
      isKept: isKept,
    );
    List<String> why(Json its) => [
      t('becauseLine', {'text': isolated('${its['because']}')}),
      ?_writer(strings, its),
    ];

    if (waiting != null) {
      return wants(
        saidBy(strings, waiting['standing_title']) ?? '',
        t('versionWaits', {'n': '${waiting['version']}'}),
        more: [
          if (now == null || approvals == null) ...why(waiting),
          ..._signed(strings, waiting),
          if (now?['is_due'] == true) t('procedureDue'),
        ],
        way: approvals,
        others: [if (_mayKeep && now == null && draft != null) form.write(one, null, draft: draft)],
      );
    }
    if (now?['is_due'] == true) {
      return wants(
        dayIn(strings, now!['review_on']) ?? t('reviewOn'),
        t('procedureDue'),
        more: draft == null ? const [] : why(draft),
        act: !_mayKeep
            ? null
            : draft == null
            ? form.write(one, now)
            : _ask(strings, draft),
      );
    }
    if (draft != null) {
      return wants(
        t('draftOf', {'n': '${draft['version']}'}),
        t('draftSays'),
        more: why(draft),
        act: _mayKeep ? _ask(strings, draft) : null,
        others: [if (_mayKeep && now == null) form.write(one, null, draft: draft)],
      );
    }
    final kept = rowsOf(_followed['counts']).where((its) => its['key'] == 'as_written').firstOrNull;
    if (_followed['is_known'] != true || kept == null || idOf(_followed['cases']) == 0) return null;
    final isLeft = rowsOf(_followed['otherwise']).isNotEmpty;

    return wants(
      saidBy(strings, kept['title']) ?? '',
      t('ofCases', {'n': '${_followed['cases']}'}),
      figure: '${kept['count']}',
      act: isLeft && _mayKeep ? form.write(one, now, label: t('improve')) : null,
      isKept: !isLeft,
    );
  }

  Widget _next(BuildContext context, _Wants wants, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: wants.act != null || wants.way != null ? Rank.signal : Rank.usual,
      block: wants.isKept ? (hues) => hues.teal : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(wants.title)),
            if (wants.figure case final figure?)
              Wrap(
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: Space.two,
                children: [
                  Text(
                    formatsOf(context).count(int.parse(figure)),
                    style: FigureSize.lead.style(context),
                  ),
                  Text(wants.says, style: context.type.titleMedium),
                ],
              )
            else
              ProseText(wants.says, style: FigureSize.head.words(context)),
            for (final line in wants.more) ProseText(line),
            if (wants.way case final way?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  strings('legal.shared.openApprovals'),
                  kind: ActKind.main,
                  onPressed: way,
                ),
              ),
            if (wants.act != null || wants.others.isNotEmpty)
              ActBar(first: wants.act, others: wants.others),
          ],
        ),
      ),
    );
  }

  /// Who answers for it, who may read it, and what is done to it once a year.
  Widget _keepers(BuildContext context, Json? shown, List<PageAct> rest) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    String rights(Object? its) {
      final all = rowsOf(its).map((one) => namedIn(strings, one['title']));

      return all.isEmpty ? t('needsNothingMore') : listed(strings, all);
    }

    return Tile(
      title: t('whoKeepsIt'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Pairs([
            if (one['owner'] != null) (t('owner'), isolated('${one['owner']}')),
            (t('needsRights'), rights(one['needs'])),
            if (one['needs_then'] is List) (t('needsThen'), rights(one['needs_then'])),
            if (one['process'] != null) (t('process'), isolated('${one['process']}')),
            if (_held?['decided_by'] != null)
              (t('approvedBy'), isolated('${_held!['decided_by']}')),
            if (shown != null && _held != null)
              if (_writer(strings, shown) case final writer?) (t('writtenWith'), writer),
          ]),
          if (rest.isNotEmpty) ActBar(others: rest),
        ],
      ),
    );
  }
}
