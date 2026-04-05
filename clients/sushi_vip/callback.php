<?php
error_reporting(0);
ini_set('display_errors', 0);

// ========== НАСТРОЙКИ ==========
define('VK_SECRET',       'ArastamaN45');
define('VK_CONFIRMATION', '41cde5f3');
define('VK_GROUP_ID',      50839877);
define('VK_TOKEN',        'vk1.a.8VFGVqhN5e8Ep0FNQgjKS-SqX8YIF1_vbEbsL4ynYCUllaayecjw-BnvWrbR4M6oVU00l2uVZ2FTuU7oEaimYqW1lddOWxF3jBbzm251eUTCcNAYe-UC_KLCBSSEQ0jBDlZbGj48yGrEB4J8hPWKV10tmVm7DOHD84XwtV_l8VvBGkKvSuuoWjPAO9l82Ribltw6EeK2DYeHTpXts-9IeQ');
define('FP_SECRET',       '2kBSSKdHKKff5fEE743RS2dTtfdD5KfS2GAEeDbSah25srzkfi5298GseNY8i5R8BbDFEFkFRaz7sThA6bk5aYiey7dG2TEkZ7TnB7Td7ean3iNTk3NnH2t6TABGf6T53Dfrz4yt7zGZGhFY9e8H5sDNS4f2Y4RKt24RQi9KHGydS32R7Zk3dQBYFGGrAk3S9SzQ5ynB5HEHAsktdBffbH4HdA2ENQhNtFni4DKYadsBzFTD64H7ABFE3s');
define('FP_API_URL',      'https://app.frontpad.ru/api/index.php?new_order');
// ================================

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

    // Берём товары из полного ответа VK API, иначе из превью
    if (!empty($vk_data['response']['order']['preview_order_items'])) {
        $items_list = $vk_data['response']['order']['preview_order_items'];
        $items_source = 'vk_api';
    } else {
        $items_list = !empty($order['items']) ? $order['items'] : (isset($order['preview_order_items']) ? $order['preview_order_items'] : array());
        $items_source = 'preview';
    }

    $products   = array();
    $quantities = array();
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
}

echo 'ok';
