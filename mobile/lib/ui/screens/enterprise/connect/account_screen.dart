/// One account of a provider: what still passes through it and the one next step, then what is read of it over the days. Its
/// readings, the rows that were not taken in, its right with its limits and what was changed each have a page of their own.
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
import 'right_of_account.dart';
import 'storage_of_account.dart';
import 'way_there.dart';
import 'what_passes.dart';
import 'words_nobody_knows.dart';

class AccountScreen extends StatefulWidget {
  const AccountScreen(this.id, {super.key, required this.auth, required this.filters, this.part});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  /// The part of it this page is of. Without one it is the whole account, with what is read of it.
  final String? part;

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  static const _parts = ['reading', 'runs', 'refused', 'right', 'changes'];

  /// What leads on where it stands, by the step the server names.
  static const _leads = {
    'renew_the_right': ['renew', 'rotate'],
    'widen_the_right': ['allow_rights', 'rotate', 'renew'],
    'resume': ['resume'],
    'set_budget': ['set_budget'],
    'look_into_the_account': ['find_sources'],
  };
  static const _partOf = {'look_at_the_run': 'runs', 'look_at_what_was_refused': 'refused'};

  /// These stand with the right, and the last two only at the way there.
  static const _onItsPart = {
    'renew',
    'rotate',
    'take_back_secret',
    'allow_rights',
    'set_budget',
    'move_version',
    'back_version',
  };
  static const _onTheWay = {'activate', 'test', 'find_sources'};

  late final String _part = _parts.contains(widget.part) ? widget.part! : _parts.first;
  Json? _seen;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.account',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: _part == _parts.first || _part == 'runs',
    title: _part == _parts.first ? null : centerSay(Strings.of(context), 'account.parts.$_part'),
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.id}'),
          rows: 10,
          panel: true,
          load: () => of.account(widget.id),
          builder: (context, now) => _told(
            context,
            AccountActs(
              Strings.of(context),
              of,
              now,
              tried: (seen) => setState(() => _seen = seen),
            ),
            mapOf(now['health']),
            companiesOpen(subject),
            (part, grip) => StorageOfAccount(
              desk: subject.desk,
              account: widget.id,
              life: mapOf(now['life']),
              part: part,
              grip: grip,
            ),
          ),
        ),
      ];
    },
  );

  VoidCallback? _open(String to) =>
      enterpriseLink(context, to, auth: widget.auth, filters: widget.filters);

  /// A part of it has a page of its own. What was done there is seen here on the way back.
  Future<void> _openPart(BuildContext context, String part) async {
    await openPage<void>(
      context,
      AccountScreen(widget.id, auth: widget.auth, filters: widget.filters, part: part),
    );
    if (context.mounted) await SectionedPage.refresh(context);
  }

  Widget _told(
    BuildContext context,
    AccountActs its,
    Json health,
    List<Json> companies,
    StorageOfAccount Function(StorageShown part, Cuts? grip) storages,
  ) {
    final strings = Strings.of(context);
    final name = isolated('${its.account['name']}');
    final about = {'account': '${widget.id}'};

    return switch (_part) {
      'runs' => RunsOf(about, of: its.of, whose: name),
      'refused' => _refused(context, its, health, about),
      'right' => RightOfAccount(its, health: health),
      'changes' => _changes(context, its.account),
      _ => _whole(context, strings, its, health, companies, storages),
    };
  }

  Widget _whole(
    BuildContext context,
    Strings strings,
    AccountActs its,
    Json health,
    List<Json> companies,
    StorageOfAccount Function(StorageShown part, Cuts? grip) storages,
  ) {
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'account.$key', args);
    final account = its.account;
    final isBeginning = isBegun(account);
    final others = [
      for (final one in rowsOf(account['sources']))
        if (one['state'] != 'given') one,
    ];
    final hasStorages = rowsOf(its.life['storages']).isNotEmpty;
    final keepsIt = widget.auth.user?.can('enterprise.connect') ?? false;
    Widget lead(Cuts? grip) => _lead(context, its, health, grip);
    Widget beside(Cuts? grip) => _beside(context, its, health, storages, grip);

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: lead, below: beside)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), beside(null)],
        ),
      if (_seen case final seen?) SeenPage(mapOf(seen['page'])),
      if (hasStorages)
        storages(_asksStorage(its, health) ? StorageShown.others : StorageShown.all, null),
      if (_isByHand(account))
        SourcesFound(
          rowsOf(account['sources']),
          of: its.of,
          companies: companies,
          about: t('byHand'),
        )
      else ...[
        for (final source in its.given)
          StreamsOf(
            source,
            of: its.of,
            companies: companies,
            saidAbove: its.given.length > 1 || health['why'] == null
                ? null
                : told(strings, health['why']),
            isOfOne: {for (final one in its.given) mapOf(one['company'])['id']}.length == 1,
          ),
        if (others.isNotEmpty || its.given.isEmpty)
          SourcesFound(
            others,
            of: its.of,
            companies: companies,
            title: its.given.isEmpty ? null : t('besides'),
          ),
      ],
      // What a source says that nobody described is told to whoever keeps the connection.
      if (!isBeginning && keepsIt) WordsNobodyKnows(account, of: its.of),
      _more(context, its, health),
    ]);
  }

  bool _isByHand(Json account) => account['origin'] == 'file';

  bool _asksStorage(AccountActs its, Json health) =>
      codeOf(health['next']) == 'decide_storage' &&
      rowsOf(its.life['storages']).any((one) => one['state'] == 'asked');

  PageAct? _step(AccountActs its, Json health) {
    final acts = its.all;
    return (_leads[codeOf(health['next'])] ?? const [])
        .map((one) => acts[one])
        .nonNulls
        .firstOrNull;
  }

  /// The step that waits is the right itself, and its act stands there.
  bool _renewsNext(AccountActs its, Json health) =>
      _step(its, health) != null &&
      const {'renew_the_right', 'widen_the_right'}.contains(codeOf(health['next']));

  /// Nothing waits, and when it was last read whole leads the piece beside.
  bool _isQuiet(AccountActs its, Json health) =>
      !its.isOver &&
      health['next'] == null &&
      mapOf(health['evidence'])['whole_at'] != null &&
      // One that is given a rest, or that failed since, is not calm, whatever it read before.
      mapOf(health['evidence'])['resting_until'] == null &&
      mapOf(health['evidence'])['failing_since'] == null;

  Widget _lead(BuildContext context, AccountActs its, Json health, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'account.$key');
    final account = its.account;
    final isBeginning = isBegun(account);
    final state = told(strings, health['state']);
    final why = health['why'] != null
        ? told(strings, health['why'])
        : wordOf(strings, account, 'state_why');
    final evidence = mapOf(health['evidence']);
    String? at(String key) => evidence[key] == null
        ? null
        // The day keeps its month beside it where the corner leaves a short line.
        : isolated(formats.dateTime('${evidence[key]}').replaceFirst(' ', '\u00A0'));
    final never = isBeginning ? null : t('never');
    final step = _step(its, health);
    final acts = [
      for (final MapEntry(:key, :value) in its.all.entries)
        if (!_onItsPart.contains(key) &&
            value.label != step?.label &&
            !(isBeginning && _onTheWay.contains(key)))
          value,
    ];
    final steps = rowsOf(its.life['steps']);
    final readFor = {
      for (final one in its.given)
        if (one['company'] != null)
          idOf(mapOf(one['company'])['id']): namedOf(strings, one['company']),
    };
    final facts = _isQuiet(its, health)
        ? const <(String, String)>[]
        : [
            if (at('answered_at') ?? never case final value?) (t('answered'), value),
            // Whether what belongs to other companies was read, is not known here.
            if (at('whole_at') ?? (evidence['is_elsewhere'] == true ? null : never)
                case final value?)
              (t('whole'), value),
            if (at('failing_since') case final value?) (t('failing'), value),
            if (at('resting_until') case final value?) (t('resting'), value),
          ];
    final (big, small) = isBeginning && why != null ? (why, state) : (state, why);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated('${account['name']}'),
      about: isBeginning ? namedOf(strings, account['provider']) : null,
      beside: acts.isEmpty ? null : ActsMark(acts),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(big, style: FigureSize.head.words(context)),
            if (small != null) ProseText(small),
            if (!isBeginning)
              WhatPasses(
                evidence,
                from: inParts(context, namedOf(strings, account['provider'])),
                to: readFor.isEmpty ? '' : together(strings, readFor.values.toList()),
              )
            else if (steps.isNotEmpty)
              WayThere(
                steps,
                hand: steps
                    .where((one) => const {'now', 'waits'}.contains(one['state']))
                    .firstOrNull,
                grip: facts.isEmpty ? grip : null,
              ),
            if (facts.isNotEmpty)
              AboveGrip(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    for (final (name, value) in facts)
                      ProseText('$name: $value', style: context.type.bodySmall),
                  ],
                ),
              )
            else if (!isBeginning)
              AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// What waits, for whom, or that nothing does.
  Widget _beside(
    BuildContext context,
    AccountActs its,
    Json health,
    StorageOfAccount Function(StorageShown part, Cuts? grip) storages,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'account.$key');
    final evidence = mapOf(health['evidence']);
    if (its.isOver) {
      return Tile(
        grip: grip,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(t('leaveThere'))),
            ProseText(told(strings, its.life['at_the_provider'])),
          ],
        ),
      );
    }
    if (_asksStorage(its, health)) return storages(StorageShown.waiting, grip);
    if (_isQuiet(its, health)) {
      return Tile(
        block: (hues) => hues.teal,
        grip: grip,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(grip, child: Text(t('whole'), style: context.type.bodyMedium)),
              Text(
                isolated(formats.dateTime('${evidence['whole_at']}')),
                style: context.type.titleLarge,
              ),
              ProseText(
                '${t('answered')}: ${evidence['answered_at'] == null ? t('never') : isolated(formats.dateTime('${evidence['answered_at']}'))}',
              ),
            ],
          ),
        ),
      );
    }
    if (health['next'] == null) return _more(context, its, health, isRightAlone: true, grip: grip);

    final next = codeOf(health['next']);
    final step = _step(its, health);
    final part = _partOf[next];
    final keepsIt = widget.auth.user?.can('enterprise.connect') ?? false;
    final (label, open) = switch (next) {
      _ when isBegun(its.account) => (
        t('goOn'),
        _open('/enterprise/integrations/accounts/${widget.id}/connect'),
      ),
      _ when part != null => (t('parts.$part'), () => _openPart(context, part)),
      'choose_what_is_read' when _isByHand(its.account) => (
        strings('enterprise.center.catalogue.file'),
        _open('/enterprise/integrations/files'),
      ),
      'let_go_on' => (t('toStops'), _open('/enterprise/settings/stops')),
      'turn_on' => (strings('enterprise.base.pages.settings'), _open('/enterprise/settings')),
      _ => ('', null),
    };

    return Tile(
      // For whoever cannot take the step it is told and is not on lime.
      rank: step != null || (open != null && keepsIt) ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('next'))),
            ProseText(told(strings, health['next']), style: context.type.titleMedium),
            if (step != null)
              ActBar(first: step)
            else if (open != null)
              Act(label, kind: ActKind.main, onPressed: open),
          ],
        ),
      ),
    );
  }

  /// Its other parts, each with what is to be known of it before it is opened.
  Widget _more(
    BuildContext context,
    AccountActs its,
    Json health, {
    bool isRightAlone = false,
    Cuts? grip,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'account.$key');
    final rights = rightsOf(its.account);
    final right = rights.firstOrNull;
    final presses = right?['is_over'] == true || right?['ends_soon'] == true;
    // While one is over, the next that is about to end is named as well.
    final soon = right?['is_over'] == true
        ? rights.where((one) => one['is_over'] != true && one['ends_soon'] == true).firstOrNull
        : null;
    final acts = its.all;
    final renew = acts['rotate'] ?? acts['renew'];
    final aside = _aside(health);
    final last = rowsOf(its.account['changes']).firstOrNull;
    if (isRightAlone) {
      return Tile(
        grip: grip,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(centerSay(strings, 'right.title'))),
            ProseText(untilOf(strings, formats, right), style: context.type.titleMedium),
            if (right != null) ProseText(sinceOf(strings, formats, right)),
          ],
        ),
      );
    }

    return RowPanel(
      title: t('partsLabel'),
      children: [
        EntryRow(
          name: t('parts.right'),
          about: !presses
              ? untilOf(strings, formats, right)
              : right?['is_over'] == true
              ? [
                  sinceOf(strings, formats, right!),
                  if (soon != null)
                    '${untilOf(strings, formats, soon)}. ${centerSay(strings, 'right.soon')}',
                ].join('\n')
              : centerSay(strings, 'right.soon'),
          state: presses
              ? NewsMark(
                  untilOf(strings, formats, right),
                  news: right?['is_over'] == true ? News.critical : News.watch,
                )
              : null,
          beneath: presses && renew != null && !its.isOver && !_renewsNext(its, health)
              ? ActBar(others: [renew])
              : null,
          goesOn: true,
          onTap: () => _openPart(context, 'right'),
        ),
        EntryRow(name: t('parts.runs'), goesOn: true, onTap: () => _openPart(context, 'runs')),
        EntryRow(
          name: t('parts.refused'),
          figureText: aside > 0 ? formats.count(aside) : null,
          goesOn: true,
          onTap: () => _openPart(context, 'refused'),
        ),
        EntryRow(
          name: t('parts.changes'),
          about: last == null
              ? null
              : formats.facts([
                  wordOf(strings, last, 'label'),
                  isolated(formats.dayInList('${last['at']}')),
                ]),
          goesOn: true,
          onTap: () => _openPart(context, 'changes'),
        ),
      ],
    );
  }

  Widget _refused(BuildContext context, AccountActs its, Json health, Map<String, String> about) {
    final strings = Strings.of(context);
    final aside = _aside(health);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // With none that waits, the list says itself that all of them were taken in.
        if (aside > 0)
          Tile(
            rank: Rank.lead,
            title: isolated('${its.account['name']}'),
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  Text(
                    strings.plural('enterprise.center.reading.aside', aside),
                    style: FigureSize.head.words(context),
                  ),
                  ProseText(centerSay(strings, 'refused.subtitle')),
                  ProseText(centerSay(strings, 'refused.todo'), style: context.type.bodySmall),
                ],
              ),
            ),
          ),
        RefusedOf(about, of: its.of, isAlone: true),
      ],
    );
  }

  static int _aside(Json health) => switch (mapOf(health['evidence'])['kept_aside']) {
    null => 0,
    final n => idOf(n),
  };

  /// The last change leads, and all of them stand on one line under it. Who did all of them is said once.
  Widget _changes(BuildContext context, Json account) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final changes = rowsOf(account['changes']);
    final by = {for (final one in changes) one['by']};
    final byOne = changes.length > 1 && by.length == 1 ? by.single : null;
    String? who(Json one) => one['by'] == null ? null : isolated('${one['by']}');
    if (changes.isEmpty) return Blank(title: centerSay(strings, 'account.never'));
    final last = changes.first;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Tile(
          rank: Rank.lead,
          title: isolated('${account['name']}'),
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(wordOf(strings, last, 'label') ?? '', style: FigureSize.head.words(context)),
                ProseText(
                  formats.facts([
                    isolated(formats.dateTime('${last['at']}')),
                    if (byOne == null) who(last),
                  ]),
                ),
                if (byOne != null)
                  ProseText(centerSay(strings, 'account.allBy', {'name': isolated('$byOne')})),
              ],
            ),
          ),
        ),
        if (changes.length > 1)
          Tile(
            child: TimeLine([
              for (final one in changes.skip(1))
                Happening(
                  formats.momentInList('${one['at']}'),
                  wordOf(strings, one, 'label') ?? '',
                  about: byOne == null ? who(one) : null,
                ),
            ]),
          ),
      ],
    );
  }
}
