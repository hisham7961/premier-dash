/// Every version of a plan, the approved ones as they were approved, and what the one on the screen changes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import 'plan_screen.dart' show ShowVersion, besideOf;
import 'plans_words.dart';

class PlanVersions extends StatelessWidget {
  const PlanVersions(
    this.plan, {
    super.key,
    required this.difference,
    required this.desk,
    required this.onShow,
  });

  final Json plan;

  /// Against what is in force, where it was read with the plan.
  final Json? difference;
  final PlansDesk desk;
  final ShowVersion onShow;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'versions.$key', args);

  @override
  Widget build(BuildContext context) {
    final shown = mapOf(plan['version']);
    // A draft against what is in force, and what was approved against what it was written on.
    final before = besideOf(plan) ?? (shown['written_on'] as num?)?.toInt();
    final to = (shown['version'] as num).toInt();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (before != null)
          AsyncSection<Json>(
            key: ValueKey('$before/$to/${shown['revision']}'),
            initial: besideOf(plan) == null ? null : difference,
            load: () =>
                desk.repository.difference((plan['id'] as num).toInt(), from: before, to: to),
            builder: (context, all) => DifferenceCard(all, version: shown),
          ),
        RowsCard(
          title: _t(context, 'title'),
          note: _t(context, 'note'),
          most: 10,
          rows: [for (final one in rowsOf(plan['versions'])) _version(context, one, to)],
        ),
      ],
    );
  }

  Widget _version(BuildContext context, Json one, int shown) {
    final number = (one['version'] as num).toInt();
    final because = one['because'];
    String who(String key, Object? name, Object? at) {
      final when = moment(context, at);
      final said = formatsOf(context).facts([asSaid(name), if (when != null) isolated(when)]);

      return '${_t(context, key)}: ${said.isEmpty ? _t(context, 'notYet') : said}';
    }

    return RowTile(
      title: _t(context, number == shown ? 'shown' : 'one', {'n': isolated('$number')}),
      chips: [StateChip(codeSaid(context, one['state']), signalOfVersion(codeOf(one['state'])))],
      lines: [
        '${_t(context, 'origin')}: ${codeSaid(context, one['origin'])}',
        who('made', one['made_by'], one['made_at']),
        who('decided', one['decided_by'], one['decided_at']),
      ],
      onTap: number == shown ? null : () => onShow(number),
      children: [if (because is String && because.isNotEmpty) QuoteText(because)],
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

    return RowsCard(
      title: _t(context, 'title', {
        'from': isolated('${all['from']}'),
        'to': isolated('${all['to']}'),
      }),
      note: all['is_material'] == true ? _t(context, 'material') : null,
      empty: isKept ? withheldNote(context) : _t(context, 'none'),
      most: 12,
      rows: [for (final one in changes) _change(context, one)],
      foot: [if (isKept && changes.isNotEmpty) PageNote(withheldNote(context))],
    );
  }

  Widget _change(BuildContext context, Json one) {
    final part = _t(context, 'parts.${one['part']}');

    return RowTile(
      title: one['name'] == null ? part : '$part: ${asSaid(one['name'])}',
      chips: [
        StateChip(_t(context, 'hows.${one['how']}'), switch (one['how']) {
          'added' => Signal.positive,
          'removed' => Signal.warning,
          _ => Signal.info,
        }),
        if (one['is_material'] == true) StateChip(_t(context, 'needsApproval'), Signal.warning),
      ],
      lines: [
        if (one['how'] == 'changed')
          for (final field in rowsOf(one['fields']))
            field['field'] == 'project'
                ? _t(context, 'project')
                : _t(context, 'change', {
                    'field': _t(context, 'fields.${field['field']}'),
                    'was': _value(context, '${field['field']}', field['was'], _unitOf(one, 'was')),
                    'now': _value(context, '${field['field']}', field['now'], _unitOf(one, 'now')),
                  }),
      ],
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
