<?php

use App\Http\Controllers\Api\PublicOnboardingController;
use App\Support\TenantUserPayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/login', function (Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ]);

    if (! Auth::guard('web')->attempt($credentials)) {
        return response()->json([
            'message' => 'E-mail ou senha inválidos.',
        ], 422);
    }

    $user = Auth::guard('web')->user();

    if (! $user || ! $user->isActive() || ! $user->organization || ! $user->organization->isActive()) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Usuário ou organização inativa. Contate o administrador.',
        ], 403);
    }

    $request->session()->regenerate();

    return response()->json([
        'user' => TenantUserPayload::build($user),
    ]);
})->middleware('throttle:6,1');

Route::post('/register', [PublicOnboardingController::class, 'register'])
    ->middleware('throttle:10,1');

Route::post('/logout', function (Request $request) {
    Auth::guard('web')->logout();

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->json([
        'message' => 'Sessão encerrada.',
    ]);
});
