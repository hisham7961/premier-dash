/// The handset, the browser and the tokens are one palette.
///
/// `design/tokens.json` is where a colour is chosen, and `design/build.mjs` writes it out for the web and for
/// `lib/theme/tokens.dart`. Here every colour of the app is read back and held against that file in both themes,
/// so a value changed on one side alone fails, and every tone that is read as a word is measured on the
/// ground behind it.
library;

import 'dart:convert';
import 'dart:io';
import 'dart:math' show pow;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show News;

/// The source of both surfaces, from the repository this package sits in.
File get source {
  for (final path in ['../design/tokens.json', 'design/tokens.json']) {
    if (File(path).existsSync()) return File(path);
  }

  throw StateError('tokens.json not found from ${Directory.current.path}');
}

Map<String, dynamic> get tokens => jsonDecode(source.readAsStringSync()) as Map<String, dynamic>;

/// What the app draws, by the name `tokens.json` gives it.
Map<String, Color> drawn(Shades of) => {
  'page': of.page,
  'tile': of.tile,
  'up': of.up,
  'float': of.floating,
  'line': of.line,
  'edge': of.edge,
  'body': of.body,
  'text': of.text,
  'text-2': of.text2,
  'text-3': of.text3,
  'bone': of.bone,
  'on-bone': of.onBone,
  'signal': of.signal,
  'on-signal': of.onSignal,
  'signal-ink': of.signalInk,
  'in': of.inflow,
  'out': of.outflow,
  'third': of.third,
  'fourth': of.fourth,
  'good': of.good,
  'watch': of.watch,
  'critical': of.critical,
};

void main() {
  for (final dark in [false, true]) {
    final name = dark ? 'dark' : 'light';
    final theme = dark ? AppTheme.dark() : AppTheme.light();
    final of = theme.extension<Look>()!.shades;
    final by = theme.extension<PremierColors>()!;

    test('every colour of the app is the one tokens.json holds in the $name theme', () {
      final held = tokens['colour'] as Map<String, dynamic>;
      drawn(of).forEach((token, color) {
        final hex = (held[token] as Map<String, dynamic>?)?[name] as String?;
        expect(hex, isNotNull, reason: '$token is not in tokens.json');
        expect(
          color,
          Color(0xFF000000 | int.parse(hex!.substring(1), radix: 16)),
          reason: '$name: $token',
        );
      });
    });

    test(
      'what is well, what harms and what is chosen each have the colour of that name, $name',
      () {
        // The screens draw with these names, so two of them changed round would tell a failure as a success.
        for (final (meaning, color, token) in [
          ('text', by.text, 'text'),
          ('muted', by.muted, 'text-2'),
          ('subtle', by.subtle, 'text-3'),
          ('positive', by.positive, 'good'),
          ('negative', by.negative, 'critical'),
          ('warning', by.warning, 'watch'),
          ('info', by.info, 'text-2'),
          ('brand', by.brand, 'bone'),
          ('chartTooltipBackground', by.chartTooltipBackground, 'bone'),
          ('chartTooltipText', by.chartTooltipText, 'on-bone'),
          // The marks of the kit take theirs by the news they tell.
          ('the mark of good news', News.good.of(of), 'good'),
          ('the mark of a warning', News.watch.of(of), 'watch'),
          ('the mark of a failure', News.critical.of(of), 'critical'),
        ]) {
          expect(color, drawn(of)[token], reason: '$name: $meaning is $token');
        }
      },
    );

    test('every tone that is read clears 4.5:1 on each ground it stands on, $name', () {
      for (final (ground, behind) in [
        ('page', of.page),
        ('tile', of.tile),
        ('float', of.floating),
      ]) {
        for (final (tone, color) in [
          ('text', by.text),
          ('muted', by.muted),
          ('subtle', by.subtle),
          ('positive', by.positive),
          ('negative', by.negative),
          ('warning', by.warning),
          ('info', by.info),
          ('brand', by.brand),
          ('in', of.inflow),
          ('out', of.outflow),
          ('signal-ink', of.signalInk),
        ]) {
          expect(
            _contrast(color, behind),
            greaterThanOrEqualTo(4.5),
            reason: '$name: $tone on $ground measures ${_contrast(color, behind)}',
          );
        }
      }
    });

    test('what stands on a chosen thing, on the signal and on a button clears 4.5:1, $name', () {
      for (final (words, ground) in [
        (of.onBone, of.bone),
        (of.onSignal, of.signal),
        (by.chartTooltipText, by.chartTooltipBackground),
        (of.text, of.up),
        (of.text2, of.up),
      ]) {
        expect(
          _contrast(words, ground),
          greaterThanOrEqualTo(4.5),
          reason: '$name: $words on $ground',
        );
      }
    });

    test('the heat of a grid rises, and a count printed on it reads, $name', () {
      final distances = [for (final step in by.heat) _contrast(step, of.tile)];
      for (var at = 1; at < distances.length; at++) {
        expect(distances[at], greaterThan(distances[at - 1]), reason: '$name: step ${at + 1}');
      }
      // The grid shades with the first, the second and the last step, and prints the count in the
      // text's colour on the first two and in the tile's on the last.
      for (final (step, ink) in [(0, by.text), (1, by.text), (3, of.tile)]) {
        expect(
          _contrast(ink, by.heat[step]),
          greaterThanOrEqualTo(4.5),
          reason: '$name: the count on heat step ${step + 1}',
        );
      }
    });
  }

  test('no tone that is read is the same in both themes', () {
    final light = drawn(Shades.light);
    final dark = drawn(Shades.dark);
    for (final name in [
      'text',
      'text-2',
      'text-3',
      'good',
      'watch',
      'critical',
      'in',
      'out',
      'bone',
    ]) {
      expect(light[name], isNot(dark[name]), reason: '$name does not turn with the theme');
    }
  });

  test('the spring of the app runs the course tokens.json writes for the web', () {
    final course = RegExp(r'[\d.]+')
        .allMatches(tokens['spring'] as String)
        .map((one) => double.parse(one.group(0)!))
        .toList();
    for (final (at, height) in course.indexed) {
      expect(spring.transform(at / (course.length - 1)), closeTo(height, 0.02), reason: 'at $at');
    }
  });
}

double _luminance(Color colour) {
  double channel(double value) =>
      value <= 0.03928 ? value / 12.92 : pow((value + 0.055) / 1.055, 2.4).toDouble();

  return 0.2126 * channel(colour.r) + 0.7152 * channel(colour.g) + 0.0722 * channel(colour.b);
}

double _contrast(Color a, Color b) {
  final first = _luminance(a);
  final second = _luminance(b);

  return ((first > second ? first : second) + 0.05) / ((first > second ? second : first) + 0.05);
}
