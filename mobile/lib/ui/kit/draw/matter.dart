/// Which hue a line of the money has. One table, so that the cost of what was sold is the same colour in the river of the
/// first page, in the fall of the finance page and in the row beside either of them.
library;

import '../../../theme/app_theme.dart';

/// By the name the server has for it. What is not here has no hue of its own.
HueStep Function(Spectrum hues)? hueOfLine(String key) => switch (key) {
  'net_invoiced_sales' ||
  'ledger_revenue' ||
  'gross_profit' ||
  'operating_profit' ||
  'net_profit' => (hues) => hues.violet,
  'cost_of_sales' => (hues) => hues.amber,
  'operating_expenses' => (hues) => hues.coral,
  'cash' || 'cash_position' || 'collections' => (hues) => hues.azure,
  'receivables' => (hues) => hues.coral,
  'payables' => (hues) => hues.mute,
  'stock_value' || 'inventory_value' => (hues) => hues.amber,
  _ => null,
};
