# QPayPro Payment Gateway

A reference implementation for processing credit card payments through the QPayPro API (VisaNet Guatemala) using PHP.

This integration was built for an e-commerce checkout, supporting dual sandbox/production environments, HMAC-SHA256 order signing, device fingerprinting for fraud prevention, and structured cart line item formatting.

---

## What it does

1. **Payment processing** — POSTs a JSON charge request to QPayPro's checkout API with full cardholder, billing, and cart data.
2. **Sandbox/production switching** — automatically selects the correct endpoint and test credentials based on the environment.
3. **Order signing** — generates an HMAC-SHA256 key per order for secure verification and storage.
4. **Cart line item formatting** — converts cart items into QPayPro's pipe-delimited `x_line_item` format.
5. **Device fingerprinting** — includes `device_fingerprint_id` and `finger` fields required by QPayPro for fraud detection.
6. **Response handling** — parses the JSON response and returns a structured result with success/failure status and transaction message.

---

## File structure

```
qpaypro-payment-gateway/
├── src/
│   └── QPayProGateway.php      # Core payment gateway class
├── examples/
│   └── process-payment.php     # End-to-end usage example
├── config.example.php          # Configuration template
└── README.md
```

---

## Requirements

- PHP 7.4+
- `curl` extension enabled
- `openssl` extension enabled (for HMAC-SHA256 signing)
- A QPayPro merchant account (contact [qpaypro.com](https://qpaypro.com))

---

## Configuration

Copy `config.example.php` to `config.php`:

```php
return [
    'environment'  => 'sandbox',   // 'sandbox' or 'production'
    'x_login'      => 'YOUR_LOGIN',
    'x_private_key'=> 'YOUR_PRIVATE_KEY',
    'x_api_secret' => 'YOUR_API_SECRET',
    'currency'     => 'USD',       // 'USD' or 'GTQ'
];
```

---

## API endpoints

| Environment | URL |
|---|---|
| Sandbox     | `https://api-sandboxpayments.qpaypro.com/checkout/api_v1` |
| Production  | `https://api-payments.qpaypro.com/checkout/api_v1`        |

---

## Payment flow

```
Browser                     Your Server                    QPayPro API
   |                             |                               |
   |-- POST checkout form -----> |                               |
   |                             |-- POST JSON charge request -> |
   |                             |                               |-- Authorize card
   |                             |<-- JSON response ------------ |
   |                             |    { result: 1, ... }         |
   |<-- Redirect + result ------ |                               |
```

---

## Device fingerprinting

QPayPro requires device fingerprint data for fraud prevention. You must embed QPayPro's fingerprint script in your checkout page and pass the resulting values in the payment request:

```html
<!-- Add to checkout page -->
<script src="https://h.online-metrix.net/fp/tags.js?org_id=YOUR_ORG_ID&session_id=YOUR_SESSION_ID"></script>
```

Then pass `device_fingerprint_id` and `finger` in your POST data.

---

## Security notes

- Never log or store raw card numbers (`cc_number`, `cc_cvv2`).
- Always use `CURLOPT_SSL_VERIFYPEER => true` and `CURLOPT_SSL_VERIFYHOST => 2` in production.
- Store credentials in environment variables, not in source code.
