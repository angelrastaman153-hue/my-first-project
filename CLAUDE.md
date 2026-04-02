# Правила работы с проектом

## Язык общения
Всегда отвечай на русском языке. Никаких английских фраз в тексте ответов.

## Что это за проект

Интеграция VK Market → FrontPad. PHP-скрипт на хостинге Beget принимает вебхуки от VK Callback API и создаёт заказы в FrontPad POS.

## Стек

- PHP 5.6+ (без новых синтаксических возможностей — хостинг Beget)
- VK Callback API (market_order_new)
- VK API метод market.getOrderById
- FrontPad REST API (new_order)
- Хостинг: Beget (shared hosting)

## Главный файл

`callback.php` — единственный рабочий файл интеграции. Все изменения вносятся в него.

## Важные правила кода

- **Не использовать `??` (null coalescing operator)** — PHP 5.6 его не поддерживает. Только `isset($x) ? $x : ''`
- **Всегда отключать вывод ошибок** в начале файла (`error_reporting(0)`)
- **Товары берём из VK API** (`response.order.preview_order_items`), НЕ из вебхука — вебхук ограничивает до 5 позиций
- **Логировать всё** в `vk_log.txt` для отладки

## Структура ответа VK API (market.getOrderById)

```json
{
  "response": {
    "order": {
      "id": 123,
      "items_count": 8,
      "preview_order_items": [ ...все товары... ],
      "delivery": { "address": "улица, дом" },
      "recipient": { "phone": "+7...", "name": "Имя" },
      "comment": "..."
    }
  }
}
```

## Настройка под нового клиента

Изменить 5 констант в начале `callback.php`:

```php
define('VK_SECRET',       '...');  // секрет из настроек Callback API группы
define('VK_CONFIRMATION', '...');  // код подтверждения из настроек группы
define('VK_GROUP_ID',      ...);   // числовой ID группы VK
define('VK_TOKEN',        '...');  // токен сообщества VK
define('FP_SECRET',       '...');  // секретный ключ из настроек FrontPad
```

## Деплой

Файл `callback.php` заливается на Beget вручную через файловый менеджер или FTP.
URL вебхука прописывается в настройках Callback API группы VK.

## Логи

`vk_log.txt` создаётся автоматически рядом с `callback.php` на сервере. Смотреть через файловый менеджер Beget.
