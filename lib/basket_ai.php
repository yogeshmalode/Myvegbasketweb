<?php
declare(strict_types=1);

function basket_ai_env(string $name): string
{
    $value = getenv($name);
    if (is_string($value) && trim($value) !== '') {
        return trim($value);
    }

    foreach ([$_SERVER, $_ENV] as $source) {
        if (isset($source[$name]) && is_string($source[$name]) && trim($source[$name]) !== '') {
            return trim($source[$name]);
        }
    }

    return '';
}

function basket_ai_normalize(string $value): string
{
    if (function_exists('mb_strtolower')) {
        $value = mb_strtolower($value, 'UTF-8');
    } else {
        $value = strtolower($value);
    }

    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);
    return trim(is_string($normalized) ? $normalized : $value);
}

function basket_ai_has_any(string $normalizedMessage, array $phrases): bool
{
    $message = ' ' . $normalizedMessage . ' ';
    foreach ($phrases as $phrase) {
        $normalizedPhrase = basket_ai_normalize((string)$phrase);
        if ($normalizedPhrase !== '' && strpos($message, ' ' . $normalizedPhrase . ' ') !== false) {
            return true;
        }
    }

    return false;
}

function basket_ai_alias_matches(string $normalizedMessage, string $normalizedAlias): bool
{
    $paddedMessage = ' ' . $normalizedMessage . ' ';
    if (strpos($paddedMessage, ' ' . $normalizedAlias . ' ') !== false) {
        return true;
    }

    if (preg_match('/[\x{0900}-\x{097F}]/u', $normalizedAlias) !== 1) {
        return false;
    }

    foreach (['चा', 'ची', 'चे', 'च्या', 'ला', 'मध्ये', 'साठी', 'बद्दल', 'वर'] as $suffix) {
        if (strpos($paddedMessage, ' ' . $normalizedAlias . $suffix . ' ') !== false) {
            return true;
        }
    }

    return false;
}

function basket_ai_language(string $message): string
{
    if (preg_match('/[\x{0900}-\x{097F}]/u', $message) === 1) {
        return 'mr';
    }
    if (basket_ai_has_any(basket_ai_normalize($message), [
        'bhav', 'bhava', 'kimmat', 'kimat', 'kiti', 'kay', 'aahe', 'ahe',
        'mala', 'sanga', 'dya', 'milel', 'milta', 'kaay', 'kya', 'hai',
        'kitna', 'kitne', 'chahiye', 'namaste',
    ])) {
        return 'hinglish';
    }

    return 'en';
}

function basket_ai_product_aliases(array $product): array
{
    $aliases = [
        (string)($product['name'] ?? ''),
        (string)($product['name_mr'] ?? ''),
    ];
    $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)($product['name'] ?? '')));
    $knownAliases = [
        'tomato' => ['tomatoes', 'tomatao', 'tamatar', 'टोमॅटो', 'टमाटर'],
        'potato' => ['potatoes', 'aloo', 'आलू', 'बटाटा', 'बटाट्याचा', 'बटाट्याची'],
        'onion' => ['pyaz', 'pyaaz', 'kanda', 'kandyacha', 'kandyachi', 'कांदा', 'कांद्याचा', 'कांद्याची', 'प्याज'],
        'carrot' => ['gajar', 'गाजर'],
        'spinach' => ['palak', 'पालक'],
        'cauliflower' => ['phool gobi', 'fulkobi', 'फ्लॉवर', 'फुलकोबी'],
        'cucumber' => ['kakdi', 'काकडी'],
        'greenpeas' => ['peas', 'matar', 'vatana', 'वाटाणा', 'मटर'],
        'ginger' => ['adrak', 'ale', 'आले', 'अदरक'],
        'garlic' => ['lasun', 'lahsun', 'लसूण', 'लहसुन'],
        'beetroot' => ['beet', 'beetroot', 'बीट'],
        'radish' => ['mooli', 'mula', 'मुळा'],
        'sweetpotato' => ['shakarkand', 'ratale', 'रताळे'],
        'ladyfinger' => ['okra', 'bhindi', 'bhendi', 'भेंडी'],
        'bottlegourd' => ['lauki', 'dudhi', 'दुधी', 'दुधी भोपळा'],
        'bittergourd' => ['karela', 'karle', 'कारले'],
        'greenbeans' => ['french beans', 'फरसबी', 'घेवडा'],
        'broccoli' => ['ब्रोकोली'],
        'greenchilli' => ['green chili', 'hari mirch', 'hirvi mirchi', 'हिरवी मिरची'],
        'sweetcorn' => ['corn', 'makka', 'maka', 'मका'],
        'capsicum' => ['bell pepper', 'shimla mirch', 'ढोबळी मिरची'],
        'brinjal' => ['eggplant', 'aubergine', 'baingan', 'vangi', 'वांगे', 'बैंगन'],
        'cabbage' => ['patta gobi', 'कोबी', 'पत्ता गोभी'],
        'coriander' => ['cilantro', 'dhania', 'dhaniya', 'kothimbir', 'कोथिंबीर', 'धनिया'],
        'fenugreek' => ['methi', 'मेथी'],
        'mint' => ['pudina', 'पुदिना'],
        'curryleaves' => ['curry leaf', 'kadipatta', 'kadhilimb', 'कढीपत्ता'],
        'amaranth' => ['chaulai', 'चवळई'],
        'apple' => ['सेब', 'सफरचंद'],
        'banana' => ['केळे', 'केळी', 'केला'],
        'mango' => ['आंबा', 'आम'],
        'orange' => ['संत्रे', 'संत्रा'],
        'grapes' => ['अंगूर', 'द्राक्षे'],
        'papaya' => ['पपई'],
        'watermelon' => ['tarbooj', 'कलिंगड', 'तरबूज'],
        'pomegranate' => ['anar', 'डाळिंब', 'अनार'],
        'guava' => ['peru', 'पेरू', 'अमरूद'],
        'pineapple' => ['अननस'],
        'chikoo' => ['chikoo', 'chikku', 'sapota', 'चिकू'],
        'milk' => ['दूध'],
        'paneer' => ['पनीर'],
        'butter' => ['मक्खन', 'लोणी'],
        'curd' => ['yogurt', 'yoghurt', 'dahi', 'दही'],
        'buttermilk' => ['chaas', 'ताक', 'छाछ'],
        'ghee' => ['तूप', 'घी'],
    ];

    foreach ($knownAliases[$key] ?? [] as $alias) {
        $aliases[] = $alias;
    }

    return array_values(array_unique(array_filter($aliases, static fn($alias) => trim((string)$alias) !== '')));
}

function basket_ai_find_product(string $message, array $products): ?array
{
    $normalizedMessage = basket_ai_normalize($message);
    if ($normalizedMessage === '') {
        return null;
    }

    $paddedMessage = ' ' . $normalizedMessage . ' ';
    $bestMatch = null;
    $bestLength = 0;
    foreach ($products as $product) {
        foreach (basket_ai_product_aliases($product) as $alias) {
            $normalizedAlias = basket_ai_normalize((string)$alias);
            if ($normalizedAlias !== '' && basket_ai_alias_matches($normalizedMessage, $normalizedAlias)
                && strlen($normalizedAlias) > $bestLength) {
                $bestMatch = $product;
                $bestLength = strlen($normalizedAlias);
            }
        }
    }

    if ($bestMatch !== null) {
        return $bestMatch;
    }

    $messageTokens = preg_split('/[^\p{L}\p{N}]+/u', $normalizedMessage, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $ignoredTokens = [
        'price', 'prices', 'rate', 'cost', 'offer', 'offers', 'discount', 'coupon',
        'bhav', 'bhava', 'kimmat', 'kimat', 'kiti', 'kitna', 'kitne', 'what',
        'which', 'today', 'current', 'stock', 'available', 'is', 'the', 'for',
    ];
    foreach ($products as $product) {
        foreach (basket_ai_product_aliases($product) as $alias) {
            $normalizedAlias = basket_ai_normalize((string)$alias);
            if (preg_match('/\A[a-z0-9]+\z/i', $normalizedAlias) !== 1 || strlen($normalizedAlias) < 5) {
                continue;
            }
            $maxDistance = strlen($normalizedAlias) >= 7 ? 2 : 1;
            foreach ($messageTokens as $token) {
                if (!in_array($token, $ignoredTokens, true)
                    && preg_match('/\A[a-z0-9]+\z/i', $token) === 1
                    && abs(strlen($token) - strlen($normalizedAlias)) <= $maxDistance
                    && levenshtein($token, $normalizedAlias) <= $maxDistance) {
                    return $product;
                }
            }
        }
    }

    return null;
}

function basket_ai_price(float $price): string
{
    return '₹' . number_format($price, 2, '.', '');
}

function basket_ai_extract_reply(array $response): ?string
{
    foreach ($response['candidates'] ?? [] as $candidate) {
        $parts = $candidate['content']['parts'] ?? [];
        if (!is_array($parts)) {
            continue;
        }

        $textParts = [];
        foreach ($parts as $part) {
            if (!is_array($part) || !empty($part['thought'])) {
                continue;
            }
            $text = $part['text'] ?? null;
            if (is_string($text) && trim($text) !== '') {
                $textParts[] = trim($text);
            }
        }

        if ($textParts) {
            return implode("\n", $textParts);
        }
    }

    return null;
}

function basket_ai_format_offers(array $offers, string $language): string
{
    if (!$offers) {
        return $language === 'mr'
            ? 'सध्या कोणतीही सक्रिय कूपन ऑफर दिसत नाही.'
            : ($language === 'hinglish'
                ? 'Abhi koi active coupon offer listed nahi hai.'
                : 'There are no active coupon offers listed right now.');
    }

    $formatted = [];
    foreach ($offers as $offer) {
        $details = [trim((string)($offer['title'] ?? 'Current offer'))];
        if (trim((string)($offer['description'] ?? '')) !== '') {
            $details[] = trim((string)$offer['description']);
        }
        if (($offer['discount_type'] ?? '') === 'percent' && (float)($offer['discount_value'] ?? 0) > 0) {
            $details[] = number_format((float)$offer['discount_value'], 0) . '% off';
        } elseif (($offer['discount_type'] ?? '') === 'flat' && (float)($offer['discount_value'] ?? 0) > 0) {
            $details[] = basket_ai_price((float)$offer['discount_value']) . ' off';
        } elseif (($offer['discount_type'] ?? '') === 'free_delivery') {
            $details[] = 'free delivery';
        }
        if (trim((string)($offer['coupon_code'] ?? '')) !== '') {
            $details[] = 'code ' . trim((string)$offer['coupon_code']);
        }
        if ((float)($offer['min_order_amount'] ?? 0) > 0) {
            $details[] = 'minimum order ' . basket_ai_price((float)$offer['min_order_amount']);
        }
        if (!empty($offer['valid_until'])) {
            $validUntil = strtotime((string)$offer['valid_until']);
            if ($validUntil !== false) {
                $details[] = 'valid until ' . date('d M Y', $validUntil);
            }
        }
        $formatted[] = implode(' — ', $details);
    }

    $prefix = $language === 'mr'
        ? 'सध्या उपलब्ध ऑफर्स (अटी लागू): '
        : ($language === 'hinglish' ? 'Abhi active offers (terms apply): ' : 'Current active offers (terms apply): ');

    return $prefix . implode('; ', $formatted);
}

function basket_ai_local_answer(string $message, array $context): ?string
{
    $normalized = basket_ai_normalize($message);
    $language = basket_ai_language($message);
    $products = $context['products'] ?? [];
    $offers = $context['offers'] ?? [];

    $isCookingQuestion = basket_ai_has_any($normalized, [
        'recipe', 'cook', 'cooking', 'prepare', 'how to make', 'how do i make',
        'how to cook', 'storage', 'store vegetables', 'रेसिपी', 'कशी बनव',
        'कसे बनव', 'कसं बनव', 'कसे शिजव', 'कशी शिजव', 'कशी करायची',
        'कसं करायचं', 'कसा बनवायचा',
    ]);

    if (!$isCookingQuestion) {
        $product = basket_ai_find_product($message, $products);
        if ($product !== null) {
            $isOfferQuestion = basket_ai_has_any($normalized, [
                'offer', 'offers', 'discount', 'coupon', 'deal', 'sale', 'promo',
                'ऑफर', 'सवलत', 'कूपन',
            ]);
            $variants = $context['variants'][(int)$product['id']] ?? [];
            $name = trim((string)($product['name'] ?? 'Product'));
            $nameMr = trim((string)($product['name_mr'] ?? ''));
            $stock = (float)($product['_basket_ai_stock'] ?? $product['stock'] ?? 0);

            if ($variants) {
                $prices = [];
                foreach ($variants as $variant) {
                    $prices[] = trim((string)$variant['label']) . ': ' . basket_ai_price((float)$variant['_basket_ai_price']);
                }
                $priceText = implode(', ', $prices);
            } else {
                $unit = trim((string)($product['unit'] ?? 'unit'));
                $priceText = basket_ai_price((float)($product['_basket_ai_price'] ?? $product['price'] ?? 0))
                    . ' per ' . $unit;
            }

            $isOnSale = !empty($product['_basket_ai_on_sale']);
            if ($language === 'mr') {
                $reply = ($nameMr !== '' ? $nameMr : $name) . ' ची सध्याची किंमत ' . $priceText . ' आहे.';
                $reply .= $stock > 0 ? ' सध्या स्टॉक उपलब्ध आहे.' : ' सध्या स्टॉकमध्ये उपलब्ध नाही.';
                if ($isOnSale) {
                    $reply .= ' या उत्पादनावर सवलतीची किंमत लागू आहे.';
                }
            } elseif ($language === 'hinglish') {
                $reply = $name . ' ka current rate ' . $priceText . ' hai.';
                $reply .= $stock > 0 ? ' Stock available hai.' : ' Filhaal stock available nahi hai.';
                if ($isOnSale) {
                    $reply .= ' Is product par sale price lagi hui hai.';
                }
            } else {
                $reply = 'The current price for ' . $name . ' is ' . $priceText . '.';
                $reply .= $stock > 0 ? ' It is currently in stock.' : ' It is currently out of stock.';
                if ($isOnSale) {
                    $reply .= ' The sale price is already included.';
                }
            }

            if ($isOfferQuestion) {
                $reply .= ' ' . basket_ai_format_offers($offers, $language);
            }

            return $reply;
        }
    }

    if (basket_ai_has_any($normalized, ['hi', 'hello', 'hey', 'namaskar', 'नमस्कार', 'नमस्ते', 'हॅलो'])) {
        return $language === 'mr'
            ? 'नमस्कार! भाज्यांचे आजचे दर, स्टॉक, सक्रिय ऑफर्स, डिलिव्हरी किंवा ऑर्डरविषयी विचारा.'
            : ($language === 'hinglish'
                ? 'Namaste! Aaj ke prices, stock, active offers, delivery ya order ke baare mein poochhiye.'
                : 'Hi! Ask me about current prices, stock, active offers, delivery, or your order.');
    }

    if (basket_ai_has_any($normalized, ['offers', 'offer', 'coupon', 'discount', 'deals', 'ऑफर', 'सवलत', 'कूपन'])) {
        return basket_ai_format_offers($offers, $language);
    }

    if (basket_ai_has_any($normalized, ['time slot', 'time slots', 'delivery slot', 'delivery slots', 'delivery time', 'delivery timings', 'what time', 'किती वाजता', 'वेळ', 'स्लॉट'])) {
        $slots = $context['slots'] ?? [];
        return ($language === 'mr' ? 'चेकआउटमध्ये उपलब्ध डिलिव्हरी स्लॉट: '
            : ($language === 'hinglish' ? 'Checkout mein available delivery slots: ' : 'Available delivery slots at checkout: '))
            . implode(', ', $slots) . '.';
    }

    if (basket_ai_has_any($normalized, [
        'delivery area', 'where do you deliver', 'service area', 'deliver to',
        'delivery available', 'do you serve', 'pincode', 'pin code',
        'डिलिव्हरी कुठे', 'डिलिव्हरी उपलब्ध', 'डिलिव्हरी मिळेल', 'कोणत्या भागात',
        'पिनकोड', 'परिसर',
    ])) {
        $areas = $context['areas'] ?? [];
        $digits = preg_replace('/\D+/', '', $message);
        if (is_string($digits) && strlen($digits) === 6) {
            foreach ($areas as $area => $pincode) {
                if ((string)$pincode === $digits) {
                    return $language === 'mr'
                        ? $digits . ' हा पिनकोड ' . $area . ' साठी डिलिव्हरी क्षेत्रात आहे.'
                        : ($language === 'hinglish'
                            ? $digits . ' pin code ' . $area . ' delivery area mein aata hai.'
                            : 'Yes, PIN code ' . $digits . ' (' . $area . ') is in the configured delivery area.');
                }
            }
            return $language === 'mr'
                ? 'हा पिनकोड आमच्या सध्याच्या डिलिव्हरी क्षेत्रांच्या यादीत सापडला नाही. चेकआउटमध्ये परिसर तपासा किंवा आमच्याशी संपर्क करा.'
                : ($language === 'hinglish'
                    ? 'Yeh PIN code current delivery areas mein listed nahi hai. Checkout par area check karein ya humse contact karein.'
                    : 'That PIN code is not in the current configured delivery areas. Please confirm at checkout or contact us.');
        }

        $areaList = implode(', ', array_keys($areas));
        if ($language === 'mr') {
            return 'सध्या डिलिव्हरी उपलब्ध असलेले भाग: ' . $areaList . '. चेकआउटमध्ये तुमचा परिसर तपासा.';
        }
        if ($language === 'hinglish') {
            return 'Current delivery areas: ' . $areaList . '. Checkout par apna area confirm karein.';
        }
        return 'Current delivery areas: ' . $areaList . '. Please confirm your locality at checkout.';
    }

    if (basket_ai_has_any($normalized, ['delivery charge', 'delivery charges', 'delivery fee', 'shipping charge', 'shipping charges', 'how much delivery', 'minimum order', 'min order', 'free delivery', 'delivery cost', 'डिलिव्हरी शुल्क', 'किमान ऑर्डर', 'मोफत डिलिव्हरी'])) {
        $charge = basket_ai_price((float)($context['delivery_charge'] ?? 25));
        $threshold = basket_ai_price((float)($context['free_threshold'] ?? 99));
        if ($language === 'mr') {
            return $threshold . ' पेक्षा कमी ऑर्डरवर डिलिव्हरी शुल्क ' . $charge . ' आहे. ' . $threshold . ' किंवा त्याहून अधिक ऑर्डरवर डिलिव्हरी मोफत आहे; किमान ऑर्डर ' . $threshold . ' आहे.';
        }
        if ($language === 'hinglish') {
            return $threshold . ' se kam order par delivery charge ' . $charge . ' hai. ' . $threshold . ' ya usse zyada par delivery free hai; minimum order ' . $threshold . ' hai.';
        }
        return 'Delivery is ' . $charge . ' for orders below ' . $threshold . ' and free for orders of ' . $threshold . ' or more. The minimum order is ' . $threshold . '.';
    }

    if (basket_ai_has_any($normalized, ['payment', 'pay', 'upi', 'cash', 'पेमेंट', 'पैसे कसे', 'भरणा'])) {
        return $language === 'mr'
            ? 'चेकआउटमध्ये ऑर्डर देण्यापूर्वी उपलब्ध पेमेंट पर्याय दिसतील. पेमेंट झाले पण ऑर्डरची स्थिती बदलली नाही तर ऑर्डर क्रमांकासह आमच्याशी संपर्क करा.'
            : ($language === 'hinglish'
                ? 'Checkout par order place karne se pehle available payment options dikhte hain. Payment ke baad order status update na ho to order number ke saath contact karein.'
                : 'Available payment options are shown at checkout before you place the order. If payment succeeds but your order status does not update, contact us with your order number.');
    }

    if (basket_ai_has_any($normalized, ['track order', 'order status', 'where is my order', 'order kahan', 'ऑर्डर कुठे', 'ऑर्डरची स्थिती', 'ऑर्डर ट्रॅक'])) {
        return $language === 'mr'
            ? 'साइटवरील Track Order पेजवर ऑर्डर क्रमांक आणि चेकआउटवेळी वापरलेला फोन नंबर टाकून स्थिती पाहा.'
            : ($language === 'hinglish'
                ? 'Website ke Track Order page par order number aur checkout wala phone number daal kar status check karein.'
                : 'Open the Track Order page and enter your order number and the phone number used at checkout to check its status.');
    }

    if (basket_ai_has_any($normalized, ['refund', 'return', 'damaged', 'missing item', 'wrong item', 'complaint', 'परतावा', 'खराब', 'चुकीची वस्तू', 'वस्तू कमी'])) {
        return $language === 'mr'
            ? 'वस्तू कमी, खराब किंवा चुकीची असल्यास ऑर्डर क्रमांकासह शक्य तितक्या लवकर myvegbasketcare@gmail.com किंवा +91 79723 81861 वर संपर्क करा. परतावा/बदल तपासणीनंतर लागू धोरणानुसार ठरवला जाईल.'
            : ($language === 'hinglish'
                ? 'Missing, damaged ya wrong item ke liye order number ke saath jaldi myvegbasketcare@gmail.com ya +91 79723 81861 par contact karein. Refund/replacement review ke baad policy ke mutabik hoga.'
                : 'For a missing, damaged, or incorrect item, contact myvegbasketcare@gmail.com or +91 79723 81861 as soon as possible with your order number. Refunds or replacements are reviewed under the store policy.');
    }

    if (basket_ai_has_any($normalized, ['contact', 'phone number', 'call you', 'email', 'संपर्क', 'फोन नंबर', 'कॉन्टॅक्ट'])) {
        return $language === 'mr'
            ? 'MyVegBasket शी myvegbasketcare@gmail.com किंवा +91 79723 81861 वर संपर्क करा.'
            : ($language === 'hinglish'
                ? 'MyVegBasket ko myvegbasketcare@gmail.com ya +91 79723 81861 par contact karein.'
                : 'Contact MyVegBasket at myvegbasketcare@gmail.com or +91 79723 81861.');
    }

    if (basket_ai_has_any($normalized, ['what products', 'products available', 'vegetables available', 'show products', 'product list', 'catalog', 'काय उपलब्ध', 'कोणत्या भाज्या', 'भाज्या दाखवा'])) {
        $lines = [];
        foreach (array_slice($products, 0, 20) as $product) {
            $lines[] = (string)$product['name'] . ' — ' . basket_ai_price((float)$product['_basket_ai_price'])
                . (empty($product['unit']) ? '' : ' per ' . $product['unit']);
        }
        $suffix = count($products) > count($lines) ? ' and more' : '';
        return 'Currently listed products: ' . implode(', ', $lines) . $suffix . '. Prices and stock can change; ask about a product for its latest details.';
    }

    if (basket_ai_has_any($normalized, ['how to order', 'place an order', 'how can i buy', 'order kasa', 'ऑर्डर कशी', 'ऑर्डर कसा'])) {
        return $language === 'mr'
            ? 'वेबसाइटवर भाज्या निवडून टोपलीत जोडा, नंतर चेकआउटमध्ये पत्ता, डिलिव्हरी स्लॉट आणि उपलब्ध पेमेंट पर्याय निवडून ऑर्डर पूर्ण करा.'
            : ($language === 'hinglish'
                ? 'Website par products select karke cart mein add karein, phir checkout par delivery details aur available payment option select karke order confirm karein.'
                : 'Choose products on the website, add them to your cart, then complete checkout with your delivery details and an available payment option.');
    }

    if ($isCookingQuestion) {
        if (basket_ai_has_any($normalized, ['storage', 'store vegetables', 'keep vegetables fresh', 'भाज्या ताज्या', 'साठव'])) {
            return $language === 'mr'
                ? 'पालेभाज्या कोरड्या करून फ्रिजमध्ये ठेवा; मुळे व कांदे हवेशीर, कोरड्या जागी ठेवा. कापलेल्या भाज्या बंद डब्यात फ्रिजमध्ये ठेवा आणि शक्य तितक्या लवकर वापरा.'
                : 'Keep leafy vegetables dry in the refrigerator; store onions and root vegetables in a cool, dry, ventilated place. Refrigerate cut vegetables in a sealed container and use them promptly.';
        }
    }

    return null;
}

function basket_ai_offline_reply(string $message): string
{
    $language = basket_ai_language($message);
    if ($language === 'mr') {
        return 'सध्या AI सेवेशी जोडता येत नाही. मात्र मी ताजे उत्पादन दर, स्टॉक, सक्रिय ऑफर्स, डिलिव्हरी शुल्क/क्षेत्रे आणि ऑर्डर ट्रॅकिंगची माहिती देऊ शकतो—यापैकी काही विचारा किंवा थोड्या वेळाने पुन्हा प्रयत्न करा.';
    }
    if ($language === 'hinglish') {
        return 'Abhi AI service connect nahi ho rahi. Main current product prices, stock, active offers, delivery aur order tracking bata sakta hoon—unmein se kuch poochhiye ya thodi der baad try karein.';
    }

    return 'The AI service is temporarily unavailable. I can still help with current product prices, stock, active offers, delivery, and order tracking—ask about one of these or try again shortly.';
}
