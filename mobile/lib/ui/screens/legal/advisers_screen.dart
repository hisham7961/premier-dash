/// People from outside the business: who is at work for the entity being read, or for every one the
/// reader may open, how long that is still so and what each of them waits for from us; and everybody
/// who was ever invited, by the step their account stands on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show timeLeft;
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'adviser_screen.dart';
import 'approvals_screen.dart';
import 'area_pieces.dart';
import 'each_company.dart';
import 'engagement_screen.dart';
import 'form_asks.dart' show today;
import 'holds_along.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedList, bothOf;

class AdvisersScreen extends StatelessWidget {
  const AdvisersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.advisors,
    title: Strings.of(context)('legal.modules.advisors'),
    auth: auth,
    filters: filters,
    entity: true,
    several: true,
    hasSides: true,
    follows: const {ViewPart.form},
    regions: (context, subject) {
      final desk = deskOf(subject, auth, filters);
      final engagements = engagementsOf(desk).list;

      return [
        AsyncSection<(Json, Json)>(
          load: () => bothOf(engagements(subject.view), AdvisersRepository(auth.api).list()),
          rows: 5,
          panel: true,
          builder: (context, read) => _People(
            desk: desk,
            engagements: read.$1,
            page: (page) => engagements({...subject.view, 'page': page}),
            advisers: read.$2,
          ),
        ),
      ];
    },
  );
}

class _People extends StatelessWidget {
  const _People({
    required this.desk,
    required this.engagements,
    required this.page,
    required this.advisers,
  });

  final Desk desk;
  final Json engagements;

  /// A further page of them, where they are of several companies. One company's come all at once.
  final Future<Json> Function(int page) page;
  final Json advisers;

  Json get _meta => mapOf(engagements['meta']);

  /// What is about one company opens under it.
  Future<void> _openUnder(BuildContext context, Json row, Widget Function(Desk desk) page) async {
    await desk.openUnder(context, row, page, title: Strings.of(context)('legal.modules.advisors'));
    if (context.mounted) await SectionedPage.refresh(context);
  }

  Future<void> _openIt(BuildContext context, Json row) =>
      _openUnder(context, row, (desk) => EngagementScreen(desk: desk, id: idOf(row['id'])));

  static int _waits(Json row, String what) => (mapOf(row['waiting'])[what] as num?)?.toInt() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.adviser.$key');

    final rows = rowsOf(engagements['data']);
    // The one that ends first leads, and one that has not begun stands after those that have.
    final now =
        [
          for (final row in rows)
            if (const {'standing', 'not_begun'}.contains(row['state'])) row,
        ]..sort(
          (a, b) => '${a['state'] == 'standing' ? 0 : 1}${a['until']}'.compareTo(
            '${b['state'] == 'standing' ? 0 : 1}${b['until']}',
          ),
        );
    final over = [
      for (final row in rows)
        if (!const {'standing', 'not_begun'}.contains(row['state'])) row,
    ];
    final asked = rowsOf(_meta['waiting']);
    final wants = [
      for (final row in now)
        if (_waits(row, 'requests') > 0) row,
    ];
    // Of several companies they come a page at a time, and then the list beneath holds them all.
    final isAll = !desk.every || ((_meta['last_page'] as num?)?.toInt() ?? 1) <= 1;
    final isMine = wants.isEmpty && asked.any((row) => row['may_decide'] == true);

    return Sides([
      ...gripped(
        context,
        above: (grip) => _atWork(context, isAll ? now : now.take(6).toList(), grip),
        below: wants.isNotEmpty
            ? (grip) => _wanted(context, wants, grip)
            : asked.isNotEmpty
            ? (grip) => _asked(context, asked, grip, isMine: isMine)
            : null,
      ),
      if (wants.isNotEmpty && asked.isNotEmpty) _asked(context, asked, null, isMine: false),
      if (desk.every)
        EachCompany(
          _meta,
          desk: desk,
          rank: Rank.usual,
          figures: [
            (label: t('engagedNow'), count: (counts) => counts['running'], tone: null),
            (
              label: t('waitsForApproval'),
              count: (counts) => counts['asked_for'],
              tone: Urgency.warning,
            ),
          ],
        ),
      if (!isAll)
        PagedList(
          title: t('tabs.engagements'),
          first: engagements,
          page: page,
          row: (row) => _engagement(context, row),
          none: t('nobodyEngaged'),
        )
      else if (over.isNotEmpty)
        Tile(
          padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
          child: FoldRow(
            name: strings.plural('legal.adviser.overCount', over.length),
            about: t('overSays'),
            within: (context) => HoldsAlong([
              for (final row in over) _hold(context, row),
            ], today: DateTime.parse(today())),
          ),
        ),
      Aside(_Everybody(desk: desk, advisers: advisers)),
    ]);
  }

  /// Everybody at work here on one measure of days, the one that ends first with what is left of it.
  Widget _atWork(BuildContext context, List<Json> now, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.adviser.engagedNow'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.orchid,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                if (now.isEmpty) ...[
                  ProseText(
                    strings('legal.adviser.lead.nobody'),
                    style: FigureSize.high.words(context),
                  ),
                  if (!desk.every)
                    ProseText(
                      strings('legal.adviser.nobodyEngaged'),
                      style: context.type.bodyMedium,
                    ),
                ] else
                  HoldsAlong(
                    [for (final row in now) _hold(context, row)],
                    today: DateTime.parse(today()),
                    leads: now.first['state'] == 'standing' ? strings('legal.adviser.left') : null,
                  ),
                AboveGrip(
                  grip,
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: ActRow([
                      RecordAct.asking(
                        strings('legal.adviser.engage.title'),
                        () => engageSheet(context, desk, rowsOf(advisers['data']), _meta),
                      ),
                    ], done: (_) => SectionedPage.refresh(context)),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// One engagement as a lane: in what, until when, and what the adviser still owes us.
  Hold _hold(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final state = row['state'];
    final isOver = const {'ended', 'revoked'}.contains(state);
    final reviews = _waits(row, 'reviews');
    final until = Hold.day(row['until']);
    final now = DateTime.parse(today());

    return Hold(
      isolated('${mapOf(row['adviser'])['name'] ?? ''}'),
      from: Hold.day(row['from']),
      until: isOver ? Hold.day(row['ended_at']) ?? until : until,
      how: isOver
          ? Holding.over
          : state == 'not_begun'
          ? Holding.ahead
          : Holding.stands,
      says: isOver || state == 'not_begun' || until == null
          ? nameOf(strings, row['state_label'])
          : state == 'standing' && until.isAfter(now)
          ? strings.plural('legal.adviser.days', until.difference(now).inDays)
          : timeLeft(strings, until.difference(now).inDays).text,
      about: together(strings, [
        nameOf(strings, row['discipline_label']),
        if (state != 'revoked' || row['ended_at'] == null)
          isOver
              ? formats.range('${row['from'] ?? ''}', '${row['ended_at'] ?? row['until'] ?? ''}')
              : state == 'not_begun'
              ? strings('legal.adviser.startsOn', {
                  'date': isolated(formats.date('${row['from'] ?? ''}')),
                })
              : strings('legal.adviser.untilWhen', {
                  'date': isolated(formats.date('${row['until'] ?? ''}')),
                }),
        desk.whose(strings, row),
        if (reviews > 0) strings.plural('legal.adviser.waitsForThem', reviews),
        if (state == 'revoked' && row['ended_at'] != null)
          strings('legal.adviser.endedBy', {
            'who': row['ended_by'] == null
                ? strings('legal.frame.byItself')
                : named(row['ended_by']),
            'at': isolated(formats.date('${row['ended_at']}')),
          }),
      ]),
      note: '${(isOver ? row['ended_because'] : null) ?? row['purpose'] ?? ''}',
      onOpen: () => _openIt(context, row),
    );
  }

  /// What advisers asked us for and nobody has answered yet, by the one who asked.
  Widget _wanted(BuildContext context, List<Json> wants, Cuts? grip) {
    final strings = Strings.of(context);
    final all = wants.fold(0, (sum, row) => sum + _waits(row, 'requests'));

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                strings.plural('legal.adviser.waitsForUs', all),
                style: FigureSize.head.words(context),
              ),
            ),
            for (final row in wants)
              EntryRow(
                name: isolated('${mapOf(row['adviser'])['name'] ?? ''}'),
                about: together(strings, [
                  nameOf(strings, row['discipline_label']),
                  desk.whose(strings, row),
                ]),
                figureText: wants.length > 1
                    ? formatsOf(context).count(_waits(row, 'requests'))
                    : null,
                goesOn: true,
                onTap: () => _openIt(context, row),
              ),
          ],
        ),
      ),
    );
  }

  /// Engagements somebody asked for and a second person has still to agree to.
  Widget _asked(BuildContext context, List<Json> asked, Cuts? grip, {required bool isMine}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final fields = mapOf(_meta['choices'])['disciplines'];

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isMine ? null : (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('legal.adviser.waitsForApproval'),
                about: strings('legal.adviser.waitsForApprovalBody'),
              ),
            ),
            for (final row in asked)
              EntryRow(
                name: isolated('${row['adviser'] ?? ''}'),
                about: together(strings, [
                  fieldAndDays(
                    context,
                    row,
                    field: namesAmong(strings, fields, [row['discipline']]).firstOrNull,
                  ),
                  desk.whose(strings, row),
                ]),
                beneath: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    NameText('${row['purpose'] ?? ''}', style: context.type.bodyMedium),
                    ProseText(
                      strings('legal.adviser.askedBy', {
                        'who': named(row['asked_by']),
                        'date': isolated(formats.date('${row['asked_at'] ?? ''}')),
                      }),
                      style: context.type.bodySmall,
                    ),
                  ],
                ),
                goesOn: true,
                onTap: () => _openUnder(
                  context,
                  row,
                  (desk) => ApprovalsScreen(
                    auth: desk.auth,
                    filters: desk.filters,
                    request: (row['approval_id'] as num?)?.toInt(),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// One adviser at work, in the list of several companies that goes on.
  Widget _engagement(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final requests = _waits(row, 'requests');

    return EntryRow(
      name: isolated('${mapOf(row['adviser'])['name'] ?? ''}'),
      about: together(strings, [
        desk.whose(strings, row),
        fieldAndDays(context, row),
        if (_waits(row, 'reviews') case final reviews when reviews > 0)
          strings.plural('legal.adviser.waitsForThem', reviews),
      ]),
      under: '${row['purpose'] ?? ''}',
      state: requests > 0
          ? NewsMark(strings.plural('legal.adviser.waitsForUs', requests), news: News.watch)
          : row['state'] == 'standing'
          ? null
          : NewsMark(nameOf(strings, row['state_label']) ?? ''),
      goesOn: true,
      onTap: () => _openIt(context, row),
    );
  }
}

/// Everybody who was ever invited, by the step their account stands on: what all of a step share is
/// said once over them, and one dot for each says how many stand where.
class _Everybody extends StatelessWidget {
  const _Everybody({required this.desk, required this.advisers});

  final Desk desk;
  final Json advisers;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.adviser.$key');
    final people = rowsOf(advisers['data']);

    final steps = <({String name, HueStep Function(Spectrum hues) hue, List<Json> who})>[
      (name: t('signs.confirmed'), hue: (hues) => hues.teal, who: []),
      // Whether a signature can be asked of them. Of an account nobody has opened, nothing is said.
      (name: t('vouch.missing'), hue: (hues) => hues.amber, who: []),
      (name: t('signs.invited'), hue: (hues) => hues.sky, who: []),
      (name: t('blocked'), hue: (hues) => hues.mute, who: []),
    ];
    for (final one in people) {
      final at = one['active'] != true
          ? 3
          : !hasOpened(one)
          ? 2
          : one['vouched'] == true
          ? 0
          : 1;
      steps[at].who.add(one);
    }
    final taken = steps.where((step) => step.who.isNotEmpty).toList();

    Future<void> invite() async {
      final made = await inviteAdviser(context, desk.auth, mapOf(advisers['meta']));
      if (made != null && context.mounted) await SectionedPage.refresh(context);
    }

    return RowPanel(
      title: t('everybody'),
      about: t('everybodyNote'),
      foot: Align(
        alignment: AlignmentDirectional.centerStart,
        // Before the first of them there is nobody who could be engaged: that act comes first then.
        child: Act(
          t('invite.title'),
          kind: people.isEmpty ? ActKind.main : ActKind.usual,
          sign: Signs.add,
          onPressed: invite,
        ),
      ),
      children: [
        if (people.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ProseText(t('none'), style: context.type.bodyMedium),
          ),
        if (people.length > 1)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: CountDots([
              for (final step in taken) (step.name, step.who.length, step.hue),
            ], says: t('everybody')),
          ),
        for (final step in taken) ...[
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Row(
              spacing: Space.two,
              children: [
                HueMark(step.hue),
                Expanded(child: Text(step.name, style: context.type.labelLarge)),
                Text(
                  isolated(formats.count(step.who.length)),
                  style: context.type.labelLarge?.copyWith(color: context.shades.text2),
                ),
              ],
            ),
          ),
          for (final one in step.who) _person(context, one),
        ],
      ],
    );
  }

  Widget _person(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final engaged = rowsOf(one['engagements']).where((row) => row['state'] == 'standing').length;
    // The link that ran out is news; that one was sent is what the head of the row's step says.
    final invitation = one['active'] == true ? mapOrNull(one['invitation']) : null;
    final isStale = invitationSignals['${invitation?['state']}'] == Signal.warning;

    return EntryRow(
      lead: Initial('${one['name'] ?? ''}', hue: (hues) => hues.orchid),
      name: isolated('${one['name'] ?? ''}'),
      about: together(strings, [
        nameOf(strings, one['role']),
        engaged == 0
            ? amidLine(strings('legal.adviser.notEngaged'))
            : strings.plural('legal.adviser.engagements', engaged),
      ]),
      state: isStale
          ? NewsMark(nameOf(strings, invitation!['state_label']) ?? '', news: News.watch)
          : null,
      goesOn: true,
      onTap: () async {
        await openPage<void>(
          context,
          AdviserScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
        );
        if (context.mounted) await SectionedPage.refresh(context);
      },
    );
  }
}
