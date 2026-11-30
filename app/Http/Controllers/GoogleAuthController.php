<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            return $this->frontendError('Google sign-in is not configured on the server.');
        }

        $state = Str::random(64);
        Cache::put($this->stateKey($state), true, now()->addMinutes(5));

        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        if ($state === '' || ! Cache::pull($this->stateKey($state))) {
            return $this->frontendError('Google sign-in session expired. Please try again.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->frontendError('Google sign-in was cancelled or denied.');
        }

        try {
            $tokens = Http::asForm()->timeout(12)->post('https://oauth2.googleapis.com/token', [
                'code' => $request->query('code'),
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.redirect'),
                'grant_type' => 'authorization_code',
            ])->throw()->json();

            $idToken = $tokens['id_token'] ?? null;
            if (! is_string($idToken) || $idToken === '') {
                return $this->frontendError('Google did not return a valid identity token.');
            }

            $identity = Http::timeout(10)
                ->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken])
                ->throw()->json();

            $verified = filter_var($identity['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (
                ($identity['aud'] ?? null) !== config('services.google.client_id') ||
                ! in_array($identity['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true) ||
                ! $verified ||
                (int) ($identity['exp'] ?? 0) <= time() ||
                empty($identity['email'])
            ) {
                return $this->frontendError('Google account verification failed.');
            }

            $email = Str::lower(trim((string) $identity['email']));
            $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

            // Only pre-approved clinic accounts may sign in. No automatic role assignment.
            if (! $user) {
                return $this->frontendError('No approved clinic account matches this Google email. Contact your clinic administrator.');
            }

            $code = Str::random(64);
            Cache::put($this->exchangeKey($code), $user->id, now()->addMinutes(2));

            return redirect()->away(
                rtrim(config('services.frontend.url', 'https://tcc-clinic.cloud'), '/')
                . '/login#google_auth=' . rawurlencode($code)
            );
        } catch (\Throwable $exception) {
            report($exception);
            return $this->frontendError('Google sign-in could not be completed. Please try again.');
        }
    }

    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:32', 'max:128'],
        ]);

        $userId = Cache::pull($this->exchangeKey($validated['code']));
        if (! $userId) {
            return response()->json(['message' => 'Google sign-in code expired or already used. Please try again.'], 401);
        }

        $user = User::find($userId);
        if (! $user) {
            return response()->json(['message' => 'Clinic account is no longer available.'], 401);
        }

        return response()->json([
            'message' => 'Google sign-in successful.',
            'token' => $user->createToken('clinic-google-login')->plainTextToken,
            'user' => $user->only(['id', 'name', 'email', 'role', 'profile_picture']),
        ]);
    }

    private function stateKey(string $state): string
    {
        return 'google_oauth_state:'.hash('sha256', $state);
    }

    private function exchangeKey(string $code): string
    {
        return 'google_oauth_exchange:'.hash('sha256', $code);
    }

    private function frontendError(string $message): RedirectResponse
    {
        return redirect()->away(
            rtrim(config('services.frontend.url', 'https://tcc-clinic.cloud'), '/')
            . '/login#google_error=' . rawurlencode($message)
        );
    }
}
