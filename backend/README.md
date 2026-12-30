# Сервер NEXORA

API на PHP 8.4 и Laravel 12. Запуск и развёртывание описаны в [корневом README](../README.md), устройство в [ARCHITECTURE.md](../ARCHITECTURE.md).

Команды ниже выполняются из корня репозитория при запущенном `docker compose up -d`.

## Настройки

В разработке `backend/.env` создаётся из `.env.example` автоматически, адреса и пароли сервисов передаёт Compose. В production файла `.env` нет: значения задаёт `docker-compose.prod.yml` из `.env.production`.

| Переменная | Назначение |
|---|---|
| `APP_KEY` | ключ шифрования, создаётся один раз |
| `APP_PREVIOUS_KEYS` | прежние ключи через запятую, если `APP_KEY` сменили |
| `APP_DEBUG` | подробности ошибок в ответах, в production только `false` |
| `FRONTEND_URL` | адрес интерфейса, единственный разрешённый в CORS |
| `TRUSTED_PROXIES` | прокси, чьему `X-Forwarded-For` можно верить |
| `SANCTUM_EXPIRATION` | срок сессии в минутах |
| `DB_*`, `REDIS_*`, `RABBITMQ_*` | подключения |

Ключи провайдеров ИИ в переменных не задаются: их вводит администратор в интерфейсе.

## Соглашения API

Все пути начинаются с `/api/v1`. Кроме регистрации, входа и приглашений, нужен заголовок `Authorization: Bearer <token>`.

```bash
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email": "you@example.com", "password": "Correct-Horse-1"}'
```

Токен лежит в `data.token` ответа:

```bash
curl http://localhost:8000/api/v1/customers?status=active \
  -H "Authorization: Bearer YOUR_TOKEN"
```

- **Успех:** `{"success": true, "data": ...}`. Создание отвечает `201`.
- **Ошибка:** `{"success": false, "message": "...", "errors": {"поле": ["..."]}}`, `errors` только при `422`.
- **Коды:** `401` нет входа, `403` нет права, `404` нет записи или она чужая, `409` действие невозможно в текущем состоянии, `422` ошибка в полях, `429` слишком часто.
- **Списки:** `{"<имя>": [...], "total": n}`. Страницы через `limit` (по умолчанию 50, не больше 200) и `offset`.
- **Фильтры:** `search`, а также поля из таблиц ниже. Несколько значений через запятую: `status=active,prospect`.
- **Изменение:** `PUT` меняет только присланные поля. Для записей CRM, финансов, склада, серверов и сервисов `PATCH` работает так же.
- **Идентификаторы:** UUID. `organization_id` в запросе не учитывается.
- **Валюта:** код из трёх букв. Суммы и количество имеют не больше двух знаков после запятой.

Обязательные поля и допустимые значения описаны методом `rules()` или `validate()` контроллера в `app/Http/Controllers/Api/V1`; в ответе `422` перечислены все ошибки сразу.

## Эндпоинты

### Вход и учётная запись

Подробнее в [AUTHENTICATION_GUIDE.md](../AUTHENTICATION_GUIDE.md).

| Путь | Назначение |
|---|---|
| `POST /auth/register` | новая организация и её владелец |
| `POST /auth/login` | вход |
| `POST /auth/logout` | отзыв текущего токена |
| `GET PATCH /auth/user` | свои данные и права, смена имени |
| `PUT /auth/password` | смена пароля |
| `POST /auth/invitation` | данные приглашения по его токену |
| `POST /auth/accept-invitation` | принять приглашение |
| `GET /overview` | показатели главной страницы, только доступные роли |

### Организация

| Путь | Назначение |
|---|---|
| `GET /organization/members` | участники |
| `PATCH DELETE /organization/members/{id}` | сменить роль, исключить |
| `GET POST /organization/invitations` | приглашения. Ссылка видна только при создании, действует 7 дней |
| `DELETE /organization/invitations/{id}` | отозвать |

### CRM

| Путь | Назначение |
|---|---|
| `GET POST /customers` | клиенты. Фильтры: `status`, `assigned_to` |
| `GET PUT DELETE /customers/{id}` | клиент |
| `GET POST /leads` | лиды. Фильтры: `status`, `priority`, `source`, `assigned_to` |
| `GET PUT DELETE /leads/{id}` | лид. После превращения в сделку не меняется |
| `POST /leads/{id}/convert` | превратить в сделку |
| `GET POST /deals` | сделки. Фильтры: `stage`, `status`, `owner_id`, `customer_id` |
| `GET PUT DELETE /deals/{id}` | сделка |

### Финансы

| Путь | Назначение |
|---|---|
| `GET POST /accounts` | счета. Фильтр: `is_active` |
| `GET PUT DELETE /accounts/{id}` | счёт. Удаляется только с нулевым балансом |
| `GET POST /transaction-categories` | категории операций |
| `GET PUT DELETE /transaction-categories/{id}` | категория |
| `GET POST /transactions` | операции. Фильтры: `type`, `status`, `account_id`, `category_id`, `date_from`, `date_to` |
| `GET PUT DELETE /transactions/{id}` | операция. `PUT` меняет описание, но не сумму; `DELETE` создаёт обратную запись |
| `GET POST /invoices` | инвойсы. Фильтры: `status`, `customer_id`, `overdue=true` |
| `GET PUT DELETE /invoices/{id}` | инвойс. Меняется и удаляется только черновик |
| `POST /invoices/{id}/send` | выставить. Письмо не отправляется |
| `POST /invoices/{id}/cancel` | отменить |
| `GET POST /payments` | оплаты инвойсов. Фильтры: `status`, `method`, `invoice_id` |
| `GET /payments/{id}` | оплата |
| `POST /payments/{id}/refund` | возврат |

`POST /transactions` принимает заголовок `Idempotency-Key` (8–100 символов). Повтор с тем же ключом вернёт первую операцию с кодом `200` и заголовком `Idempotent-Replayed: true`.

### Склад

| Путь | Назначение |
|---|---|
| `GET POST /product-categories` | категории товаров |
| `GET PUT DELETE /product-categories/{id}` | категория |
| `GET POST /products` | товары. Фильтры: `category_id`, `is_active` |
| `GET PUT DELETE /products/{id}` | товар. Артикул не меняется, товар с остатком не удаляется |
| `GET POST /warehouses` | склады |
| `GET PUT DELETE /warehouses/{id}` | склад. Непустой не удаляется |
| `GET POST /suppliers` | поставщики |
| `GET PUT DELETE /suppliers/{id}` | поставщик |
| `GET /stock` | остатки. Фильтры: `product_id`, `warehouse_id`, `low=true` |
| `GET PUT /stock/{id}` | остаток. Меняются только пороги `reorder_point` и `max_stock_level` |
| `GET POST /stock-movements` | движения. Фильтры: `type`, `product_id`, `warehouse_id`, `date_from`, `date_to` |
| `GET /stock-movements/{id}` | движение |
| `POST /stock-transfers` | перемещение между складами |

### Инфраструктура

| Путь | Назначение |
|---|---|
| `GET POST /servers` | серверы. Фильтры: `status`, `provider` |
| `GET PUT DELETE /servers/{id}` | сервер. Статус `offline` или `warning` открывает оповещение, другой его закрывает |
| `GET POST /services` | сервисы. Фильтры: `status`, `type`, `server_id` |
| `GET PUT DELETE /services/{id}` | сервис. Оповещение открывают `error` и `stopped` |
| `GET /infrastructure-alerts` | оповещения. Фильтры: `status`, `severity`, `resource_type` |
| `GET /infrastructure-alerts/{id}` | оповещение |
| `POST /infrastructure-alerts/{id}/acknowledge` | принять в работу |
| `POST /infrastructure-alerts/{id}/resolve` | закрыть |

### Безопасность

Закрытое событие или подозрение нельзя открыть снова: ответ `409`.

| Путь | Назначение |
|---|---|
| `GET /security/sessions` | свои сессии |
| `GET /security/sessions/current` | текущая сессия |
| `GET /security/sessions/{id}` | сессия |
| `POST /security/sessions/{id}/revoke` | завершить сессию |
| `POST /security/sessions/revoke-others` | завершить остальные |
| `GET /security/audit` | журнал аудита |
| `GET /security/audit/export` | журнал файлом |
| `GET /security/audit/{id}` | запись журнала |
| `GET /security/events` | события |
| `GET /security/events/{id}` | событие |
| `POST /security/events/{id}/acknowledge` | принять в работу |
| `POST /security/events/{id}/resolve` | закрыть |
| `POST /security/events/{id}/false-positive` | ложное срабатывание |
| `GET /security/suspicious` | подозрительная активность |
| `GET /security/suspicious/{id}` | запись |
| `POST /security/suspicious/{id}/investigate` | начать проверку |
| `POST /security/suspicious/{id}/confirm` | подтвердить |
| `POST /security/suspicious/{id}/false-positive` | ложное срабатывание |
| `POST /security/suspicious/{id}/resolve` | закрыть |
| `GET /security/stats` | сводка |
| `GET POST /security/rules` | правила. Хранятся, но не исполняются |
| `GET PUT DELETE /security/rules/{id}` | правило |
| `POST /security/rules/{id}/toggle` | включить или выключить |

### Аналитика

| Путь | Назначение |
|---|---|
| `GET /analytics/data-sources` | доступные роли источники |
| `GET /analytics/data-sources/{id}` | источник, например `transactions` |
| `GET /analytics/data-sources/{id}/schema` | его поля |
| `GET POST /analytics/aggregations` | агрегации |
| `GET PUT DELETE /analytics/aggregations/{id}` | агрегация |
| `POST /analytics/aggregations/{id}/execute` | посчитать |
| `GET /analytics/aggregations/{id}/results` | прошлые результаты |
| `GET POST /analytics/dashboards` | дашборды |
| `GET PUT DELETE /analytics/dashboards/{id}` | дашборд |
| `GET /analytics/dashboards/{id}/data` | данные виджетов |
| `POST /analytics/dashboards/{id}/set-default` | сделать основным |
| `GET POST /analytics/reports` | отчёты |
| `GET PUT DELETE /analytics/reports/{id}` | отчёт |
| `POST /analytics/reports/{id}/execute` | создать файл отчёта в очереди |
| `POST /analytics/reports/{id}/toggle-schedule` | включить или выключить расписание |
| `GET /analytics/report-executions/{executionId}` | состояние запуска |
| `GET /analytics/report-executions/{executionId}/download` | файл отчёта |
| `GET POST /analytics/exports` | выгрузки: `csv`, `excel`, `pdf`, `json`, `xml` |
| `GET DELETE /analytics/exports/{id}` | выгрузка |
| `GET /analytics/exports/{id}/status` | готовность |
| `GET /analytics/exports/{id}/download` | файл, доступен 7 дней |
| `GET /analytics/stats` | сводка |

### ИИ

Провайдеры: `groq` и `gemini`. Без ключа ответ `503`, при сбое провайдера `502`.

| Путь | Назначение |
|---|---|
| `GET POST /ai/assistants` | ассистенты. Ключ провайдера в ответах не возвращается |
| `GET PUT DELETE /ai/assistants/{id}` | ассистент |
| `POST /ai/assistants/{id}/chat` | сообщение ассистенту |
| `POST /ai/provider-models` | модели, доступные ключу |
| `GET /ai/conversations` | свои беседы |
| `GET /ai/conversations/{id}` | беседа |
| `GET POST /ai/tools` | инструменты |
| `GET PUT DELETE /ai/tools/{id}` | инструмент |
| `POST /ai/tools/{id}/execute` | запустить. Работает категория `data_query`, для других ответ `501` |
| `GET /ai/tools/executions` | история запусков |
| `GET POST /ai/analytics` | анализы данных |
| `GET PUT DELETE /ai/analytics/{id}` | анализ |
| `POST /ai/analytics/{id}/run` | запустить |
| `GET /ai/analytics/{id}/results` | результаты |
| `POST /ai/analytics/{id}/toggle-schedule` | включить или выключить расписание |
| `GET POST /ai/anomaly/detectors` | детекторы аномалий |
| `GET PUT DELETE /ai/anomaly/detectors/{id}` | детектор |
| `POST /ai/anomaly/detectors/{id}/run` | проверить сейчас |
| `POST /ai/anomaly/detectors/{id}/toggle` | включить или выключить |
| `GET /ai/anomaly/anomalies` | найденные аномалии |
| `GET /ai/anomaly/anomalies/{id}` | аномалия |
| `POST /ai/anomaly/anomalies/{id}/status` | сменить статус |
| `POST /ai/anomaly/anomalies/{id}/resolve` | закрыть |
| `GET /ai/recommendations` | рекомендации |
| `GET /ai/recommendations/{id}` | рекомендация |
| `POST /ai/recommendations/refresh` | получить новые |
| `POST /ai/recommendations/{id}/accept` | принять |
| `POST /ai/recommendations/{id}/reject` | отклонить |
| `POST /ai/recommendations/{id}/implement` | отметить выполненной |
| `GET /ai/stats` | сводка |

### Состояние

`/up` вне `/api/v1` отвечает `200`, если приложение запущено. Базу и очередь он не проверяет.

## Фоновая работа

`worker` выполняет задания из RabbitMQ. `scheduler` запускает по расписанию (время UTC):

| Команда | Когда | Что делает |
|---|---|---|
| `analytics:run-due` | каждую минуту | отчёты и анализы, чьё время пришло |
| `analytics:expire-files` | каждый час | удаляет устаревшие файлы |
| `anomalies:detect` | 00:15 | включённые детекторы |
| `sanctum:prune-expired` | раз в сутки | удаляет просроченные токены |

Любую можно запустить вручную:

```bash
docker compose exec app php artisan anomalies:detect
```

Задания, которые завершились ошибкой (повторно они не запускаются):

```bash
docker compose exec app php artisan queue:failed
```

После изменения кода заданий перезапустите `worker`, он держит код в памяти:

```bash
docker compose restart worker
```

## Разработка

```bash
docker compose exec app php artisan test
```

```bash
docker compose exec app composer stan
```

Тестам нужна база `nexora_test`, она создаётся вместе с томом PostgreSQL.

Изменение схемы всегда новая миграция. Имя файла должно идти после последней существующей (у неё дата 2027-01-02), иначе на пустой базе порядок нарушится:

```bash
docker compose exec app php artisan make:migration add_notes_to_suppliers
```

Выдуманные записи безопасности для своей локальной учётной записи. Работает только при `APP_ENV=local`:

```bash
docker compose exec -e DEMO_EMAIL=you@example.com app php artisan db:seed --class=SecurityDemoSeeder
```
