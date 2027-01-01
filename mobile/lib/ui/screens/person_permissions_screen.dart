/// What one person may actually do, permission by permission, what was given to them for named
/// companies only, and who may decide today where two people are asked for.
///
/// The same page as the web's, one decision at a time. The server says how each permission stands
/// and where that comes from; nothing about it is worked out here. A decision is sent with every
/// earlier one about the same person, because the server replaces them together.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../data/repositories.dart' show UserAdminRepository;
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/user_admin.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart' hide Choice;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/common_asks.dart' show today;
import 'legal/company_grants.dart';
import 'legal/form_asks.dart' show Choice, picked, pickAsk;
import 'legal/market_pieces.dart' show RecordRow, inTurn;
import 'legal/paper_pieces.dart';
import 'settings_pieces.dart';

class PersonPermissionsScreen extends StatelessWidget {
  const PersonPermissionsScreen({super.key, required this.auth, required this.person});

  final AuthController auth;
  final AdminUser person;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('users.role'))),
    body: PageBody(
      hasSides: true,
      pieces: [
        AsyncSection<Json>(
          called: named(person.name),
          load: () => UserAdminRepository(auth.api).effectivePermissions(person.id),
          panel: true,
          rows: 8,
          builder: (context, answer) => _Permissions(answer, auth: auth),
        ),
      ],
    ),
  );
}

class _Permissions extends StatefulWidget {
  const _Permissions(this.answer, {required this.auth});

  final Json answer;
  final AuthController auth;

  @override
  State<_Permissions> createState() => _PermissionsState();
}

class _PermissionsState extends State<_Permissions> {
  /// The area that was pressed on the black piece, and where the list of them stands.
  Object? _open;
  final _list = GlobalKey();
  bool _hasAll = false;

  AuthController get auth => widget.auth;
  Json get _data => mapOf(widget.answer['data']);
  Json get user => mapOf(_data['user']);
  List<Json> get rows => rowsOf(_data['permissions']);
  Json get reach => mapOf(_data['reach']);
  Json get meta => mapOf(widget.answer['meta']);

  int get _id => idOf(user['id']);

  /// An owner holds everything, and an adviser what an engagement opens. Nothing is decided here
  /// about either.
  bool get _isGivenHere => user['is_owner'] != true && user['from_outside'] != true;

  @override
  Widget build(BuildContext context) {
    // What somebody decided grips into the lead. Of an owner and an adviser nothing is decided here.
    final below = _isGivenHere ? _decided : _where;
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final rest = [
      if (_isGivenHere) _where(context, null),
      KeyedSubtree(key: _list, child: _areas(context)),
      _WhoDecides(auth: auth),
    ];

    if (isWide) {
      return Sides([
        _lead(context, null),
        Aside(below(context, null)),
        if (_isGivenHere) Aside(rest.first),
        ...rest.skip(_isGivenHere ? 1 : 0),
      ]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: (grip) => _lead(context, grip), below: (grip) => below(context, grip))
        else ...[
          _lead(context, null),
          below(context, null),
        ],
        ...rest,
      ],
    );
  }

  String _area(Strings strings, Object? group) => strings.or('permissions.group.$group', '$group');

  static bool _isHeld(Json one) => one['effective'] == true;

  String _share(BuildContext context, List<Json> some) => isolated(
    '${formatsOf(context).count(some.where(_isHeld).length)}/${formatsOf(context).count(some.length)}',
  );

  /// How much of it all is open to them, and a lamp for every permission: lit where it is theirs, half where it is for
  /// some companies, coral where it was refused them by name.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('permissions.$key', args);
    final counts = mapOf(meta['counts']);
    final role = mapOrNull(user['role']);
    final (title, body) = switch (user) {
      {'is_owner': true} => ('ownerTitle', 'ownerBody'),
      {'from_outside': true} => ('outsideTitle', 'outsideBody'),
      _ => (null, null),
    };
    final areas = [
      for (final group in listOf(meta['groups']))
        if (_of(group) case final some when some.isNotEmpty) (group, some),
    ];
    final telling = [
      for (final area in areas)
        if (area.$2.any((one) => _lampOf(one) != Lamp.out)) area,
    ];
    const few = 6;
    final shown = _hasAll ? areas : telling.take(few).toList();

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.orchid,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              NameText('${user['name'] ?? ''}', style: context.type.titleLarge),
              if (inLanguage(strings, role?['name'], role?['name_ar']) case final words?)
                Text(
                  words,
                  style: context.type.bodyMedium?.copyWith(color: context.hues.orchid.ink),
                ),
              const SizedBox(height: Space.three),
              Text(said('tally.held'), style: context.type.bodySmall),
              Wrap(
                spacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  Digits(
                    Decimal.tryParse('${counts['held'] ?? ''}'),
                    style: FigureSize.lead.style(context),
                  ),
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: Text(
                      amidLine(
                        said('tally.of', {
                          'n': isolated(formatsOf(context).count(counts['total'] as num?)),
                        }),
                      ),
                      style: context.type.bodyMedium,
                    ),
                  ),
                ],
              ),
              if (title != null) ...[
                const SizedBox(height: Space.two),
                Text(said(title), style: context.type.titleSmall),
                Text(said(body!), style: context.type.bodySmall),
              ],
              const SizedBox(height: Space.three),
              for (final (group, some) in shown)
                _AreaLine(
                  name: _area(strings, group),
                  share: _share(context, some),
                  lamps: [for (final one in some) _lampOf(one)],
                  onTap: () => _goTo(group),
                ),
              if (shown.length < areas.length || _hasAll)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.folds(
                    said(_hasAll ? 'fewerAreas' : 'allAreas'),
                    isOpen: _hasAll,
                    onPressed: () => setState(() => _hasAll = !_hasAll),
                  ),
                ),
              AboveGrip(
                grip,
                child: Text(
                  [
                    '${said('tally.sensitive')}: ${isolated(formatsOf(context).count(counts['sensitive'] as num?))}',
                    // Kept from before, and deciding nothing: the piece that names them is not here.
                    if (!_isGivenHere && ((counts['overridden'] as num?) ?? 0) > 0)
                      '${said('tally.overridden')}: ${isolated(formatsOf(context).count(counts['overridden'] as num?))}',
                  ].join('\n'),
                  style: context.type.bodySmall,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Lamp _lampOf(Json one) => switch (one) {
    {'effective': true} => Lamp.lit,
    {'override': 'revoked'} => Lamp.refused,
    _ when _companiesHeld(Strings.of(context), one).isNotEmpty => Lamp.half,
    _ => Lamp.out,
  };

  Future<void> _goTo(Object? group) async {
    setState(() => _open = group);
    await WidgetsBinding.instance.endOfFrame;
    final place = _list.currentContext;
    if (place == null || !place.mounted) return;
    await Scrollable.ensureVisible(
      place,
      duration: MediaQuery.disableAnimationsOf(place) ? Duration.zero : Time.slow,
    );
  }

  /// What was decided for this person against or beside the role, by name: that is what somebody did, and the rest
  /// follows from the role.
  Widget _decided(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String said(String key) => strings('permissions.$key');
    final counts = mapOf(meta['counts']);
    final some = [
      for (final one in rows)
        if (_stateOf(one) != 'inherit') one,
    ];
    final differs = (counts['conflicts'] as num?)?.toInt() ?? 0;

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                said('tally.overridden'),
                beside: some.isEmpty
                    ? null
                    : Digits(
                        Decimal.tryParse('${counts['overridden'] ?? ''}'),
                        style: context.type.titleMedium,
                      ),
              ),
            ),
            if (some.isEmpty)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Text(said('noneDecided'), style: context.type.bodyMedium),
              ),
            for (final state in const ['grant', 'deny'])
              if (some.where((one) => _stateOf(one) == state).toList() case final these
                  when these.isNotEmpty) ...[
                Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: NewsMark(
                    said('state.$state'),
                    news: state == 'deny' ? News.critical : News.good,
                  ),
                ),
                for (final one in these)
                  EntryRow(
                    name: _name(strings, one),
                    goesOn: true,
                    onTap: () => _decide(context, one),
                  ),
              ],
            if (some.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Text(
                  '${said('tally.conflicts')}: ${isolated(formatsOf(context).count(differs))}',
                  style: context.type.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// Where it counts: the companies they read, and what was given for one of them alone.
  Widget _where(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final names = reach['implicit'] == true
        ? [strings('users.everyCompany')]
        : _companiesHeld(strings, reach);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('permissions.reachTitle'))),
            if (inLanguage(strings, meta['note'], meta['note_ar']) case final words?)
              Text(words, style: context.type.bodySmall),
            if (names.isEmpty)
              Text(strings('permissions.reachNone'), style: context.type.bodyMedium)
            else
              for (final name in names) NameText(name, style: context.type.titleSmall),
            if (_isGivenHere) ...[
              const SizedBox(height: Space.three),
              _ForCompanies(auth: auth, person: user),
            ],
          ],
        ),
      ),
    );
  }

  /// Every permission by its area: those they hold first.
  Widget _areas(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('permissions.$key');

    return RowPanel(
      title: said('byArea'),
      foot: _isGivenHere ? Text(said('usualRole'), style: context.type.bodySmall) : null,
      children: [
        for (final group in listOf(meta['groups']))
          if (_of(group) case final some when some.isNotEmpty)
            FoldRow(
              key: ValueKey('$group ${_open == group}'),
              isOpen: _open == group,
              name: _area(strings, group),
              figureText: _share(context, some),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (word, these) in [
                    ('allowed', some.where(_isHeld)),
                    ('notAllowed', some.where((one) => !_isHeld(one))),
                  ])
                    if (these.isNotEmpty) ...[
                      Padding(
                        padding: const EdgeInsets.only(top: Space.two),
                        child: NewsMark(
                          said(word),
                          news: word == 'allowed' ? News.good : News.calm,
                        ),
                      ),
                      for (final one in these) _permission(context, one),
                    ],
                ],
              ),
            ),
      ],
    );
  }

  List<Json> _of(Object? group) => [
    for (final one in rows)
      if (one['group'] == group) one,
  ];

  String _name(Strings strings, Json one) =>
      inLanguage(strings, one['label'], one['label_ar']) ?? '${one['key']}';

  // ─── One permission ───

  Widget _permission(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('permissions.$key', args);
    final forSome = _companiesHeld(strings, one);
    final needed = [
      for (final other in rows)
        if (listOf(one['refines']).contains(other['key'])) _name(strings, other),
    ];
    final state = _stateOf(one);
    final more = [
      if (forSome.isNotEmpty)
        said('byCompany.only', {'companies': together(strings, forSome)})
      else if (!_isHeld(one) && one['inert'] != null)
        strings.plural('permissions.inertWhy', needed.length, {'names': together(strings, needed)}),
      // They may hold it themselves, and still not pass it on.
      if (_isGivenHere && one['by_an_owner_only'] == true && !_mayGive(one)) said('byAnOwner'),
      if (inTurn([
            if (one['sensitive'] == true) said('sensitive'),
            // The role is named where somebody decided otherwise. Everywhere else it is what decides.
            if (_isGivenHere && state != 'inherit') ...[
              said('state.$state'),
              '${said('role.heading')}: ${_role(strings, one)}',
              if (one['conflict'] == true) said('differs'),
            ],
          ])
          case final words when words.isNotEmpty)
        words,
    ];

    return EntryRow(
      name: _name(strings, one),
      about: inLanguage(strings, one['description'], one['description_ar']),
      state: _isHeld(one)
          ? null
          : forSome.isNotEmpty
          ? NewsMark(said('byCompany.some'), news: News.calm)
          : one['inert'] != null
          ? NewsMark(said('inert'), news: News.watch)
          : null,
      beneath: more.isEmpty ? null : Text(more.join('\n'), style: context.type.bodySmall),
      onTap: _isGivenHere ? () => _decide(context, one) : null,
      goesOn: _isGivenHere,
    );
  }

  bool _mayGive(Json one) => listOf(meta['grantable']).contains(one['key']);

  static String _stateOf(Json one) => switch (one['override']) {
    'granted' => 'grant',
    'revoked' => 'deny',
    _ => 'inherit',
  };

  String _role(Strings strings, Json one) =>
      strings('permissions.role.${one['from_role'] == true ? 'grants' : 'silent'}');

  Future<void> _decide(BuildContext context, Json one) async {
    final strings = Strings.of(context);
    String said(String key) => strings('permissions.$key');
    final now = _stateOf(one);

    final saved = await showSheet<Object>(
      context,
      FormSheet(
        title: _name(strings, one),
        about: named('${user['name'] ?? ''}'),
        body: inLanguage(strings, one['description'], one['description_ar']),
        follows: said('pendingBody'),
        action: said('saveIdle'),
        held: {'state': now},
        asks: (_) => [
          FormAsk.choice('state', said('decision'), [
            ('inherit', said('state.inherit'), _role(strings, one)),
            // The server says what this reader may hand out, and would refuse anything else.
            if (now == 'grant' || _mayGive(one)) ('grant', said('state.grant'), null),
            ('deny', said('state.deny'), null),
          ], required: true),
        ],
        send: (answers) async {
          await UserAdminRepository(auth.api).update(
            _id,
            permissionOverrides: [
              for (final each in rows)
                if (each['key'] == one['key'] ? answers['state'] : _stateOf(each) case final state
                    when state != 'inherit')
                  PermissionOverride(key: '${each['key']}', granted: state == 'grant'),
            ],
          );

          return true;
        },
      ),
    );
    if (saved == null || !context.mounted) return;

    sayDone(context, strings.plural('permissions.saved', 1));
    await SectionedPage.refresh(context);
  }
}

/// The companies somebody else's access opens, as this reader may be told them: those they hold
/// themselves by name, and how many there are besides.
List<String> _companiesHeld(Strings strings, Json of) {
  final others = (of['other_companies'] as num?)?.toInt() ?? 0;

  return [
    for (final one in rowsOf(of['companies'])) named(one['name']),
    if (others > 0) strings.plural('permissions.otherCompanies', others),
  ];
}

// ─── For named companies only ───

class _ForCompanies extends StatelessWidget {
  const _ForCompanies({required this.auth, required this.person});

  final AuthController auth;
  final Json person;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    called: Strings.of(context)('permissions.byCompany.title'),
    load: () => UserAdminRepository(auth.api).companyPermissions(idOf(person['id'])),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final grants = rowsOf(mapOf(answer['data'])['grants']);
      final offers = rowsOf(mapOf(answer['meta'])['can_give']);
      final over = grants.where(grantIsOver).length;
      final others = (mapOf(answer['data'])['other_grants'] as num?)?.toInt() ?? 0;
      Future<void> done(Object _) => SectionedPage.refresh(context);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Headline(
            strings('permissions.byCompany.title'),
            about: strings('permissions.byCompany.note'),
          ),
          if (over == grants.length)
            Text(strings('permissions.byCompany.none'), style: context.type.bodyMedium),
          for (final one in grants)
            if (!grantIsOver(one))
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: CompanyGrantRow(
                  one,
                  taking: takingBack(strings, auth, one, person),
                  done: done,
                ),
              ),
          if (others > 0)
            Text(strings.plural('permissions.otherGrants', others), style: context.type.bodyMedium),
          if (over > 0)
            FoldRow(
              name: strings.plural('legal.closing.people.over', over),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  for (final one in grants)
                    if (grantIsOver(one)) CompanyGrantRow(one),
                ],
              ),
            ),
          if (offers.isNotEmpty) ActRow([_give(strings, offers)], done: done),
        ],
      );
    },
  );

  RecordAct _give(Strings strings, List<Json> offers) {
    String said(String key) => strings('permissions.byCompany.$key');
    String shared(String key) => strings('legal.closing.people.$key');
    List<Choice> where(Json answers) => [
      for (final company in rowsOf(
        offers.where((one) => one['key'] == answers['permission']).firstOrNull?['companies'],
      ))
        ('${company['id']}', '${company['name']}', null),
    ];

    return RecordAct.asking(
      said('give'),
      () => FormSheet(
        title: said('give'),
        action: shared('giveAct'),
        body: said('giveBody'),
        held: {'from': today},
        asks: (answers) => [
          FormAsk.choice('permission', said('which'), [
            for (final one in offers)
              (
                '${one['key']}',
                inLanguage(strings, one['label'], one['label_ar']) ?? '${one['key']}',
                inLanguage(strings, one['description'], one['description_ar']),
              ),
          ], required: true),
          if (where(answers) case final open when open.isNotEmpty)
            pickAsk('company_ids', shared('companies'), open, required: true),
          FormAsk.day('from', shared('from'), required: true),
          FormAsk.day('until', shared('until'), hint: said('untilHint')),
          FormAsk.words(
            'purpose',
            shared('purpose'),
            hint: said('purposeHint'),
            required: true,
            lines: 2,
          ),
        ],
        settle: (name, answers) {
          if (name != 'permission') return;
          // What was chosen for one permission may not be open for the next, and one company is no
          // choice.
          final open = {for (final (id, _, _) in where(answers)) id};
          answers['company_ids'] = open.length == 1
              ? open.toList()
              : [
                  for (final id in picked(answers['company_ids']))
                    if (open.contains(id)) id,
                ];
        },
        send: (answers) => UserAdminRepository(auth.api).giveForCompanies(idOf(person['id']), {
          'permission': answers['permission'],
          'company_ids': [for (final id in picked(answers['company_ids'])) int.parse(id)],
          'from': answers['from'],
          'until': answers['until'],
          'purpose': '${answers['purpose']}'.trim(),
        }),
      ),
    );
  }
}

// ─── Who may say yes where two people are asked for ───

/// Only an owner gives these, and somebody may have one with their role, by name, for some companies
/// or through an engagement. It is only read here.
class _WhoDecides extends StatelessWidget {
  const _WhoDecides({required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    called: Strings.of(context)('permissions.decides.title'),
    load: () => UserAdminRepository(auth.api).whoDecides(),
    builder: (context, answer) {
      final strings = Strings.of(context);
      String said(String key, [Json? args]) => strings('permissions.decides.$key', args);
      String all(Object? people) =>
          together(strings, [for (final one in rowsOf(people)) named(one['name'])]);

      final owners = said('owners', {'names': all(mapOf(answer['meta'])['owners'])});

      // Of everybody and not of this person, so it is folded.
      return RowPanel(
        children: [
          FoldRow(
            name: said('title'),
            about: said('note'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(owners, style: context.type.bodyMedium),
                for (final permission in rowsOf(answer['data']))
                  RecordRow(
                    title:
                        inLanguage(strings, permission['label'], permission['label_ar']) ??
                        '${permission['key']}',
                    lines: switch (rowsOf(permission['people'])) {
                      [] => [said('nobody')],
                      final people => [
                        for (final one in people)
                          said('from.${one['source']}', {
                            'name': named(one['name']),
                            'companies': together(strings, _companiesHeld(strings, one)),
                          }),
                      ],
                    },
                  ),
              ],
            ),
          ),
        ],
      );
    },
  );
}

/// One area on the black piece, a lamp for each of its permissions.
class _AreaLine extends StatelessWidget {
  const _AreaLine({
    required this.name,
    required this.share,
    required this.lamps,
    required this.onTap,
  });

  final String name;
  final String share;
  final List<Lamp> lamps;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.small),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Row(
              spacing: Space.three,
              children: [
                Expanded(child: Text(name, style: context.type.titleSmall)),
                Text(share, style: context.type.titleSmall),
              ],
            ),
            Lamps(lamps),
          ],
        ),
      ),
    ),
  );
}
