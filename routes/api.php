<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\MoneyController;
use App\Http\Controllers\Api\PartyController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StockController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]+');

Route::middleware('throttle:20,1')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot', [AuthController::class, 'forgot']);
    Route::post('reset', [AuthController::class, 'reset']);
});

Route::middleware(['auth:sanctum', 'active', 'throttle:600,1'])->group(function () {
    Route::get('me', [AuthController::class, 'me_']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::post('profile', [AuthController::class, 'updateProfile']);
    Route::post('profile/mobile', [AuthController::class, 'changeMobile']);
    Route::post('profile/password', [AuthController::class, 'changePassword']);
    Route::get('profile/devices', [AuthController::class, 'devices']);
    Route::delete('profile/devices/{id}', [AuthController::class, 'removeDevice']);

    Route::get('dashboard', [ReportController::class, 'dashboard']);
    Route::get('alerts', [ReportController::class, 'alerts']);
    Route::get('reports', [ReportController::class, 'list']);
    Route::get('reports/all.xlsx', [ReportController::class, 'exportAll']);
    Route::get('reports/{key}', [ReportController::class, 'show']);
    Route::get('reports/{key}/{format}', [ReportController::class, 'export'])->whereIn('format', ['pdf', 'xlsx']);

    Route::get('warehouses', [CatalogController::class, 'warehouses']);
    Route::post('warehouses/{id?}', [CatalogController::class, 'saveWarehouse']);
    Route::get('variants', [CatalogController::class, 'variants']);
    Route::post('products/{id?}', [CatalogController::class, 'saveProduct']);

    Route::get('parties', [PartyController::class, 'index']);
    Route::post('parties/remind', [PartyController::class, 'remind']);
    Route::post('parties/{id?}', [PartyController::class, 'store'])->whereNumber('id');
    Route::get('parties/{id}', [PartyController::class, 'show'])->whereNumber('id');

    Route::get('sales', [SaleController::class, 'index']);
    Route::post('sales', [SaleController::class, 'store']);
    Route::get('sales/{id}', [SaleController::class, 'show'])->whereNumber('id');
    Route::get('sales/{id}/pdf', [SaleController::class, 'pdf'])->whereNumber('id');
    Route::post('sales/{id}/void', [SaleController::class, 'void']);
    Route::post('sales/{id}/return', [SaleController::class, 'storeReturn']);
    Route::get('sale-returns', [SaleController::class, 'returns']);
    Route::get('held', [SaleController::class, 'held']);
    Route::post('held', [SaleController::class, 'hold']);
    Route::delete('held/{id}', [SaleController::class, 'unhold']);

    Route::get('purchases', [PurchaseController::class, 'index']);
    Route::post('purchases', [PurchaseController::class, 'store']);
    Route::get('purchases/{id}', [PurchaseController::class, 'show'])->whereNumber('id');
    Route::post('purchases/{id}/void', [PurchaseController::class, 'void']);
    Route::post('purchases/{id}/return', [PurchaseController::class, 'storeReturn']);
    Route::get('purchase-returns', [PurchaseController::class, 'returns']);

    Route::get('transfers', [StockController::class, 'transfers']);
    Route::post('transfers', [StockController::class, 'transfer']);
    Route::post('transfers/{id}/receive', [StockController::class, 'receive']);
    Route::post('transfers/{id}/cancel', [StockController::class, 'cancel']);
    Route::get('stock-ops', [StockController::class, 'operations']);
    Route::post('stock-ops/repack', [StockController::class, 'repack']);
    Route::post('stock-ops/adjust', [StockController::class, 'adjust']);

    Route::get('accounts', [MoneyController::class, 'accounts']);
    Route::post('accounts/{id?}', [MoneyController::class, 'saveAccount']);
    Route::get('accounts/{id}/ledger', [MoneyController::class, 'accountLedger']);
    Route::get('payments', [MoneyController::class, 'payments']);
    Route::post('payments', [MoneyController::class, 'pay']);
    Route::get('expenses', [MoneyController::class, 'expenses']);
    Route::post('expenses', [MoneyController::class, 'addExpense']);
    Route::get('moves', [MoneyController::class, 'moves']);
    Route::post('moves', [MoneyController::class, 'move']);
    Route::post('{kind}/{id}/void', [MoneyController::class, 'void'])->whereIn('kind', ['payments', 'expenses', 'moves'])->whereNumber('id');
    Route::get('closings', [MoneyController::class, 'closings']);
    Route::post('closings', [MoneyController::class, 'closeDay']);

    Route::get('staff', [StaffController::class, 'index']);
    Route::post('staff', [StaffController::class, 'store']);
    Route::post('staff/{id}', [StaffController::class, 'update']);
    Route::post('staff/{id}/{action}', [StaffController::class, 'action'])->whereIn('action', ['reset', 'disable', 'enable', 'logout']);
    Route::get('activity', [StaffController::class, 'activity']);

    Route::post('settings/shop', [SettingController::class, 'shop']);
    Route::post('settings/alerts', [SettingController::class, 'alerts']);
    Route::get('settings/sms', [SettingController::class, 'sms']);
    Route::post('settings/sms', [SettingController::class, 'saveSms']);
    Route::post('sms/test', [SettingController::class, 'smsTest']);
    Route::get('sms/balance', [SettingController::class, 'smsBalance']);
    Route::post('sms/send', [SettingController::class, 'smsSend']);
    Route::get('sms/log', [SettingController::class, 'smsLog']);
    Route::post('sms/{id}/resend', [SettingController::class, 'smsResend']);
    Route::get('backups', [SettingController::class, 'backups']);
    Route::post('backups', [SettingController::class, 'makeBackup']);
    Route::get('backups/{name}', [SettingController::class, 'downloadBackup']);
    Route::get('import/{type}', [SettingController::class, 'importTemplate']);
    Route::post('import/{type}', [SettingController::class, 'import']);
    Route::get('file', [SettingController::class, 'file']);
});
