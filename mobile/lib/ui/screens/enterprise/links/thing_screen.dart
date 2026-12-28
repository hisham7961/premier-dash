/// What one thing is made of, how each part was found to belong to it, and every decision about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart';
import '../enterprise_page.dart';
import 'match_parts.dart';
import 'match_screen.dart' show PartTile;

class ThingScreen extends StatelessWidget {
  const ThingScreen(this.thing, {super.key, required this.auth, required this.filters});

  final int thing;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.thing',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final things = ThingsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$thing'),
          rows: 6,
          load: () => things.thing(thing),
          builder: (context, told) => _Thing(
            told,
            acts: ThingActs(Strings.of(context), things),
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
            entity: subject.companies.single['id'],
          ),
        ),
      ];
    },
  );
}

class _Thing extends StatefulWidget {
  const _Thing(this.thing, {required this.acts, required this.opens, required this.entity});

  final Json thing;
  final ThingActs acts;
  final VoidCallback? Function(String link) opens;
  final Object? entity;

  @override
  State<_Thing> createState() => _ThingState();
}

class _ThingState extends State<_Thing> {
  final _ticked = <int>{};

  @override
  void didUpdateWidget(_Thing before) {
    super.didUpdateWidget(before);
    if (before.thing != widget.thing) _ticked.clear();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => linkSay(strings, key, args);
    final thing = widget.thing;
    final parts = rowsOf(thing['parts']);
    final questions = rowsOf(thing['questions']);
    final changes = rowsOf(thing['changes']);
    final mayDecide = thing['joined_into'] == null && parts.every((one) => one['hidden'] != true);
    final maySplit = mayDecide && parts.length > 1;
    final into = thing['joined_into'] == null
        ? null
        : widget.opens('/enterprise/things/${thing['joined_into']}?entity=${widget.entity}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: saidBy(strings, thing['name']) ?? '',
          note: t('number', {'number': thing['id']}),
          head: [
            if (thing['joined_into'] != null) ProseText(t('joinedInto')),
            if (into != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: TextButton(onPressed: into, child: Text(t('openThat'))),
              ),
            if (thing['joined_into'] == null && !mayDecide) ProseText(t('mayNotDecide')),
          ],
          foot: [
            if (mayDecide) ActBar(others: [widget.acts.join(thing)]),
          ],
        ),
        RowsCard(
          title: t('parts'),
          note: maySplit ? t('partsHow') : null,
          rows: [
            for (final part in parts)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (maySplit)
                    Semantics(
                      label: t('choose', {'what': partName(strings, part)}),
                      child: Checkbox(
                        value: _ticked.contains(idOf(part['id'])),
                        onChanged: (on) => setState(
                          () => on == true
                              ? _ticked.add(idOf(part['id']))
                              : _ticked.remove(idOf(part['id'])),
                        ),
                      ),
                    ),
                  Expanded(
                    child: PartTile(
                      part,
                      opens: widget.opens,
                      chips: [sureChip(strings, part['sureness'])],
                      lines: [
                        saidBy(strings, mapOf(part['rule'])['title']),
                        t('since', {'at': isolated(formats.dateTime('${part['since']}'))}),
                      ],
                    ),
                  ),
                ],
              ),
          ],
          foot: [
            if (_ticked.isNotEmpty && _ticked.length < parts.length)
              ActBar(
                others: [
                  widget.acts.split(thing, [..._ticked]),
                ],
              ),
            if (_ticked.isNotEmpty && _ticked.length == parts.length) ProseText(t('leaveOne')),
          ],
        ),
        if (questions.isNotEmpty)
          RowsCard(
            title: t('stillAsked'),
            rows: [
              for (final one in questions)
                RowTile(
                  title: isolated(partName(strings, rowsOf(one['theirs']).firstOrNull ?? const {})),
                  chips: [sureChip(strings, one['sureness'])],
                  lines: [saidBy(strings, mapOf(one['rule'])['title'])],
                  onTap: widget.opens('/enterprise/matches/${one['id']}?entity=${widget.entity}'),
                ),
            ],
          ),
        RowsCard(
          title: t('decisions'),
          empty: t('noDecisions'),
          rows: [
            for (final one in changes)
              RowTile(
                title: saidBy(strings, mapOf(one['act'])['title']) ?? '',
                lines: [
                  together(strings, [
                    isolated('${one['by'] ?? t('byRule')}'),
                    isolated(formats.dateTime('${one['at']}')),
                  ]),
                  saidBy(strings, one['why']),
                ],
                acts: [if (one['may_undo'] == true && mayDecide) widget.acts.undo(one)],
              ),
          ],
        ),
      ],
    );
  }
}
