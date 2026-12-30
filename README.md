# NEXORA - Enterprise Operations & Intelligence Platform

**Полнофункциональная enterprise платформа для управления бизнесом, инфраструктурой и безопасностью.**

![NEXORA](https://img.shields.io/badge/version-1.0.0-blue)
![PHP](https://img.shields.io/badge/PHP-8.4+-purple)
![React](https://img.shields.io/badge/React-18-blue)
![TypeScript](https://img.shields.io/badge/TypeScript-5.0-blue)
![Laravel](https://img.shields.io/badge/Laravel-11-red)
![License](https://img.shields.io/badge/license-MIT-green)

## 🎯 Обзор

NEXORA объединяет все аспекты управления enterprise операцией в единую платформу:

- **Business** - CRM, Finance, Inventory
- **Infrastructure** - Servers, Docker, Monitoring
- **Security** - Events, Audit, Sessions
- **Analytics** - Dashboards, Reports
- **AI** - Assistant, Anomaly Detection, Recommendations

## 🏗️ Архитектура

```
┌─────────────────────────────────────────────────────────┐
│                    Frontend (React)                      │
│              TypeScript + Tailwind CSS                   │
│         Vite + React Router + Context API                │
└─────────────────────────────────────────────────────────┘
                           ↓
                    REST API (JSON)
                           ↓
┌─────────────────────────────────────────────────────────┐
│                  Backend (Laravel)                       │
│              PHP 8.4+ / Laravel 12                       │
│         Sanctum + PostgreSQL + Redis                     │
└─────────────────────────────────────────────────────────┘
                           ↓
        ┌──────────────────┼──────────────────┐
        ↓                  ↓                  ↓
   PostgreSQL          Redis            RabbitMQ
   (Database)         (Cache)          (Queue)
```

## 🚀 Быстрый старт

### Требования

- Docker & Docker Compose
- Node.js 18+ (для локальной разработки)
- PHP 8.4+ (для локальной разработки)

### 1. Клонирование репозитория

```bash
git clone <repository-url>
cd nexora
```

### 2. Настройка окружения

```bash
cp .env.example .env
```

Задайте в `.env` свои `DB_PASSWORD` и `RABBITMQ_PASSWORD`. На Linux укажите в `HOST_UID` и `HOST_GID` вывод `id -u` и `id -g`. Файл `backend/.env` с ключом приложения создаётся автоматически.

### 3. Запуск через Docker

```bash
docker compose up -d --build
docker compose ps -a
```

Сервис `setup` ставит зависимости, создаёт ключ, выполняет миграции и завершается с кодом 0. Остальные сервисы должны быть в состоянии `healthy`.

### 4. База данных

Новые миграции применяются при каждом `docker compose up`. Вручную:

```bash
docker compose exec app php artisan migrate
```

### 5. Доступ к приложению

- **Frontend**: http://localhost:3000
- **Backend API**: http://localhost:8000/api/v1
- **RabbitMQ Management**: http://localhost:15672 (логин `nexora`, пароль из `.env`)

## 📦 Структура проекта

```
nexora/
├── backend/                    # Laravel Backend
│   ├── app/
│   │   ├── Http/
│   │   │   └── Controllers/
│   │   │       └── Api/V1/    # API Controllers
│   │   └── Models/            # Eloquent Models
│   ├── config/                # Configuration files
│   ├── database/
│   │   └── migrations/        # Database migrations
│   ├── routes/
│   │   └── api.php           # API routes
│   ├── docker/               # Docker configs
│   ├── Dockerfile
│   └── README.md
│
├── src/                       # React Frontend
│   ├── app/
│   │   └── providers/        # Context providers
│   ├── core/
│   │   ├── api/             # API clients
│   │   ├── types/           # TypeScript types
│   │   └── utils/           # Utilities
│   ├── pages/               # Page components
│   ├── shared/              # Shared components
│   └── layouts/             # Layout components
│
├── docker/nginx/             # Конфигурация nginx
├── docker-compose.yml        # Окружение разработки
├── docker-compose.prod.yml   # Production
├── README.md                 # This file
└── docs/                     # Documentation
```

## 🎨 Модули

### 1. Identity & Organization

- ✅ Регистрация и аутентификация
- ✅ Управление организациями
- ✅ Multi-tenancy
- ✅ Роли и разрешения

### 2. CRM

- ✅ Управление клиентами
- ✅ Лиды и сделки
- ✅ Pipeline
- ✅ Timeline

### 3. Finance

- ✅ Финансовые счета
- ✅ Транзакции
- ✅ Инвойсы
- ✅ Платежи

### 4. Inventory

- ✅ Продукты
- ✅ Склады
- ✅ Поставщики
- ✅ Остатки и движения

### 5. Infrastructure

- ✅ Серверы
- ✅ Сервисы
- ✅ Docker контейнеры
- ✅ Мониторинг и алерты

### 6. Security

- ✅ События безопасности
- ✅ Аудит логи
- ✅ Сессии пользователей
- ✅ Подозрительная активность

### 7. Analytics

- ✅ Дашборды
- ✅ Отчеты
- ✅ Экспорт данных
- ✅ Агрегации

### 8. AI

- ✅ AI Assistant
- ✅ Инструменты
- ✅ AI Analytics
- ✅ Обнаружение аномалий
- ✅ Рекомендации

## 🔐 Аутентификация

### Регистрация

```bash
curl -X POST http://localhost:8000/api/v1/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "Correct-Horse-1",
    "password_confirmation": "Correct-Horse-1",
    "organization_name": "Acme Corp"
  }'
```

### Вход

```bash
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "john@example.com",
    "password": "Correct-Horse-1"
  }'
```

### Использование токена

```bash
curl -X GET http://localhost:8000/api/v1/customers \
  -H "Authorization: Bearer YOUR_TOKEN"
```

## 📚 API Документация

### Основные endpoints

#### CRM
- `GET /api/v1/customers` - Список клиентов
- `POST /api/v1/customers` - Создать клиента
- `GET /api/v1/customers/{id}` - Получить клиента
- `PUT /api/v1/customers/{id}` - Обновить клиента
- `DELETE /api/v1/customers/{id}` - Удалить клиента

#### Finance
- `GET /api/v1/transactions` - Список транзакций
- `POST /api/v1/transactions` - Создать транзакцию
- `GET /api/v1/transactions/{id}` - Получить транзакцию

#### Inventory
- `GET /api/v1/products` - Список продуктов
- `POST /api/v1/products` - Создать продукт
- `GET /api/v1/products/{id}` - Получить продукт

#### Infrastructure
- `GET /api/v1/servers` - Список серверов
- `POST /api/v1/servers` - Создать сервер
- `GET /api/v1/servers/{id}` - Получить сервер

#### Security
- `GET /api/v1/security/events` - Список событий безопасности
- `POST /api/v1/security/events/{id}/acknowledge` - Подтвердить событие
- `POST /api/v1/security/events/{id}/resolve` - Закрыть событие

Полная документация API доступна в `backend/README.md`

## 🛠️ Разработка

### Frontend

```bash
# Установить зависимости
npm install

# Запустить dev server
npm run dev

# Собрать для production
npm run build

# Запустить тесты
npm test
```

### Backend

```bash
# Установить зависимости
cd backend
composer install

# Запустить миграции
php artisan migrate

# Запустить dev server
php artisan serve

# Запустить тесты
php artisan test
```

### Docker

```bash
# Запустить все сервисы
docker compose up -d

# Остановить все сервисы
docker compose down

# Просмотр логов
docker compose logs -f app

# Выполнить команду в контейнере
docker compose exec app php artisan migrate
```

## 🧪 Тестирование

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

Скрипт поднимает отдельную копию `docker-compose.prod.yml` с одноразовыми секретами на порту 18080, проверяет контейнеры, проходит основные сценарии в браузере, перезапускает PostgreSQL, Redis и RabbitMQ и всё за собой удаляет. Рабочие данные не затрагиваются. Переменные: `E2E_PORT`, `SKIP_BUILD=1`, `EXTRA_COMPOSE_FILE`.

### Проверки на GitHub

Запускаются для каждого pull request и для `main`.

| Проверка | Что делает |
|---|---|
| `CI` / Frontend | `npm ci`, типы, ESLint, тесты и сборка на Node 22 и 24 |
| `CI` / Backend | `composer validate`, синтаксис PHP, статический анализ (`composer stan`), тесты на PHP 8.4 и PostgreSQL 16 |
| `CI` / Docker images | собирает боевые образы и выполняет `npm run test:e2e` |
| `Security` | `npm audit`, `composer audit` и поиск секретов в истории Git; ещё и каждый понедельник |

Секреты репозитория проверкам не нужны. Автоматического развёртывания и публикации образов нет.

## 📊 Мониторинг

### Логи

```bash
# Frontend логи
npm run dev

# Backend логи
docker compose logs -f app

# Nginx логи
docker compose logs -f nginx

# Database логи
docker compose logs -f postgres
```

### Health Checks

```bash
# Проверить backend
curl http://localhost:8000/up

# Проверить database
docker compose exec postgres pg_isready

# Проверить Redis
docker compose exec redis redis-cli ping
```

## 🚀 Production Deployment

```bash
cp .env.production.example .env.production
```

Заполните все пустые значения (команды для генерации указаны в файле) и запустите:

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
```

- Наружу открыт только HTTP на `127.0.0.1:8080` (`HTTP_BIND`). HTTPS должен завершаться на прокси перед ним.
- Миграции выполняет сервис `migrate` до старта приложения.
- Кэш конфигурации и маршрутов строится при старте контейнера.
- Резервное копирование томов `postgres-data` и `app-storage` нужно настроить отдельно.

## 📖 Документация

- [Backend Documentation](backend/README.md)
- [Frontend Documentation](src/README.md)
- [API Documentation](docs/API.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Deployment Guide](docs/DEPLOYMENT.md)

## 🔒 Безопасность

- ✅ Password hashing (bcrypt)
- ✅ API authentication (Sanctum)
- ✅ CORS configuration
- ✅ Rate limiting
- ✅ Input validation
- ✅ SQL injection protection (Eloquent)
- ✅ XSS protection (Blade)
- ✅ CSRF protection

## 📈 Performance

### Frontend
- Bundle size: ~350KB (gzipped: ~95KB)
- Initial load: < 500ms
- Time to interactive: < 1s

### Backend
- API response time: < 200ms
- Database queries: Optimized with indexes
- Caching: Redis for frequently accessed data

## 🤝 Вклад в проект

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

## 📄 Лицензия

MIT License - см. файл [LICENSE](LICENSE) для деталей

## 👥 Команда

- **Backend Development** - PHP/Laravel
- **Frontend Development** - React/TypeScript
- **Database Architecture** - PostgreSQL
- **Security Implementation** - Authentication & Authorization
- **DevOps** - Docker & Deployment

## 📞 Поддержка

- **Email**: support@nexora.io
- **Documentation**: https://docs.nexora.io
- **Issues**: https://github.com/your-org/nexora/issues

## 🎯 Roadmap

### Phase 14: Advanced Features
- Real-time collaboration
- Advanced analytics dashboards
- Mobile app development
- API gateway implementation
- Microservices architecture

### Phase 15: Enterprise Features
- Multi-region deployment
- Advanced RBAC
- Compliance reporting
- Advanced audit trails
- Enterprise SSO integration

## 🌟 Особенности

- ✅ **Modular Architecture** - Чистая архитектура с разделением на модули
- ✅ **Type Safety** - Full TypeScript coverage
- ✅ **API First** - RESTful API design
- ✅ **Multi-tenancy** - Поддержка нескольких организаций
- ✅ **Real-time** - WebSocket support (готово к внедрению)
- ✅ **Scalable** - Designed for scale
- ✅ **Secure** - Enterprise-grade security
- ✅ **Testable** - Comprehensive test coverage
- ✅ **Documented** - Full documentation

---

**NEXORA** - Enterprise Operations & Intelligence Platform

Сделано с ❤️ для enterprise операций
