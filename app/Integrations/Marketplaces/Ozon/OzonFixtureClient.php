<?php

namespace App\Integrations\Marketplaces\Ozon;

use App\Enums\ExpenseType;
use App\Integrations\Marketplaces\MarketplaceClient;
use App\Integrations\Marketplaces\NormalizedOperation;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Имитация POST /v3/finance/transaction/list: тот же формат ответа, но из файла.
 * В рабочей версии здесь HTTP-запросы постранично (page/page_size) с Client-Id и Api-Key.
 */
class OzonFixtureClient implements MarketplaceClient
{
    private const LOGISTICS_SERVICES = [
        'MarketplaceServiceItemDirectFlowLogistic',
        'MarketplaceServiceItemDelivToCustomer',
        'MarketplaceServiceItemDropoffSC',
    ];

    public function __construct(private readonly string $fixture)
    {
    }

    public function code(): string
    {
        return 'ozon';
    }

    public function operations(CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        $data = json_decode(file_get_contents($this->fixture), true, flags: JSON_THROW_ON_ERROR);

        foreach ($data['result']['operations'] as $operation) {
            $date = CarbonImmutable::parse($operation['operation_date']);

            if ($date->betweenIncluded($from->startOfDay(), $to->endOfDay())) {
                yield $operation;
            }
        }
    }

    public function externalId(array $raw): string
    {
        return (string) $raw['operation_id'];
    }

    public function operationDate(array $raw): string
    {
        return CarbonImmutable::parse($raw['operation_date'])->toDateString();
    }

    public function operationType(array $raw): string
    {
        return $raw['operation_type'];
    }

    public function normalize(array $raw): array
    {
        $date = $this->operationDate($raw);
        $id = $this->externalId($raw);
        $skus = array_map(fn (array $item) => (string) $item['sku'], $raw['items'] ?? []);

        if ($skus === []) {
            return [];
        }

        // В одной операции Ozon - одно отправление; если в нём несколько SKU, суммы делятся
        // пропорционально цене. В прототипе в отправлении один SKU, как в фикстуре.
        $sku = $skus[0];
        $quantity = count($skus);
        $saleId = ($raw['posting']['posting_number'] ?? $id).':'.$sku;
        $result = [];

        if ($raw['operation_type'] === 'OperationAgentDeliveredToCustomer') {
            $result[] = NormalizedOperation::sale($saleId, $date, $sku, $quantity, intdiv(Money::toKopecks($raw['accruals_for_sale']), $quantity));
        }

        if (($raw['sale_commission'] ?? 0) != 0) {
            $result[] = NormalizedOperation::expense("{$id}:commission", $date, $sku, ExpenseType::Commission, abs(Money::toKopecks($raw['sale_commission'])), $saleId);
        }

        foreach ($raw['services'] ?? [] as $i => $service) {
            $type = in_array($service['name'], self::LOGISTICS_SERVICES, true) ? ExpenseType::Logistics : ExpenseType::Other;
            $result[] = NormalizedOperation::expense("{$id}:service:{$i}", $date, $sku, $type, abs(Money::toKopecks($service['price'])), $saleId);
        }

        return $result;
    }
}
