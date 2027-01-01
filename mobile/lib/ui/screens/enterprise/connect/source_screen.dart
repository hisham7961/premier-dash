/// One source of this company: until when what it tells is complete, over the days of each kind that is read of it, and
/// when it is read next or why it is not.
///
/// It may be read from an account another company holds. That is said, and never whose account it is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';
import 'reading_parts.dart';

class SourceScreen extends StatelessWidget {
  const SourceScreen(this.id, {super.key, required this.auth, required this.filters, this.part});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  /// Which of its two lists stands open: the readings, or `refused`.
  final String? part;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.source',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$id'),
          rows: 6,
          panel: true,
          load: () => of.source(id),
          builder: (context, source) => _Source(
            source,
            of: of,
            startsAt: part,
            files: enterpriseLink(
              context,
              '/enterprise/integrations/files',
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );
}

class _Source extends StatefulWidget {
  const _Source(this.source, {required this.of, this.startsAt, this.files});

  final Json source;
  final ConnectRepository of;
  final String? startsAt;

  /// Where files are brought, for whoever may go there.
  final VoidCallback? files;

  @override
  State<_Source> createState() => _SourceState();
}

class _SourceState extends State<_Source> {
  late String _part = widget.startsAt == 'refused' ? 'refused' : 'runs';

  /// How many rows were not taken in, once its kinds have told.
  int _aside = 0;

  Json get _it => widget.source;

  String _t(String key) => centerSay(Strings.of(context), key);

  static List<Json> _readIn(Json streams) => [
    for (final one in rowsOf(streams['data']))
      if (codeOf(mapOf(one['coverage'])['state']) != 'not_read') one,
  ];

  Future<Json> _streams() async {
    final told = await widget.of.streams(_it['id']);
    final aside = _readIn(told)
        .fold(0, (sum, one) => sum + idOf(mapOf(one['coverage'])['kept_aside'] ?? 0));
    if (mounted && aside != _aside) setState(() => _aside = aside);

    return told;
  }

  @override
  Widget build(BuildContext context) {
    final about = {'source': '${_it['id']}'};

    return Sides.led([
      AsyncSection<Json>(
        key: ValueKey('streams${_it['id']}'),
        called: isolated('${_it['name']}'),
        rows: 6,
        panel: true,
        load: _streams,
        over: _held,
        builder: (context, now) => Gripping.isFor(context)
            ? Gripping(
                above: (grip) => _lead(context, now, grip),
                below: (grip) => _next(context, now, grip),
              )
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [_lead(context, now, null), _next(context, now, null)],
              ),
      ),
      _itself(context),
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Segments(
            isWide: true,
            choices: [
              ('runs', _t('account.parts.runs')),
              (
                'refused',
                _aside > 0
                    ? '${_t('account.parts.refused')} ${isolated('$_aside')}'
                    : _t('account.parts.refused'),
              ),
            ],
            chosen: _part,
            onChoose: (part) => setState(() => _part = part),
          ),
          if (_part == 'runs')
            RunsOf(about, of: widget.of, isPart: true)
          else
            RefusedOf(about, of: widget.of, isPart: true),
        ],
      ),
    ]);
  }

  /// Complete is what every kind that is read has come to: the one furthest behind says it.
  Widget _lead(BuildContext context, Json now, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final why = mapOrNull(now['why_not']);
    final come = [for (final one in _readIn(now)) mapOf(one['coverage'])];
    final isWhole = come.isNotEmpty && come.every((one) => one['to'] != null);
    final last = isWhole
        ? come.reduce(
            (one, other) =>
                DateTime.parse('${other['to']}').isBefore(DateTime.parse('${one['to']}'))
                ? other
                : one,
          )
        : null;

    return Tile(
      rank: Rank.lead,
      title: isolated('${_it['name']}'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (last != null) Text(_t('source.wholeUpTo'), style: context.type.bodySmall),
            Text(
              last != null
                  ? isolated(
                      last['to_there'] == null
                          ? formats.dateTime('${last['to']}')
                          : formats.dateTimeThere('${last['to_there']}'),
                    )
                  : rowsOf(now['data']).isEmpty && why != null
                  ? told(strings, why)
                  : _t(
                      come.any((one) => one['to'] != null) ? 'source.notAll' : 'reading.nothingYet',
                    ),
              style: FigureSize.head.words(context),
            ),
            StreamsOf(_it, of: widget.of, isAlone: true, now: now, grip: grip),
          ],
        ),
      ),
    );
  }

  /// When it is read next, or what stands in the way of it; what comes by hand is brought by somebody.
  Widget _next(BuildContext context, Json now, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final why = mapOrNull(now['why_not']);
    final isByHand = codeOf(why) == 'brought_by_hand';
    final held = wordOf(strings, _it, 'held_back_why');
    final isHindered = !isByHand && (why != null || held != null);
    final at = [
      for (final one in _readIn(now))
        if (one['next_at'] != null) DateTime.parse('${one['next_at']}'),
    ]..sort();

    return Tile(
      block: (hues) => isHindered ? hues.amber : hues.teal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                _t(
                  isByHand
                      ? 'catalogue.file'
                      : isHindered
                      ? 'source.notNow'
                      : 'source.next',
                ),
              ),
            ),
            if (isByHand)
              Text(_t('catalogue.fileSays'))
            else if (why != null)
              Text(told(strings, why))
            else if (!isHindered)
              Text(
                at.isEmpty
                    ? _t('source.noNext')
                    : isolated(formats.dateTime(at.first.toUtc().toIso8601String())),
                style: FigureSize.head.words(context),
              ),
            ..._ofTheSource(context),
            if (isByHand && widget.files != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(
                  Strings.of(context)('enterprise.files.pages.files'),
                  onPressed: widget.files,
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// What is known of it without asking what is read.
  List<Widget> _ofTheSource(BuildContext context) => [
    if (wordOf(Strings.of(context), _it, 'held_back_why') case final held?)
      Text('${_t('account.heldBack')}: $held'),
    if (_it['account'] == null) Text(_t('source.subtitle'), style: context.type.bodySmall),
  ];

  /// The same where what is read could not be asked for.
  Widget _held(BuildContext context) {
    final isHeld = wordOf(Strings.of(context), _it, 'held_back_why') != null;
    if (!isHeld && _it['account'] != null) return const SizedBox.shrink();

    return Tile(
      block: isHeld ? (hues) => hues.amber : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [if (isHeld) Headline(_t('source.notNow')), ..._ofTheSource(context)],
        ),
      ),
    );
  }

  /// What it is, wanted once in a while.
  Widget _itself(BuildContext context) {
    final strings = Strings.of(context);
    final facts = [
      (_t('stops.what'), wordOf(strings, _it, 'kind_label') ?? ''),
      (_t('source.key'), isolated('${_it['key']}')),
      (_t('steps.currency'), '${_it['currency'] ?? ''}'),
      (_t('steps.zone'), isolated('${_it['zone'] ?? ''}')),
    ];

    return RowPanel(
      children: [
        FoldRow(
          name: _t('source.itself'),
          about: formatsOf(context).facts([facts[0].$2, facts[2].$2, facts[3].$2]),
          isAboutKept: false,
          within: (context) => Pairs(facts),
        ),
      ],
    );
  }
}
