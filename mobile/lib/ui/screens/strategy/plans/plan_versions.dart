/// Every version of a plan, the approved ones as they were approved, and what the one on the screen changes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../../kit/kit.dart';
import '../parts/words.dart' show beside;
import '../office/brief_points.dart' show PointLight;
import 'plan_acts.dart';
import 'plan_lead.dart' show VersionLight;
import 'plans_words.dart';

/// The version on the screen: who wrote it and who said yes to it, what it changed, the other versions, and what can be
/// done with the plan.
class PlanVersions extends StatelessWidget {
  const PlanVersions(this.shown, {super.key, this.isOpen = false});

  final ShownPlan shown;

  /// A link leads to what changed.
  final bool isOpen;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'versions.$key', args);

  @override
  Widget build(BuildContext context) {
    final plan = shown.plan;
    final version = mapOf(plan['version']);
    String top(String key, [Map<String, Object?>? args]) => say(context, 'top.$key', args);
    // A draft against what is in force, and what was approved against what it was written on.
    final before = besideOf(plan) ?? (version['written_on'] as num?)?.toInt();
    final to = shownOf(plan);
    final versions = rowsOf(plan['versions']);
    final ended = mapOrNull(plan['ended']);
    String at(Object? when) => isolated(moment(context, when) ?? notKnown(context));
    final madeAt = moment(context, version['made_at']);

    return RowPanel(
      title: _t(context, 'title'),
      foot: switch (shown.acts(context).ofPlan) {
        [] => null,
        final acts => ActBar(
          key: ValueKey('$to/${codeOf(version['state'])}/${version['revision']}'),
          firm: false,
          first: acts.first,
          others: [...acts.skip(1)],
        ),
      },
      children: [
        EntryRow(
          name: top('versionIs', {'state': codeSaid(context, version['state'])}),
          lead: VersionLight(codeOf(version['state'])),
          about: [
            beside(Strings.of(context), [
              top('version', {'n': isolated('$to')}),
              if (codeOf(version['origin']) != 'person') codeSaid(context, version['origin']),
              if (asSaid(version['made_by']) case final name?)
                top('madeBy', {'name': name, 'at': isolated(madeAt ?? '')})
              else if (madeAt != null)
                isolated(madeAt),
            ]),
            if (asSaid(version['decided_by']) case final name?)
              top('decided', {'name': name, 'at': at(version['decided_at'])}),
            if (ended != null)
              top('endedBy', {
                'name': asSaid(ended['by']) ?? notKnown(context),
                'at': at(ended['at']),
              }),
          ].join('\n'),
          beneath: switch ([
            if (asSaid(version['decided_by']) != null) ?_written(version['decision_note']),
            if (ended != null) ?_written(ended['because']),
          ]) {
            [] => null,
            final said => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in said) QuoteText(one)],
            ),
          },
        ),
        for (final (label, other) in shown.others(context))
          EntryRow(name: label, goesOn: true, onTap: () => shown.onShow(other)),
        if (before != null)
          FoldRow(
            name: say(context, 'difference.title', {
              'from': isolated('$before'),
              'to': isolated('$to'),
            }),
            isOpen: isOpen,
            within: (context) => AsyncSection<Json>(
              key: ValueKey('$before/$to/${version['revision']}'),
              initial: besideOf(plan) == null ? null : shown.difference,
              load: () => shown.desk.repository.difference(
                (plan['id'] as num).toInt(),
                from: before,
                to: to,
              ),
              builder: (context, all) => DifferenceCard(all, version: version),
            ),
          ),
        FoldRow(
          name: Strings.of(context)('strategy.phone.plan.allVersions'),
          about: _t(context, 'note'),
          figureText: isolated(countOf(context, versions.length)),
          isOpen: isOpen,
          within: (context) => ShortList([for (final one in versions) _version(context, one, to)]),
        ),
      ],
    );
  }

  static String? _written(Object? note) => note is String && note.isNotEmpty ? note : null;

  Widget _version(BuildContext context, Json one, int number) {
    final its = (one['version'] as num).toInt();
    String who(String key, Object? name, Object? at) {
      final when = moment(context, at);

      return '${_t(context, key)}: '
          '${beside(Strings.of(context), [?asSaid(name), if (when != null) isolated(when)])}';
    }

    return EntryRow(
      name: _t(context, its == number ? 'shown' : 'one', {'n': isolated('$its')}),
      lead: VersionLight(codeOf(one['state'])),
      about: [
        beside(Strings.of(context), [
          codeSaid(context, one['state']),
          // Written by a person is the usual way, and has no word.
          if (codeOf(one['origin']) != 'person') codeSaid(context, one['origin']),
        ]),
        who('made', one['made_by'], one['made_at']),
        if (one['decided_by'] != null || one['decided_at'] != null)
          who('decided', one['decided_by'], one['decided_at']),
      ].join('\n'),
      beneath: _written(one['because']) == null ? null : QuoteText('${one['because']}'),
      goesOn: its != number,
      onTap: its == number ? null : () => shown.onShow(its),
    );
  }
}

const _days = {'starts_on', 'ends_on', 'due_on', 'target_on', 'baseline_on'};
const _figures = {'target', 'expected', 'baseline'};

/// Codes the server sends, with the family of their words.
const _codes = {
  'likelihood': 'strategy.parts.severity',
  'effect': 'strategy.parts.severity',
  'basis': 'strategy.plans.project.bases',
  'budget_basis': 'strategy.plans.project.bases',
  'over': 'strategy.plans.form.spans',
  'better': 'strategy.plans.form.betters',
  'priority': 'strategy.plans.form.priorities',
};

/// What one version says that another does not, line by line: what it was, what it is now, and whether it
/// needs a yes.
class DifferenceCard extends StatelessWidget {
  const DifferenceCard(this.all, {super.key, required this.version});

  /// `{from, to, changes, is_material, withheld}`.
  final Json all;

  /// The later of the two. What a target and an expected value are counted in stands in its lines.
  final Json version;

  /// What a changed line was and is counted in. That can have changed with it.
  Json _unitOf(Json one, String side) {
    final changed = {for (final field in rowsOf(one['fields'])) field['field']: field[side]};
    if (one['part'] == 'key_results') {
      final line = goalOf(version, one['key']);

      return {
        'unit': changed.containsKey('unit') ? changed['unit'] : line['unit'],
        'currency': changed.containsKey('currency') ? changed['currency'] : line['currency'],
        'measure': changed.containsKey('metric')
            ? (changed['metric'] == null ? 'counted' : 'metric')
            : line['measure'],
      };
    }
    // An assumption can watch another figure than it did, and the server says what each of the two was
    // counted in.
    if (mapOrNull(one['counted_in']) case final counted?) return mapOf(counted[side]);

    return countedIn(
      rowsOf(version['assumptions'])
              .where((assumption) => assumption['key'] == one['key'])
              .firstOrNull ??
          const {},
    );
  }

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'difference.$key', args);

  @override
  Widget build(BuildContext context) {
    final isKept = isWithheld(all['withheld']);
    final changes = rowsOf(all['changes']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (all['is_material'] == true) PageNote(_t(context, 'material')),
        if (changes.isEmpty)
          ProseText(isKept ? withheldNote(context) : _t(context, 'none'))
        else
          ShortList(first: 12, [for (final one in changes) _change(context, one)]),
        if (isKept && changes.isNotEmpty) PageNote(withheldNote(context)),
      ],
    );
  }

  Widget _change(BuildContext context, Json one) {
    final part = _t(context, 'parts.${one['part']}');

    return EntryRow(
      name: asSaid(one['name']) ?? part,
      lead: PointLight(switch (one['how']) {
        'added' => context.hues.teal,
        'removed' => context.hues.coral,
        _ => context.hues.sky,
      }),
      state: one['is_material'] == true
          ? NewsMark(_t(context, 'needsApproval'), news: News.watch)
          : null,
      about: beside(Strings.of(context), [
        if (one['name'] != null) part,
        _t(context, 'hows.${one['how']}'),
      ]),
      beneath: one['how'] != 'changed'
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final field in rowsOf(one['fields']))
                  ProseText(
                    field['field'] == 'project'
                        ? _t(context, 'project')
                        : _t(context, 'change', {
                            'field': _t(context, 'fields.${field['field']}'),
                            'was': _value(
                              context,
                              '${field['field']}',
                              field['was'],
                              _unitOf(one, 'was'),
                            ),
                            'now': _value(
                              context,
                              '${field['field']}',
                              field['now'],
                              _unitOf(one, 'now'),
                            ),
                          }),
                  ),
              ],
            ),
    );
  }

  static String _value(BuildContext context, String field, Object? value, Json line) {
    if (value == null || value == '' || (value is List && value.isEmpty)) {
      return _t(context, 'nothing');
    }
    if (field == 'evidence_ids' && value is List) {
      return _t(context, 'evidence', {'n': countOf(context, value.length)});
    }
    if (value is List) {
      return listed(context, [for (final one in value) _one(context, field, one, line)]) ??
          _t(context, 'nothing');
    }

    return _one(context, field, value, line);
  }

  static String _one(BuildContext context, String field, Object? value, Json line) {
    // `2026-08-15 It runs`: the day it is due, and its name.
    if (field == 'milestones' && value is String && value.length > 11) {
      return _t(context, 'milestone', {
        'name': asSaid(value.substring(11)),
        'day': isolated(dayOf(context, value.substring(0, 10)) ?? ''),
      });
    }
    if (field == 'countries' || field == 'country') return placeCalled(context, value);
    if (value is Map) return isolated(sentence(context, value) ?? notKnown(context));
    if (_days.contains(field)) return isolated(dayOf(context, value) ?? '$value');
    if (_figures.contains(field)) return amountOf(value, line) ?? isolated('$value');
    if (field == 'tolerance') return shareIn(context, value);

    return switch (_codes[field]) {
      final family? => Strings.of(context).or('$family.$value', isolated('$value')),
      null => isolated('$value'),
    };
  }
}
