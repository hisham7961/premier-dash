/// What can be done with an account of a provider, each act as the sheet it needs. Which are open now the server says.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../../../core/api_client.dart';
import '../../../../core/formats.dart';
import '../enterprise_page.dart' show EnterpriseSubject;
import 'connect_parts.dart';

/// What leads on stands first; ending it stands last.
const _order = [
  'activate',
  'resume',
  'renew',
  'allow_rights',
  'move_version',
  'test',
  'change',
  'rotate',
  'find_sources',
  'set_budget',
  'stop',
  'pause',
  'back_version',
  'take_back_secret',
  'retire',
  'disconnect',
];

class AccountActs {
  AccountActs(this.strings, this.of, Json read, {required this.tried})
    : account = mapOf(read['account']),
      life = mapOf(read['life']),
      connector = mapOrNull(read['connector']);

  final Strings strings;
  final ConnectRepository of;
  final Json account;
  final Json life;
  final Json? connector;

  /// Shows a page that was read to try the account.
  final ValueChanged<Json> tried;

  bool get isOver => const {'disconnected', 'retired'}.contains(account['state']);

  bool get hasConsent => connector?['has_consent'] == true;

  List<Json> get given => [
    for (final one in rowsOf(account['sources']))
      if (one['state'] == 'given') one,
  ];

  /// By their key, in the order they stand in.
  Map<String, PageAct> get all {
    if (connector == null) return const {};
    final may = {...listOf(account['may']), ...listOf(life['may'])};
    if (account['state'] == 'active' && may.contains('change')) may.add('stop');
    // Consent is given on a page of the provider, which leads back to a browser.
    if (hasConsent) may.removeAll(const {'renew', 'rotate'});

    return {
      for (final key in _order)
        if (may.contains(key)) key: _act(key),
    };
  }

  String _t(String key, [Map<String, Object?>? args]) => centerSay(strings, key, args);

  Map<String, Object?> get _name => {'name': isolated('${account['name']}')};

  PageAct _act(String key) => switch (key) {
    'activate' => activate,
    'test' => test,
    'change' => describe(_t('account.act.change')),
    'find_sources' => look(_t('account.act.find_sources')),
    'renew' || 'rotate' => _right(key),
    'resume' => _sure(
      key,
      title: _t('account.resumeTitle', _name),
      done: 'account.resumed',
      send: () => of.move(account, 'resume'),
    ),
    'pause' => _because(
      key,
      title: _t('account.pauseTitle', _name),
      body: _t('account.pauseSays'),
      done: 'account.paused',
      send: (why) => of.move(account, 'pause', {'why': why}),
    ),
    'disconnect' => _because(
      key,
      danger: true,
      title: _t('account.leaveTitle', _name),
      body: [_t('account.leaveSays'), told(strings, life['at_the_provider'])].join(' ').trim(),
      done: 'account.left',
      send: (why) => of.move(account, 'disconnect', {'why': why}),
    ),
    'stop' => _because(
      key,
      danger: true,
      title: _t('stops.stopTitle'),
      record: isolated('${account['name']}'),
      body: _t('stops.confirm'),
      done: 'stops.stopped',
      send: (why) => of.stop({'scope': 'account', 'account_id': account['id'], 'why': why}),
    ),
    'take_back_secret' => _sure(
      key,
      danger: true,
      title: _t('right.takeBackTitle'),
      body: _t('right.takeBackSays'),
      done: 'right.takenBack',
      send: () => of.takeBackRight(account),
    ),
    'allow_rights' => _sure(
      key,
      title: _t('right.allowTitle'),
      body: isolated(listOf(life['rights_beyond']).join(', ')),
      done: 'right.allowed',
      send: () => of.allow(account, listOf(life['rights_beyond'])),
    ),
    'back_version' => _sure(
      key,
      title: _t('right.backTitle'),
      done: 'right.back',
      send: () => of.backVersion(account),
    ),
    'move_version' => _move,
    'set_budget' => _budget,
    _ => _retire,
  };

  PageAct _sure(
    String key, {
    required String title,
    String? body,
    bool danger = false,
    required String done,
    required Future<void> Function() send,
  }) => sureAct(
    _t('account.act.$key'),
    title: title,
    body: body,
    danger: danger,
    send: send,
    done: _t(done),
  );

  PageAct _because(
    String key, {
    required String title,
    required String body,
    String? record,
    bool danger = false,
    required String done,
    required Future<void> Function(String why) send,
  }) => askAct(
    _t('account.act.$key'),
    title: title,
    record: record,
    body: body,
    danger: danger,
    asks: () async =>
        (_) => [whyAsk(strings)],
    send: (answers) => send('${answers['why']}'.trim()),
    done: _t(done),
  );

  PageAct get activate => sureAct(
    _t('steps.on'),
    body: _t('steps.onSays'),
    send: () => of.move(account, 'activate'),
    done: _t('steps.onDone'),
  );

  PageAct look(String label) => sureAct(
    label,
    body: _t('steps.looking'),
    send: () => of.look(account),
    done: _t('phone.looked'),
  );

  PageAct describe(String label) => askAct(
    label,
    title: _t('account.changeTitle'),
    action: _t('steps.save'),
    held: {'name': account['name'], ...mapOf(account['settings'])},
    asks: () async =>
        (_) => [
          FormAsk.words('name', _t('provider.name'), required: true),
          ...settingAsks(strings, connector!),
        ],
    send: (answers) =>
        of.change(account, '${answers['name']}'.trim(), settingsIn(connector!, answers)),
    done: _t('account.changed'),
  );

  /// The first right of an account that has none.
  PageAct give(String label) => askAct(
    label,
    body: _rights,
    follows: _t('steps.rightOnce'),
    // Over a record that changed what was typed is not put away to be shown again: it is a key.
    goesOn: true,
    asks: () async =>
        (_) => rightAsks(strings, connector!),
    send: (answers) => of.giveRight(account, secretsIn(answers), endIn(answers)),
    done: _t('right.renewed'),
  );

  /// What to give and what never, once more beside the box the key goes into.
  String get _rights {
    final connect = mapOf(connector!['connect']);
    final reads = listOf(connect['reads']);

    return [
      if (reads.isNotEmpty) '${_t('provider.tick')}: ${isolated(reads.join(', '))}',
      '${_t('provider.never')}: ${wordOf(strings, connect, 'wide') ?? _t('provider.neverAll')}',
    ].join('\n');
  }

  PageAct _right(String key) => askAct(
    _t('account.act.$key'),
    title: _t('right.${key}Title', _name),
    body: '${_t('right.renewSays')}\n$_rights',
    follows: _t('steps.rightOnce'),
    goesOn: true,
    asks: () async =>
        (_) => rightAsks(strings, connector!),
    send: (answers) => of.renew(account, secretsIn(answers), endIn(answers), isNew: key == 'renew'),
    done: _t('right.renewed'),
  );

  PageAct get test => askAct(
    _t('steps.tryIt'),
    body: _t('steps.trying'),
    held: {
      'dataset': rowsOf(connector!['datasets']).firstOrNull?['key'],
      if (given.isNotEmpty) 'source_id': '${given.first['id']}',
    },
    asks: () async =>
        (_) => [
          if (given.length > 1)
            FormAsk.choice('source_id', _t('steps.whichSource'), [
              for (final one in given) ('${one['id']}', isolated('${one['name']}'), null),
            ], required: true),
          FormAsk.choice('dataset', _t('steps.which'), [
            for (final one in rowsOf(connector!['datasets']))
              ('${one['key']}', namedOf(strings, one), null),
          ], required: true),
        ],
    send: (answers) async => tried(
      await of.tryOut(
        account,
        '${answers['dataset']}',
        given.length > 1 ? '${answers['source_id']}' : null,
      ),
    ),
    done: _t('phone.tried'),
  );

  PageAct get _budget {
    final budget = mapOf(life['budget']);

    return askAct(
      _t('account.act.set_budget'),
      title: _t('right.budgetTitle', _name),
      asks: () async =>
          (_) => [
            FormAsk.words(
              'amount',
              '${_t('right.amount')} (${mapOf(budget['price'])['currency'] ?? mapOf(budget['in_force'])['currency'] ?? 'USD'})',
              required: true,
              number: true,
            ),
            whyAsk(strings),
          ],
      send: (answers) => of.askBudget(account, '${answers['amount']}', '${answers['why']}'.trim()),
      done: _t('right.asked'),
    );
  }

  /// What another version would change is said before it is taken.
  PageAct get _move {
    final newer = mapOf(life['version'])['newer'];
    Json seen = const {};
    String nameOf(Object? key) => namedOf(
      strings,
      rowsOf(connector!['datasets']).where((one) => one['key'] == key).firstOrNull ??
          {'name': '$key'},
    );

    return askAct(
      _t('account.act.move_version'),
      title: _t('right.moveTitle', {'n': newer}),
      head: [
        Builder(
          builder: (context) {
            final list = formatsOf(context).list;
            final (more, gone) = (listOf(seen['rights_more']), listOf(seen['gone']));

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                ProseText(_t('right.moveSays')),
                ProseText(
                  listOf(seen['differs']).isEmpty
                      ? _t('right.noDifference')
                      : strings.plural(
                          'enterprise.center.right.places',
                          listOf(seen['differs']).length,
                        ),
                ),
                if (more.isNotEmpty)
                  ProseText(_t('right.moreRights', {'rights': isolated(more.join(', '))})),
                if (gone.isNotEmpty)
                  ProseText(
                    _t('right.goes', {
                      'what': list([for (final key in gone) nameOf(key)]),
                    }),
                  ),
                if (seen['may_move'] != true) ProseText(_t('right.cannotMove')),
              ],
            );
          },
        ),
      ],
      asks: () async {
        seen = await of.version(account, newer);

        return (_) => const <FormAsk>[];
      },
      send: (_) => of.moveVersion(account, newer, seen['digest']),
      done: _t('right.movedTo'),
    );
  }

  PageAct get _retire {
    var others = <Json>[];

    return askAct(
      _t('account.act.retire'),
      title: _t('account.retireTitle', _name),
      body: _t('account.retireSays'),
      danger: true,
      asks: () async {
        others = [
          for (final one in rowsOf((await of.accounts())['data']))
            if (one['id'] != account['id'] &&
                !const {'disconnected', 'retired'}.contains(one['state']))
              one,
        ];

        return (_) => [
          FormAsk.choice('goes_on_with', _t('account.with'), [
            for (final one in others) ('${one['id']}', isolated('${one['name']}'), null),
          ]),
        ];
      },
      send: (answers) => of.move(account, 'retire', {
        if ('${answers['goes_on_with'] ?? ''}'.isNotEmpty) 'goes_on_with': answers['goes_on_with'],
      }),
      done: _t('account.retired'),
    );
  }
}

/// What stands in an account, each with the company it belongs to, and the saying of whose it is.
class SourcesFound extends StatelessWidget {
  const SourcesFound(
    this.sources, {
    super.key,
    required this.of,
    required this.companies,
    this.title,
    this.about,
  });

  final List<Json> sources;
  final ConnectRepository of;

  /// Those one of them can be given to: open, and this reader's.
  final List<Json> companies;
  final String? title;

  /// What is true of all of them.
  final String? about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: title ?? centerSay(strings, 'account.sources'),
      about: about,
      children: [
        for (final one in sources) SourceEntry(one, of: of, companies: companies),
        if (sources.isEmpty) Blank(title: centerSay(strings, 'phone.nothingFound'), room: Room.row),
      ],
    );
  }
}

/// One source: what it is, whose it is, and what can be done about that. One that belongs to nobody or is held back says
/// so in its state; one that was given has only the name of its company.
class SourceEntry extends StatelessWidget {
  const SourceEntry(
    this.one, {
    super.key,
    required this.of,
    required this.companies,
    this.isTheStep = false,
  });

  final Json one;
  final ConnectRepository of;
  final List<Json> companies;

  /// It is what the page asks for now, and its act the one of the page.
  final bool isTheStep;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'steps.$key', args);
    final may = listOf(one['may']);
    final state = wordOf(strings, one, 'state_label');
    final isHeld = one['held_back_at'] != null;
    final acts = [
      if (may.contains('give')) giveSource(strings, of, one, companies),
      if (may.contains('take_back')) takeSourceBack(strings, of, one),
    ];

    return EntryRow(
      name: isolated('${one['name']}'),
      about: [
        if (one['company'] != null)
          isolated(namedOf(strings, one['company']))
        else if (one['state'] != 'found')
          t('nobody'),
        formatsOf(context).facts([
          wordOf(strings, one, 'kind_label'),
          '${one['currency'] ?? ''}',
          '${one['zone'] ?? ''}',
        ]),
        ?wordOf(strings, one, 'held_back_why'),
      ].join('\n'),
      state: isHeld
          ? NewsMark(centerSay(strings, 'account.heldBack'), news: News.watch)
          : state == null || one['state'] == 'given'
          ? null
          : NewsMark(state, news: one['state'] == 'found' && !isTheStep ? News.watch : News.calm),
      beneath: acts.isEmpty
          ? null
          : isTheStep
          ? ActBar(first: acts.first, others: acts.sublist(1))
          : ActBar(others: acts, firm: false),
    );
  }
}

/// The saying of whose a source is.
PageAct giveSource(Strings strings, ConnectRepository of, Json one, List<Json> companies) {
  String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'steps.$key', args);
  // The one before stood by the same number: said once, it can be told apart on the same sheet.
  var alike = <Json>[];

  return askAct(
    one['company'] == null ? t('give') : centerSay(strings, 'account.act.change'),
    title: t('whoseTitle', {'source': isolated('${one['name']}')}),
    action: t('give'),
    held: {
      'company_id': '${mapOf(one['company'])['id'] ?? of.company}',
      'zone': one['zone'] ?? 'Asia/Kuwait',
      'currency': one['currency'],
    },
    asks: () async =>
        (_) => [
          FormAsk.choice('company_id', t('company'), [
            for (final its in companies) ('${its['id']}', namedOf(strings, its), null),
          ], required: true),
          FormAsk.words('zone', t('zone'), hint: t('zoneHint'), required: true),
          FormAsk.words('currency', t('currency'), hint: t('currencyHint')),
          // One whose account is over goes on where it stopped, so that nothing of it is counted twice.
          if (alike.any((its) => its['ended_at'] != null))
            FormAsk.choice('before', t('whichBefore'), [
              for (final its in alike)
                if (its['ended_at'] != null)
                  (
                    '${its['id']}',
                    t('sameAs', {
                      'source': isolated('${its['name']}'),
                      'day': isolated(
                        Formats(strings.isArabic ? 'ar' : 'en').date('${its['ended_at']}'),
                      ),
                    }),
                    null,
                  ),
              ('another', t('another'), null),
            ], required: true)
          else if (alike.isNotEmpty)
            FormAsk.choice('is_another', t('isAnother'), [
              ('yes', centerSay(strings, 'yes'), null),
              ('no', centerSay(strings, 'no'), null),
            ], hint: '${t('alike')}: ${alike.map((its) => isolated('${its['name']}')).join(', ')}'),
        ],
    send: (answers) async {
      try {
        await of.give(
          one,
          company: int.parse('${answers['company_id']}'),
          zone: '${answers['zone']}'.trim(),
          currency: '${answers['currency'] ?? ''}'.trim().isEmpty
              ? null
              : '${answers['currency']}'.trim(),
          isAnother: answers['is_another'] == 'yes' || answers['before'] == 'another',
          goesOnFrom: int.tryParse('${answers['before']}'),
        );
      } on ApiException catch (cause) {
        alike = rowsOf(cause.payload['sources']);
        rethrow;
      }
    },
    done: centerSay(strings, 'phone.given'),
  );
}

/// The taking of a source out of its company.
PageAct takeSourceBack(Strings strings, ConnectRepository of, Json one) {
  String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'steps.$key', args);

  return sureAct(
    t('takeBack'),
    title: t('takeBackTitle', {'source': isolated('${one['name']}')}),
    body: t('takeBackSays', {'company': isolated(namedOf(strings, one['company']))}),
    danger: true,
    send: () => of.takeSource(one),
    done: centerSay(strings, 'phone.taken'),
  );
}

/// The companies a source can be given to: those the center is open for.
List<Json> companiesOpen(EnterpriseSubject subject) => [
  for (final one in rowsOf(subject.center['companies']))
    if (one['closed'] == null && one['is_on'] == true) one,
];
