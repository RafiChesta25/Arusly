<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\TransactionReferenceController;
use App\Http\Controllers\Api\AnalysisController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});

Route::get('/user', [AuthController::class, 'me'])
    ->middleware('auth:sanctum');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware('auth:sanctum');

Route::post('/transactions', [TransactionController::class, 'store'])
    ->middleware('auth:sanctum');

    Route::middleware('auth:sanctum')->group(function () {
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::get('/transactions/{transaction}', [TransactionController::class, 'show']);
    Route::put('/transactions/{transaction}', [TransactionController::class, 'update']);
    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/budgets', [BudgetController::class, 'index']);
    Route::get('/budgets/{budget}', [BudgetController::class, 'show']);
    Route::post('/budgets', [BudgetController::class, 'store']);
    Route::put('/budgets/{budget}', [BudgetController::class, 'update']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/categories', [
        TransactionReferenceController::class,
        'categories',
    ]);

    Route::get('/savings-goals', [
        TransactionReferenceController::class,
        'savingsGoals',
    ]);
    Route::post('/categories', [
    TransactionReferenceController::class,
    'storeCategory',
]);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/analysis/summary', [
        AnalysisController::class,
        'summary',
    ]);

    Route::get('/analysis/trends', [
        AnalysisController::class,
        'trends',
    ]);
     Route::get('/analysis/categories', [
        AnalysisController::class,
        'categories',
    ]);
});
