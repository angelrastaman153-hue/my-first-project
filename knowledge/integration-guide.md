# Руководство по подключению нового клиента VK Market → FrontPad

> Этот файл — главный источник правды при подключении каждого нового клиента.
> Обновляй его при обнаружении новых проблем.

---

## Чеклист подключения (пошагово)

### Шаг 1 — Получить данные от клиента

Нужно ровно 5 значений:

| Данные | Где взять |
|--------|-----------|
| `VK_GROUP_ID` | URL группы (`vk.com/club137618782` → `137618782`) или Управление → Дополнительно → ID сообщества |
| `VK_TOKEN` | Управление → Работа с API → Ключи доступа → Создать ключ (галочки: управление сообществом + товары и заказы) |
| `VK_SECRET` | Придумываешь сам, любая строка, например `pizza2024` |
| `VK_CONFIRMATION` | Управление → Работа с API → Callback API → Настройки сервера → «Строка для подтверждения» |
| `FP_SECRET` | FrontPad → Настройки → API → Секретный ключ |

⚠️ **VK_TOKEN должен быть создан от имени Владельца группы, не Администратора.** Если создан Администратором — `market.getOrderById` вернёт «Order not found».

---

### Шаг 2 — Создать папку на Beget

Подключиться по SFTP: `angelros@angelros.beget.tech` (пароль в `_global/infrastructure.md`)

Путь на сервере: `integraciya-vk-fp.rf/public_html/`

Создать папку с именем клиента (без пробелов, латиница или транслит):
- `sushi_vip` — Суши с любовью (50839877)
- `sushi_vip45` — sushivip45 (137618782)
- `new_client` — следующий клиент

Пример через Python/paramiko:
```python
sftp.mkdir('integraciya-vk-fp.rf/public_html/new_client')
```

---

### Шаг 3 — Подготовить callback.php

Открыть `callback.php` в корне проекта, заменить 5 констант в начале:

```php
define('VK_SECRET',       'придуманный секрет');
define('VK_CONFIRMATION', 'код из настроек VK');
define('VK_GROUP_ID',      числовой_id);
define('VK_TOKEN',        'vk1.a....');
define('FP_SECRET',       'ключ из FrontPad');
```

---

### Шаг 4 — Залить файл на сервер

```python
import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('angelros.beget.tech', username='angelros', password='...')
sftp = ssh.open_sftp()
sftp.put('callback.php', 'integraciya-vk-fp.rf/public_html/new_client/callback.php')
sftp.close()
ssh.close()
```

URL файла: `https://xn-----6kcjcludux4afx1bya9l.xn--p1ai/new_client/callback.php`

---

### Шаг 5 — Зарегистрировать вебхук в VK

1. VK → Управление → Работа с API → Callback API → Настройки сервера
2. URL: `https://xn-----6kcjcludux4afx1bya9l.xn--p1ai/new_client/callback.php`
3. Секретный ключ: тот же `VK_SECRET` что прописали в файл
4. Нажать **Подтвердить** — должен появиться статус «Подтверждён»
5. Вкладка **Типы событий** → включить `market_order_new`

⚠️ **URL вводить только в punycode — 5 дефисов после `xn`:**
`xn-----6kcjcludux4afx1bya9l.xn--p1ai` ✓
`xn----6kcjcludux4afx1bya9l.xn--p1ai` ✗ (4 дефиса — несуществующий домен)

---

### Шаг 6 — Проверить артикулы

Артикул (SKU) в VK Market **обязан** совпадать с артикулом в FrontPad.

- В VK: Товары → выбрать товар → поле «Артикул»
- В FrontPad: Меню → выбрать позицию → поле «Артикул»

Если не заполнены — товар будет в `skipped_no_sku` и не попадёт в заказ.

---

### Шаг 7 — Тестовый заказ

1. Клиент делает заказ в своём магазине VK
2. Проверить `vk_log.txt` на сервере:
   - Появился ли вебхук
   - `source=vk_api_preview` или `source=vk_api_items` (не `source=preview`!)
   - `total_items` совпадает с реальным числом товаров
   - `skipped_no_sku=[]` — пустой список
3. Проверить FrontPad — создался ли заказ

---

## Известные проблемы и их решения

### ❌ Проблема: заказ с 6+ товарами приходит в FrontPad с 5 товарами

**Причина:** вебхук VK (`preview_order_items`) ограничивает список до 5 позиций. Если скрипт берёт данные из вебхука — 6-й и далее товары теряются.

**Решение (уже в коде):** скрипт сначала запрашивает полный список через VK API (`market.getOrderById`), который не имеет лимита. В логе должно быть `source=vk_api_preview` или `source=vk_api_items`, но не `source=preview`.

**Диагностика:** если в логе `source=preview` — значит VK API запрос упал или вернул пустой ответ. Проверь токен.

---

### ❌ Проблема: VK API возвращает «Order not found»

**Причина:** токен создан от имени Администратора, а не Владельца группы.

**Решение:** попросить Владельца группы создать новый токен с галочками «управление сообществом» + «товары и заказы».

---

### ❌ Проблема: VK не подтверждает сервер («Сервер вернул неправильный ответ»)

Проверить по порядку:
1. `VK_CONFIRMATION` скопирован точно со страницы VK (8 символов)
2. `VK_GROUP_ID` совпадает с реальным ID группы
3. URL файла открывается в браузере и возвращает правильный ответ
4. В URL 5 дефисов после `xn` (не 4)

---

### ❌ Проблема: товар есть в заказе, но не попал в FrontPad

**Причина:** у товара нет артикула в VK Market или FrontPad, или они не совпадают.

**Диагностика:** в `vk_log.txt` будет `skipped_no_sku=[Название товара]`.

**Решение:** клиент выставляет одинаковые артикулы в обоих системах.

---

### ❌ Проблема: VK не принимает URL вебхука («Недопустимый адрес»)

**Причина:** кириллический домен не всегда принимается VK.

**Решение:** использовать punycode: `https://xn-----6kcjcludux4afx1bya9l.xn--p1ai/папка/callback.php`

---

## Структура на сервере

```
integraciya-vk-fp.rf/
└── public_html/
    ├── sushi_vip/          # Суши с любовью (group 50839877)
    │   ├── callback.php
    │   └── vk_log.txt      # создаётся автоматически
    ├── sushi_vip45/        # sushivip45 (group 137618782)
    │   ├── callback.php
    │   └── vk_log.txt
    └── new_client/         # следующий клиент
        └── callback.php
```

---

## Диагностика через лог

`vk_log.txt` находится рядом с `callback.php` на сервере. Скачать:

```python
sftp.get('integraciya-vk-fp.rf/public_html/new_client/vk_log.txt', 'vk_log_new_client.txt')
```

Ключевые строки для проверки:
- `source=vk_api_preview` или `source=vk_api_items` — данные взяты из VK API ✓
- `source=preview` — данные из вебхука, возможен обрез до 5 товаров ✗
- `total_items=N` — сколько товаров получено
- `with_sku=N` — сколько товаров с артикулом (они попадут в FrontPad)
- `skipped_no_sku=[...]` — товары без артикула (они потеряются)
