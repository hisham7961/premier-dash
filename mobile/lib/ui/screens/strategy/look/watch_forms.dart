/// What somebody answers to have something followed: the list it stands on, what it is, and how it is
/// looked at. What can be chosen comes with the answer of the page (`meta`).
library;

import '../../../../data/strategy/look_repository.dart';
import '../../../../data/strategy/strategy_desk.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import 'finds_screens.dart' show partiesNamed;
import 'look_words.dart';

/// Those a list can be about that stand in the profile of the company.
const _ofTheProfile = ['brand', 'category', 'product', 'market'];

/// Those that are nothing without the page they stand on, as the server has them.
const _byTheirPage = {'product', 'price', 'site', 'channel'};

String? _plain(Object? percent) =>
    percent == null ? null : '$percent'.replaceFirst(RegExp(r'\.0+$'), '');

List<Choice> _people(Json meta) => [
  for (final one in rowsOf(meta['owners'])) ('${one['id']}', '${one['name']}', null),
];

List<Choice> _languages(LookWords words) => [
  for (final code in const ['ar', 'en']) (code, words('languages.$code'), null),
];

/// The host of what somebody pasted as a site.
String _host(Object? typed) => '$typed'
    .toLowerCase()
    .replaceFirst(RegExp(r'^https?://'), '')
    .replaceFirst(RegExp(r'^www\.'), '')
    .split('/')
    .first;

class WatchForms {
  const WatchForms(this.words, this.desk, this.meta);

  final LookWords words;
  final StrategyDesk desk;

  /// `{owners, about, kinds, states, priorities, tells_from}`.
  final Json meta;

  String _t(String key) => words('watch.form.$key');

  /// A list, made or changed. [list] is the one that stands there. What the center keeps for itself has
  /// no name and no subject to choose.
  PageAct ofList(
    String label, {
    required String title,
    required String action,
    required String done,
    required Future<void> Function(Json said) send,
    Json? list,
  }) => PageAct.asking(label, (page) async {
    final isDone = await showSheet<bool>(
      page,
      ReadySheet<Json>(
        load: StrategyViewRepository(desk).choices,
        builder: (context, choices) => AskSheet(
          title: title,
          action: action,
          // What it is about decides; how it is watched, and what each of it is set to, stands on one line.
          usual: _usual,
          waitsUnder: _rules,
          held: _held(list, choices),
          asks: (answers) =>
              _listAsks(answers, choices, isTheCenters: list?['is_the_centers'] == true),
          send: (said) async {
            await sentFrom(page, () => send(_listBody(said, list)));

            return true;
          },
        ),
      ),
    );
    if (isDone == true && page.mounted) await settledOn(page, done);
  });

  /// The name of the fold: the same word as over them on the page of the list.
  String get _rules => words('watch.rules');

  static const _usual = {
    'owner_id',
    'priority',
    'tells_from',
    'threshold',
    'pages_a_month',
    'languages',
    'countries',
    'left_out',
    'follows_suggestions',
  };

  List<Choice> _of(String kind, Json choices) => [
    for (final one in rowsOf(choices[kind]))
      (
        '${one['value']}',
        // A market is a country, and named by it.
        nameOf(words.strings, one) ??
            countryName(words.strings, one['country']) ??
            '${one['value']}',
        null,
      ),
  ];

  List<FormAsk> _listAsks(Json answers, Json choices, {required bool isTheCenters}) {
    final about = '${answers['about'] ?? ''}';

    return [
      if (!isTheCenters) ...[
        FormAsk.words('name', _t('name'), required: true),
        FormAsk.choice(
          'about',
          _t('about'),
          choicesOf(words.strings, meta['about']),
          required: true,
        ),
        if (_ofTheProfile.contains(about))
          pickAsk(
            'of_$about',
            words.said(rowsOf(meta['about']).where((one) => one['code'] == about).firstOrNull) ??
                _t('about'),
            choices: _of(about, choices),
            hint: _of(about, choices).isEmpty ? words.strings('strategy.parts.region.empty') : null,
            required: true,
          ),
        if (about == 'party')
          pickAsk(
            'party_id',
            _t('party'),
            hint: _t('partyHint'),
            search: (typed) => partiesNamed(words, LookRepository(desk), typed),
            required: true,
          ),
      ],
      FormAsk.choice('owner_id', _t('owner'), _people(meta), hint: _t('ownerHint')),
      FormAsk.choice(
        'priority',
        _t('priority'),
        choicesOf(words.strings, meta['priorities']),
        required: true,
      ),
      FormAsk.choice(
        'tells_from',
        _t('tellsFrom'),
        choicesOf(words.strings, meta['tells_from']),
        required: true,
      ),
      FormAsk.words(
        'threshold',
        '${_t('threshold')} (%)',
        hint: _t('thresholdHint'),
        number: true,
        required: true,
      ),
      FormAsk.words('pages_a_month', _t('pages'), hint: _t('pagesHint'), number: true),
      severalAsk('languages', _t('languages'), _languages(words), required: true),
      severalAsk(
        'countries',
        _t('countries'),
        countryChoices(words.strings),
        hint: _t('countriesHint'),
      ),
      wordsAsk('left_out', _t('leftOut'), hint: _t('leftOutHint')),
      FormAsk.yes('follows_suggestions', _t('suggestions'), hint: _t('suggestionsHint')),
    ];
  }

  /// What a list holds, as the boxes of its form do. A new one begins as the web's.
  Json _held(Json? list, Json choices) {
    final languages = _languages(words);
    if (list == null) {
      return {
        'about': 'company',
        'priority': 'normal',
        'tells_from': 'major',
        'threshold': '5',
        'languages': languages,
        'follows_suggestions': false,
      };
    }
    final about = '${codeOf(list['about'])}';
    final party = mapOrNull(list['party']);
    final spoken = listOf(list['languages']);
    final (places, left) = (listOf(list['countries']), listOf(list['left_out']));
    final chosen = [for (final code in places) ?chosenOf(countryChoices(words.strings), code)];

    return {
      'name': list['name'],
      'about': about,
      if (_ofTheProfile.contains(about))
        'of_$about':
            chosenOf(_of(about, choices), list['about_key']) ??
            // It is no longer in the profile, and stays what the list is about until somebody chooses.
            ('${list['about_key']}', words.subject(list) ?? '${list['about_key']}', null),
      if (party != null) 'party_id': ('${party['id']}', '${party['name']}', null),
      if (mapOrNull(list['owner']) case final owner?) 'owner_id': '${owner['id']}',
      'priority': codeOf(list['priority']),
      'tells_from': codeOf(list['tells_from']),
      'threshold': _plain(list['threshold']),
      if (list['pages_a_month'] case final most?) 'pages_a_month': '$most',
      'languages': spoken.isEmpty
          ? languages
          : [
              for (final one in languages)
                if (spoken.contains(one.$1)) one,
            ],
      if (chosen.isNotEmpty) 'countries': chosen,
      if (left.isNotEmpty) 'left_out': [for (final one in left) '$one'],
      'follows_suggestions': list['follows_suggestions'] == true,
    };
  }

  static Json _listBody(Json said, Json? list) {
    final isTheCenters = list?['is_the_centers'] == true;
    final about = isTheCenters ? 'company' : said['about'];

    return {
      for (final MapEntry(key: name, :value) in said.entries)
        if (!name.startsWith('of_')) name: value,
      if (isTheCenters) 'name': list!['name'],
      'about': about,
      if (_ofTheProfile.contains(about)) 'about_key': '${said['of_$about']}',
      'countries': said['countries'] ?? const <String>[],
      'left_out': [for (final one in listOf(said['left_out'])) _host(one)],
      'follows_suggestions': said['follows_suggestions'] == true,
      if (list != null) 'version': list['version'],
    };
  }

  /// Something to follow. What it needs depends on what it is: a law its country, a price the page it
  /// stands on, a word nothing but itself.
  PageAct toFollow(int list) => asksFirst(
    words('watch.add'),
    title: words('watch.add'),
    action: words('watch.follow'),
    done: words('watch.isFollowed'),
    mayWait: const {'language', 'priority', 'threshold', 'asked_hours', 'owner_id', 'only'},
    asks: (context, answers) => _itemAsks(answers),
    send: (said) => LookRepository(desk).follow(list, {
      for (final MapEntry(key: name, :value) in said.entries)
        name == 'its_address' ? 'address' : name: value,
    }),
  );

  List<FormAsk> _itemAsks(Json answers) {
    final kind = '${answers['kind'] ?? ''}';
    final isRead = _byTheirPage.contains(kind);
    final isSearched = kind.isNotEmpty && kind != 'law' && !isRead;
    final hasAddress =
        isSearched && kind != 'word' && '${answers['its_address'] ?? ''}'.trim().isNotEmpty;

    return [
      FormAsk.choice('kind', _t('kind'), choicesOf(words.strings, meta['kinds']), required: true),
      FormAsk.words('name', _t('itemName'), required: true),
      if (kind == 'law')
        pickAsk('country', _t('country'), choices: countryChoices(words.strings), required: true),
      if (isRead) FormAsk.words('address', _t('address'), hint: _t('addressHint'), required: true),
      if (isSearched && kind != 'word')
        FormAsk.words('its_address', _t('address'), hint: _t('addressOrWords')),
      if (isSearched && !hasAddress) FormAsk.words('words', _t('words'), hint: _t('wordsHint')),
      if (kind == 'price') FormAsk.words('only', _t('only'), hint: _t('onlyHint')),
      if (kind.isNotEmpty && kind != 'law')
        FormAsk.choice('language', _t('language'), _languages(words)),
      ..._how(),
    ];
  }

  /// How it is followed. What it is stays as it was entered: another address is another thing.
  List<FormAsk> _how() => [
    FormAsk.choice(
      'priority',
      _t('priority'),
      choicesOf(words.strings, meta['priorities']),
      hint: _t('fromTheList'),
    ),
    FormAsk.words('threshold', '${_t('threshold')} (%)', hint: _t('fromTheList'), number: true),
    FormAsk.words('asked_hours', _t('hours'), hint: _t('hoursHint'), number: true),
    FormAsk.choice('owner_id', _t('owner'), _people(meta)),
  ];

  PageAct toChange(Json item) => asksFirst(
    words('item.change'),
    title: words('item.change'),
    body: words('item.changeNote'),
    // Left empty they follow the list, as nearly all do.
    mayWait: const {'threshold', 'asked_hours'},
    action: words.strings('app.save'),
    done: words('item.saved'),
    held: {
      'name': item['name'],
      'priority': ?item['own_priority'],
      'threshold': ?_plain(item['own_threshold']),
      if (item['asked_hours'] case final hours?) 'asked_hours': '$hours',
      if (mapOrNull(item['owner']) case final owner?) 'owner_id': '${owner['id']}',
    },
    asks: (_, _) => [FormAsk.words('name', _t('itemName'), required: true), ..._how()],
    send: (said) => LookRepository(desk).changeWatched(idOf(item['id']), said),
  );
}
