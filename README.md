# Blokbay Crypto Payment Gateway for HostBill – USDT, USDC, Bitcoin, ETH, SOL

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**Page, setup guide and FAQ:** [https://blokbay.com/crypto-payment-gateway/hostbill](https://blokbay.com/crypto-payment-gateway/hostbill) · **Download:** [latest release](https://github.com/blokbay/hostbill-crypto-payments/releases/latest)

**Blokbay Crypto Payment Gateway for HostBill** is a payment module that lets hosting, VPS, VPN and domain businesses running [HostBill](https://hostbillapp.com) accept crypto payments on invoices. Clients pay in USDT, USDC, Bitcoin (BTC), Ethereum (ETH) or Solana (SOL) from their own wallet, and the money lands directly in your wallet: Blokbay never holds it. The fee is a fixed 1% per payment, and you open the account with an email and a wallet, with no documents to upload.

![Blokbay](assets/blokbay-icon-256.png)

## Why hosting businesses use it

- **Immediate settlement in your wallet.** Each payment is split on-chain by a smart contract at the moment the client pays: you receive 99%, with no payout schedule and no balance waiting to be withdrawn.
- **Non-custodial.** Funds never pass through a Blokbay account, so there is nothing to freeze or hold back.
- **No documents to open an account.** Sign up with an email and the wallet that receives the money. You remain responsible for your own obligations towards your clients.
- **1% fixed per payment.** No monthly fee, no setup fee.
- **Invoices in your currency.** USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED; the client pays the equivalent in crypto at the current rate.

## Facts

| | |
|---|---|
| Module type | HostBill payment module (redirect to the Blokbay payment page) |
| Files | `includes/modules/Payment/blokbay/` (`class.blokbay.php`, `lib/`, `lang/`, `logo.png`) |
| Coins | USDT, USDC, ETH, BTC, SOL (the client picks one on the payment page) |
| Invoice currencies | USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD, AED |
| Fee | 1% per payment, taken by the contract; you receive 99% |
| Custody | None: funds go from the client's wallet to yours |
| Setup | "Connect with Blokbay" in one click from the module settings (PKCE in the browser), or keys pasted by hand |
| Payment confirmation | Signed webhook (HMAC-SHA256) to the module Callback URL, payment read again from the Blokbay API, amount and currency checked against the invoice, one transaction with the Blokbay payment id |
| Client languages | English, Italian, French, German, Spanish, Portuguese, Russian, Chinese, Japanese, Hindi, Korean, Turkish, Indonesian, Arabic, Vietnamese, Polish |
| Tested with | A simulated HostBill environment (local harness of the HostBill classes used); a test on a live installation is in progress |
| Requirements | HostBill with PHP 8.1 or later and cURL, a Blokbay account |
| License | MIT |
| Version | 1.0.0 (December 2026) |

## Installation

1. Download `blokbay-hostbill-<version>.zip` and extract it.
2. Upload the `includes` folder to the root of your HostBill installation. It adds `includes/modules/Payment/blokbay/`.
3. In the HostBill admin area open **Settings > Modules > Payment Modules**, find **Blokbay Crypto Payments (USDC, USDT, BTC, ETH, SOL)** among the inactive modules and activate it.

## Configuration

### Connect with Blokbay in one click (recommended)

Open the settings of the Blokbay module. In the Blokbay box:

- **Connect with Blokbay**: sign in to Blokbay (or create your account with an email, Google, Apple or GitHub), confirm the wallet where you want to be paid and you come back to the same page. The secret key, the public key and the webhook signing secret are written into the module fields and saved with HostBill's own form, and the webhook URL (the module **Callback URL**) is set on your Blokbay account. Nothing to copy.
- **Or start with just a wallet**: enter the wallet address where you want to be paid and your email. Payments work right away; Blokbay creates your account and emails you the link to the dashboard.

How it works: the connection runs in your browser on the module settings page. A random state and a PKCE verifier stay in the session storage of that browser tab; only the SHA-256 of the verifier goes to Blokbay. Blokbay sends you back to the same page with a one-time code (valid 5 minutes), the page checks the state and exchanges the code with `POST /api/v1/connect/token`. Blokbay answers that request only from the exact address (origin) of your HostBill site. The keys are then saved by HostBill with your admin session, and they are never shown on the page. The box reads the Callback URL that HostBill shows for the module; if it cannot find it, paste that address in the optional **Callback URL** field and press Connect again. If Blokbay cannot be reached, the box is hidden and the manual keys below still work.

### Manual setup

In your Blokbay dashboard, section **Payments from your site**:

1. Copy the **secret key** (`sk_live_...`) and paste it in the module settings.
2. Set the **webhook URL** to the **Callback URL** that HostBill shows for this module (it looks like `https://<your HostBill address>/index.php?cmd=callback&module=<id>`).
3. Copy the **webhook signing secret** (`whsec_...`) and paste it in the module settings.
4. Optional: paste the **public key** (`pk_live_...`); webhooks from any other Blokbay account are then refused.

Leave **API address** empty. To try it, create the 1 $ test payment from the same dashboard section: it is a real payment that costs a few cents of network fee on Polygon or Base.

## How it works

1. The invoice shows a **Pay with crypto** button. Opening an invoice does not call the Blokbay API: the button carries a token signed with your secret key (invoice, amount, currency, day).
2. When the client presses it, the module creates the payment with `POST /api/v1/payments` (amount and currency of the invoice, reference `hostbill:<site>:<invoice id>:<seal>`, `Idempotency-Key`) and redirects the client to the Blokbay payment page. The seal is an HMAC of site, invoice, amount and currency made with your webhook signing secret. A double click reuses the same payment.
3. The client pays from their wallet. Blokbay sends a signed `payment.paid` webhook to the module Callback URL. The module checks the `Blokbay-Signature` header (`t=<unix>,v1=<HMAC-SHA256 of "<t>.<body>">`, 5 minutes tolerance), reads the payment again with `GET /api/v1/payments/<id>`, checks the reference and the seal, then reads the invoice (status, currency, amount still due) and adds one transaction with the Blokbay payment id as transaction id. The same payment is never recorded twice.
4. The client comes back to the Callback URL with `blokbay_payment=<id>`: the same checks run (so the invoice is paid even if the webhook is late), then the client lands on the invoice.

Wrong signatures answer 401 and an unreachable API answers 503, so Blokbay delivers the webhook again later (after 1 min, 5 min, 30 min, then 2, 6, 12, 24 and 24 hours). A payment whose amount or currency does not match the invoice is not applied: the module log says so and you can apply it by hand.

## Frequently asked questions

**How do I accept USDT on HostBill?**
Install this module, connect it with Blokbay (or paste your keys and webhook secret) and activate it. Your clients see "Pay with crypto" on every unpaid invoice and can pay in USDT, USDC, BTC, ETH or SOL.

**Does Blokbay hold my money?**
No. The payment goes from the client's wallet to yours through the Blokbay contract, which keeps 1% and sends you 99% in the same transaction.

**Do I need to send documents to open an account?**
No. You open the account with an email and the wallet that receives the payments.

**What happens if the invoice changes after the client started paying?**
The module compares the amount paid with the amount still due on the invoice. If they differ, or the invoice was already paid in another way, the payment is not applied and the module log tells you to apply it by hand or add it as credit.

**Can I use it for recurring hosting invoices?**
Yes, every invoice HostBill generates can be paid with this module. Payments are one-time: clients pay each invoice from their wallet; there is no automatic charge.

**Are refunds supported from HostBill?**
No. Crypto payments are final; a refund is a new transfer from your wallet to the client.

## Limits

- One-time payments only (no stored payment method, no automatic recurring charge, no refunds from HostBill).
- Invoices in currencies other than the ten above are not offered the crypto button.
- Tested with a simulated HostBill environment: a local harness that reproduces the HostBill parts used by the module (`PaymentModule` with `drawForm()`, `callback()`, `addTransaction()`, `_transactionExists()`, `logActivity()`, the internal API wrapper with `getInvoiceDetails` and `getCurrencies`, the Callback URL and the settings form). HostBill's module API is not publicly documented in full, so the module follows the pattern of public HostBill payment modules and HostBill's documented API answers. A test on a live HostBill installation is in progress.
- Where the internal API wrapper is not available, the module still checks the seal of the reference (the amount and currency HostBill asked the module to collect when the payment was created) and never records the same payment twice.

## Links

- HostBill module page: https://blokbay.com/crypto-payment-gateway/hostbill
- Blokbay crypto payment gateway: https://blokbay.com/crypto-payment-gateway
- API reference: https://blokbay.com/docs/api
- Support: mail@blokbay.com

## License

MIT. See [LICENSE](LICENSE).
