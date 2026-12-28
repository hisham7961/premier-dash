/// Every term of the contracts of a company the reader may open: drafts first, then what holds, then what held.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/terms_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show ChoiceField, FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'term_words.dart';

const termSignals = {'verified': Signal.positive, 'asked': Signal.warning, 'draft': Signal.info};

const _groups = {
  'drafts': ['draft', 'asked'],
  'hold': ['verified'],
  'over': ['replaced', 'ended'],
  'aside': ['dropped'],
};

class AgreementsScreen extends StatelessWidget {
  const AgreementsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.agreements',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final terms = TermsRepository(subject.desk);

      return [
        ProseText(termSay(Strings.of(context), 'subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          load: terms.all,
          builder: (context, told) => _list(context, told, terms),
        ),
      ];
    },
  );

  Widget _list(BuildContext context, Json told, TermsRepository terms) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final (all, meta) = (rowsOf(told['data']), mapOf(told['meta']));
    final papers = <Choice>[
      for (final one in rowsOf(meta['papers'])) ('${one['id']}', isolated('${one['title']}'), null),
    ];
    final keeps = meta['may_keep'] == true && papers.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (keeps) ActBar(first: _read(strings, terms, papers)),
        if (all.isEmpty)
          ProseText('${t('none')} ${t(papers.isEmpty ? 'noContract' : 'noneMeans')}'),
        for (final MapEntry(key: group, value: states) in _groups.entries)
          if ([
                for (final one in all)
                  if (states.contains(mapOf(one['state'])['value'])) one,
              ]
              case final its when its.isNotEmpty)
            RowsCard(
              title: t('groups.$group'),
              note: group == 'drafts' ? t('draftsMean') : null,
              rows: [for (final one in its) _row(context, one)],
            ),
        if (keeps) _Contract(terms, papers, meta, open: _open(context)),
      ],
    );
  }

  Future<void> Function()? Function(Object? term) _open(BuildContext context) =>
      (term) =>
          enterpriseLink(context, '/enterprise/agreements/$term', auth: auth, filters: filters);

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final paper = mapOrNull(one['paper']);

    return RowTile(
      title: nameOfTerm(strings, one),
      onTap: _open(context)(one['id']),
      quiet: const {'replaced', 'ended', 'dropped'}.contains(mapOf(one['state'])['value']),
      chips: [
        StateChip(
          wordOf(strings, one['state']),
          termSignals[mapOf(one['state'])['value']] ?? Signal.none,
        ),
      ],
      lines: [
        if (paper != null)
          [
            isolated('${paper['title']}'),
            if (one['section'] != null) isolated('${one['section']}'),
          ].join(strings.isArabic ? '، ' : ', '),
        if (one['from'] != null)
          one['last_day'] == null
              ? t('since', {'from': dayIn(strings, one['from'])})
              : t('days', {
                  'from': dayIn(strings, one['from']),
                  'to': dayIn(strings, one['last_day']),
                }),
        if (rowsOf(one['lacks']).isNotEmpty) t('lacks', {'names': namesOf(strings, one['lacks'])}),
      ],
    );
  }

  PageAct _read(Strings strings, TermsRepository terms, List<Choice> papers) {
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);

    return PageAct.asking(t('read'), (page) async {
      final told = await askedIn<Json>(
        page,
        'read',
        title: t('readTitle'),
        body: t('readMeans'),
        action: t('read'),
        held: {'paper': papers.length == 1 ? papers.single.$1 : null},
        asks: (_) => [FormAsk.choice('paper', t('contract'), papers, required: true)],
        send: (answers) => terms.read('${answers['paper']}'),
      );
      if (told == null || !page.mounted) return;
      final (made, known, left) = (
        idOf(told['made']),
        idOf(told['known']),
        idOf(told['thrown_away']),
      );
      await settledOn(
        page,
        [
          t(made > 0 ? 'found' : 'foundNothing', {'n': '$made'}),
          if (known > 0) t('foundKnown', {'n': '$known'}),
          if (left > 0) t('thrownAway', {'n': '$left'}),
        ].join(' '),
      );
    });
  }
}

/// One contract sentence by sentence, for a clause the rules did not find. It is read when it is asked for.
class _Contract extends StatefulWidget {
  const _Contract(this.terms, this.papers, this.meta, {required this.open});

  final TermsRepository terms;
  final List<Choice> papers;
  final Json meta;
  final Future<void> Function()? Function(Object? term) open;

  @override
  State<_Contract> createState() => _ContractState();
}

class _ContractState extends State<_Contract> {
  String? _paper;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);

    return Folded(
      title: t('sentences'),
      children: [
        ProseText(t('sentencesMean')),
        ChoiceField(
          label: t('contract'),
          value: _paper,
          choices: widget.papers,
          onChanged: (one) => setState(() => _paper = one),
        ),
        if (_paper case final paper?)
          AsyncSection<Json>(
            key: ValueKey(paper),
            rows: 4,
            load: () => widget.terms.paper(paper),
            builder: (context, told) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (mapOrNull(told['why_not']) case final why?) ProseText('${why['said']}'),
                for (final one in rowsOf(told['sentences']))
                  RowTile(
                    title: isolated('${one['words']}'),
                    children: [
                      ActBar(others: [_write(strings, paper, one)], firm: false),
                    ],
                  ),
              ],
            ),
          ),
      ],
    );
  }

  PageAct _write(Strings strings, String paper, Json one) {
    String t(String key) => termSay(strings, key);

    return askAct(
      t('makeOne'),
      title: t('writeTitle'),
      body: isolated('${one['words']}'),
      action: t('write'),
      about: one['at'],
      asks: () async =>
          (_) => [
            FormAsk.choice('kind', t('kind'), [
              for (final kind in rowsOf(widget.meta['kinds']))
                ('${kind['value']}', wordOf(strings, kind), null),
            ], required: true),
          ],
      send: (answers) => widget.terms.write(paper, {'at': one['at'], 'kind': answers['kind']}),
      done: t('kept'),
    );
  }
}
