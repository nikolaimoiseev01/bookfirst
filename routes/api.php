<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\ShortLink;
use App\Http\Controllers\Api\SamotpravilWebhookController;
use App\Http\Controllers\Api\TestEmailController;

Route::middleware(['shortener.key', 'throttle:10,1'])->post('/short-links', function (Request $request) {
    $request->validate([
        'url' => ['required', 'url'],
    ]);

    $link = ShortLink::create([
        'original_url' => $request->url,
        'code' => Str::random(6),
        'clicks' => 0,
    ]);

    return response()->json([
        'short_url' => url($link->code),
    ]);
});

Route::middleware(['shortener.key', 'throttle:10,1'])->get('/short-links', function (Request $request) {
    $filters = $request->validate([
        'from' => ['nullable', 'date_format:Y-m-d'],
        'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
    ]);

    $links = ShortLink::query()
        ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
        ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
        ->get();

    return response()->json($links);
});

Route::post('/webhooks/samotpravil', [SamotpravilWebhookController::class, 'handleWebhook']);

Route::post('/test-email', [TestEmailController::class, 'send']);
