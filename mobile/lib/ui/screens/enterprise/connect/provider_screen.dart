/// One provider: what would it tell me, and can I connect it?
///
/// What it tells leads, each kind of data as far back as it goes, up to today. The beginning of the way grips into it: one
/// press asks for the name and opens the account. Then what it asks of whoever connects it, and what it does not tell.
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
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';
import 'how_far_back.dart';
import 'sockets.dart';

class ProviderScreen extends StatelessWidget {
  const ProviderScreen(this.provider, {super.key, required this.auth, required this.filters});

  final String provider;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.provider',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$provider'),
          rows: 8,
          panel: true,
          load: () async {
            final connector = await of.connector(provider);

            return {
              'connector': connector,
              'accounts': [
                for (final one in rowsOf((await of.accounts())['data']))
                  if (mapOf(one['provider'])['key'] == provider) one,
              ],
            };
          },
          builder: (context, now) => _told(
            context,
            of,
            mapOf(now['connector']),
            rowsOf(now['accounts']),
            inLanguage(
                  Strings.of(context),
                  subject.companies.single['name'],
                  subject.companies.single['name_ar'],
                ) ??
                '',
          ),
        ),
      ];
    },
  );

  Widget _told(
    BuildContext context,
    ConnectRepository of,
    Json one,
    List<Json> accounts,
    String company,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'provider.$key', args);
    final connect = mapOf(one['connect']);
    final gaps = strings.isArabic && listOf(connect['gaps_ar']).isNotEmpty
        ? listOf(connect['gaps_ar'])
        : listOf(connect['gaps']);
    final canBe = one['can_be_connected'] == true;
    final byFile = rowsOf(one['by_file_named']);
    // What was begun and waits for its next step comes before another account of the same provider.
    final begun = [
      for (final its in accounts)
        if (isBegun(its) && listOf(its['may']).isNotEmpty) its,
    ];
    final others = accounts.where((its) => !begun.contains(its) || !canBe).toList();
    Widget lead(Cuts? grip) => _lead(context, one, canBe, grip);
    Widget? below(BuildContext context, Cuts? grip) => canBe
        ? _begin(context, of, one, begun, company, grip)
        : byFile.isNotEmpty
        ? _byFile(context, byFile, grip)
        : null;

    return Sides.led([
      if (Gripping.isFor(context) && (canBe || byFile.isNotEmpty))
        Gripping(above: lead, below: (grip) => below(context, grip)!)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), ?below(context, null)],
        ),
      if (others.isNotEmpty)
        RowPanel(
          title: t('have'),
          children: [
            for (final its in others)
              EntryRow(
                name: isolated('${its['name']}'),
                about: its['state'] == 'active' && its['stands'] != null
                    ? told(strings, its['stands'])
                    : wordOf(strings, its, 'state_label'),
                goesOn: true,
                onTap: _link(context, '/enterprise/integrations/accounts/${its['id']}'),
              ),
          ],
        ),
      if (canBe)
        Tile(
          title: t('asksTitle'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.five,
            children: [
              WhatItAsks(one, withNeeds: true),
              ProseText(switch (inLanguage(
                strings,
                mapOf(one['costs'])['en'],
                mapOf(one['costs'])['ar'],
              )) {
                final costs? => '${centerSay(strings, 'catalogue.cost')}: $costs',
                null => centerSay(strings, 'catalogue.noCost'),
              }),
            ],
          ),
        ),
      if (canBe && gaps.isNotEmpty)
        Tile(
          title: t('gaps'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              for (final gap in gaps)
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.three,
                  children: [
                    const Padding(
                      padding: EdgeInsets.only(top: Space.one + 2),
                      child: SocketMark(Socket.not),
                    ),
                    Expanded(child: ProseText('$gap')),
                  ],
                ),
            ],
          ),
        ),
      if (canBe && byFile.isNotEmpty) _byFile(context, byFile, null, isStep: false),
    ]);
  }

  VoidCallback? _link(BuildContext context, String to) =>
      enterpriseLink(context, to, auth: auth, filters: filters);

  Widget _lead(BuildContext context, Json one, bool canBe, Cuts? grip) {
    final strings = Strings.of(context);
    final state = wordOf(strings, one, 'state_label');
    final proven = centerSay(strings, 'catalogue.proven');

    return Tile(
      rank: Rank.lead,
      title: namedOf(strings, one),
      about: centerSay(strings, 'catalogue.areas.${one['area']}'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (canBe)
              HowFarBack([
                for (final set in rowsOf(one['datasets']))
                  (
                    name: namedOf(strings, set),
                    days: set['days_back'] == null ? null : idOf(set['days_back']),
                    comes: centerSay(strings, 'provider.newBy.${set['new_by']}'),
                  ),
              ])
            else ...[
              ProseText(
                centerSay(strings, 'catalogue.cannot'),
                style: FigureSize.head.words(context),
              ),
              if (wordOf(strings, one, 'why') case final why?) ProseText(why),
            ],
            if (state != null)
              AboveGrip(
                grip,
                child: Text(
                  canBe ? '$proven: ${amidLine(state)}' : state,
                  style: context.type.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// The first step, for whoever may take it: whose the account will be, and what the press does.
  Widget _begin(
    BuildContext context,
    ConnectRepository of,
    Json one,
    List<Json> waiting,
    String company,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    String t(String key) => centerSay(strings, 'provider.$key');
    final mayConnect = auth.user?.can('enterprise.connect') ?? false;
    Json? begun;

    return Tile(
      rank: mayConnect || waiting.isNotEmpty ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                waiting.isEmpty ? t('beginTitle') : centerSay(strings, 'phone.begun'),
              ),
            ),
            for (final its in waiting)
              EntryRow(
                name: isolated('${its['name']}'),
                about: wordOf(strings, its, 'state_label'),
                goesOn: true,
                onTap: _link(context, '/enterprise/integrations/accounts/${its['id']}/connect'),
              ),
            if (!mayConnect)
              ProseText(t('mayNot'))
            else ...[
              if (waiting.isEmpty) ProseText('${t('whose')}: ${isolated(company)}'),
              ActBar(
                firm: waiting.isEmpty,
                first: askAct(
                  waiting.isEmpty ? t('begin') : centerSay(strings, 'phone.beginAnother'),
                  title: t('beginTitle'),
                  action: t('begin'),
                  record: namedOf(strings, one),
                  body: '${t('whose')}: ${isolated(company)}\n${t('whoseHint')}',
                  follows: t('beginSays'),
                  asks: () async =>
                      (_) => [
                        FormAsk.words('name', t('name'), hint: t('nameHint'), required: true),
                        ...settingAsks(strings, one),
                      ],
                  send: (answers) async =>
                      begun = await of.begin('${one['key']}', '${answers['name']}'.trim(), {
                        for (final MapEntry(:key, :value) in settingsIn(one, answers).entries)
                          if (value != '') key: value,
                      }),
                  done: t('begun'),
                  after: () => _link(
                    context,
                    '/enterprise/integrations/accounts/${begun?['id']}/connect',
                  )?.call(),
                ),
              ),
              if (waiting.isEmpty) ProseText(t('beginSays'), style: context.type.bodySmall),
            ],
          ],
        ),
      ),
    );
  }

  /// What a file brings: the way there is where nothing can be connected, and one more where it can.
  Widget _byFile(BuildContext context, List<Json> sets, Cuts? grip, {bool isStep = true}) {
    final strings = Strings.of(context);
    final open = _link(context, '/enterprise/integrations/files');

    return Tile(
      rank: isStep && open != null ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(centerSay(strings, 'catalogue.byFile'))),
            ProseText(formatsOf(context).list([for (final set in sets) namedOf(strings, set)])),
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  centerSay(strings, 'catalogue.file'),
                  kind: isStep ? ActKind.main : ActKind.usual,
                  onPressed: open,
                ),
              ),
          ],
        ),
      ),
    );
  }
}
