# Phase 3 — International market and currency foundation

## Delivered in this increment
- Added configurable country-market definitions for Nigeria, United States, United Kingdom, Ireland, Germany, France, Canada and Australia.
- Kept Nigeria (NG / NGN) as the default market.
- Added a pure domain service to validate enabled markets and supported display currencies.
- Added conversion math for display-only amounts using rates expressed as units per USD.
- Added unit tests for defaults, normalization, disabled markets, unsupported currencies, conversion, same-currency handling and missing rates.

## Important financial boundary
This increment does not enable international payment settlement. It does not change checkout, product source prices, order currency, Paystack configuration, Stripe configuration, shipping calculations or production environment variables. Existing checkout remains NGN-only until a separate, tested settlement design is approved.

## Next engineering steps
1. Connect a trusted, cached FX-rate provider to the display service with stale-rate and failure policies.
2. Add customer market selection and persist the selected market in session/profile.
3. Render localized display prices without changing stored product prices.
4. Define explicit seller pricing and settlement-currency rules before changing checkout.
5. Add country-aware international shipping and end-to-end regression coverage.

## Verification
The unit test file is committed but has not yet been executed in the Hostinger or CI environment. This branch is not approved for production deployment.
