/// How what is looked for outside is said and coloured, and the rows its pages share. The server names every
/// kind and state itself, as `{code, en, ar}`; here is what stands around those names.
library;

import 'dart:async';
import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../data/strategy/look_repository.dart';
import '../../../../data/strategy/strategy_desk.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/duties.dart' as duties;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' show NewsMark;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show PagedRowsState;
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_links.dart';

/// Who may do what on these pages.
const maySeeSources = 'strategy.view_sources';
const mayWatch = 'strategy.manage_watchlists';
const mayJudge = 'strategy.evaluate_sources';

Object? codeOf(Object? said) => mapOrNull(said)?['code'];

const _signals = <String, Map<String, Signal>>{
  'run': {
    'waiting': Signal.info,
    'running': Signal.info,
    'paused': Signal.warning,
    'finished': Signal.positive,
    'failed': Signal.danger,
  },
  'step': {'running': Signal.info, 'done': Signal.positive, 'not_done': Signal.warning},
  'decision': {'suggested': Signal.info, 'confirmed': Signal.positive},
  'strength': {'strong': Signal.positive, 'weak': Signal.warning},
  'claim': {'agreed': Signal.positive, 'disagreed': Signal.warning, 'unconfirmed': Signal.warning},
  'stands': {
    'fresh': Signal.positive,
    'stale': Signal.warning,
    'not_seen_yet': Signal.info,
    'cannot': Signal.danger,
    'held': Signal.warning,
    'suggested': Signal.info,
  },
  'list': {'watched': Signal.positive, 'paused': Signal.warning},
  'weight': {'notable': Signal.info, 'major': Signal.warning},
};

/// The words of these pages, with the days and figures in them written for their reader.
class LookWords {
  LookWords(BuildContext context) : strings = Strings.of(context);

  final Strings strings;

  late final Formats formats = Formats(strings.locale.languageCode);

  String call(String key, [Json? args]) => strings('strategy.look.$key', args);

  String counted(String key, Object? count) =>
      strings.plural('strategy.look.$key', shareOf(count)?.toInt() ?? 0);

  String? said(Object? words) => duties.saidOf(strings, words);

  String count(Object? number) => switch (shareOf(number)) {
    final value? => isolated(formats.count(value)),
    null => strings('strategy.parts.notKnown'),
  };

  String? moment(Object? at) => at is String ? formats.dateTime(at) : null;

  String? day(Object? at) => at is String ? formats.date(at) : null;

  String name(Object? thing) => isolated(nameOf(strings, thing) ?? '');

  /// Short facts of one kind side by side, as sentences.
  String line(Iterable<String?> all) => [
    for (final one in all)
      if (one != null && one.isNotEmpty) one,
  ].join('. ').replaceAll('.. ', '. ');

  String names(Iterable<Object?> all) =>
      all.map((one) => isolated('$one')).join(strings.isArabic ? '، ' : ', ');

  String countries(Iterable<Object?> codes) =>
      formats.list([for (final code in codes) ?countryName(strings, code)]);

  /// In which language and country something is searched.
  String where(Json search) => formats.list([
    ?languageName(strings, search['language']),
    ?countryName(strings, search['country']),
  ]);

  /// Each word of a search with where it is from.
  String origin(Object? parts) => line([
    for (final part in rowsOf(parts))
      this('plan.from', {'text': isolated('${part['text']}'), 'from': said(part['from']) ?? ''}),
  ]);

  /// `{USD: "0.02"}` in one line, or null where nothing was paid.
  String? paid(Object? sums) {
    final all = [
      for (final MapEntry(key: currency, value: amount) in mapOf(sums).entries)
        isolated('${_plain(amount, math.max(2, placesOf(amount)))} $currency'),
    ];

    return all.isEmpty ? null : formats.list(all);
  }

  String _plain(Object? value, int places) => switch (Decimal.tryParse('$value')) {
    final number? => formats.decimal(number, places: places),
    null => '$value',
  };

  /// A value that was read of a page: an amount with its currency, a country by its name, a day as a day.
  String? value(Json one, [Object? what]) {
    final value = '${one['value'] ?? ''}';
    if (value.isEmpty) return null;
    if (said(one['said']) case final words?) return words;
    if (one['currency'] case final String currency) {
      return isolated(
        '${_plain(value, (one['decimals'] as num?)?.toInt() ?? placesOf(value))} $currency',
      );
    }
    if (what == 'country') return countryName(strings, value);
    if (RegExp(r'^\d{4}-\d{2}-\d{2}').hasMatch(value)) return day(value.substring(0, 10));
    if (RegExp(r'^-?\d+(\.\d+)?$').hasMatch(value)) {
      return isolated([_plain(value, placesOf(value)), ?one['unit']].join(' '));
    }

    return isolated(value);
  }

  /// A share a price has to move by. It is said without places it does not have.
  String share(Object? percent) => percentText(percent) ?? strings('strategy.parts.notKnown');

  /// The brand, the market or the party a list is about, or null where it has none of its own.
  String? subject(Json list) =>
      nameOf(strings, {'name': list['about_name'], 'name_ar': list['about_name_ar']}) ??
      nameOf(strings, list['party']) ??
      switch ('${list['about_key'] ?? ''}'.split(':')) {
        ['market', final country] => countryName(strings, country),
        _ => null,
      };

  /// What a list is about, by its kind and its name.
  String about(Json list) =>
      [?said(list['about']), if (subject(list) case final name?) isolated(name)].join(': ');

  /// How many pages a list read this month of those it may, and how many are to be expected.
  String pages(Json list) =>
      this(list['pages_a_month'] == null ? 'watch.pagesUsed' : 'watch.pagesOf', {
        'n': count(list['pages_this_month']),
        'most': count(list['pages_a_month']),
        'expected': count(list['pages_expected']),
      });

  // ─── One followed thing ───

  String seen(Json item) => switch (moment(item['seen_at'])) {
    final at? => this('item.seen', {'when': at}),
    null => this('item.notSeen'),
  };

  static bool isDue(Object? moment) =>
      moment is String && !(DateTime.tryParse(moment)?.isAfter(DateTime.now()) ?? true);

  String? next(Json item) => item['next_at'] == null
      ? null
      : this(isDue(item['next_at']) ? 'item.nextDue' : 'item.next', {
          'when': moment(item['next_at']),
        });

  /// Why it is not looked at, or what became of the last try. Null where it was simply seen: a site that
  /// let nobody in has not been seen, however often it was asked.
  String? trouble(Json item) {
    final stands = codeOf(item['stands']);
    final last = mapOf(item['last']);
    if (stands == 'snoozed') return this('item.restsUntil', {'day': day(item['snoozed_until'])});
    if (stands == 'paused') {
      return item['paused_because'] == null
          ? null
          : this('item.pausedBecause', {'because': isolated('${item['paused_because']}')});
    }
    final asked = last['asked_at'];
    final seen = item['seen_at'];
    final wasSeen =
        seen != null &&
        last['reason'] == null &&
        !const {'cannot', 'stale', 'held'}.contains(stands);
    if (asked == null || asked == seen || wasSeen) return null;

    return tried(item);
  }

  /// The last try with what became of it, or null before the first.
  String? tried(Json item) {
    final last = mapOf(item['last']);
    final came = said(last['reason']) ?? said(last['came_to']);

    return last['asked_at'] == null || came == null
        ? null
        : this('item.tried', {'when': moment(last['asked_at']), 'what': came});
  }
}

/// A state of the server as a chip. [of] is what it is a state of. Nothing where there is none.
List<Widget> stateChips(BuildContext context, String of, Object? state) => [
  if (LookWords(context).said(state) case final words?)
    StateChip(words, _signals[of]![codeOf(state)] ?? Signal.none),
];

/// The same as a mark of a row, or nothing for the state that is the usual one.
NewsMark? stateNews(BuildContext context, String of, Object? state, {String? usual}) {
  final code = codeOf(state);
  final said = LookWords(context).said(state);

  return said == null || code == usual
      ? null
      : NewsMark(said, news: newsOf(_signals[of]![code] ?? Signal.none));
}

/// What the server lets somebody choose from.
List<Choice> choicesOf(Strings strings, Object? codes) => [
  for (final one in rowsOf(codes)) ('${one['code']}', duties.saidOf(strings, one) ?? '', null),
];

/// The same for a filter, before the list has named them: what a link narrowed it to holds, and is said by
/// its name once that is known.
List<Choice> choicesOrHeld(Strings strings, Object? codes, String? held) =>
    codes == null && held != null ? [(held, '…', null)] : choicesOf(strings, codes);

/// The one that is chosen, as [pickAsk] and [severalAsk] hold it.
Choice? chosenOf(List<Choice> all, Object? key) =>
    all.where((one) => one.$1 == '${key ?? ''}').firstOrNull;

List<Choice> countryChoices(Strings strings) => [
  for (final MapEntry(key: code, value: name) in countriesOf(strings).entries) (code, name, null),
];

FormAsk whyAsk(BuildContext context) => FormAsk.words(
  'because',
  Strings.of(context)('strategy.parts.decision.reason'),
  hint: Strings.of(context)('strategy.parts.decision.reasonHint'),
  lines: 3,
  required: true,
);

/// Sends it. Where somebody was quicker, or it is no longer as it was read, the page is read again behind
/// the reason.
Future<T> sentFrom<T>(BuildContext page, Future<T> Function() send) async {
  try {
    return await send();
  } on ApiException catch (cause) {
    if (const {404, 409, 422}.contains(cause.status) && page.mounted) {
      SectionedPage.refresh(page).ignore();
    }
    rethrow;
  }
}

/// Something done at once.
PageAct doesAtOnce(String label, String done, Future<void> Function() send) =>
    PageAct(label, (page) async {
      await sentFrom(page, send);

      return done;
    });

/// Something that is asked about first. [about] names what it is done to, [mayWait] the questions that stand folded until
/// somebody wants them.
PageAct asksFirst(
  String label, {
  required String title,
  required Future<void> Function(Json sent) send,
  String? about,
  String? body,
  String? action,
  String? done,
  bool danger = false,
  Set<String> mayWait = const {},
  List<FormAsk> Function(BuildContext context, Json answers)? asks,
  Json held = const {},
}) => PageAct.asking(label, (page) async {
  final isDone = await showSheet<bool>(
    page,
    Builder(
      builder: (context) => AskSheet(
        title: title,
        about: about,
        body: body,
        mayWait: mayWait,
        action: action ?? label,
        danger: danger,
        held: held,
        asks: (answers) => asks?.call(context, answers) ?? const [],
        send: (sent) async {
          await sentFrom(page, () => send(sent));

          return true;
        },
      ),
    ),
  );
  if (isDone == true && page.mounted) {
    await settledOn(page, done ?? Strings.of(page)('strategy.parts.decision.done'));
  }
});

/// What a list names itself, which its filters are made of: the kinds, the states, how many there are of
/// each. Kept by whose list it is, so that an answer about another company never names this one's.
mixin NamedByItsList<W extends StatefulWidget> on State<W> {
  final _names = <String, Json>{};

  /// Its `meta` and how many `rows` came last. Nothing until it has answered.
  Json namesOf(StrategyDesk desk, [String list = '']) => _names['$list $desk'] ?? const {};

  Future<Json> naming(StrategyDesk desk, Future<Json> answer, [String list = '']) async {
    final all = await answer;
    final named = {...mapOf(all['meta']), 'rows': listOf(all['data']).length};
    if (mounted) setState(() => _names['$list $desk'] = named);

    return all;
  }
}

/// Asks for the part it stands in again every few seconds while work goes on, and only while the page is
/// the one in view.
class WhileUnderWay extends StatefulWidget {
  const WhileUnderWay({super.key, required this.isOn, this.every = const Duration(seconds: 5)});

  final bool isOn;

  /// How long it waits before it asks again.
  final Duration every;

  /// The app was put away, and nobody is looking.
  static bool get isAway => const {
    AppLifecycleState.hidden,
    AppLifecycleState.paused,
    AppLifecycleState.detached,
  }.contains(WidgetsBinding.instance.lifecycleState);

  @override
  State<WhileUnderWay> createState() => _WhileUnderWayState();
}

class _WhileUnderWayState extends State<WhileUnderWay> with WidgetsBindingObserver {
  Timer? _again;
  bool _isAsking = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _wait();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) => _wait();

  @override
  void didUpdateWidget(WhileUnderWay old) {
    super.didUpdateWidget(old);
    _wait();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _again?.cancel();
    super.dispose();
  }

  /// Nothing is asked for while the app is away: the wait begins anew when somebody is back.
  void _wait() {
    _again?.cancel();
    _again = widget.isOn && !WhileUnderWay.isAway ? Timer(widget.every, _ask) : null;
  }

  /// Reading a list again begins at its first page: nobody is taken back from a later one.
  bool _isReadOn() =>
      mounted && (context.findAncestorStateOfType<PagedRowsState>()?.isReadOn ?? false);

  Future<void> _ask() async {
    if (!mounted) return;
    // An answer that takes longer than the wait is waited for, not asked for again.
    if (_isAsking || _isReadOn() || ModalRoute.of(context)?.isCurrent == false) return _wait();
    _isAsking = true;
    try {
      await context.findAncestorStateOfType<AsyncSectionState<dynamic>>()?.refresh(
        unless: _isReadOn,
      );
    } finally {
      _isAsking = false;
      // Whether or not the answer builds this anew: one that is the same each time is met by no update.
      if (mounted) _wait();
    }
  }

  @override
  Widget build(BuildContext context) => const SizedBox.shrink();
}

/// Something that is followed: how it stands, when it was seen, and when it is looked at next. What only
/// was suggested says why.
class WatchedTile extends StatelessWidget {
  const WatchedTile(
    this.item, {
    super.key,
    required this.auth,
    required this.filters,
    this.withList = false,
    this.acts,
  });

  final Json item;
  final AuthController auth;
  final FiltersController filters;

  /// With the name of its list, where the rows are of several.
  final bool withList;
  final Widget? acts;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final isSuggested = codeOf(item['stands']) == 'suggested';

    return RowTile(
      title: isolated('${item['name']}'),
      chips: stateChips(context, 'stands', item['stands']),
      onTap: centerTap(context, '/strategy/watched/${item['id']}', auth: auth, filters: filters),
      lines: isSuggested
          ? [words.said(item['kind']), ...sentencesOf(words.strings, item['because'])]
          : [
              words.line([
                words.said(item['kind']),
                if (withList) words.name(item['list']),
                if (words.moment(item['changed_at']) case final moment?)
                  words('item.changed', {'when': moment}),
              ]),
              words.line([words.seen(item), words.next(item)]),
              words.trouble(item),
            ],
      children: [?acts],
    );
  }
}

/// What changed: the sentence, how much it weighs, when it was seen, and what it rests on.
class ChangeTile extends StatelessWidget {
  const ChangeTile(
    this.change, {
    super.key,
    required this.repository,
    required this.auth,
    required this.filters,
    this.leads = true,
  });

  final Json change;
  final LookRepository repository;
  final AuthController auth;
  final FiltersController filters;

  /// With the way to what it changed at. On its own page that would lead nowhere.
  final bool leads;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final strings = words.strings;
    final sentence = sentenceOf(strings, change['said']) ?? words.said(change['kind']) ?? '';
    final names = listOf(change['names']);

    return RowTile(
      title: sentence,
      chips: stateChips(context, 'weight', change['weight']),
      onTap: leads
          ? centerTap(
              context,
              '/strategy/watched/${change['item_id']}',
              auth: auth,
              filters: filters,
            )
          : null,
      lines: [
        if (leads && change['item'] != null)
          words('changes.at', {
            'name': isolated('${change['item']}'),
            'kind': words.said(change['watched']) ?? '',
          }),
        words.line([
          if (words.day(change['published_on']) case final day?)
            words('changes.published', {'day': day}),
          if (words.day(change['happened_on']) case final day?)
            words('changes.happened', {'day': day}),
          words('changes.observed', {'when': words.moment(change['observed_at'])}),
          if (words.moment(change['seen_before_at']) case final moment?)
            words('changes.before', {'when': moment}),
        ]),
        if (names.length > 1) words('changes.names', {'names': words.names(names)}),
      ],
      children: [
        for (final doubt in rowsOf(change['doubts']))
          if (words.said(doubt) case final said?) ProseText(said),
        LinkLine(
          strings('strategy.parts.evidence.open'),
          () => showEvidence(
            context,
            load: () => repository.evidenceOf(idOf(change['id'])),
            what: sentence,
          ),
        ),
      ],
    );
  }
}
