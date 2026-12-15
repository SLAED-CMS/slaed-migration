# Нагрузочный тест TYPO3 и October CMS с RainLab Blog

Тест запускается из корня репозитория в отдельной рабочей копии. В дистрибутив он не входит.

- TYPO3 13.4.42 установлен через штатную команду `setup`. В его БД загружаются 51 000 страниц с блоками, 5 000 активных пользователей и 10 000 ссылок на изображения через FAL. Ещё три страницы, два блока и три пользователя должны быть скрыты. Маршруты и фронтенд сайта не проверяются.
- Для October использованы три исходные миграции создания таблиц RainLab Blog 2.0.2 через Illuminate Database 12.0.0. Добавляются 500 категорий, 50 000 опубликованных записей и три исключения (черновик, пустая дата, будущая дата). В 10 000 записей включены изображения. Установку лицензированного ядра October, его запуск и работу панели этот тест не проверяет. Два файла для определения CMS созданы специально для стенда.

## Подготовка

Требуются PHP CLI 8.4 с PDO MySQL, mysqli, cURL, GD, Zip, расширениями для TYPO3, Composer, локальная MariaDB, свободные порты 18916–18917 и около 20 ГиБ. Директория `benchmark/runtime` должна быть закрыта для веб-доступа. Файловая система должна поддерживать жёсткие ссылки.

1. В переменной окружения `SLAED_DB_CONFIG` укажите локальный PHP-файл, возвращающий массив с ключом `db` и вложенными `host`, `uname`, `pass`. Учётная запись для подготовки и очистки должна иметь права на создание и удаление баз, пользователей и выдачу привилегий. Каждый источник получит собственную временную БД и учётную запись с префиксом `bto`.
2. В `benchmark/runtime/to` распакуйте официальный ZIP TYPO3 13.4.42 с каталогом `typo3_src-13.4.42`. SHA-256 использованного ZIP равен `a16e10341b491b62084dab304e0ebd04c5c4889e4992c62080c43bd3ee9bbfea`.
3. Поместите исходники [RainLab Blog](https://github.com/rainlab/blog-plugin) в `benchmark/runtime/to/blog-plugin` либо укажите путь через `RAINLAB_BLOG`. Контрольные суммы трёх миграций зафиксированы в `rainlab.php`. В отдельном пустом каталоге `benchmark/runtime/to/lib` выполните `composer require illuminate/database:12.0.0 --no-plugins --no-scripts -n`.
4. Подготовьте общую медиатеку один раз. В пустом каталоге данных достаточно запуска из корня проекта `php benchmark/generators/media.php`. Если уже готовы 10 000 JPEG и их манифесты, пропустите генерацию. Скрипт `link.php` подключит к двум источникам одни и те же файлы под разными путями.

## Запуск

Выполните по порядку. Сценарии предполагают свежие базы. После ошибки устраните причину перед следующим шагом.

```text
php benchmark/generators/to/db.php typo3 init
php benchmark/generators/to/db.php typo3 install
php benchmark/generators/to/db.php october init
php benchmark/generators/to/rainlab.php october migrate
php benchmark/generators/to/seed.php typo3 seed
php benchmark/generators/to/seed.php october seed
php benchmark/generators/to/link.php
php benchmark/generators/to/seed.php typo3 files
php benchmark/generators/to/bench-query.php
php benchmark/generators/to/export.php typo3 export
php benchmark/generators/to/export.php october export
php benchmark/generators/to/verify.php typo3 verify
php benchmark/generators/to/verify.php october verify
```

Экспорты двух источников можно запустить параллельно, как при контрольном прогоне. Каждый процесс поднимает локальный сервер PHP с лимитами 128 МБ и 30 секунд на запрос. Сервер обслуживает только `/migrate.php`. Клиент проверяет ответ 403, создаёт файл подтверждения, получает токен и последовательно передаёт подписанный курсор. Время в отчёте охватывает запросы POST и запись файла. Пиковое потребление фиксируется на сервере через `memory_get_peak_usage(true)`.

Проверка читает файл потоково, сравнивает контрольную цепочку, идентификаторы, связи, UTF-8, отсутствие скрытых записей и SHA-256 каждого JPEG с исходным манифестом. Готовые пакеты появляются в `benchmark/runtime/packages` после проверки. Отчёты сохраняются в `benchmark/reports/to-*.json`. Отдельный сценарий `bench-query.php` проверяет выбор корневой страницы, скрытые разделы, разорванные и циклические связи в транзакции с откатом.

## Очистка после проверки

```text
php benchmark/generators/to/db.php typo3 drop
php benchmark/generators/to/db.php october drop
php benchmark/generators/to/link.php unlink
```

Команды удаляют временные базы, их учётные записи, созданные конфигурации с паролями и ссылки на медиа. Общая медиатека и готовые пакеты сохраняются.
