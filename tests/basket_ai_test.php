<?php
require_once __DIR__ . '/../lib/basket_ai.php';

$_SERVER['BASKET_AI_TEST_ENV'] = ' server-value ';
if (basket_ai_env('BASKET_AI_TEST_ENV') !== 'server-value') {
    throw new RuntimeException('Server-provided environment values must be supported.');
}
unset($_SERVER['BASKET_AI_TEST_ENV']);

$product = [
    'id' => 1,
    'name' => 'Tomato',
    'name_mr' => 'टोमॅटो',
    'unit' => 'kg',
    'price' => 45,
    '_basket_ai_price' => 40,
    '_basket_ai_stock' => 5,
    '_basket_ai_on_sale' => true,
];
$context = [
    'products' => [$product],
    'variants' => [],
    'offers' => [[
        'title' => 'Weekend delivery',
        'description' => 'Free delivery on weekends',
        'coupon_code' => 'FREESHIP',
        'discount_type' => 'free_delivery',
        'discount_value' => 0,
        'min_order_amount' => 0,
        'valid_until' => null,
    ]],
    'areas' => ['Hadapsar' => '411013'],
    'slots' => ['8 AM - 10 AM', '10 AM - 12 PM'],
    'delivery_charge' => 25,
    'free_threshold' => 99,
];

$marathiQuestion = json_decode(
    '"\\u091f\\u094b\\u092e\\u0945\\u091f\\u094b\\u091a\\u093e\\u0020\\u092d\\u093e\\u0935\\u0020\\u0915\\u093e\\u092f"',
    true
);
$cases = [
    ['Tomatao ky bhava ahe', '40.00'],
    [$marathiQuestion, '40.00'],
    ['Any tomato offer?', 'FREESHIP'],
    ['What is the delivery charge?', '25.00'],
    ['Do you deliver to 411013?', 'Hadapsar'],
    ['What are the delivery slots?', '8 AM - 10 AM'],
    ['Where is my order?', 'Track Order'],
];

foreach ($cases as [$question, $expected]) {
    $answer = basket_ai_local_answer($question, $context);
    if (!is_string($answer) || strpos($answer, $expected) === false) {
        throw new RuntimeException('Unexpected local AI answer for: ' . $question);
    }
}

$context['offers'] = [];
$offerAnswer = basket_ai_local_answer('Are there any offers?', $context);
if (!is_string($offerAnswer) || strpos($offerAnswer, 'no active coupon offers') === false) {
    throw new RuntimeException('The local offer answer must not invent inactive coupons.');
}

$context['variants'][1] = [
    ['label' => '500 g', '_basket_ai_price' => 20],
    ['label' => '1 kg', '_basket_ai_price' => 40],
];
$variantAnswer = basket_ai_local_answer('Tomato price?', $context);
if (!is_string($variantAnswer) || strpos($variantAnswer, '500 g: ₹20.00') === false) {
    throw new RuntimeException('Variant questions must use the current pack prices.');
}

$geminiReply = basket_ai_extract_reply([
    'candidates' => [[
        'content' => [
            'parts' => [
                ['text' => 'Internal reasoning that must not be shown.', 'thought' => true],
                ['text' => 'Customer answer, first part.'],
                ['text' => 'Customer answer, second part.'],
            ],
        ],
    ]],
]);
if ($geminiReply !== "Customer answer, first part.\nCustomer answer, second part.") {
    throw new RuntimeException('Gemini text parts must be combined while thought parts are excluded.');
}

echo "Basket AI local-answer tests passed.\n";
