# DATABASE.md
# Структура базы данных

**Статус:** проектирование  
**Версия:** 0.2  
**Модель хранения:** гибридная  
**СУБД:** пока не зафиксирована

---

## 1. Назначение базы данных

База данных предназначена для хранения событий, прошедших проверку по `whitelist.txt`.

Основные задачи:

- хранение информации о событиях;
- поиск по государственным регистрационным номерам;
- статистика по комплексам и дорогам;
- анализ массы и габаритов транспортных средств;
- анализ нагрузки на оси и группы осей;
- сохранение оригинального XML для последующей обработки.

**Важно:** события с ГРЗ из `whitelist.txt` в базу данных не записываются.

Это правило распространяется на все таблицы: для исключённых событий не создаются записи.

В рамках текущей задачи отдельное хранение медиафайлов и их метаданных в БД не предусматривается.

## 2. Общая концепция

Используется гибридная модель хранения.

### 2.1. Структурированная часть

Данные, необходимые для поиска, статистики и аналитики, хранятся в реляционных таблицах.

Основные сведения о событии размещаются в таблице `events`.

Повторяющиеся измерения могут храниться в дочерних таблицах, связанных с событием через `event_id`.

### 2.2. Исходные данные

Оригинальный XML сохраняется целиком в поле `raw_xml` основной записи события.

Предпочтительный первоначальный вариант — хранение XML непосредственно в БД.

Это позволит повторно извлекать информацию без необходимости повторно получать исходный ZIP.

Исходный ZIP не является обязательным объектом постоянного хранения в БД.

### 2.3. Медиафайлы

Входной ZIP может содержать изображения, видео и другие материалы фиксации события.

Однако в рамках текущей задачи:

- медиафайлы не извлекаются для отдельного хранения;
- отдельное файловое хранилище не создаётся;
- таблица `event_media` не создаётся;
- метаданные медиафайлов в БД не сохраняются.

Упоминания `ExcessFactMedia` в `XML-STRUCTURE.MD` описывают структуру входного XML и не являются требованием к хранению файлов.

## 3. Предварительная схема сущностей

```mermaid
erDiagram
    EVENTS ||--o{ AXIS_MEASUREMENTS : contains
    EVENTS ||--o{ WHEELBASE_MEASUREMENTS : contains
    EVENTS ||--o{ GROUP_MEASUREMENTS : contains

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
```

Схема логическая. Она не является готовой SQL-миграцией.

Наличие таблицы `group_measurements` и её окончательная структура требуют подтверждения фактической кратности `GroupMeasurements` в XML.

## 4. Таблица `events`

Центральная таблица событий.

### 4.1. Служебные поля

| Поле | Тип | Назначение |
|---|---|---|
| `id` | BIGINT | Первичный ключ |
| `raw_xml` | TEXT | Оригинальный XML без изменения содержимого |
| `xml_path` | TEXT | Путь XML внутри ZIP |
| `xml_hash` | VARCHAR(64) | SHA-256 XML |
| `created_at` | TIMESTAMP | Время записи в БД |

Назначение `xml_path` — сохранить путь XML внутри исходного архива для идентификации исходного элемента. После обработки исходный ZIP удаляется, поэтому этот путь сам по себе не является путём к постоянно хранящемуся файлу.

### 4.2. Информация о комплексе и событии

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
| `certificate_statement_such_measurement_number` | `CertificateStatementSuchMeasurementNumber` | TEXT |
| `certificate_statement_such_measurement_date` | `CertificateStatementSuchMeasurementDate` | TEXT |
| `certificate_statement_such_measurement_registration_number` | `CertificateStatementSuchMeasurementRegistrationNumber` | TEXT |
| `checking_doc_number` | `CheckingDocNumber` | TEXT |
| `checking_certificate_date` | `CheckingCertificateDate` | TEXT |
| `checking_valid` | `CheckingValid` | TEXT |
| `violation_title` | `ViolationTitle` | TEXT |
| `id_betamount` | `IDBetamount` | VARCHAR |
| `excess_fact_date` | `ExcessFactDate` | TIMESTAMP |

Поля дат документов пока указаны как `TEXT`, поскольку точный формат и семантика отдельных значений требуют дополнительной проверки. После изучения реальных XML и согласования правил преобразования типы могут быть уточнены.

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
| `weight_sign` | `WeightSign` | BOOLEAN |
| `thrust_sign` | `ThrustSign` | BOOLEAN |

Названия XML-полей предварительные и требуют проверки по реальным документам.

### 4.5. Скорость

| Поле БД | XML-поле | Тип |
|---|---|---|
| `speed` | `Speed` | NUMERIC |

Единица измерения должна быть подтверждена по XML-документации.

### 4.6. Габаритные показатели

**Длина**

| Поле БД | XML-поле | Тип |
|---|---|---|
| `length_sign` | `LengthSign` | BOOLEAN |
| `track_length` | `TrackLength` | NUMERIC |
| `norm_length` | `NormLength` | NUMERIC |
| `difference_track_norm_length` | `DifferenceTrackNormLength` | NUMERIC |
| `measured_track_length` | `MeasuredTrackLength` | NUMERIC |

**Ширина**

| Поле БД | XML-поле | Тип |
|---|---|---|
| `width_sign` | `WidthSign` | BOOLEAN |
| `track_width` | `TrackWidth` | NUMERIC |
| `norm_width` | `NormWidth` | NUMERIC |
| `difference_track_norm_width` | `DifferenceTrackNormWidth` | NUMERIC |
| `measured_track_width` | `MeasuredTrackWidth` | NUMERIC |

**Высота**

| Поле БД | XML-поле | Тип |
|---|---|---|
| `height_sign` | `HeightSign` | BOOLEAN |
| `track_height` | `TrackWHeight` | NUMERIC |
| `norm_height` | `NormHeight` | NUMERIC |
| `difference_track_norm_height` | `DifferenceTrackNormHeight` | NUMERIC |
| `measured_track_height` | `MeasuredTrackHeight` | NUMERIC |

`TrackWHeight` сохранено именно под таким именем, поскольку оно указано в описании исходного XML. Не следует самостоятельно исправлять название XML-элемента.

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
| `norm_wheel_base` | `NormWheelBase` | TEXT |
| `measured_wheel_base` | `MeasuredWheelBase` | NUMERIC |

Каждый элемент `WheelBase` создаёт отдельную запись.

**Важно:** `NormWheelBase` может содержать не одно числовое значение, а диапазон, например `130-180`. Поэтому на текущем этапе исходное значение сохраняется как `TEXT`.

Правила разбора диапазонов и возможного выделения числовых границ пока не определены.

## 7. Таблица `group_measurements`

Предварительный источник: `GroupMeasurements`.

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

Предполагается, что данные группы осей могут быть представлены отдельной записью, связанной с событием.

**Открытый вопрос:** в текущем описании XML `GroupMeasurements` представлен единичным блоком, а не явно повторяющимся элементом. Необходимо проверить фактическую кратность на дополнительных XML. До подтверждения схема этой таблицы считается предварительной.

## 8. Правила хранения данных

1. Все отсутствующие XML-значения хранятся как SQL `NULL`.
2. Ноль является числовым значением и не заменяет отсутствие данных.
3. ГРЗ хранятся как VARCHAR.
4. Измерения хранятся как NUMERIC с точностью, определённой после изучения XML.
5. Даты хранятся в подходящих типах после подтверждения формата, часового пояса и правил преобразования.
6. Оригинальный XML допущенного события сохраняется без изменения.
7. Повторяющиеся XML-элементы сохраняются отдельными строками, если их повторяемость подтверждена.
8. Все дочерние записи связываются с событием через `event_id`.
9. Для событий из whitelist записи в БД не создаются.
10. Для исключённых событий не создаются записи в дочерних таблицах.
11. Медиафайлы и их метаданные в рамках текущей задачи в БД не сохраняются.

## 9. Индексы — предварительные рекомендации

Предусмотреть индексы по следующим полям:

- `events.excess_fact_date`;
- `events.track_state_number`;
- `events.rear_state_number`;
- `events.pvk_code`;
- `events.highway_code`;
- `events.xml_hash`;
- внешние ключи `event_id` дочерних таблиц.

Окончательный набор индексов определяется после выбора СУБД, оценки объёма данных и сценариев запросов.

## 10. Что требует подтверждения

- Точные XML-пути для всех полей.
- Полный перечень элементов `TrackBaseMeasurements`.
- Точные названия полей общей массы.
- Единицы измерения всех числовых показателей.
- Точность числовых значений.
- Формат и часовой пояс дат.
- Семантика полей `CertificateStatementSuchMeasurementDate`, `CheckingCertificateDate` и `CheckingValid`.
- СУБД и окончательные SQL-типы.
- Фактическая кратность `GroupMeasurements`.
- Способ интерпретации и хранения `NormWheelBase`.

До проверки дополнительных XML-примеров эта схема считается предварительной.