# QPayPro payment gateway

This is the credit-card gateway I wrote to take payments through QPayPro (the VisaNet Guatemala processor) in a custom e-commerce checkout. I've pulled the core out of the wider system and packaged it here as a small, self-contained example of how I integrate a third-party payment API.

The whole thing is one class, `QPayProGateway`, plus a usage example. You hand it the order, the card, and the browser's device-fingerprint data; it authorises the charge and hands back a structured result you can act on and log.

## What it does

`charge()` assembles the request QPayPro expects, posts it over cURL, and normalises the response into a predictable shape:

```php
$gateway = new QPayProGateway($config);
$result  = $gateway->charge($order, $card, $device);

if ($result['success']) {
    // store $result['order_key'] with the order
}
```

The result is always the same array — `success`, a human-readable `message`, the `order_key` to persist, and the `raw` response for logging — so the calling code never has to know the shape of QPayPro's JSON.

## The decisions worth reading

**Environment switching lives in the constructor.** Pass `environment => 'production'` and the class uses your live credentials against the live endpoint; anything else falls back to sandbox with QPayPro's public test credentials baked in as constants. There's no scattering of `if (sandbox)` through the request code — the decision is made once, up front, and the rest of the class just uses whatever was chosen.

**A per-order key so only the buyer can pull up their order.** `generateOrderKey()` derives an HMAC-SHA256 of the customer's email, keyed by the order ID:

```php
return hash_hmac('sha256', $email, md5("QPAY{$orderId}"));
```

It's stored alongside the order and required to view the order summary later, so an order reference on its own isn't enough to read someone else's purchase.

**Line items formatted where the formatting lives.** QPayPro wants the cart as a single pipe-delimited string (`name<|>sku<|>qty<|>price<|>N<|>`). Rather than build that inline, `formatLineItems()` maps each cart item into that shape in one place — easy to read, easy to change if the format ever does.

**Fraud signals and card hygiene.** The request carries the `device_fingerprint_id` and `finger` values from QPayPro's browser script, which the processor uses for fraud scoring. The card fields are flagged in the code as never-log, the card number is stripped to digits before sending, and cURL runs with `SSL_VERIFYPEER` and `SSL_VERIFYHOST` on — the defaults you want for anything touching a card.

## Using it

Copy `config.example.php` to `config.php` and fill in your merchant values:

```php
return [
    'environment'   => 'sandbox',   // 'sandbox' or 'production'
    'x_login'       => 'YOUR_LOGIN',
    'x_private_key' => 'YOUR_PRIVATE_KEY',
    'x_api_secret'  => 'YOUR_API_SECRET',
    'currency'      => 'USD',        // 'USD' or 'GTQ'
];
```

`examples/process-payment.php` runs the full flow end to end. You'll need PHP 7.4+ with the `curl` and `openssl` extensions, and QPayPro's fingerprint script embedded on the checkout page so you have `device_fingerprint_id` and `finger` to pass in.

A note on the sandbox credentials in the source: those are QPayPro's own public test values, safe to commit. Your real `x_login` / `x_private_key` / `x_api_secret` belong in `config.php` (which is git-ignored), never in the class.
