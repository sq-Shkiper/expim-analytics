<?php

namespace App\Integrations\Marketplaces\Wildberries;

use App\Enums\ExpenseType;
use App\Integrations\Marketplaces\MarketplaceClient;
use App\Integrations\Marketplaces\NormalizedOperation;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Имитация отчёта о реализации (reportDetailByPeriod): строки с rrd_id, продажа и логистика
 * по одному заказу связаны через srid. В рабочей версии - постраничная выгрузка по rrdid.
 */
class WildberriesFixtureClient implements MarketplaceClient
{
    public function __construct(private readonly string $fixture)
    {
    }

    public function code(): string
    {
        return 'wb';
    }

    public function operations(CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        $rows = json_decode(file_get_contents($this->fixture), true, flags: JSON_THROW_ON_ERROR);

        foreach ($rows as $row) {
            if (CarbonImmutable::parse($row['rr_dt'])->betweenIncluded($from->startOfDay(), $to->endOfDay())) {
                yield $row;
            }
        }
    }

    public function externalId(array $raw): string
    {
        return (string) $raw['rrd_id'];
    }

    public function operationDate(array $raw): string
    {
        return CarbonImmutable::parse($raw['sale_dt'] ?? $raw['rr_dt'])->toDateString();
    }

    public function operationType(array $raw): string
    {
        return $raw['supplier_oper_name'];
    }

    public function normalize(array $raw): array
    {
        $id = $this->externalId($raw);
        $date = $this->operationDate($raw);
        $nmId = (string) $raw['nm_id'];
        $srid = $raw['srid'] ?? null;

        return match ($raw['supplier_oper_name']) {
            // Комиссию WB считаем как разницу между ценой продажи и суммой к перечислению продавцу.
            'Продажа' => [
                NormalizedOperation::sale($srid, $date, $nmId, $raw['quantity'], intdiv(Money::toKopecks($raw['retail_price_withdisc_rub']), max(1, $raw['quantity']))),
                NormalizedOperation::expense("{$id}:commission", $date, $nmId, ExpenseType::Commission,
                    Money::toKopecks($raw['retail_price_withdisc_rub']) - Money::toKopecks($raw['ppvz_for_pay']), $srid),
            ],
            // Возврат покупателем приходит на склад WB, поэтому товар снова доступен к продаже.
            'Возврат' => [
                NormalizedOperation::refund($id, $date, $nmId, $raw['quantity'], $srid),
            ],
            'Логистика' => [
                NormalizedOperation::expense($id, $date, $nmId, ExpenseType::Logistics, Money::toKopecks($raw['delivery_rub']), $srid),
            ],
            'Хранение' => [
                NormalizedOperation::expense($id, $date, $nmId, ExpenseType::Other, Money::toKopecks($raw['storage_fee'])),
            ],
            default => [],
        };
    }
}
