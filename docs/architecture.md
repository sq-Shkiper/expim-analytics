# Задание 1. Архитектура и структура данных

## Схема архитектуры

![Схема приложения](images/architecture.png)

Та же схема в Mermaid:

```mermaid
flowchart LR
    subgraph Sources[Источники данных]
        OZ[Ozon Seller API<br/>finance/transaction/list]
        WB[WB API<br/>reportDetailByPeriod]
        UI[Ручной ввод<br/>поступления, продажи]
    end

    subgraph Integrations[Интеграции]
        CL[MarketplaceClient<br/>Ozon / WB]
        RAW[(marketplace_operations<br/>сырые операции + хэш)]
        IMP[MarketplaceImporter<br/>идемпотентный upsert]
    end

    subgraph Core[Ядро учёта]
        OPS[(purchases, sales,<br/>expenses)]
        EV{{InventoryChanged}}
        FIFO[FifoRecalculator]
        ALLOC[(fifo_allocations)]
    end

    subgraph Reports[Отчётность]
        PR[ProfitReport<br/>SQL]
        SR[StockReport<br/>SQL]
        DASH[Сводка / Детализация<br/>Остатки]
    end

    subgraph Future[Будущие модули]
        WH[Склад]
        PO[Закупки]
        AI[ИИ-ассистент]
    end

    OZ --> CL
    WB --> CL
    CL --> RAW --> IMP --> OPS
    UI --> OPS
    OPS --> EV --> FIFO --> ALLOC
    OPS --> PR
    ALLOC --> PR
    ALLOC --> SR
    PR --> DASH
    SR --> DASH
    EV -.подписка.-> WH
    EV -.подписка.-> PO
    PR -.чтение.-> AI
```

Поток данных однонаправленный: площадка → сырые операции → продажи и расходы → пересчёт FIFO → отчёты.
Отчёты ничего не пишут, они только читают учётные таблицы.

## Сущности и связи

![Структура базы данных](images/db-schema.png)

Та же схема в Mermaid:

```mermaid
erDiagram
    products ||--o{ product_marketplace : "карточки на площадках"
    marketplaces ||--o{ product_marketplace : ""
    products ||--o{ purchases : "партии"
    products ||--o{ sales : ""
    marketplaces ||--o{ sales : ""
    sales ||--o{ expenses : "комиссия, логистика, реклама"
    products ||--o{ expenses : ""
    marketplaces ||--o{ expenses : ""
    sales ||--o{ fifo_allocations : "из каких партий"
    purchases ||--o{ fifo_allocations : "куда ушла партия"
    marketplaces ||--o{ marketplace_sync_runs : ""
    marketplace_sync_runs ||--o{ marketplace_operations : ""

    products {
        bigint id PK
        string sku UK "внутренний артикул"
        string name
    }
    marketplaces {
        bigint id PK
        string code UK "ozon, wb"
        string name
    }
    product_marketplace {
        bigint product_id FK
        bigint marketplace_id FK
        string external_id "SKU Ozon / nmID WB"
        string external_article "offer_id / vendorCode"
    }
    purchases {
        bigint id PK
        bigint product_id FK
        date received_at
        int quantity
        bigint unit_cost "копейки"
    }
    sales {
        bigint id PK
        bigint product_id FK
        bigint marketplace_id FK
        date sold_at
        int quantity
        bigint unit_price "копейки"
        string source "manual, api"
        string external_id "уникален в рамках площадки"
    }
    expenses {
        bigint id PK
        bigint sale_id FK "null - расход без продажи (хранение, штраф)"
        bigint product_id FK
        bigint marketplace_id FK
        date incurred_at
        string type "commission, logistics, advertising, other"
        bigint amount "копейки"
        string external_id
    }
    fifo_allocations {
        bigint sale_id FK
        bigint purchase_id FK "null - продано больше, чем было на складе"
        int quantity
        bigint unit_cost
        bigint total_cost
    }
    marketplace_sync_runs {
        bigint id PK
        date period_from
        date period_to
        string status
        int received
        int created
        int updated
        int skipped
    }
    marketplace_operations {
        bigint marketplace_id FK
        string external_id UK
        json payload
        char payload_hash
    }
```

SQL-описание - в миграциях `database/migrations/2026_12_17_*`. Исходники схем-картинок - `docs/diagrams/*.html`.

## Ключевые решения

**Единая карточка товара + таблица сопоставлений.** `products` - внутренний товар, `product_marketplace` хранит его ID на каждой площадке.
Новая площадка (Яндекс Маркет, свой сайт) - новая строка в `marketplaces` и сопоставления, без изменения схемы.
Отдельная «родительская карточка» с вариантами не нужна, пока нет размерной сетки; если появится, добавляется таблица
групп над `products`, учёт при этом не меняется, потому что он идёт по конкретному товару.

**FIFO как производная таблица.** `fifo_allocations` - не источник истины, а результат расчёта: какие партии списала каждая продажа.
При любом изменении операций товара (событие `InventoryChanged`) списания по нему пересобираются целиком.
Это делает правки задним числом безопасными: продажа от 02.12, загруженная 15.12, сама перераспределит партии
для всех более поздних продаж. Полный пересчёт по одному товару - это сотни-тысячи строк, миллисекунды.
Вариант с инкрементальным списанием быстрее, но ломается на первой же правке задним числом.

**Деньги в копейках (bigint).** Нет ошибок округления float при суммировании тысяч операций.

**Нехватка остатка не теряется.** Если продажа пришла из API раньше поступления, списание пишется с `purchase_id = null`:
себестоимость неизвестна, на сводке появляется предупреждение. При ручном вводе такая продажа запрещена.

**Возврат - отдельная операция, а не правка продажи.** Продажа остаётся как была, возврат (`returns`) уменьшает выручку на свою дату,
поэтому отчёт за прошлый месяц не меняется, когда возврат приходит в этом. Если товар вернулся на склад, `FifoCalculator` кладёт
единицы обратно в партии, из которых их списала продажа (строка `fifo_allocations` с `return_id`), и следующая продажа
снова возьмёт их по той же себестоимости. Брак и утерянный товар на склад не возвращаются: себестоимость остаётся в расходах.
Обратная логистика - расход с `return_id`.

**Правки задним числом с журналом.** Поступление, продажу и возврат можно изменить или удалить только с причиной.
`OperationService` сначала моделирует FIFO с изменением и отклоняет его, если какая-то продажа останется без партии,
затем в транзакции сохраняет и пишет в `operation_changes` состояние до и после. Продажи из API вручную не правятся -
источник истины для них площадка, их перезаписывает импорт.

**Расходы привязаны к продаже, но могут существовать без неё.** Комиссия и логистика - к продаже (видно маржу конкретной продажи),
хранение, штрафы, реклама на кампанию - только к товару и площадке.

**Ценообразование поверх учёта.** Цена считается от маржи: Ц = (себестоимость + логистика + прочее) / (1 - (комиссия% + реклама% + маржа%) / 100),
маржа - доля прибыли в цене, как в отчётах. Каждая ставка берётся по цепочке: индивидуальный расчёт товара → фактические продажи товара
на площадке → среднее по площадке → настройки площадки. Себестоимость - следующая партия по FIFO, поэтому цена учитывает,
что следующие продажи пойдут из более дорогой или дешёвой партии. Индивидуальный расчёт (`pricing_rules`) приоритетнее
массового изменения. Каждое изменение цены пишется в `price_changes`, это же очередь на выгрузку цен в API площадок.

## Интеграция с Ozon и Wildberries

1. `MarketplaceClient` - интерфейс площадки: выгрузить сырые операции за период и перевести их в продажи/расходы системы.
   У каждой площадки HTTP-реализация и реализация из файлов (в прототипе только вторая: `database/fixtures/marketplaces`).
2. `marketplace_operations` хранит сырой JSON каждой операции и его хэш. Уникальный ключ - (площадка, ID операции у площадки):
   Ozon `operation_id`, WB `rrd_id`.
3. `MarketplaceImporter` за один прогон:
   - неизменившиеся операции (тот же хэш) пропускает;
   - новые создаёт, изменённые задним числом перезаписывает (upsert по `external_id` в `sales`, `returns` и `expenses`);
   - по затронутым товарам публикует `InventoryChanged`, и FIFO пересчитывается;
   - итог пишет в `marketplace_sync_runs`: сколько получено, создано, изменено и пропущено (нет сопоставления с товаром).
4. Запуск - `php artisan marketplaces:sync`, по расписанию раз в час за скользящее окно 30 дней,
   потому что площадки дописывают и правят операции задним числом.

## Подключение новых модулей

- **Через события.** Модуль склада, закупок или уведомлений подписывается на `InventoryChanged`
  и получает «у товара изменились остатки и себестоимость», не зная, откуда пришла операция.
- **Через учётные таблицы.** Новые отчёты (ABC-анализ, оборачиваемость, юнит-экономика) читают те же `sales`, `expenses`, `fifo_allocations`.
  Схему для этого менять не нужно.
- **Через новые типы операций.** Так сделаны возвраты; списания и перемещения - такие же таблицы движения товара, которые
  `FifoRecalculator` учитывает как приход или расход. Расчёт себестоимости (`FifoCalculator`) от БД не зависит,
  поэтому его можно расширять и тестировать отдельно.
- **ИИ-ассистент** получает отчёты как инструменты (tool calling): «прибыль по товару за период», «детализация показателя».
  Он работает с теми же проверенными SQL-запросами и не пишет SQL сам, поэтому не может посчитать прибыль иначе, чем сводка.
