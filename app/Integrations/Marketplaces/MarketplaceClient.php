<?php

namespace App\Integrations\Marketplaces;

use Carbon\CarbonImmutable;

/**
 * Источник операций площадки. Для каждой площадки две реализации: HTTP-клиент к API
 * и фикстура для разработки и тестов - остальная система разницы не видит.
 */
interface MarketplaceClient
{
    public function code(): string;

    /**
     * Сырые операции за период, как их отдаёт площадка.
     *
     * @return iterable<array>
     */
    public function operations(CarbonImmutable $from, CarbonImmutable $to): iterable;

    public function externalId(array $raw): string;

    public function operationDate(array $raw): string;

    public function operationType(array $raw): string;

    /**
     * Перевод сырой операции в продажи и расходы системы.
     *
     * @return NormalizedOperation[]
     */
    public function normalize(array $raw): array;
}
