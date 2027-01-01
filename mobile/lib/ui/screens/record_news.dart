/// What a record's state is worth saying about.
///
/// Odoo keeps a state on every record, and a register used to draw all of them the same way: a coloured chip on
/// every row, green for the usual one. A register of two hundred confirmed orders was then two hundred green
/// chips, and the one cancelled order among them had to be found by reading the colour of each.
///
/// `SYSTEM.md`: the usual state is plain text without a colour, and a chip is for what is not usual. So each of
/// these says which state of its kind is the usual one ([News.calm], drawn as plain words), which is worth a
/// look ([News.watch]) and which inverts the meaning of the figure beside it ([News.critical]). The words
/// themselves do not change: they are still `…states.<state>` out of the translations, said in full.
library;

import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../kit/mark.dart';

/// A sales order. Confirmed and completed are what nearly every row says; a quotation is not an order yet, and
/// a cancelled one carries an amount that counts for nothing.
News orderNews(String state) => switch (state) {
  'sale' || 'done' => News.calm,
  'cancel' => News.critical,
  'draft' || 'sent' => News.watch,
  // A state this app has no name for is shown by its own.
  _ => News.watch,
};

/// A purchase order, in Odoo's own words for it.
News purchaseNews(String state) => switch (state) {
  'purchase' || 'done' => News.calm,
  'cancel' => News.critical,
  'draft' || 'sent' => News.watch,
  // A state this app has no name for is shown by its own.
  _ => News.watch,
};

/// A posted invoice is the usual one; a draft is not in the books yet.
News invoiceNews(String state) => switch (state) {
  'posted' => News.calm,
  'cancel' => News.critical,
  'draft' => News.watch,
  _ => News.watch,
};

/// Whether an invoice has been settled. Nothing paid is money owed and is said so; part paid is worth a look;
/// paid is the state of most of a register and is plain.
News invoicePaymentNews(String? state) => switch (state) {
  'paid' || 'in_payment' => News.calm,
  'partial' => News.watch,
  'reversed' || 'invoicing_legacy' => News.watch,
  _ => News.critical,
};

/// A payment that is through is the usual one. One that was refused inverts the figure.
News paymentNews(String state) => switch (state) {
  'paid' || 'posted' || 'reconciled' => News.calm,
  'cancel' || 'rejected' => News.critical,
  'in_process' || 'draft' => News.watch,
  _ => News.watch,
};

/// A delivery on its way through the warehouse is not news; one that is waiting on something is, and a cancelled
/// one did not happen.
News deliveryNews(String state) => switch (state) {
  'cancel' => News.critical,
  'draft' || 'confirmed' || 'assigned' || 'done' => News.calm,
  _ => News.watch,
};

/// How much of a purchase order has arrived. What arrived in full is the end of the matter and is plain; part
/// of a delivery is the thing worth seeing.
News receiptNews(String? status) => switch (status) {
  'partial' => News.watch,
  _ => News.calm,
};

/// Whether the supplier has billed for a purchase order.
News billingNews(String? status) => switch (status) {
  'to invoice' => News.watch,
  _ => News.calm,
};

/// Why a figure of a record is not known or not for this reader, in words; null where the figure stands.
String? whyUnknown(Strings strings, Metric metric) =>
    metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
