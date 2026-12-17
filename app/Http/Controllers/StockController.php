<?php

namespace App\Http\Controllers;

use App\Domain\Reports\StockReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __invoke(Request $request, StockReport $report): View
    {
        try {
            $date = CarbonImmutable::parse($request->query('date', 'today'));
        } catch (\Throwable) {
            $date = CarbonImmutable::today();
        }

        $stock = $report->byProduct($date->toDateString());

        return view('stock', [
            'date' => $date,
            'stock' => $stock,
            'totalValue' => $stock->sum('value'),
            'totalQuantity' => $stock->sum('quantity'),
        ]);
    }
}
