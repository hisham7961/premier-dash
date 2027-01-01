/// The way from a name to an account that is read: what do I do now, and how far is it until it reads by itself?
///
/// The whole way is one cable on the black piece, and the step in hand grips into it with its one act. Under them stands
/// what that step needs to know, then the steps that were done, each to be opened again, and folded those that come later.
/// It can be left anywhere, and stands where it stood.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'account_acts.dart';
import 'connect_parts.dart';
import 'reading_parts.dart';
import 'way_there.dart';

class ConnectScreen extends StatefulWidget {
  const ConnectScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ConnectScreen> createState() => _ConnectScreenState();
}

class _ConnectScreenState extends State<ConnectScreen> {
  /// The page the account was tried with, until it is left.
  Json? _seen;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.connect',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.id}'),
          rows: 10,
          panel: true,
          load: () => of.account(widget.id),
          builder: (context, now) => _steps(
            context,
            AccountActs(
              Strings.of(context),
              of,
              now,
              tried: (seen) => setState(() => _seen = seen),
            ),
            companiesOpen(subject),
          ),
        ),
      ];
    },
  );

  Widget _steps(BuildContext context, AccountActs acts, List<Json> companies) {
    final strings = Strings.of(context);
    final connector = acts.connector;
    final steps = rowsOf(acts.life['steps']);
    List<Json> those(String state) => [
      for (final one in steps)
        if (one['state'] == state) one,
    ];
    // Without its connector nothing can be done with it, and nothing is said of what would be.
    final now = connector == null ? null : those('now').firstOrNull;
    final waits = connector == null ? const <Json>[] : those('waits');
    final hand = now ?? waits.firstOrNull;
    Widget lead(Cuts? grip) => _lead(context, acts, steps, hand, grip);

    // The steps belong to the cable over them and stand under it where there is room for two.
    return Sides([
      if (now != null && Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => _now(context, now, acts, companies, grip))
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), if (now != null) _now(context, now, acts, companies, null)],
        ),
      // The page it was tried with stays to be looked at and confirmed after the step was done.
      if (_seen case final seen?)
        Aside(
          key: ValueKey('seen${seen['change']}'),
          SeenPage(mapOf(seen['page']), answer: _isRight(strings, acts, seen)),
        ),
      if (now?['key'] == 'right')
        Aside(Tile(title: centerSay(strings, 'provider.asksTitle'), child: WhatItAsks(connector!))),
      if (now?['key'] == 'whose')
        if ([
              for (final one in rowsOf(acts.account['sources']))
                if (one['id'] != _nobodys(acts)?['id']) one,
            ]
            case final others when others.isNotEmpty || _nobodys(acts) == null)
          Aside(SourcesFound(others, of: acts.of, companies: companies)),
      if (now?['key'] == 'chosen')
        for (final source in acts.given)
          Aside(
            key: ValueKey('streams${source['id']}'),
            StreamsOf(source, of: acts.of, isOnTheWay: true),
          ),
      for (final one in waits) Aside(_waits(context, one)),
      if (connector != null)
        _way(context, acts, connector, done: those('done'), later: those('later')),
    ]);
  }

  Widget _lead(BuildContext context, AccountActs acts, List<Json> steps, Json? hand, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final connector = acts.connector;
    final open = hand == null ? _account() : null;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated('${acts.account['name']}'),
      about: connector == null ? null : namedOf(strings, connector),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (connector == null)
              ProseText(
                centerSay(strings, 'phone.noConnector'),
                style: FigureSize.head.words(context),
              )
            else if (steps.isNotEmpty) ...[
              if (hand == null)
                Text(centerSay(strings, 'steps.onDone'), style: FigureSize.head.words(context))
              else
                // Set large already: it grows a little, and stays one line.
                MediaQuery.withClampedTextScaling(
                  maxScaleFactor: 1.2,
                  child: Text(
                    centerSay(strings, 'phone.stepOf', {
                      'n': isolated(formats.count(steps.indexOf(hand) + 1)),
                      'all': isolated(formats.count(steps.length)),
                    }),
                    style: FigureSize.high.words(context),
                  ),
                ),
              WayThere(steps, hand: hand, grip: grip),
            ],
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  centerSay(strings, 'steps.openAccount'),
                  kind: ActKind.main,
                  onPressed: open,
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// The step in hand: what it does, and the one press that does it.
  Widget _now(BuildContext context, Json one, AccountActs acts, List<Json> companies, Cuts? grip) {
    final strings = Strings.of(context);
    final connector = acts.connector!;
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'steps.$key', args);
    final reach = [
      for (final secret in rowsOf(acts.account['secrets'])) ...listOf(secret['scopes']),
    ];
    final consents = acts.hasConsent && (_isWhole(acts.account) || !_isTyped(connector));
    final whose = one['key'] == 'whose' ? _nobodys(acts) : null;

    final (String? says, PageAct? act, String? follows) = switch (one['key']) {
      'described' => (null, acts.describe(t('save')), null),
      'right' when consents => (
        centerSay(strings, 'phone.consent', {'provider': namedOf(strings, connector)}),
        null,
        null,
      ),
      'right' => (null, acts.give(t('right')), t('rightOnce')),
      'looked' => (null, acts.look(t('look')), t('looking')),
      'whose' => (
        reach.isNotEmpty
            ? '${t('reach')}: ${isolated(reach.join(', '))}'
            : mapOf(connector['connect'])['reach_can_be_told'] == true
            ? null
            : t('reachNot'),
        null,
        null,
      ),
      'tried' => (null, acts.test, null),
      'on' => (null, acts.activate, null),
      'server' => (t('serverWaits'), null, null),
      _ => (null, null, null),
    };
    final servers = _servers(one);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(told(strings, one['title']))),
            ProseText(told(strings, one['says'])),
            if (says != null) ProseText(says),
            if (act != null)
              ActBar(first: act)
            else if (whose != null)
              SourceEntry(whose, of: acts.of, companies: companies, isTheStep: true)
            else if (servers != null)
              Act(t('servers'), kind: ActKind.main, isWide: true, onPressed: servers),
            if (follows != null) ProseText(follows, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// Where a server is approved, for the step that asks for it.
  VoidCallback? _servers(Json one) => one['key'] == 'server'
      ? enterpriseLink(
          context,
          '/enterprise/integrations/hosts',
          auth: widget.auth,
          filters: widget.filters,
        )
      : null;

  /// A step that is in the hands of somebody else.
  Widget _waits(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key) => centerSay(strings, 'steps.$key');
    final servers = _servers(one);

    return Tile(
      title: told(strings, one['title']),
      beside: NewsMark(t('waits'), news: News.watch, sign: Signs.clock),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(
            [told(strings, one['says']), if (one['key'] == 'server') t('serverWaits')].join(' '),
          ),
          if (servers != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('servers'), onPressed: servers),
            ),
        ],
      ),
    );
  }

  /// What was done stands with what it proves and can be opened again; what comes later is one line that opens.
  Widget _way(
    BuildContext context,
    AccountActs acts,
    Json connector, {
    required List<Json> done,
    required List<Json> later,
  }) {
    final strings = Strings.of(context);
    String t(String key) => centerSay(strings, 'steps.$key');

    return RowPanel(
      title: t('list'),
      foot: ProseText(t('leave'), style: context.type.bodySmall),
      children: [
        for (final one in done)
          EntryRow(
            lead: SignMark(Signs.check),
            name: told(strings, one['title']),
            about: told(strings, one['says']),
            figure: switch (_again(strings, acts, connector, one)) {
              final again? => ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: Space.eight * 2),
                child: TextButtonTheme(
                  data: TextButtonThemeData(
                    style: TextButton.styleFrom(
                      padding: const EdgeInsetsDirectional.only(start: Space.two),
                      alignment: AlignmentDirectional.centerEnd,
                    ),
                  ),
                  child: IntrinsicWidth(child: ActBar(others: [again], firm: false)),
                ),
              ),
              _ => null,
            },
          ),
        if (later.isNotEmpty)
          FoldRow(
            name: t('later'),
            about: [for (final one in later) told(strings, one['title'])]
                .join(strings.isArabic ? '، ' : ', '),
            isAboutKept: false,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                for (final one in later)
                  EntryRow(name: told(strings, one['title']), about: told(strings, one['says'])),
              ],
            ),
          ),
      ],
    );
  }

  /// One that was done can be opened again and corrected. Whose a source is and what is read of it are changed where
  /// the account stands.
  PageAct? _again(Strings strings, AccountActs acts, Json connector, Json one) {
    final again = centerSay(strings, 'account.act.change');

    return switch (one['key']) {
      'described' => acts.describe(again),
      'right' when _isTyped(connector) => acts.give(again),
      'looked' => acts.look(centerSay(strings, 'steps.lookAgain')),
      'tried' => acts.test,
      'whose' || 'chosen' => PageAct.taking(again, (_) async => _account()?.call()),
      _ => null,
    };
  }

  VoidCallback? _account() => enterpriseLink(
    context,
    '/enterprise/integrations/accounts/${widget.id}',
    auth: widget.auth,
    filters: widget.filters,
  );

  /// The first source that belongs to no company yet: the step is about it, and the others stand under it.
  static Json? _nobodys(AccountActs acts) =>
      rowsOf(acts.account['sources'])
          .where((its) => its['company'] == null && listOf(its['may']).contains('give'))
          .firstOrNull;

  static bool _isTyped(Json connector) => rowsOf(mapOf(connector['connect'])['secrets']).isNotEmpty;

  static bool _isWhole(Json account) =>
      rowsOf(account['secrets'])
          .every((one) => one['is_optional'] == true || one['is_there'] == true);

  /// The two answers to the page that came, where the rows stand, until one of them is given.
  Widget? _isRight(Strings strings, AccountActs acts, Json seen) {
    if (seen['is_confirmed'] == true || idOf(mapOf(seen['page'])['taken']) == 0) return null;
    PageAct confirm(String key, {required bool isTrial}) => sureAct(
      centerSay(strings, 'steps.$key'),
      about: seen['change'],
      send: () async {
        await acts.of.prove(acts.account, seen['change'], isTrial: isTrial);
        if (mounted) setState(() => _seen = {...seen, 'is_confirmed': true});
      },
      done: centerSay(strings, 'steps.provenDone'),
    );

    return ActBar(
      first: confirm('rightPage', isTrial: false),
      others: [confirm('trialPage', isTrial: true)],
    );
  }
}
