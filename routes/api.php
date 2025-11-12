<?php

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\CategoryController;
use App\Http\Controllers\API\ChatController;
use App\Http\Controllers\API\ExamAttemptController;
use App\Http\Controllers\API\ExamController;
use App\Http\Controllers\API\QuestionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);

    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('categories/{category}', [CategoryController::class, 'show']);

    Route::get('exams', [ExamController::class, 'index']);
    Route::get('exams/{exam}', [ExamController::class, 'show']);
    Route::get('exams/{exam}/availability', [ExamAttemptController::class, 'availability']);
    Route::get('exams/{exam}/ranking', [ExamAttemptController::class, 'ranking']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

        Route::get('questions/export', [QuestionController::class, 'export']);
        Route::get('questions/template', [QuestionController::class, 'template']);
        Route::post('questions/import', [QuestionController::class, 'import']);
        Route::get('questions', [QuestionController::class, 'index']);
        Route::get('questions/{question}', [QuestionController::class, 'show']);
        Route::post('questions', [QuestionController::class, 'store']);
        Route::put('questions/{question}', [QuestionController::class, 'update']);
        Route::delete('questions/{question}', [QuestionController::class, 'destroy']);

        Route::post('exams', [ExamController::class, 'store']);
        Route::put('exams/{exam}', [ExamController::class, 'update']);
        Route::delete('exams/{exam}', [ExamController::class, 'destroy']);
        Route::post('exams/{exam}/publish', [ExamController::class, 'publish']);
        Route::post('exams/{exam}/unpublish', [ExamController::class, 'unpublish']);

        Route::post('exams/{exam}/start', [ExamAttemptController::class, 'start']);
        Route::post('exam-attempts/{attempt}/submit', [ExamAttemptController::class, 'submit']);
        Route::get('exam-attempts/{attempt}', [ExamAttemptController::class, 'show']);

        Route::get('chats', [ChatController::class, 'index']);
        Route::post('chats', [ChatController::class, 'store']);
        Route::get('chats/{chat}', [ChatController::class, 'show']);
        Route::post('chats/{chat}/reply', [ChatController::class, 'reply']);
        Route::post('chats/{chat}/assign', [ChatController::class, 'assign']);
        Route::post('chats/{chat}/resolve', [ChatController::class, 'resolve']);
    });
});

