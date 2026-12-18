<?php

use Illuminate\Support\Facades\Route;

Route::prefix('accounts')
->as('accounts.')
->group(function () {
    // You can put other routes here

    Route::prefix('profile')
    ->middleware(['auth:web'])
    ->group(function () {
        // 
    });
});
