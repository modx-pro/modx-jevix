Jevix
=====

Сниппет для MODX Revolution 2.x, который приводит HTML к белому списку разрешённых тегов и атрибутов: вырезает XSS (script, обработчики событий, `javascript:`-ссылки), ставит типографику, заменяет новые строки на `<br>`, автолинкает URL и конвертирует ссылки на YouTube внутри `<video>…</video>` в iframe.

Ядро фильтра — библиотека [modx-pro/jevix](https://github.com/modx-pro/jevix) (поддерживаемый форк исходного `agelxnash/jevix`, чей репозиторий недоступен). В пакет extras ядро уже включено — composer на сайте не нужен.

Требования: MODX Revolution 2.8+, PHP 7.4+ (протестировано на 7.4–8.5), расширение `mbstring`.

Установка
---------

- из [modstore.pro](https://modstore.pro) поиском «Jevix»;
- или загрузить `.transport.zip` из [релизов на GitHub](https://github.com/modx-pro/modx-jevix/releases) через установщик пакетов MODX.

Использование
-------------

Обычный вызов сниппета:

```
[[Jevix? &input=`[[*content]]`]]
```

Как output filter для поля/TV:

```
[[+content:jevix]]
[[+content:jevix=`{"cfgAllowTags":"p,a,b,br","escapeTags":true}`]]
```

Параметры `options` (JSON) намеренно переопределяют свойства сниппета — это доверенная конфигурация автора шаблона. Опция `escapeTags` дополнительно экранирует скобки MODX/Fenom в выводе, чтобы они не исполнялись на странице.

Настройка
---------

Все параметры — свойства сниппета в менеджере MODX (список и значения по умолчанию см. в `_build/properties/properties.jevix.php`): разрешённые теги и атрибуты, автозамены, типографика, обязательные атрибуты и т.д. Значения текстовых полей, являющиеся JSON, должны быть валидным JSON — ошибки конфигурации пишутся в лог MODX.

Разработка
----------

```
cd core/components/jevix
composer install
composer test
```

Сборка transport-пакета — `_build/build.transport.php` (нужен checkout MODX, путь задаётся через `MODX_BASE_PATH`). Релизы собираются GitHub Actions по тегу вида `v1.4.0-pl` (версия в теге должна совпадать с `PKG_VERSION` в `_build/build.config.php`).

История и авторы
-----------------

Исходный Jevix: Игорь Аскаров (основатель проекта, perl-версия), Андрей Хитров (доработки perl-версии), Денис Егоров (ur001, php-версия). С 2019 года ядро жило в пакете `agelxnash/jevix`, который больше недоступен; с версии 1.3.3 ядро поддерживается как `modx-pro/jevix` (MIT), обёртка для MODX — в этом репозитории (GPL v2, см. `core/components/jevix/docs/license.txt`).

Changelog находится в корне репозитория ([`CHANGELOG.md`](CHANGELOG.md)) и вкладывается в пакет как `docs/changelog.txt`.

Багрепорты и предложения: [GitHub Issues](https://github.com/modx-pro/modx-jevix/issues).
