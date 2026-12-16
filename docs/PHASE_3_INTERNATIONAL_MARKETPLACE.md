# Phase 3 — International market and currency foundation

## Delivered in this increment
- Added configurable customer markets for Nigeria, United States, United Kingdom, Ireland, Germany, France, Canada and Australia.
- Kept Nigeria (NG / NGN) as the default market.
- Added market and currency validation through the `MarketCurrency` domain service.
- Added a cached USD-based exchange-rate provider with a six-hour cache, stale-rate fallback and a fail-closed response when neither fresh nor stale rates are available.
- Added a customer-facing display-market selector for desktop and mobile; the selected market is persisted in the session.
- Added approximate localized display prices to product cards and product detail pages without changing stored product prices.
- Added supplier product image URL validation, upload validation, and preservation of existing gallery images when the URL field is omitted.
- Added unit and feature coverage for currency conversion, exchange-rate provider behavior, market selection, localized price rendering and supplier gallery updates.

## Important financial and fulfilment boundaries
- Display currency is informational only. It is not a payment, settlement or shipping currency.
- Existing checkout and Paystack payments remain NGN-only.
- Product source prices, order amounts, shipping calculations and supplier settlement behavior are not changed by this increment.
- Stripe remains disabled. No international payment settlement is enabled.
- The market selector is labelled as a display market; it does not claim to set or confirm the shipping destination.

## Verification completed
- Full local test suite on PHP 8.4.28: **23 tests, 70 assertions, 0 failures**.
- PHP syntax checks passed for all seven modified PHP files checked.
- `git diff --check` passed.
- These are local verification results. A successful GitHub Actions run, Hostinger deployment test and production checkout test have not been established by this document.

## Remaining work before international checkout or fulfilment
1. Define seller pricing, order currency and settlement-currency rules.
2. Design country-aware shipping destinations, rates, delivery estimates and mixed-cart fulfilment.
3. Confirm supported payment methods, merchant eligibility, currencies, fees and settlement capabilities before implementing additional payment gateways.
4. Add end-to-end tests for international shipping, payment and order flows.
5. Review and approve the changes separately before merging or deploying. This PR does not authorize a production rollout.
