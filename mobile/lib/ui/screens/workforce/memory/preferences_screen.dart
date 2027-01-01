/// How somebody wishes to be worked for: language, form, what comes first. A wish gives no right and changes no
/// figure, and nobody else reads it here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../studio/step_asks.dart' show ownWords;
import '../workforce_page.dart';
import 'memory_acts.dart' show among;
import 'memory_words.dart';
import 'wishes.dart';

const _everywhere = 'everywhere';

class PreferencesScreen extends StatefulWidget {
  const PreferencesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<PreferencesScreen> createState() => _PreferencesScreenState();
}

class _PreferencesScreenState extends State<PreferencesScreen> {
  final _foot = FootActs();

  /// The offices that are open to the reader. A wish for another one can be taken away and not changed.
  List<Json> get _offices {
    final view = widget.filters.workforce;

    return [...view.offices.where(view.isOpenFor)];
  }

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.preferences',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final mine = PreferencesRepository(subject.desk);

      return [
        AsyncSection<Json>(
          load: mine.all,
          rows: 5,
          panel: true,
          builder: (context, answer) => _wishes(context, mine, answer),
        ),
      ];
    },
  );

  Widget _wishes(BuildContext context, PreferencesRepository mine, Json answer) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        memorySay(strings, 'preferences.$key', args);
    final (all, meta) = (rowsOf(answer['data']), mapOf(answer['meta']));
    final most = (meta['at_most'] as num? ?? 0).toInt();
    final isFull = all.length >= most;
    final (kinds, oneOf) = (listOf(meta['kinds']), listOf(meta['one_of']));
    String? nameOf(Object? id) =>
        ownWords(strings, _offices.where((one) => one['id'] == id).firstOrNull);
    // By what they are about, in the order of the server; what holds everywhere before the word for one office.
    final ordered = [
      for (final kind in {...kinds, ...all.map((one) => one['kind'])})
        for (final isEverywhere in const [true, false])
          ...all.where((one) => one['kind'] == kind && (one['office_id'] == null) == isEverywhere),
    ];
    final unsaid = [...kinds.where((kind) => !all.any((one) => one['kind'] == kind))];
    // Where something was said of each, those that may be said several times.
    final toSay = unsaid.isEmpty ? [...kinds.where((one) => !oneOf.contains(one))] : unsaid;

    Widget lead(Cuts? grip) => WishesKept(
      [
        for (final one in ordered)
          (
            one: one,
            text: _textOf(strings, one),
            where: switch ((one['office_id'], nameOf(one['office_id']))) {
              (null, _) => word('everywhere'),
              (_, final name?) => word('of', {'office': isolated(name)}),
              _ => word('closed'),
            },
            isFirst:
                one['office_id'] != null &&
                oneOf.contains(one['kind']) &&
                all.any((other) => other['office_id'] == null && other['kind'] == one['kind']),
            change: one['office_id'] == null || nameOf(one['office_id']) != null
                ? _say(strings, mine, meta, of: one)
                : null,
            remove: _drop(strings, mine, one),
          ),
      ],
      reader: widget.auth.user?.name ?? '',
      room: (all.length, most),
      unsaid: unsaid.length,
      grip: grip,
    );
    Widget open(Cuts? grip) => WishesOpen(
      toSay,
      isUnsaid: unsaid.isNotEmpty,
      onSay: (kind) => _say(strings, mine, meta, about: kind).form!(context),
      grip: grip,
    );
    final hasMore = !isFull && toSay.isNotEmpty;

    return SaysItsActs(
      _foot,
      acts: [if (!isFull) _say(strings, mine, meta)],
      child: !hasMore
          ? lead(null)
          : MediaQuery.sizeOf(context).width >= Sides.window
          ? Sides([lead(null), Aside(open(null))])
          : Gripping.isFor(context)
          ? Gripping(above: lead, below: open)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [lead(null), open(null)],
            ),
    );
  }

  String _textOf(Strings strings, Json one) => one['kind'] == 'language'
      ? memorySay(strings, 'preview.languages.${one['text']}')
      : '${one['text']}';

  /// Something new is said, of the kind it is [about] where that was pressed, or [of] one that was said.
  PageAct _say(Strings strings, PreferencesRepository mine, Json meta, {Json? of, Object? about}) {
    String word(String key) => memorySay(strings, 'preferences.$key');
    final isLanguage = of?['kind'] == 'language';
    final oneOf = listOf(meta['one_of']);

    return askAct(
      word(of == null ? 'add' : 'change'),
      title: word(of == null ? 'addTitle' : 'changeTitle'),
      about: of?['id'],
      action: word('save'),
      held: {
        'kind': of?['kind'] ?? about,
        'office': '${of?['office_id'] ?? _everywhere}',
        isLanguage ? 'language' : 'text': of?['text'],
      },
      asks: () async => (answers) {
        final kind = answers['kind'];

        return [
          if (of == null)
            FormAsk.choice('kind', word('kind'), [
              for (final one in listOf(meta['kinds'])) ('$one', word('kinds.$one'), null),
            ], required: true),
          if (kind == 'language')
            FormAsk.choice(
              'language',
              word('language'),
              among(strings, 'preview.languages', const ['ar', 'en']),
              required: true,
            )
          else if (kind != null)
            FormAsk.words(
              'text',
              word('text'),
              hint: [word('hints.$kind'), if (oneOf.contains(kind)) word('one')].join(' '),
              required: true,
              lines: 3,
            ),
          FormAsk.choice('office', word('where'), [
            (_everywhere, word('everywhere'), null),
            for (final one in _offices)
              ('${one['id']}', isolated(ownWords(strings, one) ?? ''), null),
          ], required: true),
        ];
      },
      send: (answers) {
        final kind = '${of?['kind'] ?? answers['kind']}';

        return mine.say(
          id: of?['id'] as int?,
          kind: kind,
          text: '${answers[kind == 'language' ? 'language' : 'text']}',
          office: int.tryParse('${answers['office']}'),
        );
      },
      done: word('saved'),
    );
  }

  PageAct _drop(Strings strings, PreferencesRepository mine, Json one) {
    String word(String key) => memorySay(strings, 'preferences.$key');

    return askAct(
      word('remove'),
      title: word('removeTitle'),
      record: [
        word('kinds.${one['kind']}'),
        isolated(_textOf(strings, one)),
      ].join(strings.isArabic ? '، ' : ', '),
      body: word('removeBody'),
      danger: true,
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => mine.drop(idOf(one['id'])),
      done: word('removed'),
    );
  }
}
