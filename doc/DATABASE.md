# DATABASE.md
# Структура базы данных

**Статус:** проектирование  
**Версия:** 0.1  
**Модель хранения:** гибридная  
**СУБД:** пока не зафиксирована

---

## 1. Назначение базы данных

База данных предназначена для хранения событий, прошедших проверку по `whitelist.txt`.

Основные задачи:

- хранение информации о событиях;
- поиск по государственным номерам;
- статистика по комплексам и дорогам;
- анализ массы и габаритов транспортных средств;
- анализ нагрузки на оси и группы осей;
- хранение связей с медиафайлами;
- сохранение оригинального XML для последующей обработки.

**Важно:** события с ГРЗ из `whitelist.txt` в базу данных не записываются.

Это правило распространяется на все таблицы, включая таблицы архивов и медиафайлов: для исключённых событий не создаются записи.

## 2. Общая концепция

Используется гибридная модель хранения.

### Структурированная часть

Данные, необходимые для поиска, статистики и аналитики, хранятся в реляционных таблицах.

### Исходные данные

Оригинальный XML сохраняется целиком в поле `raw_xml` основной записи события либо в отдельном файловом хранилище с указанием пути в БД.

Предпочтительный первоначальный вариант — поле `raw_xml`.

Это позволит повторно извлекать информацию без необходимости повторно получать исходный ZIP.

## 3. Предварительная схема сущностей

```mermaid
erDiagram
    EVENTS ||--o{ AXIS_MEASUREMENTS : contains
    EVENTS ||--o{ WHEELBASE_MEASUREMENTS : contains
    EVENTS ||--o{ GROUP_MEASUREMENTS : contains
    EVENTS ||--o{ EVENT_MEDIA : contains

    EVENTS {
        bigint id PK
        text raw_xml
        text xml_path
        varchar xml_hash
        varchar track_state_number
        varchar rear_state_number
        timestamp excess_fact_date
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
        bigint event_id FK
        integer group_number
    }

    EVENT_MEDIA {
        bigint id PK
        bigint event_id FK
        text media_name
        text storage_path
    }
```

Схема логическая. Она не является готовой SQL-миграцией.

## 4. Таблица `events`

Центральная таблица событий.

### 4.1. Служебные поля

| Поле | Тип | Назначение |
|---|---|---|
| `id` | BIGINT | Первичный ключ |
| `raw_xml` | TEXT | Оригинальный XML |
| `xml_path` | TEXT | Путь XML внутри ZIP |
| `xml_hash` | VARCHAR(64) | SHA-256 XML |
| `created_at` | TIMESTAMP | Время записи в БД |

### 4.2. Информация о комплексе

| Поле БД | XML-поле | Тип |
|---|---|---|
| `pvk_code` | `PvkCode` | VARCHAR |
| `platform_id` | `PlatformId` | VARCHAR |
| `equipment_name` | `EquipmentName` | TEXT |
| `equipment_serial_number` | `EquipmentSerialNumber` | VARCHAR |
| `place` | `Place` | TEXT |
| `highway_name` | `HighwayName` | TEXT |
| `highway_code` | `HighwayCode` | VARCHAR |
| `latitude` | `PvkCoordinates/Latitude` | NUMERIC |
| `longitude` | `PvkCoordinates/Longitude` | NUMERIC |
| `violation_title` | `ViolationTitle` | TEXT |
| `id_betamount` | `IDBetamount` | VARCHAR |
| `excess_fact_date` | `ExcessFactDate` | TIMESTAMP |

Названия XML-полей и их вложенность требуют сверки с оригинальной схемой XML.

### 4.3. Транспортное средство

| Поле БД | XML-поле | Тип |
|---|---|---|
| `track_state_number` | `TrackStateNumber` | VARCHAR |
| `rear_state_number` | `RearStateNumber` | VARCHAR |
| `track_category` | `TrackCategory` | VARCHAR |
| `track_type` | `TrackType` | VARCHAR |
| `track_axes` | `TrackAxes` | INTEGER |

ГРЗ хранятся как текстовые значения.

Оба номера сохраняются независимо друг от друга.

### 4.4. Общие весовые показатели

Предварительный перечень:

| Поле БД | XML-поле | Тип |
|---|---|---|
| `track_gross_weight` | `TrackGrossWeight` | NUMERIC |
| `measured_track_gross_weight` | `MeasuredTrackGrossWeight` | NUMERIC |
| `norm_gross_weight` | `NormGrossWeight` | NUMERIC |
| `weight_sign` | `WeightSign` | VARCHAR |
| `thrust_sign` | `ThrustSign` | VARCHAR |

Названия XML-полей предварительные и требуют проверки.

### 4.5. Скорость

| Поле БД | XML-поле | Тип |
|---|---|---|
| `speed` | `Speed` | NUMERIC |

Единица измерения должна быть подтверждена по XML-документации.

### 4.6. Габаритные показатели

**Длина**

| Поле БД | XML-поле | Тип |
|---|---|---|
| `length_sign` | `LengthSign` | VARCHAR |
| `track_length` | `TrackLength` | NUMERIC |
| `norm_length` | `NormLength` | NUMERIC |
| `difference_track_norm_length` | `DifferenceTrackNormLength` | NUMERIC |
| `measured_track_length` | `MeasuredTrackLength` | NUMERIC |

**Ширина**

| Поле БД | XML-поле | Тип |
|---|---|---|
| `width_sign` | `WidthSign` | VARCHAR |
| `track_width` | `TrackWidth` | NUMERIC |
| `norm_width` | `NormWidth` | NUMERIC |
| `difference_track_norm_width` | `DifferenceTrackNormWidth` | NUMERIC |
| `measured_track_width` | `MeasuredTrackWidth` | NUMERIC |

**Высота**

| Поле БД | XML-поле | Тип |
|---|---|---|
| `height_sign` | `HeightSign` | VARCHAR |
| `track_height` | `TrackWHeight` | NUMERIC |
| `norm_height` | `NormHeight` | NUMERIC |
| `difference_norm_track_height` | `DifferenceNormTrackHeight` | NUMERIC |
| `measured_track_height` | `MeasuredTrackHeight` | NUMERIC |

Все числовые поля и названия XML-элементов необходимо проверить на реальных документах.

## 5. Таблица `axis_measurements`

Хранит повторяющиеся измерения осей из `TrackBaseMeasurements/Thrust`.

| Поле БД | XML-поле | Тип |
|---|---|---|
| `id` | — | BIGINT |
| `event_id` | — | BIGINT FK |
| `axis_number` | `AxisNumber` | INTEGER |
| `group_number` | `GroupNumber` | INTEGER |
| `norm_thrust` | `NormThrust` | NUMERIC |
| `track_thrust` | `TrackThrust` | NUMERIC |
| `measured_thrust` | `MeasuredThrust` | NUMERIC |
| `difference_norm_track_thrust` | `DifferenceNormTrackThrust` | NUMERIC |
| `track_wheels` | `TrackWheels` | TEXT |
| `track_wheels_ex` | `TrackWheelsEx` | TEXT |

Каждый повторяющийся элемент `Thrust` создаёт отдельную запись.

## 6. Таблица `wheelbase_measurements`

Источник: `WheelBaseMeasurements/WheelBase`.

| Поле БД | XML-поле | Тип |
|---|---|---|
| `id` | — | BIGINT |
| `event_id` | — | BIGINT FK |
| `wheelbase_number` | `WheelBaseNumber` | INTEGER |
| `track_wheel_base` | `TrackWheelBase` | NUMERIC |
| `norm_wheel_base` | `NormWheelBase` | NUMERIC |
| `measured_wheel_base` | `MeasuredWheelBase` | NUMERIC |

Каждый элемент `WheelBase` создаёт отдельную запись.

## 7. Таблица `group_measurements`

Источник: `GroupMeasurements`.

| Поле БД | XML-поле | Тип |
|---|---|---|
| `id` | — | BIGINT |
| `event_id` | — | BIGINT FK |
| `group_number` | `GroupNumber` | INTEGER |
| `group_wheels_ex` | `GroupWheelsEx` | TEXT |
| `group_axis_num` | `GroupAxisNum` | INTEGER |
| `group_axis_intervals` | `GroupAxisIntervals` | TEXT |
| `load_group_fact` | `LoadGroupFact` | NUMERIC |
| `measured_load_group_fact` | `MeasuredLoadGroupFact` | NUMERIC |
| `load_group_norm` | `LoadGroupNorm` | NUMERIC |

Каждая группа осей создаёт отдельную запись.

## 8. Таблица `event_media`

Хранит сведения о медиафайлах события.

| Поле | Тип | Назначение |
|---|---|---|
| `id` | BIGINT | Первичный ключ |
| `event_id` | BIGINT FK | Связь с событием |
| `media_name` | TEXT | Имя медиафайла |
| `media_extension` | VARCHAR | Расширение |
| `media_type` | VARCHAR | Тип медиа |
| `archive_path` | TEXT | Путь внутри ZIP |
| `storage_path` | TEXT | Путь в файловом хранилище |
| `file_size` | BIGINT | Размер |
| `file_hash` | VARCHAR(64) | SHA-256 |

Медиафайлы физически хранятся в файловой системе, а в БД — их метаданные и расположение.

## 9. Правила хранения данных

1. Все отсутствующие XML-значения хранятся как SQL `NULL`.
2. Ноль является числовым значением и не заменяет отсутствие данных.
3. ГРЗ хранятся как VARCHAR.
4. Измерения хранятся как NUMERIC с точностью, определённой после изучения XML.
5. Даты хранятся в типе TIMESTAMP с учётом установленного часового пояса.
6. Оригинальный XML сохраняется без изменения.
7. Повторяющиеся XML-элементы сохраняются отдельными строками.
8. Все дочерние записи связываются с событием через `event_id`.
9. Для событий из whitelist записи в БД не создаются.
10. Для исключённых событий не создаются записи в дочерних таблицах.

## 10. Индексы — предварительные рекомендации

Предусмотреть индексы по следующим полям:

- `events.excess_fact_date`;
- `events.track_state_number`;
- `events.rear_state_number`;
- `events.pvk_code`;
- `events.highway_code`;
- `events.xml_hash`;
- внешние ключи `event_id` дочерних таблиц.

Окончательный набор индексов определяется после оценки объёма данных и сценариев запросов.

## 11. Что требует подтверждения

- Точные XML-пути для всех полей.
- Полный перечень элементов `TrackBaseMeasurements`.
- Точные названия полей общей массы.
- Единицы измерения всех числовых показателей.
- Точность числовых значений.
- Формат и часовой пояс дат.
- Полная структура `ExcessFactMedia`.
- СУБД и окончательные SQL-типы.

До проверки XML-примеров эта схема считается предварительной.