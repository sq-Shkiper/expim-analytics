<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DetailController;
use App\Http\Controllers\OperationController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/details', DetailController::class)->name('details');
Route::get('/stock', StockController::class)->name('stock');
Route::get('/operations', [OperationController::class, 'index'])->name('operations');
Route::post('/purchases', [OperationController::class, 'storePurchase'])->name('purchases.store');
Route::post('/sales', [OperationController::class, 'storeSale'])->name('sales.store');
Route::post('/returns', [OperationController::class, 'storeReturn'])->name('returns.store');
Route::prefix('operations/{entity}/{id}')->whereIn('entity', ['purchase', 'sale', 'return'])->whereNumber('id')
    ->controller(OperationController::class)->group(function () {
        Route::get('/edit', 'edit')->name('operations.edit');
        Route::put('/', 'update')->name('operations.update');
        Route::delete('/', 'destroy')->name('operations.destroy');
    });

Route::prefix('pricing')->name('pricing.')->controller(PricingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/mass', 'mass')->name('mass');
    Route::post('/marketplaces/{marketplace}', 'updateMarketplace')->name('marketplace');
    Route::get('/{listing}', 'show')->name('show');
    Route::get('/{listing}/preview', 'preview')->name('preview');
    Route::post('/{listing}/apply', 'apply')->name('apply');
    Route::post('/{listing}/rule', 'saveRule')->name('rule.save');
    Route::delete('/{listing}/rule', 'deleteRule')->name('rule.delete');
});
