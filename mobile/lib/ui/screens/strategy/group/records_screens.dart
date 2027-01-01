/// What was written about several companies. A record is there for whoever holds every
/// company in it, and for nobody else.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';

const _kinds = ['selection', 'comparison', 'scenario', 'collaboration'];

class PortfolioRecordsScreen extends StatefulWidget {
  const PortfolioRecordsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<PortfolioRecordsScreen> createState() => _PortfolioRecordsScreenState();
}

class _PortfolioRecordsScreenState extends State<PortfolioRecordsScreen> {
  /// It opens on those in use, and says so.
  late bool _withAside = widget.at['set_aside'] == '1';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioRecords',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) => [
      GroupBody(
        auth: widget.auth,
        filters: widget.filters,
        subject: subject,
        current: 'portfolioRecords',
        parts: (context, desk) => [
          CenterList(
            key: ValueKey(_withAside),
            title: '',
            called: told(context, _withAside ? 'records.withAside' : 'records.inUse'),
            scope: [
              Segments<bool>(
                choices: [
                  (false, told(context, 'records.inUse')),
                  (true, told(context, 'records.withAside')),
                ],
                chosen: _withAside,
                onChoose: (withAside) => setState(() => _withAside = withAside),
              ),
            ],
            filters: [
              FormAsk.choice('kind', told(context, 'records.kind'), [
                for (final one in _kinds) (one, told(context, 'kinds.$one'), null),
              ]),
            ],
            start: widget.at,
            ask: (filters, page) => desk.heard(
              () => desk.repository.records({...filters, if (_withAside) 'set_aside': '1'}, page),
            )(),
            opening: _withAside
                ? null
                : Opening.beside(
                    said: told(context, 'records.inUse'),
                    whole: (filters) => desk.heard(
                      () => desk.repository.records({...filters, 'set_aside': '1'}, 1),
                    )(),
                    lead: () => setState(() => _withAside = true),
                  ),
            row: (one) => _row(context, desk, one),
            // Beside each other on a tablet: what changed last, and the others with what narrows them over them.
            leads: (context, rows, about) => Sides.led([
              ChangedLast(desk, rows.first),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  about.line(above: 1),
                  if (rows.length > 1)
                    RowPanel(children: [for (final one in rows.skip(1)) _row(context, desk, one)]),
                ],
              ),
            ]),
            none: (_, {required isNarrowed}) =>
                told(context, isNarrowed ? 'records.noneFound' : 'records.none'),
            // Nothing was ever written of them: where one is, is said with what has to be known, and nothing is narrowed.
            firstStep: (_) => null,
            notes: (_) => [
              told(context, 'records.whoSees'),
              if (desk.writesFigures) told(context, 'phone.recordsOnTheWeb'),
            ],
          ),
          InViewLine(desk),
          if (desk.mayKeepChoice)
            if (keepChoice(context, desk) case final keep)
              RowPanel(
                children: [
                  EntryRow(
                    lead: const SignMark(Signs.bookmark),
                    name: keep.label,
                    goesOn: true,
                    onTap: () => unawaited(keep.form!(context)),
                  ),
                ],
              ),
        ],
      ),
    ],
  );

  /// Its kind under its name, and whose it is only where that is not everybody in view.
  Widget _row(BuildContext context, GroupDesk desk, Json one) {
    final companies = rowsOf(one['companies']);
    final inView = {for (final of in desk.companies) '${of['id']}'};
    final isOfAll =
        inView.length == companies.length &&
        companies.every((of) => inView.contains('${of['id']}'));

    return EntryRow(
      lead: SignMark(signOfKind(one['kind'])),
      name: isolated('${one['name']}'),
      state: NewsMark(sentenceOf(Strings.of(context), one['state_said']) ?? ''),
      about: [
        told(context, 'kinds.${one['kind']}'),
        if (!isOfAll)
          namesOf(context, companies.map((of) => of['id']), calledIn(context, companies)),
      ].join('\n'),
      figureText: formatsOf(context).dayInList(one['changed_at'] as String?),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/portfolio/records/${one['id']}'),
    );
  }
}

/// What a record of several companies is, as a sign.
IconData signOfKind(Object? kind) => switch (kind) {
  'comparison' => Signs.rows,
  'scenario' => Signs.insight,
  'collaboration' => Signs.link,
  _ => Signs.bookmark,
};

/// The record that was changed last: its name, where it stands, and the companies it ties together.
class ChangedLast extends StatelessWidget {
  const ChangedLast(this.desk, this.one, {super.key});

  final GroupDesk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, '/strategy/portfolio/records/${one['id']}');
    final name = '${one['name']}';

    return Tile(
      rank: Rank.lead,
      title: told(context, 'kinds.${one['kind']}'),
      about: told(context, 'records.changed', {
        'day': formatsOf(context).date(one['changed_at'] as String?),
      }),
      onOpen: open == null ? null : (_) => open(),
      openSays: name,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            NameText(isolated(name), style: FigureSize.high.words(context)),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: NewsMark(sentenceOf(Strings.of(context), one['state_said']) ?? ''),
            ),
            TiedCompanies(rowsOf(one['companies'])),
          ],
        ),
      ),
    );
  }
}

/// The companies of one record on one thread, each by its letter with its name under it.
class TiedCompanies extends StatelessWidget {
  const TiedCompanies(this.companies, {super.key});

  final List<Json> companies;

  @override
  Widget build(BuildContext context) {
    final called = calledIn(context, companies);

    return InHue(
      (hues) => hues.teal,
      child: Builder(
        builder: (context) {
          final hue = InHue.of(context);
          Widget thread({required bool isThere}) => Expanded(
            child: isThere ? Container(height: 3, color: hue.hue) : const SizedBox(height: 3),
          );

          return Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final (index, one) in companies.indexed)
                Expanded(
                  child: Column(
                    spacing: Space.two,
                    children: [
                      Row(
                        children: [
                          thread(isThere: index > 0),
                          ExcludeSemantics(
                            child: WhoseMark(
                              nameOf(Strings.of(context), one) ?? '',
                              colour: hue.hue,
                              size: 48,
                            ),
                          ),
                          thread(isThere: index < companies.length - 1),
                        ],
                      ),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: Space.one),
                        child: Text(
                          called(one['id']),
                          textAlign: TextAlign.center,
                          style: context.type.bodySmall,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}
