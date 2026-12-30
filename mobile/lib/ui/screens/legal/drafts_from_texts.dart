/// Rules of a place that a model may be asked to draft from its official texts, one subject at a
/// time, and what came of the last time somebody asked.
///
/// A draft stands here with the words it was taken from. It is answered for and approved at a
/// computer, where every rule is, and until then it applies to nobody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'beside_the_law.dart';
import 'compliance_pieces.dart' show FirstFew, LinkLine, RowTile, RowsCard;
import 'form_asks.dart' show pickAsk, picked;
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';

class DraftsFromTexts extends StatefulWidget {
  const DraftsFromTexts({super.key, required this.desk, required this.place});

  final Desk desk;
  final int place;

  @override
  State<DraftsFromTexts> createState() => _DraftsFromTextsState();
}

class _DraftsFromTextsState extends State<DraftsFromTexts> {
  /// The run somebody opened, or null for the newest there is.
  int? _chosen;

  /// How often somebody asked from here, so that the newest is looked for again.
  int _asked = 0;

  Future<Json> _load() async {
    final asked = await widget.desk.rules.drafting(widget.place);
    final newest = rowsOf(asked['data']).firstOrNull;
    final open = _chosen ?? (newest == null ? null : idOf(newest['id']));

    if (open == null) return asked;

    final run = mapOf((await widget.desk.rules.draftsOf(widget.place, open))['data']);

    return {
      ...asked,
      'open': run,
      if (run['is_under_way'] != true && rowsOf(run['written']).isNotEmpty)
        // Where this alone fails the drafts stay, and a line says that it did.
        'beside': await LawSearchRepository(widget.desk.auth.api)
            .beside(widget.place, open)
            .then<List<Json>?>((lines) => lines, onError: (_) => null),
    };
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey((_chosen, _asked)),
    title: Strings.of(context)('legal.drafting.title'),
    load: _load,
    builder: (context, answer) {
      final open = mapOrNull(answer['open']);
      // Somebody who can neither ask nor read what was asked has nothing to see here.
      if (open == null && !_mayKeep) return const SizedBox.shrink();

      return Following(
        going: open?['is_under_way'] == true,
        child: _Card(
          desk: widget.desk,
          place: widget.place,
          offer: mapOf(answer['meta']),
          beside: answer.containsKey('beside') && answer['beside'] == null
              ? null
              : rowsOf(answer['beside']),
          mayKeep: _mayKeep,
          open: open,
          others: [
            for (final one in rowsOf(answer['data']))
              if (one['id'] != open?['id']) one,
          ],
          onOpen: (id) => setState(() => _chosen = id),
          onAsked: () => setState(() {
            _chosen = null;
            _asked++;
          }),
        ),
      );
    },
  );

  bool get _mayKeep => widget.desk.auth.user?.can('legal.manage_jurisdictions') ?? false;
}

class _Card extends StatelessWidget {
  const _Card({
    required this.desk,
    required this.place,
    required this.offer,
    required this.beside,
    required this.mayKeep,
    required this.open,
    required this.others,
    required this.onOpen,
    required this.onAsked,
  });

  final Desk desk;
  final int place;

  /// Whether a model can be asked here, over which texts and on which subjects.
  final Json offer;
  final bool mayKeep;

  /// Each draft beside the approved rule it would replace. Null where that could not be loaded.
  final List<Json>? beside;

  /// What came of the one that is open.
  final Json? open;
  final List<Json> others;
  final ValueChanged<int> onOpen;
  final VoidCallback onAsked;

  static const _atFirst = 5;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.drafting.$key', args);
    final small = Theme.of(context).textTheme.bodySmall;
    final texts = rowsOf(offer['texts']);
    final noModel = mapOrNull(offer['no_model']);
    final mayAsk = offer['may_ask'] == true && noModel == null && texts.isNotEmpty;
    final run = open;
    final over = run != null && run['is_under_way'] != true;
    final drafts = over ? rowsOf(run['written']) : const <Json>[];

    return PartOfPlace(
      name: w('title'),
      stands: run == null
          ? (mayAsk ? w('never') : null)
          : together(strings, [_nameOf(context, strings, run), saidOf(strings, run['state'])]),
      act: mayAsk ? (w('ask'), () => _ask(context, strings, texts)) : null,
      isOpen: run?['is_under_way'] == true || drafts.isNotEmpty,
      child: FirstFew(
        count: drafts.length,
        most: _atFirst,
        builder: (context, shown, more) => RowsCard(
          title: null,
          note: w('note'),
          head: [
            // Why a model cannot be asked, to whoever would be the one to ask it.
            if (mayKeep && offer['may_ask'] != true)
              ProseText(w('notYours'))
            else if (mayKeep && texts.isEmpty) ...[
              ProseText(w('noText')),
              LinkLine(strings('legal.place.toSources'), () {
                final view = desk.filters.legal;
                view.setView(place: place, activity: view.activity, asOf: view.asOf);
                openPage<void>(context, LegalModule.sources.screen(desk.auth, desk.filters));
              }),
            ] else if (mayKeep && noModel != null)
              ProseText('${saidOf(strings, noModel)} ${w('byHand')}'),
            if (run != null) ..._about(context, strings, run),
          ],
          rows: [for (final one in drafts.take(shown)) _draft(context, strings, one)],
          empty: run == null
              ? (mayAsk ? w('never') : null)
              : over
              ? w('none')
              : null,
          foot: [
            ...more,
            if (beside == null) ProseText(strings('legal.lawSearch.beside.failed'), style: small),
            if (over)
              for (final line in _notes(context, strings, run)) ProseText(line, style: small),
            if (others.isNotEmpty) ...[
              ProseText(w('others'), style: small),
              for (final one in others)
                LinkLine(_nameOf(context, strings, one), () => onOpen(idOf(one['id']))),
            ],
          ],
        ),
      ),
    );
  }

  String _nameOf(BuildContext context, Strings strings, Json one) => together(strings, [
    saidOf(strings, one['topic_name']),
    isolated(formatsOf(context).date(one['asked_at'] as String?)),
  ]);

  /// Which subject, who asked or paid for it and how it went.
  List<Widget> _about(BuildContext context, Strings strings, Json run) {
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final state = mapOf(run['state']);

    return [
      ProseText(
        _nameOf(context, strings, run),
        style: text.titleMedium?.copyWith(fontSize: TypeStep.two),
      ),
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: StatusChip(
          saidOf(strings, state) ?? '',
          tone: switch (state['code']) {
            'stopped' => colors.warning,
            'waiting' || 'running' => colors.info,
            _ => null,
          },
        ),
      ),
      ProseText(
        strings(
          run['begun_by_officer'] == true ? 'legal.drafting.byOfficer' : 'legal.drafting.asked',
          {
            'name': named(run['asked_by'] ?? strings('legal.drafting.somebody')),
            'when': isolated(formatsOf(context).dateTime(run['asked_at'] as String?)),
          },
        ),
        style: text.bodySmall,
      ),
      if (mapOrNull(run['why']) case final why?) ProseText(saidOf(strings, why) ?? ''),
      if (run['is_under_way'] == true) ProseText(strings('legal.drafting.underWay')),
    ];
  }

  Widget _draft(BuildContext context, Strings strings, Json one) {
    final stands = mapOf(one['stands_on']);
    final line = beside
        ?.where((line) => mapOf(line['draft'])['version_id'] == one['version_id'])
        .firstOrNull;

    return RowTile(
      title: isolated(titleIn(strings, one) ?? ''),
      chips: [
        StatusChip(
          saidOf(strings, one['worded']) ?? '',
          tone: standingTone(context, one['status']),
        ),
      ],
      lines: [
        together(strings, [saidOf(strings, one['kind_name']), givesInBrief(strings, one, most: 2)]),
        one['provenance'] == 'ai_proposed'
            ? strings('legal.law.byModel', {'sure': '${sureness(one['confidence'])}%'})
            : strings('legal.drafting.answered'),
        toCompare(strings, stands),
        ...daysToSettle(strings, stands),
      ],
      onTap: intoRule(context, desk, one['version_id']),
      children: [
        QuoteText('${stands['passage']}'),
        if (line != null) BesideTheLaw(line, desk: desk),
      ],
    );
  }

  /// How far it read and what it left out, which a list of drafts does not say.
  List<String> _notes(BuildContext context, Strings strings, Json run) {
    final formats = formatsOf(context);
    int number(Object? value) => (value as num?)?.toInt() ?? 0;
    final read = rowsOf(run['read']);

    return [
      for (final text in read)
        strings(
          number(text['letters_read']) < number(text['letters'])
              ? 'legal.drafting.readPart'
              : 'legal.drafting.readWhole',
          {
            'name': _textName(strings, text),
            'read': formats.count(number(text['letters_read'])),
            'of': formats.count(number(text['letters'])),
          },
        ),
      for (final text in read)
        if (number(text['held_back']) > 0)
          strings.plural('legal.drafting.heldBack', number(text['held_back'])),
      for (final one in rowsOf(run['not_written']))
        strings.plural('legal.drafting.left', number(one['count']), {'why': saidOf(strings, one)}),
    ];
  }

  String _textName(Strings strings, Json text) => together(strings, [
    named(nameOf(strings, mapOf(text['source']))),
    named(text['version_label']),
  ]);

  Future<void> _ask(BuildContext context, Strings strings, List<Json> texts) async {
    String w(String key) => strings('legal.drafting.$key');
    final asked = await showSheet<Object>(
      context,
      FormSheet(
        title: w('ask'),
        action: w('askIt'),
        body: w('askBody'),
        asks: (_) => [
          FormAsk.choice('topic', strings('legal.place.subject'), [
            for (final one in rowsOf(offer['subjects']))
              ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
          ], required: true),
          if (texts.length > 1)
            pickAsk('texts', w('which'), [
              for (final text in texts)
                ('${text['source_version_id']}', _textName(strings, text), null),
            ], hint: w('whichHint')),
        ],
        send: (answers) => desk.rules.askForDrafts(place, '${answers['topic']}', [
          for (final one in picked(answers['texts'])) int.parse(one),
        ]),
      ),
    );
    if (asked != null) onAsked();
  }
}
