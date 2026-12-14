# Changelog

## 1.1.0

- Checkout hooks for other plugins: `qalam-store.quote.discounts` adds discounts that lower the taxed price like a coupon, `qalam-store.quote.tenders` pays part of an order from a balance without changing its VAT, `qalam-store.checkout.claim` takes those balances inside the checkout transaction, and `qalam-store.cart.fields` adds fields to the cart.
- Orders keep these lines and the amount paid from balances. Payment methods charge only what is left to pay, and an order a balance pays in full is marked paid with no payment method.
- The cart, order page, order email and admin show the balance lines and what is left to pay.

## 1.0.0

- First release, for Qalam 1.0.
