/// One subject of one place's law: what is in force of it over the days of its versions, and one version in full that grips
/// into it, the one being prepared before any other. The rest of them are a line each, and open in its place.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'area_pieces.dart' show SmallWords;
import 'compliance_pieces.dart' show LeadWord;
import 'law_pieces.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show bringIntoView;
import 'source_pieces.dart' show SourceRights;
import 'version_acts.dart';
import 'version_in_full.dart';

class PackScreen extends StatelessWidget {
  const PackScreen({super.key, required this.desk, required this.id, this.version, this.rule});

  final Desk desk;
  final int id;

  /// The version a link names. Otherwise the one being prepared, or the one in force.
  final int? version;

  /// The rule a link was about: its row is brought into view.
  final int? rule;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.trail.pack'),
      load: () async => mapOf((await desk.rules.subject(id))['data']),
      words: () async => true,
      open: (id) => PackScreen(desk: desk, id: id),
      notFound: (title: strings('legal.law.packNotHere'), body: strings('legal.place.notHereBody')),
      hasSides: true,
      regions: (context, subject, _) => [
        _Subject(desk: desk, subject: subject, asked: version, rule: rule),
      ],
    );
  }
}

class _Subject extends StatefulWidget {
  const _Subject({
    required this.desk,
    required this.subject,
    required this.asked,
    required this.rule,
  });

  final Desk desk;
  final Json subject;
  final int? asked;
  final int? rule;

  @override
  State<_Subject> createState() => _SubjectState();
}

class _SubjectState extends State<_Subject> {
  late int? _open = _first();

  List<Json> get _versions => rowsOf(widget.subject['versions']);

  /// The version the open one is held against, where the reader chose another than the server did.
  int? _against;

  /// A version that was just made, opened as soon as the page has it.
  int? _made;

  /// Read again whenever something on the page was changed.
  int _round = 0;

  @override
  void didUpdateWidget(_Subject old) {
    super.didUpdateWidget(old);
    if (identical(old.subject, widget.subject)) return;
    _round++;
    bool isHere(int? version) => _versions.any((one) => idOf(one['id']) == version);
    if (_made case final made? when isHere(made)) {
      _open = made;
      _against = null;
      _made = null;
    }
    if (!isHere(_open)) _open = _first();
  }

  /// Reads the page again, and opens the version that was made where one was.
  Future<void> _changed(Object answer) async {
    if (answer is int) _made = answer;
    await RecordPage.of(context).again();
  }

  /// The piece that holds the open version, brought back under the eye when another is opened from further down.
  final GlobalKey _inFull = GlobalKey();

  void _show(int version) {
    setState(() {
      _open = version;
      _against = null;
    });
    bringIntoView(_inFull);
  }

  Json? get _live => _versions.where((one) => one['is_active'] == true).firstOrNull;

  int? _first() {
    final shown =
        _versions.where((one) => idOf(one['id']) == widget.asked).firstOrNull ??
        _versions.where((one) => mapOf(one['path'])['next'] != null).firstOrNull ??
        _live ??
        _versions.firstOrNull;

    return shown == null ? null : idOf(shown['id']);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isGripped = _open != null && Gripping.isFor(context);

    // On a tablet the other versions stand beside the one that is read.
    return Sides([
      if (isGripped)
        Gripping(above: (grip) => _lead(strings, grip), below: _version)
      else ...[
        _lead(strings),
        if (_open != null) _version(),
      ],
      if (_versions.length > 1 || (_versions.isNotEmpty && widget.desk.keepsSources))
        Aside(
          RowPanel(
            title: strings('legal.source.versions'),
            foot: _fresh(strings),
            children: [for (final version in _versions) _row(strings, version)],
          ),
        ),
      Aside(
        ExplainNotes([
          strings('legal.law.howApproved'),
          strings('legal.law.howTried'),
          strings('legal.law.howBack'),
        ], title: strings('legal.law.howTitle')),
      ),
    ]);
  }

  /// A version after the one that is open, for whoever may write one.
  Widget? _fresh(Strings strings) => widget.desk.keepsSources
      ? ActRow([
          newVersion(
            strings,
            widget.desk,
            widget.subject,
            from: _versions.where((one) => idOf(one['id']) == _open).firstOrNull,
          ),
        ], done: _changed)
      : null;

  /// What holds of this subject today and since when, and under it the days of all its versions.
  Widget _lead(Strings strings, [Cuts? grip]) {
    final subject = widget.subject;
    final formats = formatsOf(context);
    final name = titleIn(strings, subject) ?? '';
    final topic = saidOf(strings, subject['topic_name']);
    final live = _live;
    final since = live?['effective_from'] as String?;
    final isLiveAlone = live != null && idOf(live['id']) != _open;

    return Tile(
      title: name,
      about: together(strings, [
        nameOf(strings, mapOf(subject['jurisdiction'])),
        if (topic != name) topic,
      ]),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              if (subject['test_only'] == true)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: [
                    NewsMark(strings('legal.law.invented')),
                    ProseText(strings('legal.law.inventedMeans'), style: context.type.bodySmall),
                  ],
                ),
              if (since == null)
                LeadWord(saidOf(strings, subject['standing']) ?? '')
              else
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(strings('legal.law.inForceFrom'), style: context.type.bodySmall),
                      MediaQuery.withClampedTextScaling(
                        maxScaleFactor: 1.25,
                        child: Text(
                          // Alone in its line it is not set apart: at this size the sign for that moves it off the edge.
                          formats.date(since),
                          // The day of a long month stays in one line.
                          style:
                              (formats.date(since).length > 12 ? FigureSize.high : FigureSize.lead)
                                  .words(context),
                        ),
                      ),
                    ],
                  ),
                ),
              if (_versions.isEmpty) ...[
                ProseText(strings('legal.law.noVersions'), style: context.type.bodyMedium),
                ?_fresh(strings),
              ],
              ?_days(strings),
              if (live != null || grip != null)
                AboveGrip(
                  grip,
                  child: live == null
                      ? null
                      : Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              strings('legal.law.pathOf', {'name': named(live['version_label'])}),
                              style: context.type.titleMedium,
                            ),
                            SmallWords([
                              strings.plural('legal.law.rules', _rulesIn(live)),
                              if (live['effective_to'] case final String until)
                                daysCovered(strings, null, until),
                            ]),
                            if (isLiveAlone)
                              WordLink.on(
                                strings('legal.law.openPack'),
                                onPressed: () => _show(idOf(live['id'])),
                              ),
                          ],
                        ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  /// A bead on the first day of each version that came into force, a ring on one that is still to begin. One being written
  /// whose day has passed never began, and has neither. Null where fewer than two days are known.
  Widget? _days(Strings strings) {
    final formats = formatsOf(context);
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final starts = [
      for (final one in _versions)
        if (DateTime.tryParse('${one['effective_from']}') case final day?
            when day.isAfter(today) || const {'active', 'superseded'}.contains(one['status']))
          day,
    ]..sort();
    if (starts.isEmpty) return null;
    final from = starts.first;
    final to = starts.last.isAfter(today) ? starts.last : today;
    if (!from.isBefore(to)) return null;
    final isAhead = to.isAfter(today);

    return LifeLine(
      from: from,
      to: to,
      starts: formats.date(isoDay(from)),
      ends: isAhead ? formats.date(isoDay(to)) : strings('legal.when.today'),
      happened: [
        for (final day in starts)
          if (!day.isAfter(today)) day,
      ],
      awaited: [
        for (final day in starts)
          if (day.isAfter(today)) day,
      ],
      on: isAhead && from.isBefore(today) ? today : null,
    );
  }

  static int _rulesIn(Json version) => (version['rule_versions_count'] as num?)?.toInt() ?? 0;

  Widget _version([Cuts? grip]) {
    final open = _open!;
    final subject = widget.subject;
    final held = _versions.firstWhere((one) => idOf(one['id']) == open);

    return KeyedSubtree(
      key: _inFull,
      child: AsyncSection<Json>(
        key: ValueKey((open, _against, _round)),
        called: Strings.of(context)('legal.law.pathOf', {'name': named(held['version_label'])}),
        grip: grip,
        rows: 6,
        load: () => widget.desk.rules.version(idOf(subject['id']), open, against: _against),
        builder: (context, answer) => VersionInFull(
          desk: widget.desk,
          subject: subject,
          detail: mapOf(answer['data']),
          held: held,
          grip: grip,
          rule: widget.rule,
          others: [
            for (final one in _versions)
              if (idOf(one['id']) != open) one,
          ],
          onAgainst: (other) => setState(() => _against = other),
          done: _changed,
        ),
      ),
    );
  }

  /// A version in one line: its name, its days, and how it stands where it is not the one in force.
  Widget _row(Strings strings, Json version) {
    final next = mapOrNull(mapOf(version['path'])['next']);
    final withdrawn = version['withdrawn_at'] != null;
    final isOpen = idOf(version['id']) == _open;

    return EntryRow(
      name: isolated('${version['version_label']}'),
      about: [
        together(strings, [
          version['effective_from'] == null
              ? strings('legal.law.noDay')
              : daysCovered(strings, version['effective_from'], version['effective_to']),
          strings.plural('legal.law.rules', _rulesIn(version)),
        ]),
        if (isOpen && _versions.length > 1)
          strings(
            MediaQuery.sizeOf(context).width >= Sides.window
                ? 'legal.document.versions.open'
                : 'legal.law.shownAbove',
          )
        else if (next != null)
          saidOf(strings, next),
      ].nonNulls.join('\n'),
      figure: NewsMark(
        withdrawn ? strings('legal.law.withdrawn') : saidOf(strings, version['worded']) ?? '',
        isQuiet: true,
      ),
      goesOn: !isOpen,
      onTap: isOpen ? null : () => _show(idOf(version['id'])),
    );
  }
}
