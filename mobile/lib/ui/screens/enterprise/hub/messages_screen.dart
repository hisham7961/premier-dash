/// Whether the providers still tell by themselves, and whether anything they tell is lost.
///
/// Every source that can is a thread through the days to its door here, with each message on it in the hue of what became
/// of it. What is in the way grips into that, and under it stand the messages by their days, each with why nothing came
/// of it and the act that has it worked off once more.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../connect/connect_parts.dart' show Ways;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'door_threads.dart';
import 'event_days.dart';
import 'hub_parts.dart';
import 'next_at_doors.dart';

class MessagesScreen extends StatefulWidget {
  const MessagesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, as a link named it.
  final Map<String, String> start;

  @override
  State<MessagesScreen> createState() => _MessagesScreenState();
}

/// What came, as the threads show it: all of it, also while the list under them keeps to one state.
typedef _Came = ({Object? company, List<Json> all, int total, bool isWhole});

class _MessagesScreenState extends State<MessagesScreen> with ToldOfOne {
  List<Json> _states = const [];
  _Came? _came;
  String? _kept;

  /// What the list begins narrowed to, and how often a piece over it has said so.
  late Map<String, String> _start = widget.start;
  int _turn = 0;

  final _list = GlobalKey();

  @override
  void letGo() {
    _states = const [];
    _came = null;
  }

  void _keepTo(String? state) => setState(() {
    _start = {'state': ?state};
    _turn += 1;
  });

  /// Keeps the list to what was set aside, and goes there.
  void _toAside() {
    _keepTo('set_aside');
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_list.currentContext case final list? when list.mounted) {
        Scrollable.ensureVisible(
          list,
          duration: MediaQuery.disableAnimationsOf(list) ? Duration.zero : Time.slow,
        );
      }
    });
  }

  void _take(Object? company, Json answer, Map<String, String> narrowed, int page) {
    final rows = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final before = _came?.company == company ? _came : null;
    setState(() {
      _states = rowsOf(meta['states']);
      _kept = narrowed['state'];
      if (narrowed.isEmpty || before == null || !before.isWhole) {
        _came = (
          company: company,
          all: page == 1 || before == null ? rows : [...before.all, ...rows],
          total: idOf(meta['total'] ?? rows.length),
          isWhole: narrowed.isEmpty,
        );
      } else {
        final now = {for (final one in rows) one['id']: one};
        _came = (
          company: company,
          all: [for (final one in before.all) now[one['id']] ?? one],
          total: before.total,
          isWhole: true,
        );
      }
    });
  }

  /// It waits for its turn again, on its thread as well while the list keeps to what was set aside.
  void _waits(Json message) {
    final came = _came;
    final waiting = _states.where((one) => one['code'] == 'waiting').firstOrNull;
    if (came == null || waiting == null || !mounted) return;
    setState(
      () => _came = (
        company: came.company,
        all: [
          for (final one in came.all)
            one['id'] == message['id']
                ? {...one, 'state': waiting, 'why': null, 'may': const <Object>[]}
                : one,
        ],
        total: came.total,
        isWhole: came.isWhole,
      ),
    );
  }

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.messages',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      nowOf(subject.desk);
      final strings = Strings.of(context);
      final hub = HubRepository(subject.desk);
      final company = subject.companies.single['id'];
      final came = _came?.company == company ? _came : null;
      String t(String key) => hubSay(strings, 'messages.$key');

      return [
        Sides.led([
          AsyncSection<Json>(
            key: ValueKey('doors${subject.desk}'),
            called: t('doors'),
            rows: 5,
            panel: true,
            load: hub.doors,
            builder: (context, now) => _doors(
              context,
              hub,
              rowsOf(now['data']),
              idOf(now['refused_days']),
              came,
              enterpriseLink(
                context,
                '/enterprise/integrations/catalogue?entity=$company',
                auth: widget.auth,
                filters: widget.filters,
              ),
            ),
          ),
          KeyedSubtree(
            key: _list,
            child: CenterList(
              // Of this company alone: [_list] outlives the choice of another, and would take its rows along.
              key: ValueKey('messages${subject.desk}$_turn'),
              // The piece of its rows says it, with what it is narrowed by.
              title: '',
              start: _start,
              isLed: true,
              filters: [
                FormAsk.choice('state', t('state'), switch (_start['state']) {
                  // A link names a state before the server has said what each is called.
                  final state? when _states.isEmpty => [(state, '…', null)],
                  _ => choicesOf(strings, _states),
                }),
              ],
              ask: (narrowed, page) async {
                final answer = await hub.messages(narrowed, page);
                if (isStillOf(subject.desk)) _take(company, answer, narrowed, page);

                return answer;
              },
              counted: (_, total) => strings.plural('enterprise.hub.messages.many', total),
              none: (_, {required isNarrowed}) =>
                  isNarrowed ? hubSay(strings, 'noneFits') : t('none'),
              firstStep: (_) => null,
              leads: (_, rows, about) {
                final state = usualOf([for (final one in rows) told(strings, one['state'])]);
                final source = usualOf([for (final one in rows) _sourceOf(one)]);

                return RowsByDay(
                  rows,
                  at: 'received_at',
                  title: t('list'),
                  line: about.line(),
                  usual: [(t('state'), state), (hubSay(strings, 'source'), source)],
                  row: (one) => _message(context, hub, one, usualState: state, usualSource: source),
                );
              },
              row: (_) => const SizedBox.shrink(),
            ),
          ),
        ]),
      ];
    },
  );

  static String _sourceOf(Json message) => isolated('${mapOf(message['source'])['name'] ?? ''}');

  Widget _doors(
    BuildContext context,
    HubRepository hub,
    List<Json> doors,
    int days,
    _Came? came,
    VoidCallback? toCatalogue,
  ) {
    final strings = Strings.of(context);
    String t(String key) => hubSay(strings, 'messages.$key');
    final all = came?.all ?? const <Json>[];

    // No source can tell, and nothing ever came: that is all the page has to say.
    if (doors.isEmpty && all.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Text(t('doorsNone'), style: context.type.titleLarge),
              bareThread(context),
              Text(t('doorsNoneWhy')),
              if (toCatalogue != null) Act(t('toCatalogue'), isWide: true, onPressed: toCatalogue),
            ],
          ),
        ),
      );
    }

    final aside = [
      for (final one in all)
        if (codeOf(one['state']) == 'set_aside') one,
    ];
    Widget lead(Cuts? grip) => _lead(hub, doors, days, came, grip);
    Widget next(Cuts? grip) =>
        NextAtDoors(doors: doors, aside: aside, days: days, grip: grip, onAside: _toAside);
    if (!NextAtDoors.isTold(doors, aside)) return lead(null);

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: next)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), next(null)],
          );
  }

  Widget _lead(HubRepository hub, List<Json> doors, int days, _Came? came, Cuts? grip) {
    final all = came?.all ?? const <Json>[];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: hubSay(Strings.of(context), 'messages.doors'),
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          String t(String key) => hubSay(strings, 'messages.$key');

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              // As high while the messages are still coming, so that the threads stand where they will stand.
              ConstrainedBox(
                constraints: const BoxConstraints(minHeight: Space.six + Space.two),
                child: came == null
                    ? null
                    : all.isEmpty
                    ? Text(t('none'), style: context.type.titleLarge)
                    : countWith(
                        context,
                        MergeSemantics(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Digits(
                                Decimal.tryParse(came.total),
                                style: FigureSize.lead.style(context),
                              ),
                              Text(t('list'), style: context.type.bodySmall),
                            ],
                          ),
                        ),
                        [
                          for (final (state, n) in statesOf(all))
                            Choice(
                              '${told(strings, state)} $n',
                              key: ValueKey('messages.${state['code']}'),
                              hue: hueOfMessage(state),
                              isOn: _kept == state['code'],
                              onChange: (on) => _keepTo(on ? '${state['code']}' : null),
                            ),
                        ],
                      ),
              ),
              if (doors.isEmpty) Text(t('doorsNone')),
              ThreadsAtDoors(
                doors: doors,
                messages: all,
                days: days,
                hub: hub,
                kept: _kept,
                grip: grip,
              ),
              if (came != null && all.length < came.total)
                AboveGrip(
                  grip,
                  child: Text(
                    hubSay(strings, 'field.part', {'n': '${all.length}'}),
                    style: context.type.bodySmall,
                  ),
                ),
            ],
          );
        },
      ),
    );
  }

  Widget _message(
    BuildContext context,
    HubRepository hub,
    Json message, {
    required String? usualState,
    required String? usualSource,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => hubSay(strings, 'messages.$key');
    final about = aboutOf(strings, message['dataset'], message['key']);
    final kind = isolated('${message['kind']}');

    return EntryRow(
      key: ValueKey('message.${message['id']}'),
      name: about ?? kind,
      lead: HueMark(hueOfMessage(message['state'])),
      state: told(strings, message['state']) == usualState
          ? null
          : turnMark(strings, message['state']),
      about: [
        if (message['is_withheld'] == true) hubSay(strings, 'withheld'),
        if (message['why'] != null)
          told(strings, message['why'])
        else if (rowsOf(message['read']) case final read when read.isNotEmpty)
          formats.facts(
            amidLines([
              for (final one in read) '${told(strings, one)}: ${formats.count(idOf(one['count']))}',
            ]),
          ),
        if (message['next_at'] case final Object next when idOf(message['tries']) > 0)
          hubSay(strings, 'trace.next', {'at': isolated(formats.momentInList('$next'))}),
        formats.facts([
          if (_sourceOf(message) case final source when source != usualSource) source,
          if (about != null) kind,
          isolated(formats.time('${message['received_at']}')),
        ]),
      ].join('\n'),
      beneath: listOf(message['may']).contains('again')
          ? Padding(
              // From the edge of the name.
              padding: const EdgeInsetsDirectional.only(start: Space.five),
              child: Ways([
                askAct(
                  t('again'),
                  title: t('againTitle'),
                  about: message['id'],
                  asks: () async =>
                      (_) => [
                        noteAsk('why', hubSay(strings, 'why'), hint: hubSay(strings, 'whyHint')),
                      ],
                  send: (answers) async {
                    await hub.workOffAgain(message, '${answers['why']}'.trim());
                    _waits(message);
                  },
                  done: t('againDone'),
                ),
              ]),
            )
          : null,
    );
  }
}
