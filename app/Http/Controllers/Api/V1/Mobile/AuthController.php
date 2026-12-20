<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\LoginRequest;
use App\Models\ScanDevice;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private const TokenLifetimeDays = 30;

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->validated('email'))->where('is_active', true)->first();

        if ($user === null || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah, atau akun tidak aktif.']);
        }

        $device = ScanDevice::query()->updateOrCreate(
            ['uuid' => $request->validated('device_uuid')],
            ['name' => $request->validated('device_name'), 'user_id' => $user->id],
        );

        PersonalAccessToken::query()->where('name', $device->uuid)->delete();

        $token = $user->createToken($device->uuid, ['mobile:scan'], now()->addDays(self::TokenLifetimeDays));
        $user->forceFill(['last_login_at' => now()])->save();

        AuditLogger::log('mobile.login', "{$user->name} login di HP {$device->name}", $device);

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
