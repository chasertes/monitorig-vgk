# XML-STRUCTURE.MD
# Структура XML-файла события ВГК

**Статус:** описание по фактическому примеру из репозитория; спецификация поставщика не приложена  
**Версия документа:** 1.0  
**Дата актуализации:** 2026-12-28  
**Пример:** `examples/20261216_140315_23500005_77730/20261216_140315_23500005_77730.xml`

> Описание основано на XML-примере, включённом в репозиторий. Наблюдаемая кратность элементов в одном примере не доказывает все ограничения формата. Семантика отдельных полей и единицы измерения требуют подтверждения документацией источника или дополнительными примерами.

## 1. Общая характеристика

XML содержит одну запись о событии, зафиксированном пунктом весогабаритного контроля.

| Характеристика | Значение |
|---|---|
| Корневой элемент | `Record` |
| Namespace | `urn:smtp-violation` |
| Кодировка в примере | UTF-8 |
| Событий в XML | Одно |
| Основные разделы | RecordInfo, VehicleInfo, измерения, Speed, ExcessFactMedia |

Корневой элемент объявляет default namespace:

```xml
<Record xmlns="urn:smtp-violation">
```

При XPath-разборе нельзя обращаться к элементам без namespace. Необходимо назначить префикс, например `v`, и использовать `v:Record/v:RecordInfo`, `v:Record/v:VehicleInfo` и т. д.

## 2. Состав ZIP-примера

В репозитории находится `examples/20261216_140315_23500005_77730.zip` и распакованный пример. В каталоге наблюдаются:
- один XML-файл;
- один файл подписи XML `.xml.sig`;
- четыре изображения JPG и соответствующие `.sig`;
- один MP4 и соответствующий `.sig`.

Это соответствует ограничению проекта: один ZIP содержит ровно одно событие и один XML. Наличие файлов не означает, что приложение уже проверяет подписи или обрабатывает медиа.

**Важно:** отдельное извлечение, хранение и регистрация медиафайлов не входят в текущий объём проекта. При допуске события исходный ZIP передаётся целиком.

## 3. Дерево XML

Дерево отражает включённый пример:

```text
Record
├── RecordInfo
│   ├── PvkCode
│   ├── PlatformId
│   ├── EquipmentName
│   ├── EquipmentSerialNumber
│   ├── Place
│   ├── HighwayName
│   ├── HighwayCode
│   ├── PvkCoordinates/Latitude
│   ├── PvkCoordinates/Longitude
│   ├── CertificateStatementSuchMeasurementNumber
│   ├── CertificateStatementSuchMeasurementDate
│   ├── CertificateStatementSuchMeasurementRegistrationNumber
│   ├── CheckingDocNumber
│   ├── CheckingCertificateDate
│   ├── CheckingValid
│   ├── ViolationTitle
│   ├── IDBetamount
│   └── ExcessFactDate
├── VehicleInfo
│   ├── TrackStateNumber
│   ├── RearStateNumber
│   ├── TrackCategory
│   ├── TrackType
│   └── TrackAxes
├── WheelBaseMeasurements
│   └── WheelBase [3 в примере]
├── TrackBaseMeasurements
│   ├── TrackGrossWeight
│   ├── MeasuredTrackGrossWeight
│   ├── NormGrossWeight
│   ├── WeightSign
│   ├── ThrustSign
│   └── Thrust [4 в примере]
│       ├── AxisNumber
│       ├── GroupNumber [не у всех осей]
│       ├── NormThrust
│       ├── TrackThrust
│       ├── MeasuredThrust
│       ├── DifferenceNormTrackThrust
│       ├── TrackWheels
│       └── TrackWheelsEx
├── GroupMeasurements [1 в примере]
├── LengthMeasurements
├── WidthMeasurements
├── HeightMeasurements
├── Speed
└── ExcessFactMedia [5 в примере]
    ├── ExcessFactMediaName
    └── ExcessFactMediaExtension
```

## 4. Повторяемость и пустые элементы

| Элемент | Количество в примере | Примечание |
|---|---:|---|
| `WheelBase` | 3 | Межосевые расстояния |
| `Thrust` | 4 | По элементу на каждую из четырёх осей |
| `GroupNumber` внутри `Thrust` | 2 | Указан для двух осей группы |
| `GroupMeasurements` | 1 | Один блок |
| `ExcessFactMedia` | 5 | Четыре JPG и один MP4 |

Количество относится только к приложенному примеру. `WheelBase`, `Thrust` и `ExcessFactMedia` повторяются. Кратность `GroupMeasurements` по одному примеру окончательно не установлена.

При разборе необходимо различать отсутствующий элемент, присутствующий пустой элемент, строку `0` и непустое значение. В примере `HighwayCode`, `TrackStateNumber` и `RearStateNumber` присутствуют, но пусты.

## 5. RecordInfo — событие и пункт контроля

| XML-элемент | Тип по примеру | Описание |
|---|---|---|
| `PvkCode` | Целочисленная строка | Код пункта ВГК |
| `PlatformId` | Целочисленная строка | Идентификатор платформы |
| `EquipmentName` | Строка | Наименование оборудования |
| `EquipmentSerialNumber` | Строка | Серийный номер оборудования |
| `Place` | Строка | Описание участка |
| `HighwayName` | Строка | Наименование дороги |
| `HighwayCode` | Пустая строка в примере | Код дороги |
| `PvkCoordinates/Latitude` | Decimal | Широта |
| `PvkCoordinates/Longitude` | Decimal | Долгота |
| `CertificateStatementSuchMeasurementNumber` | Строка | Номер документа об утверждении типа |
| `CertificateStatementSuchMeasurementDate` | ISO 8601 | Дата документа об утверждении типа |
| `CertificateStatementSuchMeasurementRegistrationNumber` | Строка | Регистрационный номер типа |
| `CheckingDocNumber` | Строка | Номер документа о поверке |
| `CheckingCertificateDate` | ISO 8601 | Дата документа о поверке |
| `CheckingValid` | ISO 8601 | Дата/время окончания срока действия поверки (трактовка по названию) |
| `ViolationTitle` | Строка | Описание нарушения |
| `IDBetamount` | Строка | Идентификатор/номер источника |
| `ExcessFactDate` | ISO 8601 | Дата и время события |

В примере встречаются даты со смещением `+03:00` и дата с суффиксом `Z`. Нельзя удалять смещение или считать все значения локальным временем без нормализации.

## 6. VehicleInfo — транспортное средство

| XML-элемент | Тип по примеру | Описание |
|---|---|---|
| `TrackStateNumber` | Строка | Основной ГРЗ; пуст в примере |
| `RearStateNumber` | Строка | Дополнительный ГРЗ; пуст в примере |
| `TrackCategory` | Целочисленная строка | Код категории |
| `TrackType` | Целочисленная строка | Код типа |
| `TrackAxes` | Целое число | Количество осей |

Для фильтрации используются оба поля ГРЗ. Точная семантика дополнительного номера должна трактоваться по предметным правилам источника.

## 7. WheelBaseMeasurements — межосевые расстояния

Повторяющийся элемент: `WheelBaseMeasurements/WheelBase`.

| Поле | Тип по примеру | Описание |
|---|---|---|
| `WheelBaseNumber` | Integer | Порядковый номер |
| `TrackWheelBase` | Decimal | Значение от системы контроля |
| `NormWheelBase` | Строка | Норматив или диапазон |
| `MeasuredWheelBase` | Decimal | Измеренное значение |

В примере три элемента. `NormWheelBase` имеет значения `251`, `251` и `130-180`. Его нельзя безусловно преобразовывать в одно число.

## 8. TrackBaseMeasurements — масса и осевые нагрузки

### 8.1. Общие показатели

| Поле | Тип по примеру | Описание |
|---|---|---|
| `TrackGrossWeight` | Decimal | Общая масса от системы |
| `MeasuredTrackGrossWeight` | Decimal | Измеренная общая масса |
| `NormGrossWeight` | Decimal | Норматив общей массы |
| `WeightSign` | Boolean | Признак по общей массе |
| `ThrustSign` | Boolean | Признак по осевым нагрузкам |

В примере `WeightSign=false` и `ThrustSign=false`. Точная бизнес-семантика true/false требует подтверждения спецификацией источника.

### 8.2. Повторяющийся элемент Thrust

| Поле | Тип по примеру | Описание |
|---|---|---|
| `AxisNumber` | Integer | Номер оси |
| `GroupNumber` | Integer, необязателен | Номер группы осей |
| `NormThrust` | Decimal | Нормативная нагрузка |
| `TrackThrust` | Decimal | Значение нагрузки от системы |
| `MeasuredThrust` | Decimal | Измеренная нагрузка |
| `DifferenceNormTrackThrust` | Decimal | Разница, переданная источником |
| `TrackWheels` | Integer | Показатель количества колёс |
| `TrackWheelsEx` | Integer | Дополнительный показатель колёс |

В примере четыре элемента `Thrust`, соответствующие четырём осям. У третьей и четвёртой осей указан `GroupNumber=1`. Не следует пересчитывать `DifferenceNormTrackThrust` без подтверждённой формулы.

## 9. GroupMeasurements — группа осей

В примере присутствует один блок:

| Поле | Тип по примеру | Описание |
|---|---|---|
| `GroupNumber` | Integer | Номер группы |
| `GroupWheelsEx` | Integer | Дополнительный показатель колёс |
| `GroupAxisNum` | Integer | Количество осей |
| `GroupAxisIntervals` | Decimal | Интервал между осями |
| `LoadGroupFact` | Decimal | Фактическая нагрузка группы |
| `MeasuredLoadGroupFact` | Decimal | Измеренная нагрузка группы |
| `LoadGroupNorm` | Decimal | Норматив нагрузки группы |

В примере `GroupNumber=1`, `GroupAxisNum=2`, `GroupAxisIntervals=134`. Текущая SQL-схема допускает не более одной строки `group_measurements` на событие. Это ограничение БД, а не доказанное ограничение формата XML.

## 10. Габаритные измерения

### 10.1. LengthMeasurements

| Поле | Тип по примеру | Описание |
|---|---|---|
| `LengthSign` | Boolean | Признак по длине |
| `TrackLength` | Decimal | Значение от системы |
| `NormLength` | Decimal | Норматив длины |
| `DifferenceTrackNormLength` | Decimal | Разница от источника |
| `MeasuredTrackLength` | Decimal | Измеренная длина |

### 10.2. WidthMeasurements

| Поле | Тип по примеру | Описание |
|---|---|---|
| `WidthSign` | Boolean | Признак по ширине |
| `TrackWidth` | Decimal | Значение от системы |
| `NormWidth` | Decimal | Норматив ширины |
| `DifferenceTrackNormWidth` | Decimal | Разница от источника |
| `MeasuredTrackWidth` | Decimal | Измеренная ширина |

### 10.3. HeightMeasurements

| Поле | Тип по примеру | Описание |
|---|---|---|
| `HeightSign` | Boolean | Признак по высоте |
| `TrackWHeight` | Decimal | Значение высоты от системы; имя элемента именно такое |
| `NormHeight` | Decimal | Норматив высоты |
| `DifferenceTrackNormHeight` | Decimal | Разница от источника |
| `MeasuredTrackHeight` | Decimal | Измеренная высота |

Семантика признаков и формул разниц требует документации источника.

## 11. Speed — скорость

`Speed` содержит числовое значение скорости; в примере указано `44`. Единица измерения в рассмотренном XML не указана. Не следует утверждать км/ч без внешнего подтверждения.

## 12. ExcessFactMedia — перечень материалов

Элемент повторяется. Каждый блок содержит:

| Поле | Тип | Описание |
|---|---|---|
| `ExcessFactMediaName` | Строка | Имя файла без расширения в примере |
| `ExcessFactMediaExtension` | Строка | Расширение файла |

В XML-примере перечислены четыре JPG и один MP4. Этот раздел описывает только метаданные исходного XML. Медиафайлы не извлекаются в отдельное хранилище, таблица для медиа не создаётся, метаданные не записываются в БД. Исходный ZIP допущенного события передаётся целиком.

## 13. Требования к будущему XML parser

1. Учитывать namespace `urn:smtp-violation`.
2. Проверять, что в ZIP найден ровно один XML.
3. Проверять корректность XML до чтения полей.
4. Различать отсутствующий элемент, пустой элемент и значение `0`.
5. Сохранять исходный XML без изменения в `events.raw_xml` для допущенного события.
6. Не исправлять имена элементов источника, в частности `TrackWHeight`.
7. Не преобразовывать `NormWheelBase` в NUMERIC без отдельной логики диапазонов.
8. Не пересчитывать разницы и признаки без подтверждённых формул.
9. Не предполагать единицы измерения, если они не заданы XML или спецификацией.
10. Не извлекать и не сохранять медиа отдельно в рамках текущего объёма проекта.

## 14. Ограничения описания

- Использован один XML-пример.
- Формальная XSD или спецификация производителя в репозитории отсутствует.
- Кратность необязательных элементов за пределами наблюдаемого примера не подтверждена.
- Семантика части полей и единицы измерения не подтверждены.
- Документ описывает формат входных данных, а не реализованный parser: код XML-разбора в приложении отсутствует.
