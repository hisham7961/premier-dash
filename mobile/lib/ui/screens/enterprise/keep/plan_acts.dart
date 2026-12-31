/// What is done with a plan: a trial written down, what follows from it decided, handed to somebody else, ended. The sheet
/// names the plan, for the page lies under it.
library;

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart' show severalAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../links/match_parts.dart' show saidBy;
import 'keep_parts.dart';

class PlanActs {
  const PlanActs(this.strings, this.keep, this.one);

  final Strings strings;
  final KeepRepository keep;
  final Json one;

  String _t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
  String get _name => isolated('${one['name']}');

  PageAct ask(Json draft) => askForYes(
    strings,
    record: listed(strings, [
      _name,
      amidLine(_t('version', {'n': '${draft['version']}'})),
    ]),
    today: one['today'],
    send: (said) => keep.ask(one, draft, said),
  );

  PageAct tried() {
    List<(String, String, String?)> of(String group, List<String> keys) => [
      for (final key in keys) (key, _t('$group.$key'), null),
    ];

    return askAct(
      _t('trialDo'),
      title: _t('trialTitle'),
      record: _name,
      body: _t('trialMeans'),
      held: {'on_day': one['today']},
      mayWait: const {'follows', 'papers'},
      asks: () async {
        final papers = papersIn(await keep.choices());

        return (answers) => [
          FormAsk.choice(
            'kind',
            _t('trialKind'),
            of('trialKinds', const ['tabletop', 'partly', 'whole', 'for_real']),
            required: true,
          ),
          FormAsk.day('on_day', _t('trialDay'), required: true),
          noteAsk('played', _t('played')),
          noteAsk('found', _t('foundOut')),
          FormAsk.choice(
            'outcome',
            _t('outcome'),
            of('outcomes', const ['held', 'partly', 'not_held']),
            required: true,
          ),
          if (answers['kind'] != null && answers['kind'] != 'tabletop')
            FormAsk.words('took_minutes', _t('took'), hint: _t('tookHint'), number: true),
          noteAsk('follows', _t('follows'), required: false),
          if (papers.isNotEmpty) severalAsk('papers', _t('papers'), papers),
        ];
      },
      send: (answers) => keep.tried(one, saidIn(answers)),
      done: _t('kept'),
    );
  }

  /// What follows from a trial. The sheet says of which, and what should follow by whoever wrote it down.
  PageAct decide(Json its) => askAct(
    _t('decideDo'),
    title: _t('decideTitle'),
    record: listed(strings, [
      saidBy(strings, its['kind_title']) ?? '',
      dayIn(strings, its['on_day']) ?? '',
    ]),
    body: _t('decideMeans'),
    head: [
      ProseText(
        its['follows'] == null
            ? _t('foundLine', {'text': isolated('${its['found']}')})
            : _t('followsLine', {'text': isolated('${its['follows']}')}),
      ),
    ],
    about: its['id'],
    asks: () async =>
        (_) => [noteAsk('decision', _t('decision'))],
    send: (answers) => keep.decideOn(its, '${answers['decision']}'.trim()),
    done: _t('kept'),
  );

  PageAct handTo() => askAct(
    _t('handDo'),
    title: _t('handTitle'),
    record: _name,
    held: {if (one['owner_id'] != null) 'owner_id': '${one['owner_id']}'},
    asks: () async {
      final offered = await keep.choices();

      return (_) => [ownerAsk(strings, offered, 'ownerHint')];
    },
    send: (answers) => keep.handTo(one, saidIn(answers)),
    done: _t('kept'),
  );

  PageAct end() => askAct(
    _t('endDo'),
    title: _t('endTitle'),
    record: _name,
    body: _t('endMeans'),
    danger: true,
    asks: () async =>
        (_) => [noteAsk('why', _t('why'))],
    send: (answers) => keep.end(one, saidIn(answers)),
    done: _t('kept'),
  );
}
