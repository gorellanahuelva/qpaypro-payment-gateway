<?php
/**
 * Example: Process a QPayPro payment
 *
 * Demonstrates a full charge request in sandbox mode.
 * Replace the sample data with values from your checkout form.
 *
 * IMPORTANT: Never log or store cc_number or cc_cvv2.
 */

require_once __DIR__ . '/../src/QPayProGateway.php';

$config  = require __DIR__ . '/../config.php';
$gateway = new QPayProGateway($config);

// ── Order data (from your checkout form / session) ────────────────────────────
$order = [
    'order_id'        => 'TGC2505001042',   // Unique reference: prefix + YYMM + cart_id
    'cart_id'         => 1042,
    'total'           => 149.00,
    'email'           => 'customer@example.com',
    'phone'           => '50250001234',
    'first_name'      => 'John',
    'last_name'       => 'Doe',
    'tax_id'          => '12345678',        // NIT or tax number (x_company field)

    // Shipping
    'shipping_address'=> '5a Avenida 12-34 Zona 10',
    'shipping_city'   => 'Guatemala',

    // Billing (may differ from shipping)
    'billing_address' => '5a Avenida 12-34 Zona 10',
    'billing_city'    => 'Guatemala',
    'billing_state'   => 'Guatemala',
    'billing_country' => 'GT',
    'billing_zip'     => '01010',

    // Cart items
    'items' => [
        [
            'name'       => 'TUMI 19 Degree Carry-On',
            'sku'        => '02802049',
            'quantity'   => 1,
            'unit_price' => 149.00,
        ],
    ],
];

// ── Card data (from your encrypted checkout form) ─────────────────────────────
// In production, use a tokenization layer — never pass raw card data
// through your server unless your infrastructure is PCI-DSS compliant.
$card = [
    'number' => '4111111111111111',   // Visa test card
    'expiry' => '12/2026',
    'cvv'    => '123',
    'name'   => 'JOHN DOE',
];

// ── Device fingerprint (from QPayPro's JS snippet on your checkout page) ──────
$device = [
    'fingerprint_id' => $_POST['QPAY_FINGERPRINT_ID'] ?? 'test-fingerprint-id',
    'finger'         => $_POST['QPAY_FINGER']          ?? 'test-finger',
];

// ── Process the charge ────────────────────────────────────────────────────────
$result = $gateway->charge($order, $card, $device);

if ($result['success']) {
    echo "Payment approved.\n";
    echo "Order key (store with order): {$result['order_key']}\n";
    echo "Message: {$result['message']}\n";

    // At this point you would:
    // 1. Mark the cart as completed in your database
    // 2. Store the order_key and payment details
    // 3. Send the confirmation email
    // 4. Clear the cart cookie

} else {
    echo "Payment declined.\n";
    echo "Message: {$result['message']}\n";

    // At this point you would:
    // 1. Redirect back to checkout with an error message
    // 2. Preserve pre-filled form data so the customer doesn't retype everything
}

// ── Debug: view full QPayPro response ─────────────────────────────────────────
if ($config['environment'] === 'sandbox') {
    echo "\nFull QPayPro response:\n";
    print_r($result['raw']);
}
