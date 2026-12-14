# Колледж.Банк — MVP веб-сервиса (публикации и заявки студентов)

Сервис обмена навыками и помощью между студентами колледжа.
Стек: PHP 8.1+ (встроенный сервер), SQLite (PDO), HTML + CSS. **JavaScript не используется.**

## Запуск

1. Убедитесь, что в `php.ini` включено расширение `pdo_sqlite`
   (строка `extension=pdo_sqlite` без `;` в начале). Проверка: `php -m` — в списке должен быть `pdo_sqlite`.
2. В корне проекта выполните:

   ```
   php -S localhost:8000 -t public
   ```

3. Откройте http://localhost:8000 — главная, /offers — каталог предложений с поиском, фильтрами и сортировкой, /register — регистрация, /login — вход, /profile — кабинет.

База `data/app.sqlite` и все таблицы создаются автоматически при первом запросе (`database/schema.sql`).

## Проверка

- Автотесты: `php tests/run_tests.php`
- HTTP-тесты входа, профиля и CRUD предложений: `php tests/http_tests.php`
- Содержимое таблицы users (хеши паролей): `php tools/show_users.php`
- Начать с чистой базой: удалить файл `data/app.sqlite`.

## Структура

```
public/index.php        точка входа, маршруты, обработчики
public/css/style.css    стили
src/bootstrap.php       подключение модулей
src/db.php              подключение к SQLite (PDO), создание схемы
src/users.php           запросы к таблице users (подготовленные)
src/registration.php    нормализация, валидация, регистрация
src/profile.php         проверка данных профиля
src/offers.php          валидация и запросы CRUD предложений помощи
src/requests.php        заявки: создание, списки, смена статусов и проверка прав
src/auth.php            вход, сессия, выход, защита страниц, ограничение попыток
src/helpers.php         e(), render(), redirect(), CSRF, flash
views/                  шаблоны страниц
database/schema.sql     схема БД: users, categories, offers, requests
tests/run_tests.php     автотесты регистрации и входа
tests/http_tests.php    HTTP-проверки сессии, профиля и публикаций
tools/show_users.php    вывод таблицы users
```

## Маршруты

| Метод | Адрес              | Назначение                     |
|-------|--------------------|--------------------------------|
| GET   | /                  | Главная, список категорий      |
| GET   | /register          | Форма регистрации              |
| POST  | /register          | Обработка формы                |
| GET   | /login             | Форма входа                    |
| POST  | /login             | Проверка email и пароля        |
| POST  | /logout            | Выход из аккаунта              |
| GET   | /profile           | Личный кабинет (нужен вход)    |
| GET   | /profile/edit      | Форма редактирования профиля   |
| POST  | /profile/edit      | Сохранение (name, bio, skills) |
| GET   | /offers            | Каталог: поиск, фильтры по типу/предмету, сортировка по дате/заголовку |
| GET   | /offers/new        | Форма создания (нужен вход) |
| POST  | /offers/create     | Создание публикации (нужен вход и CSRF) |
| GET   | /offers/{id}       | Карточка предложения |
| GET   | /offers/mine       | Свои предложения, включая скрытые (нужен вход) |
| GET   | /offers/{id}/edit  | Форма редактирования своей публикации |
| POST  | /offers/{id}/edit  | Сохранение изменений (нужен вход и CSRF) |
| GET   | /offers/{id}/delete| Подтверждение удаления своей публикации |
| POST  | /offers/{id}/delete| Удаление своей публикации (нужен вход и CSRF) |
| GET   | /requests          | Входящие и исходящие заявки (нужен вход) |
| POST  | /offers/{id}/requests | Отправить заявку на чужую публикацию (нужен вход и CSRF) |
| POST  | /requests/{id}/accept | Принять входящую заявку (только автор публикации) |
| POST  | /requests/{id}/reject | Отклонить входящую заявку (только автор публикации) |
| POST  | /requests/{id}/cancel | Отменить свою исходящую заявку |

- Заявка проходит статусы `pending` → `accepted` / `rejected` или `pending` → `cancelled`. Старые записи `requests` автоматически переносятся при запуске.
- HTTP-тесты запускают отдельный сервер на порту 8099 и проверяют авторизацию, CSRF, валидацию, XSS, права владельца, каталог и переходы статусов заявок.
