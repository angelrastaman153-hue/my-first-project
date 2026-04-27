<?php
error_reporting(0);
ini_set('display_errors', 0);

// ========== НАСТРОЙКИ ==========
define('VK_SECRET',       'mysecretfpvk1');
define('VK_CONFIRMATION', '89a4a6f4');
define('VK_GROUP_ID',      137618782);
define('VK_TOKEN',        'vk1.a.h7XxvI4gP_baGj4noQfhZInwZOWG7cg_7wmZJREICvUkyTHrG6FkdkAg6UXYAZfhHe8h7jDPJ4Eh71X1VE5PTexqQ3oEyPMtd9-VZ2IecjE7Y4LSLTVegSvp1T2PdWJahO31GcggFGjfdVHKNnaU-Y-8udTBjxVKE0lQGcy4zR1LWq3yjZ_qQl0bCnesvS_nXVCiQIw1AGH8gYvhLSMwoA');
define('FP_SECRET',       '2kBSSKdHKKff5fEE743RS2dTtfdD5KfS2GAEeDbSah25srzkfi5298GseNY8i5R8BbDFEFkFRaz7sThA6bk5aYiey7dG2TEkZ7TnB7Td7ean3iNTk3NnH2t6TABGf6T53Dfrz4yt7zGZGhFY9e8H5sDNS4f2Y4RKt24RQi9KHGydS32R7Zk3dQBYFGGrAk3S9SzQ5ynB5HEHAsktdBffbH4HdA2ENQhNtFni4DKYadsBzFTD64H7ABFE3s');
define('FP_API_URL',      'https://app.frontpad.ru/api/index.php?new_order');

// CRM-love (fan-out: тот же заказ, без поломки FP-флоу)
define('CRM_LOVE_URL', 'https://test.xn--90acqmqobo9b7bse.xn--p1ai/api/v1/public/orders/from-vk');
define('CRM_LOVE_KEY', '81bd31948e49f61858ec51c15fefc7cd953d95e219719a5511b21bb3887e0a04');
// ================================

// Разбирает строку адреса из ВК Маркета.
// Реальный формат:
//   "Курган, Улица, дом: <улица> <номер>, Подъезд: X, Этаж: Y, Квартира/офис: Z"
// Иногда "<улица>" приходит как "<город>, <улица>" — берём последний не-числовой
// токен в части до "Подъезд:".
function parse_vk_address($raw) {
    $raw = trim((string)$raw);
    $r = array(
        'city'      => 'Курган',
        'street'    => '',
        'house'     => '',
        'apartment' => '',
        'entrance'  => '',
        'floor'     => '',
        'raw'       => $raw,
    );
    if ($raw === '') return $r;

    // Метки с двоеточием
    if (preg_match('/Подъезд\s*:\s*([^,]+)/u',         $raw, $m)) $r['entrance']  = trim($m[1]);
    if (preg_match('/Этаж\s*:\s*([^,]+)/u',            $raw, $m)) $r['floor']     = trim($m[1]);
    if (preg_match('/(?:Квартира\/офис|Квартира|Офис)\s*:\s*([^,]+)/u', $raw, $m)) $r['apartment'] = trim($m[1]);
    if (preg_match('/Код домофона\s*:\s*([^,]+)/u',    $raw, $m)) {
        // храним в комментарии — структурного поля под код домофона у нас нет
        $r['intercom'] = trim($m[1]);
    }

    // Часть с улицей+домом: после "дом:" и до первой метки (Подъезд/Этаж/Квартира/Код)
    $street_house = '';
    if (preg_match('/дом\s*:\s*(.+?)(?=,\s*(?:Подъезд|Этаж|Квартира|Код домофона)\s*:|$)/u', $raw, $m)) {
        $street_house = trim($m[1], " ,.\t\n\r\0\x0B");
    }

    if ($street_house !== '') {
        // Может быть "Курган, проспект Конституции, 77Б" — режем по запятым.
        // Последний токен — номер дома; предыдущий — название улицы.
        $parts = array_map('trim', explode(',', $street_house));
        $parts = array_values(array_filter($parts, function($p){ return $p !== ''; }));

        // Последний токен с числом → дом
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            if (preg_match('/^\s*([0-9]+[A-Za-zА-Яа-я\/\-]*)\s*$/u', $parts[$i], $mm)) {
                $r['house'] = $mm[1];
                array_splice($parts, $i, 1);
                break;
            }
        }
        // Если ни один токен не оказался чистым числом — попробуем вытащить из конца строки
        if ($r['house'] === '' && preg_match('/(\d+[A-Za-zА-Яа-я\/\-]*)\s*$/u', $street_house, $mm)) {
            $r['house'] = $mm[1];
            $street_house = trim(preg_replace('/(\d+[A-Za-zА-Яа-я\/\-]*)\s*$/u', '', $street_house), " ,.");
            $parts = array_map('trim', explode(',', $street_house));
            $parts = array_values(array_filter($parts, function($p){ return $p !== ''; }));
        }

        if (!empty($parts)) {
            // Берём последний оставшийся как улицу (если их несколько,
            // первые токены — уточнение города)
            $street = $parts[count($parts) - 1];
            $street = preg_replace('/^(?:ул\.?|улица|пр-т|проспект|пер\.?|переулок|б-р|бульвар|мкр\.?|микрорайон)\s+/u', '', $street);
            $r['street'] = trim($street, " .,\t\n\r\0\x0B");
        }
    }

    // Город — берём из первого токена до "Улица" / "дом:", если он не пустой
    if (preg_match('/^([^,]+),/u', $raw, $m)) {
        $cityCandidate = trim($m[1]);
        if ($cityCandidate !== '' && mb_strtolower($cityCandidate) !== 'улица') {
            $r['city'] = $cityCandidate;
        }
    }

    return $r;
}

$input = file_get_contents('php://input');
file_put_contents(__DIR__ . '/vk_log.txt', date('Y-m-d H:i:s') . "\n" . $input . "\n\n", FILE_APPEND);

$data = json_decode($input, true);

if (empty($data)) {
    echo 'ok';
    exit;
}

// Проверка секретного ключа ВК
if (!empty($data['secret']) && $data['secret'] !== VK_SECRET) {
    http_response_code(403);
    exit;
}

// Подтверждение адреса сервера
if ($data['type'] === 'confirmation' && (int)$data['group_id'] === VK_GROUP_ID) {
    echo VK_CONFIRMATION;
    exit;
}

// Новый заказ
if ($data['type'] === 'market_order_new') {
    $order = $data['object'];
    $order_id = $order['id'];

    // Получаем полный заказ через VK API
    $vk_url = 'https://api.vk.com/method/market.getOrderById'
        . '?order_id=' . $order_id
        . '&group_id=' . VK_GROUP_ID
        . '&extended=1'
        . '&access_token=' . VK_TOKEN
        . '&v=5.199';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL,            $vk_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT,        10);
    $vk_response = curl_exec($ch);
    curl_close($ch);

    file_put_contents(__DIR__ . '/vk_log.txt', date('Y-m-d H:i:s') . " VK API response:\n" . $vk_response . "\n\n", FILE_APPEND);

    $vk_data = json_decode($vk_response, true);

    // Берём товары: order.items — полный список без ограничений;
    // preview_order_items ограничен 5 позициями, используем как запасной вариант
    if (!empty($vk_data['response']['order']['items'])) {
        $items_list = $vk_data['response']['order']['items'];
        $items_source = 'vk_api_items';
    } elseif (!empty($vk_data['response']['order']['preview_order_items'])) {
        $items_list = $vk_data['response']['order']['preview_order_items'];
        $items_source = 'vk_api_preview';
    } else {
        $items_list = !empty($order['items']) ? $order['items'] : (isset($order['preview_order_items']) ? $order['preview_order_items'] : array());
        $items_source = 'webhook';
    }

    $products   = array();
    $quantities = array();
    $titles     = array();
    $skipped    = array();

    foreach ((array)$items_list as $key => $item) {
        if (!empty($item['item']['sku'])) {
            $sku = $item['item']['sku'];
        } elseif (!empty($item['item']['vendor_code'])) {
            $sku = $item['item']['vendor_code'];
        } else {
            $sku = null;
        }

        $title = isset($item['item']['title']) ? $item['item']['title'] : '???';
        if ($sku) {
            $products[$key]   = $sku;
            $quantities[$key] = isset($item['quantity']) ? (int)$item['quantity'] : 1;
            $titles[$key]     = $title;
        } else {
            $skipped[] = $title;
        }
    }

    file_put_contents(__DIR__ . '/vk_log.txt',
        date('Y-m-d H:i:s') . " DEBUG: source={$items_source}, total_items=" . count($items_list)
        . ", with_sku=" . count($products)
        . ", skipped_no_sku=[" . implode(', ', $skipped) . "]\n\n",
        FILE_APPEND);

    if (empty($products)) {
        echo 'ok';
        exit;
    }

    $street  = isset($order['delivery']['address']) ? $order['delivery']['address'] : '';
    $phone   = isset($order['recipient']['phone'])  ? $order['recipient']['phone']  : '';
    $name    = isset($order['recipient']['name'])   ? $order['recipient']['name']   : '';
    $comment = isset($order['comment'])             ? $order['comment']             : '';

    $postData  = 'secret='  . urlencode(FP_SECRET);
    $postData .= '&phone='  . urlencode($phone);
    $postData .= '&name='   . urlencode($name);
    $postData .= '&street=' . urlencode($street);
    $postData .= '&descr='  . urlencode(mb_substr($comment, 0, 100));

    foreach ($products as $key => $sku) {
        $postData .= '&product['     . $key . ']=' . urlencode($sku);
        $postData .= '&product_kol[' . $key . ']=' . (int)$quantities[$key];
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL,            FP_API_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT,        10);
    curl_setopt($ch, CURLOPT_POST,           true);
    curl_setopt($ch, CURLOPT_POSTFIELDS,     $postData);
    $fp_result = curl_exec($ch);
    curl_close($ch);

    file_put_contents(__DIR__ . '/vk_log.txt', date('Y-m-d H:i:s') . " FP result: " . $fp_result . "\n\n", FILE_APPEND);

    // ── Fan-out в CRM-love ────────────────────────────────────────────
    // Не блокирует FP-флоу: короткий тайм-аут, любая ошибка — только в лог.
    $crm_items = array();
    foreach ($products as $key => $sku) {
        $crm_items[] = array(
            'sku'      => (string)$sku,
            'quantity' => (int)$quantities[$key],
            'title'    => isset($titles[$key]) ? $titles[$key] : '',
        );
    }
    $crm_payload = json_encode(array(
        'vk_order_id' => (string)$order_id,
        'phone'       => (string)$phone,
        'name'        => (string)$name,
        'address'     => parse_vk_address($street),
        'comment'     => (string)$comment,
        'items'       => $crm_items,
    ), JSON_UNESCAPED_UNICODE);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL,            CRM_LOVE_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT,        5);
    curl_setopt($ch, CURLOPT_POST,           true);
    curl_setopt($ch, CURLOPT_POSTFIELDS,     $crm_payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json',
        'X-Integration-Key: ' . CRM_LOVE_KEY,
    ));
    $crm_result   = curl_exec($ch);
    $crm_httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $crm_error    = curl_error($ch);
    curl_close($ch);

    file_put_contents(__DIR__ . '/vk_log.txt',
        date('Y-m-d H:i:s') . " CRM result: HTTP=" . $crm_httpcode
        . " body=" . $crm_result
        . ($crm_error ? " err=" . $crm_error : '') . "\n\n",
        FILE_APPEND);
}

echo 'ok';
