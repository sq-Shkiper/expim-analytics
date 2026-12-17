<?php

namespace App\Console\Commands;

use App\Integrations\Marketplaces\MarketplaceClients;
use App\Integrations\Marketplaces\MarketplaceImporter;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SyncMarketplaces extends Command
{
    protected $signature = 'marketplaces:sync
        {marketplace? : ozon или wb, по умолчанию все}
        {--from= : начало периода, по умолчанию 30 дней назад}
        {--to= : конец периода, по умолчанию сегодня}';

    protected $description = 'Загрузить продажи и расходы с площадок и пересчитать себестоимость';

    public function handle(MarketplaceClients $clients, MarketplaceImporter $importer): int
    {
        // Площадки правят данные задним числом, поэтому период всегда перекрывает прошлые загрузки.
        $from = CarbonImmutable::parse($this->option('from') ?? '-30 days');
        $to = CarbonImmutable::parse($this->option('to') ?? 'today');

        $selected = $this->argument('marketplace')
            ? [$clients->get($this->argument('marketplace'))]
            : $clients->all();

        foreach ($selected as $client) {
            $run = $importer->import($client, $from, $to);

            $this->line(sprintf(
                '%s: %s, получено %d, новых %d, изменённых %d, пропущено %d%s',
                $client->code(), $run->status, $run->received, $run->created, $run->updated, $run->skipped,
                $run->error ? ' - '.$run->error : '',
            ));
        }

        return self::SUCCESS;
    }
}
