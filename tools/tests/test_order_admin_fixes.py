"""The order's status rules on the order screen (specs/087-orders-admin-fixes, slice 1; ORD-08, ORD-14, ADM-87, ADM-91).

The cancellation reason is asked for only where the order can be cancelled (FR-010); staff cannot refund a cash order no
payment was taken for (FR-011); an order closed as Delivery Failed says so (FR-012); and the button to COD Collected
carries that status's name (FR-013). The real classes run in the harness of `test_order_next_steps`. Each test is named
after the criterion it proves.
"""

from __future__ import annotations

import re
import unittest

from tools.tests import test_order_next_steps as screen

NEVER_PAID = "Order status not changed: no payment was taken for this cash on delivery order, so there is nothing to refund."
CLOSED = " The order is closed as Delivery Failed."
CLOSING = "This order is closed: the parcel was not delivered and no payment was taken, so there is nothing to refund. "
RETURNS = "When the parcel is back, its items return to stock through the ERP."
OWN = "For an item on the store's own stock, use Put returned items back in stock below when the parcel is with you."
BEFORE_CASH = ["on-hold", "processing", "preparing", "shipped", "out-for-delivery", "cancelled", "delivery-failed"]
CAPS = screen.caps(True)


def refund_shown(order: dict) -> bool:
    return "refunded" in [b[0] for b in screen.run([{"do": "buttons", "order": order, "caps": CAPS}])[0]]


def refusal(order: dict, **more: object) -> str | None:
    return screen.run([{"do": "check", "order": order, "to": "refunded", "caps": CAPS, **more}])[0]


class CancellationReason(unittest.TestCase):
    def test_ac7_the_reason_is_asked_for_exactly_where_the_order_can_be_cancelled(self) -> None:
        statuses = [s for s in screen.STATUSES if s != "cancelled"] + ["auto-draft", "draft", "checkout-draft", "new", ""]
        got = screen.run([{"do": "reason_field", "order": screen.order(s)} for s in statuses])
        for status, (html, allowed) in zip(statuses, got):
            with self.subTest(status=status):
                self.assertEqual('name="mizzey_cancellation_reason"' in html, allowed)
                if not allowed:
                    self.assertEqual(html, "", "no empty row is left behind")
        self.assertEqual({s for s, (_, allowed) in zip(statuses, got) if not allowed},
                         {"shipped", "out-for-delivery", "cod-collected", "completed", "delivery-failed", "refunded"})

    def test_ac7_a_cancelled_order_still_shows_its_reason(self) -> None:
        order = screen.order("cancelled") | {"meta": {"_mizzey_cancellation_reason": "Changed <b>mind</b>"}}
        html = screen.run([{"do": "reason_field", "order": order}])[0][0]
        self.assertIn("Cancellation reason:", html)
        self.assertNotIn("<textarea", html)
        self.assertNotIn("<b>", html)


class NothingToRefund(unittest.TestCase):
    def test_ac8_a_cash_order_nothing_was_collected_for_has_no_refund_and_the_guard_says_why(self) -> None:
        for status in BEFORE_CASH:
            with self.subTest(status=status):
                order = screen.order(status, cash=True)
                self.assertFalse(refund_shown(order))
                self.assertEqual(refusal(order), NEVER_PAID + (CLOSED if status == "delivery-failed" else ""))

    def test_ac8_a_parcel_the_carrier_reported_delivered_may_be_refunded_and_is_never_called_unpaid(self) -> None:
        for status in ("preparing", "shipped", "out-for-delivery", "delivery-failed"):
            with self.subTest(status=status):
                order = screen.order(status, cash=True) | {"meta": {"_mizzey_carrier_reported_delivered": "1"}}
                self.assertTrue(refund_shown(order))
                self.assertIsNone(refusal(order))
                self.assertNotIn("no payment was taken", screen.run([{"do": "render", "order": order, "caps": CAPS}])[0])

    def test_ac8_a_cash_order_also_paid_by_card_may_be_refunded_and_is_never_called_unpaid(self) -> None:
        # The shopper left the card page, placed the order as cash, then paid in the old tab (specs/073).
        def paid(status: str, outcome: str) -> dict:
            event = {"provider": "paytabs", "kind": "payment", "reference": "TST1", "outcome": outcome, "amount": 10000, "currency": "EGP"}
            return screen.order(status, cash=True) | {"meta": {"_mizzey_payment_events": [event]}}
        for status in BEFORE_CASH:
            with self.subTest(status=status):
                self.assertTrue(refund_shown(paid(status, "success")))
                self.assertIsNone(refusal(paid(status, "success")))
                self.assertNotIn("no payment was taken", screen.run([{"do": "render", "order": paid(status, "success"), "caps": CAPS}])[0])
                self.assertFalse(refund_shown(paid(status, "failed")), "a card attempt that failed took nothing")

    def test_ac8_card_orders_collected_cash_and_delivered_cash_keep_refund(self) -> None:
        kept = [screen.order(s) for s in BEFORE_CASH] + [screen.order(s, cash=True, collected="100") for s in BEFORE_CASH]
        kept += [screen.order("completed", cash=True), screen.order("cod-collected", cash=True)]
        for order in kept:
            with self.subTest(order=order):
                self.assertTrue(refund_shown(order))
                self.assertIsNone(refusal(order))

    def test_ac8_staff_without_the_refund_permission_are_told_that_first(self) -> None:
        self.assertIn("needs the refund permission", refusal(screen.order("processing", cash=True), caps=screen.caps(False)))

    def test_ac8_a_move_that_is_not_staffs_is_not_refused(self) -> None:
        self.assertIsNone(refusal(screen.order("delivery-failed", cash=True), staff=False))

    def test_ac8_woocommerces_own_move_after_a_recorded_refund_still_saves(self) -> None:
        got = screen.run([{"do": "before_save", "order": screen.order("delivery-failed", cash=True), "to": "refunded", "manual": m, "caps": CAPS}
                          for m in (False, True)])
        for written in got:
            # The first entry into Refunded, and the time in the status it has now (specs/094 FR-015).
            self.assertEqual(len(written), 2, "the entry into Refunded is recorded: the save was not refused")
            self.assertIn("refunded", written[0])
            self.assertIn("_mizzey_status_since", written[1])


class ClosingLine(unittest.TestCase):
    def test_ac8_delivery_failed_says_the_order_is_closed_and_how_the_goods_return(self) -> None:
        cash, collected, card = screen.run([{"do": "notes", "order": o} for o in (
            screen.order("delivery-failed", cash=True), screen.order("delivery-failed", cash=True, collected="100"), screen.order("delivery-failed"))])
        self.assertEqual(cash, [CLOSING + RETURNS, OWN])
        self.assertEqual(collected, [RETURNS, OWN])
        self.assertEqual(card, [RETURNS, OWN])

    def test_093_ac9_once_the_parcel_is_handled_the_note_no_longer_points_to_the_button(self) -> None:
        order = screen.order("delivery-failed") | {"meta": {"_mizzey_parcel_put_back": {"at": 1, "by": 5}}}
        notes, html, before = screen.run([{"do": "notes", "order": order}, {"do": "render", "order": order, "caps": CAPS},
                                          {"do": "render", "order": screen.order("delivery-failed"), "caps": CAPS}])
        self.assertEqual(notes, [RETURNS])
        self.assertNotIn("Put returned items back", html)
        self.assertIn('<p class="description mizzey-put-back-pointer">For an item', before, "order-put-back.js takes it away in place")

    def test_ac8_no_other_status_has_the_line(self) -> None:
        statuses = [s for s in screen.STATUSES if s != "delivery-failed"]
        for status, notes in zip(statuses, screen.run([{"do": "notes", "order": screen.order(s, cash=True)} for s in statuses])):
            with self.subTest(status=status):
                self.assertNotIn("return to stock", " ".join(notes))

    def test_ac8_the_row_prints_the_line_with_no_button(self) -> None:
        html = screen.run([{"do": "render", "order": screen.order("delivery-failed", cash=True), "caps": CAPS}])[0]
        self.assertIn("This order is closed", html)
        self.assertNotIn("<button", html)

    def test_ac8_the_delivery_failed_question_says_what_it_closes(self) -> None:
        orders = [screen.order("out-for-delivery", cash=True), screen.order("shipped", cash=True, collected="100"), screen.order("shipped")]
        asked = [re.search(r'value="delivery-failed" data-mizzey-confirm="([^"]*)"', html).group(1)
                 for html in screen.run([{"do": "render", "order": o, "caps": CAPS} for o in orders])]
        self.assertEqual(asked[0], "Mark order 77 as Delivery Failed? This closes the order: no payment was taken, so there is nothing to refund.")
        self.assertEqual(asked[1:], ["Mark order 77 as Delivery Failed? After this the order can only be refunded."] * 2)


class OneName(unittest.TestCase):
    def test_ac9_the_button_to_cod_collected_carries_the_statuss_name(self) -> None:
        for status in ("shipped", "out-for-delivery"):
            labels = {b[0]: b[1] for b in screen.run([{"do": "buttons", "order": screen.order(status, cash=True)}])[0]}
            self.assertEqual(labels["cod-collected"], "Mark as COD collected, awaiting remittance")


if __name__ == "__main__":
    unittest.main()
