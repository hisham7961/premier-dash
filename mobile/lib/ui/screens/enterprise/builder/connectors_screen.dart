/// What the connectors written here bring, and whether one of them waits for this reader.
///
/// Each that is in force is a cable with a strand to every kind of data it reads. A version that waits for a second person
/// is the same cable in dashes, on lime and before the others where this reader decides. What somebody is writing on the
/// web stands under them, and the earlier versions are folded.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/builder_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../trust/trust_words.dart' show namedIn, wordsOf;
import 'builder_parts.dart';

class ConnectorsScreen extends StatelessWidget {
  const ConnectorsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.connectors',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        key: ValueKey('${subject.desk}connectors'),
        rows: 6,
        panel: true,
        load: BuilderRepository(subject.desk).all,
        builder: (context, told) => _Connectors(
          told,
          company: subject.companies.single['id'],
          auth: auth,
          filters: filters,
        ),
      ),
    ],
  );
}

class _Connectors extends StatelessWidget {
  const _Connectors(this.told, {required this.company, required this.auth, required this.filters});

  final Json told;
  final Object? company;
  final AuthController auth;
  final FiltersController filters;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('enterprise.builder.list.$key', args);

  VoidCallback? _link(BuildContext context, String path) =>
      enterpriseLink(context, '$path?entity=$company', auth: auth, filters: filters);

  VoidCallback? _open(BuildContext context, Json one) =>
      _link(context, '/enterprise/connectors/written/${one['id']}');

  static String _nameOf(Strings strings, Json one) => isolated(namedIn(strings, one['names']));

  static List<String> _kindsOf(Strings strings, Json one) => [
    for (final set in rowsOf(one['datasets'])) wordsOf(strings, set['label']),
  ];

  /// That it is shared, whose it is, or what is wrong with how it is shared.
  String? _whose(BuildContext context, Json one) => one['is_own'] != true
      ? _t(context, 'ofAnother')
      : one['shared_says'] != null
      ? wordsOf(Strings.of(context), one['shared_says'])
      : one['is_shared'] == true
      ? _t(context, 'shared')
      : null;

  @override
  Widget build(BuildContext context) {
    final versions = rowsOf(told['data']);
    final writing = rowsOf(told['writing']);
    final seesWriting = mapOf(told['meta'])['sees_writing'] == true;
    if (versions.isEmpty && writing.isEmpty) return _never(context);

    List<Json> those(bool Function(Object? state) fits) => [
      for (final one in versions)
        if (fits(one['state'])) one,
    ];
    final inForce = those((state) => state == 'in_force');
    final earlier = those((state) => state != 'waiting' && state != 'in_force');
    final waiting = those((state) => state == 'waiting');
    final mine = waiting.where((one) => isForMe(auth, one)).firstOrNull;
    final first = mine ?? waiting.firstOrNull;
    final others = [
      for (final one in waiting)
        if (!identical(one, first)) one,
    ];

    Widget lead(Cuts? grip) => _inForce(context, inForce, grip);
    Widget next(Cuts? grip) => _waiting(context, first!, others, isMine: mine != null, grip: grip);
    final pair = mine != null ? (next, lead) : (lead, next);

    return Sides.led([
      if (first == null)
        lead(null)
      else if (Gripping.isFor(context))
        Gripping(above: pair.$1, below: pair.$2)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [pair.$1(null), pair.$2(null)],
        ),
      if (seesWriting) _writing(context, writing),
      if (earlier.isNotEmpty)
        RowPanel(
          children: [
            FoldRow(
              key: const ValueKey('connectors.earlier'),
              name: Strings.of(context).plural('enterprise.builder.list.earlier', earlier.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in earlier) _row(context, one)],
              ),
            ),
          ],
        ),
    ]);
  }

  /// Nothing was ever written: what it would be for, who begins one and where, and what is ready meanwhile.
  Widget _never(BuildContext context) {
    final strings = Strings.of(context);
    final toCatalogue = _link(context, '/enterprise/integrations/catalogue');
    final mayWrite = mapOf(told['meta'])['may_write'] == true;

    return LeadWords(
      _t(context, 'never'),
      name: strings('enterprise.builder.pages.connectors'),
      about: [
        _t(context, 'says'),
        if (!mayWrite) _t(context, 'whoBegins'),
        strings('enterprise.builder.phone.onTheWeb'),
      ].join(' '),
      act: toCatalogue == null
          ? null
          : Act(strings('enterprise.hub.messages.toCatalogue'), onPressed: toCatalogue),
    );
  }

  Widget _inForce(BuildContext context, List<Json> all, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(_t(context, 'inForce'))),
          if (all.isEmpty)
            Text(_t(context, 'noneInForce'), style: FigureSize.head.words(context))
          else
            for (final (nth, one) in all.indexed)
              Padding(
                padding: EdgeInsets.only(top: nth == 0 ? 0 : Space.three),
                child: _plug(context, one, goesOn: true),
              ),
          if (grip?.bottomEnd != null) AboveGrip(grip),
        ],
      ),
    ),
  );

  /// A connector as its cable: what it is called, who wrote it and why, and what it reads.
  Widget _plug(BuildContext context, Json one, {bool goesOn = false}) {
    final strings = Strings.of(context);
    final open = goesOn ? _open(context, one) : null;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final cable = Cable(
      as: one['state'] == 'waiting' ? Plugged.waits : Plugged.whole,
      head: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.one,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              Expanded(child: Text(_nameOf(strings, one), style: FigureSize.head.words(context))),
              if (open != null) Icon(Signs.onward, size: 20, color: context.shades.text3),
            ],
          ),
          Text(_t(context, 'version', {'n': '${one['version']}'}), style: quiet),
          if (one['written_by'] case final who?)
            Text(byWhom(context, who, one['written_at']), style: quiet),
          if (_whose(context, one) case final whose?) Text(whose, style: quiet),
          if (one['because'] case final because?) WhyWritten(because),
        ],
      ),
      ends: [for (final kind in _kindsOf(strings, one)) Text(kind, style: context.type.titleSmall)],
    );

    return open == null
        ? cable
        : Semantics(
            button: true,
            child: InkWell(
              key: ValueKey('connector.${one['id']}'),
              borderRadius: BorderRadius.circular(Corner.inner),
              onTap: open,
              child: cable,
            ),
          );
  }

  Widget _waiting(
    BuildContext context,
    Json first,
    List<Json> others, {
    required bool isMine,
    Cuts? grip,
  }) => Tile(
    rank: isMine ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final approvals = approvalsLink(context, company, auth: auth, filters: filters);
        final open = _open(context, first);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_t(context, isMine ? 'waitsForYou' : 'waiting'))),
            _plug(context, first),
            Text(_t(context, 'waitingSays')),
            if (open != null)
              Act(
                _t(context, 'readFirst'),
                key: const ValueKey('connectors.read'),
                kind: isMine ? ActKind.main : ActKind.usual,
                isWide: true,
                onPressed: open,
              ),
            if (others.isNotEmpty) ...[
              Text(_t(context, 'alsoWait'), style: context.type.titleSmall),
              for (final one in others) _row(context, one, saysState: false),
            ],
            // The foot of the piece, where the other one may grip into it: short, and never the words of a version.
            AboveGrip(
              grip,
              child: approvals == null
                  ? null
                  : Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: WordLink.on(
                        strings('legal.shared.openApprovals'),
                        onPressed: () => approvals(),
                      ),
                    ),
            ),
          ],
        );
      },
    ),
  );

  /// A version among others: what it reads, who wrote it and why, and how it ended.
  Widget _row(BuildContext context, Json one, {bool saysState = true}) {
    final strings = Strings.of(context);
    final ended = one['state'] == 'refused' || one['state'] == 'stopped';

    return EntryRow(
      key: ValueKey('version.${one['id']}'),
      name: _t(context, 'versionOf', {'name': _nameOf(strings, one), 'n': '${one['version']}'}),
      about: formatsOf(context).facts([
        ..._kindsOf(strings, one),
        if (one['written_by'] case final who?) byWhom(context, who, one['written_at']),
        ?_whose(context, one),
      ]),
      state: saysState
          ? NewsMark(wordsOf(strings, one['state_label']), news: ended ? News.critical : News.calm)
          : null,
      beneath: switch (one['because']) {
        final because? => WhyWritten(because),
        _ => null,
      },
      goesOn: true,
      onTap: _open(context, one),
    );
  }

  Widget _writing(BuildContext context, List<Json> papers) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _t(context, 'writing'),
      about: papers.isEmpty ? _t(context, 'noneWritten') : null,
      foot: Text(
        strings('enterprise.builder.phone.onTheWeb'),
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      ),
      children: [
        for (final one in papers)
          EntryRow(
            name: _nameOf(strings, one),
            about: formatsOf(context).facts([
              wordsOf(strings, one['came_from']),
              if (one['follows'] != null) _t(context, 'follows', {'n': '${one['follows']}'}),
              if (one['by'] case final who?) byWhom(context, who, one['changed_at']),
            ]),
            // That it is being written is the name of the piece.
            state: one['state'] == 'open' ? null : NewsMark(wordsOf(strings, one['state_label'])),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                if (_kindsOf(strings, one) case final kinds when kinds.isNotEmpty)
                  Text(formatsOf(context).facts(kinds), style: context.type.bodySmall),
                if (idOf(one['waiting'] ?? 0) case final count when count > 0)
                  NewsMark(
                    strings.plural('enterprise.builder.list.linesWait', count),
                    news: News.watch,
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
