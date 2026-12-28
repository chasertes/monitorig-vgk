# DATABASE.md
# Структура базы данных

**Статус:** начальная SQL-схема создана; запись событий приложением не реализована  
**Версия документа:** 1.0  
**Дата актуализации:** 2026-12-28  
**СУБД:** PostgreSQL 16  
**Источник фактической схемы:** `app/database/migrations/001_initial_schema.sql`

> Документ описывает структуру, реально созданную SQL-миграцией. Наличие таблиц не означает, что ZIP/XML обработчик уже записывает в них данные.

## 1. Назначение и границы

База предназначена для хранения событий ВГК, допущенных бизнес-фильтром whitelist, и их измерений.

Согласованные правила:
- события, совпавшие с whitelist, не записываются в БД;
- для исключённых событий не создаются дочерние записи;
- оригинальный XML допущенного события сохраняется в `events.raw_xml`;
- медиафайлы и их метаданные отдельно в БД не сохраняются.

В текущем коде реализованы подключение к PostgreSQL и применение миграций. Код импорта событий и заполнения таблиц отсутствует.

## 2. Состав фактической схемы

Миграция `001_initial_schema.sql` создаёт четыре таблицы:

| Таблица | Назначение | Связь |
|---|---|---|
| `events` | Основные сведения о событии и оригинальный XML | Родительская |
| `axis_measurements` | Повторяющиеся измерения осей `Thrust` | `event_id → events.id` |
| `wheelbase_measurements` | Повторяющиеся измерения `WheelBase` | `event_id → events.id` |
| `group_measurements` | Измерения группы осей | `event_id → events.id`, максимум одна строка на событие |

Миграционный runner дополнительно создаёт `schema_migrations`, если таблица отсутствует. Она не входит в SQL-файл `001_initial_schema.sql`.

```mermaid
erDiagram
    EVENTS ||--o{ AXIS_MEASUREMENTS : has
    EVENTS ||--o{ WHEELBASE_MEASUREMENTS : has
    EVENTS ||--o| GROUP_MEASUREMENTS : has
    EVENTS {
        bigint id PK
        text raw_xml
        text xml_path
        varchar xml_hash
        text track_state_number
        text rear_state_number
        timestamptz excess_fact_date
    }
    AXIS_MEASUREMENTS {
        bigint id PK
        bigint event_id FK
        integer axis_number
        integer group_number
    }
    WHEELBASE_MEASUREMENTS {
        bigint id PK
        bigint event_id FK
        integer wheelbase_number
    }
    GROUP_MEASUREMENTS {
        bigint id PK
        bigint event_id FK_UQ
        integer group_number
    }
```

## 3. Таблица `events`

Одна строка предназначена для одного допущенного события.

### 3.1. Идентификаторы и XML

| Поле | SQL-тип | Назначение |
|---|---|---|
| `id` | BIGINT IDENTITY, PK | Идентификатор |
| `raw_xml` | TEXT NOT NULL | Исходное содержимое XML |
| `xml_path` | TEXT | Имя/путь XML внутри ZIP, если будет заполнен обработчиком |
| `xml_hash` | VARCHAR(64) | Поле для SHA-256 XML, если будет заполнено обработчиком |
| `created_at` | TIMESTAMPTZ NOT NULL | Время создания, default `CURRENT_TIMESTAMP` |

`xml_path` не является путём к постоянно хранящемуся файлу. Индекс `xml_hash` не уникальный; схема не запрещает повторную запись одного XML.

### 3.2. Пункт контроля и оборудование

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `pvk_code` | TEXT | `PvkCode` |
| `platform_id` | TEXT | `PlatformId` |
| `equipment_name` | TEXT | `EquipmentName` |
| `equipment_serial_number` | TEXT | `EquipmentSerialNumber` |
| `place` | TEXT | `Place` |
| `highway_name` | TEXT | `HighwayName` |
| `highway_code` | TEXT | `HighwayCode` |
| `latitude` | NUMERIC | `PvkCoordinates/Latitude` |
| `longitude` | NUMERIC | `PvkCoordinates/Longitude` |

### 3.3. Документы и сведения о нарушении

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `certificate_statement_such_measurement_number` | TEXT | `CertificateStatementSuchMeasurementNumber` |
| `certificate_statement_such_measurement_date` | TEXT | `CertificateStatementSuchMeasurementDate` |
| `certificate_statement_such_measurement_registration_number` | TEXT | `CertificateStatementSuchMeasurementRegistrationNumber` |
| `checking_doc_number` | TEXT | `CheckingDocNumber` |
| `checking_certificate_date` | TEXT | `CheckingCertificateDate` |
| `checking_valid` | TEXT | `CheckingValid` |
| `violation_title` | TEXT | `ViolationTitle` |
| `id_betamount` | TEXT | `IDBetamount` |
| `excess_fact_date` | TIMESTAMPTZ | `ExcessFactDate` |

Три даты документов имеют тип TEXT в текущей миграции. Дата события `ExcessFactDate` имеет тип TIMESTAMPTZ.

### 3.4. Транспортное средство

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `track_state_number` | TEXT | `TrackStateNumber` |
| `rear_state_number` | TEXT | `RearStateNumber` |
| `track_category` | TEXT | `TrackCategory` |
| `track_type` | TEXT | `TrackType` |
| `track_axes` | INTEGER | `TrackAxes` |

Оба ГРЗ хранятся отдельно как текст.

### 3.5. Общая масса и признаки

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `track_gross_weight` | NUMERIC | `TrackGrossWeight` |
| `measured_track_gross_weight` | NUMERIC | `MeasuredTrackGrossWeight` |
| `norm_gross_weight` | NUMERIC | `NormGrossWeight` |
| `weight_sign` | BOOLEAN | `WeightSign` |
| `thrust_sign` | BOOLEAN | `ThrustSign` |

### 3.6. Скорость

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `speed` | NUMERIC | `Speed` |

### 3.7. Габариты

| Показатель | Поля SQL | XML-элементы |
|---|---|---|
| Длина | `length_sign BOOLEAN`, `track_length NUMERIC`, `norm_length NUMERIC`, `difference_track_norm_length NUMERIC`, `measured_track_length NUMERIC` | `LengthSign`, `TrackLength`, `NormLength`, `DifferenceTrackNormLength`, `MeasuredTrackLength` |
| Ширина | `width_sign BOOLEAN`, `track_width NUMERIC`, `norm_width NUMERIC`, `difference_track_norm_width NUMERIC`, `measured_track_width NUMERIC` | `WidthSign`, `TrackWidth`, `NormWidth`, `DifferenceTrackNormWidth`, `MeasuredTrackWidth` |
| Высота | `height_sign BOOLEAN`, `track_height NUMERIC`, `norm_height NUMERIC`, `difference_track_norm_height NUMERIC`, `measured_track_height NUMERIC` | `HeightSign`, `TrackWHeight`, `NormHeight`, `DifferenceTrackNormHeight`, `MeasuredTrackHeight` |

Имя XML-элемента `TrackWHeight` сохранено без исправления; в БД ему соответствует `track_height`.

## 4. Таблица `axis_measurements`

Одна строка соответствует одному XML-элементу `TrackBaseMeasurements/Thrust`.

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `id` | BIGINT IDENTITY, PK | — |
| `event_id` | BIGINT NOT NULL, FK | — |
| `axis_number` | INTEGER | `AxisNumber` |
| `group_number` | INTEGER | `GroupNumber` |
| `norm_thrust` | NUMERIC | `NormThrust` |
| `track_thrust` | NUMERIC | `TrackThrust` |
| `measured_thrust` | NUMERIC | `MeasuredThrust` |
| `difference_norm_track_thrust` | NUMERIC | `DifferenceNormTrackThrust` |
| `track_wheels` | TEXT | `TrackWheels` |
| `track_wheels_ex` | TEXT | `TrackWheelsEx` |

Внешний ключ ссылается на `events(id)` с `ON DELETE CASCADE`. Для `event_id` создан индекс.

## 5. Таблица `wheelbase_measurements`

Одна строка соответствует одному XML-элементу `WheelBaseMeasurements/WheelBase`.

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `id` | BIGINT IDENTITY, PK | — |
| `event_id` | BIGINT NOT NULL, FK | — |
| `wheelbase_number` | INTEGER | `WheelBaseNumber` |
| `track_wheel_base` | NUMERIC | `TrackWheelBase` |
| `norm_wheel_base` | TEXT | `NormWheelBase` |
| `measured_wheel_base` | NUMERIC | `MeasuredWheelBase` |

`NormWheelBase` имеет тип TEXT, поскольку в примере встречается диапазон `130-180`. Внешний ключ использует `ON DELETE CASCADE`; для `event_id` создан индекс.

## 6. Таблица `group_measurements`

Текущая миграция допускает не более одной записи этой таблицы на одно событие: `event_id` имеет ограничение UNIQUE.

| Поле | SQL-тип | XML-элемент |
|---|---|---|
| `id` | BIGINT IDENTITY, PK | — |
| `event_id` | BIGINT NOT NULL, FK UNIQUE | — |
| `group_number` | INTEGER | `GroupNumber` |
| `group_wheels_ex` | TEXT | `GroupWheelsEx` |
| `group_axis_num` | INTEGER | `GroupAxisNum` |
| `group_axis_intervals` | TEXT | `GroupAxisIntervals` |
| `load_group_fact` | NUMERIC | `LoadGroupFact` |
| `measured_load_group_fact` | NUMERIC | `MeasuredLoadGroupFact` |
| `load_group_norm` | NUMERIC | `LoadGroupNorm` |

Внешний ключ использует `ON DELETE CASCADE`. В единственном XML-примере присутствует один блок `GroupMeasurements`, но это не доказывает, что формат никогда не допускает несколько блоков. Ограничение UNIQUE — текущее решение схемы, которое следует пересмотреть при появлении иных подтверждённых примеров.

## 7. Индексы и ограничения

Миграция создаёт индексы:
- `idx_events_excess_fact_date`;
- `idx_events_track_state_number`;
- `idx_events_rear_state_number`;
- `idx_events_pvk_code`;
- `idx_events_highway_code`;
- `idx_events_xml_hash`;
- `idx_axis_measurements_event_id`;
- `idx_wheelbase_measurements_event_id`;
- `idx_group_measurements_event_id`.

Индексы `xml_hash` и ГРЗ не уникальные. Дочерние таблицы имеют внешние ключи с каскадным удалением. Дополнительные CHECK-ограничения, уникальность хеша и ограничения диапазонов миграцией не заданы.

## 8. Служебная таблица `schema_migrations`

Создаётся миграционным runner при первом запуске:

| Поле | Тип | Назначение |
|---|---|---|
| `version` | VARCHAR(100), PK | Версия миграции (имя без расширения) |
| `description` | TEXT NOT NULL | Описание миграции |
| `applied_at` | TIMESTAMPTZ NOT NULL | Время применения |

Runner сортирует SQL-файлы по имени. Имя должно соответствовать `NNN_name.sql`. Каждая миграция выполняется в отдельной транзакции. Перед выполнением используется session-level advisory lock `(742891, 1)`. Проверка выполненных миграций ведётся по версии; checksum уже применённых файлов не проверяется.

## 9. Подключение и запуск миграций

Фабрика соединений: `app/config/database.php`. Обязательные переменные окружения: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.

Проверка подключения:

```bash
docker compose exec app php /var/www/html/bin/db-check.php
```

Запуск миграций:

```bash
docker compose exec app php /var/www/html/bin/migrate.php
```

Это ручные CLI-команды. Автоматическое применение миграций при старте контейнера в текущем `docker-compose.yml` не настроено.

## 10. Что ещё не реализовано

- PHP-код вставки записи в `events`;
- разбор XML в поля БД;
- транзакционная запись дочерних измерений;
- проверка whitelist до вставки;
- дедупликация событий;
- уникальный ключ для защиты от повторной записи;
- чтение и отображение событий;
- хранение состояния ZIP-процесса;
- отдельное файловое или медиа-хранилище.

## 11. Правила преобразования данных

1. Отсутствующее/пустое значение XML должно отличаться от числового нуля.
2. ГРЗ и потенциально нечисловые идентификаторы хранятся как текст.
3. `NormWheelBase` хранится как TEXT из-за возможного диапазона.
4. Оригинальный XML допущенного события сохраняется в `raw_xml`.
5. Даты документов пока хранятся как TEXT; `ExcessFactDate` — TIMESTAMPTZ.
6. Все дочерние записи связываются через `event_id`.
7. Исключённые по whitelist события не должны создавать записи ни в одной таблице.
8. Медиафайлы и их метаданные не добавляются в текущую схему.

## 12. Открытые вопросы схемы

- Нужен ли уникальный индекс для `xml_hash` или иной ключ идемпотентности?
- Должна ли `group_measurements` поддерживать несколько записей на событие?
- Какие точность и единицы измерения следует зафиксировать для NUMERIC?
- Нужно ли хранить исходные строки дат документов отдельно от нормализованных дат?
- Какие дополнительные ограничения и индексы оправданы реальными запросами?
- Как связать состояние обработки ZIP с записью события, не создавая записей для исключённых событий?

Изменения схемы следует оформлять новыми миграциями; уже применённую миграцию не следует редактировать на работающей базе.
