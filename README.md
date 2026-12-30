# NEXORA

Платформа для управления компанией: клиенты, финансы, склад, инфраструктура, аналитика, ИИ и безопасность. Несколько организаций работают в одной установке и не видят данных друг друга.

| | |
|---|---|
| Интерфейс | React 18, TypeScript, Vite, Tailwind CSS |
| Сервер | PHP 8.4, Laravel 12, Sanctum |
| Данные | PostgreSQL 16, Redis 8, RabbitMQ 3.13 |

## Документация

- [Архитектура](ARCHITECTURE.md): из чего состоит система и как проходит запрос.
- [Сервер и справочник API](backend/README.md): все эндпоинты, настройки, команды.
- [Аутентификация и права](AUTHENTICATION_GUIDE.md): вход, сессии, роли, известные риски.

## Быстрый старт

Нужен Docker с Compose v2.

```bash
git clone https://github.com/Muborakshoh/NEXORA_Enterprise_Operations_Platform.git
```

```bash
cd NEXORA_Enterprise_Operations_Platform
```

```bash
cp .env.example .env
```

Задайте в `.env` свои `DB_PASSWORD` и `RABBITMQ_PASSWORD`. На Linux укажите в `HOST_UID` и `HOST_GID` вывод `id -u` и `id -g`.

```bash
docker compose up -d --build
```

Сервис `setup` ставит зависимости, создаёт `backend/.env` с ключом приложения, выполняет миграции и завершается с кодом 0. Остальные сервисы должны стать `healthy`:

```bash
docker compose ps -a
```

| Адрес | Что там |
|---|---|
| http://localhost:3000 | интерфейс |
| http://localhost:8000/api/v1 | API |
| http://localhost:15672 | RabbitMQ, логин `nexora`, пароль из `.env` |

Готовых учётных записей нет. Откройте http://localhost:3000/register: регистрация создаёт новую организацию и делает вас её владельцем. Коллег добавляйте через Organization → Invitations: письма платформа не отправляет, ссылку передаёте вы.

## Что умеет

| Раздел | Возможности |
|---|---|
| CRM | клиенты, лиды и их превращение в сделки, сделки по стадиям |
| Финансы | счета, операции со сторнированием, инвойсы, оплаты и возвраты |
| Склад | товары, склады, поставщики, остатки, движения и перемещения |
| Инфраструктура | реестр серверов и сервисов, оповещения при смене статуса |
| Аналитика | дашборды, отчёты по расписанию, агрегации, выгрузка в CSV, Excel, PDF, JSON, XML |
| ИИ | ассистенты, анализ данных, поиск аномалий, рекомендации |
| Безопасность | события, подозрительная активность, журнал аудита, сессии |
| Организация | участники, приглашения, четыре роли |

Для ИИ нужен ключ Groq или Google Gemini, его добавляет администратор в AI → Assistants. Без ключа раздел отвечает ошибкой, ответы не имитируются. Аномалии считаются статистически, без провайдера.

### Чего пока нет

- **Почты:** подтверждения email, сброса пароля и писем с приглашениями.
- **Двухфакторной аутентификации.**
- **Сбора метрик с серверов:** статус серверов и сервисов меняют люди или внешняя система через API.
- **Обновлений в реальном времени:** WebSocket нет, страницы запрашивают данные сами.
- **Исполнения правил безопасности:** API их хранит, но не применяет.

## Структура

```
src/                  интерфейс
backend/              сервер, API, миграции
docker/nginx/         настройки nginx
tests/                тесты интерфейса
backend/tests/        тесты API
e2e/                  браузерные тесты
scripts/              проверка всего стека
.github/workflows/    проверки на GitHub
docs/archive/         старые заметки, не описывают текущее состояние
```

## Разработка

Исходники подключены к контейнерам, изменения видны сразу. После смены `package-lock.json` перезапустите `frontend`, после смены `composer.lock` или добавления миграции повторите `docker compose up -d`.

| Команда | Что делает |
|---|---|
| `npm run typecheck` | проверка типов |
| `npm run lint` | ESLint |
| `npm run build` | боевая сборка в `dist/` |
| `docker compose exec app composer stan` | статический анализ PHP |
| `docker compose exec app php artisan migrate:status` | состояние миграций |
| `docker compose logs -f app` | журнал сервиса |
| `docker compose down` | остановить, данные сохранятся |

Для команд `npm` нужны Node 22.22.2+ или 24.15+ и `npm ci`. Интерфейс можно запустить и без контейнера, он займёт тот же порт 3000:

```bash
docker compose stop frontend
```

```bash
npm run dev
```

## Тестирование

| Уровень | Где | Что настоящее | Что подменено |
|---|---|---|---|
| Интерфейс | `tests/` | приложение целиком, маршруты и формы | сервер (`fetch`). Запрос к адресу, которого нет в `backend/routes/api.php`, проваливает тест |
| API | `backend/tests/Feature/` | Laravel и PostgreSQL | ответы ИИ-провайдеров; очередь выполняется сразу, кэш в памяти |
| Весь стек | `e2e/`, `scripts/test-stack.sh` | всё: nginx, PHP, PostgreSQL, Redis, RabbitMQ, воркер, браузер | ничего; ключа ИИ-провайдера нет, поэтому ответы ИИ здесь не проверяются |

### Интерфейс

```bash
npm test
```

С покрытием: `npm run test:coverage`, с перезапуском при изменениях: `npm run test:watch`.

### API

Тесты работают только с отдельной базой `nexora_test`, с любой другой не запустятся.

```bash
docker compose exec app php artisan test
```

Один класс: `docker compose exec app php artisan test --filter FinanceTest`.

### Весь стек

Нужны Docker и браузер Playwright (один раз: `npx playwright install chromium`).

```bash
npm run test:e2e
```

Скрипт поднимает отдельную копию `docker-compose.prod.yml` с одноразовыми секретами на порту 18080, проверяет контейнеры, проходит основные сценарии в браузере, восстанавливает базу из копии, перезапускает PostgreSQL, Redis и RabbitMQ и всё за собой удаляет. Рабочие данные не затрагиваются. Переменные: `E2E_PORT`, `SKIP_BUILD=1`, `EXTRA_COMPOSE_FILE`.

### Проверки на GitHub

Запускаются для каждого pull request и для `main`.

| Проверка | Что делает |
|---|---|
| `CI` / Frontend | `npm ci`, типы, ESLint, тесты и сборка на Node 22 и 24 |
| `CI` / Backend | `composer validate`, синтаксис PHP, статический анализ (`composer stan`), тесты на PHP 8.4 и PostgreSQL 16 |
| `CI` / Docker images | собирает боевые образы и выполняет `npm run test:e2e` |
| `Security` | `npm audit`, `composer audit` и поиск секретов в истории Git; ещё и каждый понедельник |

Секреты репозитория проверкам не нужны. Автоматического развёртывания и публикации образов нет.

Тест `tests/docs.test.ts` сверяет эту документацию с кодом: ссылки, команды `npm`, `composer` и `docker compose`, эндпоинты. Новый маршрут без строки в справочнике API его не пройдёт.

## Развёртывание

```bash
cp .env.production.example .env.production
```

Заполните все пустые значения, команды для генерации указаны в файле. Затем:

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
```

- Наружу открыт только HTTP на `127.0.0.1:8080` (`HTTP_BIND`). HTTPS обеспечивает прокси перед ним, его адрес должен входить в `TRUSTED_PROXIES`.
- Миграции выполняет сервис `migrate` до старта приложения.
- Регистрация открыта всем, кто видит адрес. Если это не нужно, закройте `/api/v1/auth/register` на прокси после создания своей организации.
- Обновление: получите новый код и повторите ту же команду.

Проверка работы:

```bash
curl -f http://127.0.0.1:8080/up
```

### Резервные копии

Автоматических копий нет, настройте их сами. База:

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production exec -T postgres pg_dump -U nexora -Fc nexora > nexora.dump
```

Восстановление заменяет текущие данные:

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production exec -T postgres pg_restore -U nexora -d nexora --clean --if-exists --single-transaction < nexora.dump
```

Отдельно храните `APP_KEY`: без него не расшифровать ключи провайдеров ИИ. Том `app-storage` содержит только готовые отчёты и выгрузки, их можно создать заново.

## Участие

Правила для разработчиков и ИИ-агентов: [AGENTS.md](AGENTS.md). Каждый pull request проходит проверки из раздела «Тестирование».

## Лицензия

[MIT](LICENSE)
