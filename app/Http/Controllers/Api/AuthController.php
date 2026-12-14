<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\User;
use App\Support\PasswordOtpService;
use App\Support\SafetySchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        SafetySchema::ensure();

        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => 'required|email|unique:users',
            'password'       => 'required|min:8|confirmed',
            'referral_code'  => 'nullable|string|max:40',
            'accepted_terms' => 'accepted',
        ]);

        $referralCode = $data['referral_code'] ?? $request->cookie('amoshwz_ref');
        unset($data['referral_code'], $data['accepted_terms']);
        $data['terms_accepted_at'] = now();

        $user  = User::create($data);
        $token = $user->createToken('auth_token')->plainTextToken;

        try {
            Referral::attach($user, $referralCode);
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $user->channel()->create([
                'name' => $data['name'].' Channel',
            ]);
        } catch (\Throwable) {
            // Channel can still be created later from the app.
        }

        return response()->json([
            'user'  => $this->formatUserResponse($user->fresh()),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        $user  = Auth::user();
        SafetySchema::ensure();
        if ($user->suspended_at) {
            $user->tokens()->delete();
            Auth::logout();

            return response()->json([
                'message' => 'This account was removed for violating the terms of use.',
            ], 403);
        }
        $token = $user->createToken('auth_token')->plainTextToken;

        try {
            if (! $user->channel) {
                $user->channel()->create([
                    'name' => ($user->name ?: 'My').' Channel',
                ]);
            }
        } catch (\Throwable) {
            // Upload flow can still create the channel later.
        }

        return response()->json([
            'user'  => $this->formatUserResponse($user),
            'token' => $token,
        ]);
    }

    public function sendPasswordOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        try {
            PasswordOtpService::send($request->email);
        } catch (RuntimeException $e) {
            $status = str_contains(strtolower($e->getMessage()), 'wait') ? 429 : 500;

            return response()->json(['message' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => app()->isProduction()
                    ? 'Could not send reset code. Try again later.'
                    : $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'message' => 'If this email is registered, we sent a 6-digit code.',
        ]);
    }

    public function verifyPasswordOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
        ]);

        if (! PasswordOtpService::verify($request->email, $request->otp)) {
            return response()->json(['message' => 'Invalid or expired code.'], 422);
        }

        return response()->json(['message' => 'Code verified.']);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
            'password' => 'required|min:8|confirmed',
        ]);

        try {
            PasswordOtpService::reset(
                $request->email,
                $request->otp,
                $request->password,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Password updated. You can sign in now.']);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully']);
    }

    public function me(Request $request)
    {
        return response()->json(
            $this->formatUserResponse($request->user())
        );
    }

    public function referrals(Request $request)
    {
        $user = $request->user();

        try {
            $people = Referral::peopleFor($user);
            $summary = Referral::earningsSummaryFor($user);
        } catch (\Throwable $e) {
            report($e);
            $people = [];
            $summary = [
                'earnings' => '₹0',
                'bonus_paise' => 0,
                'platform_percent' => 40,
                'referral_percent' => 5,
            ];
        }

        return response()->json([
            'referral_code' => Referral::codeFor($user),
            'referral_count' => count($people),
            'referrals' => $people,
            'referral_earnings' => $summary['earnings'],
            'referral_earnings_paise' => $summary['bonus_paise'],
            'platform_percent' => $summary['platform_percent'],
            'referral_percent' => $summary['referral_percent'],
        ]);
    }

    public function updateProfile(Request $request)
    {
        try {
            $user = $request->user();

            $data = $request->validate([
                'name'   => 'sometimes|required|string|max:255',
                'email'  => 'sometimes|required|email|unique:users,email,' . $user->id,
                'avatar' => 'nullable|file|max:5120',
            ]);

            if ($request->hasFile('avatar')) {
                $file = $request->file('avatar');
                $ext = $this->detectImageExtension($file);
                if ($ext === null) {
                    return response()->json([
                        'message' => 'Avatar must be a jpg, jpeg, png, or webp image.',
                        'errors' => ['avatar' => ['The avatar must be a jpg, jpeg, png, or webp image.']],
                    ], 422);
                }
                if ($user->avatar) {
                    Storage::disk('public')->delete($user->avatar);
                }
                $data['avatar'] = $file->storeAs(
                    'avatars',
                    uniqid('avatar_', true).'.'.$ext,
                    'public'
                );
            }

            unset($data['avatar_file']);

            if (! empty($data)) {
                $user->update($data);
            }

            return response()->json([
                'message' => 'Profile updated successfully',
                'user'    => $this->formatUserResponse($user->fresh()),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => app()->isProduction()
                    ? 'Could not update profile photo. Check storage permissions on server.'
                    : $e->getMessage(),
            ], 500);
        }
    }

    private function detectImageExtension(\Illuminate\Http\UploadedFile $file): ?string
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            return $ext === 'jpeg' ? 'jpg' : $ext;
        }

        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            return null;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        $head = bin2hex((string) fread($handle, 16));
        fclose($handle);

        return match (true) {
            str_starts_with($head, 'ffd8ff') => 'jpg',
            str_starts_with($head, '89504e47') => 'png',
            str_contains($head, '57454250') => 'webp',
            str_starts_with($head, '47494638') => 'gif',
            default => null,
        };
    }

    private function formatUserResponse(User $user): array
    {
        try {
            $user->loadMissing(['channel', 'subscriptions']);
        } catch (\Throwable $e) {
            report($e);
            $user->loadMissing(['channel']);
        }

        $payload = $user->toArray();
        $payload['avatar_url'] = \App\Support\YoutubeFormatter::storageUrl($user->avatar);
        $payload['referral_code'] = Referral::codeFor($user);
        $payload['referral_link'] = Referral::linkFor($user, request());
        try {
            $people = Referral::peopleFor($user);
            $payload['referral_count'] = count($people);
            $payload['referrals'] = $people;
            $summary = Referral::earningsSummaryFor($user);
            $payload['referral_earnings'] = $summary['earnings'];
            $payload['referral_earnings_paise'] = $summary['bonus_paise'];
        } catch (\Throwable) {
            $payload['referral_count'] = 0;
            $payload['referrals'] = [];
            $payload['referral_earnings'] = '₹0';
            $payload['referral_earnings_paise'] = 0;
        }

        return $payload;
    }
}