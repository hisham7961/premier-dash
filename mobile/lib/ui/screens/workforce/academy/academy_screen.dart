/// Who may do what here because they showed it. Everybody of the office stands side by side with the skills they are
/// there for; what waits for the reader grips into them; whoever was tested is a row, and whoever never was is a face.
/// Progress is skills passed for, and nothing else is counted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../parts/moments.dart' show dayOf;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'academy_drawings.dart';
import 'academy_words.dart';

class AcademyScreen extends StatelessWidget {
  const AcademyScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.academy',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<Json>(
        load: AcademyRepository(office.desk).overview,
        rows: 7,
        panel: true,
        builder: (context, told) => _Office(
          told,
          tap: (link) => anywhere(context, link, auth: auth, filters: filters),
        ),
      ),
    ],
  );
}

/// How one of them stands by the test that counts, which need not be the last, as the server says it.
enum _Stands { shown, partly, notShown, never }

class _One {
  _One(this.row)
    : holds = mapOf(row['holds']),
      trial = mapOrNull(row['trial']),
      of = countIn(row['skills']);

  final Json row;
  final Json holds;
  final Json? trial;
  final int of;

  late final List<Json> covers = rowsOf(holds['covers']);
  int get shown => covers.length;
  Somebody? get who => Somebody.from(row['employee']);
  String get to => '/workforce/academy/employees/${mapOf(row['employee'])['id']}';

  _Stands get stands => holds['passed'] == true
      ? _Stands.shown
      : covers.isNotEmpty
      ? _Stands.partly
      : trial != null || holds['was_tried'] == true
      ? _Stands.notShown
      : _Stands.never;
}

class _Office extends StatefulWidget {
  const _Office(this.told, {required this.tap});

  final Json told;
  final Tap tap;

  @override
  State<_Office> createState() => _OfficeState();
}

class _OfficeState extends State<_Office> {
  int _at = 0;

  /// Those who showed something first, and in each kind whoever is there for most.
  late List<_One> _all = _ordered();

  List<_One> _ordered() => [for (final row in rowsOf(widget.told['data'])) _One(row)]
    ..sort((a, b) {
      final kind = a.stands.index.compareTo(b.stands.index);
      if (kind != 0) return kind;
      final shown = b.shown.compareTo(a.shown);

      return shown != 0 ? shown : b.of.compareTo(a.of);
    });

  @override
  void didUpdateWidget(_Office old) {
    super.didUpdateWidget(old);
    if (old.told == widget.told) return;
    _all = _ordered();
    _at = _at.clamp(0, _all.isEmpty ? 0 : _all.length - 1);
  }

  Json get _meta => mapOf(widget.told['meta']);
  Json get _counts => mapOf(_meta['counts']);

  static String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
      academySay(strings, 'overview.$key', args);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tested = [
      for (final one in _all)
        if (one.stands != _Stands.never) one,
    ];
    final never = [
      for (final one in _all)
        if (one.stands == _Stands.never) one,
    ];
    final waits = [
      for (final (key, count, to) in const [
        ('toRead', 'materials_to_read', '/workforce/academy/materials'),
        ('remarks', 'feedback_open', '/workforce/academy/feedback?state=open'),
        ('lessons', 'lessons_open', '/workforce/lessons'),
      ])
        if (countIn(_counts[count]) case final n when n > 0) (key, n, widget.tap(to)),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WhileUnderWay(isOn: countIn(_counts['under_way']) > 0),
        Sides([
          if (_all.isEmpty) _nobody(context, strings),
          if (_all.isNotEmpty)
            if (waits.isNotEmpty && Gripping.isFor(context))
              Gripping(
                above: (grip) => _towers(context, strings, grip),
                below: (grip) => _waiting(strings, waits, grip),
              )
            else ...[
              _towers(context, strings),
              if (waits.isNotEmpty) _waiting(strings, waits),
            ],
          if (_all.isEmpty && waits.isNotEmpty) _waiting(strings, waits),
          if (tested.isNotEmpty) _tested(context, strings, tested),
          if (never.isNotEmpty) Aside(_Faces(never, tap: widget.tap)),
          _shelves(context, strings),
        ]),
      ],
    );
  }

  Widget _nobody(BuildContext context, Strings strings) => Tile(
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Blank(
        title: _word(strings, 'none'),
        sign: Signs.people,
        act: switch (widget.tap('/workforce/studio/new')) {
          final open? => Act(_word(strings, 'bring'), kind: ActKind.main, onPressed: open),
          null => null,
        },
      ),
    ),
  );

  Widget _towers(BuildContext context, Strings strings, [Cuts? grip]) => Tile(
    title: _word(strings, 'skyline'),
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => InHue(
        (hues) => hues.teal,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _WhoStands(_all[_at], onOpen: widget.tap(_all[_at].to)),
            const SizedBox(height: Space.four),
            SkillTowers(
              [for (final one in _all) (shown: one.shown, of: one.of)],
              chosen: _at,
              onChoose: (at) => setState(() => _at = at),
            ),
            const SizedBox(height: Space.three),
            // The foot of the piece keeps half of its width where the next one grips into it.
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: grip == null ? 0 : 48),
                child: Wrap(
                  spacing: Space.four,
                  runSpacing: Space.two,
                  children: [
                    _Key(academySay(strings, 'employee.may'), isHeld: true),
                    _Key(academySay(strings, 'employee.not'), isHeld: false),
                    for (final (key, count) in const [('underWay', 'under_way'), ('due', 'due')])
                      if (countIn(_counts[count]) case final n when n > 0)
                        NewsMark(
                          academyMany(strings, 'overview.$key', n),
                          news: key == 'due' ? News.watch : News.calm,
                        ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    ),
  );

  /// What waits for whoever keeps the academy. Whoever may do nothing of it reads the same on plain ground.
  Widget _waiting(Strings strings, List<(String, int, VoidCallback?)> waits, [Cuts? grip]) {
    final may = mapOf(_meta['may']);
    final isMine = may['teach'] == true || may['keep_lessons'] == true;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      padding: const EdgeInsets.fromLTRB(20, 18, 20, Space.two),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (grip == null)
              Headline(_word(strings, 'waits'))
            else
              BesideGrip(grip, child: Headline(_word(strings, 'waits'))),
            const SizedBox(height: Space.two),
            for (final (key, n, open) in waits)
              _Waits(n, academyMany(strings, 'overview.said.$key', n), onOpen: open),
          ],
        ),
      ),
    );
  }

  Widget _tested(BuildContext context, Strings strings, List<_One> tested) => RowPanel(
    title: _word(strings, 'tested'),
    children: [
      for (final one in tested)
        FoldRow(
          lead: WhoFace(one.who!, size: 44, isMarked: false),
          name: isolated(one.who!.name(strings)),
          about: _until(context, one) ?? one.who!.title(strings),
          state: _news(strings, one),
          figureText: one.of == 0 ? null : '${one.shown} / ${one.of}',
          // Why nothing counts for it is what its line is opened for.
          isOpen: one.stands == _Stands.notShown,
          within: (context) => _ofOne(context, strings, one),
        ),
    ],
  );

  /// Only what is not as it should be has a word.
  NewsMark? _news(Strings strings, _One one) => switch (one) {
    _One(stands: _Stands.notShown, :final trial?)
        when !const {'passed', 'passed_in_part'}.contains(mapOf(trial['verdict'])['key']) =>
      newsMark(strings, 'verdict', trial['verdict']),
    _One(stands: _Stands.notShown) => NewsMark(_word(strings, 'testAgain'), news: News.watch),
    _One(:final holds, :final row) when holds['ran_out'] == true || row['is_due'] == true =>
      NewsMark(_word(strings, 'testAgain'), news: News.watch),
    _ => null,
  };

  String? _until(BuildContext context, _One one) => switch (one.holds['holds_until']) {
    final Object day => _word(
      Strings.of(context),
      one.holds['ran_out'] == true
          ? 'ranOut'
          : one.row['is_due'] == true
          ? 'dueSoon'
          : 'until',
      {'day': dayOf(context, day)},
    ),
    null => null,
  };

  Widget _ofOne(BuildContext context, Strings strings, _One one) {
    final (holds, trial) = (one.holds, one.trial);
    final wasTried = holds['was_tried'] == true;
    final last = trial != null && wasTried && trial['id'] != holds['trial_id'] ? trial : null;
    // What keeps it from more: the reason of the last test, and otherwise why no test counts.
    final ofTheLast =
        trial != null && (trial['passed'] == false || mapOf(trial['state'])['key'] == 'not_run')
        ? wordOf(strings, trial['why'])
        : null;
    final (was, now) = (mapOrNull(holds['version']), mapOrNull(one.row['version']));
    final about = [
      if (one.who!.title(strings) case final title?) isolated(title),
      // The role is told where the office calls the employee something else.
      if (mapOf(one.row['role'])['name'] case {'en': final name}
          when name != mapOf(one.row['employee'])['title'])
        namedWord(strings, one.row['role']),
      if (ownWords(strings, mapOrNull(one.row['department'])) case final String name)
        isolated(name),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        if (about.isNotEmpty) Quiet(together(strings, about)),
        if (one.covers.isNotEmpty)
          InHue(
            (hues) => hues.teal,
            child: NamesHeld([for (final skill in one.covers) namedWord(strings, skill)]),
          ),
        for (final said in [
          if (one.of == 0) _word(strings, 'noSkills'),
          if (one.of > 0 && one.shown == 0) _word(strings, 'mayNothing'),
          if (one.of > one.shown) academyMany(strings, 'overview.missing', one.of - one.shown),
          ?(ofTheLast ?? (trial == null ? null : wordOf(strings, holds['why']))),
          if (last != null)
            _word(strings, 'last', {'said': wordOf(strings, last['verdict']) ?? ''}),
          if (was != null && now != null && was['id'] != now['id'])
            _word(strings, 'ofVersion', {'was': was['number'], 'now': now['number']}),
        ])
          Quiet(said),
        if (widget.tap(one.to) case final open?)
          WordLink.on(_word(strings, 'open'), onPressed: open),
      ],
    );
  }

  /// The ways on, each with how much of it is in use.
  Widget _shelves(BuildContext context, Strings strings) {
    final shelves = [
      for (final (page, count, to) in const [
        ('materials', 'materials', '/workforce/academy/materials'),
        ('exercises', 'exercises', '/workforce/academy/exercises'),
        ('lessons', 'lessons', '/workforce/lessons'),
        ('feedback', null, '/workforce/academy/feedback'),
      ])
        if (widget.tap(to) case final open?)
          EntryRow(
            name: academySay(strings, 'pages.$page'),
            figureText: count == null
                ? null
                : _counts[count] == null
                ? strings('strategy.parts.notKnown')
                : '${_counts[count]}',
            goesOn: true,
            onTap: open,
          ),
    ];

    return shelves.isEmpty
        ? const SizedBox.shrink()
        : RowPanel(title: strings('workforce.phone.academy.inUse'), children: shelves);
  }
}

/// Whom the finger stands on: the face, the name, and how many of its skills it has shown.
class _WhoStands extends StatelessWidget {
  const _WhoStands(this.one, {this.onOpen});

  final _One one;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = one.who!;

    return Semantics(
      liveRegion: true,
      button: onOpen != null,
      child: InkWell(
        onTap: onOpen,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 72),
          child: Row(
            spacing: Space.four,
            children: [
              WhoFace(who, size: 64),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      one.of == 0
                          ? academySay(strings, 'overview.noSkills')
                          : strings.plural('workforce.academy.overview.towerSays', one.of, {
                              'shown': one.shown,
                              'n': one.of,
                            }),
                      style: one.of == 0 ? context.type.bodyMedium : FigureSize.head.style(context),
                    ),
                    const SizedBox(height: Space.one),
                    Text(
                      together(strings, [
                        isolated(who.name(strings)),
                        if (who.title(strings) case final title?) isolated(title),
                      ]),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ],
                ),
              ),
              if (onOpen != null) Icon(Signs.onward, size: 18, color: context.shades.text2),
            ],
          ),
        ),
      ),
    );
  }
}

/// One of the two marks of the towers, with its word.
class _Key extends StatelessWidget {
  const _Key(this.word, {required this.isHeld});

  final String word;
  final bool isHeld;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      Container(
        width: 14,
        height: 8,
        decoration: BoxDecoration(
          color: isHeld ? InHue.of(context).hue : null,
          borderRadius: BorderRadius.circular(Corner.mark),
          border: isHeld ? null : Border.all(color: context.shades.text2),
        ),
      ),
      Flexible(
        child: Text(word, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ),
    ],
  );
}

/// How many of one kind wait, and the way to them.
class _Waits extends StatelessWidget {
  const _Waits(this.count, this.what, {this.onOpen});

  final int count;
  final String what;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) => InkWell(
    onTap: onOpen,
    borderRadius: BorderRadius.circular(Corner.small),
    child: ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 52),
      child: Row(
        spacing: Space.three,
        children: [
          ConstrainedBox(
            constraints: const BoxConstraints(minWidth: 30),
            child: Text('$count', style: FigureSize.high.style(context)),
          ),
          Expanded(child: Text(what, style: context.type.bodyLarge)),
          if (onOpen != null) const Icon(Signs.onward, size: 18),
        ],
      ),
    ),
  );
}

/// Whoever was never tested, as faces: what is true of all of them is said once, and a press opens what one can do.
class _Faces extends StatefulWidget {
  const _Faces(this.people, {required this.tap});

  final List<_One> people;
  final Tap tap;

  @override
  State<_Faces> createState() => _FacesState();
}

class _FacesState extends State<_Faces> {
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: academyMany(strings, 'overview.said.neverTried', widget.people.length),
      beside: Text('${widget.people.length}', style: FigureSize.head.style(context)),
      child: LayoutBuilder(
        builder: (context, room) {
          final least = MediaQuery.textScalerOf(context).scale(12) * 8;
          final across = (room.maxWidth / least).floor().clamp(2, 6);
          final few = across * 2;
          final isLong = widget.people.length > few + across;
          final shown = isLong && !_isWhole ? widget.people.take(few) : widget.people;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Quiet(academySay(strings, 'overview.neverNote')),
              Wrap(
                runSpacing: Space.four,
                children: [
                  for (final one in shown)
                    SizedBox(
                      width: room.maxWidth / across,
                      child: _Face(one, onOpen: widget.tap(one.to)),
                    ),
                ],
              ),
              if (isLong)
                Act(
                  _isWhole
                      ? strings('workforce.phone.academy.fewer')
                      : strings('workforce.phone.academy.allOf', {'n': widget.people.length}),
                  isWide: true,
                  onPressed: () => setState(() => _isWhole = !_isWhole),
                ),
            ],
          );
        },
      ),
    );
  }
}

class _Face extends StatelessWidget {
  const _Face(this.one, {this.onOpen});

  final _One one;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = one.who!;

    return MergeSemantics(
      child: InkWell(
        onTap: onOpen,
        borderRadius: BorderRadius.circular(Corner.small),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: Space.one),
          child: Column(
            spacing: Space.one,
            children: [
              WhoFace(who, size: 56, isMarked: false),
              const SizedBox(height: Space.one),
              Text(
                isolated(who.name(strings)),
                textAlign: TextAlign.center,
                style: context.type.labelLarge,
              ),
              if (who.title(strings) case final title?)
                Text(
                  isolated(title),
                  textAlign: TextAlign.center,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
