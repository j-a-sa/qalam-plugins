# Qalam Payments

Adds card payment to Qalam Store (1.4.5 or later). The store owner picks one of these gateways under "Payment gateway" in the settings:

| Gateway | How the shopper pays | What you enter |
| --- | --- | --- |
| Moyasar | Moyasar's hosted invoice page | Secret key (`sk_test_` or `sk_live_`) |
| Tap | Tap's hosted page (every method enabled on your Tap account) | Secret key |
| HyperPay | Card form on your site (COPYandPAY); the shopper picks mada or Visa/Mastercard first | Access token, Visa/Mastercard entity ID, mada entity ID, test mode |
| Geidea | Geidea Checkout window on your site | Country, merchant public key, API password |

Shoppers see one option at checkout, "Card payment (mada, Visa, Mastercard)"; they never choose the gateway. Orders placed before the owner switches gateway can still be paid and confirmed with the old one while its details stay filled in.

## How a payment is confirmed

1. At checkout the order is placed unpaid, and the shopper goes to `/payments/pay/{order}` (the link carries the order's secret token and never names the gateway).
2. The plugin creates the payment at the gateway and sends the shopper there.
3. When the shopper comes back (`/payments/return/{id}`), or the gateway calls `/payments/webhook/{gateway}`, the plugin asks the gateway's API for the payment with your own keys. Values in the return address or the webhook body are never trusted on their own.
4. The order becomes paid only when the gateway reports it paid for exactly the order total in the store currency. Otherwise the order stays unpaid and, for a mismatch, staff get a note on the order.

A shopper who leaves without paying can pay later from the order page ("Pay now"). Unpaid orders are still cancelled by the store after the hours set in its settings. If a payment arrives after that, the order is reopened when the stock is still there; otherwise staff get a note to refund it.

## Notes

- While a gateway runs on test credentials (an `sk_test_` key, or HyperPay test mode), checkout shows "(test mode)" next to it. A Tap charge read with a live key must also be a live-mode charge.
- Refunds: with Qalam Store 1.4.6, a paid card order has "Refund to card" in the order list and order page. It refunds the whole amount through Moyasar, Tap or HyperPay and marks the order refunded. Geidea refunds are made in Geidea's dashboard; mark the order refunded in Qalam afterwards.
- HyperPay test mode uses `eu-test.oppwa.com` with `testMode=EXTERNAL`; live uses `eu-prod.oppwa.com`.
- Every five minutes (or after a page view on sites without a cron job) the plugin asks the gateway about checkouts that never reported back, such as a HyperPay payment whose shopper closed the page, or a failed webhook. Webhooks get HTTP 503 when the gateway could not be asked, so the gateway retries. Geidea checkouts are settled from the return address or the webhook, since they carry Geidea's order id.
- Shoppers never see the company name on Qalam's pages, links or emails; staff see "Card via Moyasar" and so on in the order list. Moyasar and Tap send the shopper to their own branded payment page, which Qalam cannot change.
- An order that costs nothing is marked paid without a card. Moyasar needs at least 1.00; below that the order page asks the shopper to contact the store.
- Moyasar invoices expire 30 minutes after they are created. A payment that arrives after the store cancelled the order reopens it when the stock is still there (with a note for staff), otherwise staff get a note to refund it.
- Payments made with test credentials get a payment reference starting with `TEST `.
- If Qalam Security enforces a Content Security Policy, allow the HyperPay host (`eu-test.oppwa.com` / `eu-prod.oppwa.com`) or the Geidea checkout host for your country in `script-src`, `frame-src` and `connect-src`.
- Off on the public demo.
