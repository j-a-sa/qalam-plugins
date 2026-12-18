# Changelog

## 1.1.2

- Orders, subscriptions and reviews show in Tools > Personal data. Orders and subscriptions are kept on erase for tax records; reviews are deleted.
- Order alerts go to the administration email in Settings when the store alert address is empty.
- Needs Qalam 1.0.0-rc.4.

## 1.1.1

- A refund also cancels the order, so gift cards, points, coupons and stock are reversed. Cancelling the order that earned an invite bonus takes both bonuses back. Saving a product option refreshes the store pages.

## 1.1.0

- Checkout hooks for other plugins: `qalam-store.quote.discounts` adds discounts that lower the taxed price like a coupon, `qalam-store.quote.tenders` pays part of an order from a balance without changing its VAT, `qalam-store.checkout.claim` takes those balances inside the checkout transaction, and `qalam-store.cart.fields` adds fields to the cart.
- Orders keep these lines and the amount paid from balances. Payment methods charge only what is left to pay, and an order a balance pays in full is marked paid with no payment method.
- The cart, order page, order email and admin show the balance lines and what is left to pay.
- Gift cards and store credit, off by default (Settings > Gift cards). Products marked "Gift card" are sold without VAT or shipping and take no share of discounts. Each card bought is emailed with its code once the order is paid. Customers pay with a code in the cart, and members with a verified email can use their store credit without one. Spending a card counts as a payment, so the goods it buys are taxed as usual. Codes are stored encrypted, and wrong codes are rate-limited. Staff can issue cards and credit, adjust balances, disable cards and resend codes. A public page at /gift-cards/balance shows a card's balance and expiry. It is never indexed or cached, it never echoes or logs the code, and it answers "cannot be used" for unknown, used-up, disabled and expired cards alike. It uses the cart's limit on wrong codes, a route throttle and the honeypot and timing checks of other public forms.
- Loyalty points and invite links, off by default (Settings > Loyalty points). They work only while Qalam Memberships is active; Store does not require it. Members earn points on paid orders, counted on the products after discounts (gift cards excluded), and spend them in the cart, from a minimum and up to a set share of the order. An invite link gives both members points when the friend's first order is paid. Members have a points page at /loyalty, and staff get a ledger with manual adjustments.
- Subscriptions: gift cards, store credit and points can pay the first order of a subscription. An order a balance pays in full renews like a free trial: no card is saved, and each renewal is paid by the usual pay link. Store credit used on the first order also pays what it can of each renewal before a saved card is charged, through the new `qalam-store.renewal.tenders` filter and the same claim filter as checkout, inside the transaction that creates the renewal. If the claim fails, the renewal is billed in full. When the customer changes how an unpaid renewal is paid and its total changes, the balances on it never pay more than the new total. What they paid over it goes back to them in the same transaction, through the new `qalam-store.checkout.release` filter, and a renewal the balances now pay in full is marked paid with no gateway. If a balance can't take its share back, the renewal stays as it was. Gift card codes and points stay on the first order, because they need the customer at checkout.
- Signed-in members get their points and store credit in the cart and at checkout: the cart and checkout requests now open the member's session.
- Order pages mark gift card lines as outside the scope of VAT.
- The store, cart, wishlist, product, order and subscription pages are served in every enabled language, under the language prefix (for example /en/store), with hreflang links and sitemap entries for each language. Orders placed in English open in English, and order addresses use the comma of the order's language.
- The back link on a product page points the right way in Arabic.
- When a product's address changes, the old address in every language (for example /en/store/old-name) is reported as moved, so the SEO plugin redirects each one to the new address.
- Cancelling an order gives back the gift card balances and points spent on it, and disables the cards and takes back the points it earned. Reopening it reverses this, with an admin note for any shortfall.

## 1.0.0

- First release, for Qalam 1.0.
