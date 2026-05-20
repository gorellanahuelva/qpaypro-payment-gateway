<?php
/**
 * QPayPro Payment Gateway
 *
 * Processes credit card payments via QPayPro's REST checkout API (VisaNet Guatemala).
 *
 * Key features:
 *   - Sandbox / production environment switching
 *   - HMAC-SHA256 order key signing for secure order verification
 *   - Cart line item formatting (QPayPro pipe-delimited format)
 *   - Device fingerprint support (required by QPayPro for fraud prevention)
 *   - Structured charge response with success/failure parsing
 *
 * Reference: https://qpaypro.com/desarrolladores/
 */
class QPayProGateway
{
    // API endpoints
    const URL_SANDBOX    = 'https://api-sandboxpayments.qpaypro.com/checkout/api_v1';
    const URL_PRODUCTION = 'https://api-payments.qpaypro.com/checkout/api_v1';

    // Sandbox test credentials (safe to keep here — these are public test values)
    const SANDBOX_LOGIN       = 'visanetgt_qpay';
    const SANDBOX_PRIVATE_KEY = '88888888888';
    const SANDBOX_API_SECRET  = '99999999999';

    private bool   $sandbox;
    private string $login;
    private string $privateKey;
    private string $apiSecret;
    private string $currency;

    public function __construct(array $config)
    {
        $this->sandbox    = ($config['environment'] ?? 'sandbox') !== 'production';
        $this->currency   = $config['currency'] ?? 'USD';

        if ($this->sandbox) {
            $this->login      = self::SANDBOX_LOGIN;
            $this->privateKey = self::SANDBOX_PRIVATE_KEY;
            $this->apiSecret  = self::SANDBOX_API_SECRET;
        } else {
            $this->login      = $config['x_login'];
            $this->privateKey = $config['x_private_key'];
            $this->apiSecret  = $config['x_api_secret'];
        }
    }

    /**
     * Process a credit card payment.
     *
     * @param  array $order    Order details:
     *   - order_id         (string)   Unique merchant order reference
     *   - cart_id          (int)      Internal cart/session identifier
     *   - total            (float)    Order total (in the configured currency)
     *   - items            (array)    Cart items — see formatLineItems()
     *   - email            (string)
     *   - phone            (string)
     *   - first_name       (string)
     *   - last_name        (string)
     *   - tax_id           (string)   Customer tax / NIT number
     *   - shipping_address (string)
     *   - shipping_city    (string)
     *   - billing_address  (string)
     *   - billing_city     (string)
     *   - billing_state    (string)
     *   - billing_country  (string)   ISO 3166-1 alpha-2, e.g. "GT"
     *   - billing_zip      (string)
     *
     * @param  array $card     Card details:
     *   - number     (string)  Raw card number (digits only)
     *   - expiry     (string)  "MM/YYYY"
     *   - cvv        (string)
     *   - name       (string)  Name as printed on card
     *
     * @param  array $device   Fingerprint data from QPayPro's browser script:
     *   - fingerprint_id  (string)
     *   - finger          (string)
     *
     * @return array {
     *   success  (bool)    Whether the charge was approved.
     *   message  (string)  Human-readable response from QPayPro.
     *   type     (string)  Always "QPAY".
     *   order_key (string) HMAC key generated for this order (store with the order).
     *   raw      (array)   Full QPayPro response for logging.
     * }
     */
    public function charge(array $order, array $card, array $device): array
    {
        $orderKey = $this->generateOrderKey($order['email'], $order['order_id']);
        $endpoint = $this->sandbox ? self::URL_SANDBOX : self::URL_PRODUCTION;

        $payload = [
            // Merchant credentials
            'x_login'              => $this->login,
            'x_private_key'        => $this->privateKey,
            'x_api_secret'         => $this->apiSecret,

            // Order identifiers
            'x_description'        => $order['order_id'],
            'x_product_id'         => 0,
            'x_audit_number'       => $order['cart_id'],
            'x_fp_sequence'        => $order['cart_id'],
            'x_fp_timestamp'       => time(),
            'x_invoice_num'        => $order['cart_id'],

            // Amount
            'x_currency_code'      => $this->currency,
            'x_amount'             => $order['total'],

            // Cart line items (pipe-delimited format required by QPayPro)
            'x_line_item'          => implode('', $this->formatLineItems($order['items'])),
            'x_freight'            => 0.00,

            // Customer
            'x_email'              => $order['email'],
            'x_first_name'         => $order['first_name'],
            'x_last_name'          => $order['last_name'],
            'x_company'            => $order['tax_id'] ?? '',

            // Billing address
            'x_address'            => $order['billing_address'],
            'x_city'               => $order['billing_city'],
            'x_state'              => $order['billing_state'],
            'x_country'            => $order['billing_country'],
            'x_zip'                => $order['billing_zip'],

            // Card data
            // Note: never log these fields. Clear them from memory after use.
            'cc_number'            => preg_replace('/\D/', '', $card['number']),
            'cc_exp'               => $card['expiry'],
            'cc_cvv2'              => $card['cvv'],
            'cc_name'              => $card['name'],

            // Transaction type
            'x_relay_response'     => 'none',
            'x_relay_url'          => 'none',
            'x_type'               => 'AUTH_ONLY',
            'x_method'             => 'CC',
            'visaencuotas'         => 0,

            // Device fingerprint (required for fraud prevention)
            'device_fingerprint_id'=> $device['fingerprint_id'],
            'finger'               => $device['finger'],
        ];

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL             => $endpoint,
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_ENCODING        => '',
            CURLOPT_MAXREDIRS       => 10,
            CURLOPT_TIMEOUT         => 30,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_HTTP_VERSION    => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST   => 'POST',
            CURLOPT_POSTFIELDS      => json_encode($payload),
            CURLOPT_HTTPHEADER      => ['Content-Type: application/json'],
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
        ]);

        $raw      = curl_exec($curl);
        $curlErr  = curl_error($curl);
        curl_close($curl);

        if ($curlErr) {
            return [
                'success'   => false,
                'message'   => "cURL error: $curlErr",
                'type'      => 'QPAY',
                'order_key' => $orderKey,
                'raw'       => [],
            ];
        }

        $response = json_decode($raw, true);
        $success  = isset($response['result']) && $response['result'] === 1;

        return [
            'success'   => $success,
            'message'   => $response['responseText'] ?? 'No response message.',
            'type'      => 'QPAY',
            'order_key' => $orderKey,
            'raw'       => $response,
        ];
    }

    /**
     * Generate an HMAC-SHA256 order key.
     *
     * This key is stored with the order and used to verify order detail
     * requests, ensuring only the purchaser can access their order summary.
     *
     * @param  string $email    Customer email (acts as the message).
     * @param  string $orderId  Order ID (used to derive the HMAC secret).
     * @return string
     */
    public function generateOrderKey(string $email, string $orderId): string
    {
        return hash_hmac('sha256', $email, md5("QPAY{$orderId}"));
    }

    /**
     * Format cart items into QPayPro's x_line_item pipe-delimited format.
     *
     * Each item string follows this structure:
     *   product_name<|>sku<|>quantity<|>unit_price<|>taxable<|>
     *
     * @param  array $items  Cart items, each with:
     *   - name       (string)  Product name / description
     *   - sku        (string)  Product SKU
     *   - quantity   (int)
     *   - unit_price (float)
     *
     * @return string[]  Array of formatted line item strings.
     */
    public function formatLineItems(array $items): array
    {
        return array_map(function (array $item): string {
            return sprintf(
                '%s<|>%s<|>%d<|>%.2f<|>N<|>',
                $item['name'],
                $item['sku'],
                $item['quantity'],
                $item['unit_price']
            );
        }, $items);
    }
}
