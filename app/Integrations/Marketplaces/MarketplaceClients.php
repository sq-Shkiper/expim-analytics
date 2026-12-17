<?php

namespace App\Integrations\Marketplaces;

use App\Integrations\Marketplaces\Ozon\OzonFixtureClient;
use App\Integrations\Marketplaces\Wildberries\WildberriesFixtureClient;
use InvalidArgumentException;

class MarketplaceClients
{
    /**
     * @return array<string, MarketplaceClient>
     */
    public function all(): array
    {
        return [
            'ozon' => new OzonFixtureClient(config('marketplaces.ozon.fixture')),
            'wb' => new WildberriesFixtureClient(config('marketplaces.wb.fixture')),
        ];
    }

    public function get(string $code): MarketplaceClient
    {
        return $this->all()[$code] ?? throw new InvalidArgumentException("Неизвестная площадка: {$code}");
    }
}
