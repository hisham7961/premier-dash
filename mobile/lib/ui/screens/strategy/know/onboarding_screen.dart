/// Getting to know the company: what the records say is confirmed, and what nobody has said yet is asked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart';
import 'know_parts.dart';
import 'know_words.dart';
import 'profile_parts.dart' show papersFor;
import 'statement_form.dart';

/// A question by what it asks for: `identity.legal_name`, `brands`.
String _idOf(Json question) => question['key'] == null
    ? '${question['section']}'
    : '${question['section']}.${question['key']}';

bool _isOpen(Json question) => const ['to_confirm', 'to_answer'].contains(question['state']);

class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  late String? _purpose = widget.at['purpose'];

  /// The question somebody asked for. Without one it is the first that is open.
  late String? _wanted = widget.at['question'];

  final _now = GlobalKey();

  void _open(String? question) {
    setState(() => _wanted = question);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final at = _now.currentContext;
      if (at != null) Scrollable.ensureVisible(at);
    });
  }

  @override
  Widget build(BuildContext context) => KnowPage(
    page: 'strategy.onboarding',
    auth: widget.auth,
    filters: widget.filters,
    parts: (context, desk) => [
      AsyncSection<Json>(
        key: ValueKey(_purpose),
        load: () => desk.repository.questions(purpose: _purpose),
        rows: 8,
        panel: true,
        shape: const LeadShape(),
        builder: (context, answer) => _asked(context, desk, answer),
      ),
    ],
  );

  Widget _asked(BuildContext context, KnowDesk desk, Json answer) {
    final strings = desk.strings;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.onboarding.$key', args);
    final asked = mapOf(answer['data']);
    final questions = rowsOf(asked['questions']);
    final now =
        questions.where((one) => _idOf(one) == _wanted).firstOrNull ??
        questions.where(_isOpen).firstOrNull;
    final at = now == null ? -1 : questions.indexOf(now);
    final following = [
      ...questions.skip(at + 1),
      ...questions.take(at < 0 ? 0 : at),
    ].where(_isOpen).firstOrNull;
    final next = following == null ? null : () => _open(_idOf(following));
    final settled = [...questions.where((one) => one['state'] == 'done')];
    // A settled question may still have findings nobody has confirmed.
    final alsoFound = settled.fold(0, (sum, one) => sum + ((one['waiting'] as int?) ?? 0));
    final groups = [
      for (final group in const ['first', 'then', 'later'])
        (
          group,
          [
            for (final one in questions)
              if (one['state'] != 'done' && one['needed'] == group && !identical(one, now)) one,
          ],
        ),
    ].where((one) => one.$2.isNotEmpty).toList();
    final toKnowledge = desk.tap(context, '/strategy/knowledge');
    // Where nothing was found that waits for a word, reading the records is what brings the page on.
    final hasFound = questions.any((one) => one['state'] == 'to_confirm');
    Widget lead([Cuts? grip]) => _Lead(asked, now, desk: desk, onOpen: _open, grip: grip);

    return Sides([
      KeyedSubtree(
        key: _now,
        child: now == null
            ? lead()
            : Gripping.isFor(context)
            ? Gripping(
                above: lead,
                below: (grip) =>
                    _Answer(now, key: ValueKey(_idOf(now)), desk: desk, onNext: next, grip: grip),
                share: 0.55,
              )
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  lead(),
                  _Answer(now, key: ValueKey(_idOf(now)), desk: desk, onNext: next),
                ],
              ),
      ),
      if (desk.words.mayWrite && !hasFound) _AskTheBooks(desk),
      Aside(
        RowPanel(
          title: t('purpose'),
          beside: _purposePick(context, desk, '${mapOf(answer['meta'])['purpose']}'),
          children: [
            for (final (group, rows) in groups) ...[
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Semantics(
                  header: true,
                  child: Text(
                    t('groups.$group'),
                    style: context.type.labelLarge?.copyWith(color: context.shades.text2),
                  ),
                ),
              ),
              ShortList([for (final one in rows) _row(context, desk, one)], first: 6),
            ],
            if (settled.isNotEmpty)
              FoldRow(
                name: t('groups.done'),
                lead: PointLight(context.hues.teal),
                about: alsoFound > 0
                    ? desk.strings.plural('strategy.know.onboarding.waits', alsoFound)
                    : null,
                figureText: formatsOf(context).count(settled.length),
                within: (context) =>
                    Column(children: [for (final one in settled) _row(context, desk, one)]),
              ),
            if (toKnowledge != null)
              EntryRow(name: t('toKnowledge'), goesOn: true, onTap: toKnowledge),
          ],
        ),
      ),
      if (desk.words.mayWrite && hasFound) _AskTheBooks(desk),
    ]);
  }

  /// A question that is still to come, or was settled, by its state.
  Widget _row(BuildContext context, KnowDesk desk, Json one) => EntryRow(
    name: sentenceOf(desk.strings, one['ask']) ?? '',
    lead: PointLight(hueOfQuestion(one['state'], context.hues)),
    about: switch (one['waiting']) {
      final int waits when waits > 0 => desk.strings.plural(
        'strategy.know.onboarding.waits',
        waits,
      ),
      _ when one['state'] == 'done' => null,
      _ => desk.strings('strategy.know.onboarding.states.${one['state']}'),
    },
    onTap: () => _open(_idOf(one)),
  );

  /// What the questions are put in order for.
  Widget _purposePick(BuildContext context, KnowDesk desk, String chosen) {
    final all = desk.words.optionsOf('purposes');
    final title = desk.strings('strategy.know.onboarding.purpose');

    return ScopePick(
      label: title,
      value: all.where((one) => one.$1 == chosen).firstOrNull?.$2 ?? chosen,
      onTap: () => openSheet<void>(
        context,
        title: title,
        about: desk.strings('strategy.know.onboarding.purposeHint'),
        fits: all.length < 9,
        builder: (sheet) => Choices<String>(
          choices: [for (final (key, name, _) in all) (key, name, null)],
          chosen: chosen,
          onChoose: (key) {
            Navigator.pop(sheet);
            setState(() {
              _purpose = key;
              _wanted = null;
            });
          },
        ),
      ),
    );
  }
}

/// Settled is teal, what was found and waits for a word amber. An outline was not answered, and what nobody knows is mute.
HueStep? hueOfQuestion(Object? state, Spectrum hues) => switch (state) {
  'done' => hues.teal,
  'to_confirm' => hues.amber,
  'not_known' => hues.mute,
  _ => null,
};

/// The question itself, and over it all of them as one run: a press on one brings it up.
class _Lead extends StatelessWidget {
  const _Lead(this.asked, this.now, {required this.desk, required this.onOpen, this.grip});

  final Json asked;

  /// Null where every question is settled.
  final Json? now;
  final KnowDesk desk;
  final ValueChanged<String?> onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = desk.strings;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.onboarding.$key', args);
    final formats = formatsOf(context);
    final questions = rowsOf(asked['questions']);
    final now = this.now;
    final at = now == null ? -1 : questions.indexWhere((one) => _idOf(one) == _idOf(now));
    final isTurned = Directionality.of(context) == TextDirection.rtl;
    int turned(int place) => isTurned ? questions.length - 1 - place : place;
    final done = t('done', {
      'done': formats.count(shareOf(asked['done']) ?? 0),
      'of': formats.count(shareOf(asked['of']) ?? 0),
    });

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(done, style: context.type.titleSmall),
            if (questions.isNotEmpty)
              ExcludeSemantics(
                child: Finger(
                  count: questions.length,
                  chosen: at < 0 ? null : turned(at),
                  onChoose: (place) => onOpen(_idOf(questions[turned(place)])),
                  child: SizedBox(
                    height: Space.seven,
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      spacing: questions.length > 30 ? 1 : 3,
                      children: [
                        for (final (place, one) in questions.indexed)
                          Expanded(child: _piece(context, one, isNow: place == at)),
                      ],
                    ),
                  ),
                ),
              ),
            const SizedBox(height: Space.one),
            if (now == null) ...[
              LargeSentence(t('finished'), style: context.type.headlineMedium),
              ProseText(t('finishedNote')),
              if (desk.tap(context, '/strategy/knowledge?tab=version') case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(t('toVersion'), kind: ActKind.bone, onPressed: open),
                ),
            ] else ...[
              Text(
                desk.words.nameOf('sections', now['section']) ?? '',
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
              LargeSentence(
                sentenceOf(strings, now['ask']) ?? '',
                style: context.type.headlineLarge,
              ),
              // It stands in the foot, beside what grips into it.
              Container(
                constraints: BoxConstraints(minHeight: grip == null ? 0 : 62),
                alignment: AlignmentDirectional.bottomStart,
                padding: EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0),
                child: ProseText(
                  sentenceOf(strings, now['why']) ?? '',
                  style: context.type.bodySmall,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _piece(BuildContext context, Json one, {required bool isNow}) {
    final hue = hueOfQuestion(one['state'], context.hues);

    return Container(
      height: isNow ? Space.seven : Space.five,
      decoration: BoxDecoration(
        color: isNow ? context.shades.text : hue?.hue ?? context.hues.track,
        borderRadius: BorderRadius.circular(Space.one),
      ),
    );
  }
}

/// Reads what the records of the company say, and tells what was found.
class _AskTheBooks extends StatefulWidget {
  const _AskTheBooks(this.desk);

  final KnowDesk desk;

  @override
  State<_AskTheBooks> createState() => _AskTheBooksState();
}

class _AskTheBooksState extends State<_AskTheBooks> with Acts {
  Json? _found;

  Future<void> _look() => act(() async {
    final found = await widget.desk.repository.look();
    if (!mounted) return;
    setState(() => _found = found);
    await SectionedPage.refresh(context);
  });

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) =>
        Strings.of(context)('strategy.know.look.$key', args);
    final found = _found;

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          ProseText(t('note'), style: context.type.bodyMedium),
          if (found != null && !busy) ...[
            Semantics(
              liveRegion: true,
              child: ProseText(
                t((shareOf(found['new']) ?? 0) > 0 ? 'found' : 'nothingNew', {
                  'new': formats.count(shareOf(found['new'])),
                  'known': formats.count(shareOf(found['known'])),
                }),
                style: context.type.titleSmall,
              ),
            ),
            SaidLines(found['could_not'], title: t('couldNot')),
          ],
          if (busy) Semantics(liveRegion: true, child: ProseText(t('waits'))),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          Act(t('act'), onPressed: busy ? null : _look),
        ],
      ),
    );
  }
}

/// What was found for the question that is open, what is confirmed already, and the answer. On lime where this reader can
/// settle it.
class _Answer extends StatelessWidget {
  const _Answer(this.question, {super.key, required this.desk, required this.onNext, this.grip});

  final Json question;
  final KnowDesk desk;

  /// Null where no other is open.
  final VoidCallback? onNext;
  final Cuts? grip;

  String get _section => '${question['section']}';

  ({String path, String page})? get _register => registersOf[_section];

  /// Addresses and words are in one register and are two questions.
  bool _isMine(Json row) {
    if (_section == 'assets' || _section == 'aliases') {
      return isAWord(row['kind']) == (_section == 'aliases');
    }
    final key = question['key'];

    return _register != null ||
        key == null ||
        row['key'] == key ||
        '${row['key']}'.startsWith('$key-');
  }

  Future<({List<Json> confirmed, List<Json> proposed})> _said() async {
    final of = {if (_register == null) 'section': _section};
    final [proposed, confirmed] = await Future.wait([
      for (final state in const ['proposed', 'confirmed'])
        desk.repository.list(_register?.path ?? 'facts', {'state': state, ...of}, 1),
    ]);

    return (
      confirmed: rowsOf(confirmed['data']).where(_isMine).toList(),
      proposed: rowsOf(proposed['data']).where(_isMine).toList(),
    );
  }

  String get _opens => switch (_register?.path) {
    'brands' => '/strategy/brands/',
    'offers' => '/strategy/brands?tab=offers&offer=',
    'assets' => '/strategy/assets?asset=',
    _ => '/strategy/knowledge?fact=',
  };

  Future<void> _say(BuildContext context) async {
    final papers = await papersFor(desk);
    if (!context.mounted) return;
    final said = await askStatement(
      context,
      StatementForm(desk.words, section: _section, key: question['key'] as String?, papers: papers),
      send: desk.repository.say,
    );
    if (said == null || !context.mounted) return;
    await settledOn(context, desk.strings('strategy.know.form.added'));
    // A question that takes one answer is settled by it.
    if (question['key'] != null) onNext?.call();
  }

  String _nameOf(Json row) => _register == null
      ? desk.words.of(row).text ?? desk.strings('strategy.parts.notKnown')
      : isolated(row['address'] == null ? desk.words.named(row) ?? '' : '${row['address']}');

  String? _aboutOf(Json row) {
    final words = desk.words;
    if (_register == null) {
      final said = words.of(row);

      return words.together([said.title, ...said.notes]);
    }

    return words.together([
      words.nameOf(_section == 'offers' ? 'offer_kinds' : 'asset_kinds', row['kind']),
      if (row['address'] != null) words.named(row),
      if (row['sku'] != null) isolated('${row['sku']}'),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final words = desk.words;
    final state = question['state'];
    String t(String key) => desk.strings('strategy.know.onboarding.$key');
    final takesOne = question['key'] != null;
    final asks =
        words.mayWrite &&
        _register == null &&
        !(takesOne && (state == 'done' || state == 'to_confirm'));
    final may = _register == null ? words.mayWrite : words.mayDecide(_register!.path);
    final nobody = words.mayWrite && question['unknown_key'] != null && _isOpen(question);
    final isTheirs = may && _isOpen(question) && (state == 'to_confirm' || asks);

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(switch (state) {
                'to_confirm' => t('isItSo'),
                'done' => t('saidAlready'),
                _ => t('states.$state'),
              }, style: context.type.titleMedium),
            ),
            AsyncSection<({List<Json> confirmed, List<Json> proposed})>(
              load: _said,
              builder: (context, said) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  for (final one in said.proposed.take(_shown)) _found(context, one, may: may),
                  if (said.proposed.length > _shown)
                    FoldRow(
                      name: t('seeAll'),
                      figureText: formatsOf(context).count(said.proposed.length),
                      within: (context) => Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: Space.four,
                        children: [
                          for (final one in said.proposed.skip(_shown))
                            _found(context, one, may: may),
                        ],
                      ),
                    ),
                  if (state == 'not_known') ProseText(t('notKnown')),
                  if (asks)
                    ActBar(
                      first: PageAct.asking(
                        t(takesOne || said.confirmed.isEmpty ? 'answer' : 'another'),
                        _say,
                      ),
                    ),
                  if (said.confirmed.isNotEmpty) _confirmed(context, said.confirmed),
                  if (_register case final register?)
                    if (desk.tap(context, register.page) case final open?)
                      WordLink.on(t('toRegister'), onPressed: open),
                  if (_register != null && may) const EnteredOnTheWeb(),
                  if (!may) ProseText(t('mayNot')),
                ],
              ),
            ),
            if (nobody || onNext != null)
              ActBar(
                firm: false,
                isEven: true,
                others: [
                  if (nobody)
                    PageAct(t('nobody'), (_) async {
                      await desk.repository.nobodyKnows(_section, question['unknown_key']);
                      onNext?.call();

                      return desk.strings('strategy.know.form.added');
                    }),
                  if (onNext case final next?)
                    PageAct.asking(t(state == 'done' ? 'next' : 'later'), (_) async => next()),
                ],
              ),
          ],
        ),
      ),
    );
  }

  /// So many findings stand open; the others lie under one row.
  static const int _shown = 3;

  /// What the records say, where it was found, and whether it is so.
  Widget _found(BuildContext context, Json one, {required bool may}) {
    final strings = desk.strings;
    final open = desk.tap(context, '$_opens${one['id']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LargeSentence(_nameOf(one), style: context.type.headlineSmall),
        ProseText(
          desk.words.together([
            _aboutOf(one),
            ...sentencesOf(strings, [
              ?one['found_as'],
              ...listOf(one['why']),
              ...listOf(one['supported_by']),
            ]),
            if (one['last_found_on'] case final String day)
              strings('strategy.know.says.foundOn', {'day': formatsOf(context).date(day)}),
          ]),
          style: context.type.bodySmall,
        ),
        if (may)
          IsItSo(
            desk: desk,
            register: _register?.path ?? 'facts',
            id: idOf(one['id']),
            isEven: true,
          ),
        if (open != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(strings('strategy.know.fact.open'), onPressed: open),
          ),
      ],
    );
  }

  Widget _confirmed(BuildContext context, List<Json> rows) {
    String t(String key) => desk.strings('strategy.know.onboarding.$key');
    final all = desk.tap(context, _register?.page ?? '/strategy/knowledge');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (question['state'] != 'done')
          Semantics(header: true, child: Text(t('saidAlready'), style: context.type.titleSmall)),
        for (final one in rows.take(5))
          EntryRow(
            name: _nameOf(one),
            about: _aboutOf(one),
            goesOn: true,
            onTap: desk.tap(context, '$_opens${one['id']}'),
          ),
        if (rows.length > 5 && all != null) WordLink.on(t('seeAll'), onPressed: all),
      ],
    );
  }
}
