<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\XtreamCodeController;
use App\Http\Middleware\ProviderMiddleware;

Route::middleware([ProviderMiddleware::class])->group(function () {
    Route::match(['get', 'post'], '/player_api.php', [XtreamCodeController::class, 'PlayerApi']);
    Route::get('/xmltv.php', [XtreamCodeController::class, 'getEPG']);
    Route::get('/timeshift/{username}/{password}/{duration}/{start}/{filename}', [XtreamCodeController::class, 'redirectTimeshift']);
    Route::get('/{category}/{username}/{password}/{filename}', [XtreamCodeController::class, 'redirectToExternal'])
        ->where('category', 'live|movie|series');
    Route::get('/{username}/{password}/{filename}', [XtreamCodeController::class, 'redirectUnprefixedLive'])
        ->where('filename', '\d+(\.[a-zA-Z0-9]+)?');
    Route::get('/refreshCategories', [XtreamCodeController::class, 'refreshCategories']);
});

Route::get('/clearcache', [XtreamCodeController::class, 'clearCache']);
