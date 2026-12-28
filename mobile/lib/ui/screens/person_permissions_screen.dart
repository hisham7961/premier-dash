/// What one person may actually do, permission by permission, what was given to them for named
/// companies only, and who may decide today where two people are asked for.
///
/// The same page as the web's, one decision at a time. The server says how each permission stands
/// and where that comes from; nothing about it is worked out here. A decision is sent with every
/// earlier one about the same person, because the server replaces them together.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/repositories.dart' show UserAdminRepository;
import '../../l10n/strings.dart';
import '../../models/compliance.dart' show Signal;
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/user_admin.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../widgets/figures.dart';
import '../widgets/metrics.dart' show MetricKind;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/common_asks.dart' show today;
import 'legal/company_grants.dart';
import 'legal/compliance_pieces.dart' show StateChip;
import 'legal/form_asks.dart' show Choice, picked, pickAsk;
import 'legal/market_pieces.dart' show NothingYet, RecordRow, inTurn;
import 'legal/paper_pieces.dart';

class PersonPermissionsScreen extends StatelessWidget {
  const PersonPermissionsScreen({super.key, required this.auth, required this.person});

  final AuthController auth;
  final AdminUser person;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('users.role'))),
    body: SectionedPage(
      child: AsyncSection<Json>(
        load: () => UserAdminRepository(auth.api).effectivePermissions(person.id),
        panel: true,
        rows: 8,
        builder: (context, answer) => _Permissions(answer, auth: auth),
      ),
    ),
  );
}

class _Permissions extends StatelessWidget {
  _Permissions(Json answer, {required this.auth})
    : user = mapOf(mapOf(answer['data'])['user']),
      rows = rowsOf(mapOf(answer['data'])['permissions']),
      reach = mapOf(mapOf(answer['data'])['reach']),
      meta = mapOf(answer['meta']);

  final AuthController auth;
  final Json user;
  final List<Json> rows;
  final Json reach;
  final Json meta;

  int get _id => idOf(user['id']);

  /// An owner holds everything, and an adviser what an engagement opens. Nothing is decided here
  /// about either.
  bool get _isGivenHere => user['is_owner'] != true && user['from_outside'] != true;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('permissions.$key', args);
    final counts = mapOf(meta['counts']);
    final role = mapOrNull(user['role']);
    StripFigure tally(String key, String label, {String? note}) =>
        StripFigure(said('tally.$label'), counted(counts[key]), kind: MetricKind.count, note: note);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        FigureStrip(
          title: isolated('${user['name'] ?? ''}'),
          subtitle: inLanguage(strings, role?['name'], role?['name_ar']),
          figures: [
            tally(
              'held',
              'held',
              note: said('tally.of', {
                'n': isolated(formatsOf(context).count(counts['total'] as num?)),
              }),
            ),
            tally('sensitive', 'sensitive'),
            tally('overridden', 'overridden'),
            tally('conflicts', 'conflicts'),
          ],
        ),
        if (user['is_owner'] == true)
          NoteBox(tone: Urgency.info, title: said('ownerTitle'), lines: [said('ownerBody')])
        else if (user['from_outside'] == true)
          NoteBox(tone: Urgency.info, title: said('outsideTitle'), lines: [said('outsideBody')]),
        Panel(
          title: said('reachTitle'),
          note: inLanguage(strings, meta['note'], meta['note_ar']),
          rows: [NothingYet(_companies(strings))],
        ),
        if (_isGivenHere) _ForCompanies(auth: auth, person: user),
        FoldedParts(rows: true, [
          for (final group in listOf(meta['groups']))
            if (_of(group) case final some when some.isNotEmpty)
              (
                title: strings.or('permissions.group.$group', '$group'),
                said:
                    '${said('tally.held')}: ${isolated('${some.where((one) => one['effective'] == true).length}/${some.length}')}',
                children: [
                  for (final (at, one) in some.indexed) ...[
                    if (at > 0) const Divider(),
                    _permission(context, one),
                  ],
                ],
              ),
        ]),
        _WhoDecides(auth: auth),
      ],
    );
  }

  List<Json> _of(Object? group) => [
    for (final one in rows)
      if (one['group'] == group) one,
  ];

  String _companies(Strings strings) {
    if (reach['implicit'] == true) return strings('users.everyCompany');
    final names = _companiesHeld(strings, reach);

    return names.isEmpty ? strings('permissions.reachNone') : together(strings, names);
  }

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
    final (signal, word) = switch (one) {
      {'effective': true} => (Signal.positive, 'allowed'),
      _ when forSome.isNotEmpty => (Signal.info, 'byCompany.some'),
      {'inert': _?} => (Signal.warning, 'inert'),
      _ => (Signal.none, 'notAllowed'),
    };

    return RecordRow(
      title: _name(strings, one),
      end: StateChip(said(word), signal),
      lines: [
        inLanguage(strings, one['description'], one['description_ar']),
        if (forSome.isNotEmpty)
          said('byCompany.only', {'companies': together(strings, forSome)})
        else if (one['effective'] != true && one['inert'] != null)
          strings.plural('permissions.inertWhy', needed.length, {
            'names': together(strings, needed),
          }),
        // They may hold it themselves, and still not pass it on.
        if (_isGivenHere && one['by_an_owner_only'] == true && !_mayGive(one)) said('byAnOwner'),
        if (_isGivenHere)
          inTurn([
            if (one['sensitive'] == true) said('sensitive'),
            if (_stateOf(one) case final state when state != 'inherit') said('state.$state'),
            '${said('role.heading')}: ${_role(strings, one)}',
            if (one['conflict'] == true) said('differs'),
          ]),
      ],
      onTap: _isGivenHere ? () => _decide(context, one) : null,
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
        body: said('pendingBody'),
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
    load: () => UserAdminRepository(auth.api).companyPermissions(idOf(person['id'])),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final grants = rowsOf(mapOf(answer['data'])['grants']);
      final offers = rowsOf(mapOf(answer['meta'])['can_give']);
      final over = grants.where(grantIsOver).length;
      final others = (mapOf(answer['data'])['other_grants'] as num?)?.toInt() ?? 0;
      Future<void> done(Object _) => SectionedPage.refresh(context);

      return Panel(
        title: strings('permissions.byCompany.title'),
        note: strings('permissions.byCompany.note'),
        rows: [
          if (over == grants.length) NothingYet(strings('permissions.byCompany.none')),
          for (final one in grants)
            if (!grantIsOver(one))
              CompanyGrantRow(one, taking: takingBack(strings, auth, one, person), done: done),
          if (others > 0) NothingYet(strings.plural('permissions.otherGrants', others)),
          if (over > 0)
            FoldedPart(
              title: strings.plural('legal.closing.people.over', over),
              rows: true,
              children: [
                for (final one in grants)
                  if (grantIsOver(one)) CompanyGrantRow(one),
              ],
            ),
        ],
        foot: offers.isEmpty ? null : ActRow([_give(strings, offers)], done: done),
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
    load: () => UserAdminRepository(auth.api).whoDecides(),
    builder: (context, answer) {
      final strings = Strings.of(context);
      String said(String key, [Json? args]) => strings('permissions.decides.$key', args);
      String all(Object? people) =>
          together(strings, [for (final one in rowsOf(people)) named(one['name'])]);

      return Panel(
        title: said('title'),
        note: '${said('note')} ${said('owners', {'names': all(mapOf(answer['meta'])['owners'])})}',
        most: 4,
        rows: [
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
      );
    },
  );
}
