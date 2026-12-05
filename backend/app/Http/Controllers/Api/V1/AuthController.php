<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\BusinessSetting;
use App\Models\Device;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with('roles.permissions')
            ->where('email', $request->string('email'))
            ->first();

        if (! $user || ! Hash::check($request->string('password'), $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi salah.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda sedang dinonaktifkan. Hubungi Super Admin.',
            ], 403);
        }

        $user->update(['last_login_at' => now()]);

        $device = null;
        if ($request->filled('device_uuid')) {
            $device = Device::updateOrCreate(
                ['device_uuid' => $request->string('device_uuid')],
                [
                    'name' => $request->input('device_name', 'Tablet Kasir LYNX'),
                    'platform' => $request->input('platform', 'android_tablet'),
                    'device_model' => $request->input('device_model'),
                    'app_version' => $request->input('app_version'),
                    'user_id' => $user->id,
                    'is_active' => true,
                ]
            );
        }

        $tokenName = $request->input('device_name', 'lynx-pos-tablet');
        $token = $user->createToken($tokenName)->plainTextToken;

        $this->activityLogger->log(
            'login',
            'auth',
            "Pengguna {$user->name} berhasil masuk ke sistem.",
            $user,
            ['device_uuid' => $device?->device_uuid],
            $user->id,
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $this->formatUser($user),
                'device' => $device,
                'business_settings' => BusinessSetting::current(),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles.permissions');

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->formatUser($user),
                'business_settings' => BusinessSetting::current(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        $this->activityLogger->log(
            'logout',
            'auth',
            "Pengguna {$user->name} keluar dari sistem.",
            $user,
            [],
            $user->id,
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Berhasil keluar dari sistem.',
        ]);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'roles' => $user->roles->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'display_name' => $r->display_name,
            ])->values(),
            'permissions' => $user->allPermissionNames(),
        ];
    }
}
