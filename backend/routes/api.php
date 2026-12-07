<?php

use App\Http\Controllers\Api\AnalysisController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfilePhotoController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SavingsGoalController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\TransactionReferenceController;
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

    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:5,1');

    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/password', [AuthController::class, 'changePassword']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::patch('/profile', [AuthController::class, 'updateProfile']);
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
    Route::get('/budgets/overview', [BudgetController::class, 'overview']);
    Route::get('/budgets', [BudgetController::class, 'index']);
    Route::get('/budgets/{budget}', [BudgetController::class, 'show']);
    Route::post('/budgets', [BudgetController::class, 'store']);
    Route::put('/budgets/{budget}', [BudgetController::class, 'update']);
    Route::delete('/budgets/{budget}', [BudgetController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/categories', [
        TransactionReferenceController::class,
        'categories',
    ]);

    // Savings goal management
    Route::get('/savings-goals/manage', [
        SavingsGoalController::class,
        'index',
    ]);

    Route::post('/savings-goals', [
        SavingsGoalController::class,
        'store',
    ]);

    Route::put('/savings-goals/{savingsGoal}', [
        SavingsGoalController::class,
        'update',
    ])->whereNumber('savingsGoal');

    Route::delete('/savings-goals/{savingsGoal}', [
        SavingsGoalController::class,
        'destroy',
    ])->whereNumber('savingsGoal');

    // Existing savings goal reference for transaction forms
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
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::patch('/notifications/{notification}/read', [
        NotificationController::class,
        'read',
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

Route::prefix('reports')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get('/summary', [
            ReportController::class,
            'summary',
        ]);

        Route::get('/trends', [
            ReportController::class,
            'trends',
        ]);

        Route::get('/expense-categories', [
            ReportController::class,
            'expenseCategories',
        ]);

        Route::get('/monthly', [
            ReportController::class,
            'monthly',
        ]);

        Route::get('/categories', [
            ReportController::class,
            'categories',
        ]);

        Route::get('/yearly', [
            ReportController::class,
            'yearly',
        ]);
    });

// profile

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/profile/photo', [
        ProfilePhotoController::class,
        'store',
    ]);

    Route::get('/profile/photo', [
        ProfilePhotoController::class,
        'show',
    ]);

    Route::delete('/profile/photo', [
        ProfilePhotoController::class,
        'destroy',
    ]);
});
