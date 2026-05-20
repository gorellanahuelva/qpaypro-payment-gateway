<?php
/**
 * QPayPro Payment Gateway — Configuration Template
 * Copy this file to config.php and fill in your values.
 * Never commit config.php to version control.
 */
return [
    // 'sandbox' or 'production'
    'environment'   => 'sandbox',

    // Merchant credentials — provided by QPayPro
    // Sandbox test credentials are hard-coded in the gateway class.
    'x_login'       => 'YOUR_MERCHANT_LOGIN',
    'x_private_key' => 'YOUR_PRIVATE_KEY',
    'x_api_secret'  => 'YOUR_API_SECRET',

    // Currency: 'USD' or 'GTQ'
    // Note: if using GTQ, convert order total to quetzales before sending.
    'currency'      => 'USD',
];
