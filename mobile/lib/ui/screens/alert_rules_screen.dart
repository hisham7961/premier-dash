/// Which alerts reach this person, and from what limit.
///
/// The rules are this person's own. The server lists only the alerts their role allows, and says of
/// each whether it can be switched off.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart' show Decimal;
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/sources.dart' show plainNumber;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import 'settings_pieces.dart' show Lamp, Lamps;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';

class AlertRulesScreen extends StatelessWidget {
  const AlertRulesScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('notifications.rules'))),
      body: SectionedPage(
        child: AsyncSection<Json>(
          load: auth.notifications.rules,
          rows: 8,
          panel: true,
          builder: (context, answer) => _Rules(answer, auth: auth),
        ),
      ),
    );
  }
}

/// What an alert is about. Its code begins with the center it comes from; what begins with none of them is about the
/// figures of the business, and what nobody can switch off stands apart.
enum _Matter {
  business,
  law,
  strategy,
  workforce,
  platform;

  static _Matter of(Json alert) => switch ('${alert['type']}') {
    final type when RegExp('^(legal_|product_paper|audit_)').hasMatch(type) => law,
    final type when RegExp('^(strategy_|rival_)').hasMatch(type) => strategy,
    final type when type.startsWith('workforce_') => workforce,
    final type
        when RegExp('^(sync_|odoo_|enterprise_|security_|malware_|account_)').hasMatch(type) =>
      platform,
    _ => business,
  };

  String get words => switch (this) {
    business => 'notifications.about.business',
    law => 'notifications.about.law',
    strategy => 'notifications.about.strategy',
    workforce => 'notifications.about.workforce',
    platform => 'notifications.about.platform',
  };

  HueStep hue(Spectrum hues) => switch (this) {
    business => hues.violet,
    law => hues.sky,
    strategy => hues.teal,
    workforce => hues.orchid,
    platform => hues.aqua,
  };
}

class _Rules extends StatelessWidget {
  const _Rules(this.answer, {required this.auth});

  final Json answer;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final alerts = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final ways = rowsOf(meta['channels']);
    final own = [
      for (final one in alerts)
        if (one['configurable'] == true) one,
    ];
    final alwaysOn = [
      for (final one in alerts)
        if (one['configurable'] != true) one,
    ];
    Widget lead(Cuts? grip) =>
        _Lead(alerts, ways: ways, quiet: mapOrNull(meta['default_quiet_hours']), grip: grip);
    Widget list(Cuts? grip) => Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(grip, child: Headline(strings('notifications.choose'))),
          for (final matter in _Matter.values)
            if (own.where((one) => _Matter.of(one) == matter).toList() case final held
                when held.isNotEmpty)
              _Group(matter, held, ways: ways, auth: auth),
          const SizedBox(height: Space.two),
          ProseText(strings('notifications.rulesHint'), style: context.type.bodySmall),
        ],
      ),
    );
    final always = alwaysOn.isEmpty
        ? null
        : RowPanel(
            children: [
              FoldRow(
                name: strings('notifications.alwaysOn'),
                about: strings('notifications.alwaysOnWhy'),
                figure: Digits(Decimal.tryParse(alwaysOn.length)),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final one in alwaysOn)
                      EntryRow(
                        name: inLanguage(strings, one['name'], one['name_ar']) ?? '',
                        about: inLanguage(strings, one['description'], one['description_ar']),
                      ),
                  ],
                ),
              ),
            ],
          );

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([lead(null), Aside(list(null)), ?always]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: list)
        else ...[
          lead(null),
          list(null),
        ],
        ?always,
      ],
    );
  }
}

/// How many alerts reach this person, and by which ways: a line out to each, whole where it is connected and broken off
/// where it is not.
class _Lead extends StatefulWidget {
  const _Lead(this.alerts, {required this.ways, required this.quiet, required this.grip});

  final List<Json> alerts;
  final List<Json> ways;
  final Json? quiet;
  final Cuts? grip;

  @override
  State<_Lead> createState() => _LeadState();
}

class _LeadState extends State<_Lead> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final on = widget.alerts.where((one) => one['enabled'] == true).length;
    final off = widget.alerts.length - on;
    final quiet = widget.quiet;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: strings('notifications.ways'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            MergeSemantics(
              child: Wrap(
                spacing: Space.three,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  Digits(Decimal.tryParse(on), style: FigureSize.lead.style(context)),
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: Text(
                      off == 0
                          ? strings('notifications.allOn')
                          : strings.plural('notifications.someOff', off),
                      style: context.type.titleSmall,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: Space.two),
            for (final (at, way) in widget.ways.indexed)
              _Way(
                inLanguage(strings, way['name'], way['name_ar']) ?? '',
                isThere: way['available'] == true,
                says: way['available'] == true
                    ? strings('notifications.reaches')
                    : inLanguage(strings, way['reason'], way['reason_ar']),
                isLast: at == widget.ways.length - 1,
                isTold: _isOpen,
              ),
            if (_isOpen && quiet != null) ...[
              const SizedBox(height: Space.two),
              ProseText(
                strings('notifications.quiet', {
                  'from': isolated('${quiet['start']}'),
                  'to': isolated('${quiet['end']}'),
                }),
                style: context.type.bodySmall,
              ),
            ],
            AboveGrip(
              widget.grip,
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.folds(
                  strings('notifications.whenAndHow'),
                  isOpen: _isOpen,
                  onPressed: () => setState(() => _isOpen = !_isOpen),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Way extends StatelessWidget {
  const _Way(
    this.name, {
    required this.isThere,
    required this.says,
    required this.isLast,
    required this.isTold,
  });

  final String name;
  final bool isThere;
  final String? says;
  final bool isLast;

  /// What is to be known of it stands under its name.
  final bool isTold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CustomPaint(
      painter: _Branch(
        isThere: isThere,
        isLast: isLast,
        isRight: Directionality.of(context) == TextDirection.rtl,
        alive: context.hues.aqua.hue,
        dead: context.shades.text3,
      ),
      child: Padding(
        padding: const EdgeInsetsDirectional.only(start: 64, top: Space.one, bottom: Space.one),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              isThere ? name : '$name ${strings('notifications.notConnected')}',
              style: isThere ? context.type.titleSmall : context.type.bodyMedium,
            ),
            if (says case final String words when isTold)
              ProseText(words, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }
}

/// One way out of the stem that runs down beside all of them.
class _Branch extends CustomPainter {
  const _Branch({
    required this.isThere,
    required this.isLast,
    required this.isRight,
    required this.alive,
    required this.dead,
  });

  final bool isThere;
  final bool isLast;
  final bool isRight;
  final Color alive;
  final Color dead;

  @override
  void paint(Canvas canvas, Size size) {
    double x(double from) => isRight ? size.width - from : from;
    const stem = 5.0, bend = 12.0, end = 46.0;
    const level = 15.0;
    final paint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = isThere ? 6 : 2
      ..color = isThere ? alive : dead;
    final trunk = Paint()
      ..strokeWidth = 2
      ..color = dead;
    if (!isLast) {
      canvas.drawLine(Offset(x(stem), level), Offset(x(stem), size.height + level), trunk);
    }

    if (isThere) {
      canvas
        ..drawLine(Offset(x(stem), level), Offset(x(end), level), paint)
        ..drawCircle(Offset(x(end), level), 7, Paint()..color = alive);
    } else {
      // It is broken off where nobody connected anything.
      for (var at = stem + bend / 2; at < end - 10; at += 8) {
        canvas.drawLine(Offset(x(at), level), Offset(x(at + 3), level), paint);
      }
      canvas.drawCircle(Offset(x(end), level), 5, paint);
    }
  }

  @override
  bool shouldRepaint(_Branch old) =>
      isThere != old.isThere ||
      isLast != old.isLast ||
      isRight != old.isRight ||
      alive != old.alive;
}

/// The alerts about one matter: a lamp for each, and each with its switch where it opens. One that is off is named in the
/// closed row, for that is what somebody forgets.
class _Group extends StatelessWidget {
  const _Group(this.matter, this.alerts, {required this.ways, required this.auth});

  final _Matter matter;
  final List<Json> alerts;
  final List<Json> ways;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final off = [
      for (final one in alerts)
        if (one['enabled'] != true) inLanguage(strings, one['name'], one['name_ar']),
    ];

    return FoldRow(
      key: ValueKey(matter),
      name: strings(matter.words),
      about: off.isEmpty
          ? null
          : strings('notifications.offNamed', {'names': together(strings, off)}),
      figure: Digits(Decimal.tryParse(alerts.length)),
      beneath: Lamps([
        for (final one in alerts) one['enabled'] == true ? Lamp.lit : Lamp.out,
      ], hue: matter.hue),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in alerts) _Alert(key: ValueKey(one['type']), one, ways: ways, auth: auth),
        ],
      ),
    );
  }
}

/// One kind of alert: whether it is on, and the limits it can be given.
class _Alert extends StatefulWidget {
  const _Alert(this.entry, {super.key, required this.ways, required this.auth});

  final Json entry;

  /// Every way an alert can arrive, connected or not.
  final List<Json> ways;
  final AuthController auth;

  @override
  State<_Alert> createState() => _AlertState();
}

class _AlertState extends State<_Alert> with Acts {
  Json get _rule => mapOf(widget.entry['rule']);
  bool get _on => widget.entry['enabled'] == true;

  /// The limits this alert can be given, each with what it is a number of.
  Map<String, String> _limits(Strings strings) => {
    for (final MapEntry(:key, value: label) in {
      'threshold_amount': strings('notifications.amount', {'currency': isolated(_currency)}),
      'threshold_qty': strings('notifications.quantity'),
      'threshold_days': strings('notifications.days'),
    }.entries)
      if (listOf(widget.entry['thresholds']).contains(key)) key: label,
  };

  String get _currency =>
      '${_rule['threshold_currency'] ?? widget.auth.user?.reportingCurrency ?? ''}';

  /// A limit as somebody writes it: the server keeps six places after the point and says all of them.
  static String _written(Object? held) => switch ('${held ?? ''}') {
    final kept when kept.contains('.') => kept.replaceFirst(RegExp(r'\.?0+$'), ''),
    final kept => kept,
  };

  /// Everything about this alert as it is to be from now on, because the server keeps what it is
  /// sent.
  ///
  /// A way is named only where somebody chose one: an alert that names none follows what is
  /// connected, today and later. One that was chosen and is no longer there is left out, or the
  /// alert could not even be switched off.
  Json _asIsToBe({required bool enabled, required Json limits}) {
    final chosen = [
      if (_rule['channels_chosen'] == true)
        for (final key in listOf(_rule['channels']))
          if (widget.ways.any((way) => way['key'] == key && way['available'] == true)) key,
    ];
    final typed = {
      // A limit nobody changed goes back as it came.
      for (final name in listOf(widget.entry['thresholds']))
        '$name': switch (plainNumber(limits[name])) {
          final same when same == _written(_rule[name]) => '${_rule[name] ?? ''}',
          final changed => changed,
        },
    };

    return {
      'type': widget.entry['type'],
      'enabled': enabled,
      'max_per_day': ?_rule['max_per_day'],
      if (chosen.isNotEmpty) 'channels': chosen,
      for (final MapEntry(key: name, :value) in typed.entries) name: value.isEmpty ? null : value,
      // A currency says nothing without an amount beside it.
      if (typed['threshold_amount']?.isNotEmpty ?? false) 'threshold_currency': _currency,
    };
  }

  Future<void> _switched(bool on) async {
    final done = await act(
      () => widget.auth.notifications.saveRule(_asIsToBe(enabled: on, limits: _rule)),
    );
    if (done && mounted) await SectionedPage.refresh(context);
  }

  Widget _sheet() {
    final strings = Strings.of(context);
    final limits = _limits(strings);

    return FormSheet(
      title: inLanguage(strings, widget.entry['name'], widget.entry['name_ar']) ?? '',
      body: strings('notifications.limitHint'),
      action: strings('app.save'),
      held: {
        for (final name in limits.keys) name: _rule[name] == null ? null : _written(_rule[name]),
      },
      asks: (_) => [
        for (final MapEntry(key: name, value: label) in limits.entries)
          FormAsk.words(name, label, number: true),
      ],
      send: (answers) async {
        await widget.auth.notifications.saveRule(_asIsToBe(enabled: _on, limits: answers));

        return true;
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final limits = _limits(strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SwitchListTile(
          contentPadding: const EdgeInsets.symmetric(vertical: Space.one),
          title: Text(
            inLanguage(strings, widget.entry['name'], widget.entry['name_ar']) ?? '',
            style: context.type.titleSmall,
          ),
          subtitle: ProseText(
            inLanguage(strings, widget.entry['description'], widget.entry['description_ar']) ?? '',
            style: context.type.bodySmall,
          ),
          value: _on,
          onChanged: busy ? null : _switched,
        ),
        if (refusals.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.three),
            child: RefusalNote(refusals),
          ),
        if (limits.isNotEmpty && _on)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.three),
            child: Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                // What it is limited to is the press that changes it.
                for (final MapEntry(key: name, value: label) in limits.entries)
                  ScopePick(
                    label: strings('notifications.limitChange'),
                    value:
                        '$label: ${switch (_rule[name]) {
                          null => strings('notifications.limitNone'),
                          final held => isolated(_written(held)),
                        }}',
                    onTap: () async {
                      final changed = await showSheet<Object?>(context, _sheet());
                      if (changed != null && changed != false && context.mounted) {
                        await SectionedPage.refresh(context);
                      }
                    },
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
