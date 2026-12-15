# Veyora phased marketplace implementation plan

This is an approved delivery plan, not a claim that every listed feature is already implemented.

## Confirmed business rules
- Ibadan domestic manual-product delivery: maximum NGN 2,500.
- Other Oyo State: NGN 5,000.
- Domestic destinations outside Oyo State: minimum NGN 5,000; seller/logistics quote may be higher.
- Receiver-paid domestic manual delivery remains separate from Paystack product payment.
- CJ/international supplier freight remains prepaid online. CJ products are never reclassified as domestic.
- Mixed carts keep CJ freight prepaid and domestic manual delivery payable to the courier on arrival.
- Seller subscriptions: Starter NGN 5,000/month; highest tier NGN 15,000/month; middle tier and entitlements configurable by admin.
- Paystack remains active. Stripe is reserved but disabled until separately implemented and tested.

## Delivery sequence
1. Enforce the outside-Oyo NGN 5,000 floor in shipping service and regression tests.
2. Introduce a payment gateway contract while retaining Paystack and current NGN checkout.
3. Add country/currency configuration and currency-aware price/quote handling. Exchange-rate conversion alone is not proof of settlement support.
4. Add seller account classification (individual/business), verification requirements and admin review.
5. Add subscription plans, entitlements, invoices/payment records, renewals, grace periods and admin controls. Starter NGN 5,000 and top tier NGN 15,000 are initial prices; middle plan is configurable within these bounds.
6. Add a Stripe adapter behind the gateway contract. Keep disabled until credentials, supported-country/currency rules, webhook signature verification, idempotency and sandbox tests are complete.
7. Complete mixed-cart fulfilment using separate seller and CJ fulfilment records with independent tracking and status transitions.
8. Add delivery confirmation, dispute windows/holds and an auditable seller payable ledger.
9. Add payout eligibility, approval, reconciliation and payout audit trails.
10. Complete admin reporting, monitoring and end-to-end tests.

## Safety and deployment constraints
- Do not delete or rewrite existing orders, payments, seller records or customer records.
- Use additive migrations with safe defaults and explicit rollback plans.
- Do not disable RLS. Review grants and policies for service-role-only operational tables.
- Never expose Supabase service-role, Paystack secret or Stripe secret keys to frontend code or Git.
- Do not change production environment settings, APP_KEY, live payment provider settings or deployment without explicit deployment approval and verified tests.
- Hostinger production deployment and real payment tests are separate release gates.
