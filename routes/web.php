<?php

use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportController;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// O painel agora fica na raiz; mantém links antigos (/admin/...) funcionando.
Route::get('/admin/{path?}', function (Request $request, ?string $path = null) {
    $query = $request->getQueryString();

    return redirect('/' . $path . ($query ? '?' . $query : ''), 301);
})->where('path', '.*');

Route::get('/relatorio', [ReportController::class, 'show'])->name('report.show');

Route::middleware('auth')->group(function () {
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::post('/push-subscriptions/test', [PushSubscriptionController::class, 'test'])->name('push.test');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
});
